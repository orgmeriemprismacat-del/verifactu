"""Preserved responsible-version candidates at an explicit DATETIME; no SQL."""
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

import reconcile_nonfiscal_source_lineage as lineage
from test_current_reference_postflight import write_dump


AS_OF = '2026-10-30 00:00:00'
FIELDS = {**lineage.INTRA_ENTITY_FIELDS,
          'unselected': ('ID', 'PRIVATE_TEXT')}


class IntraEntityTemporalDiagnostics(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.path = Path(self.tmp.name) / 'intra.sql'

    def fixture(self, versions=None, entities=None):
        entities = entities if entities is not None else [{'ID': '1720001234', 'ID_RESP': '7'}]
        versions = versions if versions is not None else [
            {'ID': '21', 'ID_RESP': '7', 'DATAI': "'2026-01-01 00:00:00'", 'DATAF': 'NULL'}]
        write_dump(self.path, {'entitats': entities, 'entitats_resp': versions,
            'unselected': [{'ID': '1', 'PRIVATE_TEXT': "'DO_NOT_EXPORT_PRIVATE_NOTE'"}]}, FIELDS,
            {'entitats': ['CIF'], 'entitats_resp': ['NOM', 'CORREU']})
        # These are deliberately real columns of selected tables but not inputs.
        text = self.path.read_text().replace(', NULL, NULL);', ", 'DO_NOT_EXPORT_NAME', 'DO_NOT_EXPORT_EMAIL');")
        self.path.write_text(text)

    def diagnose(self, as_of=AS_OF):
        return lineage.intra_entity_temporal_diagnostics(self.path, as_of)

    def test_all_versions_are_candidates_without_new_identity_or_timezone(self):
        self.fixture([
            {'ID': '21', 'ID_RESP': '7', 'DATAI': "'2020-01-01 00:00:00'", 'DATAF': "'2021-01-01 00:00:00'"},
            {'ID': '22', 'ID_RESP': '7', 'DATAI': "'2021-01-01 00:00:00'", 'DATAF': 'NULL'}])
        report = self.diagnose()
        self.assertEqual(report['counts']['responsible_version_rows'], 2)
        self.assertEqual(report['counts']['multiversion_group_values'], 1)
        self.assertEqual(report['counts']['entity_one_active_candidate_rows'], 1)
        self.assertEqual(report['counts']['strict_overlap_pairs'], 0)
        self.assertEqual(report['counts']['inclusive_boundary_touch_pairs'], 1)
        self.assertEqual(report['timezone_authority'], 'NOT_ASSERTED_DATETIME_LITERAL_COMPARISON')
        self.assertFalse(report['history_writes_allowed'])
        self.assertFalse(report['fiscal_entitlement_inferred'])
        self.assertEqual(report['source_sha256_before'], report['source_sha256_after'])
        payload = json.dumps(report)
        for private in ('1720001234', 'DO_NOT_EXPORT', str(self.path)):
            self.assertNotIn(private, payload)

    def test_inclusive_boundary_and_strict_overlap_are_distinct(self):
        self.fixture([
            {'ID': '21', 'ID_RESP': '7', 'DATAI': "'2026-01-01 00:00:00'", 'DATAF': "'2026-01-10 00:00:00'"},
            {'ID': '22', 'ID_RESP': '7', 'DATAI': "'2026-01-10 00:00:00'", 'DATAF': "'2026-01-20 00:00:00'"},
            {'ID': '23', 'ID_RESP': '7', 'DATAI': "'2026-01-05 00:00:00'", 'DATAF': "'2026-01-08 00:00:00'"}])
        report = self.diagnose('2026-01-10 00:00:00')
        self.assertEqual(report['counts']['entity_multiple_active_candidate_rows'], 1)
        self.assertEqual(report['counts']['strict_overlap_pairs'], 1)
        self.assertEqual(report['counts']['inclusive_boundary_touch_pairs'], 1)
        self.assertEqual(self.diagnose('2026-01-10 00:00:00.000001')['counts']
                         ['entity_one_active_candidate_rows'], 1)

    def test_absent_group_and_inactive_history_are_review_without_reassignment(self):
        self.fixture([{'ID': '21', 'ID_RESP': '7', 'DATAI': "'2020-01-01 00:00:00'",
                       'DATAF': "'2021-01-01 00:00:00'"}],
                     [{'ID': '1', 'ID_RESP': '7'}, {'ID': '2', 'ID_RESP': '8'}])
        before = self.path.read_bytes()
        report = self.diagnose()
        self.assertEqual(report['counts']['entity_missing_group_rows'], 1)
        self.assertEqual(report['counts']['entity_no_active_candidate_rows'], 2)
        self.assertTrue(report['anomalies_observed'])
        self.assertEqual(before, self.path.read_bytes())

    def test_invalid_or_reversed_window_does_not_become_zero_active_or_zero_overlap(self):
        cases = [('NULL', 'NULL', 'invalid_window_rows'),
                 ("'0000-00-00 00:00:00'", 'NULL', 'invalid_window_rows'),
                 ("'2026-13-01 00:00:00'", 'NULL', 'invalid_window_rows'),
                 ("'2026-01-02 00:00:00'", "'2026-01-01 00:00:00'", 'reversed_window_rows')]
        for start, end, metric in cases:
            with self.subTest(start=start, end=end):
                self.fixture([{'ID': '21', 'ID_RESP': '7', 'DATAI': start, 'DATAF': end}])
                report = self.diagnose()
                self.assertEqual(report['counts'][metric], 1)
                self.assertEqual(report['counts']['entity_unqualified_window_rows'], 1)
                self.assertIsNone(report['counts']['entity_no_active_candidate_rows'])
                self.assertIsNone(report['counts']['entity_multiple_active_candidate_rows'])
                self.assertIsNone(report['counts']['strict_overlap_pairs'])
                self.assertIsNone(report['counts']['inclusive_boundary_touch_pairs'])
                self.assertFalse(report['entity_active_counts_complete'])

    def test_invalid_group_identity_is_review_and_full_active_counts_are_unqualified(self):
        for group in ('NULL', '0', '-1', "'7'", '2147483648'):
            with self.subTest(group=group):
                self.fixture([{'ID': '21', 'ID_RESP': group,
                    'DATAI': "'2026-01-01 00:00:00'", 'DATAF': 'NULL'}])
                report = self.diagnose()
                self.assertEqual(report['counts']['responsible_group_id_review_rows'], 1)
                self.assertIsNone(report['counts']['entity_no_active_candidate_rows'])
                self.assertIsNone(report['counts']['strict_overlap_pairs'])

    def test_empty_tables_with_complete_ddl_are_qualified_empty_without_acceptance(self):
        self.fixture([], [])
        report = self.diagnose()
        self.assertEqual(report['counts']['entity_rows'], 0)
        self.assertEqual(report['counts']['strict_overlap_pairs'], 0)
        self.assertTrue(report['entity_active_counts_complete'])
        self.assertTrue(report['review_required'])

    def test_missing_ddl_or_insert_field_is_not_a_zero(self):
        self.fixture()
        baseline = self.path.read_text()
        for original, renamed in [('CREATE TABLE `entitats_resp`', 'CREATE TABLE `other`'),
                                  ('`DATAI`', '`OTHER_DATE`'),
                                  ('INSERT INTO `entitats_resp`', 'INSERT INTO `other`')]:
            with self.subTest(original=original):
                self.path.write_text(baseline.replace(original, renamed))
                with self.assertRaises(lineage.Stop):
                    self.diagnose()

    def test_as_of_requires_explicit_literal_and_rejects_timezone_or_zero_date(self):
        for value in (None, '', '2026-10-30', '2026-10-30T00:00:00',
                      '2026-10-30 00:00:00Z', '2026-10-30 00:00:00+01:00',
                      '2026-10-30 00:00:00.1234567', '0000-01-01 00:00:00',
                      '2026-02-30 00:00:00'):
            with self.subTest(value=value), self.assertRaises(lineage.Stop):
                self.diagnose(value)

    def test_changed_input_or_helper_does_not_return_aggregates(self):
        self.fixture()
        original = lineage.dump.checked_dump_rows
        def changed(*args, **kwargs):
            yield from original(*args, **kwargs)
            self.path.write_text(self.path.read_text() + '\n')
        with patch.object(lineage.dump, 'checked_dump_rows', changed), \
                self.assertRaisesRegex(lineage.Stop, 'INPUT_CHANGED_DURING_DIAGNOSTIC'):
            self.diagnose()
        checksum = lineage.sha256
        calls = 0
        def changed_code(path):
            nonlocal calls
            if Path(path).name == 'sif_snapshot.py':
                calls += 1
                if calls > 1:
                    return '0' * 64
            return checksum(path)
        with patch.object(lineage, 'sha256', changed_code), \
                self.assertRaisesRegex(lineage.Stop, 'IMPLEMENTATION_CHANGED_DURING_DIAGNOSTIC'):
            self.diagnose()


if __name__ == '__main__':
    unittest.main()
