#!/usr/bin/env python3
"""Reviewed UUIDs for the shared hosting profile; all endpoints are synthetic."""
import os
from pathlib import Path
import socket
import sys
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent))
import nonfiscal_batch_runner as batches
import test_nonfiscal_schema_routing as routing

UUID_A = routing.UUIDS['web_dev']
UUID_B = 'bbbbbbbb-2222-4222-8222-000000000002'


class GlobalServerIdentity(unittest.TestCase):
    def setUp(self):
        self.case = routing.TestSchemaRouting()
        self.case.setUp()
        self.addCleanup(self.case.doCleanups)
        self.case.env = {
            'PRISMA_MIGRATION_DB_HOST': 'shared-synthetic.invalid',
            'PRISMA_MIGRATION_DB_USER': 'synthetic-user',
            'PRISMA_MIGRATION_DB_PASSWORD': 'synthetic-password',
            'PRISMA_MIGRATION_DB_SERVER_UUID': UUID_A,
            'PRISMA_MIGRATION_DEV_APPROVED': 'YES',
        }
        self.case.uuid_override = {schema: UUID_A for schema in routing.SCHEMAS}
        for owner, name in ((socket, 'create_connection'),
                            (socket.socket, 'connect'), (socket.socket, 'connect_ex')):
            context = patch.object(owner, name, side_effect=AssertionError('REAL_CONNECTION_FORBIDDEN'))
            context.start()
            self.addCleanup(context.stop)

    def run_process(self, mode='dry-run'):
        return self.case.run_process(mode, only_tables=['web_dev.routing_fixture'])

    def assert_no_lock_or_write(self, db):
        self.assertEqual(db.begins, 0)
        self.assertFalse(any('GET_LOCK(' in sql or sql.startswith('INSERT INTO')
                             for sql in db.statements))
        self.assertTrue(db.closed)
        self.assertNotIn(1, self.case.storage['web_dev'])

    def test_missing_global_uuid_blocks_each_mode_before_connection(self):
        self.case.env.pop('PRISMA_MIGRATION_DB_SERVER_UUID')
        for mode in ('dry-run', 'apply', 'verify'):
            with self.subTest(mode=mode), self.assertRaisesRegex(
                    batches.Stop, 'GLOBAL_DATABASE_SERVER_UUID_REQUIRED'):
                self.run_process(mode)
        self.assertEqual(self.case.connections, [])

    def test_empty_or_nonstrict_global_uuid_blocks_before_connection(self):
        for value in ('', None, True, 123):
            self.case.env['PRISMA_MIGRATION_DB_SERVER_UUID'] = value
            with self.subTest(value=value), self.assertRaisesRegex(
                    batches.Stop, 'GLOBAL_DATABASE_SERVER_UUID_REQUIRED'):
                batches.database_routes({'web_dev'}, environment=self.case.env)
        self.assertEqual(self.case.connections, [])

    def test_malformed_global_uuid_blocks_before_connection(self):
        for value in ('invalid', ' ' + UUID_A, UUID_A + ' ', UUID_A.replace('-', '')):
            self.case.env['PRISMA_MIGRATION_DB_SERVER_UUID'] = value
            with self.subTest(value=value), self.assertRaisesRegex(
                    batches.Stop, 'GLOBAL_DATABASE_SERVER_UUID_INVALID'):
                self.run_process()
        self.assertEqual(self.case.connections, [])

    def test_mismatching_first_target_blocks_before_lock_or_write(self):
        self.case.uuid_override['web_dev'] = UUID_B
        with self.assertRaisesRegex(batches.Stop, 'BATCH_FAILED_REVIEW_PRIVATE_LOG'):
            self.run_process('apply')
        self.assertEqual(len(self.case.connections), 1)
        self.assert_no_lock_or_write(self.case.databases[-1])

    def test_changed_server_after_dry_run_blocks_before_lock_or_write(self):
        preview = self.run_process()
        self.assertEqual(preview['target_identity']['web_dev']['server_uuid'], UUID_A)
        self.case.uuid_override['web_dev'] = UUID_B
        with self.assertRaisesRegex(batches.Stop, 'BATCH_FAILED_REVIEW_PRIVATE_LOG'):
            self.run_process('apply')
        self.assert_no_lock_or_write(self.case.databases[-1])

    def test_global_uuid_case_normalizes_and_shared_server_resumes_by_readback(self):
        self.case.env['PRISMA_MIGRATION_DB_SERVER_UUID'] = UUID_A.upper()
        first = self.run_process('apply')
        self.assertEqual(first['inserted'], 1)
        self.assertEqual(first['target_identity']['web_dev']['server_uuid'], UUID_A)
        resumed = self.run_process('apply')
        self.assertEqual((resumed['inserted'], resumed['resumed_verified_batches']), (0, 1))
        verified = self.run_process('verify')
        self.assertFalse(verified['review_required'])
        # A journal entry cannot make a missing row pass a later resume.
        self.case.storage['web_dev'].pop(1)
        with self.assertRaisesRegex(batches.Stop, 'BATCH_FAILED_REVIEW_PRIVATE_LOG'):
            self.run_process('apply')
        self.assertNotIn(1, self.case.storage['web_dev'])

    def test_valid_scoped_profiles_take_precedence_over_malformed_global_uuid(self):
        self.case.env = routing.profiles()
        self.case.env['PRISMA_MIGRATION_DB_SERVER_UUID'] = 'invalid-ignored-global-value'
        self.case.uuid_override = {}
        result = self.run_process()
        self.assertEqual(result['target_identity']['web_dev']['server_uuid'], UUID_A)
        self.assertEqual(self.case.connections[0]['host'],
                         self.case.env['PRISMA_MIGRATION_WEB_DB_HOST'])

    def test_partial_scoped_profile_does_not_fall_back_to_valid_global_profile(self):
        self.case.env['PRISMA_MIGRATION_WEB_DB_HOST'] = 'partial-synthetic.invalid'
        with self.assertRaisesRegex(batches.Stop, 'SCOPED_DATABASE_PROFILE_INCOMPLETE'):
            self.run_process()
        self.assertEqual(self.case.connections, [])

    def test_explicit_lab_socket_keeps_no_external_uuid_requirement(self):
        mapping = {'web_dev': 'migration_lab_global_identity'}
        for value in (None, 'invalid-unused-hosting-value'):
            environment = {'PRISMA_MIGRATION_DB_SOCKET': '/synthetic/mysql.sock'}
            if value is not None:
                environment['PRISMA_MIGRATION_DB_SERVER_UUID'] = value
            with self.subTest(value=value):
                route = batches.database_routes({'web_dev'}, lab_schema_map=mapping,
                                                 environment=environment)['web_dev']
                self.assertIsNone(route['expected_server_uuid'])
                self.assertEqual(route['unix_socket'], '/synthetic/mysql.sock')
                self.assertEqual((route['user'], route['password']), ('root', ''))


if __name__ == '__main__':
    unittest.main()

