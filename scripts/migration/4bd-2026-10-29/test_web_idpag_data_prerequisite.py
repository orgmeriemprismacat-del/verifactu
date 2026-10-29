#!/usr/bin/env python3
"""IDPAG prerequisite and post-backfill reconciliation in isolated MySQL only.

Every schema is a fresh migration_lab_* namespace. Fixtures are synthetic;
these tests never connect to hosting names or import original row data.
"""
import os
from pathlib import Path
import re
import sys
import unittest
import uuid
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent))
import additive_schema_runner as ddl
import prepare_idpag_sequence_schema as prerequisite
import reconcile_idpag_highwater as highwater


def normalized(sql):
    return re.sub(r'\s+', ' ', sql).strip().rstrip(';')


class CanonicalDDL(unittest.TestCase):
    def test_new_prerequisite_is_original_create_only_without_data_write(self):
        original = highwater.SOURCE.read_text()
        match = re.search(
            r'(?ms)^CREATE TABLE IF NOT EXISTS idpag_sequence\b.*?;', original)
        self.assertIsNotNone(match)
        create = prerequisite.canonical_create()
        self.assertEqual(normalized(create), normalized(match.group()))
        self.assertEqual(ddl.statements(prerequisite.CREATE_SOURCE.read_text()), [create])
        self.assertNotRegex(create, r'(?i)\b(?:INSERT|UPDATE|DELETE|REPLACE|TRUNCATE|DROP)\b')
        self.assertIn('chk_idpag_sequence_singleton CHECK (ID = 1)', create)

    def test_offline_execution_contract_keeps_highwater_after_complete_verification(self):
        import prepare_four_db_migration as pipeline
        with patch.object(ddl, 'connection', side_effect=AssertionError('offline DB connection')) as connect, \
             patch.object(ddl, 'rows', side_effect=AssertionError('offline SQL query')) as query, \
             patch.object(prerequisite, 'apply', side_effect=AssertionError('offline schema write')) as write:
            contract = pipeline.web_data_execution_sequence()
        connect.assert_not_called()
        query.assert_not_called()
        write.assert_not_called()
        self.assertFalse(contract['application_allowed'])
        self.assertTrue(contract['no_connections_made'])
        self.assertFalse(contract['idpag_structure']['counter_initialization_in_this_phase'])
        self.assertEqual(contract['idpag_structure']['create_source_sha256'],
                         prerequisite.CREATE_SOURCE_SHA256)

        phases = {phase['id']: phase for phase in contract['phases']}
        def ancestors(name):
            result = set()
            todo = list(phases[name].get('after', []))
            while todo:
                previous = todo.pop()
                self.assertIn(previous, phases)
                if previous not in result:
                    result.add(previous)
                    todo.extend(phases[previous].get('after', []))
            return result

        self.assertTrue({'idpag_structure', 'other_web_structure', 'web_data_apply',
                         'web_data_verify'}.issubset(ancestors('fresh_idpag_highwater')))
        self.assertTrue({'all_web_batches_verified', 'no_max_batches_limit',
                         'no_partial_web_table_selection', 'zero_missing_or_divergent_rows',
                         'fresh_target_reconciliation'}.issubset(
                             phases['web_data_verify']['requires']))
        self.assertIn('new_post_import_private_plan',
                      phases['fresh_idpag_highwater']['requires'])
        self.assertFalse(phases['fresh_idpag_highwater']['reserves_new_id'])
        self.assertFalse(phases['fresh_idpag_highwater']['enables_allocator'])
        self.assertTrue(contract['dry_run_is_not_import_verification'])


@unittest.skipUnless(os.getenv('PRISMA_MIGRATION_DB_SOCKET'),
                     'local isolated MySQL socket required')
class LocalMySQL(unittest.TestCase):
    def setUp(self):
        import pymysql
        self.schema = 'migration_lab_web_idpag_prereq_' + uuid.uuid4().hex[:20]
        server = pymysql.connect(
            unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'],
            user='root', autocommit=True)
        try:
            with server.cursor() as cur:
                cur.execute('CREATE DATABASE ' + ddl.ident(self.schema)
                            + ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')
        finally:
            server.close()
        self.db = ddl.connection(self.schema)
        self.addCleanup(self.db.close)

    def sql(self, query):
        with self.db.cursor() as cur:
            cur.execute(query)

    def rows(self, query):
        return ddl.rows(self.db, query, ())

    def bootstrap(self):
        plan = prerequisite.plan(self.db)
        self.assertEqual(plan['state'], 'PENDING')
        self.assertEqual(plan['action'], 'CREATE_TABLE')
        self.assertEqual(plan['row_count'], 0)
        result = prerequisite.apply(self.db, plan, writers_quiesced=True)
        self.assertTrue(result['applied'])
        self.assertEqual(result['action'], 'CREATE_TABLE')
        self.assertFalse(result['counter_initialized_by_this_phase'])
        self.assertTrue(result['no_id_reserved'])
        self.assertEqual(result['postflight']['state'], 'ALREADY_PRESENT')
        self.assertEqual(result['postflight']['action'], 'NONE')
        return result

    def test_missing_table_is_created_empty_and_replay_is_none(self):
        self.assertIsNone(ddl.catalog(self.db, 'idpag_sequence'))
        self.bootstrap()
        self.assertEqual(self.rows('SELECT ID,LAST_IDPAG FROM idpag_sequence'), [])
        physical = ddl.catalog(self.db, 'idpag_sequence')
        self.assertEqual(prerequisite.schema_issues(physical, []), [])
        self.assertEqual([c['CONSTRAINT_NAME'] for c in physical['checks']],
                         [prerequisite.CHECK_NAME])
        replay = prerequisite.apply(
            self.db, prerequisite.plan(self.db), writers_quiesced=True)
        self.assertFalse(replay['applied'])
        self.assertEqual(replay['postflight']['action'], 'NONE')
        self.assertEqual(self.rows('SELECT ID,LAST_IDPAG FROM idpag_sequence'), [])

    def test_existing_bad_columns_remain_unchanged_in_review(self):
        self.sql('CREATE TABLE idpag_sequence (ID INT NOT NULL PRIMARY KEY,'
                 'LAST_IDPAG BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB')
        self.sql('INSERT INTO idpag_sequence VALUES(1,999)')
        before = ddl.catalog(self.db, 'idpag_sequence')
        rows_before = self.rows('SELECT ID,LAST_IDPAG FROM idpag_sequence')
        plan = prerequisite.plan(self.db)
        self.assertEqual(plan['state'], 'REVIEW')
        self.assertIn('IDPAG_SEQUENCE_COLUMN_DIFF', plan['review_codes'])
        with self.assertRaisesRegex(prerequisite.Stop, 'IDPAG_SCHEMA_REVIEW_REQUIRED'):
            prerequisite.apply(self.db, plan, writers_quiesced=True)
        self.assertEqual(ddl.catalog(self.db, 'idpag_sequence'), before)
        self.assertEqual(self.rows('SELECT ID,LAST_IDPAG FROM idpag_sequence'), rows_before)

    def test_same_named_view_is_review_and_is_not_replaced(self):
        self.sql('CREATE VIEW idpag_sequence AS SELECT 1 AS ID, 88 AS LAST_IDPAG')
        plan = prerequisite.plan(self.db)
        self.assertEqual(plan['state'], 'REVIEW')
        self.assertIn('IDPAG_SEQUENCE_TABLE_DIFF', plan['review_codes'])
        with self.assertRaisesRegex(prerequisite.Stop, 'IDPAG_SCHEMA_REVIEW_REQUIRED'):
            prerequisite.apply(self.db, plan, writers_quiesced=True)
        self.assertEqual(self.rows(
            "SELECT TABLE_TYPE FROM information_schema.TABLES "
            "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='idpag_sequence'"),
            [{'TABLE_TYPE': 'VIEW'}])
        self.assertEqual(self.rows('SELECT ID,LAST_IDPAG FROM idpag_sequence'),
                         [{'ID': 1, 'LAST_IDPAG': 88}])

    def test_foreign_check_name_collision_blocks_before_create(self):
        self.sql('CREATE TABLE other_counter (ID INT, CONSTRAINT '
                 'chk_idpag_sequence_singleton CHECK (ID=1)) ENGINE=InnoDB')
        plan = prerequisite.plan(self.db)
        self.assertEqual(plan['state'], 'REVIEW')
        self.assertIn('IDPAG_SEQUENCE_CHECK_NAME_COLLISION', plan['review_codes'])
        with self.assertRaisesRegex(prerequisite.Stop, 'IDPAG_SCHEMA_REVIEW_REQUIRED'):
            prerequisite.apply(self.db, plan, writers_quiesced=True)
        self.assertIsNone(ddl.catalog(self.db, 'idpag_sequence'))

    def test_occupied_name_after_reviewed_plan_is_refused(self):
        reviewed = prerequisite.plan(self.db)
        self.assertEqual(reviewed['action'], 'CREATE_TABLE')
        self.sql('CREATE VIEW idpag_sequence AS SELECT 1 AS ID, 123 AS LAST_IDPAG')
        with self.assertRaisesRegex(prerequisite.Stop, 'IDPAG_SCHEMA_REVIEWED_PLAN_CHANGED'):
            prerequisite.apply(self.db, reviewed, writers_quiesced=True)
        self.assertEqual(self.rows('SELECT ID,LAST_IDPAG FROM idpag_sequence'),
                         [{'ID': 1, 'LAST_IDPAG': 123}])

    def test_bootstrap_backfill_verify_then_fresh_monotonic_highwater(self):
        self.sql('CREATE TABLE inscripcions '
                 '(ID INT PRIMARY KEY,IDPAG BIGINT) ENGINE=InnoDB')
        self.sql('CREATE TABLE respGrups '
                 '(ID INT PRIMARY KEY,IDPAG BIGINT) ENGINE=InnoDB')
        self.bootstrap()
        premature = highwater.plan(self.db)
        self.assertEqual(premature['minimum_highwater'], 0)
        self.assertIsNone(premature['sequence_current'])

        # Synthetic historical import phase: preserve original PK and shared IDPAG.
        self.sql('INSERT INTO inscripcions VALUES '
                 '(1004,4000),(1005,4000),(1006,6700)')
        self.sql('INSERT INTO respGrups VALUES (19,9000),(20,4000)')
        original_enrollments = [
            {'ID': 1004, 'IDPAG': 4000}, {'ID': 1005, 'IDPAG': 4000},
            {'ID': 1006, 'IDPAG': 6700}]
        original_groups = [{'ID': 19, 'IDPAG': 9000}, {'ID': 20, 'IDPAG': 4000}]
        self.assertEqual(self.rows('SELECT ID,IDPAG FROM inscripcions ORDER BY ID'),
                         original_enrollments)
        self.assertEqual(self.rows('SELECT ID,IDPAG FROM respGrups ORDER BY ID'),
                         original_groups)
        self.assertEqual(self.rows('SELECT ID,LAST_IDPAG FROM idpag_sequence'), [])

        with self.assertRaisesRegex(highwater.Stop, 'IDPAG_REVIEWED_PLAN_CHANGED'):
            highwater.apply(self.db, premature, writers_quiesced=True)
        fresh = highwater.plan(self.db)
        self.assertEqual(fresh['state'], 'PENDING')
        self.assertEqual(fresh['minimum_highwater'], 9000)
        self.sql('SELECT LAST_INSERT_ID(12345)')
        result = highwater.apply(self.db, fresh, writers_quiesced=True)
        self.assertTrue(result['updated'])
        self.assertTrue(result['no_id_reserved'])
        self.assertEqual(result['postflight']['sequence_current'], 9000)
        self.assertEqual(self.rows('SELECT LAST_INSERT_ID() AS value'), [{'value': 12345}])
        self.assertEqual(self.rows('SELECT ID,IDPAG FROM inscripcions ORDER BY ID'),
                         original_enrollments)
        self.assertEqual(self.rows('SELECT ID,IDPAG FROM respGrups ORDER BY ID'),
                         original_groups)
        self.assertFalse(highwater.apply(
            self.db, highwater.plan(self.db), writers_quiesced=True)['updated'])

        self.sql('UPDATE idpag_sequence SET LAST_IDPAG=9500 WHERE ID=1')
        self.assertFalse(highwater.apply(
            self.db, highwater.plan(self.db), writers_quiesced=True)['updated'])
        self.assertEqual(self.rows('SELECT ID,LAST_IDPAG FROM idpag_sequence'),
                         [{'ID': 1, 'LAST_IDPAG': 9500}])


if __name__ == '__main__':
    unittest.main()
