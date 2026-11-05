#!/usr/bin/env python3
"""Opt-in real MySQL tests for source updates; synthetic plans and private lab sockets.

Only the immutable-source loader is replaced by synthetic fixtures. Session,
identity, metadata, trigger visibility, transactions and row SQL are native.
"""
import hashlib
import json
import os
from pathlib import Path
import sys
import tempfile
import unittest
import uuid
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent))
import nonfiscal_batch_runner as runner
import test_mysql_server_identity as native


@unittest.skipUnless(os.getenv(native.SOCKET_A) and os.getenv(native.SOCKET_B),
                     'two private isolated MySQL sockets required')
class RealMySQLSourceUpdates(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        import pymysql
        cls.pymysql = pymysql
        cls.real_connect = staticmethod(pymysql.connect)
        cls.sockets = [native.private_socket(os.environ[key])
                       for key in (native.SOCKET_A, native.SOCKET_B)]
        cls.identities = []
        for socket in cls.sockets:
            db = cls.connect(socket)
            try:
                with db.cursor() as cur:
                    cur.execute('SELECT VERSION() AS version, @@server_uuid AS server_uuid, '
                                '@@skip_networking AS skip_networking')
                    metadata = cur.fetchone()
                if metadata['version'].split('-')[0] != '8.0.40' or metadata['skip_networking'] != 1:
                    raise AssertionError('QUALIFIED_ISOLATED_MYSQL_8_0_40_REQUIRED')
                cls.identities.append(metadata['server_uuid'])
            finally:
                db.close()
        if cls.sockets[0] == cls.sockets[1] or cls.identities[0] == cls.identities[1]:
            raise AssertionError('TWO_DISTINCT_PRIVATE_NATIVE_SERVERS_REQUIRED')

    @classmethod
    def connect(cls, socket, schema=None):
        return cls.real_connect(unix_socket=socket, user='root', database=schema,
                                charset='utf8mb4', autocommit=True,
                                cursorclass=cls.pymysql.cursors.DictCursor,
                                init_command="SET SESSION time_zone='+00:00'", connect_timeout=3)

    def setUp(self):
        self.schema = 'migration_lab_source_updates_' + uuid.uuid4().hex
        self.temp = tempfile.TemporaryDirectory(prefix='prisma-source-update-native-')
        self.addCleanup(self.temp.cleanup)
        self.bundle = Path(self.temp.name) / 'bundle'
        self.bundle.mkdir(mode=0o700)
        self.manifest = {'format': 'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1', 'batches': [],
                         'unresolved_source_vs_dest_conflicts': {'web_dev.inscripcions': 2}}
        (self.bundle / 'manifest.json').write_text(json.dumps(self.manifest))
        (self.bundle / 'manifest.json').chmod(0o600)
        self.plan_file = Path(self.temp.name) / 'updates.json'
        self.plan_file.write_text('{}')
        self.plan_file.chmod(0o600)
        self.plan_sha = hashlib.sha256(self.plan_file.read_bytes()).hexdigest()
        self.traced = []
        for socket in self.sockets:
            db = self.connect(socket)
            try:
                with db.cursor() as cur:
                    cur.execute('CREATE DATABASE ' + runner.safe_identifier(self.schema) +
                                ' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
            finally:
                db.close()
            self.sql(socket, 'CREATE TABLE inscripcions ('
                     'ID INT NOT NULL PRIMARY KEY, IDPAG BIGINT NOT NULL, '
                     'NOM VARCHAR(100) NOT NULL, '
                     'ANTIBUG TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP '
                     'ON UPDATE CURRENT_TIMESTAMP, '
                     'runtime_revision INT NOT NULL DEFAULT 7, '
                     'runtime_stamp TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP '
                     'ON UPDATE CURRENT_TIMESTAMP, '
                     'runtime_blob VARBINARY(16) NOT NULL DEFAULT 0x0001ff) ENGINE=InnoDB')
            self.sql(socket, "INSERT INTO inscripcions VALUES "
                     "(1,77,'before-one','2026-10-01 10:00:00',9,'2026-10-02 10:00:00',0x0001ff),"
                     "(2,77,'before-two','2026-10-01 10:00:00',11,'2026-10-02 10:00:00',0xfe0100)")
        self.records = [self.record(1), self.record(2)]

    def sql(self, socket, query, values=None):
        db = self.connect(socket, self.schema)
        try:
            with db.cursor() as cur:
                cur.execute(query, values)
                return cur.fetchall()
        finally:
            db.close()

    def rows(self, socket=None):
        return self.sql(socket or self.sockets[0], 'SELECT * FROM inscripcions ORDER BY ID')

    def record(self, number, *, timestamp_changed=True):
        before = [str(number), '77', "'before-" + ('one' if number == 1 else 'two') + "'",
                  "'2026-10-01 10:00:00'"]
        after = before.copy()
        after[2] = "'source-" + str(number) + "'"
        if timestamp_changed:
            after[3] = "'2026-10-28 23:55:00'"
        return {'schema': 'web_dev', 'table': 'inscripcions',
                'columns': ['ID', 'IDPAG', 'NOM', 'ANTIBUG'], 'pk': ['ID'],
                'before_values': before, 'after_values': after,
                'update_columns': ['NOM', 'ANTIBUG'] if timestamp_changed else ['NOM']}

    def run_plan(self, mode, *, socket=None, expected_uuid=None):
        import source_authoritative_updates as updates
        document = {'format': 'PRISMA_NONFISCAL_SOURCE_UPDATES_V1', 'decision_id': 'C37',
                    'source_authority': 'ORIGINALS_NONFISCAL_FIELDS',
                    'batch_manifest_sha256': hashlib.sha256(
                        (self.bundle / 'manifest.json').read_bytes()).hexdigest(),
                    'source_snapshots': {}, 'source_paths': {}, 'implementation_sha256': {},
                    'rows': self.records}
        plan = updates.Plan(document, self.plan_sha)
        environment = {'PRISMA_MIGRATION_DB_SOCKET': socket or self.sockets[0],
                       'PRISMA_MIGRATION_DEV_APPROVED': 'YES',
                       'PRISMA_MIGRATION_REVIEWED_DATA_APPROVED': 'YES'}
        def traced_connect(**kwargs):
            db = native.TraceConnection(self.real_connect(**kwargs))
            self.traced.append(db)
            return db
        # The expected-profile adapter is used only for the real peer mismatch
        # case: LAB sockets otherwise deliberately have no external UUID pin.
        real_routes = runner.database_routes
        def routes(*args, **kwargs):
            value = real_routes(*args, **kwargs)
            if expected_uuid is not None:
                value['web_dev']['expected_server_uuid'] = expected_uuid
            return value
        with patch.dict(os.environ, environment, clear=True), \
                patch.object(updates, 'load', return_value=plan), \
                patch.object(runner, 'database_routes', side_effect=routes), \
                patch.object(self.pymysql, 'connect', side_effect=traced_connect):
            return runner.process(self.bundle, mode,
                'APPLY_REVIEWED_NONFISCAL_SOURCE_UPDATES', 0,
                lab_schema_map={'web_dev': self.schema}, update_plan=self.plan_file,
                expected_update_plan_sha256=self.plan_sha)

    def update_queries(self):
        return [query for db in self.traced for query in db.queries
                if query.startswith('UPDATE ')]

    def test_dry_run_reads_both_rows_without_update(self):
        before = self.rows()
        result = self.run_plan('dry-run')
        self.assertEqual(self.rows(), before)
        self.assertEqual(self.update_queries(), [])
        self.assertEqual((result['pending_updates'], result['divergent'], result['missing']), (2, 0, 0))
        self.assertTrue(result['review_required'])  # Before images still await apply.

    def test_apply_and_replay_preserve_ids_runtime_and_source_timestamps(self):
        before = self.rows()
        result = self.run_plan('apply')
        after = self.rows()
        for old, new in zip(before, after):
            self.assertEqual((new['ID'], new['IDPAG'], new['runtime_revision'], new['runtime_stamp'], new['runtime_blob']),
                             (old['ID'], old['IDPAG'], old['runtime_revision'], old['runtime_stamp'], old['runtime_blob']))
            self.assertEqual(new['NOM'], 'source-' + str(old['ID']))
            self.assertEqual(str(new['ANTIBUG']), '2026-10-28 23:55:00')
        self.assertFalse(result['review_required'])
        self.assertEqual(result['selected_unresolved_snapshot_conflict_rows'], 0)
        self.assertEqual(result['verified_matching_snapshot_conflict_rows'], 2)
        self.assertFalse(result['selected_review_required'])
        count = len(self.update_queries())
        replay = self.run_plan('apply')
        self.assertEqual(len(self.update_queries()), count)
        self.assertEqual(self.rows(), after)
        self.assertFalse(replay['review_required'])
        self.assertEqual(replay['selected_unresolved_snapshot_conflict_rows'], 0)
        self.assertEqual(replay['verified_matching_snapshot_conflict_rows'], 2)
        self.assertFalse(replay['selected_review_required'])
        verified = self.run_plan('verify')
        self.assertFalse(verified['review_required'])
        self.assertEqual(verified['selected_unresolved_snapshot_conflict_rows'], 0)
        self.assertEqual(verified['verified_matching_snapshot_conflict_rows'], 2)
        self.assertFalse(verified['selected_review_required'])

    def test_committed_journal_cannot_hide_later_target_drift(self):
        self.run_plan('apply')
        self.sql(self.sockets[0], "UPDATE inscripcions SET NOM='after-commit-edit',"
                 "ANTIBUG=ANTIBUG,runtime_stamp=runtime_stamp WHERE ID=2")
        before = self.rows()
        count = len(self.update_queries())
        with self.assertRaises(runner.Stop):
            self.run_plan('apply')
        self.assertEqual(self.rows(), before)
        self.assertEqual(len(self.update_queries()), count)

    def test_unchanged_source_on_update_timestamp_is_preserved(self):
        self.records = [self.record(1, timestamp_changed=False)]
        before = self.rows()
        self.run_plan('apply')
        after = self.rows()
        self.assertEqual(after[0]['ANTIBUG'], before[0]['ANTIBUG'])
        self.assertEqual(after[0]['runtime_stamp'], before[0]['runtime_stamp'])
        self.assertEqual(after[1], before[1])
        self.assertEqual(after[0]['NOM'], 'source-1')

    def test_third_state_blocks_and_rolls_back_prior_row_in_same_table(self):
        self.sql(self.sockets[0], "UPDATE inscripcions SET NOM='edited-after-export',"
                 "ANTIBUG=ANTIBUG,runtime_stamp=runtime_stamp WHERE ID=2")
        before = self.rows()
        with self.assertRaises(runner.Stop):
            self.run_plan('apply')
        self.assertEqual(self.rows(), before)

    def test_missing_row_blocks_and_does_not_insert_or_commit_prior_row(self):
        # No DELETE is needed: the plan names a third synthetic row never present.
        missing = self.record(3)
        self.records = [self.record(1), missing]
        before = self.rows()
        with self.assertRaises(runner.Stop):
            self.run_plan('apply')
        self.assertEqual(self.rows(), before)
        self.assertFalse(any(query.startswith('INSERT ') for db in self.traced for query in db.queries))

    def test_foreign_key_rejection_rolls_back_prior_row_with_checks_enabled(self):
        self.sql(self.sockets[0], 'CREATE TABLE synthetic_names ('
                 'name VARCHAR(100) PRIMARY KEY) ENGINE=InnoDB')
        self.sql(self.sockets[0], "INSERT INTO synthetic_names VALUES "
                 "('before-one'),('before-two'),('source-1')")
        self.sql(self.sockets[0], 'ALTER TABLE inscripcions ADD CONSTRAINT '
                 'synthetic_name_fk FOREIGN KEY (NOM) REFERENCES synthetic_names(name)')
        before = self.rows()
        with self.assertRaises(runner.Stop):
            self.run_plan('apply')
        self.assertEqual(self.rows(), before)
        self.assertEqual(len(self.update_queries()), 2)

    def test_verify_rejects_unapplied_rows_without_updates(self):
        before = self.rows()
        with self.assertRaises(runner.Stop):
            self.run_plan('verify')
        self.assertEqual(self.rows(), before)
        self.assertEqual(self.update_queries(), [])

    def test_trigger_blocks_before_update(self):
        self.sql(self.sockets[0], 'CREATE TRIGGER synthetic_update_guard BEFORE UPDATE '
                 'ON inscripcions FOR EACH ROW SET NEW.runtime_revision=OLD.runtime_revision+1')
        before = self.rows()
        with self.assertRaises(runner.Stop):
            self.run_plan('apply')
        self.assertEqual(self.rows(), before)
        self.assertEqual(self.update_queries(), [])

    def test_peer_uuid_rejected_before_lock_or_update(self):
        before = self.rows(self.sockets[1])
        with self.assertRaises(runner.Stop):
            self.run_plan('apply', socket=self.sockets[1], expected_uuid=self.identities[0])
        self.assertEqual(self.rows(self.sockets[1]), before)
        self.assertEqual(self.update_queries(), [])
        self.assertFalse(any('GET_LOCK(' in query for db in self.traced for query in db.queries))
        self.assertFalse(any('FOR UPDATE' in query for db in self.traced for query in db.queries))


if __name__ == '__main__':
    unittest.main()
