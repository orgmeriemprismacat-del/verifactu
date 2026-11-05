#!/usr/bin/env python3
"""Offline endpoint routing, identity and resume tests; no DB is contacted."""
import json
import os
from pathlib import Path
import sys
import tempfile
import types
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).parent))
import nonfiscal_batch_runner as batches
from test_nonfiscal_batch_runner import FakeCursor, FakeDB


SCHEMAS = ('web_dev', 'gestio_dev', 'intra_dev')
UUIDS = {schema: 'a0b0c0d0-1111-4111-8111-' + str(i).zfill(12)
         for i, schema in enumerate(SCHEMAS, 1)}


def profiles():
    result = {}
    for schema in SCHEMAS:
        name = schema.removesuffix('_dev')
        prefix = batches.SCHEMA_DB_PREFIXES[schema]
        result.update({prefix + 'HOST': 'synthetic-' + name + '.invalid',
                       prefix + 'USER': 'fixture-user-' + name,
                       prefix + 'PASSWORD': 'fixture-password-' + name,
                       prefix + 'SERVER_UUID': UUIDS[schema]})
    result['PRISMA_MIGRATION_GESTIO_DB_PORT'] = '3307'
    result['PRISMA_MIGRATION_INTRA_DB_PORT'] = '3308'
    return result


class RoutingDB(FakeDB):
    def __init__(self, store, schema, server_uuid):
        super().__init__(store, schema, server_uuid)
        self.statements = []
        self.begins = 0
        self.closed = False

    def cursor(self):
        return RoutingCursor(self)

    def begin(self):
        self.begins += 1
        super().begin()

    def close(self):
        self.closed = True


class RoutingCursor(FakeCursor):
    def execute(self, sql, params=()):
        self.db.statements.append(sql)
        # Reuse the existing batch semantics fixture with a deliberately
        # synthetic table, allowed only by this test's patched PK contract.
        return super().execute(sql.replace('`routing_fixture`', '`inscripcions`'), params)


class TestSchemaRouting(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.bundle = Path(self.temp.name) / 'bundle'
        self.bundle.mkdir()
        index = []
        for i, schema in enumerate(SCHEMAS, 1):
            raw = json.dumps({'columns': ['ID', 'NOM'], 'pk': ['ID'],
                              'values': [str(i), f"'synthetic-row-{i}'"]}) + '\n'
            path = self.bundle / (schema + '.jsonl')
            path.write_text(raw)
            index.append({'id': i, 'schema': schema, 'table': 'routing_fixture',
                          'rows': 1, 'file': path.name, 'sha256': batches.sha(raw.encode()),
                          'kind': 'CORE', 'unresolved_snapshot_conflicts': 0})
        self.manifest = self.bundle / 'manifest.json'
        self.manifest.write_text(json.dumps({'format': 'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1',
                                             'batches': index,
                                             'unresolved_source_vs_dest_conflicts': {}}))
        self.initial_manifest = self.manifest.read_bytes()
        self.storage = {schema: {99: {'ID': 99, 'NOM': 'preexisting-unrelated'}}
                        for schema in SCHEMAS}
        self.connections = []
        self.databases = []
        self.uuid_override = {}
        self.on_connect = None
        self.env = profiles()
        self.env.update({'PRISMA_MIGRATION_DEV_APPROVED': 'YES',
                         'PRISMA_MIGRATION_DB_HOST': 'unused-global.invalid',
                         'PRISMA_MIGRATION_DB_USER': 'unused-global-user',
                         'PRISMA_MIGRATION_DB_PASSWORD': 'unused-global-password'})
        self.fake = types.SimpleNamespace(connect=self.connect,
                                          cursors=types.SimpleNamespace(DictCursor=object))
        self.keys = {schema: {'routing_fixture': ['ID']} for schema in SCHEMAS}

    def connect(self, **kwargs):
        self.connections.append(kwargs)
        schema = kwargs['database']
        db = RoutingDB(self.storage[schema], schema,
                       self.uuid_override.get(schema, UUIDS[schema]))
        self.databases.append(db)
        if self.on_connect:
            self.on_connect()
        return db

    def run_process(self, mode='dry-run', **kwargs):
        with patch.dict(os.environ, self.env, clear=True), \
                patch.dict(sys.modules, {'pymysql': self.fake}), \
                patch.object(batches, 'key_map', return_value=self.keys):
            return batches.process(self.bundle, mode,
                                   'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES' if mode == 'apply' else None,
                                   0, **kwargs)

    def test_three_endpoints_apply_resume_and_full_verify_share_one_journal(self):
        preview = self.run_process()
        self.assertEqual(preview['missing'], 3)
        self.assertTrue(preview['all_batches_visited'])
        applied = self.run_process('apply')
        self.assertEqual((applied['inserted'], applied['new_batches']), (3, 3))
        resumed = self.run_process('apply')
        self.assertEqual((resumed['inserted'], resumed['already_present'],
                          resumed['resumed_verified_batches']), (0, 3, 3))
        verified = self.run_process('verify')
        self.assertTrue(verified['all_batches_visited'])
        self.assertFalse(verified['review_required'])
        self.assertEqual(verified['target_identity'], {
            schema: {'schema': schema, 'server_uuid': UUIDS[schema]} for schema in SCHEMAS})
        for connection in self.connections:
            schema = connection['database']
            prefix = batches.SCHEMA_DB_PREFIXES[schema]
            for field in ('host', 'user', 'password'):
                self.assertEqual(connection[field], self.env[prefix + field.upper()])
            self.assertEqual(connection['port'], int(self.env.get(prefix + 'PORT', '3306')))
        for schema, store in self.storage.items():
            self.assertEqual(len(store), 2)
            self.assertEqual(store[99], {'ID': 99, 'NOM': 'preexisting-unrelated'})
        log = (self.bundle / 'batch_execution_log.jsonl').read_text()
        exported = log + json.dumps([preview, applied, resumed, verified])
        for name, value in self.env.items():
            if name.endswith(('_HOST', '_USER', '_PASSWORD')):
                self.assertNotIn(value, exported)
        self.assertEqual(len([json.loads(line) for line in log.splitlines()
                              if json.loads(line)['status'] == 'COMMITTED']), 3)
        self.assertEqual(self.manifest.read_bytes(), self.initial_manifest)
        self.assertTrue(all(db.closed for db in self.databases))

    def test_partial_later_profile_blocks_before_first_connection_without_global_fallback(self):
        del self.env['PRISMA_MIGRATION_INTRA_DB_PASSWORD']
        with self.assertRaisesRegex(batches.Stop, 'SCOPED_DATABASE_PROFILE_INCOMPLETE'):
            self.run_process('apply')
        self.assertEqual(self.connections, [])
        self.assertFalse((self.bundle / 'batch_execution_log.jsonl').exists())

    def test_any_scoped_prefix_requires_profiles_for_every_selected_schema(self):
        self.env = {'PRISMA_MIGRATION_WEB_DB_HOST': 'synthetic.invalid',
                    'PRISMA_MIGRATION_DB_HOST': 'global.invalid',
                    'PRISMA_MIGRATION_DB_USER': 'global-user',
                    'PRISMA_MIGRATION_DB_PASSWORD': 'global-password'}
        with self.assertRaisesRegex(batches.Stop, 'SCOPED_DATABASE_PROFILE_INCOMPLETE'):
            self.run_process()
        self.assertEqual(self.connections, [])

    def test_invalid_later_uuid_blocks_all_connections(self):
        self.env['PRISMA_MIGRATION_INTRA_DB_SERVER_UUID'] = 'not-a-reviewed-uuid'
        with self.assertRaisesRegex(batches.Stop, 'SCOPED_DATABASE_SERVER_UUID_INVALID'):
            self.run_process()
        self.assertEqual(self.connections, [])

    def test_invalid_scoped_ports_block_before_first_connection(self):
        for value in ('0', '65536', '-1', '3306.0', '', ' 3306', 'mysql'):
            with self.subTest(port=value):
                self.env['PRISMA_MIGRATION_INTRA_DB_PORT'] = value
                with self.assertRaisesRegex(batches.Stop, 'INVALID_PRIVATE_DB_PORT'):
                    self.run_process()
                self.assertEqual(self.connections, [])

    def test_uuid_mismatch_prevents_locks_transactions_and_rows(self):
        self.uuid_override['web_dev'] = 'a0b0c0d0-1111-4111-8111-000000000999'
        with self.assertRaisesRegex(batches.Stop, 'BATCH_FAILED_REVIEW_PRIVATE_LOG'):
            self.run_process('apply')
        self.assertEqual(len(self.databases), 1)
        self.assertEqual(self.databases[0].begins, 0)
        self.assertEqual(len(self.databases[0].statements), 1)
        self.assertTrue(self.databases[0].closed)
        self.assertTrue(all(list(store) == [99] for store in self.storage.values()))
        log = (self.bundle / 'batch_execution_log.jsonl').read_text()
        self.assertEqual(json.loads(log)['error_code'], 'TARGET_SERVER_IDENTITY_DIFFERS_FROM_PROFILE')
        for name, value in self.env.items():
            if name.endswith(('_HOST', '_USER', '_PASSWORD')):
                self.assertNotIn(value, log)

    def test_only_selected_schemas_need_complete_profiles_and_scope_stays_partial(self):
        del self.env['PRISMA_MIGRATION_INTRA_DB_PASSWORD']
        result = self.run_process(only_tables=['web_dev.routing_fixture'])
        self.assertEqual([c['database'] for c in self.connections], ['web_dev'])
        self.assertTrue(result['all_selected_batches_visited'])
        self.assertFalse(result['all_batches_visited'])
        self.assertEqual(result['excluded_batch_count'], 2)

    def test_profiles_are_captured_once_before_any_connection(self):
        self.on_connect = lambda: os.environ.update({
            'PRISMA_MIGRATION_INTRA_DB_HOST': 'changed-during-run.invalid',
            'PRISMA_MIGRATION_INTRA_DB_PASSWORD': 'changed-during-run'})
        self.run_process()
        self.assertEqual(self.connections[-1]['host'], self.env['PRISMA_MIGRATION_INTRA_DB_HOST'])
        self.assertEqual(self.connections[-1]['password'], self.env['PRISMA_MIGRATION_INTRA_DB_PASSWORD'])

    def test_legacy_shared_profile_remains_available_without_scoped_variables(self):
        self.env = {'PRISMA_MIGRATION_DB_HOST': 'shared-synthetic.invalid',
                    'PRISMA_MIGRATION_DB_USER': 'shared-user',
                    'PRISMA_MIGRATION_DB_PASSWORD': 'shared-password',
                    'PRISMA_MIGRATION_DB_PORT': '3309',
                    'PRISMA_MIGRATION_DB_SERVER_UUID': UUIDS['web_dev']}
        self.uuid_override = {schema: UUIDS['web_dev'] for schema in SCHEMAS}
        result = self.run_process()
        self.assertTrue(result['all_batches_visited'])
        self.assertEqual({c['host'] for c in self.connections}, {'shared-synthetic.invalid'})
        self.assertEqual({c['port'] for c in self.connections}, {3309})

    def test_legacy_port_is_validated_before_connect(self):
        self.env = {'PRISMA_MIGRATION_DB_HOST': 'shared-synthetic.invalid',
                    'PRISMA_MIGRATION_DB_USER': 'shared-user',
                    'PRISMA_MIGRATION_DB_PASSWORD': 'shared-password',
                    'PRISMA_MIGRATION_DB_PORT': '65536',
                    'PRISMA_MIGRATION_DB_SERVER_UUID': UUIDS['web_dev']}
        with self.assertRaisesRegex(batches.Stop, 'INVALID_PRIVATE_DB_PORT'):
            self.run_process()
        self.assertEqual(self.connections, [])

    def test_scoped_profiles_refuse_socket_and_explicit_lab_mix(self):
        for socket in ('', '/synthetic/mysql.sock'):
            with self.subTest(socket=socket):
                self.env['PRISMA_MIGRATION_DB_SOCKET'] = socket
                with self.assertRaisesRegex(batches.Stop, 'CANNOT_MIX_WITH_LAB_SOCKET'):
                    self.run_process(lab_schema_map={schema: 'migration_lab_routing_' + schema
                                                     for schema in SCHEMAS})
                self.assertEqual(self.connections, [])
        self.env['PRISMA_MIGRATION_DB_SOCKET'] = '/synthetic/mysql.sock'
        with self.assertRaisesRegex(batches.Stop, 'CANNOT_MIX_WITH_LAB_SOCKET'):
            self.run_process()

    def test_unknown_scoped_field_cannot_silently_select_legacy_credentials(self):
        self.env['PRISMA_MIGRATION_WEB_DB_HOTS'] = 'typo.invalid'
        with self.assertRaisesRegex(batches.Stop, 'SCOPED_DATABASE_PROFILE_FIELD_UNSUPPORTED'):
            self.run_process()
        self.assertEqual(self.connections, [])

    def test_lab_route_preserves_explicit_local_socket_policy(self):
        environment = {'PRISMA_MIGRATION_DB_SOCKET': '/synthetic/mysql.sock'}
        mapping = {'web_dev': 'migration_lab_routing_web'}
        route = batches.database_routes({'web_dev'}, lab_schema_map=mapping,
                                        environment=environment)['web_dev']
        self.assertEqual((route['unix_socket'], route['user'], route['password']),
                          ('/synthetic/mysql.sock', 'root', ''))
        self.assertIsNone(route['expected_server_uuid'])
        with self.assertRaisesRegex(batches.Stop, 'INVALID_LOCAL_LAB_SCHEMA_MAP'):
            batches.database_routes({'web_dev', 'intra_dev'}, lab_schema_map=mapping,
                                    environment=environment)

    def test_scoped_uuid_comparison_is_case_insensitive(self):
        self.env['PRISMA_MIGRATION_WEB_DB_SERVER_UUID'] = UUIDS['web_dev'].upper()
        result = self.run_process(only_tables=['web_dev.routing_fixture'])
        self.assertEqual(result['target_identity']['web_dev']['server_uuid'], UUIDS['web_dev'])


if __name__ == '__main__':
    unittest.main()
