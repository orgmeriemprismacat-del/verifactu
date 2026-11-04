#!/usr/bin/env python3
"""Opt-in native tests: synthetic original invoice copies, private MySQL labs only.

Uses the real source reconstruction, profile loader and existing batch engine.
No SQL is run against DEV names; original data is entirely synthetic.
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
import reconcile_administrative_invoice_history as history
import test_administrative_invoice_history as fixture
import test_mysql_server_identity as native


TYPES = {column: 'varchar(200)' for column in history.material.INVOICE_COLUMNS}
TYPES.update(id='int', factura_relacionada='int', any='int', ordre='int',
             data='date', data_pagament='date', generada='datetime',
             concepte2='text', **{'import': 'decimal(12,2)', 'hores': 'decimal(10,2)', 'E_FACT': 'int'})


def synthetic_row(ident, **changes):
    prefix = 'R' if changes.get('tipus') == "'R'" else 'A'
    values = {'num': fixture.sql_string(prefix + '2026/' + str(ident)),
              'tipus': "'A'", 'any': '2026', 'ordre': str(ident),
              'data': "'2026-10-21'", 'data_pagament': "'2026-10-01'",
              'concepte1': "'synthetic source description'", 'entitat': "'KEEP'"}
    values.update(changes)
    return fixture.row(str(ident), **values)


@unittest.skipUnless(os.getenv(native.SOCKET_A), 'private isolated MySQL socket required')
class RealMySQLAdministrativeCopy(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        import pymysql
        cls.pymysql = pymysql
        cls.real_connect = staticmethod(pymysql.connect)
        cls.sockets = [native.private_socket(os.environ[native.SOCKET_A])]
        if os.getenv(native.SOCKET_B):
            cls.sockets.append(native.private_socket(os.environ[native.SOCKET_B]))
        cls.identities = []
        for socket in cls.sockets:
            db = cls.connect(socket)
            try:
                with db.cursor() as cursor:
                    cursor.execute('SELECT VERSION() AS version,@@server_uuid AS server_uuid,'
                                   '@@skip_networking AS skip_networking')
                    metadata = cursor.fetchone()
                if metadata['version'].split('-')[0] != '8.0.40' or metadata['skip_networking'] != 1:
                    raise AssertionError('ISOLATED_NATIVE_MYSQL_8_0_40_REQUIRED')
                cls.identities.append(metadata['server_uuid'])
            finally:
                db.close()
        if len(cls.sockets) != len(set(cls.sockets)) or len(cls.identities) != len(set(cls.identities)):
            raise AssertionError('DISTINCT_PRIVATE_LAB_SERVERS_REQUIRED')

    @classmethod
    def connect(cls, socket, schema=None):
        return cls.real_connect(unix_socket=socket, user='root', database=schema,
                                charset='utf8mb4', autocommit=True,
                                cursorclass=cls.pymysql.cursors.DictCursor,
                                init_command="SET SESSION time_zone='+00:00'", connect_timeout=3)

    def setUp(self):
        self.schema = 'migration_lab_c40_admin_' + uuid.uuid4().hex
        self.temp = tempfile.TemporaryDirectory(prefix='prisma-admin-copy-native-')
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.original, self.target = self.root/'original.sql', self.root/'target.sql'
        self.source_rows = [synthetic_row(1),
                            synthetic_row(2, concepte2=fixture.sql_string('À' * 250 + " O'Brien \\ kept"),
                                          generada="'2026-10-22 13:14:15'", rao="'synthetic-two'"),
                            synthetic_row(3, tipus="'R'", rao="'synthetic-three'", **{'import': '-25.40'})]
        self.target_rows = [synthetic_row(1, observacions="'existing target value remains protected'")]
        fixture.dump(self.original, self.source_rows, types=TYPES)
        fixture.dump(self.target, self.target_rows, types=TYPES)
        for path in (self.original, self.target):
            path.write_text("SET TIME_ZONE='+00:00';\n" + path.read_text())
            path.chmod(0o600)
        self.pins = self.root/'synthetic-source-pins.json'
        self.pins.write_text(json.dumps({'sources': {
            'legacy_gestio': {'filename': self.original.name, 'sha256': history.source.sha256(self.original)},
            'gestio_dev': {'filename': self.target.name, 'sha256': history.source.sha256(self.target)}}}))
        self.pins.chmod(0o600)
        self.patch_pins = patch.object(history, 'PINS', self.pins)
        self.patch_pins.start()
        self.addCleanup(self.patch_pins.stop)
        self.bundle = self.root/'bundle'
        history.prepare_missing_copy(self.original, self.target, history.source.sha256(self.target),
                                     self.bundle, batch_size=100)
        self.manifest_sha = hashlib.sha256((self.bundle/'manifest.json').read_bytes()).hexdigest()
        self.traced = []
        self.after_insert = None
        definitions = [runner.safe_identifier(column) + ' ' + TYPES[column] +
                       (' NOT NULL PRIMARY KEY' if column == 'id' else ' NULL')
                       for column in history.material.INVOICE_COLUMNS]
        definitions += ['runtime_revision INT NULL DEFAULT NULL',
                        'runtime_stamp TIMESTAMP NULL DEFAULT NULL',
                        'runtime_blob VARBINARY(16) NULL DEFAULT NULL']
        for socket in self.sockets:
            db = self.connect(socket)
            try:
                with db.cursor() as cursor:
                    cursor.execute('CREATE DATABASE ' + runner.safe_identifier(self.schema) +
                                   ' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
            finally:
                db.close()
            self.sql('CREATE TABLE factures (' + ','.join(definitions) + ') ENGINE=InnoDB', socket=socket)
            self.insert_fixture(self.target_rows[0], socket=socket)
            self.sql("UPDATE factures SET runtime_revision=11, runtime_stamp='2026-10-22 13:10:00',"
                     "runtime_blob=0x01feff WHERE id=1", socket=socket)

    def sql(self, query, values=None, *, socket=None):
        db = self.connect(socket or self.sockets[0], self.schema)
        try:
            with db.cursor() as cursor:
                cursor.execute(query, values)
                return cursor.fetchall()
        finally:
            db.close()

    def insert_fixture(self, row, *, socket=None):
        columns = list(history.material.INVOICE_COLUMNS)
        return self.sql('INSERT INTO factures (' + ','.join(runner.safe_identifier(c) for c in columns) +
                        ') VALUES (' + ','.join('%s' for _ in columns) + ')',
                        tuple(runner.decode_sql(row[column]) for column in columns), socket=socket)

    def rows(self, *, socket=None):
        return self.sql('SELECT * FROM factures ORDER BY id', socket=socket)

    def run_copy(self, mode='apply', *, socket=None, expected_uuid=None, explicit_profile=True):
        parent = self
        class TracedCursor(native.TraceCursor):
            def execute(self, query, params=None):
                result = super().execute(query, params)
                if query.startswith('INSERT INTO') and parent.after_insert:
                    callback, parent.after_insert = parent.after_insert, None
                    callback()
                return result
        class TracedConnection(native.TraceConnection):
            def cursor(self, *args, **kwargs):
                return TracedCursor(self.inner.cursor(*args, **kwargs), self.queries)
        def traced_connect(**kwargs):
            db = TracedConnection(self.real_connect(**kwargs))
            self.traced.append(db)
            return db
        original_routes = runner.database_routes
        def routes(*args, **kwargs):
            result = original_routes(*args, **kwargs)
            if expected_uuid:
                result['gestio_dev']['expected_server_uuid'] = expected_uuid
            return result
        environment = {'PRISMA_MIGRATION_DB_SOCKET': socket or self.sockets[0],
                       'PRISMA_MIGRATION_DEV_APPROVED': 'YES',
                       'PRISMA_MIGRATION_REVIEWED_DATA_APPROVED': 'YES',
                       'PRISMA_MIGRATION_ADMINISTRATIVE_INVOICE_COPY_APPROVED': 'YES',
                       'PRISMA_MIGRATION_FACTURES_WRITERS_QUIESCED': 'YES'}
        keywords = {'administrative_copy': True,
                    'expected_administrative_manifest_sha256': self.manifest_sha} if explicit_profile else {}
        confirmation = 'APPLY_REVIEWED_ADMINISTRATIVE_INVOICE_COPY' if explicit_profile else \
                       'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES'
        with patch.dict(os.environ, environment, clear=True), \
                patch.object(runner, 'database_routes', side_effect=routes), \
                patch.object(self.pymysql, 'connect', side_effect=traced_connect):
            return runner.process(self.bundle, mode, confirmation, 0,
                                  lab_schema_map={'gestio_dev': self.schema}, **keywords)

    def queries(self):
        return [query for db in self.traced for query in db.queries]

    def test_native_missing_copy_replay_and_postflight_preserve_unselected_existing_values(self):
        before = self.rows()
        preview = self.run_copy('dry-run')
        self.assertEqual((preview['missing'], preview['divergent']), (2, 0))
        self.assertEqual(self.rows(), before)
        result = self.run_copy()
        self.assertEqual(result['inserted'], 2)
        saved = self.rows()
        self.assertEqual(saved[0], before[0])
        metadata = {row['COLUMN_NAME']: row for row in self.sql(
            'SELECT COLUMN_NAME,DATA_TYPE,DATETIME_PRECISION FROM information_schema.COLUMNS '
            'WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s', (self.schema, 'factures'))}
        for current, original in zip(saved[1:], self.source_rows[1:]):
            self.assertTrue(runner.verify_row_match(current, list(TYPES),
                            [runner.decode_sql(original[c]) for c in TYPES], metadata))
            self.assertIsNone(current['runtime_revision'])
            self.assertIsNone(current['runtime_stamp'])
            self.assertIsNone(current['runtime_blob'])
        replay = self.run_copy()
        self.assertEqual((replay['inserted'], replay['resumed_verified_batches']), (0, 1))
        self.assertFalse(self.run_copy('verify')['review_required'])
        self.assertEqual(self.rows(), saved)
        self.assertFalse(any(query.startswith('UPDATE ') for query in self.queries()))

    def test_new_existing_key_divergence_rolls_back_prior_missing_insert(self):
        self.insert_fixture(synthetic_row(3, observacions="'changed since reviewed export'"))
        before = self.rows()
        with self.assertRaises(runner.Stop):
            self.run_copy()
        self.assertEqual(self.rows(), before)
        self.assertEqual(sum(query.startswith('INSERT INTO') for query in self.queries()), 1)

    def test_committed_journal_cannot_hide_current_row_drift(self):
        self.run_copy()
        self.sql("UPDATE factures SET concepte1='later synthetic edit' WHERE id=2")
        before = self.rows()
        with self.assertRaises(runner.Stop):
            self.run_copy()
        self.assertEqual(self.rows(), before)
        self.assertFalse(any(query.startswith('UPDATE ') for query in self.queries()))

    def test_other_native_server_uuid_is_rejected_before_lock_or_insert(self):
        expected = self.identities[0]
        peer = self.sockets[-1]
        if len(self.sockets) == 1:
            expected = str(uuid.uuid4())
        with self.assertRaises(runner.Stop):
            self.run_copy(socket=peer, expected_uuid=expected)
        self.assertEqual(len(self.traced), 1)
        self.assertEqual(len(self.traced[0].queries), 1)
        self.assertTrue(self.traced[0].queries[0].startswith('SELECT DATABASE()'))

    def test_physical_trigger_is_rejected_without_any_invoice_insert(self):
        self.sql('CREATE TRIGGER synthetic_copy_trigger BEFORE INSERT ON factures '
                 'FOR EACH ROW SET NEW.num=NEW.num')
        before = self.rows()
        with self.assertRaises(runner.Stop):
            self.run_copy()
        self.assertEqual(self.rows(), before)
        self.assertFalse(any(query.startswith('INSERT INTO') for query in self.queries()))

    def test_extra_active_default_is_rejected_before_any_invoice_insert(self):
        self.sql("ALTER TABLE factures ADD COLUMN unapproved_runtime_state "
                 "VARCHAR(20) NOT NULL DEFAULT 'ACTIVE'")
        before = self.rows()
        with self.assertRaises(runner.Stop):
            self.run_copy()
        self.assertEqual(self.rows(), before)
        self.assertFalse(any(query.startswith('INSERT INTO') for query in self.queries()))

    def test_unique_constraint_rejects_and_rolls_back_entire_batch(self):
        self.sql('ALTER TABLE factures ADD CONSTRAINT synthetic_recipient_unique UNIQUE (rao)')
        self.insert_fixture(synthetic_row(4, rao=self.source_rows[2]['rao']))
        before = self.rows()
        with self.assertRaises(runner.Stop):
            self.run_copy()
        self.assertEqual(self.rows(), before)
        self.assertEqual(sum(query.startswith('INSERT INTO') for query in self.queries()), 2)

    def test_same_invoice_number_at_another_id_blocks_without_a_unique_index(self):
        self.insert_fixture(synthetic_row(4, num=self.source_rows[2]['num']))
        before = self.rows()
        with self.assertRaises(runner.Stop):
            self.run_copy()
        self.assertEqual(self.rows(), before)
        self.assertEqual(sum(query.startswith('INSERT INTO') for query in self.queries()), 1)

    def test_foreign_key_rejection_rolls_back_prior_missing_invoice(self):
        self.source_rows[1]['entitat'], self.source_rows[2]['entitat'] = "'ALLOW'", "'BLOCK'"
        fixture.dump(self.original, self.source_rows, types=TYPES)
        self.original.write_text("SET TIME_ZONE='+00:00';\n" + self.original.read_text())
        self.pins.write_text(json.dumps({'sources': {
            'legacy_gestio': {'sha256': history.source.sha256(self.original)},
            'gestio_dev': {'sha256': history.source.sha256(self.target)}}}))
        self.bundle = self.root/'foreign-key-bundle'
        history.prepare_missing_copy(self.original, self.target, history.source.sha256(self.target),
                                     self.bundle, batch_size=100)
        self.manifest_sha = hashlib.sha256((self.bundle/'manifest.json').read_bytes()).hexdigest()
        self.sql('CREATE TABLE allowed_entities (code VARCHAR(200) PRIMARY KEY) ENGINE=InnoDB')
        self.sql("INSERT INTO allowed_entities VALUES ('KEEP'),('ALLOW')")
        self.sql('ALTER TABLE factures ADD CONSTRAINT synthetic_entity_fk '
                 'FOREIGN KEY (entitat) REFERENCES allowed_entities(code)')
        before = self.rows()
        with self.assertRaises(runner.Stop):
            self.run_copy()
        self.assertEqual(self.rows(), before)
        self.assertEqual(sum(query.startswith('INSERT INTO') for query in self.queries()), 2)

    def test_source_change_during_insert_rolls_back_before_commit(self):
        before = self.rows()
        self.after_insert = lambda: self.original.write_text(self.original.read_text() + '\n-- source changed\n')
        with self.assertRaises(runner.Stop):
            self.run_copy()
        self.assertEqual(self.rows(), before)
        self.assertTrue(any(query.startswith('INSERT INTO') for query in self.queries()))

    def test_generic_entrypoint_does_not_accept_the_administrative_bundle(self):
        with self.assertRaises(runner.Stop):
            self.run_copy(explicit_profile=False)
        self.assertEqual(self.traced, [])


if __name__ == '__main__':
    unittest.main()
