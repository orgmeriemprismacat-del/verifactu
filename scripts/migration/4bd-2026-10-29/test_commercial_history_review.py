"""Synthetic commercial-history review, privacy, original proof and strict pins."""
import json
from pathlib import Path
import stat
import tempfile
import unittest
import prepare_commercial_history_review as review
from test_private_delta_generators import dump

class CommercialHistoryReview(unittest.TestCase):
    def fixture(self,root,tables):
        source=root/'source.sql';dump(source,tables)
        manifest={'sources':{key:{'filename':'source.sql','sha256':review.source.sha256(source)} for key in ('legacy_gestio','web_dev')}}
        return source,manifest
    def test_pack_incomplete_markers_stay_review_and_free_text_is_never_exported(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,manifest=self.fixture(root,[
                ('inscripcions',['ID','IDPAG','TIPUS_INSC','OBSERVACIONS','NOM','DNI'],
                 [['11','91',"'P'","'PACK|7 private-note PERSON_NOT_TO_EXPORT'","'NAME_NOT_TO_EXPORT'","'DOCUMENT_NOT_TO_EXPORT'"]]),
                ('info_pack',['ID','ID_PACK'],[['5','7']])])
            report=review.prepare(source,root/'out',snapshot_manifest=manifest)
            payload=(root/'out/cohorts.jsonl').read_text();row=json.loads(payload)
            self.assertEqual(row['pack_evidence']['pack_id'],7)
            self.assertIn('ORIGINAL_PACK_PRICE_MARKERS_INCOMPLETE_OR_INVALID',row['required_review_codes'])
            for secret in ('private-note','PERSON_NOT_TO_EXPORT','NAME_NOT_TO_EXPORT','DOCUMENT_NOT_TO_EXPORT'):
                self.assertNotIn(secret,payload)
            self.assertFalse(row['ready_operational']);self.assertFalse(report['historical_writes_allowed'])
            self.assertEqual({x.name for x in (root/'out').iterdir()},{'cohorts.jsonl','review_report.json'})
            self.assertEqual(stat.S_IMODE((root/'out').stat().st_mode),0o700)
            self.assertEqual(stat.S_IMODE((root/'out/cohorts.jsonl').stat().st_mode),0o600)
    def test_pack_identifier_reads_second_segment_like_canonical_reader(self):
        evidence=review.pack_evidence('PACK|7|historical-extra free text')
        self.assertEqual(evidence['pack_id'],7)
        self.assertTrue(evidence['pack_marker_token_present'])
        self.assertNotIn('historical-extra',json.dumps(evidence))
        malformed=review.pack_evidence('PACK|not-a-numeric-id')
        self.assertTrue(malformed['pack_marker_token_present'])
        self.assertIsNone(malformed['pack_id'])

    def test_even_complete_original_pack_marker_shape_does_not_authorize_checkout(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,manifest=self.fixture(root,[
                ('inscripcions',['ID','IDPAG','TIPUS_INSC','OBSERVACIONS'],
                 [['11','91',"'P'","'PACK|7 PACK_ORDINAL|1 PACK_BASE|100.00 PACK_DISCOUNT|20.00 PACK_DISCOUNT_PCT|20.00 PACK_TOTAL|80.00'"]])])
            report=review.prepare(source,root/'out',snapshot_manifest=manifest)
            row=json.loads((root/'out/cohorts.jsonl').read_text())
            self.assertEqual(report['complete_pack_marker_shapes'],1)
            self.assertIn('EXISTING_PACK_MARKERS_REQUIRE_OWNER_VALIDATION',row['required_review_codes'])
            self.assertFalse(row['ready_operational']);self.assertFalse(row['historical_writes_allowed'])
            self.assertNotIn('100.00',json.dumps(row));self.assertNotIn('80.00',json.dumps(row))
    def test_group_scope_reports_mixed_members_duplicate_contact_and_overpayment(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,manifest=self.fixture(root,[
                ('inscripcions',['ID','IDPAG','TIPUS_INSC','INSC CURS','ANY','MES','CURS','A_PAGAR','PAGAMENT'],
                 [['1','90',"'G'","'1'",'2020',"'01'","'COURSE'",'10','11'],
                  ['2','90',"'P'","'1'",'2020',"'01'","'COURSE'",'10','0']]),
                ('respGrups',['ID','IDPAG'],[['4','90'],['5','90']]),
                ('curs',['ID_CURS','ANY','MES','CURS','GTAF'],
                 [["'001'",'2020',"'01'","'COURSE'","'scope'"],["'002'",'2020',"'01'","'COURSE'","'scope'"]])])
            review.prepare(source,root/'out',snapshot_manifest=manifest)
            row=json.loads((root/'out/cohorts.jsonl').read_text().splitlines()[0])
            self.assertEqual(row['responsible_candidate_count'],2)
            for reason in ('GROUP_IDPAG_MIXED_ACTIVE_ENROLLMENT_TYPES','GROUP_RESPONSIBLE_ABSENT_OR_AMBIGUOUS',
                           'GROUP_PARTICIPANT_OVERPAID_REVIEW','COURSE_EDITION_CANDIDATE_AMBIGUOUS'):
                self.assertIn(reason,row['required_review_codes'])
    def test_usoc_type_four_never_derives_payment_model_or_contract(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,manifest=self.fixture(root,[
                ('inscripcions',['ID','IDPAG','TIPUS_DESC','VALID_DESC','INSC CURS','ENTITAT'],
                 [['1','4','4','1',"'1'","'USOC'"]])])
            report=review.prepare(source,root/'out',snapshot_manifest=manifest)
            row=json.loads((root/'out/cohorts.jsonl').read_text())
            self.assertIsNone(row['usoc_model']);self.assertEqual(report['active_cohort_counts']['USOC'],1)
            self.assertIn('USOC_CHANNEL_OR_AGREEMENT_CLASSIFICATION_REQUIRED',row['required_review_codes'])
            self.assertEqual(row['proof_presence']['contract_quote'],'ABSENT')
            self.assertFalse(row['historical_writes_allowed'])
    def test_present_proof_with_wrong_idpag_is_unverified_and_reviewed(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,manifest=self.fixture(root,[
                ('inscripcions',['ID','IDPAG','TIPUS_DESC','VALID_DESC','USOC_PAYMENT_MODEL'],
                 [['1','4','4','1',"'AFFILIATE_DISCOUNT'"]]),
                ('usoc_affiliate_enrollment_price_snapshot',['ID_INSC','IDPAG'],[['1','99']])])
            review.prepare(source,root/'out',snapshot_manifest=manifest,snapshot_key='web_dev')
            row=json.loads((root/'out/cohorts.jsonl').read_text())
            self.assertEqual(row['proof_presence']['affiliate'],'PRESENT_UNVERIFIED')
            self.assertIn('AFFILIATE_PROOF_IDENTITY_REVIEW',row['required_review_codes'])
            self.assertFalse(row['ready_operational'])
    def test_temporal_promotion_never_creates_historical_price_or_coupon_claim(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,manifest=self.fixture(root,[
                ('inscripcions',['ID','IDPAG','TIPUS_DESC'],[['1','4','11']]),
                ('promocions',['ID','USED','CODI_DESCOMPTE'],[['5','1',"'NOT_AN_ENROLLMENT_PROOF'"]])])
            report=review.prepare(source,root/'out',snapshot_manifest=manifest)
            row=json.loads((root/'out/cohorts.jsonl').read_text())
            self.assertEqual(report['cohort_counts']['TEMPORAL_PROMOTION'],1)
            self.assertIn('NO_HISTORICAL_SNAPSHOT_OR_COUPON_CLAIM_SYNTHESIS',row['required_review_codes'])
            self.assertNotIn('NOT_AN_ENROLLMENT_PROOF',json.dumps(row))
    def test_hash_or_key_mismatch_stops_before_creating_outputs(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,manifest=self.fixture(root,[('inscripcions',['ID'],[['1']])])
            source.write_text(source.read_text()+'-- changed\n')
            with self.assertRaisesRegex(review.Stop,'SOURCE_SHA_MISMATCH'):
                review.prepare(source,root/'out',snapshot_manifest=manifest)
            self.assertFalse((root/'out').exists())
            with self.assertRaisesRegex(review.Stop,'SNAPSHOT_NOT_ALLOWED'):
                review.prepare(source,root/'out',snapshot_manifest=manifest,snapshot_key='sif_dev')
    def test_duplicates_refused_and_fresh_outputs_deterministic_without_overwrite(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,manifest=self.fixture(root,[
                ('inscripcions',['ID','IDPAG','TIPUS_INSC'],[['2','10',"'G'"],['1','9',"'P'"]])])
            a=review.prepare(source,root/'a',snapshot_manifest=manifest)
            b=review.prepare(source,root/'b',snapshot_manifest=manifest)
            self.assertEqual(a,b)
            self.assertEqual((root/'a/cohorts.jsonl').read_bytes(),(root/'b/cohorts.jsonl').read_bytes())
            with self.assertRaisesRegex(review.Stop,'OUTPUT_ALREADY_EXISTS'):
                review.prepare(source,root/'a',snapshot_manifest=manifest)
            source,manifest=self.fixture(root,[('inscripcions',['ID','TIPUS_INSC'],[['1',"'P'"],['1',"'G'"]])])
            with self.assertRaisesRegex(review.Stop,'DUPLICATED_OR_NONPOSITIVE'):
                review.prepare(source,root/'duplicate',snapshot_manifest=manifest)
            self.assertFalse((root/'duplicate').exists())
    def test_repository_output_is_refused(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,manifest=self.fixture(root,[('inscripcions',['ID'],[['1']])])
            with self.assertRaises(review.private_io.PrivatePathError):
                review.prepare(source,review.private_io.REPO/'work-forbidden',snapshot_manifest=manifest)

if __name__=='__main__':unittest.main()
