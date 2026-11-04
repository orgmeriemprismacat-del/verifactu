"""Whole original ID-gap composition; never equate gaps with physical absence."""
from contextlib import contextmanager
from copy import deepcopy
import io
import json
from pathlib import Path
import unittest
from unittest.mock import patch

import prepare_four_db_migration as pipeline
import prepare_uc011_material_handoff as material
from test_invoice_preparation_pipeline import invoice_pipeline_fixture, digest
from test_source_archive_invoice_candidates import ordinary
import test_uc011_student_history_handoff as student_fixture


@contextmanager
def global_pipeline_fixture(extra_invoices=None):
    """Keep real four-CSV exporter, admin copier and source candidate producer.

    Original IDs1/2/3; GESTIO already has divergent ID1. SIF has historical
    origin ID2. Thus admin gaps2/3 and SIF ID gaps1/3 have equal counts and
    different identities, exercising exact selection rather than count-only.
    """
    real_export=pipeline.export_uc011
    with invoice_pipeline_fixture() as (root,inputs,hashes,owner,renderer):
        if extra_invoices:
            with inputs['legacy_gestio'].open('a') as handle:
                handle.write('INSERT INTO `factures` ('+', '.join('`'+name+'`' for name in material.INVOICE_COLUMNS)+') VALUES\n')
                handle.write(',\n'.join('('+', '.join(row[name] for name in material.INVOICE_COLUMNS)+')'
                                       for row in extra_invoices)+';\n')
            hashes['legacy_gestio']=digest(inputs['legacy_gestio'])
        data=student_fixture.tables();invoice=data['invoices'][0]
        for field in pipeline.UC011_COLUMNS['sif']:invoice.setdefault(field,"''")
        invoice.update(IDEMPOTENCY_KEY="'SYNTHETIC-EXISTING-SOURCE2'",TIPUS_SERIE="'A'",
                       ANY_FACT='2020',NUM_SEQ='1')
        data['relations'][0].update(SOURCE_TYPE="'HISTORIC_WEB_FACTURES'",SOURCE_ID='2',
                                    RELATION_TYPE="'HISTORIC_LINK'")
        text=student_fixture.dump(data,'sif_dev')
        text+='CREATE TABLE `historical_invoice_legacy_coverage` (\n'+',\n'.join(
            '`'+field+'` varchar(255) NULL' for field in pipeline.UC011_COLUMNS['claims'])+'\n);\n'
        inputs['sif_dev'].write_text(text);hashes['sif_dev']=digest(inputs['sif_dev'])
        material.SNAPSHOTS.write_text(json.dumps({'sources':{
            name:{'filename':path.name,'sha256':hashes[name]} for name,path in inputs.items()}}))
        with patch.object(pipeline,'export_uc011',side_effect=real_export):
            yield root,inputs,hashes,owner,renderer


def read_rows(root,name):
    return [json.loads(raw) for raw in (root/'invoice_source_archive_candidates'/name).read_text().splitlines()]


def reanchor_artifacts(output,report,updates,document_changes=None):
    """Adversarial producer receipt: new hashes alone must not approve cases."""
    document=json.loads((output/report['report_file']).read_text())
    if document_changes:
        document.update(document_changes)
        report.update({key:value for key,value in document_changes.items() if key in report})
    for name,content in updates.items():(output/name).write_text(content)
    for item in document['files']:
        if item['file'] in updates:
            path=output/item['file'];item.update(sha256=digest(path),bytes=path.stat().st_size)
    report['files']=document['files']
    (output/report['report_file']).write_text(json.dumps(document)+'\n')
    report['report_sha256']=digest(output/report['report_file'])
    return report


class FullInvoiceGapPipeline(unittest.TestCase):
    def prepare(self,root,inputs,owner,**options):
        return pipeline.prepare(inputs,root/'prepared',uc011_owner_checkout=owner,
            uc011_owner_ref=material.REVIEWED_PDO_R_OWNER_REF,prepare_invoice_migration=True,
            invoice_candidate_scope='all-sif-id-gaps',**options)

    def test_global_scope_reuses_four_real_CSVs_and_selects_all_exact_ID_gaps(self):
        with global_pipeline_fixture() as (root,inputs,_,owner,_):
            original={name:path.read_bytes() for name,path in inputs.items()}
            summary=self.prepare(root,inputs,owner);out=root/'prepared'
            candidates=read_rows(out,'source-archive-candidates.jsonl');reviews=read_rows(out,'source-archive-review.jsonl')
            self.assertEqual([r['source']['legacy_id'] for r in candidates],[1])
            self.assertEqual([r['source']['legacy_id'] for r in reviews],[3])
            self.assertEqual(summary['administrative_missing_invoice_copy']['counts']['initial_missing_rows'],2)
            raw=(out/'administrative_missing_copy/gestio_dev/factures/batch-00001.jsonl').read_text().splitlines()
            self.assertEqual([dict(zip(r['columns'],r['values']))['id'] for r in map(json.loads,raw)],['2','3'])
            selected=summary['SIF_invoice_identity_gap_selection']
            self.assertEqual((selected['identity_gap_rows'],selected['administrative_missing_ids_in_scope'],
                              selected['identity_gaps_outside_administrative_missing']),(2,1,1))
            self.assertFalse(selected['identity_gap_is_import_approval'])
            self.assertFalse(selected['canonical_number_or_material_reconciliation_performed'])
            self.assertTrue(selected['approved_exclusions_or_existing_number_aliases_not_automatically_imported'])
            self.assertEqual(summary['uc011_source_archive_candidates']['source_authority_profile'],material.SOURCE_ARCHIVE_SIF_GAPS_PROFILE)
            self.assertEqual(summary['uc011_source_archive_candidates']['source_authority_decision'],material.SOURCE_ARCHIVE_SIF_GAPS_DECISION)
            self.assertEqual(summary['invoice_candidate_scope'],'all-sif-id-gaps')
            self.assertFalse(summary['application_allowed']);self.assertFalse(summary['all_target_data_migrated'])
            self.assertFalse(summary['uc011_source_archive_candidates']['ready_for_import'])
            self.assertEqual(summary['uc011_source_archive_candidates']['excluded_from_SIF_rows'],0)
            self.assertEqual((out/'invoice_source_archive_candidates/source-archive-exclusions.jsonl').read_bytes(),b'')
            self.assertEqual(summary['nonfiscal_batches'],{'batches':0,'rows':0,'targets':0})
            self.assertEqual((len(summary['implementation_sha256']),len(summary['contract_sha256'])),(59,57))
            self.assertEqual(original,{name:path.read_bytes() for name,path in inputs.items()})

    def test_default_admin_scope_keeps_old_profile_and_has_no_global_selection(self):
        with global_pipeline_fixture() as (root,inputs,_,owner,_):
            summary=pipeline.prepare(inputs,root/'prepared',uc011_owner_checkout=owner,
                uc011_owner_ref=material.REVIEWED_PDO_R_OWNER_REF,prepare_invoice_migration=True)
            self.assertEqual([r['source']['legacy_id'] for r in read_rows(root/'prepared','source-archive-candidates.jsonl')],[2])
            self.assertEqual(summary['uc011_source_archive_candidates']['source_authority_profile'],material.SOURCE_ARCHIVE_PROFILE)
            for key in ('invoice_candidate_scope','SIF_invoice_identity_gap_selection'):self.assertNotIn(key,summary)
            report=json.loads((root/'prepared/invoice_source_archive_candidates/source-archive-candidates-report.json').read_text())
            self.assertNotIn('SIF_identity_gap_selection',report)
            self.assertNotIn('excluded_from_SIF_rows',report)
            self.assertNotIn('approved_exclusion_policy',report)
            self.assertFalse((root/'prepared/invoice_source_archive_candidates/source-archive-exclusions.jsonl').exists())

    def sl_original(self):
        return ordinary(4,entitat="'SL'",any='2015',num="'A2015/4'",ordre='4',
            data="'2015-01-02 03:04:05'",data_pagament="'2015-01-01 00:00:00'")

    def test_approved_SL_original_remains_in_GESTIO_copy_and_has_no_SIF_payload(self):
        with global_pipeline_fixture([self.sl_original()]) as (root,inputs,_,owner,_):
            summary=self.prepare(root,inputs,owner);out=root/'prepared'
            excluded=read_rows(out,'source-archive-exclusions.jsonl')
            self.assertEqual(len(excluded),1);item=excluded[0]
            self.assertEqual(item['source']['legacy_id'],4)
            self.assertEqual(set(item['source']['invoice']),set(material.INVOICE_COLUMNS))
            policy=material._archive_sif_exclusion_policy()
            self.assertEqual(item['status'],'EXCLUDED_FROM_SIF_KEEP_GESTIO')
            self.assertEqual(item['exclusion_code'],policy['code'])
            self.assertEqual(item['exclusion_authority_decision'],policy['authority_decision'])
            self.assertEqual(item['exclusion_authority_sha256'],policy['authority_sha256'])
            self.assertEqual(item['gestio_custody_action'],'PRESERVE_ORIGINAL_RECORD_WITH_EXISTING_ADMINISTRATIVE_MIGRATOR')
            for key in ('candidate_input','candidate_input_file'):self.assertNotIn(key,item)
            for key in ('new_fiscal_eligibility_asserted','reviewer_or_human_approval_invented','ready_for_import','fully_reconciled','application_allowed'):
                self.assertFalse(item[key])
            candidates=read_rows(out,'source-archive-candidates.jsonl');reviews=read_rows(out,'source-archive-review.jsonl')
            self.assertEqual({x['source']['legacy_id'] for x in candidates+reviews+excluded},{1,3,4})
            self.assertEqual({x['source']['legacy_id'] for x in candidates+reviews},{1,3})
            report=summary['uc011_source_archive_candidates']
            self.assertEqual((report['selected_missing_rows'],report['ordinary_candidate_rows'],report['review_rows'],report['excluded_from_SIF_rows']),(3,1,1,1))
            raw=(out/'administrative_missing_copy/gestio_dev/factures/batch-00001.jsonl').read_text().splitlines()
            self.assertEqual([dict(zip(x['columns'],x['values']))['id'] for x in map(json.loads,raw)],['2','3','4'])

    def test_exclusion_cells_authority_and_payload_forgery_cannot_be_reanchored(self):
        real=material.prepare_source_archive_candidates
        for change in ('issuer','year','subtype','code','authority','authority_sha','custody','payload','policy'):
            with self.subTest(change=change),global_pipeline_fixture([self.sl_original()]) as (root,inputs,_,owner,_):
                def forged(*args,**kwargs):
                    report=real(*args,**kwargs);out=args[4]
                    row=json.loads((out/'source-archive-exclusions.jsonl').read_text())
                    if change=='issuer':row['source']['invoice']['entitat']='Asso'
                    elif change=='year':row['source']['invoice']['any']=2016
                    elif change=='subtype':row['source']['invoice']['tipus']='R'
                    elif change=='code':row['exclusion_code']='OTHER'
                    elif change=='authority':row['exclusion_authority_decision']='OTHER'
                    elif change=='authority_sha':row['exclusion_authority_sha256']='0'*64
                    elif change=='custody':row['gestio_custody_action']='DROP_FROM_ORIGINAL'
                    elif change=='payload':row['candidate_input']={'legacy_id':4}
                    changes=None
                    if change=='policy':changes={'approved_exclusion_policy':{'code':'SL_2015_ORIGINAL_ARCHIVE_GESTIO_ONLY','authority_decision':material.SOURCE_ARCHIVE_SIF_GAPS_DECISION,'authority_sha256':'0'*64}}
                    return reanchor_artifacts(out,report,{'source-archive-exclusions.jsonl':material.json_text(row)},changes)
                with patch.object(material,'prepare_source_archive_candidates',side_effect=forged):
                    with self.assertRaises(pipeline.commercial.Stop):self.prepare(root,inputs,owner)
                self.assertFalse((root/'prepared/preparation_report.json').exists())

    def test_same_count_exclusion_swap_cannot_hide_an_eligible_case_in_review(self):
        real=material.prepare_source_archive_candidates
        with global_pipeline_fixture([self.sl_original()]) as (root,inputs,_,owner,_):
            def forged(*args,**kwargs):
                report=real(*args,**kwargs);out=args[4]
                excluded=json.loads((out/'source-archive-exclusions.jsonl').read_text())
                reviewed=json.loads((out/'source-archive-review.jsonl').read_text())
                excluded['source'],reviewed['source']=reviewed['source'],excluded['source']
                return reanchor_artifacts(out,report,{
                    'source-archive-exclusions.jsonl':material.json_text(excluded),
                    'source-archive-review.jsonl':material.json_text(reviewed)},
                    {'rectification_review_rows':0,'ordinary_review_rows':1})
            with patch.object(material,'prepare_source_archive_candidates',side_effect=forged):
                with self.assertRaisesRegex(pipeline.commercial.Stop,'EXCLUSION_PARTITION_CHANGED'):
                    self.prepare(root,inputs,owner)
            self.assertFalse((root/'prepared/preparation_report.json').exists())

    def test_global_preflight_qualifies_only_source_profile_without_producing_CSVs(self):
        with global_pipeline_fixture() as (root,inputs,_,owner,_), \
                patch.object(material,'prepare_source_archive_candidates',side_effect=AssertionError('NO_ROWS')), \
                patch.object(pipeline.private_io,'directory',side_effect=AssertionError('NO_OUTPUT')):
            context=pipeline.source_preflight(inputs,uc011_owner_checkout=owner,
                uc011_owner_ref=material.REVIEWED_PDO_R_OWNER_REF,prepare_invoice_migration=True,
                invoice_candidate_scope='all-sif-id-gaps')
            public=pipeline.source_preflight_summary(context,'all')
            profile=public['invoice_migration_preparation']
            self.assertEqual(profile['source_authority_profile'],material.SOURCE_ARCHIVE_SIF_GAPS_PROFILE)
            self.assertEqual(profile['invoice_candidate_scope'],'all-sif-id-gaps')
            self.assertFalse(public['row_deltas_generated']);self.assertFalse(public['owner_code_invoked'])
            self.assertNotIn(str(root),json.dumps(public))

    def test_API_scope_cannot_enable_invoice_preparation_or_other_domains_implicitly(self):
        variants=[{'invoice_candidate_scope':'all-sif-id-gaps'},
                  {'prepare_invoice_migration':True,'invoice_candidate_scope':'wrong'},
                  {'prepare_invoice_migration':True,'invoice_candidate_scope':'all-sif-id-gaps','scope':'intra'}]
        for options in variants:
            with self.subTest(options=options),global_pipeline_fixture() as (root,inputs,_,owner,_):
                for entrypoint in ('prepare','source_preflight'):
                    named={'uc011_owner_checkout':owner,'uc011_owner_ref':material.REVIEWED_PDO_R_OWNER_REF,**options}
                    with self.assertRaises(pipeline.commercial.Stop):
                        if entrypoint=='prepare':pipeline.prepare(inputs,root/'blocked',**named)
                        else:pipeline.source_preflight(inputs,**named)
                self.assertFalse((root/'blocked').exists())

    def test_CLI_rejects_explicit_scope_without_preparation_or_in_wrong_mode(self):
        variants=[['--invoice-candidate-scope','administrative-missing'],
                  ['--invoice-candidate-scope=all-sif-id-gaps'],
                  ['--prepare-invoice-migration','--invoice-candidate-scope','all-sif-id-gaps','--scope','intra'],
                  ['--prepare-invoice-migration','--invoice-candidate-scope','all-sif-id-gaps','--mode','postflight'],
                  ['--prepare-invoice-migration','--invoice-candidate-scope','all-sif-id-gaps','--mode','verify-package']]
        for args in variants:
            with self.subTest(args=args),patch('sys.stderr',new_callable=io.StringIO), \
                    patch.object(pipeline,'source_preflight',side_effect=AssertionError('MUST_REJECT_EARLY')):
                self.assertEqual(pipeline.main([*args,'--source-dir','/not/read','--out-private','/not/created']),2)

    def test_CLI_forwards_explicit_global_scope_to_prepare_and_preflight(self):
        for mode in ('prepare','preflight'):
            with self.subTest(mode=mode),global_pipeline_fixture() as (root,_,_,owner,_), \
                    patch('sys.stdout',new_callable=io.StringIO) as stdout:
                args=['--mode',mode,'--source-dir',str(root),'--out-private',str(root/'prepared'),
                      '--uc011-owner-checkout',str(owner),'--uc011-owner-ref',material.REVIEWED_PDO_R_OWNER_REF,
                      '--prepare-invoice-migration','--invoice-candidate-scope','all-sif-id-gaps']
                self.assertEqual(pipeline.main(args),0)
                public=json.loads(stdout.getvalue());self.assertNotIn(str(root),json.dumps(public))
                self.assertEqual((root/'prepared/preparation_report.json').exists(),mode=='prepare')

    def test_same_count_substitution_duplicate_or_payload_ID_cannot_be_reanchored(self):
        real=material.prepare_source_archive_candidates
        for change in ('out_of_scope_id','duplicate_id','payload_id','boolean_id'):
            with self.subTest(change=change),global_pipeline_fixture() as (root,inputs,_,owner,_):
                def forged(*args,**kwargs):
                    report=deepcopy(real(*args,**kwargs));out=args[4]
                    candidate=json.loads((out/'source-archive-candidates.jsonl').read_text())
                    review=json.loads((out/'source-archive-review.jsonl').read_text())
                    if change=='out_of_scope_id':
                        candidate['source']['legacy_id']=candidate['source']['invoice']['id']=2
                        candidate['candidate_input']['legacy_id']=2
                    elif change=='duplicate_id':
                        review['source']['legacy_id']=review['source']['invoice']['id']=1
                    elif change=='payload_id':candidate['candidate_input']['legacy_id']=2
                    else:candidate['source']['legacy_id']=candidate['source']['invoice']['id']=True
                    updates={'source-archive-candidates.jsonl':material.json_text(candidate),
                             'source-archive-review.jsonl':material.json_text(review),
                             candidate['candidate_input_file']:material.json_text(candidate['candidate_input'])}
                    return reanchor_artifacts(out,report,updates)
                with patch.object(material,'prepare_source_archive_candidates',side_effect=forged):
                    with self.assertRaisesRegex(pipeline.commercial.Stop,'EXACT_ID_SCOPE_CHANGED'):
                        self.prepare(root,inputs,owner)
                self.assertFalse((root/'prepared/preparation_report.json').exists())

    def test_selection_descriptor_or_bound_technical_CSV_drift_cannot_publish(self):
        real=material.prepare_source_archive_candidates
        for change in ('descriptor','CSV'):
            with self.subTest(change=change),global_pipeline_fixture() as (root,inputs,_,owner,_):
                def forged(*args,**kwargs):
                    report=real(*args,**kwargs);out=args[4]
                    if change=='CSV':
                        with (kwargs['technical_handoff_dir']/'relations.csv').open('a') as handle:handle.write('\n')
                    else:
                        path=out/report['report_file'];doc=json.loads(path.read_text())
                        doc['SIF_identity_gap_selection']['identity_gap_rows']+=1
                        path.write_text(json.dumps(doc)+'\n');report['report_sha256']=digest(path)
                    return report
                with patch.object(material,'prepare_source_archive_candidates',side_effect=forged):
                    with self.assertRaises(Exception):self.prepare(root,inputs,owner)
                self.assertFalse((root/'prepared/preparation_report.json').exists())

    def test_late_global_artifact_change_withdraws_owned_final_marker(self):
        with global_pipeline_fixture() as (root,inputs,_,owner,_):
            original=pipeline.os.link
            def changed(source,target,*args,**kwargs):
                result=original(source,target,*args,**kwargs)
                if target=='preparation_report.json':
                    with (root/'prepared/invoice_source_archive_candidates/source-archive-review.jsonl').open('a') as handle:handle.write('{}\n')
                return result
            with patch.object(pipeline.os,'link',side_effect=changed):
                with self.assertRaisesRegex(pipeline.commercial.Stop,'GENERATED_OUTPUT'):
                    self.prepare(root,inputs,owner)
            self.assertFalse((root/'prepared/preparation_report.json').exists())


if __name__=='__main__':unittest.main()
