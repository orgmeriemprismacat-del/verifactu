"""Offline diagnostic contracts; no SQL evaluation or database connections.

Check source-count authority and public output boundaries. These checks do not
claim that MySQL executed the recursive token-classification query.
"""
import json
from pathlib import Path
import re
import unittest

import additive_schema_runner as sql_reader


HERE = Path(__file__).resolve().parent
DIAGNOSTICS = HERE.parents[2] / 'intranet/database/diagnostics'
POSTFLIGHT = DIAGNOSTICS / '2026_10_29_intra_dev_data_postflight_readonly.sql'
RBAC = DIAGNOSTICS / '2026_10_29_intra_dev_rbac_readonly.sql'


class IntraRbacDiagnosticsContract(unittest.TestCase):
    def test_both_diagnostics_contain_only_read_statements(self):
        for path in (POSTFLIGHT, RBAC):
            with self.subTest(path=path.name):
                statements = sql_reader.statements(path.read_text())
                self.assertTrue(statements)
                for statement in statements:
                    self.assertRegex(statement, r'^(?:SELECT|WITH)\b')
                    self.assertNotRegex(statement, r'(?i)\b(?:INSERT|UPDATE|DELETE|'
                        r'DROP|TRUNCATE|ALTER|CREATE|CALL|DO|GRANT|REVOKE|LOAD)\b')
                    # REPLACE(...) is a read-only string function in this query.
                    self.assertNotRegex(statement, r'(?i)\bREPLACE\b(?!\s*\()')
                    self.assertNotRegex(statement, r'(?i)\bINTO\s+(?:OUTFILE|DUMPFILE)\b')

    def test_counts_follow_original_table_authority_not_candidate_totals(self):
        audit = json.loads((HERE / 'audit_components/intra.json').read_text())
        originals = {rule['source'].split('.', 1)[1] for rule in audit['source_rules']
                     if rule['classification'] != 'EXCLUDE'}
        new_tables = {rule['target'].split('.', 1)[1]
                      for rule in audit['new_tables_policy']}
        self.assertEqual(len(originals), 11)
        self.assertEqual(len(new_tables), 6)
        self.assertFalse(originals & new_tables)
        query = sql_reader.statements(POSTFLIGHT.read_text())[0]
        records = {}
        for branch in re.split(r'\bUNION ALL\b', query):
            match = re.search(r"SELECT\s+'([^']+)'(?:\s+AS\s+relation_name)?\s*,\s*"
                r"COUNT\(\*\)(?:\s+AS\s+rows_present)?\s*,\s*(NULL|[0-9]+)"
                r"(?:\s+AS\s+rows_in_original)?\s*,\s*'([^']+)'"
                r"(?:\s+AS\s+comparison_basis)?\s+FROM\s+intra_dev\.([a-z_]+)\s*$",
                branch.strip(), re.I)
            self.assertIsNotNone(match, 'Expected aggregate count and explicit source basis')
            name, count, basis, physical = match.groups()
            self.assertEqual(name, physical)
            self.assertNotIn(name, records)
            records[name] = (count, basis)
        self.assertEqual(set(records), originals | new_tables)
        for name in originals:
            count, basis = records[name]
            self.assertTrue(count.isdecimal())
            self.assertEqual(basis, 'PINNED_ORIGINAL_ROW_COUNT')
        for name in new_tables:
            count, basis = records[name]
            self.assertEqual(count, 'NULL')
            expected = ('OWNER_CURRENT_TARGET_REPORT_REQUIRED' if name in
                {'intra_user_role', 'intra_apartat_permission', 'intra_role_permission'}
                else 'NEW_RUNTIME_NO_LEGACY_SOURCE')
            self.assertEqual(basis, expected)
        self.assertNotRegex(query, r'(?i)\b(?:PASS|FAIL)\b')

    def test_token_classification_exports_aggregates_without_raw_acl_or_user_ids(self):
        query, = [statement for statement in sql_reader.statements(RBAC.read_text())
                  if statement.startswith('WITH RECURSIVE')]
        final = re.search(r'\)\s*SELECT\s+(.*?)\s+FROM\s+classified\b', query, re.S | re.I)
        self.assertIsNotNone(final)
        projection = final[1]
        self.assertNotRegex(projection, r'(?i)\b(?:role_token|role_list|USUARI_ID)\b')
        self.assertEqual(len(re.findall(r'\bsource_id\b', projection)), 1)
        self.assertRegex(projection, r'COUNT\(DISTINCT\s+source_id\)\s+AS\s+affected_resources')
        self.assertIn('AS token_count', projection)
        self.assertIn('AS repeated_extra_tokens', projection)
        self.assertRegex(query, r'GROUP BY\s+origin,\s*token_status\s+ORDER BY\s+origin,\s*token_status\s*$')


if __name__ == '__main__':
    unittest.main()
