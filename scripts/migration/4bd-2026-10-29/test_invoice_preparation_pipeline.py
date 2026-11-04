"""Opt-in invoice composition: real offline producers, exact bindings, no import."""
from contextlib import contextmanager, ExitStack
from copy import deepcopy
import hashlib
import io
import json
from pathlib import Path
import socket
import sys
import unittest
from unittest.mock import patch

import prepare_four_db_migration as pipeline
import prepare_uc011_material_handoff as material
import reconcile_administrative_invoice_history as administrative
from test_admin_invoice_copy import TYPES
from test_administrative_invoice_history import dump as invoice_dump
import test_preparation_pipeline as pipeline_fixtures
from test_source_archive_invoice_candidates import ordinary
from test_uc011_material_handoff import reviewed_pdo_r_owner_fixture
from test_uc011_student_history_handoff import fixture as history_fixture


def digest(path):return hashlib.sha256(path.read_bytes()).hexdigest()


@contextmanager
def invoice_pipeline_fixture():
    """Reuse other pipeline fixtures; keep both new producers and bindings real."""
    real_material_prepare=material.prepare;real_owner=material.owner_contract
    with history_fixture() as (root,gestio,sif,_),ExitStack() as stack:
        old=ordinary(1,observacions="'protected original note'")
        long=ordinary(2,concepte2="'"+'Àrea 日本 '*40+"'")
        rectification=ordinary(3,tipus="'R'",num="'R2026/3'",ordre='3',**{'import':'-125.50'})
        addition=root/'invoice-structure.sql'
        invoice_dump(addition,[old,long,rectification],types=TYPES)
        gestio.write_text(gestio.read_text()+addition.read_text())
        helper=pipeline_fixtures.PreparationTests(methodName='runTest')
        inputs,hashes=helper._full_sources(root,gestio,sif)
        target=inputs['gestio_dev']
        invoice_dump(target,[{**old,'observacions':"'protected existing value'"}],types=TYPES)
        hashes['gestio_dev']=digest(target)
        pins=root/'invoice-source-pins.json'
        pins.write_text(json.dumps({'sources':{name:{'filename':path.name,'sha256':hashes[name]}
                                             for name,path in inputs.items()}}))
        helper._minimal_pipeline(stack,inputs,hashes)
        stack.enter_context(patch.object(material,'prepare',side_effect=real_material_prepare))
        stack.enter_context(patch.object(material,'owner_contract',side_effect=real_owner))
        stack.enter_context(patch.object(material,'SNAPSHOTS',pins))
        stack.enter_context(patch.object(administrative,'PINS',pins))
        stack.enter_context(patch.object(pipeline.student_history,'PINS',pins))
        stack.enter_context(patch.object(pipeline,'POSTFLIGHT_PINS',pins))
        def reconcile(inputs,hashes,out):
            # Alias-specific SIF fixtures are independent of these raw copies.
            return administrative.reconcile(inputs['legacy_gestio'],inputs['gestio_dev'],
                hashes['gestio_dev'],out/'administrative_invoice_history')
        stack.enter_context(patch.object(pipeline,'prepare_administrative_history_review',side_effect=reconcile))
        renderer=root/'reviewed-source-renderer.php'
        renderer.write_text('<?php /* synthetic immutable reference: never execute */\n')
        stack.enter_context(patch.object(material,'SOURCE_ARCHIVE_RENDERER',str(renderer)))
        stack.enter_context(patch.object(material,'SOURCE_ARCHIVE_RENDERER_SHA256',digest(renderer)))
        for owner,name in ((socket,'create_connection'),(socket.socket,'connect'),(socket.socket,'connect_ex')):
            stack.enter_context(patch.object(owner,name,side_effect=AssertionError('CONNECTION_FORBIDDEN')))
        with reviewed_pdo_r_owner_fixture(root) as owner:
            yield root,inputs,hashes,owner,renderer


class InvoicePreparationPipeline(unittest.TestCase):
    def prepare(self,root,inputs,owner,**options):
        return pipeline.prepare(inputs,root/'prepared',uc011_owner_checkout=owner,
            uc011_owner_ref=material.REVIEWED_PDO_R_OWNER_REF,**options)

    def test_default_does_not_call_new_producers_or_change_generic_batch_profile(self):
        with invoice_pipeline_fixture() as (root,inputs,_,owner,_), \
                patch.object(administrative,'prepare_missing_copy',side_effect=AssertionError('OPT_IN_REQUIRED')), \
                patch.object(material,'prepare_source_archive_candidates',side_effect=AssertionError('OPT_IN_REQUIRED')):
            summary=self.prepare(root,inputs,owner)
            self.assertNotIn('administrative_missing_invoice_copy',summary)
            self.assertNotIn('uc011_source_archive_candidates',summary)
            self.assertFalse((root/'prepared/administrative_missing_copy').exists())
            self.assertFalse((root/'prepared/invoice_source_archive_candidates').exists())
            manifest=json.loads((root/'prepared/batches/manifest.json').read_text())
            self.assertEqual(manifest['format'],'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1')

    def test_opt_in_composes_real_producers_and_preserves_all_import_gates(self):
        with invoice_pipeline_fixture() as (root,inputs,hashes,owner,_):
            before={name:path.read_bytes() for name,path in inputs.items()}
            summary=self.prepare(root,inputs,owner,prepare_invoice_migration=True)
            copy=summary['administrative_missing_invoice_copy'];candidates=summary['uc011_source_archive_candidates']
            self.assertEqual(copy['counts']['initial_missing_rows'],2)
            self.assertEqual(copy['counts']['preserved_initial_divergent_rows'],1)
            self.assertEqual((candidates['selected_missing_rows'],candidates['ordinary_candidate_rows'],
                              candidates['rectification_review_rows']),(2,1,1))
            self.assertFalse(copy['application_allowed']);self.assertFalse(copy['SIF_connection_or_import_authorized'])
            self.assertFalse(candidates['ready_for_import']);self.assertFalse(candidates['fully_reconciled'])
            self.assertFalse(candidates['application_allowed']);self.assertFalse(candidates['owner_PHP_executed_by_generator'])
            self.assertFalse(summary['uc011_implementation_limits']['material_conciliation_complete'])
            self.assertFalse(summary['full_package_certified_complete']);self.assertFalse(summary['application_allowed'])
            self.assertEqual(summary['nonfiscal_batches'],{'batches':0,'rows':0,'targets':0})
            self.assertEqual((len(summary['implementation_sha256']),len(summary['contract_sha256'])),(59,56))
            self.assertEqual(before,{name:path.read_bytes() for name,path in inputs.items()})
            self.assertEqual(summary['source_sha256'],hashes)
            inventory=summary['generated_artifacts']['files']
            for name in ('administrative_missing_copy/manifest.json',
                         'administrative_missing_copy/gestio_dev/factures/batch-00001.jsonl',
                         'invoice_source_archive_candidates/source-archive-candidates-report.json',
                         'invoice_source_archive_candidates/source-archive-candidates.jsonl',
                         'invoice_source_archive_candidates/source-archive-review.jsonl',
                         'invoice_source_archive_candidates/payload-inputs/case-00001.json'):
                self.assertEqual(inventory[name]['sha256'],digest(root/'prepared'/name))
            row=json.loads((root/'prepared/invoice_source_archive_candidates/source-archive-candidates.jsonl').read_text())
            self.assertEqual(row['candidate_input']['lines'][0]['detail'],'Àrea 日本 '*40)
            self.assertEqual(row['candidate_input']['payment_status'],'UNKNOWN')
            self.assertEqual(row['candidate_input_file'],'payload-inputs/case-00001.json')
            self.assertEqual(json.loads((root/'prepared/invoice_source_archive_candidates'/
                row['candidate_input_file']).read_text()),row['candidate_input'])
            raw=json.loads((root/'prepared/administrative_missing_copy/gestio_dev/factures/batch-00001.jsonl').read_text().splitlines()[0])
            self.assertEqual(dict(zip(raw['columns'],raw['values']))['id'],'2')

    def test_preflight_qualifies_profile_without_output_rows_or_owner_execution(self):
        with invoice_pipeline_fixture() as (root,inputs,_,owner,_), \
                patch.object(administrative,'prepare_missing_copy',side_effect=AssertionError('PREFLIGHT_ONLY')), \
                patch.object(material,'prepare_source_archive_candidates',side_effect=AssertionError('PREFLIGHT_ONLY')), \
                patch.object(pipeline.private_io,'directory',side_effect=AssertionError('NO_OUTPUT')):
            context=pipeline.source_preflight(inputs,uc011_owner_checkout=owner,
                uc011_owner_ref=material.REVIEWED_PDO_R_OWNER_REF,prepare_invoice_migration=True)
            public=pipeline.source_preflight_summary(context,'all')
            self.assertEqual(public['invoice_migration_preparation']['source_authority_profile'],material.SOURCE_ARCHIVE_PROFILE)
            self.assertFalse(public['private_output_created']);self.assertFalse(public['owner_code_invoked'])
            self.assertNotIn(str(root),json.dumps(public));self.assertNotIn('SYNTHETIC',json.dumps(public))
            self.assertFalse((root/'prepared').exists())

    def test_invalid_boolean_scope_or_owner_blocks_before_output(self):
        for options in ({'prepare_invoice_migration':1},{'prepare_invoice_migration':'yes'},
                        {'prepare_invoice_migration':True,'scope':'intra'},
                        {'prepare_invoice_migration':True,'uc011_owner_ref':'b'*40},
                        {'prepare_invoice_migration':True,'uc011_owner_checkout':None}):
            with self.subTest(options=options),invoice_pipeline_fixture() as (root,inputs,_,owner,_):
                kwargs={'uc011_owner_checkout':owner,'uc011_owner_ref':material.REVIEWED_PDO_R_OWNER_REF,**options}
                with self.assertRaises(Exception):pipeline.prepare(inputs,root/'blocked',**kwargs)
                self.assertFalse((root/'blocked').exists())

    def test_renderer_and_owner_profile_rechecked_before_final_publication(self):
        for change in ('renderer','owner'):
            with self.subTest(change=change),invoice_pipeline_fixture() as (root,inputs,_,owner,renderer):
                context=pipeline.source_preflight(inputs,uc011_owner_checkout=owner,
                    uc011_owner_ref=material.REVIEWED_PDO_R_OWNER_REF,prepare_invoice_migration=True)
                path=renderer if change=='renderer' else owner/material.OWNER_ADAPTER_PATH
                path.write_bytes(path.read_bytes()+b'changed')
                with self.assertRaises(Exception):
                    pipeline.verify_source_preflight(context,inputs,'all',owner,material.REVIEWED_PDO_R_OWNER_REF)

    def test_bad_copy_descriptor_counts_or_approval_cannot_publish(self):
        real=administrative.prepare_missing_copy
        for key in ('source_count','approval','file_hash','source_hash','implementation'):
            with self.subTest(key=key),invoice_pipeline_fixture() as (root,inputs,_,owner,_):
                def forged(*args,**kwargs):
                    report=deepcopy(real(*args,**kwargs))
                    if key=='source_count':report['counts']['source_rows']+=1
                    elif key=='approval':report['SIF_connection_or_import_authorized']=True
                    elif key=='source_hash':report['source_sha256']['legacy_gestio']='0'*64
                    elif key=='implementation':report['implementation_sha256']={}
                    else:report['files_sha256']['manifest.json']='0'*64
                    return report
                with patch.object(administrative,'prepare_missing_copy',side_effect=forged):
                    with self.assertRaises(pipeline.commercial.Stop):self.prepare(root,inputs,owner,prepare_invoice_migration=True)
                self.assertFalse((root/'prepared/preparation_report.json').exists())

    def test_copy_manifest_source_alias_or_changed_implementation_cannot_be_reanchored(self):
        real=administrative.prepare_missing_copy
        for key in ('source_paths','source_sha256','implementation_sha256'):
            with self.subTest(key=key),invoice_pipeline_fixture() as (root,inputs,_,owner,_):
                def forged(*args,**kwargs):
                    report=real(*args,**kwargs);path=args[3]/'manifest.json';document=json.loads(path.read_text())
                    if key=='source_paths':document[key]['gestio_dev']=str(inputs['legacy_gestio'])
                    elif key=='source_sha256':document[key]['legacy_gestio']='0'*64
                    else:document[key]={}
                    path.write_text(json.dumps(document)+'\n')
                    report['manifest_sha256']=report['files_sha256']['manifest.json']=digest(path)
                    report['files_bytes']['manifest.json']=path.stat().st_size
                    return report
                with patch.object(administrative,'prepare_missing_copy',side_effect=forged):
                    with self.assertRaisesRegex(pipeline.commercial.Stop,'MANIFEST_CHANGED'):
                        self.prepare(root,inputs,owner,prepare_invoice_migration=True)
                self.assertFalse((root/'prepared/preparation_report.json').exists())

    def test_candidate_source_or_approval_cannot_be_reanchored(self):
        real=material.prepare_source_archive_candidates
        for key in ('source_sha256','ready_for_import','owner_PHP_executed_by_generator','selected_missing_rows'):
            with self.subTest(key=key),invoice_pipeline_fixture() as (root,inputs,_,owner,_):
                def forged(*args,**kwargs):
                    report=real(*args,**kwargs);path=args[4]/report['report_file'];document=json.loads(path.read_text())
                    document[key]='0'*64 if key=='source_sha256' else 3 if key=='selected_missing_rows' else True
                    report[key]=document[key];path.write_text(json.dumps(document)+'\n');report['report_sha256']=digest(path)
                    return report
                with patch.object(material,'prepare_source_archive_candidates',side_effect=forged):
                    with self.assertRaises(pipeline.commercial.Stop):self.prepare(root,inputs,owner,prepare_invoice_migration=True)
                self.assertFalse((root/'prepared/preparation_report.json').exists())

    def test_candidate_descriptor_or_output_tamper_cannot_publish(self):
        real=material.prepare_source_archive_candidates
        for change in ('descriptor','payload','extra','flat_payload','reanchored_flat_payload'):
            with self.subTest(change=change),invoice_pipeline_fixture() as (root,inputs,_,owner,_):
                def forged(*args,**kwargs):
                    report=real(*args,**kwargs)
                    if change=='descriptor':report['ordinary_candidate_rows']+=1
                    elif change=='payload':(args[4]/'source-archive-candidates.jsonl').write_text('{}\n')
                    elif change=='flat_payload':(args[4]/'payload-inputs/case-00001.json').write_text('{}\n')
                    elif change=='reanchored_flat_payload':
                        flat=args[4]/'payload-inputs/case-00001.json';flat.write_text('{}\n')
                        report_path=args[4]/report['report_file'];document=json.loads(report_path.read_text())
                        for item in document['files']:
                            if item['file']=='payload-inputs/case-00001.json':
                                item.update(sha256=digest(flat),bytes=flat.stat().st_size)
                        report['files']=document['files'];report_path.write_text(json.dumps(document)+'\n')
                        report['report_sha256']=digest(report_path)
                    else:(args[4]/'unregistered.json').write_text('{}\n')
                    return report
                with patch.object(material,'prepare_source_archive_candidates',side_effect=forged):
                    with self.assertRaises(pipeline.commercial.Stop):self.prepare(root,inputs,owner,prepare_invoice_migration=True)
                self.assertFalse((root/'prepared/preparation_report.json').exists())

    def test_late_new_artifact_changes_withdraw_final_marker(self):
        names=('administrative_missing_copy/manifest.json',
               'administrative_missing_copy/gestio_dev/factures/batch-00001.jsonl',
               'invoice_source_archive_candidates/source-archive-candidates-report.json',
               'invoice_source_archive_candidates/source-archive-review.jsonl',
               'invoice_source_archive_candidates/payload-inputs/case-00001.json')
        for name in names:
            with self.subTest(name=name),invoice_pipeline_fixture() as (root,inputs,_,owner,_):
                real_link=pipeline.os.link
                def changed_link(source,target,*args,**kwargs):
                    result=real_link(source,target,*args,**kwargs)
                    if target=='preparation_report.json':
                        with (root/'prepared'/name).open('ab') as handle:handle.write(b'changed')
                    return result
                with patch.object(pipeline.os,'link',side_effect=changed_link):
                    with self.assertRaisesRegex(pipeline.commercial.Stop,'GENERATED_OUTPUT'):
                        self.prepare(root,inputs,owner,prepare_invoice_migration=True)
                self.assertFalse((root/'prepared/preparation_report.json').exists())

    def test_CLI_opt_in_only_prepare_or_preflight_all_scope(self):
        for mode,scope in [('postflight','all'),('verify-package','all'),('prepare','intra'),('preflight','intra')]:
            with self.subTest(mode=mode,scope=scope),patch('sys.stderr',new_callable=io.StringIO), \
                    patch.object(pipeline,'prepare',side_effect=AssertionError('MODE_BLOCKED')):
                code=pipeline.main(['--mode',mode,'--scope',scope,'--prepare-invoice-migration',
                                    '--source-dir','/not/read','--out-private','/not/created'])
                self.assertEqual(code,2)

    def test_CLI_forwards_opt_in_to_shared_preflight_and_prepare(self):
        for mode in ('prepare','preflight'):
            with self.subTest(mode=mode),invoice_pipeline_fixture() as (root,inputs,_,owner,_):
                args=['--mode',mode,'--source-dir',str(root),'--out-private',str(root/'prepared'),
                      '--uc011-owner-checkout',str(owner),'--uc011-owner-ref',material.REVIEWED_PDO_R_OWNER_REF,
                      '--prepare-invoice-migration']
                with patch.object(pipeline,'source_preflight',wraps=pipeline.source_preflight) as preflight, \
                        patch('sys.stdout',new_callable=io.StringIO) as stdout:
                    self.assertEqual(pipeline.main(args),0)
                self.assertTrue(preflight.call_args.kwargs['prepare_invoice_migration'])
                public=json.loads(stdout.getvalue());self.assertNotIn(str(root),json.dumps(public))
                self.assertFalse(public['full_package_certified_complete'])
                self.assertEqual((root/'prepared/preparation_report.json').exists(),mode=='prepare')


if __name__=='__main__':unittest.main()
