#!/usr/bin/env python3
"""Synthetic ETL tests: fiscal boundary, private output, no-op and split contract."""
import io
import copy
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
import zipfile
from contextlib import ExitStack
from types import SimpleNamespace
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parent))
import generate_private_commercial_delta as commercial
import generate_private_intra_delta as intra
import nonfiscal_batch_runner as batch
import prepare_four_db_migration as pipeline
import private_io
from test_private_delta_generators import dump

def synthetic_classification(scope='all'):
    schemas=('intra_dev',) if scope=='intra' else sorted(pipeline.POSTFLIGHT_TARGETS)
    catalogs={schema:{'tables':{'synthetic':{
        'columns':{},'primary_key':[],'schema_state':'PHYSICAL','definition_sources':[]}}}
        for schema in schemas}
    return {'blocker_codes':[],'counts':{},
        'target_table_coverage':pipeline.table_plan.target_table_inventory(catalogs,[],[])}

class PreparationTests(unittest.TestCase):
    def test_cli_forwards_source_inputs_in_sorted_order_across_hash_seeds(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp)
            names=['web_dev','legacy_gestio','sif_dev','intra_dev','gestio_dev','intranet_original']
            sources={name:{'filename':name+'.sql','sha256':'a'*64} for name in names}
            (root/'source_snapshots_2026_10_29.json').write_text(json.dumps({'sources':sources}))
            for item in sources.values():(root/item['filename']).write_text('-- synthetic\n')
            script='''import contextlib,io,json,sys
from pathlib import Path
import prepare_four_db_migration as pipeline
root=Path(sys.argv[1]);pipeline.HERE=root;captured=[]
def prepare(inputs,output,scope,*args,**kwargs):
    captured.append(list(inputs));return {'scope':scope,'nonfiscal_batches':{}}
pipeline.prepare=prepare
sys.argv=['prepare_four_db_migration.py','--source-dir',str(root),'--out-private',str(root/'output')]
with contextlib.redirect_stdout(io.StringIO()):code=pipeline.main()
print(json.dumps({'exit_code':code,'input_order':captured}))
'''
            for seed in ('1','2'):
                with self.subTest(hash_seed=seed):
                    result=subprocess.run([sys.executable,'-c',script,str(root)],cwd=Path(pipeline.__file__).parent,
                        env={**os.environ,'PYTHONHASHSEED':seed,'PYTHONDONTWRITEBYTECODE':'1'},
                        capture_output=True,text=True,check=True)
                    self.assertEqual(json.loads(result.stdout),{'exit_code':0,'input_order':[sorted(names)]})

    def _history_sources(self, g, s):
        return {'legacy_gestio':g,'sif_dev':s},{'legacy_gestio':commercial.sha256(g),'sif_dev':commercial.sha256(s)}

    def test_student_history_reuses_actual_producer_without_owner_or_current_source_override(self):
        from test_uc011_student_history_handoff import fixture, tables, quoted
        data=tables();data['inscriptions'][0]['DNI']=quoted('é12345')
        with fixture(data) as (root,g,s,_):
            inputs,hashes=self._history_sources(g,s);out=root/'package'
            actual=pipeline.student_history.prepare
            with patch.object(pipeline.student_history,'prepare',wraps=actual) as produce:
                composed=pipeline.prepare_student_history_handoff(inputs,hashes,out)
            produce.assert_called_once_with(g,s,out/'uc011_student_history_handoff',
                expected_gestio_sha256=hashes['legacy_gestio'],expected_sif_sha256=hashes['sif_dev'])
            report=composed['producer_report']
            self.assertTrue(report['ready_for_owner_source_preflight'])
            self.assertTrue(report['source_identity_review_required'])
            self.assertTrue(report['material_review_required'])
            self.assertFalse(report['owner_preflight_executed'])
            self.assertFalse(report['selected_126b_profile_changed'])
            self.assertEqual(report['transport_observation_counts'],{'DNI_NONASCII_SQL_ORDER_UNQUALIFIED':1})
            self.assertEqual(len(composed['artifact_binding']['artifacts_sha256']),9)
            pipeline.verify_student_history_handoff_binding(composed,hashes,out)

    def test_actual_student_history_transport_review_is_preserved_without_a_manifest(self):
        from test_uc011_student_history_handoff import fixture, tables
        data=tables();data['payments'][0]['IMPORT']='10.231'
        with fixture(data) as (root,g,s,_):
            inputs,hashes=self._history_sources(g,s);out=root/'package'
            composed=pipeline.prepare_student_history_handoff(inputs,hashes,out)
            report=composed['producer_report']
            self.assertEqual(report['status'],'REVIEW_NO_ACCEPTED_OWNER_MANIFEST')
            self.assertFalse(report['ready_for_owner_source_preflight'])
            self.assertTrue(report['transport_blocking_review_counts'])
            self.assertFalse((out/'uc011_student_history_handoff/source-manifest.json').exists())
            self.assertEqual(len(composed['artifact_binding']['artifacts_sha256']),8)
            pipeline.verify_student_history_handoff_binding(composed,hashes,out)

    def test_student_history_rejects_forged_provenance_schema_readiness_and_authority(self):
        from test_uc011_student_history_handoff import fixture
        actual=pipeline.student_history.prepare
        variants=[('source_sha256',{}),('sif_source_kind','EXTERNAL_CURRENT_EXPORT'),
            ('owner_ref',pipeline.invoice_material.REVIEWED_PDO_R_OWNER_REF),
            ('schema_and_insert_column_coverage',{}),('implementation_sha256',{}),
            ('owner_preflight_executed',True),('ready_for_import',True),
            ('source_identity_review_required',False),('material_review_required',False),
            ('selected_126b_profile_changed',True),('owner_code_invoked',True),
            ('hmac_secret_accessed_or_generated',True),('ready_for_owner_source_preflight',False)]
        with fixture() as (root,g,s,_):
            inputs,hashes=self._history_sources(g,s)
            for index,(key,value) in enumerate(variants):
                def forged(*args,**kwargs):
                    report=actual(*args,**kwargs);report[key]=value;return report
                with self.subTest(key=key),patch.object(pipeline.student_history,'prepare',side_effect=forged):
                    with self.assertRaisesRegex(commercial.Stop,'UC011_STUDENT_HISTORY_COMPOSITION_CHANGED'):
                        pipeline.prepare_student_history_handoff(inputs,hashes,root/('package-'+str(index)))

    def test_student_history_artifact_checks_reject_rehashed_manifest_or_descriptor_forgery(self):
        from test_uc011_student_history_handoff import fixture
        actual=pipeline.student_history.prepare
        for kind in ('manifest','descriptor','csv','extra_file','report'):
            with self.subTest(kind=kind),fixture() as (root,g,s,_):
                inputs,hashes=self._history_sources(g,s);out=root/'package'
                def forged(*args,**kwargs):
                    report=actual(*args,**kwargs);child=args[2]
                    if kind in ('manifest','descriptor'):
                        name='source-manifest.json' if kind=='manifest' else 'owner-reader.json'
                        path=child/name;payload=json.loads(path.read_text())
                        payload['gestio_source_sha256' if kind=='manifest' else 'invocation_allowed']='0'*64 if kind=='manifest' else True
                        path.write_text(json.dumps(payload)+'\n')
                        report['files_sha256'][name]=commercial.sha256(path)
                        report['files_bytes'][name]=path.stat().st_size
                        (child/'handoff-report.json').write_text(json.dumps(report)+'\n')
                    elif kind=='csv':(child/'payments.csv').write_text('FORGED\n')
                    elif kind=='extra_file':(child/'unregistered.json').write_text('{}\n')
                    else:(child/'handoff-report.json').write_text('{}\n')
                    return report
                with patch.object(pipeline.student_history,'prepare',side_effect=forged):
                    with self.assertRaisesRegex(commercial.Stop,'UC011_STUDENT_HISTORY_COMPOSITION_CHANGED'):
                        pipeline.prepare_student_history_handoff(inputs,hashes,out)

    def test_student_history_final_binding_detects_later_changes(self):
        from test_uc011_student_history_handoff import fixture
        with fixture() as (root,g,s,_):
            inputs,hashes=self._history_sources(g,s);out=root/'package'
            composed=pipeline.prepare_student_history_handoff(inputs,hashes,out)
            (out/'uc011_student_history_handoff/relations.csv').write_text('changed\n')
            with self.assertRaises(commercial.Stop):
                pipeline.verify_student_history_handoff_binding(composed,hashes,out)

    def test_private_payment_projection_never_enters_actual_nonfiscal_batches(self):
        from test_uc011_student_history_handoff import fixture
        with fixture() as (root,g,s,_):
            inputs,hashes=self._history_sources(g,s);out=root/'package'
            pipeline.prepare_student_history_handoff(inputs,hashes,out)
            deltas=out/'deltas';deltas.mkdir();config=root/'batch-config';config.mkdir()
            origins={k:{'filename':k+'.sql','sha256':'a'*64} for k in ('legacy_gestio','web_dev','gestio_dev')}
            (config/'source_snapshots_2026_10_29.json').write_text(json.dumps({'sources':origins}))
            (config/'verified_pk_map.json').write_text(json.dumps({'target_primary_keys':{'web_dev':{},'gestio_dev':{}}}))
            (deltas/'delta_report.json').write_text(json.dumps({'input_sha256':{v['filename']:v['sha256'] for v in origins.values()},'sql_files_sha256':{}}))
            self.assertEqual(batch.prepare(deltas,out/'batches',config,100)['rows'],0)
            self.assertEqual(list(deltas.rglob('*.sql')),[])
            self.assertEqual(list((out/'uc011_student_history_handoff').glob('*.sql')),[])
            self.assertTrue((out/'uc011_student_history_handoff/payments.csv').is_file())
            self.assertTrue((out/'uc011_student_history_handoff/allocations.csv').is_file())

    def _minimal_pipeline(self, stack, inputs, hashes):
        """Stub unrelated stages; leave real history producer/binding composed."""
        stack.enter_context(patch.object(pipeline,'validate_inputs',return_value=hashes))
        stack.enter_context(patch.object(pipeline.table_plan,'build_from_inputs',
            side_effect=lambda inputs,scope,**kwargs:synthetic_classification(scope)))
        stack.enter_context(patch.object(pipeline,'schema_summary',return_value={'tables':[],'table_count':0}))
        stack.enter_context(patch.object(pipeline,'_classification_input_binding',return_value={}))
        stack.enter_context(patch.object(pipeline.invoice_material,'owner_contract',return_value={
            'adapter':{'owner_contract_status':'REVIEWED_SOURCE_PROFILE_MATCH'},'reviewed_owner_files':{}}))
        stack.enter_context(patch.object(pipeline,'prepare_registered_baseline_data_review',return_value={'status':'PASS'}))
        stack.enter_context(patch.object(pipeline.handoff_schema,'verify',return_value={'blocker_codes':[]}))
        stack.enter_context(patch.object(pipeline.handoff_schema,'inspect_ddl',return_value={}))
        stack.enter_context(patch.object(pipeline.handoff_schema,'check_contract',return_value={'blockers':[],'review':[],'checked':[]}))
        def write_json(path,value,ensure_ascii=False):
            path.parent.mkdir(parents=True,exist_ok=True)
            path.write_text(json.dumps(value,ensure_ascii=ensure_ascii,indent=2)+'\n')
        def commercial_stub(source,web,gestio,out,*args,**kwargs):
            report={'source_rows_by_table':{},'destination_rows_by_table':{},'by_table':{},'sql_files_sha256':{}}
            for name in ('web_dev','gestio_dev'):(out/name).mkdir(parents=True)
            write_json(out/'delta_report.json',report);return report
        stack.enter_context(patch.object(commercial,'build',side_effect=commercial_stub))
        def admin(source,hashes,out):
            data=b'';case={'file':pipeline.administrative_history.CASE_FILE,'sha256':batch.sha(data),'bytes':0,'records':0}
            report={'status':'REVIEW','private_review_jsonl':case}
            child=out/'administrative_invoice_history';child.mkdir();(child/case['file']).write_bytes(data)
            write_json(child/pipeline.administrative_history.REPORT_FILE,report);return report
        stack.enter_context(patch.object(pipeline,'prepare_administrative_history_review',side_effect=admin))
        def references(source,hashes,out,generated=None):
            report={};source_report={};bridge={'counts':{}}
            target={'status':'TARGET_TECHNICAL_LINEAGE_NOT_FISCAL_ACCEPTANCE',
                    'dump_sha256':{name:hashes[name] for name in ('web_dev','intra_dev')}}
            for name,value in (('reference_diagnostics.json',report),('source_lineage.json',source_report),
                               ('target_lineage.json',target),('existing_web_sif_bridges.json',bridge)):
                ascii_json=name!='reference_diagnostics.json';write_json(out/name,value,ascii_json)
                if generated is not None:generated.json(name,value,ensure_ascii=ascii_json)
            if generated is not None:generated.verify()
            return report,source_report,bridge
        stack.enter_context(patch.object(pipeline,'prepare_reference_reports',side_effect=references))
        def old_csv_stub(source,sif,out,**kwargs):
            out.mkdir();files={}
            for name in pipeline.UC011_COLUMNS:
                path=out/(name+'.csv');path.write_text('synthetic-header\n');files[name]=commercial.sha256(path)
            report={'row_counts':{'legacy':1},'files_sha256':files}
            write_json(out/'handoff.json',report,True);return report
        old_csv=stack.enter_context(patch.object(pipeline,'export_uc011',side_effect=old_csv_stub))
        def material_stub(source,out,*args,**kwargs):
            out.mkdir();manifest={'files':[]};text=pipeline.invoice_material.json_text(manifest)
            (out/'manifest.json').write_text(text)
            return {'manifest_sha256':batch.sha(text.encode()),'owner_adapter':{
                'source_sha256':'a'*64,'owner_ref':pipeline.invoice_material.REVIEWED_PDO_R_OWNER_REF},
                'owner_contract_status':'REVIEWED_SOURCE','owner_capabilities':{}}
        material=stack.enter_context(patch.object(pipeline.invoice_material,'prepare',side_effect=material_stub))
        stack.enter_context(patch.object(pipeline,'prepare_rectification_review',return_value={
            'status':'NOT_PREPARED_REVIEWED_R_BUILDER_PROFILE_NOT_SELECTED'}))
        def lineage(source,hashes,out):
            report={'status':'OWNER_REVIEW','files_sha256':{},'files_bytes':{}}
            write_json(out/'uc011_existing_lineage_projection/manifest.json',report);return report
        stack.enter_context(patch.object(pipeline,'prepare_existing_lineage_review',side_effect=lineage))
        def cohorts(source,out,**kwargs):
            report={'status':'REVIEW','files_sha256':{}};write_json(out/'review_report.json',report);return report
        stack.enter_context(patch.object(pipeline.commercial_history,'prepare',side_effect=cohorts))
        def intra_stub(source,target,out,**kwargs):
            report={'rbac_handoff':{},'counts':{},'source_rows_by_table':{},'destination_rows_by_table':{},'sql_files_sha256':{}}
            write_json(out/'review_report.json',report);return report
        stack.enter_context(patch.object(intra,'build',side_effect=intra_stub))
        def rbac(source,out,expected,*,report_path):
            snapshot={'schema':'intra_dev',**{name:[] for name in pipeline.current_rbac.TABLES}}
            write_json(out,snapshot)
            report={'snapshot_sha256':commercial.sha256(out)}
            write_json(report_path,report);return report
        stack.enter_context(patch.object(pipeline.current_rbac,'export_snapshot',side_effect=rbac))
        stack.enter_context(patch.object(pipeline,'prepare_divergence_review',return_value={
            'status':'NOT_GENERATED_NO_COPY_CONFLICTS'}))
        def batches(source,out,*args):
            out.mkdir();manifest={'format':'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1','status':'PREPARED_NOT_EXECUTED',
                'source_file_sha256':{},'total_rows':0,'batch_size':args[-1],'batches':[],
                'excluded_review_candidate_files':[],'unresolved_source_vs_dest_conflicts':{},
                'uc011_data_migrated':False,'no_implicit_permissions':True}
            write_json(out/'manifest.json',manifest,True);return {'batches':0,'rows':0,'targets':0}
        stack.enter_context(patch.object(batch,'prepare',side_effect=batches))
        def sif(repo,source,out,*,review_profile):
            self.assertEqual(review_profile,'current91-c43')
            plan=Path(repo)/'scripts/migration/structure-2026-10-29/sif_dev/pending_current91_c43.json'
            report=json.loads(plan.read_text())
            self.assertEqual(report['review_profile'],review_profile)
            self.assertEqual(report['pending_migration_count'],91)
            write_json(out,report);return report
        stack.enter_context(patch.dict(sys.modules,{'prepare_pending_migrations':SimpleNamespace(prepare=sif)}))
        return old_csv,material

    def test_full_pipeline_composes_real_history_and_preserves_selected_profile_and_global_review(self):
        from test_uc011_student_history_handoff import fixture, tables, quoted
        data=tables();data['inscriptions'][0]['DNI']=quoted('é12345')
        with fixture(data) as (root,g,s,_),ExitStack() as stack:
            inputs,hashes=self._history_sources(g,s)
            for name in ('web_dev','gestio_dev','intranet_original','intra_dev'):
                path=root/(name+'.sql');path.write_text('-- synthetic\n');inputs[name]=path;hashes[name]=commercial.sha256(path)
            old_csv,material=self._minimal_pipeline(stack,inputs,hashes)
            out=root/'full-output';summary=pipeline.prepare(inputs,out,'all',uc011_owner_ref=pipeline.invoice_material.REVIEWED_PDO_R_OWNER_REF)
            self.assertEqual((len(summary['implementation_sha256']),len(summary['contract_sha256'])),(90,58))
            self.assertEqual(summary['authoritative_nonfiscal_updates']['status'],
                             'NOT_GENERATED_NO_APPROVED_COPY_CONFLICTS')
            self.assertEqual(summary['source_authority_decision'],'C37')
            self.assertFalse(summary['authoritative_updates_applied'])
            self.assertTrue(summary['uc011_student_history_handoff']['ready_for_owner_source_preflight'])
            self.assertFalse(summary['full_package_certified_complete']);self.assertFalse(summary['application_allowed'])
            self.assertTrue(summary['student_payments_and_fiscal_records_excluded'])
            self.assertEqual(summary['student_payments_and_fiscal_records_excluded_scope'],'NONFISCAL_WRITES_NOT_PRIVATE_READ_ONLY_PROJECTIONS')
            self.assertEqual(summary['uc011_implementation_limits']['owner_ref'],pipeline.invoice_material.REVIEWED_PDO_R_OWNER_REF)
            self.assertEqual(summary['uc011_student_history_handoff_contract']['source_contract_ref'],pipeline.student_history._contract()['owner_ref'])
            self.assertFalse(summary['uc011_student_history_handoff_contract']['source_contract_selected_as_invoice_runtime'])
            self.assertIn('UC011_student_history_identity_review',summary['pending_phases'])
            self.assertIn('UC011_student_history_material_review',summary['pending_phases'])
            self.assertNotIn('UC011_student_history_transport_review',summary['pending_phases'])
            self.assertEqual(old_csv.call_args.args[2],out/'uc011_review_csv')
            self.assertEqual(material.call_args.kwargs['owner_ref'],pipeline.invoice_material.REVIEWED_PDO_R_OWNER_REF)
            self.assertTrue((out/'preparation_report.json').is_file())

    def test_full_pipeline_keeps_valid_transport_review_but_fatal_guard_never_publishes_success(self):
        from test_uc011_student_history_handoff import fixture, tables
        for fatal in (False,True):
            data=tables();data['payments'][0]['IMPORT']='10.231'
            with self.subTest(fatal=fatal),fixture(data) as (root,g,s,_),ExitStack() as stack:
                inputs,hashes=self._history_sources(g,s)
                for name in ('web_dev','gestio_dev','intranet_original','intra_dev'):
                    path=root/(name+'.sql');path.write_text('-- synthetic\n');inputs[name]=path;hashes[name]=commercial.sha256(path)
                self._minimal_pipeline(stack,inputs,hashes);out=root/'full-output'
                if fatal:
                    stack.enter_context(patch.object(pipeline.student_history,'prepare',side_effect=pipeline.student_history.Stop('SOURCE_GUARD_FAILED')))
                    with self.assertRaises(pipeline.student_history.Stop):pipeline.prepare(inputs,out,'all')
                    self.assertFalse((out/'preparation_report.json').exists())
                else:
                    summary=pipeline.prepare(inputs,out,'all')
                    self.assertIn('UC011_student_history_transport_review',summary['pending_phases'])
                    self.assertFalse(summary['uc011_student_history_handoff']['owner_manifest_written'])
                    self.assertFalse(summary['application_allowed'])

    def test_intra_scope_never_invokes_the_history_producer(self):
        with tempfile.TemporaryDirectory() as tmp,ExitStack() as stack:
            root=Path(tmp);inputs={}
            for name in ('intranet_original','intra_dev'):
                path=root/(name+'.sql');path.write_text('-- synthetic\n');inputs[name]=path
            hashes={name:commercial.sha256(path) for name,path in inputs.items()}
            self._minimal_pipeline(stack,inputs,hashes)
            produce=stack.enter_context(patch.object(pipeline.student_history,'prepare',side_effect=AssertionError('INTRA must not read GESTIO/SIF')))
            summary=pipeline.prepare(inputs,root/'intra-output','intra')
            produce.assert_not_called();self.assertNotIn('uc011_student_history_handoff',summary)

    def _full_sources(self, root, gestio, sif):
        inputs,hashes=self._history_sources(gestio,sif)
        for name in ('web_dev','gestio_dev','intranet_original','intra_dev'):
            path=root/(name+'.sql');path.write_text('-- synthetic\n')
            inputs[name]=path;hashes[name]=commercial.sha256(path)
        return inputs,hashes

    def test_generated_binding_content_inventory_has_no_persisted_filesystem_identities(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);(root/'empty').mkdir();(root/'data.json').write_text('{"REVIEW":true}\n')
            bound=pipeline.GeneratedOutputBinding(root);bound.directory('empty')
            bound.file('data.json',batch.sha((root/'data.json').read_bytes()))
            bound.verify();report=bound.report()
            self.assertEqual(report['directories'],['empty'])
            self.assertEqual(set(report['files']['data.json']),{'sha256','bytes'})
            self.assertNotIn('identity',json.dumps(report));self.assertFalse(report['application_allowed'])

    def test_real_rectification_producer_file_excludes_only_known_parent_composition_status(self):
        from test_uc011_rectification_handoff import prepared
        with prepared() as (root,material,technical,owner,_):
            material.rename(root/'uc011_material_handoff')
            technical.rename(root/'uc011_review_csv')
            report=pipeline.prepare_rectification_review(root,owner,pipeline.invoice_material.REVIEWED_PDO_R_OWNER_REF)
            self.assertEqual(report['status'],'PREPARED_FOR_OWNER_R_BUILDER_REVIEW_ONLY')
            generated=root/'binding-only';generated.mkdir()
            (root/'uc011_rectification_handoff').rename(generated/'uc011_rectification_handoff')
            report_path=generated/'uc011_rectification_handoff/handoff-report.json'
            producer_report=json.loads(report_path.read_text())
            self.assertNotIn('status',producer_report)
            self.assertEqual(producer_report,{key:value for key,value in report.items() if key!='status'})
            bound=pipeline.GeneratedOutputBinding(generated)
            pipeline.capture_rectification_outputs(bound,report)
            bound.verify()
            self.assertIn('uc011_rectification_handoff/handoff-report.json',bound.report()['files'])
            self.assertEqual(report['status'],'PREPARED_FOR_OWNER_R_BUILDER_REVIEW_ONLY')
            with self.assertRaisesRegex(commercial.Stop,'RECTIFICATION_COMPOSITION_STATUS_CHANGED'):
                pipeline.capture_rectification_outputs(pipeline.GeneratedOutputBinding(generated),{**report,'status':'UNKNOWN'})
            producer_report['status']=report['status']
            report_path.write_text(json.dumps(producer_report,ensure_ascii=False,indent=2)+'\n')
            with self.assertRaisesRegex(commercial.Stop,'GENERATED_OUTPUT'):bound.verify()

    def test_generated_binding_rejects_missing_extra_changed_replaced_or_linked_artifacts(self):
        cases=('missing','extra_file','extra_directory','changed','replacement','symlink','hardlink','directory')
        for case in cases:
            with self.subTest(case=case),tempfile.TemporaryDirectory() as tmp:
                base=Path(tmp);root=base/'package';root.mkdir();child=root/'child';child.mkdir()
                path=child/'data';path.write_bytes(b'PRIVATE_SYNTHETIC_REVIEW\n')
                bound=pipeline.GeneratedOutputBinding(root);bound.file('child/data',batch.sha(path.read_bytes()))
                original=path.read_bytes();foreign=base/'foreign';foreign.write_bytes(b'FOREIGN')
                if case=='missing':path.unlink()
                elif case=='extra_file':(root/'unlisted.sql').write_text('-- never executed')
                elif case=='extra_directory':(root/'unlisted').mkdir()
                elif case=='changed':path.write_bytes(original+b'changed')
                elif case=='replacement':
                    path.rename(child/'prior');path.write_bytes(original);(child/'prior').unlink()
                elif case=='symlink':path.unlink();path.symlink_to(foreign)
                elif case=='hardlink':os.link(path,base/'external-alias')
                else:
                    child.rename(base/'prior-child');child.mkdir();(child/'data').write_bytes(original)
                with self.assertRaises(commercial.Stop):bound.verify()
                self.assertEqual(foreign.read_bytes(),b'FOREIGN')

    def test_generated_binding_rejects_early_declared_hash_tamper_links_and_unsafe_paths(self):
        for change in ('tamper','hardlink','symlink'):
            with self.subTest(change=change),tempfile.TemporaryDirectory() as tmp:
                base=Path(tmp);root=base/'package';root.mkdir();path=root/'payload';path.write_bytes(b'original')
                expected=batch.sha(path.read_bytes());foreign=base/'foreign';foreign.write_bytes(b'original')
                if change=='tamper':path.write_bytes(b'changed')
                elif change=='hardlink':os.link(path,base/'external-alias')
                else:path.unlink();path.symlink_to(foreign)
                bound=pipeline.GeneratedOutputBinding(root)
                with self.assertRaises(commercial.Stop):bound.file('payload',expected)
                for name in ('../foreign','/absolute','child/../payload'):
                    with self.assertRaises(commercial.Stop):bound.file(name,expected)

    def test_actual_rbac_export_early_and_late_tamper_cannot_publish_full_success(self):
        from test_uc011_student_history_handoff import fixture
        from test_export_intra_rbac_snapshot import make_dump
        real_export=pipeline.current_rbac.export_snapshot;real_inspect=pipeline.handoff_schema.inspect_ddl
        real_publish=pipeline.publish_preparation_report
        for when in ('before_capture','before_marker','after_marker'):
            with self.subTest(when=when),fixture() as (root,g,s,_),ExitStack() as stack:
                inputs,hashes=self._full_sources(root,g,s);make_dump(inputs['intra_dev'])
                hashes['intra_dev']=commercial.sha256(inputs['intra_dev'])
                self._minimal_pipeline(stack,inputs,hashes)
                stack.enter_context(patch.object(pipeline.handoff_schema,'inspect_ddl',side_effect=real_inspect))
                out=root/'prepared';observed={};real_link=pipeline.os.link
                def mutate():
                    path=out/'current_target_rbac_snapshot.json';payload=json.loads(path.read_text())
                    payload['usuaris'][0]['ROLS']='2'
                    path.write_text(json.dumps(payload,ensure_ascii=False,indent=2)+'\n')
                    pipeline.current_rbac.rbac.load_snapshot(path)
                    observed['tampered']=True
                def export(*args,**kwargs):
                    report=real_export(*args,**kwargs);observed['report']=report
                    self.assertEqual(commercial.sha256(args[1]),report['snapshot_sha256'])
                    if when=='before_capture':mutate()
                    return report
                def link(source,target,*args,**kwargs):
                    result=real_link(source,target,*args,**kwargs)
                    if target=='preparation_report.json' and when=='after_marker':mutate()
                    return result
                def publish(output,summary,guard):
                    def checked_guard():
                        if when=='before_marker' and not observed.get('tampered'):mutate()
                        guard()
                    return real_publish(output,summary,checked_guard)
                stack.enter_context(patch.object(pipeline.current_rbac,'export_snapshot',side_effect=export))
                stack.enter_context(patch.object(pipeline,'publish_preparation_report',side_effect=publish))
                with patch.object(pipeline.os,'link',side_effect=link):
                    with self.assertRaisesRegex(commercial.Stop,'GENERATED_OUTPUT'):
                        pipeline.prepare(inputs,out)
                self.assertTrue(observed['tampered'])
                self.assertFalse((out/'preparation_report.json').exists())
                self.assertNotEqual(observed['report']['snapshot_sha256'],commercial.sha256(out/'current_target_rbac_snapshot.json'))
                self.assertFalse(observed['report']['authorization_applied'])
                self.assertFalse(observed['report']['grant_sql_emitted'])

    def _actual_bound_batches(self, base, *, empty=False, candidates=False):
        from test_nonfiscal_batch_runner import TestBatches,PREFIX,row
        fixture=TestBatches(methodName='runTest');fixture.setUp();self.addCleanup(fixture.doCleanups)
        root=base/'package';root.mkdir();deltas=root/'deltas';deltas.mkdir()
        commercial_dir=deltas/'commercial';commercial_dir.mkdir()
        for name in ('web_dev','gestio_dev'):(commercial_dir/name).mkdir()
        fixture.write(PREFIX+('' if empty else row('inscripcions',1,'SYNTHETIC_REVIEW'))+'COMMIT;\n')
        source=fixture.src/'delta_missing_inscripcions.sql'
        target=commercial_dir/source.name;target.write_bytes(source.read_bytes())
        report=json.loads((fixture.src/'delta_report.json').read_text())
        report['by_table']={}
        if candidates:
            candidate=commercial_dir/'z_CANDIDATE.sql';candidate.write_text('-- retained review only\n')
            report['sql_files_sha256'][candidate.name]=commercial.sha256(candidate)
        (commercial_dir/'delta_report.json').write_text(json.dumps(report,ensure_ascii=False,indent=2)+'\n')
        bound=pipeline.GeneratedOutputBinding(root);bound.directory('deltas')
        pipeline.capture_delta_outputs(bound,'deltas/commercial',report,'delta_report.json',commercial_stage=True)
        reports={'commercial':report}
        if candidates:
            directory=deltas/'intra';directory.mkdir();candidate=directory/'a_CANDIDATE.sql'
            candidate.write_text('-- retained INTRA review only\n')
            pins=json.loads((fixture.root/'source_snapshots_2026_10_29.json').read_text())['sources']
            intra_report={'counts':{},'source_sha256':pins['intranet_original']['sha256'],
                'target_sha256':pins['intra_dev']['sha256'],
                'sql_files_sha256':{candidate.name:commercial.sha256(candidate)}}
            (directory/'review_report.json').write_text(json.dumps(intra_report,ensure_ascii=False,indent=2)+'\n')
            pipeline.capture_delta_outputs(bound,'deltas/intra',intra_report,'review_report.json')
            reports['intra']=intra_report
        counts=batch.prepare(deltas,root/'batches',fixture.root,100)
        return root,bound,reports,counts

    def test_actual_batch_attestation_preserves_noop_candidate_order_and_review(self):
        for empty,candidates in ((False,False),(True,False),(False,True)):
            with self.subTest(empty=empty,candidates=candidates),tempfile.TemporaryDirectory() as tmp:
                root,bound,reports,counts=self._actual_bound_batches(Path(tmp),empty=empty,candidates=candidates)
                with patch.object(batch,'process',side_effect=AssertionError('offline guard cannot connect')):
                    pipeline.capture_batch_outputs(bound,reports,counts,100)
                self.assertEqual(counts['rows'],0 if empty else 1)
                manifest=json.loads((root/'batches/manifest.json').read_text())
                if candidates:self.assertEqual(manifest['excluded_review_candidate_files'],['z_CANDIDATE.sql','a_CANDIDATE.sql'])
                if not empty:self.assertEqual(manifest['batches'][0]['kind'],'REVIEW')
                bound.verify()

    def test_actual_batch_attestation_rejects_early_rehashed_rows_and_wire_metadata(self):
        for change in ('row','rehash','manifest','boolean','kind','authority'):
            with self.subTest(change=change),tempfile.TemporaryDirectory() as tmp:
                root,bound,reports,counts=self._actual_bound_batches(Path(tmp))
                path=root/'batches/manifest.json';manifest=json.loads(path.read_text())
                payload=root/'batches'/manifest['batches'][0]['file']
                if change in ('row','rehash'):
                    payload.write_text(payload.read_text().replace('SYNTHETIC_REVIEW','CHANGED_REVIEW'))
                    if change=='rehash':manifest['batches'][0]['sha256']=commercial.sha256(payload)
                elif change=='manifest':manifest['unlisted_field']=True
                elif change=='boolean':manifest['batches'][0]['id']=True
                elif change=='kind':manifest['batches'][0]['kind']='CORE'
                else:manifest['unresolved_source_vs_dest_conflicts']={'web_dev.inscripcions':1}
                path.write_text(json.dumps(manifest,indent=2)+'\n')
                with self.assertRaises(commercial.Stop):
                    pipeline.capture_batch_outputs(bound,reports,counts,100)

    def test_actual_batch_mutations_before_and_after_marker_withdraw_only_owned_success(self):
        for when in ('before_link','after_link'):
            for change in ('jsonl','manifest'):
                with self.subTest(when=when,change=change),tempfile.TemporaryDirectory() as tmp:
                    root,bound,reports,counts=self._actual_bound_batches(Path(tmp))
                    pipeline.capture_batch_outputs(bound,reports,counts,100)
                    manifest=root/'batches/manifest.json';index=json.loads(manifest.read_text())
                    leaf=root/'batches'/index['batches'][0]['file'];observed={};real_link=pipeline.os.link
                    def mutate():
                        path=leaf if change=='jsonl' else manifest
                        with path.open('ab') as handle:handle.write(b'changed')
                        observed['changed']=True
                    def guard():
                        if when=='before_link' and not observed.get('changed'):mutate()
                        bound.verify(publication=True)
                    def link(source,target,*args,**kwargs):
                        result=real_link(source,target,*args,**kwargs)
                        if target=='preparation_report.json' and when=='after_link':mutate()
                        return result
                    with patch.object(pipeline.os,'link',side_effect=link), \
                         patch.object(batch,'process',side_effect=AssertionError('offline guard cannot connect')):
                        with self.assertRaisesRegex(commercial.Stop,'GENERATED_OUTPUT'):
                            pipeline.publish_preparation_report(root,{'generated_artifacts':bound.report()},guard)
                    self.assertTrue(observed['changed'])
                    self.assertFalse((root/'preparation_report.json').exists())
                    self.assertTrue(leaf.exists())

    def test_whole_preparation_rejects_late_nonstudent_family_changes(self):
        from test_uc011_student_history_handoff import fixture
        names=('table_migration_plan.json','current_target_rbac_provenance.json',
               'uc011_review_csv/legacy.csv','uc011_material_handoff/manifest.json',
               'uc011_existing_lineage_projection/manifest.json','commercial_history_source/review_report.json',
               'administrative_invoice_history/'+pipeline.administrative_history.CASE_FILE,
               'deltas/intra/review_report.json','batches/manifest.json','sif_pending_plan.json')
        for name in names:
            with self.subTest(name=name),fixture() as (root,g,s,_),ExitStack() as stack:
                inputs,hashes=self._full_sources(root,g,s);self._minimal_pipeline(stack,inputs,hashes)
                out=root/'late-change';real_link=pipeline.os.link
                def link(source,target,*args,**kwargs):
                    result=real_link(source,target,*args,**kwargs)
                    if target=='preparation_report.json':
                        with (out/name).open('ab') as handle:handle.write(b'changed')
                    return result
                with patch.object(pipeline.os,'link',side_effect=link):
                    with self.assertRaisesRegex(commercial.Stop,'GENERATED_OUTPUT'):
                        pipeline.prepare(inputs,out)
                self.assertFalse((out/'preparation_report.json').exists())

    def test_full_review_report_binds_all_outputs_without_overwrite(self):
        from test_uc011_student_history_handoff import fixture,tables
        data=tables();data['payments'][0]['IMPORT']='10.231'
        with fixture(data) as (root,g,s,_),ExitStack() as stack:
            inputs,hashes=self._full_sources(root,g,s);self._minimal_pipeline(stack,inputs,hashes)
            out=root/'review';summary=pipeline.prepare(inputs,out)
            self.assertIn('UC011_student_history_transport_review',summary['pending_phases'])
            inventory=summary['generated_artifacts']
            self.assertIn('uc011_student_history_handoff/payments.csv',inventory['files'])
            self.assertNotIn('uc011_student_history_handoff/source-manifest.json',inventory['files'])
            self.assertNotIn('preparation_report.json',inventory['files'])
            self.assertFalse(summary['application_allowed'])
            original=(out/'preparation_report.json').read_bytes()
            with self.assertRaisesRegex(commercial.Stop,'PRIVATE_OUTPUT_ALREADY_EXISTS'):pipeline.prepare(inputs,out)
            self.assertEqual((out/'preparation_report.json').read_bytes(),original)

    def test_shared_preflight_creates_no_outputs_and_reuses_expensive_checks_once(self):
        from test_uc011_student_history_handoff import fixture
        with fixture() as (root,g,s,_),ExitStack() as stack:
            inputs,hashes=self._full_sources(root,g,s);self._minimal_pipeline(stack,inputs,hashes)
            model=stack.enter_context(patch.object(pipeline.table_plan,'build_from_inputs',return_value={
                **synthetic_classification(),'review_codes':['DOMAIN_REVIEW']}))
            baseline=stack.enter_context(patch.object(pipeline,'prepare_registered_baseline_data_review',return_value={'status':'REVIEW'}))
            handoff=stack.enter_context(patch.object(pipeline.handoff_schema,'verify',return_value={'blocker_codes':[],'review_codes':[]}))
            with patch.object(pipeline.private_io,'directory',side_effect=AssertionError('preflight cannot create output')), \
                 patch.object(pipeline.student_history,'prepare',side_effect=AssertionError('preflight cannot produce CSV')), \
                 patch.object(commercial,'build',side_effect=AssertionError('preflight cannot run ETL')), \
                 patch.object(intra,'build',side_effect=AssertionError('preflight cannot run INTRA ETL')):
                context=pipeline.source_preflight(inputs)
                pipeline.verify_source_preflight(context,inputs,'all')
                public=pipeline.source_preflight_summary(context,'all')
            self.assertEqual(public['status'],'SOURCE_PREFLIGHT_REVIEW')
            self.assertIn('REGISTERED_BASELINE_DATA_REVIEW_REQUIRED',public['review_codes'])
            self.assertNotIn(str(root),json.dumps(public));self.assertFalse(public['application_allowed'])
            self.assertEqual((model.call_count,baseline.call_count,handoff.call_count),(1,1,1))
            model.reset_mock();baseline.reset_mock();handoff.reset_mock()
            summary=pipeline.prepare(inputs,root/'prepared')
            self.assertEqual((model.call_count,baseline.call_count,handoff.call_count),(1,1,1))
            self.assertEqual(summary['sif_registered_baseline58_data_review']['status'],'REVIEW')

    def test_preflight_cli_runs_shared_deep_context_without_output_or_data_output(self):
        from test_uc011_student_history_handoff import fixture
        with fixture() as (root,g,s,_),ExitStack() as stack:
            inputs,hashes=self._full_sources(root,g,s);self._minimal_pipeline(stack,inputs,hashes)
            pins=json.loads((pipeline.HERE/'source_snapshots_2026_10_29.json').read_text())['sources']
            for name,path in inputs.items():
                filename=pins[name]['filename']
                if name=='sif_dev':filename=pins[name]['accepted_alternatives'][0]['filename']
                (root/filename).write_bytes(path.read_bytes())
            args=['prepare','--source-dir',str(root),'--out-private',str(root/'never-created'),'--mode','preflight']
            actual=pipeline.source_preflight
            with patch.object(sys,'argv',args),patch.object(pipeline,'source_preflight',wraps=actual) as preflight, \
                 patch.object(pipeline,'prepare',side_effect=AssertionError('preflight cannot prepare')), \
                 patch.object(pipeline.student_history,'prepare',side_effect=AssertionError('preflight cannot export')), \
                 patch('sys.stdout',new_callable=io.StringIO) as stdout:
                self.assertEqual(pipeline.main(),0)
            preflight.assert_called_once();public=json.loads(stdout.getvalue())
            self.assertEqual(public['status'],'SOURCE_PREFLIGHT_REVIEW')
            self.assertIn('TARGET_TABLE_POPULATION_POLICY_REVIEW_REQUIRED',public['review_codes'])
            self.assertFalse((root/'never-created').exists());self.assertNotIn(str(root),stdout.getvalue())
            self.assertFalse(public['row_deltas_generated']);self.assertFalse(public['owner_code_invoked'])

    def test_preflight_rejects_classification_handoff_and_contract_failures_before_output(self):
        from test_uc011_student_history_handoff import fixture
        cases=('classification','handoff','student_contract','web_contract')
        for case in cases:
            with self.subTest(case=case),fixture() as (root,g,s,_),ExitStack() as stack:
                inputs,hashes=self._full_sources(root,g,s);self._minimal_pipeline(stack,inputs,hashes)
                if case=='classification':stack.enter_context(patch.object(pipeline.table_plan,'build_from_inputs',return_value={'blocker_codes':['REQUIRED_EVIDENCE_MISSING']}))
                elif case=='handoff':stack.enter_context(patch.object(pipeline.handoff_schema,'verify',return_value={'blocker_codes':['FIELD_MISSING']}))
                elif case=='student_contract':stack.enter_context(patch.object(pipeline.student_history,'_contract',side_effect=ValueError('APPROVED_CONTRACT_CHANGED')))
                else:stack.enter_context(patch.object(pipeline,'web_data_execution_sequence',side_effect=ValueError('CANONICAL_IDPAG_CHANGED')))
                out=root/'no-output'
                with patch.object(pipeline.private_io,'directory') as directories,patch.object(commercial,'build') as etl:
                    with self.assertRaises(Exception):pipeline.prepare(inputs,out)
                    directories.assert_not_called();etl.assert_not_called()
                self.assertFalse(out.exists())

    def test_preflight_checks_actual_sql_and_zip_insert_headers_without_decoding_rows(self):
        from test_uc011_student_history_handoff import fixture
        for zipped in (False,True):
            with self.subTest(zipped=zipped),fixture() as (root,g,s,_),ExitStack() as stack:
                inputs,hashes=self._full_sources(root,g,s);self._minimal_pipeline(stack,inputs,hashes)
                bad='CREATE TABLE `declared` (\n `ID` int NOT NULL\n) ENGINE=InnoDB;\nINSERT INTO `undeclared` (`ID`) VALUES\n(1);\n'
                path=root/('bad.zip' if zipped else 'bad.sql')
                if zipped:
                    with zipfile.ZipFile(path,'w') as archive:archive.writestr('snapshot.sql',bad)
                else:path.write_text(bad)
                inputs['web_dev']=path
                with self.assertRaisesRegex(commercial.Stop,'INSERT_TABLE_WITHOUT_DDL'):
                    pipeline.source_preflight(inputs)
                self.assertFalse((root/'output').exists())

    def test_preflight_requires_student_projection_columns_even_when_table_empty(self):
        from test_uc011_student_history_handoff import fixture
        with fixture() as (root,g,s,_),ExitStack() as stack:
            inputs,hashes=self._full_sources(root,g,s);self._minimal_pipeline(stack,inputs,hashes)
            s.write_text(s.read_text().replace('`BILLING_NIF_CIF`','`UNRELATED_FIELD`'))
            # The invoice transport contract has no billing-identity requirement.
            # Remove a genuine required declaration from an otherwise empty export.
            s.write_text(s.read_text().replace('`IDPAG`','`MISSING_IDPAG`'))
            with self.assertRaisesRegex(commercial.Stop,'DDL_COVERAGE_INCOMPLETE'):
                pipeline.source_preflight(inputs)

    def test_preflight_closure_detects_evidence_resolution_owner_code_and_source_changes(self):
        from test_uc011_student_history_handoff import fixture
        for change in ('evidence','owner','code','source'):
            with self.subTest(change=change),fixture() as (root,g,s,_),ExitStack() as stack:
                inputs,hashes=self._full_sources(root,g,s);self._minimal_pipeline(stack,inputs,hashes)
                context=pipeline.source_preflight(inputs)
                if change=='evidence':stack.enter_context(patch.object(pipeline,'_classification_input_binding',return_value={'new_authority':True}))
                elif change=='owner':stack.enter_context(patch.object(pipeline.invoice_material,'owner_contract',return_value={'changed':True}))
                elif change=='code':stack.enter_context(patch.object(pipeline,'preparation_source_pins',return_value=({},{})))
                else:g.write_text(g.read_text()+'-- changed\n')
                with self.assertRaises(commercial.Stop):pipeline.verify_source_preflight(context,inputs,'all')

    def test_preflight_owner_contract_is_real_reviewed_source_binding_not_classifier_fallback(self):
        import prepare_uc011_material_handoff as material
        with tempfile.TemporaryDirectory() as tmp:
            checkout=Path(tmp);relative=material.OWNER_ADAPTER_PATH
            path=checkout/relative;path.parent.mkdir(parents=True);path.write_text('<?php // synthetic adapter')
            digest=commercial.sha256(path);ref='a'*40
            with patch.object(material,'REVIEWED_OWNER_PROFILES',{ref:{relative:digest}}):
                known=material.owner_contract(checkout,ref)
                self.assertEqual(known['adapter']['owner_contract_status'],'REVIEWED_SOURCE_PROFILE_MATCH')
                unknown=material.owner_contract(checkout,'b'*40)
                self.assertEqual(unknown['adapter']['owner_contract_status'],'UNKNOWN_OWNER_CONTRACT')
                path.write_text('<?php // changed')
                with self.assertRaisesRegex(material.Stop,'REVIEWED_OWNER_SOURCE_SHA_MISMATCH'):
                    material.owner_contract(checkout,ref)
            with self.assertRaisesRegex(material.Stop,'REQUIRES_EXPLICIT_CHECKOUT'):
                material.owner_contract(None,ref)

    def test_intra_preflight_omits_owner_baseline_student_and_web_domain_work(self):
        with tempfile.TemporaryDirectory() as tmp,ExitStack() as stack:
            root=Path(tmp);inputs={name:root/(name+'.sql') for name in ('intranet_original','intra_dev')}
            for path in inputs.values():path.write_text('-- synthetic\n')
            hashes={name:commercial.sha256(path) for name,path in inputs.items()}
            self._minimal_pipeline(stack,inputs,hashes)
            for obj,name in ((pipeline.invoice_material,'owner_contract'),(pipeline,'prepare_registered_baseline_data_review'),
                             (pipeline.student_history,'_contract'),(pipeline,'web_data_execution_sequence')):
                stack.enter_context(patch.object(obj,name,side_effect=AssertionError('exclusive all domain not read')))
            context=pipeline.source_preflight(inputs,'intra',uc011_owner_checkout=Path('/not-read'),uc011_owner_ref='ignored')
            self.assertIsNone(context['owner_contract']);self.assertIsNone(context['baseline_review'])
            self.assertEqual(set(context['hashes']),set(inputs))
            self.assertEqual((len(context['implementation']),len(context['contracts'])),(90,58))

    def test_classification_closure_re_resolves_consumer_only_paths_and_sql_inventory(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);here=root/'scripts/migration/4bd-2026-10-29';here.mkdir(parents=True)
            (here/'audit_components').mkdir();owner=root/'owner';owner.mkdir()
            relative='sif/consumer.php';fallback=owner/relative;fallback.parent.mkdir(parents=True);fallback.write_text('same bytes')
            component={'consumer_code_sha256':{relative:commercial.sha256(fallback)}}
            (here/'audit_components/intra.json').write_text(json.dumps(component))
            canonical=root/'intra/schema.sql';canonical.parent.mkdir();canonical.write_text('CREATE TABLE example (id int);')
            (here/'intra_schema_contract.json').write_text(json.dumps({'operations':[{'kind':'OTHER','source':'intra/schema.sql'}]}))
            with patch.object(pipeline,'HERE',here),patch.object(pipeline,'REPO',root):
                before=pipeline._classification_input_binding('intra',owner)
                self.assertEqual(before['evidence'][relative]['authority'],'UC011_OWNER_CHECKOUT_CONTENT_HASHED')
                self.assertIn('intra/schema.sql',before['canonical_sql'])
                local=root/relative;local.parent.mkdir(parents=True);local.write_text('same bytes')
                after=pipeline._classification_input_binding('intra',owner)
                self.assertNotEqual(before,after)
                self.assertEqual(after['evidence'][relative]['authority'],'CANDIDATE_REPOSITORY')
                self.assertEqual(before['evidence'][relative]['sha256'],after['evidence'][relative]['sha256'])
                (here/'web_schema_contract.json').write_text(json.dumps({'operations':[]}))
                for name in pipeline.table_plan.COMPONENTS:
                    if name!='intra.json':(here/'audit_components'/name).write_text('{}')
                for directory in ('sif/database/migrations','gestio/database/migrations'):(root/directory).mkdir(parents=True)
                first=pipeline._classification_input_binding('all',owner)
                added=root/'sif/database/migrations/new.sql';added.write_text('CREATE TABLE new_table (id int);')
                self.assertNotEqual(first,pipeline._classification_input_binding('all',owner))

    def test_source_preflight_qualifies_real_owner_profile_or_blocks_before_private_output(self):
        from test_uc011_student_history_handoff import fixture
        real_owner=pipeline.invoice_material.owner_contract
        with fixture() as (root,g,s,_),ExitStack() as stack:
            inputs,hashes=self._full_sources(root,g,s);self._minimal_pipeline(stack,inputs,hashes)
            stack.enter_context(patch.object(pipeline.invoice_material,'owner_contract',side_effect=real_owner))
            out=root/'no-output'
            with self.assertRaisesRegex(pipeline.invoice_material.Stop,'REQUIRES_EXPLICIT_CHECKOUT'):
                pipeline.prepare(inputs,out,uc011_owner_ref='a'*40)
            self.assertFalse(out.exists())
            owner=root/'owner';path=owner/pipeline.invoice_material.OWNER_ADAPTER_PATH
            path.parent.mkdir(parents=True);path.write_text('<?php // not executed')
            ref='a'*40;profile={pipeline.invoice_material.OWNER_ADAPTER_PATH:commercial.sha256(path)}
            with patch.object(pipeline.invoice_material,'REVIEWED_OWNER_PROFILES',{ref:profile}):
                context=pipeline.source_preflight(inputs,uc011_owner_checkout=owner,uc011_owner_ref=ref)
                self.assertEqual(context['owner_contract']['reviewed_owner_files'],profile)
                self.assertNotIn('UC011_OWNER_SOURCE_PROFILE_REVIEW_REQUIRED',pipeline.source_preflight_summary(context,'all')['review_codes'])
                unknown=pipeline.source_preflight(inputs,uc011_owner_checkout=owner,uc011_owner_ref='b'*40)
                self.assertIn('UC011_OWNER_SOURCE_PROFILE_REVIEW_REQUIRED',pipeline.source_preflight_summary(unknown,'all')['review_codes'])
                path.write_text('<?php // source drift')
                with self.assertRaisesRegex(pipeline.invoice_material.Stop,'REVIEWED_OWNER_SOURCE_SHA_MISMATCH'):
                    pipeline.prepare(inputs,out,uc011_owner_checkout=owner,uc011_owner_ref=ref)
                self.assertFalse(out.exists())

    def test_preflight_cli_blocks_privately_without_exposing_original_exception(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);pinned=json.loads((pipeline.HERE/'source_snapshots_2026_10_29.json').read_text())['sources']
            for item in pinned.values():(root/item['filename']).write_text('-- synthetic\n')
            args=['prepare','--source-dir',str(root),'--out-private',str(root/'output'),'--mode','preflight']
            with patch.object(sys,'argv',args),patch.object(pipeline,'source_preflight',side_effect=ValueError(str(root)+'/PRIVATE_LITERAL')), \
                 patch('sys.stdout',new_callable=io.StringIO) as stdout,patch('sys.stderr',new_callable=io.StringIO) as stderr:
                self.assertEqual(pipeline.main(),2)
            self.assertEqual(stdout.getvalue(),'')
            self.assertEqual(json.loads(stderr.getvalue()),{'ok':False,'code':'PREPARATION_BLOCKED_REVIEW_PRIVATE_INPUTS'})
            self.assertNotIn(str(root),stderr.getvalue());self.assertFalse((root/'output').exists())

    def test_final_publication_rechecks_actual_child_binding_after_link_and_withdraws_own_report(self):
        from test_uc011_student_history_handoff import fixture
        with fixture() as (root,g,s,_),ExitStack() as stack:
            inputs,hashes=self._full_sources(root,g,s);self._minimal_pipeline(stack,inputs,hashes)
            out=root/'late-tamper';real_link=pipeline.os.link
            def link(source,target,*args,**kwargs):
                result=real_link(source,target,*args,**kwargs)
                if target=='preparation_report.json':
                    with (out/'uc011_student_history_handoff/relations.csv').open('a') as handle:handle.write('late change\n')
                return result
            with patch.object(pipeline.os,'link',side_effect=link):
                with self.assertRaisesRegex(commercial.Stop,'UC011_STUDENT_HISTORY_COMPOSITION_CHANGED'):
                    pipeline.prepare(inputs,out)
            self.assertFalse((out/'preparation_report.json').exists())
            self.assertTrue((out/'uc011_student_history_handoff/relations.csv').exists())

    def test_final_publication_rechecks_source_code_and_evidence_after_link(self):
        from test_uc011_student_history_handoff import fixture
        for change in ('source','code','evidence'):
            with self.subTest(change=change),fixture() as (root,g,s,_),ExitStack() as stack:
                inputs,hashes=self._full_sources(root,g,s);self._minimal_pipeline(stack,inputs,hashes)
                out=root/'late-change';real_link=pipeline.os.link
                def link(source,target,*args,**kwargs):
                    result=real_link(source,target,*args,**kwargs)
                    if target=='preparation_report.json':
                        if change=='source':g.write_text(g.read_text()+'-- late change\n')
                        elif change=='code':stack.enter_context(patch.object(pipeline,'preparation_source_pins',return_value=({},{})))
                        else:stack.enter_context(patch.object(pipeline,'_classification_input_binding',return_value={'changed':True}))
                    return result
                with patch.object(pipeline.os,'link',side_effect=link):
                    with self.assertRaises(commercial.Stop):pipeline.prepare(inputs,out)
                self.assertFalse((out/'preparation_report.json').exists())

    def test_final_marker_integrity_rejects_tamper_replacement_symlink_and_directory_swap(self):
        for change in ('tamper','replacement','symlink','directory'):
            with self.subTest(change=change),tempfile.TemporaryDirectory() as tmp:
                root=Path(tmp);out=root/'out';out.mkdir();foreign=root/'foreign';foreign.write_text('foreign')
                real_link=pipeline.os.link
                def link(source,target,*args,**kwargs):
                    result=real_link(source,target,*args,**kwargs)
                    marker=out/'preparation_report.json'
                    if change=='tamper':marker.write_text('tampered')
                    elif change=='replacement':marker.unlink();marker.write_text('replacement')
                    elif change=='symlink':marker.unlink();marker.symlink_to(foreign)
                    else:
                        out.rename(root/'owned-renamed');out.mkdir();(out/'preparation_report.json').write_text('replacement directory')
                    return result
                with patch.object(pipeline.os,'link',side_effect=link):
                    with self.assertRaises(Exception):pipeline.publish_preparation_report(out,{'ok':True},lambda:None)
                self.assertEqual(foreign.read_text(),'foreign')
                if change=='tamper':self.assertFalse((out/'preparation_report.json').exists())
                elif change=='replacement':self.assertEqual((out/'preparation_report.json').read_text(),'replacement')
                elif change=='symlink':self.assertTrue((out/'preparation_report.json').is_symlink())
                else:
                    self.assertEqual((out/'preparation_report.json').read_text(),'replacement directory')
                    self.assertFalse((root/'owned-renamed/preparation_report.json').exists())
                    self.assertTrue((root/'owned-renamed/.preparation-report.pending').is_file())

    def test_final_marker_existing_or_pending_foreign_files_are_never_overwritten(self):
        for name in ('preparation_report.json','.preparation-report.pending'):
            with self.subTest(name=name),tempfile.TemporaryDirectory() as tmp:
                out=Path(tmp);path=out/name;path.write_text('foreign')
                with self.assertRaises(FileExistsError):pipeline.publish_preparation_report(out,{'ok':True},lambda:None)
                self.assertEqual(path.read_text(),'foreign')

    def test_baseline_data_review_preserves_review_without_replaying_historical_dml(self):
        inputs={'sif_dev':Path('/private/original-sif.sql')};hashes={'sif_dev':'c'*64}
        report={'format':'PRISMA_BASELINE58_DATA_INVARIANTS_OFFLINE_V1',
                'source_sha256_before':hashes['sif_dev'],'source_sha256_after':hashes['sif_dev'],
                'contract_sources_sha256':{name:commercial.sha256(pipeline.REPO/name)
                                           for name in pipeline.baseline_data.CONTRACTS},
                'status':'REVIEW','source_table_counts':{name:0 for name in pipeline.baseline_data.FIELDS},
                'uc004_before_payment_coverage':{'status':'REVIEW','missing':2},
                'rectification_visibility':{'status':'PASS'},'uc010_singleton':{'status':'PASS'},
                'rectification_read_graph':{'status':'PASS'},
                'db_connections':0,'sql_executed':False,'source_or_target_rows_modified':False,
                'invoice_payment_fiscal_services_invoked':False,
                'row_ids_personal_fields_or_data_fingerprints_output':False}
        with patch.object(pipeline.baseline_data,'audit',return_value=report) as reader:
            self.assertIs(pipeline.prepare_registered_baseline_data_review(inputs,hashes),report)
            reader.assert_called_once_with(inputs['sif_dev'],hashes['sif_dev'])
        graph_review=copy.deepcopy(report)
        graph_review['uc004_before_payment_coverage']['status']='PASS'
        graph_review['rectification_read_graph']['status']='REVIEW'
        with patch.object(pipeline.baseline_data,'audit',return_value=graph_review):
            self.assertIs(pipeline.prepare_registered_baseline_data_review(inputs,hashes),graph_review)
        variants=[None]
        for key,value in [('source_sha256_before','d'*64),('source_sha256_after','d'*64),
                          ('contract_sources_sha256',{}),('status','PASS'),('db_connections',1),
                          ('sql_executed',True),('source_or_target_rows_modified',True),
                          ('invoice_payment_fiscal_services_invoked',True),
                          ('row_ids_personal_fields_or_data_fingerprints_output',True),
                          ('source_table_counts',{'factura':True})]:
            changed=copy.deepcopy(report);changed[key]=value;variants.append(changed)
        for changed in variants:
            with self.subTest(changed=changed),patch.object(pipeline.baseline_data,'audit',return_value=changed), \
                    self.assertRaisesRegex(commercial.Stop,'REGISTERED_BASELINE_DATA_REVIEW_COMPOSITION_CHANGED'):
                pipeline.prepare_registered_baseline_data_review(inputs,hashes)

    def test_unavailable_baseline_data_audit_stops_before_output_and_row_preparation(self):
        with tempfile.TemporaryDirectory() as tmp:
            output=Path(tmp)/'new-private-output';inputs={'sif_dev':Path('/private/pinned-sif.sql')}
            with patch.object(pipeline,'validate_inputs',return_value={'sif_dev':'c'*64}), \
                 patch.object(pipeline.table_plan,'build_from_inputs',return_value={'blocker_codes':[]}), \
                 patch.object(pipeline,'schema_summary',return_value={'tables':{}}), \
                 patch.object(pipeline,'_source_identities',return_value={}), \
                 patch.object(pipeline,'_classification_input_binding',return_value={}), \
                 patch.object(commercial,'validate_dump_projection',return_value={'required_column_coverage':{}}), \
                 patch.object(pipeline.baseline_data,'audit',side_effect=ValueError('PINNED_SIF_SOURCE_SHA_MISMATCH')), \
                 patch.object(pipeline.private_io,'directory') as directories, \
                 patch.object(commercial,'build') as rows:
                with self.assertRaisesRegex(ValueError,'PINNED_SIF_SOURCE_SHA_MISMATCH'):
                    pipeline.prepare(inputs,output,'all')
                directories.assert_not_called();rows.assert_not_called()
            self.assertFalse(output.exists())

    def test_administrative_history_review_is_composed_without_fiscal_execution(self):
        inputs={'legacy_gestio':Path('/private/original.sql'),'gestio_dev':Path('/private/target.sql'),
                'sif_dev':Path('/private/original-sif.sql')}
        hashes={'legacy_gestio':'a'*64,'gestio_dev':'b'*64,'sif_dev':'c'*64};out=Path('/private/new-output')
        report={'source_sha256':{'legacy_gestio':hashes['legacy_gestio']},
                'target_export_sha256':{'gestio_dev':hashes['gestio_dev']},
                'archive_alias_explanations':{'SIF_snapshot_sha256':hashes['sif_dev']},
                'no_connections_made':True,'application_allowed':False,
                'sql_deltas_created':False,'owner_writer_or_allowlists_changed':False}
        with patch.object(pipeline.administrative_history,'reconcile',return_value=report) as reader:
            self.assertIs(pipeline.prepare_administrative_history_review(inputs,hashes,out),report)
            reader.assert_called_once_with(inputs['legacy_gestio'],inputs['gestio_dev'],
                hashes['gestio_dev'],out/'administrative_invoice_history',
                sif_snapshot_path=inputs['sif_dev'],expected_sif_sha256=hashes['sif_dev'])
        for key,value in [('source_sha256',{}),('target_export_sha256',{}),
                          ('archive_alias_explanations',{}),
                          ('no_connections_made',False),('sql_deltas_created',True)]:
            changed=copy.deepcopy(report);changed[key]=value
            with self.subTest(key=key),patch.object(pipeline.administrative_history,'reconcile',return_value=changed), \
                    self.assertRaisesRegex(commercial.Stop,'ADMIN_HISTORY_REVIEW_COMPOSITION_CHANGED'):
                pipeline.prepare_administrative_history_review(inputs,hashes,out)

    def test_lineage_projection_does_not_select_or_execute_an_owner_consumer(self):
        inputs={'sif_dev':Path('/private/sif.sql')};hashes={'sif_dev':'c'*64};out=Path('/private/new-output')
        report={'source_sha256':{'sif_dev':hashes['sif_dev']},'database_connections_made':False,
                'owner_code_invoked':False,'consumer_selected_for_this_handoff':False,
                'ready_for_import':False,'application_allowed':False}
        with patch.object(pipeline.existing_lineage,'prepare',return_value=report) as project:
            self.assertIs(pipeline.prepare_existing_lineage_review(inputs,hashes,out),report)
            project.assert_called_once_with(inputs['sif_dev'],out/'uc011_existing_lineage_projection')
        for key,value in [('source_sha256',{}),('database_connections_made',True),
                          ('owner_code_invoked',True),('consumer_selected_for_this_handoff',True),
                          ('ready_for_import',True)]:
            changed=copy.deepcopy(report);changed[key]=value
            with self.subTest(key=key),patch.object(pipeline.existing_lineage,'prepare',return_value=changed), \
                    self.assertRaisesRegex(commercial.Stop,'UC011_EXISTING_LINEAGE_COMPOSITION_CHANGED'):
                pipeline.prepare_existing_lineage_review(inputs,hashes,out)

    def test_offline_fk_requirements_do_not_collect_or_certify_current_data(self):
        with patch.object(pipeline.declared_fk,'collect',side_effect=AssertionError('offline must not connect')):
            report=pipeline.declared_fk_requirements('all')
            intra=pipeline.declared_fk_requirements('intra')
        self.assertEqual(set(report['target_schemas']),{'web_dev','gestio_dev','intra_dev','sif_dev'})
        self.assertEqual(intra['target_schemas'],['intra_dev'])
        self.assertFalse(report['live_collection_performed'])
        self.assertFalse(report['schema_wide_fk_coverage_certified'])
        self.assertIsNone(report['physical_fk_orphan_counts'])
        self.assertFalse(report['application_allowed'])

    def test_earlier_owner_profiles_are_not_relabelled_as_r_builder_preparations(self):
        with patch.object(pipeline.rectification_handoff,'prepare') as builder:
            report=pipeline.prepare_rectification_review(Path('/private/not-used'),None,
                pipeline.invoice_material.REVIEWED_CLAIMS_OWNER_REF)
            builder.assert_not_called()
            self.assertEqual(report['status'],'NOT_PREPARED_REVIEWED_R_BUILDER_PROFILE_NOT_SELECTED')
            self.assertFalse(report['ready_for_import'])
            with self.assertRaisesRegex(commercial.Stop,'OWNER_CHECKOUT_REQUIRED'):
                pipeline.prepare_rectification_review(Path('/private/not-used'),None,
                    pipeline.invoice_material.REVIEWED_PDO_R_OWNER_REF)
            builder.assert_not_called()

    def test_private_conflict_dossier_is_composed_without_configuration_or_authority(self):
        from test_snapshot_conflict_integration import fixture
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp)
            inputs,bundle=fixture(root)
            original=(bundle/'manifest.json').read_bytes()
            with patch.object(pipeline.divergence_dossier.conflicts,'PINS',
                              root/'source_snapshots_2026_10_29.json'):
                report=pipeline.prepare_divergence_review(inputs,root)
            self.assertEqual(report['status'],'GENERATED_PRIVATE_OWNER_REVIEW_NOT_RESOLUTION')
            self.assertEqual((report['dossier_rows'],report['global_initial_conflict_rows'],
                              report['outside_scope_initial_conflict_rows']),(4,5,1))
            private=(root/'initial_divergence_review/divergences.jsonl').read_text()
            self.assertNotIn('withheld-production-config',private)
            self.assertNotIn('withheld-password',private)
            self.assertNotIn('web_dev.params',report['scope_tables'])
            self.assertFalse(report['application_allowed'])
            self.assertFalse(report['manual_acceptance_of_divergent_values_allowed'])
            self.assertEqual((bundle/'manifest.json').read_bytes(),original)

    def test_no_copy_conflicts_is_explicit_and_does_not_approve_remaining_configuration(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);(root/'batches').mkdir()
            path=root/'batches/manifest.json'
            path.write_text(json.dumps({'unresolved_source_vs_dest_conflicts':{'web_dev.params':3}}))
            original=path.read_bytes()
            with patch.object(pipeline.divergence_dossier,'build') as builder:
                report=pipeline.prepare_divergence_review({},root)
            builder.assert_not_called()
            self.assertEqual(report['status'],'NOT_GENERATED_NO_COPY_CONFLICTS')
            self.assertEqual(report['global_initial_conflict_rows'],3)
            self.assertFalse(report['full_package_certified_complete'])
            self.assertFalse(report['application_allowed'])
            self.assertEqual(path.read_bytes(),original)

    def test_unclassified_field_blocks_before_delta_or_output_creation(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);output=root/'private-package'
            with patch.object(pipeline,'validate_inputs',return_value={}), \
                 patch.object(pipeline.table_plan,'build_from_inputs',return_value={'blocker_codes':['UNMAPPED_SOURCE_COLUMN:x']}), \
                 patch.object(commercial,'build') as copy:
                with self.assertRaisesRegex(commercial.Stop,'TABLE_CLASSIFICATION_OR_FIELD_MAPPING_BLOCKED'):
                    pipeline.prepare({},output,'intra')
                copy.assert_not_called()
            self.assertFalse(output.exists())
    def test_invoice_rows_are_counted_but_never_emitted_to_nonfiscal_executor(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);src,web,gestio=[root/x for x in ('source.sql','web.sql','gestio.sql')]
            dump(src,[('inscripcions',['ID','NOM'],[['1',"'Synthetic'"]]),
                      ('factures',['id','num'],[['4',"'A-2026-4'"]])])
            web.write_text('-- empty\n');gestio.write_text('-- empty\n')
            mapping=root/'map.json';mapping.write_text(json.dumps({'target_primary_keys':{
                'web_dev':{'inscripcions':['ID']},'gestio_dev':{'factures':['id']}}}))
            report=commercial.build(src,web,gestio,root/'out',mapping)
            self.assertEqual(report['by_table']['gestio_dev.factures']['uc011_review_only'],1)
            self.assertFalse(list((root/'out/gestio_dev').glob('*.sql')))
            self.assertEqual(report['rows_missing']['web_dev'],1)
    def test_outputs_inside_any_repository_folder_are_refused(self):
        for folder in ('web','documentacio','scripts'):
            with self.assertRaises(private_io.PrivatePathError):private_io.outside(private_io.REPO/folder/'private.sql')
    def test_inert_projection_is_idempotent_and_extended_target_columns_preserved(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);src,target=root/'src.sql',root/'target.sql'
            dump(src,[('usuaris',['ID','PASSWORD','ROLS'],[['1',"'production-secret'","'0'"]]),
                      ('params',['ID','VALOR'],[['2',"'production-config'"]]),
                      ('motiu_canvi',['ID','ID_INSC'],[['3','77']])])
            dump(target,[('usuaris',['ID','PASSWORD','ROLS'],[['1',"''","'0'"]]),
                         ('params',['ID','VALOR'],[['2',"''"]]),
                         ('motiu_canvi',['ID','ID_INSC','SIF_UUID_EVENT'],[['3','77','NULL']])])
            report=intra.build(src,target,root/'out')
            self.assertEqual(sum(v for k,v in report['counts'].items() if k.endswith(':already_present')),3)
            self.assertFalse(any(k.endswith('conflict_review') for k in report['counts']))
    def test_snapshot_with_source_columns_missing_is_not_reported_as_matching(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);src,web,gestio=[root/x for x in ('source.sql','web.sql','g.sql')]
            dump(src,[('inscripcions',['ID','NOM'],[['1',"'Synthetic'"]])])
            dump(web,[('inscripcions',['ID'],[['1']])]);gestio.write_text('-- empty\n')
            mapping=root/'map.json';mapping.write_text(json.dumps({'target_primary_keys':{'web_dev':{'inscripcions':['ID']},'gestio_dev':{}}}))
            report=commercial.build(src,web,gestio,root/'out',mapping)
            self.assertEqual(report['by_table']['web_dev.inscripcions']['source_columns_absent_in_target_review'],1)
    def test_noop_bundle_needs_no_database(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source=root/'src';source.mkdir()
            origins={k:{'filename':k+'.sql','sha256':'a'*64} for k in ('legacy_gestio','web_dev','gestio_dev')}
            (root/'source_snapshots_2026_10_29.json').write_text(json.dumps({'sources':origins}))
            (root/'verified_pk_map.json').write_text(json.dumps({'target_primary_keys':{'web_dev':{},'gestio_dev':{}}}))
            (source/'delta_report.json').write_text(json.dumps({'input_sha256':{v['filename']:v['sha256'] for v in origins.values()},'sql_files_sha256':{}}))
            self.assertEqual(batch.prepare(source,root/'out',root,100)['rows'],0)
            self.assertTrue(batch.process(root/'out','dry-run',None,0)['no_rows_in_package'])
            manifest=json.loads((root/'out/manifest.json').read_text())
            manifest['unresolved_source_vs_dest_conflicts']={'web_dev.inscripcions':2}
            (root/'out/manifest.json').write_text(json.dumps(manifest))
            self.assertTrue(batch.process(root/'out','dry-run',None,0)['review_required'])
    def test_uc011_handoff_exports_only_the_owner_columns(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);legacy=root/'gestio.sql';sif=root/'sif.sql'
            dump(legacy,[('factures',['id','num','tipus','any','ordre','cif'],[['9',"'A2026/9'","'A'",'2026','9',"'DO_NOT_EXPORT_PERSONAL_FIELD'"]])])
            columns=list(pipeline.UC011_COLUMNS['sif'])
            vals=["'uuid-synthetic'","'key-synthetic'","'A2026/9'","'A'",'2026','9',"'HISTORICAL'","'NO_VERIFACTU'","'MIGRACIO'"]
            dump(sif,[('factura',columns,[vals])])
            archive=root/'sif.zip'
            with zipfile.ZipFile(archive,'w') as z:z.write(sif,arcname='sif.sql')
            report=pipeline.export_uc011(legacy,archive,root/'out')
            self.assertEqual(report['row_counts'],{'legacy':1,'sif':1,'claims':0,'relations':0})
            self.assertFalse(report['ready_for_import'])
            self.assertEqual(report['source_sha256'],{'legacy_gestio':commercial.sha256(legacy),
                                                       'sif_dev':commercial.sha256(archive)})
            self.assertEqual(report['implementation_sha256'][
                'scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py'],
                commercial.sha256(Path(pipeline.__file__)))
            self.assertNotIn('DO_NOT_EXPORT_PERSONAL_FIELD',(root/'out/legacy.csv').read_text())
            plain_report=pipeline.export_uc011(legacy,sif,root/'out-sql')
            self.assertEqual(plain_report['row_counts'],report['row_counts'])
            self.assertEqual(plain_report['files_sha256'],report['files_sha256'])
    def test_uc011_export_rejects_wrong_provenance_before_creating_artifacts(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);legacy=root/'gestio.sql';sif=root/'sif.sql'
            legacy.write_text('-- synthetic legacy\n');sif.write_text('-- synthetic sif\n')
            actual={'legacy_gestio':commercial.sha256(legacy),'sif_dev':commercial.sha256(sif)}
            for source_name in actual:
                with self.subTest(source=source_name):
                    expected={**actual,source_name:'0'*64};output=root/source_name
                    with patch.object(commercial,'dump_rows',side_effect=AssertionError('must reject before parsing')):
                        with self.assertRaisesRegex(commercial.Stop,'UC011_TECHNICAL_SOURCE_SHA_MISMATCH'):
                            pipeline.export_uc011(legacy,sif,output,source_hashes=expected)
                    self.assertFalse(output.exists())
    def test_uc011_export_source_change_blocks_handoff_with_or_without_caller_hashes(self):
        original_rows=commercial.stream_dump_rows
        for source_name in ('legacy_gestio','sif_dev'):
            for supplied_hashes in (False,True):
                with self.subTest(source=source_name,supplied_hashes=supplied_hashes), tempfile.TemporaryDirectory() as tmp:
                    root=Path(tmp);legacy=root/'gestio.sql';sif=root/'sif.sql';output=root/'out'
                    dump(legacy,[('factures',list(pipeline.UC011_COLUMNS['legacy']),
                                  [['9',"'A2026/9'","'A'",'2026','9']])])
                    dump(sif,[('factura',list(pipeline.UC011_COLUMNS['sif']),
                               [["'uuid-synthetic'","'key-synthetic'","'A2026/9'","'A'",'2026','9',
                                 "'HISTORICAL'","'NO_VERIFACTU'","'MIGRACIO'"]])])
                    sources={'legacy_gestio':legacy,'sif_dev':sif}
                    actual={name:commercial.sha256(path) for name,path in sources.items()}
                    def change_after_read(stream,eligible):
                        yield from original_rows(stream,eligible)
                        if 'factura' in eligible:
                            path=sources[source_name]
                            path.write_bytes(path.read_bytes()+b'-- changed during export\n')
                    with patch.object(commercial,'stream_dump_rows',side_effect=change_after_read):
                        with self.assertRaisesRegex(commercial.Stop,'UC011_TECHNICAL_SOURCE_CHANGED_DURING_EXPORT'):
                            pipeline.export_uc011(legacy,sif,output,source_hashes=actual if supplied_hashes else None)
                    self.assertTrue(all((output/(name+'.csv')).is_file() for name in pipeline.UC011_COLUMNS))
                    self.assertFalse((output/'handoff.json').exists())
    def test_separately_pinned_delivery_records_actual_hash_and_rejects_other_bytes(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);a=root/'original.sql';b=root/'alternate.sql'
            a.write_text('-- original\n');b.write_text('-- redelivery\n')
            primary={'filename':a.name,'sha256':commercial.sha256(a),
                     'accepted_alternatives':[{'filename':b.name,'sha256':commercial.sha256(b)}]}
            (root/'source_snapshots_2026_10_29.json').write_text(json.dumps({'sources':{
                'intranet_original':primary,'intra_dev':primary}}))
            with patch.object(pipeline,'HERE',root), \
                    patch.object(pipeline,'POSTFLIGHT_PINS',root/'source_snapshots_2026_10_29.json'):
                hashes=pipeline.validate_inputs({'intranet_original':a,'intra_dev':b},'intra')
                self.assertEqual(hashes['intra_dev'],commercial.sha256(b))
                b.write_text('-- other bytes\n')
                with self.assertRaisesRegex(commercial.Stop,'SOURCE_SNAPSHOT_SHA_MISMATCH'):
                    pipeline.validate_inputs({'intranet_original':a,'intra_dev':b},'intra')
    def test_stream_parser_refuses_truncated_final_tuple(self):
        with self.assertRaises(commercial.Stop):
            list(commercial.stream_dump_rows(io.StringIO("INSERT INTO `x` (`ID`) VALUES\n(1),\n"),{'x'}))

if __name__=='__main__':unittest.main()
