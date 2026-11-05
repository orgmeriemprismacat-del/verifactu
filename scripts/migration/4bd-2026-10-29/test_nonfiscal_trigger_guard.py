#!/usr/bin/env python3
"""Trigger metadata/side-effect guards; only fresh network-none MySQL labs."""
import copy
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import time
import unittest
from unittest.mock import patch
import types
import uuid

import nonfiscal_batch_runner as batch
import test_nonfiscal_batch_runner as fixtures
from test_nonfiscal_batch_runner import FakeCursor, FakeDB, row


TABLE = 'inscripcions'
SCHEMA = 'migration_lab_trigger_guard_fixture'
SCHEMA_GRANT = [{'GRANT_SCOPE': 'SCHEMA', 'TABLE_NAME': None}]
TABLE_GRANT = [{'GRANT_SCOPE': 'TABLE', 'TABLE_NAME': TABLE}]
GLOBAL_GRANT = [{'GRANT_SCOPE': 'GLOBAL', 'TABLE_NAME': None}]


class MetadataCursor:
    def __init__(self):
        self.identity = {'account': 'synthetic@localhost', 'partial_revokes': 0,
                         'schema_name': SCHEMA}
        self.grants = copy.deepcopy(SCHEMA_GRANT)
        self.triggers = []
        self.queries = []
        self.result = []

    def execute(self, sql, params=()):
        if not sql.startswith('SELECT '):
            raise AssertionError('Trigger gate may execute only SELECT')
        self.queries.append((sql, params))
        if sql.startswith('SELECT CURRENT_USER()'):
            self.result = [self.identity]
        elif 'information_schema.USER_PRIVILEGES' in sql:
            self.result = self.grants
        elif 'information_schema.TRIGGERS' in sql:
            self.result = self.triggers
        else:
            raise AssertionError('Unexpected trigger gate query')

    def fetchone(self):
        return self.result[0] if self.result else None

    def fetchall(self):
        return self.result


class DirectVisibility(unittest.TestCase):
    def check(self, cursor):
        return batch.runtime_trigger_absence(cursor, SCHEMA, TABLE)

    def test_exact_schema_and_table_grants_qualify(self):
        for grants in (SCHEMA_GRANT, TABLE_GRANT):
            with self.subTest(grants=grants):
                cursor = MetadataCursor()
                cursor.grants = copy.deepcopy(grants)
                proof = self.check(cursor)
                self.assertEqual(proof['visible_trigger_count'], 0)
                self.assertEqual(proof['policy'], batch.TRIGGER_GUARD_POLICY)
                self.assertNotIn('synthetic', json.dumps(proof))
                self.assertNotIn('GRANT_SCOPE', json.dumps(proof))
                self.assertEqual(cursor.queries[1][1],
                                 ("'synthetic'@'localhost'",) * 3 + (TABLE,))

    def test_global_grant_qualifies_only_with_partial_revokes_off(self):
        cursor = MetadataCursor()
        cursor.grants = copy.deepcopy(GLOBAL_GRANT)
        self.check(cursor)
        cursor.identity['partial_revokes'] = 1
        with self.assertRaisesRegex(batch.Stop, 'VISIBILITY_NOT_QUALIFIED'):
            self.check(cursor)
        self.assertEqual(len([q for q, _ in cursor.queries if 'information_schema.TRIGGERS' in q]), 1)

    def test_exact_schema_or_table_grant_still_qualifies_with_partial_revokes_on(self):
        for grants in (SCHEMA_GRANT, TABLE_GRANT, GLOBAL_GRANT + TABLE_GRANT):
            with self.subTest(grants=grants):
                cursor = MetadataCursor()
                cursor.identity['partial_revokes'] = '1'
                cursor.grants = copy.deepcopy(grants)
                self.check(cursor)

    def test_empty_or_role_only_metadata_is_not_absence_proof(self):
        cursor = MetadataCursor()
        cursor.grants = []
        with self.assertRaisesRegex(batch.Stop, 'VISIBILITY_NOT_QUALIFIED'):
            self.check(cursor)
        self.assertFalse(any('information_schema.TRIGGERS' in q for q, _ in cursor.queries))

    def test_wrong_table_case_and_malformed_grants_are_rejected(self):
        for grants in ([{'GRANT_SCOPE': 'TABLE', 'TABLE_NAME': 'Inscripcions'}],
                       [{'GRANT_SCOPE': 'TABLE', 'TABLE_NAME': 'other'}],
                       [{'GRANT_SCOPE': 'ROLE', 'TABLE_NAME': None}],
                       [{'GRANT_SCOPE': 'SCHEMA', 'TABLE_NAME': TABLE}],
                       [{'GRANT_SCOPE': 'SCHEMA', 'TABLE_NAME': None, 'extra': 'unknown'}],
                       SCHEMA_GRANT * 2, None, {}):
            with self.subTest(grants=grants):
                cursor = MetadataCursor()
                cursor.grants = grants
                with self.assertRaisesRegex(batch.Stop, 'GRANTS_UNKNOWN'):
                    self.check(cursor)

    def test_unknown_identity_schema_or_partial_revoke_state_is_rejected(self):
        for changes in ({'schema_name': 'other'}, {'account': 'odd@name@localhost'},
                        {'account': "unsafe'@localhost"}, {'account': 'anonymous'},
                        {'partial_revokes': None}, {'partial_revokes': True},
                        {'partial_revokes': 2}, {'partial_revokes': 'ON'}):
            with self.subTest(changes=changes):
                cursor = MetadataCursor()
                cursor.identity.update(changes)
                with self.assertRaisesRegex(batch.Stop, 'IDENTITY_UNKNOWN'):
                    self.check(cursor)

    def test_any_trigger_requires_review_including_update_or_delete_only(self):
        for event in ('INSERT', 'UPDATE', 'DELETE'):
            with self.subTest(event=event):
                cursor = MetadataCursor()
                cursor.triggers = [{'TRIGGER_NAME': 'unreviewed',
                                    'EVENT_MANIPULATION': event, 'ACTION_TIMING': 'AFTER'}]
                with self.assertRaisesRegex(batch.Stop, 'TARGET_TABLE_RUNTIME_TRIGGERS_REQUIRE_REVIEW'):
                    self.check(cursor)
                with self.assertRaisesRegex(batch.Stop, 'ADMINISTRATIVE_TABLE_RUNTIME_TRIGGERS_REQUIRE_REVIEW'):
                    batch.runtime_trigger_absence(cursor, SCHEMA, TABLE, administrative=True)

    def test_unknown_catalog_does_not_qualify_as_empty(self):
        cursor = MetadataCursor()
        cursor.triggers = None
        with self.assertRaisesRegex(batch.Stop, 'CATALOG_UNKNOWN'):
            self.check(cursor)

    def test_empty_native_tuple_is_supported_and_proof_binds_grants(self):
        cursor = MetadataCursor()
        cursor.triggers = ()
        before = self.check(cursor)
        cursor.grants = copy.deepcopy(TABLE_GRANT)
        self.assertNotEqual(self.check(cursor), before)


class GuardedDB(FakeDB):
    def __init__(self, store, schema, state):
        super().__init__(store, schema)
        self.state = state
        self.transaction = False
        self.metadata_locked = False

    def cursor(self):
        return GuardedCursor(self)

    def begin(self):
        super().begin()
        self.transaction = True
        self.state['events'].append('begin')

    def commit(self):
        self.state['events'].append('commit')
        super().commit()
        self.transaction = self.metadata_locked = False

    def rollback(self):
        self.state['events'].append('rollback')
        super().rollback()
        self.transaction = self.metadata_locked = False


class GuardedCursor(FakeCursor):
    def execute(self, sql, params=()):
        if sql.endswith(' LIMIT 0'):
            if not self.db.transaction:
                raise AssertionError('Target MDL must be acquired inside a transaction')
            self.db.metadata_locked = True
            self.db.state['events'].append('metadata_lock')
        if any(marker in sql for marker in ('information_schema.TABLES', 'information_schema.COLUMNS',
               'information_schema.STATISTICS', 'CURRENT_USER()', 'information_schema.TRIGGERS')):
            if not self.db.metadata_locked:
                raise AssertionError('Target physical guards must follow the metadata lock')
        if sql.startswith('SELECT CURRENT_USER()'):
            self.db.state['guard_calls'] += 1
        if sql.startswith('INSERT INTO '):
            if not self.db.metadata_locked:
                raise AssertionError('INSERT requires the target metadata lock')
            self.db.state['events'].append('insert')
        super().execute(sql, params)
        if 'information_schema.USER_PRIVILEGES' in sql:
            grants = self.db.state['grants']
            if self.db.state.get('drift') and self.db.state['guard_calls'] > 1:
                grants = TABLE_GRANT
            self.results = copy.deepcopy(grants)
        if 'information_schema.TRIGGERS' in sql:
            self.results = copy.deepcopy(self.db.state['triggers'])


class BatchSideEffectGate(unittest.TestCase):
    def setUp(self):
        self.folder = tempfile.TemporaryDirectory()
        self.addCleanup(self.folder.cleanup)
        self.root = Path(self.folder.name)
        source, _ = fixtures.TestRollbackAndTamper.source(self, self.root, row(TABLE, 1, 'synthetic'))
        self.package = self.root / 'bundle'
        batch.prepare(source, self.package, self.root, 10)
        self.manifest = (self.package / 'manifest.json').read_bytes()
        self.storage = {}
        self.state = {'grants': copy.deepcopy(SCHEMA_GRANT), 'triggers': [],
                      'events': [], 'guard_calls': 0}
        driver = types.SimpleNamespace(connect=lambda **kw: GuardedDB(self.storage, kw['database'], self.state),
                                       cursors=types.SimpleNamespace(DictCursor=object))
        self.environment = patch.dict(os.environ, {
            'PRISMA_MIGRATION_DB_SOCKET': '', 'PRISMA_MIGRATION_DB_HOST': 'synthetic',
            'PRISMA_MIGRATION_DB_USER': 'synthetic', 'PRISMA_MIGRATION_DB_PASSWORD': 'fixture',
            'PRISMA_MIGRATION_DB_SERVER_UUID': '00000000-0000-4000-8000-000000000001',
            'PRISMA_MIGRATION_DEV_APPROVED': 'YES',
            'PRISMA_MIGRATION_REVIEWED_DATA_APPROVED': 'YES'})
        for context in (self.environment, patch.dict(sys.modules, {'pymysql': driver}),
                        patch.object(batch, 'key_map', return_value={'web_dev': {TABLE: ['ID']}})):
            context.start()
            self.addCleanup(context.stop)

    def process(self, mode='apply'):
        return batch.process(self.package, mode, 'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES', 0)

    def assert_blocked_before_insert(self, mode, error):
        with self.assertRaisesRegex(batch.Stop, 'BATCH_FAILED'):
            self.process(mode)
        self.assertEqual(self.storage, {})
        self.assertNotIn('insert', self.state['events'])
        self.assertNotIn('commit', self.state['events'])
        self.assertIn(error, (self.package / 'batch_execution_log.jsonl').read_text())
        self.assertEqual((self.package / 'manifest.json').read_bytes(), self.manifest)

    def test_hidden_trigger_visibility_blocks_before_insert_in_all_modes(self):
        self.state['grants'] = []
        for mode in ('apply', 'dry-run', 'verify'):
            with self.subTest(mode=mode):
                self.assert_blocked_before_insert(mode, 'RUNTIME_TRIGGER_METADATA_VISIBILITY_NOT_QUALIFIED')

    def test_visible_trigger_blocks_before_insert_in_all_modes(self):
        self.state['triggers'] = [{'TRIGGER_NAME': 'unreviewed'}]
        for mode in ('apply', 'dry-run', 'verify'):
            with self.subTest(mode=mode):
                self.assert_blocked_before_insert(mode, 'TARGET_TABLE_RUNTIME_TRIGGERS_REQUIRE_REVIEW')

    def test_metadata_lock_and_fresh_gate_precede_commit(self):
        result = self.process()
        self.assertEqual(result['inserted'], 1)
        self.assertEqual(self.state['guard_calls'], 2)
        self.assertEqual(self.state['events'], ['begin', 'metadata_lock', 'insert', 'commit'])
        journal = (self.package / 'batch_execution_log.jsonl').read_text()
        self.assertIn(batch.TRIGGER_GUARD_POLICY, journal)
        self.assertNotIn('synthetic@', journal)
        self.assertNotIn('GRANT_SCOPE', journal)

    def test_grant_drift_before_commit_rolls_back_batch(self):
        self.state['drift'] = True
        with self.assertRaisesRegex(batch.Stop, 'BATCH_FAILED'):
            self.process()
        self.assertEqual(self.storage, {})
        self.assertIn('insert', self.state['events'])
        self.assertNotIn('commit', self.state['events'])
        self.assertIn('RUNTIME_TRIGGER_VISIBILITY_CHANGED_DURING_BATCH',
                      (self.package / 'batch_execution_log.jsonl').read_text())

    def test_resume_rechecks_gate_even_for_previously_committed_rows(self):
        self.process()
        before = copy.deepcopy(self.storage)
        self.state['events'].clear()
        self.state['triggers'] = [{'TRIGGER_NAME': 'new-unreviewed'}]
        with self.assertRaisesRegex(batch.Stop, 'BATCH_FAILED'):
            self.process()
        self.assertEqual(self.storage, before)
        self.assertNotIn('insert', self.state['events'])


REQUIRED = ('PRISMA_MIGRATION_DB_SOCKET', 'PRISMA_MYSQL_LAB_CONTAINER',
            'PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID')


@unittest.skipUnless(all(os.getenv(name) for name in REQUIRED),
                     'explicit isolated MySQL trigger guard lab required')
class NativeTriggerGuard(unittest.TestCase):
    def setUp(self):
        import pymysql
        self.pymysql = pymysql
        environment = {k: v for k, v in os.environ.items() if k not in
                       ('DOCKER_HOST', 'DOCKER_CONTEXT', 'DOCKER_TLS', 'DOCKER_TLS_VERIFY', 'DOCKER_CERT_PATH')}
        inspected = subprocess.run(['docker', '--host=unix:///var/run/docker.sock', 'inspect',
            os.environ['PRISMA_MYSQL_LAB_CONTAINER']], env=environment, capture_output=True,
            text=True, check=True)
        info = json.loads(inspected.stdout)[0]
        self.assertEqual(info['HostConfig']['NetworkMode'], 'none')
        self.assertTrue(info['State']['Running'])
        self.schema = 'migration_lab_trigger_guard_' + uuid.uuid4().hex
        self.server = pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'],
                                      user='root', autocommit=True)
        self.addCleanup(self.server.close)
        with self.server.cursor() as cur:
            cur.execute('SELECT @@server_uuid, VERSION()')
            server_uuid, version = cur.fetchone()
            self.assertEqual(server_uuid.lower(), os.environ['PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID'].lower())
            self.assertTrue(version.startswith('8.0.'))
            cur.execute('CREATE DATABASE ' + batch.safe_identifier(self.schema))
            cur.execute('CREATE TABLE ' + batch.safe_identifier(self.schema) +
                        '.`inscripcions` (`ID` INT PRIMARY KEY,`NOM` VARCHAR(80)) ENGINE=InnoDB')
            cur.execute('CREATE TABLE ' + batch.safe_identifier(self.schema) +
                        '.`side_effect_sentinel` (`ID` INT PRIMARY KEY) ENGINE=MyISAM')
        self.db = self.connection()
        self.addCleanup(self.db.close)

    def connection(self):
        return self.pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'], user='root',
            database=self.schema, autocommit=False, cursorclass=self.pymysql.cursors.DictCursor)

    def test_runtime_trigger_cannot_write_nontransactional_side_effect(self):
        with self.db.cursor() as cur:
            cur.execute('CREATE TRIGGER `unreviewed_side_effect` AFTER INSERT ON `inscripcions` '
                        'FOR EACH ROW INSERT INTO `side_effect_sentinel` (`ID`) VALUES (NEW.ID)')
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            source, _ = fixtures.TestRollbackAndTamper.source(self, root, row(TABLE, 1, 'synthetic'))
            package = root / 'bundle'
            batch.prepare(source, package, root, 10)
            original_manifest = (package / 'manifest.json').read_bytes()
            with patch.dict(os.environ, {'PRISMA_MIGRATION_DEV_APPROVED': 'YES',
                    'PRISMA_MIGRATION_REVIEWED_DATA_APPROVED': 'YES'}):
                with self.assertRaisesRegex(batch.Stop, 'BATCH_FAILED'):
                    batch.process(package, 'apply', 'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES', 0,
                                  lab_schema_map={'web_dev': self.schema})
            log = (package / 'batch_execution_log.jsonl').read_text()
            self.assertIn('TARGET_TABLE_RUNTIME_TRIGGERS_REQUIRE_REVIEW', log)
            self.assertEqual((package / 'manifest.json').read_bytes(), original_manifest)
        with self.db.cursor() as cur:
            for table in ('inscripcions', 'side_effect_sentinel'):
                cur.execute('SELECT COUNT(*) AS total FROM ' + batch.safe_identifier(table))
                self.assertEqual(cur.fetchone()['total'], 0)
        self.db.rollback()

    def test_table_read_metadata_lock_blocks_concurrent_trigger_ddl(self):
        other = self.connection()
        self.addCleanup(other.close)
        self.db.begin()
        with self.db.cursor() as cur:
            cur.execute('SELECT `ID` FROM `inscripcions` LIMIT 0')
            self.assertFalse(cur.fetchall())
            proof = batch.runtime_trigger_absence(cur, self.schema, TABLE)
        with other.cursor() as cur:
            cur.execute('SET SESSION lock_wait_timeout=1')
            started = time.monotonic()
            with self.assertRaises(self.pymysql.err.OperationalError) as raised:
                cur.execute('CREATE TRIGGER `concurrent_side_effect` AFTER INSERT ON `inscripcions` '
                            'FOR EACH ROW INSERT INTO `side_effect_sentinel` (`ID`) VALUES (NEW.ID)')
            self.assertEqual(raised.exception.args[0], 1205)
            self.assertLess(time.monotonic() - started, 2.0)
        with self.db.cursor() as cur:
            self.assertEqual(batch.runtime_trigger_absence(cur, self.schema, TABLE), proof)
            cur.execute('INSERT INTO `inscripcions` (`ID`,`NOM`) VALUES (1,%s)', ('synthetic',))
        self.db.commit()
        # After the protected transaction finishes the exact same DDL succeeds;
        # it remains in this disposable schema as evidence, never dropped.
        with other.cursor() as cur:
            cur.execute('CREATE TRIGGER `concurrent_side_effect` AFTER INSERT ON `inscripcions` '
                        'FOR EACH ROW INSERT INTO `side_effect_sentinel` (`ID`) VALUES (NEW.ID)')
        with self.db.cursor() as cur:
            cur.execute('SELECT COUNT(*) AS total FROM `side_effect_sentinel`')
            self.assertEqual(cur.fetchone()['total'], 0)
            with self.assertRaisesRegex(batch.Stop, 'TARGET_TABLE_RUNTIME_TRIGGERS_REQUIRE_REVIEW'):
                batch.runtime_trigger_absence(cur, self.schema, TABLE)
        self.db.rollback()


if __name__ == '__main__':
    unittest.main()
