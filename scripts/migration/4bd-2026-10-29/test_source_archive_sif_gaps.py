"""Full historical identity-gap scope, separate from the GESTIO-only delta."""
from contextlib import contextmanager
import json
from pathlib import Path
import unittest
from unittest.mock import patch

import prepare_uc011_material_handoff as material
import prepare_uc011_rectification_handoff as technical
from test_source_archive_invoice_candidates import ordinary, digest, read_rows
from test_uc011_rectification_handoff import prepared, sif_row, relation


@contextmanager
def full_archive_fixture(rows=None,administrative_ids=(8,),relations=None,sif=None):
    records=rows if rows is not None else [ordinary(7),ordinary(8),
        ordinary(9,tipus="'R'",num="'R2026/9'",**{'import':'-125.50'})]
    links=[relation(source_id='7',RELATION_TYPE='HISTORIC_LINK')] if relations is None else relations
    with prepared(invoices=records,relations=links,sif=sif) as (root,mat,tech,owner,_):
        index=root/'administrative_invoice_history_review.jsonl'
        index.write_text(''.join(json.dumps({'review_kind':'ORIGINAL_ID_ABSENT_IN_TARGET',
            'raw_pk':{'id':str(ident)}})+'\n' for ident in administrative_ids))
        report=root/'administrative.json'
        report.write_text(json.dumps({'format':'PRISMA_ADMINISTRATIVE_INVOICE_HISTORY_RECONCILIATION_V1',
            'source_sha256':{'legacy_gestio':json.loads((mat/'manifest.json').read_text())['source_sha256']},
            'original_columns':list(material.INVOICE_COLUMNS),'original_pk':['id'],
            'totals':{'missing_rows':len(administrative_ids)},
            'private_review_jsonl':{'file':index.name,'sha256':digest(index),
                'bytes':index.stat().st_size,'records':len(administrative_ids)}}))
        renderer=root/'renderer.php';renderer.write_text('<?php /* synthetic immutable renderer */\n')
        with patch.object(material,'SOURCE_ARCHIVE_RENDERER_SHA256',digest(renderer)):
            args=(mat,digest(mat/'manifest.json'),report,digest(report),root/'global-archive')
            kw={'owner_checkout':owner,'owner_ref':material.REVIEWED_PDO_R_OWNER_REF,
                'source_authority_profile':material.SOURCE_ARCHIVE_SIF_GAPS_PROFILE,
                'renderer_path':renderer,'technical_handoff_dir':tech,
                'expected_technical_handoff_sha256':digest(tech/'handoff.json')}
            yield root,args,kw


def change_technical(kw,name,rows):
    root=kw['technical_handoff_dir'];path=root/(name+'.csv')
    path.write_text(technical._csv_text(technical.TECHNICAL_FIELDS[name],rows),newline='')
    descriptor=root/'handoff.json';doc=json.loads(descriptor.read_text())
    doc['files_sha256'][name]=digest(path);doc['row_counts'][name]=len(rows)
    descriptor.write_text(json.dumps(doc));kw['expected_technical_handoff_sha256']=digest(descriptor)


class SourceArchiveSifGaps(unittest.TestCase):
    def test_approved_SL_cohort_is_explicitly_excluded_and_source_is_preserved(self):
        rows=[ordinary(7),ordinary(8,entitat="'SL'",any='2015',num="'A2015/8'"),ordinary(9)]
        with full_archive_fixture(rows=rows) as (_,args,kw):
            result=material.prepare_source_archive_candidates(*args,**kw)
            self.assertEqual((result['selected_missing_rows'],result['ordinary_candidate_rows'],
                result['review_rows'],result['excluded_from_SIF_rows']),(2,1,0,1))
            excluded=read_rows(args[4],'source-archive-exclusions.jsonl')
            self.assertEqual(len(excluded),1);case=excluded[0]
            self.assertEqual(case['status'],'EXCLUDED_FROM_SIF_KEEP_GESTIO')
            self.assertEqual(case['exclusion_authority_sha256'],material._archive_sif_exclusion_policy()['authority_sha256'])
            self.assertEqual(case['exclusion_code'],'SL_2015_ORIGINAL_ARCHIVE_GESTIO_ONLY')
            original=[json.loads(line)['source'] for p in args[0].rglob('*.jsonl')
                for line in p.read_text().splitlines() if json.loads(line).get('source',{}).get('legacy_id')==8]
            self.assertEqual(len(original),1);self.assertEqual(case['source'],original[0])
            self.assertEqual(len(case['source']['invoice']),24)
            for key in ('candidate_input','candidate_input_file','reviewer_id'):self.assertNotIn(key,case)
            for key in ('application_allowed','ready_for_import','new_fiscal_eligibility_asserted'):
                self.assertIs(case[key],False)

    def test_SL_exclusion_is_not_extended_to_other_years_types_or_issuer_tokens(self):
        variants=[{'entitat':"'SL'",'any':'2016','num':"'A2016/8'"},
            {'entitat':"'SL'",'any':'2015','num':"'R2015/8'",'tipus':"'R'"},
            {'entitat':"''",'any':'2015','num':"'A2015/8'"},
            {'entitat':"'SL '",'any':'2015','num':"'A2015/8'"}]
        for fields in variants:
            with self.subTest(fields=fields),full_archive_fixture(rows=[ordinary(7),ordinary(8,**fields)]) as (_,args,kw):
                result=material.prepare_source_archive_candidates(*args,**kw)
                self.assertEqual((result['excluded_from_SIF_rows'],result['review_rows']),(0,1))
                self.assertEqual(read_rows(args[4],'source-archive-exclusions.jsonl'),[])

    def test_approved_cohort_includes_raw_lowercase_and_preserves_number_discrepancy(self):
        rows=[ordinary(7),ordinary(8,entitat="'sl'",any='2015',num="'A2015/8'"),
            ordinary(9,entitat="'SL'",any='2015',num="'A2015/8'",ordre='10')]
        with full_archive_fixture(rows=rows) as (_,args,kw):
            result=material.prepare_source_archive_candidates(*args,**kw)
            self.assertEqual((result['excluded_from_SIF_rows'],result['review_rows']),(2,0))
            cases=read_rows(args[4],'source-archive-exclusions.jsonl')
            self.assertEqual([(x['source']['invoice']['entitat'],x['source']['invoice']['num'],
                x['source']['invoice']['ordre']) for x in cases],[('sl','A2015/8',8),('SL','A2015/8',10)])

    def test_changed_exclusion_policy_is_detected_during_preparation(self):
        with full_archive_fixture() as (_,args,kw):
            policy=material._archive_sif_exclusion_policy()
            with patch.object(material,'_archive_sif_exclusion_policy',side_effect=[policy,policy|{'authority_sha256':'f'*64}]):
                with self.assertRaisesRegex(material.Stop,'INPUT_OR_IMPLEMENTATION_CHANGED'):
                    material.prepare_source_archive_candidates(*args,**kw)

    def test_exclusion_file_is_part_of_exact_replay_and_cannot_be_overwritten(self):
        with full_archive_fixture() as (_,args,kw):
            first=material.prepare_source_archive_candidates(*args,**kw)
            self.assertEqual(first,material.prepare_source_archive_candidates(*args,**kw))
            path=args[4]/'source-archive-exclusions.jsonl';path.write_text('changed')
            with self.assertRaises(material.Stop):material.prepare_source_archive_candidates(*args,**kw)
            self.assertEqual(path.read_text(),'changed')

    def test_output_cannot_contaminate_material_or_technical_input_directories(self):
        for source_name in ('material','technical'):
            with self.subTest(source=source_name),full_archive_fixture() as (_,args,kw):
                base=args[0] if source_name=='material' else kw['technical_handoff_dir']
                requested=base/'nested-output'
                with self.assertRaisesRegex(material.Stop,'OUTPUT_OVERLAPS_INPUT'):
                    material.prepare_source_archive_candidates(*args[:4],requested,**kw)
                self.assertFalse(requested.exists())

    def test_all_original_gaps_include_old_cases_outside_administrative_delta(self):
        with full_archive_fixture() as (_,args,kw):
            report=material.prepare_source_archive_candidates(*args,**kw)
            self.assertEqual((report['selected_missing_rows'],report['ordinary_candidate_rows'],report['rectification_review_rows']),(2,1,1))
            rows=read_rows(args[4],'source-archive-candidates.jsonl')+read_rows(args[4],'source-archive-review.jsonl')
            self.assertEqual({x['source']['legacy_id']for x in rows},{8,9})
            result=json.loads((args[4]/report['report_file']).read_text())
            selected=result['SIF_identity_gap_selection']
            self.assertEqual((selected['administrative_missing_ids_in_scope'],selected['identity_gaps_outside_administrative_missing']),(1,1))
            self.assertFalse(selected['canonical_number_or_material_reconciliation_performed'])
            self.assertFalse(selected['identity_gap_is_import_approval'])
            self.assertTrue(all(not x['ready_for_import']and not x['application_allowed']for x in rows))

    def test_existing_claim_also_prevents_preparing_a_duplicate_invoice(self):
        with full_archive_fixture() as (_,args,kw):
            change_technical(kw,'sif',[sif_row(),sif_row('uuid-other',IDEMPOTENCY_KEY='original-key')])
            change_technical(kw,'claims',[{'SOURCE_TYPE':'HISTORIC_WEB_FACTURES','SOURCE_ID':'8',
                'UUID_FACTURA':'uuid-other','IDEMPOTENCY_KEY':'original-key'}])
            report=material.prepare_source_archive_candidates(*args,**kw)
            self.assertEqual((report['selected_missing_rows'],report['ordinary_candidate_rows']),(1,0))
            self.assertEqual(read_rows(args[4],'source-archive-review.jsonl')[0]['source']['legacy_id'],9)

    def test_enrolment_ID_coincidence_never_becomes_invoice_identity(self):
        links=[relation(source_id='7',RELATION_TYPE='HISTORIC_LINK'),
            relation(source_id='8',SOURCE_TYPE='INSCRIPCIO',RELATION_TYPE='ORIGIN')]
        with full_archive_fixture(relations=links) as (_,args,kw):
            report=material.prepare_source_archive_candidates(*args,**kw)
            self.assertEqual(report['selected_missing_rows'],2)

    def test_complete_gestio_copy_does_not_hide_independent_SIF_identity_gaps(self):
        with full_archive_fixture(administrative_ids=()) as (_,args,kw):
            result=material.prepare_source_archive_candidates(*args,**kw)
            self.assertEqual(result['selected_missing_rows'],2)
            report=json.loads((args[4]/result['report_file']).read_text())
            self.assertEqual(report['SIF_identity_gap_selection']['administrative_missing_ids_in_scope'],0)

    def test_unresolved_historical_parent_or_ambiguous_identity_blocks_before_output(self):
        variants=[([sif_row()], [relation('absent',RELATION_TYPE='HISTORIC_LINK')]),
            ([sif_row(),sif_row('other')],[relation(RELATION_TYPE='HISTORIC_LINK'),relation('other',RELATION_TYPE='HISTORIC_LINK')]),
            ([sif_row(),sif_row()],[relation(RELATION_TYPE='HISTORIC_LINK')]),
            ([sif_row()],[relation(source_id='999',RELATION_TYPE='HISTORIC_LINK')]),
            ([sif_row()],[relation(RELATION_TYPE='ORIGINAL')])]
        for invoices,relations in variants:
            with self.subTest(relations=len(relations)),full_archive_fixture(sif=invoices,relations=relations) as (_,args,kw):
                with self.assertRaises(material.Stop):material.prepare_source_archive_candidates(*args,**kw)
                self.assertFalse(args[4].exists())

    def test_claim_with_different_idempotency_is_not_an_accepted_existing_binding(self):
        with full_archive_fixture() as (_,args,kw):
            change_technical(kw,'claims',[{'SOURCE_TYPE':'HISTORIC_WEB_FACTURES','SOURCE_ID':'7',
                'UUID_FACTURA':'synthetic-uuid','IDEMPOTENCY_KEY':'changed'}])
            with self.assertRaisesRegex(material.Stop,'CLAIM_IDEMPOTENCY_DIFFERS'):
                material.prepare_source_archive_candidates(*args,**kw)
            self.assertFalse(args[4].exists())

    def test_raw_number_discrepancy_is_preserved_in_review_without_payload(self):
        rows=[ordinary(7),ordinary(8,ordre='123'),ordinary(9)]
        with full_archive_fixture(rows=rows) as (_,args,kw):
            result=material.prepare_source_archive_candidates(*args,**kw)
            self.assertEqual((result['ordinary_candidate_rows'],result['ordinary_review_rows']),(1,1))
            case=read_rows(args[4],'source-archive-review.jsonl')[0]
            self.assertEqual(case['source']['invoice']['ordre'],123)
            self.assertNotIn('candidate_input',case)

    def test_duplicate_visible_number_is_quarantined_not_silently_selected(self):
        rows=[ordinary(7),ordinary(8),ordinary(9,num="'A2026/8'")]
        with full_archive_fixture(rows=rows) as (_,args,kw):
            result=material.prepare_source_archive_candidates(*args,**kw)
            self.assertEqual((result['selected_missing_rows'],result['ordinary_review_rows']),(2,2))
            self.assertTrue(all('candidate_input'not in x for x in read_rows(args[4],'source-archive-review.jsonl')))

    def test_valid_later_payment_is_timing_review_not_an_invalid_date(self):
        rows=[ordinary(7),ordinary(8,data_pagament="'2026-01-03 00:00:00'")]
        with full_archive_fixture(rows=rows) as (_,args,kw):
            material.prepare_source_archive_candidates(*args,**kw)
            case=read_rows(args[4],'source-archive-review.jsonl')[0]
            self.assertIn('ARCHIVE_BEFORE_PAYMENT_EVIDENCE_REVIEW',case['review_codes'])
            self.assertNotIn('ARCHIVE_DOCUMENTARY_DATE_REVIEW',case['review_codes'])

    def test_technical_data_cannot_be_replaced_under_its_reviewed_digest(self):
        with full_archive_fixture() as (_,args,kw):
            (kw['technical_handoff_dir']/'relations.csv').write_text('changed')
            with self.assertRaises(material.Stop):material.prepare_source_archive_candidates(*args,**kw)
            self.assertFalse(args[4].exists())

    def test_reanchored_csv_still_must_match_full_original_material(self):
        with full_archive_fixture() as (_,args,kw):
            rows=[{'id':str(ident),'num':'A2026/'+str(ident),'tipus':'A','any':'2026','ordre':str(ident)}for ident in (7,8,9)]
            change_technical(kw,'legacy',rows)
            with self.assertRaisesRegex(material.Stop,'MATERIAL_SOURCE_IDENTITIES_DIFFER'):
                material.prepare_source_archive_candidates(*args,**kw)
            self.assertFalse(args[4].exists())

    def test_global_selection_requires_explicit_scope_and_external_handoff_digest(self):
        with full_archive_fixture() as (_,args,kw):
            for changes in ({'technical_handoff_dir':None},{'expected_technical_handoff_sha256':None},
                    {'source_authority_profile':material.SOURCE_ARCHIVE_PROFILE}):
                with self.subTest(changes=changes):
                    with self.assertRaises(material.Stop):material.prepare_source_archive_candidates(*args,**(kw|changes))
                    self.assertFalse(args[4].exists())

    def test_replay_is_exact_and_changed_existing_output_is_never_overwritten(self):
        with full_archive_fixture() as (_,args,kw):
            first=material.prepare_source_archive_candidates(*args,**kw)
            self.assertEqual(first,material.prepare_source_archive_candidates(*args,**kw))
            path=args[4]/'source-archive-review.jsonl';path.write_text('changed')
            with self.assertRaises(material.Stop):material.prepare_source_archive_candidates(*args,**kw)
            self.assertEqual(path.read_text(),'changed')


if __name__=='__main__':unittest.main()
