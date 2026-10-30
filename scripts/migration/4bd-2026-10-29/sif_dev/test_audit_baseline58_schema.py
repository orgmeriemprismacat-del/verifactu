"""Real-source model regression and SELECT-only boundary; no database writes."""
from pathlib import Path
import json
import unittest
from unittest.mock import patch
import audit_baseline58_schema as audit


class BaselineSchemaAudit(unittest.TestCase):
    def test_actual58_sources_reproduce_complete_model_and_first_producers(self):
        manifest = json.loads((audit.OWN_REPO / 'sif/src/Database/sif-baseline-check-contracts.json').read_text())
        paths = [audit.OWN_REPO / 'sif/database/migrations' / name for name in manifest['original58_baseline_sources']]
        model, events, unsupported, ignored = audit.model_sources(paths, audit.OWN_REPO)
        self.assertEqual(len(paths), 58)
        self.assertEqual(unsupported, [])
        self.assertEqual((len(model), sum(len(t['columns']) for t in model.values()),
            sum('PRIMARY' in t['indexes'] for t in model.values()),
            sum(len(t['indexes']) for t in model.values()),
            sum(len(t['foreign']) for t in model.values())), (89, 1335, 89, 386, 132))
        self.assertEqual([x['table'] for x in ignored], ['reconciliation_run', 'reconciliation_item'])
        self.assertEqual(model['reconciliation_run']['columns']['ID']['type'], 'bigint')
        self.assertEqual(model['reconciliation_run']['columns']['IDEMPOTENCY_KEY']['type'], 'varchar(140)')
        self.assertIn('UUID_CHANGE', model['course_change_event_legacy_20260915']['columns'])
        self.assertIn('UUID_EVENT', model['course_change_event']['columns'])
        self.assertEqual(sum(x['kind'] == 'CLOSED_PREPARED_RENAME_MODEL_ONLY' for x in events), 1)

    def test_all_sql_writes_and_stacked_queries_are_refused(self):
        for query in ['INSERT INTO x VALUES(1)', 'UPDATE x SET a=1', 'DELETE FROM x',
            'ALTER TABLE x ADD a INT', 'DROP CHECK x', 'CREATE TABLE x(a INT)',
            'TRUNCATE x', 'SET NAMES utf8mb4', 'GRANT SELECT ON x TO y',
            'SELECT 1; UPDATE x SET a=1', "SELECT 1 INTO OUTFILE '/tmp/x'",
            "SELECT 1 INTO DUMPFILE '/tmp/x'"]:
            with self.subTest(query=query), self.assertRaises(ValueError):
                audit.require_select(query)
        audit.require_select('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()')
        audit.require_select("SELECT 'DROP; UPDATE' AS label")

    def test_protected_targets_are_rejected_before_any_connection_or_source_read(self):
        with patch.object(audit, 'fetch_metadata') as connection:
            for schema in ['web_dev', 'gestio_dev', 'intra_dev', 'sif_dev', 'factures', 'main', 'migration_lab_x;DROP']:
                with self.subTest(schema=schema), self.assertRaisesRegex(ValueError, 'ISOLATED_MIGRATION_LAB_SCHEMA_REQUIRED'):
                    audit.audit('/missing', '/missing.sql', '0' * 64, '/missing.sock',
                        'd81e3c67-d3ea-11f1-887a-3ccf5d64db1f', schema, 'initial')
            connection.assert_not_called()

    def test_native_clause_serialization_does_not_erase_operators_or_literals(self):
        self.assertEqual(audit.native_clause("(`x` in (_utf8mb4\\'A\\'))"), "(`x` in (_utf8mb4'A'))")
        self.assertNotEqual(audit.native_clause('(`x` > 0)'), audit.native_clause('(`x` >= 0)'))
        self.assertNotEqual(audit.native_clause("(`x` = 'A')"), audit.native_clause("(`x` = 'B')"))

    def test_extra_escaped_closing_literal_is_blocked_instead_of_adopted(self):
        canonical = "(`x` = 'A')"
        manifest = {'checks': [{'table': 'fixture', 'name': 'chk_fixture',
            'final_producer': {'path': 'synthetic.sql'}, 'native_check_clause': canonical}]}
        for slash_count in (2, 3, 4):
            # One quote-boundary serialization layer is allowed. Additional
            # backslashes would alter the literal and must never compare exact.
            forged = "(`x` = 'A" + '\\' * slash_count + "')"
            physical = {'tables': {'fixture': {'checks': [{
                'CONSTRAINT_NAME': 'chk_fixture', 'ENFORCED': 'YES',
                'CHECK_CLAUSE': forged}]}}}
            with self.subTest(slash_count=slash_count), self.assertRaisesRegex(
                ValueError, 'UNSUPPORTED_CHECK_QUOTE_SERIALIZATION'):
                audit.check_gaps(manifest, physical)

    def test_literal_backslashes_and_unknown_serialization_are_blocked(self):
        for value in ("(`x` = 'A" + '\\' + "B')", "(`x` = '" + '\\' * 2 + "')"):
            with self.subTest(value=value), self.assertRaisesRegex(
                ValueError, 'UNSUPPORTED_CHECK_QUOTE_SERIALIZATION'):
                audit.native_clause(value)


if __name__ == '__main__': unittest.main()
