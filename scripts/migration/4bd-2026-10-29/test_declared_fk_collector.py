"""Declared-FK result collection: synthetic cursor and isolated opt-in MySQL."""
import copy
import contextlib
import io
import json
import os
from pathlib import Path
import sys
import tempfile
import types
import unittest
import uuid
from unittest.mock import Mock, patch

sys.path.insert(0, str(Path(__file__).resolve().parent))
import additive_schema_runner as ddl
import collect_declared_fk_orphans as collector

SCHEMA = 'migration_lab_fk_collector_fixture'
SERVER_UUID = '00000000-0000-4000-8000-000000000111'
OTHER_UUID = '00000000-0000-4000-8000-000000000222'


def record(name='fk_child', status='QUERY_PREPARED_NOT_EXECUTED'):
    query = ("SELECT CONVERT(0x" + name.encode().hex() + " USING utf8mb4) AS constraint_name, "
             "COUNT(*) AS orphan_rows FROM `" + SCHEMA + "`.`child` AS c WHERE "
             "c.`PARENT_ID` IS NOT NULL AND NOT EXISTS (SELECT 1 FROM `" + SCHEMA +
             "`.`parent` AS p WHERE p.`ID` = c.`PARENT_ID`);")
    return {'TABLE_SCHEMA': SCHEMA, 'TABLE_NAME': 'child', 'CONSTRAINT_NAME': name,
            'REFERENCED_TABLE_SCHEMA': SCHEMA, 'REFERENCED_TABLE_NAME': 'parent',
            'fk_column_count': 1, 'relationship_kind': 'DECLARED_PHYSICAL_FOREIGN_KEY',
            'diagnostic_status': status,
            'orphan_count_select': query if status == 'QUERY_PREPARED_NOT_EXECUTED' else None}


def identity(schema=SCHEMA, server_uuid=SERVER_UUID):
    return {'selected_schema': schema, 'server_uuid': server_uuid,
            'mysql_version': '8.0.40', 'concat_limit': 1024}


class Cursor:
    def __init__(self, db):
        self.db = db
        self.result = []

    def __enter__(self):
        return self

    def __exit__(self, *args):
        return False

    def execute(self, query, params=()):
        self.db.queries.append(query)
        if not query.startswith(('SELECT ', 'WITH ')):
            raise AssertionError('Collector executed a non-SELECT statement')
        if query.startswith('SELECT DATABASE()'):
            self.result = [copy.deepcopy(self.db.identities.pop(0))]
        elif query == collector.SESSION_SQL:
            self.result = [copy.deepcopy(self.db.session)]
        elif query.startswith('WITH declared_columns AS'):
            self.result = copy.deepcopy(self.db.catalogs.pop(0))
        else:
            self.result = copy.deepcopy(self.db.count_results.pop(0))

    def fetchall(self):
        return self.result


class Database:
    def __init__(self, rows=None, count=0):
        rows = [record()] if rows is None else rows
        self.server_status = 2
        self.identities = [identity(), identity()]
        self.session = {'autocommit': 1, 'foreign_key_checks': 1, 'unique_checks': 1}
        self.catalogs = [copy.deepcopy(rows), copy.deepcopy(rows)]
        self.count_results = [[{'constraint_name': row['CONSTRAINT_NAME'], 'orphan_rows': count}]
                              for row in rows if row['orphan_count_select'] is not None]
        self.queries = []

    def cursor(self):
        return Cursor(self)

    def close(self):
        pass


class Collection(unittest.TestCase):
    def collect(self, db):
        return collector.collect(db, SCHEMA, SERVER_UUID, writers_quiesced=True)

    def test_complete_zero_count_is_limited_to_declared_scope_without_global_go(self):
        db = Database()
        result = self.collect(db)
        self.assertTrue(result['physical_fk_scope_complete'])
        self.assertEqual(result['orphan_rows_total'], 0)
        self.assertTrue(result['no_orphans_in_collected_scope'])
        self.assertFalse(result['review_required'])
        self.assertFalse(result['application_allowed'])
        self.assertFalse(result['full_reference_orphan_postflight_complete'])
        self.assertFalse(result['quiescence_automatically_verified'])
        self.assertFalse(result['cross_query_data_consistency_automatically_verified'])
        self.assertFalse(result['data_writes_performed'])
        self.assertEqual(result['generator_sha256'], collector.GENERATOR_SHA256)
        self.assertEqual(result['catalog_before'], result['catalog_after'])
        self.assertTrue(all(sql.startswith(('SELECT ', 'WITH ')) for sql in db.queries))

    def test_real_orphans_require_review_without_hiding_complete_count_scope(self):
        result = self.collect(Database(count=3))
        self.assertTrue(result['physical_fk_scope_complete'])
        self.assertEqual((result['known_orphan_rows'], result['orphan_rows_total']), (3, 3))
        self.assertFalse(result['no_orphans_in_collected_scope'])
        self.assertTrue(result['review_required'])

    def test_clean_visible_inventory_does_not_certify_schema_wide_metadata_coverage(self):
        result = self.collect(Database())
        self.assertEqual(result['scope'], 'VISIBLE_DECLARED_PHYSICAL_FKS_IN_ONE_SCHEMA_ONLY')
        self.assertEqual(result['catalog_before']['declared_fk_count'], 1)
        self.assertTrue(result['physical_fk_scope_complete'])
        self.assertEqual(result['orphan_rows_total'], 0)
        self.assertFalse(result['metadata_visibility_automatically_verified'])
        self.assertFalse(result['schema_wide_fk_coverage_certified'])
        self.assertFalse(result['application_allowed'])
        with tempfile.TemporaryDirectory() as temporary:
            path = Path(temporary) / 'visible-fk-report.json'
            argv = ['collector', '--schema', SCHEMA, '--expected-server-uuid', SERVER_UUID,
                    '--writers-quiesced', '--out-private', str(path)]
            with patch.object(sys, 'argv', argv), patch.object(collector, '_connection', return_value=Database()), \
                    contextlib.redirect_stdout(io.StringIO()) as console:
                self.assertEqual(collector.main(), 0)
            public = json.loads(console.getvalue())
            self.assertEqual(public['scope'], 'VISIBLE_DECLARED_PHYSICAL_FKS_IN_ONE_SCHEMA_ONLY')
            self.assertFalse(public['schema_wide_fk_coverage_certified'])
            self.assertFalse(public['metadata_visibility_automatically_verified'])

    def test_zero_fk_inventory_is_not_a_zero_orphans_receipt(self):
        result = self.collect(Database(rows=[]))
        self.assertEqual(result['catalog_before']['declared_fk_count'], 0)
        self.assertFalse(result['physical_fk_scope_complete'])
        self.assertIsNone(result['orphan_rows_total'])
        self.assertIsNone(result['no_orphans_in_collected_scope'])
        self.assertTrue(result['review_required'])

    def test_blocked_constraints_remain_unknown_and_are_never_executed(self):
        rows = [record('fk_good')]
        for name, status in (('fk_external', 'OUTSIDE_SELECTED_SCHEMA_REVIEW'),
                             ('fk_truncated', 'CONCAT_LIMIT_REVIEW'),
                             ('fk_match', 'MATCH_OPTION_REVIEW')):
            rows.append(record(name, status))
        db = Database(rows=rows, count=1)
        result = self.collect(db)
        self.assertFalse(result['physical_fk_scope_complete'])
        self.assertEqual((result['counted_fk_count'], result['unknown_fk_count']), (1, 3))
        self.assertEqual(result['known_orphan_rows'], 1)
        self.assertIsNone(result['orphan_rows_total'])
        self.assertTrue(result['review_required'])
        self.assertEqual(len([q for q in db.queries if q.startswith('SELECT CONVERT(')]), 1)

    def test_quiescence_is_an_exact_declaration_required_before_querying(self):
        for declaration in (False, 'YES', 1, None):
            db = Database()
            with self.assertRaisesRegex(collector.Stop, 'WRITERS_MUST_BE_QUIESCED'):
                collector.collect(db, SCHEMA, SERVER_UUID, writers_quiesced=declaration)
            self.assertEqual(db.queries, [])

    def test_active_transaction_or_non_autocommit_is_rejected(self):
        db = Database()
        db.server_status |= collector.IN_TRANSACTION
        with self.assertRaisesRegex(collector.Stop, 'DEDICATED_AUTOCOMMIT'):
            self.collect(db)
        self.assertEqual(db.queries, [])
        db = Database()
        db.session['autocommit'] = 0
        with self.assertRaisesRegex(collector.Stop, 'DEDICATED_AUTOCOMMIT'):
            self.collect(db)
        self.assertFalse(any(q.startswith('WITH ') for q in db.queries))

    def test_wrong_or_changed_schema_uuid_rejects_the_receipt(self):
        for changed in (identity(schema='migration_lab_other'), identity(server_uuid=OTHER_UUID)):
            with self.subTest(changed=changed):
                db = Database()
                db.identities[0] = changed
                with self.assertRaises(collector.Stop):
                    self.collect(db)
                self.assertFalse(any(q.startswith('WITH ') for q in db.queries))
                db = Database()
                db.identities[-1] = changed
                with self.assertRaises(collector.Stop):
                    self.collect(db)

    def test_production_or_unexpected_targets_and_invalid_uuid_stop_before_querying(self):
        for schema, expected_uuid in (('factures', SERVER_UUID), ('gestio', SERVER_UUID),
                                      ('web_pre', SERVER_UUID), (SCHEMA, 'not-a-uuid')):
            db = Database()
            with self.subTest(schema=schema), self.assertRaises(collector.Stop):
                collector.collect(db, schema, expected_uuid, writers_quiesced=True)
            self.assertEqual(db.queries, [])

    def test_catalog_drift_or_duplicate_constraints_rejects_the_receipt(self):
        db = Database()
        db.catalogs[-1][0]['fk_column_count'] = 2
        with self.assertRaisesRegex(collector.Stop, 'CATALOG_OR_SESSION_CHANGED'):
            self.collect(db)
        db = Database(rows=[record(), record()])
        with self.assertRaisesRegex(collector.Stop, 'CATALOG_DUPLICATED'):
            self.collect(db)

    def test_constraint_result_identity_and_integer_count_must_match_exactly(self):
        for bad in ({'constraint_name': 'another_fk', 'orphan_rows': 0},
                    {'constraint_name': 'fk_child', 'orphan_rows': '0'},
                    {'constraint_name': 'fk_child', 'orphan_rows': False},
                    {'constraint_name': 'fk_child', 'orphan_rows': -1},
                    {'constraint_name': 'fk_child', 'orphan_rows': 0, 'approved': True}):
            db = Database()
            db.count_results = [[bad]]
            with self.subTest(bad=bad), self.assertRaisesRegex(collector.Stop, 'COUNT_RESULT_INVALID'):
                self.collect(db)
        db = Database()
        db.count_results = [[{'constraint_name': 'fk_child', 'orphan_rows': 0}] * 2]
        with self.assertRaisesRegex(collector.Stop, 'SINGLE_RESULT_REQUIRED'):
            self.collect(db)

    def test_unexpected_catalog_status_or_nonselect_generated_query_is_never_executed(self):
        for changed in ('DROP TABLE child;', 'SELECT 1; SELECT 2;'):
            row = record();row['orphan_count_select'] = changed
            db = Database(rows=[row])
            with self.assertRaisesRegex(collector.Stop, 'MUST_BE_SINGLE_SELECT'):
                self.collect(db)
            self.assertFalse(any(q == changed for q in db.queries))
        row = record();row['diagnostic_status'] = 'APPROVED'
        with self.assertRaisesRegex(collector.Stop, 'UNSUPPORTED_CATALOG_STATUS'):
            self.collect(Database(rows=[row]))

    def test_generator_and_implementation_drift_prevent_a_successful_receipt(self):
        db = Database()
        with patch.object(collector, 'GENERATOR_SHA256', '0' * 64):
            with self.assertRaisesRegex(collector.Stop, 'GENERATOR_SOURCE_CHANGED'):
                self.collect(db)
        self.assertEqual(db.queries, [])
        with patch.object(collector, '_implementation', side_effect=[{'source': 'a'}, {'source': 'b'}]):
            with self.assertRaisesRegex(collector.Stop, 'IMPLEMENTATION_CHANGED'):
                self.collect(Database())

    def test_only_the_generator_bytes_whose_sha_was_verified_are_tokenized(self):
        original = collector.GENERATOR.read_bytes().decode('utf8')
        substituted = original.replace('ORDER BY TABLE_SCHEMA, TABLE_NAME, CONSTRAINT_NAME;',
                                       'ORDER BY TABLE_SCHEMA DESC, TABLE_NAME, CONSTRAINT_NAME;')
        self.assertNotEqual(original, substituted)
        expected_query = ddl.statements(original)[1]
        substituted_query = ddl.statements(substituted)[1]
        old_read_text = Path.read_text
        def changing_second_read(path, *args, **kwargs):
            return substituted if path == collector.GENERATOR else old_read_text(path, *args, **kwargs)
        db = Database()
        with patch.object(Path, 'read_text', changing_second_read):
            result = self.collect(db)
        self.assertTrue(result['physical_fk_scope_complete'])
        self.assertIn(expected_query, db.queries)
        self.assertNotIn(substituted_query, db.queries)

    def test_integrity_flags_disabled_remain_visible_review_work_without_session_changes(self):
        db = Database();db.session['foreign_key_checks'] = 0
        result = self.collect(db)
        self.assertFalse(result['session_integrity_checks_enabled'])
        self.assertTrue(result['review_required'])
        self.assertEqual(result['identity_observed_before_and_after']['session']['foreign_key_checks'], 0)
        self.assertFalse(any(sql.startswith('SET ') for sql in db.queries))

    def test_repeated_collection_on_same_frozen_state_is_byte_identical(self):
        first, second = self.collect(Database()), self.collect(Database())
        self.assertEqual(json.dumps(first, sort_keys=True), json.dumps(second, sort_keys=True))
        self.assertEqual(first['report_sha256'], second['report_sha256'])


class ConnectionAndCli(unittest.TestCase):
    def test_existing_web_intra_and_lab_connection_adapter_is_reused(self):
        for schema in ('web_dev', 'intra_dev', SCHEMA):
            marker = object()
            with patch.object(ddl, 'connection', return_value=marker) as factory:
                self.assertIs(collector._connection(schema), marker)
                factory.assert_called_once_with(schema)

    def test_narrow_gestio_sif_adapter_uses_private_credentials_and_no_default_production(self):
        captured = []
        marker = object()
        driver = types.SimpleNamespace(connect=lambda **kwargs: captured.append(kwargs) or marker,
                                       cursors=types.SimpleNamespace(DictCursor=object))
        env = {'PRISMA_MIGRATION_DB_SOCKET': '', 'PRISMA_MIGRATION_DB_HOST': 'private-dev-host',
               'PRISMA_MIGRATION_DB_USER': 'private-reader', 'PRISMA_MIGRATION_DB_PASSWORD': 'synthetic-secret',
               'PRISMA_MIGRATION_DB_PORT': '3307'}
        with patch.dict(os.environ, env), patch.dict(sys.modules, {'pymysql': driver}):
            for schema in ('gestio_dev', 'sif_dev'):
                self.assertIs(collector._connection(schema), marker)
                self.assertEqual(captured[-1]['database'], schema)
                self.assertTrue(captured[-1]['autocommit'])
                self.assertEqual(captured[-1]['charset'], 'utf8mb4')
                self.assertEqual(captured[-1]['port'], 3307)
            with self.assertRaises(collector.Stop):
                collector._connection('factures')
        self.assertEqual(len(captured), 2)

    def test_missing_credentials_or_dev_socket_are_rejected_before_connection(self):
        driver = types.SimpleNamespace(connect=Mock(),
                                       cursors=types.SimpleNamespace(DictCursor=object))
        with patch.dict(sys.modules, {'pymysql': driver}):
            with patch.dict(os.environ, {'PRISMA_MIGRATION_DB_SOCKET': '/private/lab.sock'}):
                with self.assertRaisesRegex(collector.Stop, 'SOCKET_FOR_LAB_ONLY'):
                    collector._connection('sif_dev')
            with patch.dict(os.environ, {'PRISMA_MIGRATION_DB_SOCKET': '', 'PRISMA_MIGRATION_DB_HOST': ''}):
                with self.assertRaisesRegex(collector.Stop, 'PRIVATE_CREDENTIALS_REQUIRED'):
                    collector._connection('gestio_dev')
        driver.connect.assert_not_called()

    def test_cli_rejects_production_uuid_and_existing_or_repository_output_before_connection(self):
        with tempfile.TemporaryDirectory() as tmp:
            output = Path(tmp) / 'result.json'
            base = ['collector', '--schema', SCHEMA, '--expected-server-uuid', SERVER_UUID,
                    '--writers-quiesced', '--out-private', str(output)]
            cases = [base.copy(), base.copy(), base.copy(), base.copy()]
            for position in range(3):cases[position][-1] = str(Path(tmp) / ('new-' + str(position) + '.json'))
            cases[0][2] = 'factures'
            cases[1][4] = 'not-a-uuid'
            cases[2][-1] = str(private_io_path())
            output.write_text('preserved previous report')
            for argv in cases:
                with patch.object(sys, 'argv', argv), patch.object(collector, '_connection') as connection, \
                        contextlib.redirect_stderr(io.StringIO()) as error:
                    self.assertEqual(collector.main(), 2)
                    connection.assert_not_called()
                    self.assertNotIn('synthetic-secret', error.getvalue())
            self.assertEqual(output.read_text(), 'preserved previous report')


def private_io_path():
    return collector.private_io.REPO / 'scripts' / 'must-not-write-private-fk-result.json'


@unittest.skipUnless(os.getenv('PRISMA_MIGRATION_DB_SOCKET'), 'isolated local MySQL socket required')
class MySQLCollection(unittest.TestCase):
    def setUp(self):
        import pymysql
        self.schema = 'migration_lab_fk_collect_' + uuid.uuid4().hex[:12]
        self.other = self.schema + '_other'
        socket = os.environ['PRISMA_MIGRATION_DB_SOCKET']
        server = pymysql.connect(unix_socket=socket, user='root', autocommit=True)
        self.addCleanup(server.close)
        with server.cursor() as cur:
            cur.execute('CREATE DATABASE ' + ddl.ident(self.schema))
            cur.execute('CREATE DATABASE ' + ddl.ident(self.other))
            cur.execute('SELECT @@server_uuid')
            self.uuid = cur.fetchone()[0]
        self.db = ddl.connection(self.schema)
        self.addCleanup(self.db.close)

    def execute(self, sql):
        with self.db.cursor() as cur:
            cur.execute(sql)

    def collect(self):
        return collector.collect(self.db, self.schema, self.uuid, writers_quiesced=True)

    def test_composite_null_semantics_produce_a_scoped_receipt_and_preserve_rows(self):
        self.execute('CREATE TABLE parent (A INT,B INT,PRIMARY KEY(A,B)) ENGINE=InnoDB')
        self.execute('CREATE TABLE child (ID INT PRIMARY KEY,A INT,B INT,CONSTRAINT fk_composite '
                     'FOREIGN KEY(A,B) REFERENCES parent(A,B)) ENGINE=InnoDB')
        self.execute('INSERT INTO parent VALUES(1,2)')
        self.execute('SET SESSION foreign_key_checks=0')
        self.execute('INSERT INTO child VALUES(1,1,2),(2,9,9),(3,NULL,9),(4,9,NULL),(5,NULL,NULL)')
        self.execute('SET SESSION foreign_key_checks=1')
        before = ddl.rows(self.db, 'SELECT * FROM child ORDER BY ID', ())
        result = self.collect()
        self.assertTrue(result['physical_fk_scope_complete'])
        self.assertEqual(result['orphan_rows_total'], 1)
        self.assertTrue(result['review_required'])
        self.assertFalse(result['application_allowed'])
        self.assertEqual(ddl.rows(self.db, 'SELECT * FROM child ORDER BY ID', ()), before)
        self.assertEqual(self.collect(), result)

    def test_truncation_external_fk_and_no_fk_are_unknown_not_zero_or_global_go(self):
        empty = self.collect()
        self.assertFalse(empty['physical_fk_scope_complete'])
        self.assertIsNone(empty['orphan_rows_total'])
        self.execute('CREATE TABLE parent (ID INT PRIMARY KEY) ENGINE=InnoDB')
        self.execute('CREATE TABLE child (ID INT PRIMARY KEY,PARENT_ID INT,CONSTRAINT fk_internal '
                     'FOREIGN KEY(PARENT_ID) REFERENCES parent(ID)) ENGINE=InnoDB')
        self.execute('CREATE TABLE ' + ddl.ident(self.other) + '.external_parent (ID INT PRIMARY KEY) ENGINE=InnoDB')
        self.execute('CREATE TABLE external_child (ID INT PRIMARY KEY,PARENT_ID INT,CONSTRAINT fk_external '
                     'FOREIGN KEY(PARENT_ID) REFERENCES ' + ddl.ident(self.other) + '.external_parent(ID)) ENGINE=InnoDB')
        result = self.collect()
        self.assertEqual((result['counted_fk_count'], result['unknown_fk_count']), (1, 1))
        self.assertIsNone(result['orphan_rows_total'])
        self.assertTrue(result['review_required'])
        self.execute('SET SESSION group_concat_max_len=4')
        truncated = self.collect()
        self.assertEqual(truncated['counted_fk_count'], 0)
        self.assertIsNone(truncated['orphan_rows_total'])
        self.assertFalse(truncated['physical_fk_scope_complete'])

    def test_active_transaction_is_refused_and_never_committed_by_collector(self):
        self.execute('START TRANSACTION')
        with self.assertRaisesRegex(collector.Stop, 'DEDICATED_AUTOCOMMIT'):
            self.collect()
        self.assertTrue(self.db.server_status & collector.IN_TRANSACTION)
        self.db.rollback()


if __name__ == '__main__':
    unittest.main()
