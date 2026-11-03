"""Pinned-conflict proofs composed with batches and WEB finalization.

All fixtures are synthetic. MySQL cases are opt-in, create only new
migration_lab_* schemas, and never remove schemas or tables.
"""
import contextlib
import copy
import hashlib
import json
import os
from pathlib import Path
import re
import sys
import tempfile
import types
import unittest
import uuid
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent))
import additive_schema_runner as ddl
import finalize_web_data_migration as finalizer
import generate_private_commercial_delta as commercial
import nonfiscal_batch_runner as batches
import prepare_idpag_sequence_schema as prerequisite
import snapshot_conflict_resolution as conflicts
import test_snapshot_conflict_resolution as proof_fixtures
from test_private_delta_generators import dump


SERVER_UUID = '00000000-0000-4000-8000-000000000111'


def sha(path):
    return hashlib.sha256(Path(path).read_bytes()).hexdigest()


def fixture(root):
    inputs = {name: root / (name + '.sql') for name in conflicts.INPUT_KEYS}
    dump(inputs['legacy_gestio'], [
        ('inscripcions', ['ID', 'IDPAG', 'NOM'], [
            ['1', '7001', "'original'"], ['2', '7001', "'initially-absent'"]]),
        ('preu', ['ID', 'NOM'], [['9', "'original-price-label'"]]),
        ('estat', ['ID', 'NOM'], [['3', "'original-admin'"]]),
        ('params', ['ID', 'VALOR'], [['8', "'withheld-production-config'"]]),
    ])
    dump(inputs['web_dev'], [
        ('inscripcions', ['ID', 'IDPAG', 'NOM'], [['1', '7001', "'initial-divergence'"]]),
        ('preu', ['ID', 'NOM'], [['9', "'initial-price-divergence'"]]),
        ('params', ['ID', 'VALOR'], [['8', "'development-config'"]]),
    ])
    dump(inputs['gestio_dev'], [('estat', ['ID', 'NOM'], [['3', "'development-admin'"]])])
    dump(inputs['intranet_original'], [
        ('usuaris', ['ID', 'PASSWORD', 'ROLS'], [['7', "'withheld-password'", "'0'"]]),
        ('params', ['ID', 'VALOR'], [['8', "'withheld-intra-config'"]]),
    ])
    dump(inputs['intra_dev'], [
        ('usuaris', ['ID', 'PASSWORD', 'ROLS'], [['7', "''", "'42'"]]),
        ('params', ['ID', 'VALOR'], [['8', "''"]]),
    ])
    pins = {'sources': {name: {'filename': path.name, 'sha256': sha(path)}
                        for name, path in inputs.items()}}
    pins['sources']['sif_dev'] = {'filename': 'unused-synthetic-sif.sql', 'sha256': 'a' * 64}
    (root / 'source_snapshots_2026_10_29.json').write_text(json.dumps(pins))
    (root / 'verified_pk_map.json').write_bytes((batches.ROOT /
        'scripts/migration/4bd-2026-10-29/verified_pk_map.json').read_bytes())
    bundle = root / 'batches'
    bundle.mkdir()
    payload = {'columns': ['ID', 'IDPAG', 'NOM'], 'pk': ['ID'],
               'values': ['2', '7001', "'initially-absent'"]}
    (bundle / 'row.jsonl').write_text(json.dumps(payload) + '\n')
    manifest = {
        'format': 'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1',
        'status': 'PREPARED_NOT_EXECUTED',
        'batches': [{'id': 1, 'schema': 'web_dev', 'table': 'inscripcions',
                     'kind': 'REVIEW', 'file': 'row.jsonl', 'sha256': sha(bundle / 'row.jsonl'),
                     'rows': 1, 'unresolved_snapshot_conflicts': 1}],
        'unresolved_source_vs_dest_conflicts': {
            'web_dev.inscripcions': 1, 'web_dev.preu': 1, 'web_dev.params': 1,
            'gestio_dev.estat': 1, 'intra_dev.usuaris': 1},
    }
    (bundle / 'manifest.json').write_text(json.dumps(manifest))
    (root / 'preparation_report.json').write_text(json.dumps({
        'format': 'PRISMA_FOUR_DB_PREPARATION_V1', 'scope': 'all',
        'batch_manifest_sha256': sha(bundle / 'manifest.json'),
        'source_sha256': {name: record['sha256'] for name, record in pins['sources'].items()},
    }))
    return inputs, bundle


def current_rows(with_batch=False):
    rows = {'inscripcions': {1: {'ID': 1, 'IDPAG': 7001, 'NOM': 'original'}},
            'preu': {9: {'ID': 9, 'NOM': 'original-price-label'}}}
    if with_batch:
        rows['inscripcions'][2] = {'ID': 2, 'IDPAG': 7001, 'NOM': 'initially-absent'}
    return rows


class State:
    def __init__(self, rows):
        self.rows = copy.deepcopy(rows)
        self.events = []
        self.connections = 0
        self.uuid = SERVER_UUID


class FakeDB:
    def __init__(self, state, schema='web_dev'):
        self.state, self.schema = state, schema
        self.uuid = state.uuid
        self.pending = {}
        self.transaction = False
        self.locked = False

    def cursor(self):
        return FakeCursor(self)

    def begin(self):
        self.transaction = True
        self.pending = {}

    def commit(self):
        for table, rows in self.pending.items():
            self.state.rows.setdefault(table, {}).update(rows)
        self.pending = {}
        self.transaction = False

    def rollback(self):
        self.pending = {}
        self.transaction = False

    def close(self):
        self.rollback()


class FakeCursor(proof_fixtures.Cursor):
    def __init__(self, db):
        super().__init__()
        self.db = db
        self.rowcount = 0

    def __enter__(self):
        return self

    def __exit__(self, *_args):
        return False

    def execute(self, sql, params=()):
        self.rowcount = 0
        if sql.startswith('SELECT DATABASE()'):
            self.result = [{'name': self.db.schema, 'schema_name': self.db.schema,
                'server_uuid': self.db.uuid, 'mode': 'STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO',
                'fk': 1, 'uq': 1, 'tz': '+00:00', 'time_zone': '+00:00'}]
        elif sql.startswith('SELECT CURRENT_USER()'):
            self.result = [{'account': 'synthetic@localhost', 'partial_revokes': 0,
                            'schema_name': self.db.schema}]
        elif 'information_schema.USER_PRIVILEGES' in sql:
            self.result = [{'GRANT_SCOPE': 'SCHEMA', 'TABLE_NAME': None}]
        elif 'information_schema.TRIGGERS' in sql:
            self.result = []
        elif sql.endswith(' LIMIT 0'):
            if not self.db.transaction or not self.db.locked:
                raise AssertionError('Metadata lock read must share the batch transaction and lock')
            self.result = []
        elif 'GET_LOCK(' in sql:
            self.db.locked = True
            self.result = [{'locked': 1}]
        elif 'RELEASE_LOCK(' in sql:
            self.db.locked = False
            self.result = [{'released': 1}]
        elif sql.startswith('INSERT INTO '):
            if not self.db.transaction or not self.db.locked:
                raise AssertionError('INSERT must be inside the existing lock and transaction')
            table = sql.split('`', 2)[1]
            columns = re.findall(r'`([^`]+)`', sql.split(' VALUES ', 1)[0])[1:]
            record = dict(zip(columns, params))
            self.db.pending.setdefault(table, {})[int(record['ID'])] = record
            self.db.state.events.append(('insert', table, int(record['ID'])))
            self.rowcount = 1
            self.result = []
        else:
            self.schema, self.uuid = self.db.schema, self.db.uuid
            self.rows = copy.deepcopy(self.db.state.rows)
            for table, rows in self.db.pending.items():
                self.rows.setdefault(table, {}).update(rows)
            if ' FROM `inscripcions`' in sql or ' FROM `preu`' in sql:
                table = sql.split(' FROM `', 1)[1].split('`', 1)[0]
                if sql.endswith(' FOR UPDATE') and (not self.db.transaction or not self.db.locked):
                    raise AssertionError('Conflict locks must share the batch transaction')
                self.db.state.events.append(('read', table, int(params[0]), sql.endswith(' FOR UPDATE')))
            super().execute(sql, params)


class FixtureMixin:
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.inputs, self.bundle = fixture(self.root)
        self.scope = ['web_dev.inscripcions', 'web_dev.preu']
        self.review = self.root / 'conflict-review.json'
        self.pins_patch = patch.object(conflicts, 'PINS', self.root / 'source_snapshots_2026_10_29.json')
        self.pins_patch.start()
        self.addCleanup(self.pins_patch.stop)
        self.here_patch = patch.object(finalizer, 'HERE', self.root)
        self.here_patch.start()
        self.addCleanup(self.here_patch.stop)
        conflicts.prepare_review(self.bundle, self.inputs, self.scope, self.review)
        self.review_sha = sha(self.review)
        self.manifest_before = (self.bundle / 'manifest.json').read_bytes()

    def proof_options(self):
        return {'conflict_review': self.review,
                'expected_conflict_review_sha256': self.review_sha}


class Composition(FixtureMixin, unittest.TestCase):
    @contextlib.contextmanager
    def fake_mysql(self, rows=None):
        state = State(rows or current_rows())
        def connect(**options):
            state.connections += 1
            return FakeDB(state, options['database'])
        driver = types.SimpleNamespace(connect=connect,
            cursors=types.SimpleNamespace(DictCursor=object))
        env = {'PRISMA_MIGRATION_DB_SOCKET': '', 'PRISMA_MIGRATION_DB_HOST': 'synthetic',
               'PRISMA_MIGRATION_DB_USER': 'synthetic', 'PRISMA_MIGRATION_DB_PASSWORD': 'fixture',
               'PRISMA_MIGRATION_DB_SERVER_UUID': SERVER_UUID,
               'PRISMA_MIGRATION_DEV_APPROVED': 'YES',
               'PRISMA_MIGRATION_REVIEWED_DATA_APPROVED': 'YES'}
        with patch.dict(sys.modules, {'pymysql': driver}), patch.dict(os.environ, env):
            yield state

    @contextlib.contextmanager
    def finalizer_context(self, state):
        db = FakeDB(state)
        with patch.object(finalizer, '_under_lock', side_effect=lambda _db, _q, call: call()), \
                patch.object(prerequisite, 'plan', return_value={
                    'state': 'ALREADY_PRESENT', 'action': 'NONE', 'plan_sha256': 'schema'}), \
                patch.object(finalizer.highwater, 'plan', return_value={
                    'state': 'PENDING', 'target_highwater': 7001}), \
                patch.object(finalizer.highwater, 'apply', return_value={
                    'updated': True, 'postflight': {}}) as writer:
            yield db, writer

    def test_persistent_original_conflict_prevents_any_batch_insert(self):
        rows = current_rows()
        rows['inscripcions'][1]['NOM'] = 'still-divergent'
        with self.fake_mysql(rows) as state:
            with self.assertRaisesRegex(batches.Stop, 'BATCH_FAILED'):
                batches.process(self.bundle, 'apply', 'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES', 0,
                                **self.proof_options())
            self.assertNotIn(2, state.rows['inscripcions'])
            self.assertFalse(any(event[0] == 'insert' for event in state.events))
        self.assertEqual((self.bundle / 'manifest.json').read_bytes(), self.manifest_before)

    def test_current_equality_unlocks_only_missing_rows_and_keeps_global_review(self):
        with self.fake_mysql() as state:
            result = batches.process(self.bundle, 'apply', 'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES', 0,
                                     **self.proof_options())
            self.assertEqual((result['inserted'], result['initial_snapshot_conflict_rows'],
                              result['verified_matching_snapshot_conflict_rows']), (1, 5, 1))
            self.assertEqual(result['selected_unresolved_snapshot_conflict_rows'], 0)
            self.assertFalse(result['selected_review_required'])
            self.assertEqual(result['unresolved_snapshot_conflict_rows'], 4)
            self.assertTrue(result['review_required'])
            self.assertEqual(state.rows['inscripcions'][1]['NOM'], 'original')
            self.assertEqual(state.rows['inscripcions'][2]['NOM'], 'initially-absent')
            conflict_read = state.events.index(('read', 'inscripcions', 1, True))
            self.assertLess(conflict_read, state.events.index(('insert', 'inscripcions', 2)))
        self.assertEqual((self.bundle / 'manifest.json').read_bytes(), self.manifest_before)

    def test_no_review_cannot_bypass_original_table_conflict(self):
        with self.fake_mysql() as state:
            with self.assertRaisesRegex(batches.Stop, 'UNRESOLVED_TABLE_AUTHORITY_CONFLICTS'):
                batches.process(self.bundle, 'apply', 'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES', 0)
            self.assertEqual(state.connections, 0)
            self.assertNotIn(2, state.rows['inscripcions'])

    def test_forged_review_or_wrong_sha_blocks_before_connection(self):
        document = json.loads(self.review.read_text())
        document['conflict_pk_fingerprints']['web_dev.inscripcions'] = []
        self.review.write_text(json.dumps(document))
        for digest in (self.review_sha, sha(self.review)):
            with self.subTest(digest=digest), self.fake_mysql() as state:
                with self.assertRaisesRegex(batches.Stop, 'SNAPSHOT_CONFLICT_REVIEW_BLOCKED'):
                    batches.process(self.bundle, 'apply', 'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES', 0,
                                    conflict_review=self.review,
                                    expected_conflict_review_sha256=digest)
                self.assertEqual(state.connections, 0)

    def test_review_for_replaced_manifest_cannot_authorize_earlier_manifest_bytes(self):
        manifest_path = self.bundle / 'manifest.json'
        replacement = json.loads(self.manifest_before)
        replacement['status'] = 'different-reviewed-manifest'
        replacement_raw = json.dumps(replacement).encode()
        manifest_path.write_bytes(replacement_raw)
        other_review = self.root / 'other-reviewed-manifest.json'
        conflicts.prepare_review(self.bundle, self.inputs, self.scope, other_review)
        other_sha = sha(other_review)
        manifest_path.write_bytes(self.manifest_before)
        original_load = batches.load_conflict_review

        def replace_during_load(bundle, _path, _expected_sha):
            # The runner already read A. Loading a valid review for B must not
            # authorize the old, independently selected bytes from A.
            manifest_path.write_bytes(replacement_raw)
            return original_load(bundle, other_review, other_sha)

        with self.fake_mysql() as state, \
                patch.object(batches, 'load_conflict_review', side_effect=replace_during_load):
            with self.assertRaises(batches.Stop):
                batches.process(self.bundle, 'apply', 'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES', 0,
                                **self.proof_options())
            self.assertEqual(state.connections, 0)
            self.assertNotIn(2, state.rows['inscripcions'])
            self.assertFalse(any(event[0] == 'insert' for event in state.events))

    def test_manifest_change_during_current_conflict_check_blocks_before_insert(self):
        manifest_path = self.bundle / 'manifest.json'
        original_verify = conflicts.Resolution.verify_table
        changed = []

        def replace_after_check(resolution, *args, **kwargs):
            result = original_verify(resolution, *args, **kwargs)
            if not changed:
                replacement = json.loads(self.manifest_before)
                replacement['status'] = 'changed-after-current-row-proof'
                manifest_path.write_text(json.dumps(replacement))
                changed.append(True)
            return result

        with self.fake_mysql() as state, \
                patch.object(conflicts.Resolution, 'verify_table', new=replace_after_check):
            with self.assertRaisesRegex(batches.Stop, 'BATCH_FAILED'):
                batches.process(self.bundle, 'apply', 'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES', 0,
                                **self.proof_options())
            self.assertEqual(changed, [True])
            self.assertEqual(state.connections, 1)
            self.assertNotIn(2, state.rows['inscripcions'])
            self.assertFalse(any(event[0] == 'insert' for event in state.events))

    def test_finalizer_checks_conflicts_in_a_table_with_no_batches(self):
        rows = current_rows(with_batch=True)
        rows['preu'][9]['NOM'] = 'still-divergent-without-a-batch'
        with self.fake_mysql(rows) as state, self.finalizer_context(state) as (db, writer):
            with self.assertRaisesRegex(conflicts.Stop, 'ABSENT_OR_DIVERGENT'):
                finalizer.plan(db, self.bundle, writers_quiesced=True, **self.proof_options())
            writer.assert_not_called()
            self.assertIn(('read', 'preu', 9, False), state.events)

    def test_finalizer_requires_all_web_copy_conflicts_in_review_scope(self):
        limited = self.root / 'limited-review.json'
        conflicts.prepare_review(self.bundle, self.inputs, ['web_dev.inscripcions'], limited)
        with self.fake_mysql(current_rows(with_batch=True)) as state, \
                self.finalizer_context(state) as (db, writer):
            with self.assertRaisesRegex(finalizer.Stop, 'SCOPE_INCOMPLETE'):
                finalizer.plan(db, self.bundle, writers_quiesced=True,
                    conflict_review=limited, expected_conflict_review_sha256=sha(limited))
            writer.assert_not_called()

    def test_finalizer_scoped_success_preserves_excluded_and_other_database_reviews(self):
        with self.fake_mysql(current_rows(with_batch=True)) as state, \
                self.finalizer_context(state) as (db, writer):
            reviewed = finalizer.plan(db, self.bundle, writers_quiesced=True, **self.proof_options())
            self.assertEqual(reviewed['scope'], 'WEB_PACKAGE_ROWS_PLUS_PINNED_WEB_COPY_CONFLICTS')
            self.assertEqual(reviewed['current_conflict_proof']['verified_by_table'],
                             {'web_dev.inscripcions': 1, 'web_dev.preu': 1})
            self.assertEqual(reviewed['remaining_global_snapshot_conflict_rows'], 3)
            self.assertTrue(reviewed['global_review_required'])
            self.assertFalse(reviewed['historical_reconciliation_complete'])
            self.assertFalse(reviewed['allocator_enabled'])
            result = finalizer.apply(db, self.bundle, reviewed, writers_quiesced=True,
                                     **self.proof_options())
            self.assertTrue(result['updated'])
            self.assertTrue(result['global_review_required'])
            writer.assert_called_once()
        self.assertEqual((self.bundle / 'manifest.json').read_bytes(), self.manifest_before)

    def test_conflict_change_after_reviewed_plan_blocks_highwater(self):
        with self.fake_mysql(current_rows(with_batch=True)) as state, \
                self.finalizer_context(state) as (db, writer):
            reviewed = finalizer.plan(db, self.bundle, writers_quiesced=True, **self.proof_options())
            state.rows['preu'][9]['NOM'] = 'changed-after-plan'
            with self.assertRaisesRegex(conflicts.Stop, 'ABSENT_OR_DIVERGENT'):
                finalizer.apply(db, self.bundle, reviewed, writers_quiesced=True, **self.proof_options())
            writer.assert_not_called()

    def test_different_verifier_server_uuid_cannot_finalize_another_server(self):
        with self.fake_mysql(current_rows(with_batch=True)) as state, \
                self.finalizer_context(state) as (db, writer):
            state.uuid = '00000000-0000-4000-8000-000000000222'
            # The verifier's reviewed endpoint is B; the finalizer DB stays A.
            os.environ['PRISMA_MIGRATION_DB_SERVER_UUID'] = state.uuid
            with self.assertRaisesRegex(finalizer.Stop, 'TARGET_DIFFER'):
                finalizer.plan(db, self.bundle, writers_quiesced=True, **self.proof_options())
            writer.assert_not_called()


@unittest.skipUnless(os.getenv('PRISMA_MIGRATION_DB_SOCKET'), 'local isolated MySQL socket required')
class LocalMySQL(FixtureMixin, unittest.TestCase):
    def setUp(self):
        super().setUp()
        import pymysql
        self.schema = 'migration_lab_conflict_composition_' + uuid.uuid4().hex[:16]
        server = pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'],
                                 user='root', autocommit=True)
        with server.cursor() as cur:
            cur.execute('CREATE DATABASE ' + ddl.ident(self.schema) + ' CHARACTER SET utf8mb4')
        server.close()
        self.db = ddl.connection(self.schema)
        self.addCleanup(self.db.close)
        self.sql("SET SESSION time_zone='+00:00'")
        self.sql('CREATE TABLE inscripcions (ID INT PRIMARY KEY, IDPAG BIGINT NOT NULL, '
                 'NOM VARCHAR(80)) ENGINE=InnoDB')
        self.sql('CREATE TABLE preu (ID INT PRIMARY KEY, NOM VARCHAR(80)) ENGINE=InnoDB')
        self.sql('CREATE TABLE respGrups (ID INT PRIMARY KEY, IDPAG BIGINT NOT NULL) ENGINE=InnoDB')
        self.sql("INSERT INTO inscripcions VALUES(1,7001,'original')")
        self.sql("INSERT INTO preu VALUES(9,'original-price-label')")
        self.sql('INSERT INTO respGrups VALUES(99,7001)')
        prerequisite.apply(self.db, prerequisite.plan(self.db), writers_quiesced=True)
        self.mapping = {'web_dev': self.schema}
        self.env = patch.dict(os.environ, {'PRISMA_MIGRATION_DEV_APPROVED': 'YES',
            'PRISMA_MIGRATION_REVIEWED_DATA_APPROVED': 'YES'})
        self.env.start()
        self.addCleanup(self.env.stop)

    def sql(self, statement):
        with self.db.cursor() as cur:
            cur.execute(statement)

    def rows(self, statement):
        return ddl.rows(self.db, statement, ())

    def test_exact_conflicts_then_missing_batch_and_scoped_highwater_replay(self):
        applied = batches.process(self.bundle, 'apply', 'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES', 0,
                                  lab_schema_map=self.mapping, **self.proof_options())
        self.assertEqual(applied['inserted'], 1)
        self.assertTrue(applied['review_required'])
        reviewed = finalizer.plan(self.db, self.bundle, writers_quiesced=True,
                                  lab_schema_map=self.mapping, **self.proof_options())
        result = finalizer.apply(self.db, self.bundle, reviewed, writers_quiesced=True,
                                 lab_schema_map=self.mapping, **self.proof_options())
        self.assertTrue(result['updated'])
        self.assertEqual(result['remaining_global_snapshot_conflict_rows'], 3)
        self.assertEqual(self.rows('SELECT ID,LAST_IDPAG FROM idpag_sequence'),
                         [{'ID': 1, 'LAST_IDPAG': 7001}])
        replay = finalizer.plan(self.db, self.bundle, writers_quiesced=True,
                                lab_schema_map=self.mapping, **self.proof_options())
        self.assertFalse(finalizer.apply(self.db, self.bundle, replay, writers_quiesced=True,
                         lab_schema_map=self.mapping, **self.proof_options())['updated'])
        self.assertEqual(self.rows('SELECT ID,IDPAG,NOM FROM inscripcions ORDER BY ID'), [
            {'ID': 1, 'IDPAG': 7001, 'NOM': 'original'},
            {'ID': 2, 'IDPAG': 7001, 'NOM': 'initially-absent'}])
        self.assertEqual(self.rows('SELECT ID,IDPAG FROM respGrups'), [{'ID': 99, 'IDPAG': 7001}])
        self.assertEqual((self.bundle / 'manifest.json').read_bytes(), self.manifest_before)

    def test_persistent_conflict_prevents_missing_row_insertion(self):
        self.sql("UPDATE inscripcions SET NOM='still-divergent' WHERE ID=1")
        with self.assertRaises(batches.Stop):
            batches.process(self.bundle, 'apply', 'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES', 0,
                            lab_schema_map=self.mapping, **self.proof_options())
        self.assertEqual(self.rows('SELECT ID FROM inscripcions ORDER BY ID'), [{'ID': 1}])
        self.assertEqual(self.rows('SELECT * FROM idpag_sequence'), [])

    def test_no_batch_conflict_changed_after_plan_keeps_counter_empty(self):
        self.sql("INSERT INTO inscripcions VALUES(2,7001,'initially-absent')")
        reviewed = finalizer.plan(self.db, self.bundle, writers_quiesced=True,
                                  lab_schema_map=self.mapping, **self.proof_options())
        self.sql("UPDATE preu SET NOM='changed-after-plan' WHERE ID=9")
        with self.assertRaises(conflicts.Stop):
            finalizer.apply(self.db, self.bundle, reviewed, writers_quiesced=True,
                            lab_schema_map=self.mapping, **self.proof_options())
        self.assertEqual(self.rows('SELECT * FROM idpag_sequence'), [])


if __name__ == '__main__':
    unittest.main()
