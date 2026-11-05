#!/usr/bin/env python3
"""Package-bound WEB verification and monotonic IDPAG finalization.

No original row data is used. MySQL cases require the explicit local socket and
create only new migration_lab_* schemas; they never remove existing objects.
"""
import copy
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
import additive_schema_runner as ddl
import finalize_web_data_migration as finalizer
import nonfiscal_batch_runner as batches
import prepare_idpag_sequence_schema as prerequisite


def sha(data):
    return hashlib.sha256(data).hexdigest()


def fixture_package(root, *, web=True):
    bundle = root / 'batches'
    bundle.mkdir()
    entries = []
    fixtures = ([('inscripcions', [(11, 7), (12, 7)]), ('respGrups', [(99, 9000)])]
                if web else [('estat', [(1, 1)])])
    for number, (table, records) in enumerate(fixtures, 1):
        schema = 'web_dev' if web else 'gestio_dev'
        name = schema + '/' + table + '.jsonl'
        payload = ''.join(json.dumps({'columns': ['ID', 'IDPAG'], 'pk': ['ID'],
                                     'values': [str(i), str(idpag)]}) + '\n'
                          for i, idpag in records).encode()
        path = bundle / name
        path.parent.mkdir(exist_ok=True)
        path.write_bytes(payload)
        entries.append({'id': number, 'schema': schema, 'table': table,
                        'kind': 'REVIEW' if web else 'CORE', 'file': name,
                        'sha256': sha(payload), 'rows': len(records),
                        'unresolved_snapshot_conflicts': 0})
    manifest = {'format': 'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1',
                'status': 'PREPARED_NOT_EXECUTED', 'batches': entries,
                'total_rows': sum(x['rows'] for x in entries),
                'source_file_sha256': {'synthetic-reviewed-delta.sql': 'a' * 64},
                'unresolved_source_vs_dest_conflicts': {}}
    manifest_path = bundle / 'manifest.json'
    manifest_path.write_text(json.dumps(manifest))
    pins = json.loads((finalizer.HERE / 'source_snapshots_2026_10_29.json').read_text())['sources']
    report = {'format': 'PRISMA_FOUR_DB_PREPARATION_V1', 'scope': 'all',
              'batch_manifest_sha256': sha(manifest_path.read_bytes()),
              'source_sha256': {name: pin['sha256'] for name, pin in pins.items()}}
    (root / 'preparation_report.json').write_text(json.dumps(report))
    return bundle


def complete_result(binding, target=None):
    return {'mode': 'verify', 'review_required': False,
            'all_selected_batches_visited': True,
            'selected_tables': binding['web_tables'],
            'batches_verified': binding['web_batch_count'],
            'selected_batch_count': binding['web_batch_count'],
            'selected_row_count': binding['web_row_count'],
            'missing': 0, 'divergent': 0, 'inserted': 0,
            'unresolved_snapshot_conflict_rows': 0,
            'target_identity': {'web_dev': target or {'schema': 'web_dev', 'server_uuid': 'server-a'}}}


class EvidenceGuards(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.bundle = fixture_package(self.root)
        self.binding = finalizer.package_binding(self.bundle)

    def test_binds_all_payload_bytes_and_original_source_provenance(self):
        self.assertEqual(self.binding['web_batch_count'], 2)
        self.assertEqual(self.binding['web_row_count'], 3)
        self.assertEqual(len(self.binding['source_snapshot_sha256']), 6)
        path = self.bundle / 'web_dev/inscripcions.jsonl'
        path.write_bytes(path.read_bytes() + b'\n')
        with self.assertRaisesRegex(finalizer.Stop, 'WEB_BATCH_CONTENT_CHANGED'):
            finalizer.package_binding(self.bundle)

    def test_preparation_report_must_bind_exact_current_manifest(self):
        path = self.bundle / 'manifest.json'
        value = json.loads(path.read_text())
        value['status'] = 'ALTERED_AFTER_PREPARATION'
        path.write_text(json.dumps(value))
        with self.assertRaisesRegex(finalizer.Stop, 'PREPARATION_REPORT_NOT_BOUND'):
            finalizer.package_binding(self.bundle)

    def test_unknown_source_snapshot_is_refused(self):
        path = self.root / 'preparation_report.json'
        report = json.loads(path.read_text())
        report['source_sha256']['web_dev'] = 'f' * 64
        path.write_text(json.dumps(report))
        with self.assertRaisesRegex(finalizer.Stop, 'SOURCE_PROVENANCE_CHANGED'):
            finalizer.package_binding(self.bundle)

    def test_empty_web_selection_is_not_historical_completion(self):
        with tempfile.TemporaryDirectory() as tmp:
            bundle = fixture_package(Path(tmp), web=False)
            with self.assertRaisesRegex(finalizer.Stop, 'EMPTY_WEB_PACKAGE_REQUIRES'):
                finalizer.package_binding(bundle)

    def test_partial_missing_divergent_or_unresolved_verify_cannot_finalize(self):
        for field, value in [('all_selected_batches_visited', False), ('batches_verified', 1),
                             ('missing', 1), ('divergent', 1), ('review_required', True),
                             ('inserted', 1), ('unresolved_snapshot_conflict_rows', 1),
                             ('selected_tables', ['web_dev.inscripcions'])]:
            with self.subTest(field=field):
                result = complete_result(self.binding)
                result[field] = value
                with self.assertRaises(finalizer.Stop):
                    finalizer.verification_complete(result, self.binding)

    def test_quiescence_is_checked_before_database_access(self):
        with patch.object(ddl, 'rows', side_effect=AssertionError('unexpected SQL')):
            with self.assertRaisesRegex(finalizer.Stop, 'WRITERS_MUST_BE_QUIESCED'):
                finalizer.plan(object(), self.bundle)

    def test_fresh_verify_runs_before_highwater_and_apply_reverifies(self):
        identity = {'schema': 'web_dev', 'server_uuid': 'server-a'}
        outcome = complete_result(self.binding, identity)
        events = []
        def verify(*args, **kwargs):
            events.append('verify')
            self.assertEqual(args[1:4], ('verify', None, 0))
            self.assertEqual(kwargs['only_tables'], self.binding['web_tables'])
            return copy.deepcopy(outcome)
        def counter(_db):
            events.append('highwater-plan')
            return {'state': 'PENDING', 'sequence_current': None, 'target_highwater': 9000}
        with patch.object(finalizer, '_under_lock', side_effect=lambda db, q, f: f()), \
             patch.object(finalizer, 'target_identity', return_value=identity), \
             patch.object(prerequisite, 'plan', return_value={'state': 'ALREADY_PRESENT', 'action': 'NONE', 'plan_sha256': 's'}), \
             patch.object(batches, 'process', side_effect=verify) as verifier, \
             patch.object(finalizer.highwater, 'plan', side_effect=counter), \
             patch.object(finalizer.highwater, 'apply', return_value={'updated': True, 'postflight': {}}) as writer:
            reviewed = finalizer.plan(object(), self.bundle, writers_quiesced=True)
            self.assertFalse(reviewed['historical_reconciliation_complete'])
            self.assertFalse(reviewed['allocator_enabled'])
            self.assertEqual(reviewed['scope'], 'WEB_PACKAGE_ROWS_ONLY')
            writer.assert_not_called()
            result = finalizer.apply(object(), self.bundle, reviewed, writers_quiesced=True)
            self.assertTrue(result['updated'])
            self.assertEqual(verifier.call_count, 2)
            writer.assert_called_once()
        self.assertEqual(events, ['verify', 'highwater-plan', 'verify', 'highwater-plan'])

    def test_different_target_or_changed_highwater_blocks_write(self):
        identity = {'schema': 'web_dev', 'server_uuid': 'server-a'}
        with patch.object(finalizer, '_under_lock', side_effect=lambda db, q, f: f()), \
             patch.object(finalizer, 'target_identity', return_value=identity), \
             patch.object(prerequisite, 'plan', return_value={'state': 'ALREADY_PRESENT', 'action': 'NONE', 'plan_sha256': 's'}), \
             patch.object(batches, 'process', return_value=complete_result(self.binding, identity)), \
             patch.object(finalizer.highwater, 'plan', return_value={'state': 'PENDING', 'target_highwater': 9000}) as counter, \
             patch.object(finalizer.highwater, 'apply') as writer:
            reviewed = finalizer.plan(object(), self.bundle, writers_quiesced=True)
            counter.return_value = {'state': 'PENDING', 'target_highwater': 9001}
            with self.assertRaisesRegex(finalizer.Stop, 'REVIEWED_PLAN_CHANGED'):
                finalizer.apply(object(), self.bundle, reviewed, writers_quiesced=True)
            writer.assert_not_called()
        wrong = complete_result(self.binding, {'schema': 'web_dev', 'server_uuid': 'server-b'})
        with patch.object(finalizer, '_under_lock', side_effect=lambda db, q, f: f()), \
             patch.object(finalizer, 'target_identity', return_value=identity), \
             patch.object(prerequisite, 'plan', return_value={'state': 'ALREADY_PRESENT', 'action': 'NONE', 'plan_sha256': 's'}), \
             patch.object(batches, 'process', return_value=wrong), \
             patch.object(finalizer.highwater, 'apply') as writer:
            with self.assertRaisesRegex(finalizer.Stop, 'TARGET_DIFFER'):
                finalizer.plan(object(), self.bundle, writers_quiesced=True)
            writer.assert_not_called()


@unittest.skipUnless(os.getenv('PRISMA_MIGRATION_DB_SOCKET'), 'local isolated MySQL socket required')
class LocalMySQL(unittest.TestCase):
    def setUp(self):
        import pymysql
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.bundle = fixture_package(Path(self.tmp.name))
        self.schema = 'migration_lab_web_finalize_' + uuid.uuid4().hex[:16]
        socket = os.environ['PRISMA_MIGRATION_DB_SOCKET']
        server = pymysql.connect(unix_socket=socket, user='root', autocommit=True)
        with server.cursor() as cur:
            cur.execute('CREATE DATABASE ' + ddl.ident(self.schema) + ' CHARACTER SET utf8mb4')
        server.close()
        self.db = ddl.connection(self.schema)
        self.addCleanup(self.db.close)
        self.sql('CREATE TABLE inscripcions (ID INT PRIMARY KEY, IDPAG BIGINT NOT NULL) ENGINE=InnoDB')
        self.sql('CREATE TABLE respGrups (ID INT PRIMARY KEY, IDPAG BIGINT NOT NULL) ENGINE=InnoDB')
        self.sql('INSERT INTO inscripcions VALUES(11,7),(12,7)')
        self.sql('INSERT INTO respGrups VALUES(99,9000)')
        prerequisite.apply(self.db, prerequisite.plan(self.db), writers_quiesced=True)
        self.mapping = {'web_dev': self.schema}

    def sql(self, query):
        with self.db.cursor() as cur:
            cur.execute(query)

    def rows(self, query):
        return ddl.rows(self.db, query, ())

    def test_verify_then_monotonic_counter_replay_preserves_original_shared_ids(self):
        before = self.rows('SELECT ID,IDPAG FROM inscripcions ORDER BY ID')
        self.sql('SELECT LAST_INSERT_ID(12345)')
        reviewed = finalizer.plan(self.db, self.bundle, writers_quiesced=True,
                                  lab_schema_map=self.mapping)
        self.assertEqual(self.rows('SELECT * FROM idpag_sequence'), [])
        result = finalizer.apply(self.db, self.bundle, reviewed, writers_quiesced=True,
                                 lab_schema_map=self.mapping)
        self.assertTrue(result['updated'])
        self.assertFalse(result['historical_reconciliation_complete'])
        self.assertFalse(result['allocator_enabled'])
        self.assertEqual(self.rows('SELECT * FROM idpag_sequence'), [{'ID': 1, 'LAST_IDPAG': 9000}])
        self.assertEqual(self.rows('SELECT LAST_INSERT_ID() AS value'), [{'value': 12345}])
        self.assertEqual(self.rows('SELECT ID,IDPAG FROM inscripcions ORDER BY ID'), before)
        fresh = finalizer.plan(self.db, self.bundle, writers_quiesced=True,
                               lab_schema_map=self.mapping)
        self.assertFalse(finalizer.apply(self.db, self.bundle, fresh, writers_quiesced=True,
                                         lab_schema_map=self.mapping)['updated'])

    def test_divergent_package_row_after_plan_blocks_counter_initialization(self):
        reviewed = finalizer.plan(self.db, self.bundle, writers_quiesced=True,
                                  lab_schema_map=self.mapping)
        self.sql('UPDATE inscripcions SET IDPAG=8 WHERE ID=11')
        with self.assertRaises(batches.Stop):
            finalizer.apply(self.db, self.bundle, reviewed, writers_quiesced=True,
                             lab_schema_map=self.mapping)
        self.assertEqual(self.rows('SELECT * FROM idpag_sequence'), [])


if __name__ == '__main__':
    unittest.main()
