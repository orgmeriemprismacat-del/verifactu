"""Synthetic commercial-history review, privacy, original proof and strict pins."""
from contextlib import redirect_stdout
import io
import json
from pathlib import Path
import re
import stat
import tempfile
import unittest
from unittest.mock import patch
import prepare_commercial_history_review as review
from test_private_delta_generators import dump

class CommercialHistoryReview(unittest.TestCase):
    def fixture(self,root,tables):
        source=root/'source.sql'
        defaults={'ID':'1','IDPAG':'1','ANY':'2020','MES':"'01'",'CURS':"'COURSE'",
                  'Grup':"''",'TIPUS_INSC':"''",'INSC CURS':"'1'",'TIPUS_DESC':'0',
                  'VALID_DESC':'0','OBSERVACIONS':'NULL','A_PAGAR':'0.00','PAGAMENT':'0.00',
                  'ID_CURS':"'001'",'ID_PACK':'7','GTAF':"'scope'"}
        expanded=[];columns={name:set(fields) for name,fields in review.REQUIRED_COLUMNS.items()}
        for table,fields,rows in tables:
            columns.setdefault(table,set()).update(fields)
            complete=list(fields)+sorted(columns[table]-set(fields))
            expanded.append((table,complete,
                [list(values)+[defaults.get(field,'NULL') for field in complete[len(fields):]] for values in rows]))
        dump(source,expanded)
        ddl=''
        for table,fields in sorted(columns.items()):
            ddl+='CREATE TABLE `'+table+'` (\n'+',\n'.join('  `'+field+'` TEXT NULL' for field in sorted(fields))+'\n) ENGINE=InnoDB;\n'
        source.write_text(ddl+source.read_text())
        manifest={'sources':{key:{'filename':'source.sql','sha256':review.source.sha256(source)} for key in ('legacy_gestio','web_dev')}}
        return source,manifest

    def rows(self,folder):
        return [json.loads(line) for line in (folder/'cohorts.jsonl').read_text().splitlines()]

    def test_pack_membership_uses_exact_varchar_course_and_preserves_shared_idpag(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,manifest=self.fixture(root,[
                ('inscripcions',['ID','IDPAG','TIPUS_INSC','CURS','OBSERVACIONS'],
                 [['11','91',"'P'","'COURSE'","'PACK|7 private notes'"],
                  ['12','91',"'P'","'SECOND'","'PACK|7 private notes'"]]),
                ('curs',['ID_CURS','CURS'],[["'001'","'COURSE'"],["'1'","'SECOND'"]]),
                ('packs',['ID','ID_PACK','ID_CURS'],[['501','7',"'001'"]]),
                ('info_pack',['ID','ID_PACK'],[['5','7']])])
            before=source.read_bytes()
            report=review.prepare(source,root/'out',snapshot_manifest=manifest)
            first,second=self.rows(root/'out')
            self.assertEqual([(r['source_id'],r['idpag']) for r in (first,second)],[(11,91),(12,91)])
            self.assertEqual(first['pack_course_id'],'001')
            self.assertEqual(first['pack_component_candidate_count'],1)
            self.assertEqual(first['pack_component_candidate_ids'],[501])
            self.assertEqual(second['pack_course_id'],'1')
            self.assertEqual(second['pack_component_candidate_count'],0)
            self.assertEqual(second['pack_component_candidate_ids'],[])
            self.assertIn('PACK_COMPONENT_CANDIDATE_ABSENT',second['required_review_codes'])
            self.assertEqual(report['pack_component_reference_counts']['LITERAL_COMPONENT_CANDIDATE_ABSENT'],1)
            self.assertEqual(report['active_pack_component_reference_counts']['LITERAL_COMPONENT_CANDIDATE_ABSENT'],1)
            self.assertEqual(source.read_bytes(),before)
            self.assertNotIn('private notes',(root/'out/cohorts.jsonl').read_text())
            self.assertTrue(all(not r['ready_operational'] and not r['historical_writes_allowed'] for r in (first,second)))

    def test_repeated_component_keeps_original_component_ids_without_deduplication(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,manifest=self.fixture(root,[
                ('inscripcions',['ID','TIPUS_INSC','OBSERVACIONS'],[['11',"'P'","'PACK|7'"]]),
                ('curs',['ID_CURS'],[["'001'"]]),
                ('packs',['ID','ID_PACK','ID_CURS'],[['502','7',"'001'"],['501','7',"'001'"]])])
            report=review.prepare(source,root/'out',snapshot_manifest=manifest)
            row=self.rows(root/'out')[0]
            self.assertEqual(row['pack_component_candidate_count'],2)
            self.assertEqual(row['pack_component_candidate_ids'],[501,502])
            self.assertIn('PACK_COMPONENT_PAIR_REPEATED',row['required_review_codes'])
            self.assertEqual(report['pack_component_reference_counts']['LITERAL_COMPONENT_PAIR_REPEATED'],1)

    def test_ambiguous_course_or_pack_marker_cannot_become_a_zero_candidate_count(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,manifest=self.fixture(root,[
                ('inscripcions',['ID','TIPUS_INSC','CURS','OBSERVACIONS'],
                 [['11',"'P'","'COURSE'","'PACK|7'"],
                  ['12',"'P'","'SECOND'","'PACK|7 PACK|8'"]]),
                ('curs',['ID_CURS','CURS'],[["'001'","'COURSE'"],["'002'","'COURSE'"],["'003'","'SECOND'"]]),
                ('packs',['ID','ID_PACK','ID_CURS'],[['501','7',"'001'"]])])
            review.prepare(source,root/'out',snapshot_manifest=manifest)
            first,second=self.rows(root/'out')
            for row in (first,second):
                self.assertIsNone(row['pack_component_candidate_count'])
                self.assertIsNone(row['pack_component_candidate_ids'])
            self.assertIn('PACK_COMPONENT_LOOKUP_REQUIRES_UNIQUE_COURSE_EDITION',first['required_review_codes'])
            self.assertIn('PACK_COMPONENT_LOOKUP_REQUIRES_UNAMBIGUOUS_PACK_MARKER',second['required_review_codes'])

    def test_current_web_export_accepts_only_external_pin_and_stays_unqualified(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,manifest=self.fixture(root,[
                ('inscripcions',['ID','TIPUS_INSC','OBSERVACIONS'],[['731234',"'P'","'PACK|7 PRIVATE_SOURCE_NOTE'"]]),
                ('curs',['ID_CURS'],[["'001'"]]),
                ('packs',['ID','ID_PACK','ID_CURS'],[['501','7',"'001'"]])])
            digest=review.source.sha256(source)
            manifest['sources']['web_dev']['sha256']='a'*64
            with self.assertRaisesRegex(review.Stop,'SOURCE_SHA_MISMATCH'):
                review.prepare(source,root/'initial',snapshot_key='web_dev',snapshot_manifest=manifest)
            report=review.prepare(source,root/'current',snapshot_key='web_dev',snapshot_manifest=manifest,
                                  expected_current_sha256=digest)
            self.assertEqual(report['input_phase'],'EXTERNALLY_PINNED_CURRENT_WEB_EXPORT')
            self.assertTrue(report['current_web_export_external_sha_supplied'])
            self.assertEqual(report['source_sha256_before'],digest)
            self.assertEqual(report['source_sha256_after'],digest)
            self.assertIn('reconcile_current_references.py',report['implementation_sha256'])
            self.assertEqual(report['required_column_coverage']['packs'],['ID','ID_CURS','ID_PACK'])
            self.assertFalse(report['ready_operational']);self.assertFalse(report['historical_writes_allowed'])
            stdout=io.StringIO()
            with patch('sys.argv',['review','--dump',str(source),'--out-private',str(root/'cli'),
                                  '--snapshot-key','web_dev','--current-web-sha256',digest]),redirect_stdout(stdout):
                self.assertEqual(review.main(),0)
            result=json.loads(stdout.getvalue())
            self.assertEqual(result['rows'],1);self.assertFalse(result['ready_operational'])
            self.assertNotIn('731234',stdout.getvalue());self.assertNotIn('PRIVATE_SOURCE_NOTE',stdout.getvalue())

    def test_current_pin_cannot_override_legacy_or_accept_bad_hash(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,manifest=self.fixture(root,[('inscripcions',['ID'],[['1']])])
            digest=review.source.sha256(source)
            with self.assertRaisesRegex(review.Stop,'CURRENT_EXPORT_WEB_ONLY'):
                review.prepare(source,root/'legacy',snapshot_manifest=manifest,expected_current_sha256=digest)
            for index,bad in enumerate(('',digest.upper(),'not-a-sha',5)):
                with self.subTest(hash=bad),self.assertRaisesRegex(review.Stop,'EXPLICIT_SHA_REQUIRED'):
                    review.prepare(source,root/('bad'+str(index)),snapshot_key='web_dev',
                                   snapshot_manifest=manifest,expected_current_sha256=bad)
            with self.assertRaisesRegex(review.Stop,'SOURCE_SHA_MISMATCH'):
                review.prepare(source,root/'wrong',snapshot_key='web_dev',snapshot_manifest=manifest,
                               expected_current_sha256='b'*64)
            self.assertEqual({p.name for p in root.iterdir()},{'source.sql'})

    def test_current_dump_missing_or_renamed_component_ddl_or_header_stops_before_output(self):
        mutations=(
            lambda text:text.replace('CREATE TABLE `packs` (','CREATE TABLE `renamed_packs` ('),
            lambda text:re.sub(r'CREATE TABLE `packs` \([\s\S]*?\n\) ENGINE=InnoDB;',
                lambda match:match[0].replace('`ID_CURS`','`renamed_course_key`'),text),
            lambda text:text.replace('INSERT INTO `packs` (`ID`, `ID_PACK`, `ID_CURS`)',
                                    'INSERT INTO `packs` (`ID`, `ID_PACK`, `renamed_course_key`)'),
            lambda text:re.sub(r'CREATE TABLE `curs` \([\s\S]*?\n\) ENGINE=InnoDB;',
                lambda match:match[0].replace('`ID_CURS`','`renamed_course_key`'),text),
        )
        for index,mutate in enumerate(mutations):
            with self.subTest(mutation=index),tempfile.TemporaryDirectory() as tmp:
                root=Path(tmp);source,manifest=self.fixture(root,[
                    ('inscripcions',['ID','TIPUS_INSC','OBSERVACIONS'],[['11',"'P'","'PACK|7'"]]),
                    ('curs',['ID_CURS'],[["'001'"]]),
                    ('packs',['ID','ID_PACK','ID_CURS'],[['501','7',"'001'"]])])
                original=source.read_text();changed=mutate(original)
                self.assertNotEqual(changed,original);source.write_text(changed)
                with self.assertRaisesRegex(review.Stop,'DDL_OR_HEADER_COVERAGE_INCOMPLETE'):
                    review.prepare(source,root/'out',snapshot_key='web_dev',snapshot_manifest=manifest,
                                   expected_current_sha256=review.source.sha256(source))
                self.assertFalse((root/'out').exists())

    def test_source_change_during_scan_stops_before_private_outputs(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,manifest=self.fixture(root,[('inscripcions',['ID'],[['1']])])
            digest=review.source.sha256(source);original=review.source.stream_dump_rows
            def changing(stream,selected):
                yield from original(stream,selected)
                source.write_text(source.read_text()+'-- source changed during the scan\n')
            with patch.object(review.source,'stream_dump_rows',changing),self.assertRaisesRegex(review.Stop,'SOURCE_CHANGED_DURING_RUN'):
                review.prepare(source,root/'out',snapshot_key='web_dev',snapshot_manifest=manifest,
                               expected_current_sha256=digest)
            self.assertFalse((root/'out').exists())

    def test_renamed_insert_table_cannot_disappear_from_component_counts(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,manifest=self.fixture(root,[
                ('inscripcions',['ID','TIPUS_INSC','OBSERVACIONS'],[['11',"'P'","'PACK|7'"]]),
                ('curs',['ID_CURS'],[["'001'"]]),
                ('packs',['ID','ID_PACK','ID_CURS'],[['501','7',"'001'"]])])
            text=source.read_text().replace('INSERT INTO `packs`','INSERT INTO `renamed_packs`')
            source.write_text(text)
            with self.assertRaisesRegex(review.Stop,'INSERT_TABLE_WITHOUT_DDL'):
                review.prepare(source,root/'out',snapshot_key='web_dev',snapshot_manifest=manifest,
                               expected_current_sha256=review.source.sha256(source))
            self.assertFalse((root/'out').exists())

    def test_reused_coverage_helper_change_is_bound_to_implementation_hashes(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source,manifest=self.fixture(root,[('inscripcions',['ID'],[['1']])])
            original=review.source.sha256;calls=0
            def changing(path):
                nonlocal calls
                if Path(path).name=='reconcile_current_references.py':
                    calls+=1
                    if calls>1:return 'c'*64
                return original(path)
            with patch.object(review.source,'sha256',changing),self.assertRaisesRegex(review.Stop,'CODE_CHANGED_DURING_RUN'):
                review.prepare(source,root/'out',snapshot_manifest=manifest)
            self.assertFalse((root/'out').exists())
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
