import json
import hashlib
from pathlib import Path
import tempfile
import unittest
import zipfile
from decimal import Decimal
import audit_existing_bridges as bridges
from test_private_delta_generators import dump

class Bridges(unittest.TestCase):
    def test_enrollment_identity_is_only_canonical_positive_integer(self):
        for value in (123, Decimal('123'), Decimal('123.0'), '123'):
            self.assertEqual(bridges.canonical_enrollment_id(value),123)
        for value in ('00123', '0', 0, -1, '-1', '1.5', Decimal('1.5'),
                      None, True, False, 'uuid-123', ' 123', '123 ',
                      Decimal('NaN'), Decimal('Infinity'), Decimal('1e100000'),
                      str(2**63), 2**63):
            with self.subTest(value=str(value)):
                self.assertIsNone(bridges.canonical_enrollment_id(value))

    def test_numeric_text_source_id_matches_but_leading_zero_is_review_not_orphan(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);web=root/'web.sql';sif=root/'sif.sql'
            dump(web,[('inscripcions',['ID'],[['123']])])
            dump(sif,[('factura',['UUID_FACTURA'],[["'uuid-existing'"]]),
                      ('fact_rels',['UUID_FACTURA','SOURCE_TYPE','SOURCE_ID'],
                       [["'uuid-existing'","'INSCRIPCIO'","'123'"],
                        ["'uuid-existing'","' inscripcio '","'124'"],
                        ["'uuid-existing'","'INSCRIPCIO'","'00123'"]])])
            result=bridges.audit(web,sif);counts=result['counts']
            self.assertEqual(counts['fact_rels_explicit_inscription_refs'],3)
            self.assertEqual(counts['fact_rels_valid_explicit_inscription_refs'],2)
            self.assertEqual(counts['fact_rels_explicit_inscription_orphans'],1)
            self.assertEqual(counts['fact_rels_invalid_inscription_source_id_review'],1)
            self.assertEqual(result['comparison_policy_version'],3)
            self.assertTrue(result['inscription_comparison_policy_unchanged'])

    def test_enrollment_reader_candidates_are_separate_and_malformed_values_stay_review(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);web=root/'web.sql';sif=root/'sif.sql'
            dump(web,[('inscripcions',['ID'],[['123']])])
            dump(sif,[('factura',['UUID_FACTURA'],[["'uuid-existing'"]]),
                      ('fact_rels',['UUID_FACTURA','SOURCE_TYPE','SOURCE_ID'],
                       [["'uuid-existing'","'INSCRIPCIO'","'123'"],
                        ["'uuid-existing'","'ENROLLMENT'","'123'"],
                        ["'uuid-existing'","'enrollment'","'124'"],
                        ["'uuid-existing'","'ENROLLMENT'","'00123'"],
                        ["'uuid-existing'","' ENROLLMENT '","'124'"],
                        ["'uuid-existing'","'HISTORIC_WEB_FACTURES'","'123'"]]),
                      ('factura_linia',['UUID_FACTURA','SOURCE_TYPE','SOURCE_ID'],
                       [["'uuid-existing'","'ENROLLMENT'","'123'"],
                        ["'uuid-existing'","'ENROLLMENT'","'123'"],
                        ["'uuid-existing'","'ENROLLMENT'","'1e0'"]])])
            result=bridges.audit(web,sif);counts=result['counts']
            self.assertEqual(counts['fact_rels_explicit_inscription_refs'],1)
            self.assertEqual(counts['fact_rels_explicit_inscription_orphans'],0)
            self.assertEqual({metric:counts['fact_rels_enrollment_reader_'+metric]
                              for metric in bridges.ENROLLMENT_READER_METRICS},
                             {'candidate_refs':4,'valid_refs':2,'matched_refs':1,
                              'orphan_refs':1,'source_id_review':1,'source_type_review':1})
            self.assertEqual(counts['factura_linia_enrollment_reader_candidate_refs'],3)
            self.assertEqual(counts['factura_linia_enrollment_reader_matched_refs'],2)
            self.assertEqual(counts['factura_linia_enrollment_reader_source_id_review'],1)
            self.assertEqual(counts['factura_linia_enrollment_reader_orphan_refs'],0)
            scope=result['enrollment_reader_reference_scope']
            self.assertEqual(scope['classification'],'READER_CANDIDATE_REFERENCE_ONLY')
            self.assertFalse(scope['global_alias_equivalence_asserted'])
            self.assertFalse(scope['relation_type_or_channel_filter_applied'])
            self.assertFalse(scope['invoice_entitlement_or_import_authorization_inferred'])
            self.assertTrue(result['uuid_group_and_payment_ids_are_not_normalized'])
            self.assertNotIn('uuid-existing',json.dumps(result))

    def test_no_enrollment_reader_rows_have_explicit_zero_counts(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);web=root/'web.sql';sif=root/'sif.sql'
            dump(web,[('inscripcions',['ID'],[['123']])])
            dump(sif,[('factura',['UUID_FACTURA'],[["'uuid-existing'"]])])
            result=bridges.audit(web,sif)
            for table in ('fact_rels','factura_linia'):
                for metric in bridges.ENROLLMENT_READER_METRICS:
                    self.assertEqual(result['counts'][table+'_enrollment_reader_'+metric],0)
            self.assertEqual(result['source_type_scope'],['INSCRIPCIO','ENROLLMENT'])
            self.assertTrue(result['source_types_outside_scope_not_assessed'])

    def test_enrollment_reader_keeps_exact_uuid_and_never_uses_group_or_payment_as_enrollment(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);web=root/'web.sql';sif=root/'sif.sql'
            dump(web,[('inscripcions',['ID','IDPAG'],[['123','124']])])
            dump(sif,[('factura',['UUID_FACTURA'],[["'uuid-existing'"]]),
                      ('fact_rels',['UUID_FACTURA','FACTURA_RELACIONADA','SOURCE_TYPE','SOURCE_ID','IDPAG'],
                       [["'UUID-EXISTING'",'124',"'ENROLLMENT'","'123'",'124'],
                        ["'uuid-existing'",'123',"'ENROLLMENT'","'124'",'124']])])
            result=bridges.audit(web,sif);counts=result['counts']
            self.assertEqual(counts['fact_rels_invoice_orphans'],1)
            self.assertEqual(counts['fact_rels_enrollment_reader_matched_refs'],1)
            self.assertEqual(counts['fact_rels_enrollment_reader_orphan_refs'],1)
            self.assertFalse(result['application_allowed'])
            self.assertFalse(result['full_reference_orphan_postflight_complete'])

    def test_uuid_values_remain_exact_and_are_never_integer_normalized(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);web=root/'web.sql';sif=root/'sif.sql'
            dump(web,[('inscripcions',['ID'],[['123']])])
            dump(sif,[('factura',['UUID_FACTURA'],[["'uuid-existing'"]]),
                      ('fact_rels',['UUID_FACTURA','SOURCE_TYPE','SOURCE_ID'],
                       [["'UUID-EXISTING'","'INSCRIPCIO'","'123'"]])])
            result=bridges.audit(web,sif)
            self.assertEqual(result['counts']['fact_rels_invoice_orphans'],1)
            self.assertEqual(result['counts']['fact_rels_explicit_inscription_orphans'],0)
            self.assertTrue(result['uuid_group_and_payment_ids_are_not_normalized'])

    def test_equivalent_duplicate_integer_enrollment_ids_are_rejected(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);web=root/'web.sql';sif=root/'sif.sql'
            dump(web,[('inscripcions',['ID'],[['123'],["'123'"]])])
            dump(sif,[('factura',['UUID_FACTURA'],[["'uuid-existing'"]])])
            with self.assertRaisesRegex(bridges.source.Stop,'DUPLICATED_TARGET_ENROLLMENT_ID'):
                bridges.audit(web,sif)

    def test_exact_existing_links_and_explicit_orphans_without_new_links(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);web=root/'web.sql';sif=root/'sif.sql'
            dump(web,[('inscripcions',['ID','IDPAG'],[['1','99'],['2','99']]),
                      ('fact_rels',['FACTURA_RELACIONADA','SIF_UUID_FACTURA'],[['7',"'uuid-existing'"]])])
            dump(sif,[('factura',['UUID_FACTURA'],[["'uuid-existing'"]]),
                      ('fact_rels',['UUID_FACTURA','FACTURA_RELACIONADA','SOURCE_TYPE','SOURCE_ID'],
                       [["'uuid-existing'",'7',"'INSCRIPCIO'",'1'],
                        ["'uuid-existing'",'7',"'INSCRIPCIO'",'3']]),
                      ('factura_linia',['UUID_FACTURA','SOURCE_TYPE','SOURCE_ID'],
                       [["'uuid-missing'","'INSCRIPCIO'",'2']])])
            archive=root/'sif.zip'
            with zipfile.ZipFile(archive,'w') as z:z.write(sif,arcname='sif.sql')
            result=bridges.audit(web,archive);counts=result['counts']
            plain_result=bridges.audit(web,sif)
            self.assertEqual(plain_result['counts'],counts)
            self.assertEqual(plain_result['source_sha256']['sif_dev'],bridges.source.sha256(sif))
            self.assertEqual(counts['matched_group_uuid_pairs'],1)
            self.assertEqual(counts['web_group_uuid_pairs_absent_in_sif_relations'],0)
            self.assertEqual(counts['fact_rels_explicit_inscription_orphans'],1)
            self.assertEqual(counts['factura_linia_invoice_orphans'],1)
            self.assertNotIn('uuid-existing',json.dumps(result))
            self.assertTrue(result['no_projection_rows_written'])

class ExistingWebPreservation(unittest.TestCase):
    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory()
        self.addCleanup(self.temporary.cleanup)
        self.root = Path(self.temporary.name)

    def snapshot(self, name, rows=(), *, state_rows=(), extra=False, resource_type='varchar(36)'):
        columns = ['`ID` bigint NOT NULL', '`SIF_RESOURCE_UUID` ' + resource_type + ' NOT NULL']
        if extra:
            columns.append('`NEW_RUNTIME` int NOT NULL DEFAULT 0')
        lines = ['SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO";', "SET time_zone = '+00:00';",
                 'CREATE TABLE `web_sif_resource_link` (\n  ' + ',\n  '.join(columns) + '\n);',
                 'ALTER TABLE `web_sif_resource_link` ADD PRIMARY KEY (`ID`);',
                 'CREATE TABLE `estat` (\n  `ID` int NOT NULL,\n  `NOM` varchar(50) NOT NULL\n);',
                 'ALTER TABLE `estat` ADD PRIMARY KEY (`ID`);']
        if rows:
            header = '`ID`, `SIF_RESOURCE_UUID`' + (', `NEW_RUNTIME`' if extra else '')
            lines.append('INSERT INTO `web_sif_resource_link` (' + header + ') VALUES\n' +
                         ',\n'.join('(' + ','.join(row) + ')' for row in rows) + ';')
        if state_rows:
            lines.append('INSERT INTO `estat` (`ID`, `NOM`) VALUES\n' +
                         ',\n'.join('(' + ','.join(row) + ')' for row in state_rows) + ';')
        path = self.root / name
        path.write_text('\n'.join(lines) + '\n')
        return path

    def compare(self, original, current):
        return bridges.audit_preservation(original, hashlib.sha256(original.read_bytes()).hexdigest(),
            current, hashlib.sha256(current.read_bytes()).hexdigest())

    def test_existing_resource_link_and_empty_state_are_preserved(self):
        original = self.snapshot('original.sql', [('1', "'synthetic-resource-uuid'")])
        current = self.snapshot('current.sql', [('1', "'synthetic-resource-uuid'", '7')], extra=True)
        result = self.compare(original, current)
        self.assertEqual((result['logical_schema'], result['table_count'], result['matching_rows']), ('web_dev', 2, 1))
        self.assertEqual(result['status'], 'PASS')
        self.assertTrue(result['existing_reference_audit_required_separately'])
        self.assertFalse(result['web_estat_master_authority_inferred'])
        self.assertFalse(result['resource_link_entitlement_or_fiscal_truth_inferred'])
        self.assertNotIn('synthetic-resource-uuid', json.dumps(result))

    def test_existing_resource_value_mutation_is_not_a_valid_preservation(self):
        original = self.snapshot('original.sql', [('1', "'synthetic-resource-uuid'")])
        current = self.snapshot('current.sql', [('1', "'different-resource-uuid'")])
        result = self.compare(original, current)
        self.assertEqual((result['status'], result['divergent_rows_with_declared_pk']), ('REVIEW', 1))
        self.assertFalse(result['source_or_target_rows_modified'])

    def test_missing_and_extra_links_are_reviewed_separately(self):
        original = self.snapshot('original.sql', [('1', "'synthetic-resource-uuid'")])
        current = self.snapshot('current.sql', [('2', "'synthetic-resource-uuid'")])
        result = self.compare(original, current)
        self.assertEqual((result['missing_rows'], result['target_only_rows']), (1, 1))
        self.assertEqual(result['status'], 'REVIEW')

    def test_state_shadow_added_rows_are_not_approved_as_new_master_data(self):
        original = self.snapshot('original.sql')
        current = self.snapshot('current.sql', state_rows=[('1', "'synthetic-state'")])
        result = self.compare(original, current)
        self.assertEqual((result['status'], result['target_only_rows']), ('REVIEW', 1))
        self.assertFalse(result['web_estat_master_authority_inferred'])

    def test_resource_schema_type_change_blocks_comparison(self):
        original = self.snapshot('original.sql', [('1', "'synthetic-resource-uuid'")])
        current = self.snapshot('current.sql', [('1', "'synthetic-resource-uuid'")], resource_type='varchar(37)')
        resource = next(row for row in self.compare(original, current)['tables'] if row['table'] == 'web_sif_resource_link')
        self.assertIn('ORIGINAL_COLUMN_TYPE_CHANGED:SIF_RESOURCE_UUID', resource['schema_review'])
        self.assertFalse(resource['comparison_performed'])

    def test_external_web_sha_required_even_for_same_snapshot(self):
        original = self.snapshot('original.sql')
        with self.assertRaisesRegex(ValueError, 'PRESERVATION_SNAPSHOT_SHA_MISMATCH'):
            bridges.audit_preservation(original, '0' * 64, original, hashlib.sha256(original.read_bytes()).hexdigest())

if __name__=='__main__':unittest.main()
