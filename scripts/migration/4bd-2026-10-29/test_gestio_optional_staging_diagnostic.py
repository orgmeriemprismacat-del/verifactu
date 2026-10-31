"""Execute the GESTIO inventory SELECTs against synthetic SQLite metadata.

This exercises the actual membership/count SQL, not a second classifier. SQLite
is an in-memory compatibility adapter; this is not a MySQL or hosting proof.
No application table, private dump, credential or external database is used.
"""
from __future__ import annotations

import json
from pathlib import Path
import re
import sqlite3
import unittest

import additive_schema_runner as sql_reader

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[2]
SOURCE = REPO / 'gestio/database/diagnostics/2026_10_11_gestio_dev_14_tables_pre_postflight_readonly.sql'
PK_MAP = HERE / 'verified_pk_map.json'
OPTIONAL = {'intranet', 'legacy_facts_rels_snapshot'}


def metadata_query(query):
    """Only the old source's JSON_TABLE spelling needs a SQLite adapter.

    The corrected source runs its first three queries unchanged. Keeping this
    narrow adapter lets the same semantic tests reproduce the old defects.
    """
    return re.sub(
        r"SELECT name FROM JSON_TABLE\(\s*('(?:[^']|'')*'),\s*'\$\[\*\]'\s*"
        r"COLUMNS\(name VARCHAR\(128\) PATH '\$'\)\s*\)\s*AS j",
        r'SELECT value AS name FROM json_each(\1)', query)


class GestioOptionalStagingDiagnostic(unittest.TestCase):
    def setUp(self):
        self.required = set(json.loads(PK_MAP.read_text())['target_primary_keys']['gestio_dev'])
        self.assertEqual(len(self.required), 13)
        self.assertFalse(self.required & OPTIONAL)
        self.raw_source = SOURCE.read_text()
        # The old diagnostic selected the real schema explicitly. Ignore that
        # one legacy context directive only for semantic comparison; the
        # read-only contract test below still rejects it in the source.
        adapted_source = re.sub(r'(?m)^USE `gestio_dev`;[ \t]*$', '', self.raw_source)
        self.source_statements = sql_reader.statements(adapted_source)
        self.queries = [statement for statement in self.source_statements
                        if re.match(r'^(?:SELECT|WITH)\b', statement)]
        self.db = sqlite3.connect(':memory:')
        self.db.row_factory = sqlite3.Row
        self.db.create_function('DATABASE', 0, lambda: 'synthetic_metadata_only')
        self.db.create_function('VERSION', 0, lambda: 'SQLite metadata adapter; not MySQL validation')
        self.db.execute("ATTACH DATABASE ':memory:' AS information_schema")
        self.db.execute('CREATE TABLE information_schema.TABLES ('
                        'TABLE_SCHEMA TEXT, TABLE_NAME TEXT, TABLE_TYPE TEXT, '
                        'ENGINE TEXT, TABLE_COLLATION TEXT)')
        self.addCleanup(self.db.close)

    def metadata(self, tables, *, schema='gestio_dev', kind='BASE TABLE', engine='InnoDB'):
        self.db.executemany('INSERT INTO information_schema.TABLES VALUES (?,?,?,?,?)',
            [(schema, table, kind, engine, 'utf8mb4_unicode_ci') for table in tables])

    def rows(self, index):
        return [dict(row) for row in self.db.execute(metadata_query(self.queries[index]))]

    def names(self, index, column):
        return {row[column] for row in self.rows(index)}

    def test_staging_absence_is_not_missing(self):
        self.metadata(self.required)
        self.assertEqual(self.names(1, 'missing_table'), set())

    def test_staging_presence_is_not_unexpected(self):
        self.metadata(self.required | {'legacy_facts_rels_snapshot'})
        self.assertEqual(self.names(2, 'unexpected_table'), set())

    def test_empty_metadata_reports_only_the_canonical_active_set(self):
        self.assertEqual(self.names(1, 'missing_table'), self.required)
        self.assertEqual(self.names(2, 'unexpected_table'), set())
        summary, = self.rows(0)
        self.assertEqual(summary['total_tables'], 0)
        self.assertEqual(summary['target_business_tables'], 13)
        self.assertEqual(summary['business_tables'], 0)

    def test_retired_and_staging_combinations_do_not_change_business_requirement(self):
        for extras in (set(), {'intranet'}, {'legacy_facts_rels_snapshot'}, OPTIONAL):
            with self.subTest(extras=sorted(extras)):
                self.db.execute('DELETE FROM information_schema.TABLES')
                self.metadata(self.required | extras)
                self.assertEqual(self.names(1, 'missing_table'), set())
                self.assertEqual(self.names(2, 'unexpected_table'), set())
                summary, = self.rows(0)
                self.assertEqual(summary['total_tables'], 13 + len(extras))
                self.assertEqual(summary['target_business_tables'], 13)
                self.assertEqual(summary['business_tables'], 13)
                self.assertEqual(summary['retired_other_system_tables'], int('intranet' in extras))
                self.assertEqual(summary['optional_staging_tables'],
                                 int('legacy_facts_rels_snapshot' in extras))

    def test_each_missing_active_table_remains_visible_with_optional_tables_present(self):
        for missing in sorted(self.required):
            with self.subTest(missing=missing):
                self.db.execute('DELETE FROM information_schema.TABLES')
                self.metadata((self.required - {missing}) | OPTIONAL)
                self.assertEqual(self.names(1, 'missing_table'), {missing})
                self.assertEqual(self.names(2, 'unexpected_table'), set())
                self.assertEqual(self.rows(0)[0]['business_tables'], 12)

    def test_unrelated_extra_table_is_reviewed_without_masking_optional_tables(self):
        self.metadata(self.required | OPTIONAL | {'synthetic_extra_table'})
        self.assertEqual(self.names(1, 'missing_table'), set())
        self.assertEqual(self.names(2, 'unexpected_table'), {'synthetic_extra_table'})
        self.assertEqual(self.rows(0)[0]['business_tables'], 13)

    def test_other_schema_metadata_does_not_satisfy_the_target(self):
        self.metadata(self.required | OPTIONAL, schema='synthetic_other_schema')
        self.assertEqual(self.names(1, 'missing_table'), self.required)
        self.assertEqual(self.names(2, 'unexpected_table'), set())
        self.assertEqual(self.rows(0)[0]['total_tables'], 0)

    def test_view_cannot_satisfy_a_required_base_table(self):
        self.metadata(self.required - {'factures'})
        self.metadata({'factures'}, kind='VIEW')
        self.assertEqual(self.names(1, 'missing_table'), {'factures'})
        self.assertEqual(self.rows(0)[0]['business_tables'], 12)

    def test_engine_context_includes_existing_optional_objects_without_adopting_them(self):
        self.metadata(self.required)
        self.metadata(OPTIONAL, engine='MyISAM')
        summary, = self.rows(0)
        self.assertEqual(summary['total_tables'], 15)
        self.assertEqual(summary['business_tables'], 13)
        self.assertEqual(summary['innodb_tables'], 13)
        self.assertEqual(summary['non_innodb'], 2)
        self.assertEqual(summary['optional_staging_tables'], 1)
        self.assertNotIn('approved_staging_tables', summary)

    def test_production_diagnostic_contains_only_read_statements(self):
        self.assertNotRegex(self.raw_source, r'(?mi)^\s*USE\b')
        self.assertEqual(len(self.source_statements), 7)
        for query in self.source_statements:
            self.assertRegex(query, r'^(?:SELECT|WITH)\b')
            self.assertNotRegex(query, r'(?i)\b(?:USE|INSERT|UPDATE|DELETE|REPLACE|'
                                     r'DROP|TRUNCATE|ALTER|CREATE|CALL|DO|GRANT|REVOKE|LOAD)\b')
            self.assertNotRegex(query, r'(?i)\bINTO\s+(?:OUTFILE|DUMPFILE)\b')


if __name__ == '__main__':
    unittest.main()
