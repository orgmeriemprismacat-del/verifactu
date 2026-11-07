"""Execute the pinned SELECTs on SQLite fixtures; mock only MySQL metadata/session.

These tests are not MySQL/hosting qualification. No external connection is made.
"""
import importlib.util
from pathlib import Path
import sqlite3
import sys
import tempfile
import types
import unittest
from unittest.mock import patch
import build

UUID = '12345678-1234-1234-1234-123456789abc'


def load_module(name, path):
    spec = importlib.util.spec_from_file_location(name, path)
    result = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(result)
    return result


class FixtureDB:
    def __init__(self, module):
        self.sql = sqlite3.connect(':memory:')
        self.sql.row_factory = sqlite3.Row
        self.sql.create_function('DATABASE', 0, lambda: 'web_dev')
        self.sql.create_function('VERSION', 0, lambda: '8.0-synthetic-sqlite-fixture')
        self.module = module
        self.uuid, self.engine = UUID, 'InnoDB'
        self.missing_table = self.missing_column = None
        self.queries, self.rollbacks, self.closed = [], 0, False
        self.drift, self.failure, self.extra_field = False, None, False
        self.last_queries = 0
        for table, fields in module.REQUIRED.items():
            # SQLite is used only to exercise the actual aggregate SQL.
            definitions = ','.join('"' + c + '" ' + ('INTEGER' if c in
                ('ID', 'IDPAG', 'ID_PACK', 'ID_PREU', 'ID_INSC', 'ANY', 'MES',
                 'FACTURA_RELACIONADA') else 'TEXT') for c in fields)
            self.sql.execute('CREATE TABLE "' + table + '" (' + definitions + ')')
        self.sql.executescript("""
            INSERT INTO inscripcions VALUES
              (1, 77, 2026, 11, 'A', 'G', NULL, NULL, 0),
              (2, 77, 2026, 11, 'A', 'G', NULL, NULL, 0),
              (3, 78, 2026, 11, 'A', 'P', '0000-00-00', NULL, 0);
            INSERT INTO curs VALUES ('001A',2026,11,'A',1);
            INSERT INTO cursos VALUES (2026,11,'A',1);
            INSERT INTO packs VALUES (7,'001A');
            INSERT INTO info_pack VALUES (7,1);
            INSERT INTO respGrups VALUES (77);
            INSERT INTO preu VALUES (1);
            INSERT INTO descomptes VALUES (1);
            INSERT INTO descomptes_grup VALUES (1);
            INSERT INTO recent_titulat VALUES (1);
        """)
        self.sql.commit()

    def answer(self, query, args):
        if query.startswith('SET SESSION') or query.startswith('START TRANSACTION'):
            return []
        if query.startswith('SELECT DATABASE() AS schema_name'):
            return [{'schema_name': 'web_dev', 'server_uuid': self.uuid}]
        if 'information_schema.TABLES' in query:
            return [] if args[-1] == self.missing_table else [
                {'ENGINE': self.engine, 'TABLE_COLLATION': 'utf8mb4_0900_ai_ci', 'CREATE_OPTIONS': ''}]
        if 'information_schema.COLUMNS' in query:
            return [{'COLUMN_NAME': c} for c in self.module.REQUIRED[args[-1]]
                    if (args[-1], c) != self.missing_column]
        if 'information_schema.' in query:
            return []
        if self.failure and self.failure in query:
            raise RuntimeError('synthetic sensitive database detail must not become report content')
        rows = [dict(row) for row in self.sql.execute(query, args).fetchall()]
        if self.extra_field and 'invalid_enrollment_pk' in query:
            rows[0]['DNI'] = 'synthetic-private-value'
        if 'original_invoice_group_reference_rows' in query:
            self.last_queries += 1
            if self.drift and self.last_queries == 1:
                self.sql.execute('DELETE FROM recent_titulat')
        return rows

    def cursor(self):
        outer = self
        class Cursor:
            def __enter__(self): return self
            def __exit__(self, *args): pass
            def execute(self, query, args=()):
                outer.queries.append(query)
                self.result = outer.answer(query, args)
            def fetchall(self): return self.result
            def fetchone(self): return self.result[0] if self.result else None
        return Cursor()

    def rollback(self):
        self.rollbacks += 1
        self.sql.rollback()

    def close(self):
        self.closed = True
        self.sql.close()


class Relationships(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.repo = Path(__file__).parent / 'source-repo'
        if not cls.repo.is_dir():
            cls.repo = next(p for p in Path(__file__).resolve().parents if (p/'AGENTS.md').is_file())
        cls.adapter = types.ModuleType('relations_adapter_test')
        exec(compile(build.render_python(cls.repo, 'relations'), 'relations_adapter', 'exec'),
             cls.adapter.__dict__)
        cls.temporary = tempfile.TemporaryDirectory()
        cls.source = Path(cls.temporary.name) / 'sources'
        cls.adapter.unpack_sources(cls.source)
        cls.import_dir = str(cls.source / cls.adapter.MIGRATION_DIR)
        sys.path.insert(0, cls.import_dir)
        cls.ddl = load_module('relationships_ddl_test', cls.source / cls.adapter.MIGRATION_DIR /
                             'additive_schema_runner.py')
        cls.module = load_module('relationships_core_test', cls.source / build.RELATION_MODULE)

    @classmethod
    def tearDownClass(cls):
        sys.path.remove(cls.import_dir)
        cls.temporary.cleanup()

    def inspect(self, db):
        return self.module.inspect_connection(db, {'expected_server_uuid': UUID}, self.ddl,
            self.adapter.SelectOnlyConnection, self.adapter.require)

    def test_all_21_selects_run_twice_and_shared_idpag_is_context(self):
        db = FixtureDB(self.module)
        result = self.inspect(db)
        self.assertEqual(result['diagnosis_state'], 'NO_ANOMALIES_IN_SELECTED_CHECKS')
        self.assertEqual(result['queries_completed'], 21)
        self.assertEqual(result['aggregate_results'][3]['rows'],
                         [{'shared_positive_idpag_groups': 1, 'member_rows': 2}])
        self.assertEqual(result['aggregate_results'][18]['rows'],
                         [{'cancellation_zero_date_sentinel_rows': 1}])
        self.assertTrue(result['consistent_snapshot_supported'])
        self.assertFalse(result['business_idpag_groupings_validated'])
        self.assertFalse(result['per_enrollment_pack_membership_validated'])
        self.assertEqual(db.last_queries, 2)
        self.assertTrue(db.closed)
        self.assertEqual(db.rollbacks, 1)
        self.assertTrue(all(q.lstrip().startswith(('SELECT ', 'SET SESSION ', 'START TRANSACTION '))
                            for q in db.queries))
        self.assertFalse(any('GET_LOCK' in q for q in db.queries))

    def test_orphan_pack_course_and_group_contacts_are_reported_not_repaired(self):
        db = FixtureDB(self.module)
        db.sql.execute("UPDATE packs SET ID_CURS='MISSING'")
        db.sql.execute('DELETE FROM respGrups')
        result = self.inspect(db)
        found = {v['metric']: v['count'] for v in result['review_findings']}
        self.assertEqual(found['pack_members_without_catalog_course_candidate'], 1)
        self.assertEqual(found['historical_group_enrollments_without_contact'], 2)
        self.assertEqual(result['diagnosis_state'], 'REVIEW_REQUIRED')
        self.assertFalse(result['source_rows_modified'])

    def test_missing_table_has_no_fabricated_zero_counts(self):
        db = FixtureDB(self.module); db.missing_table = 'packs'
        result = self.inspect(db)
        self.assertIsNone(result['aggregate_results'])
        self.assertEqual(result['queries_completed'], 0)
        self.assertIn('MISSING_TABLE:packs', result['review_codes'])
        self.assertEqual(db.last_queries, 0)

    def test_missing_column_stops_before_aggregate_queries(self):
        db = FixtureDB(self.module); db.missing_column = ('inscripcions', 'TIPUS_INSC')
        result = self.inspect(db)
        self.assertIn('MISSING_COLUMNS:inscripcions', result['review_codes'])
        self.assertEqual(result['queries_completed'], 0)

    def test_myisam_is_not_certified_as_a_consistent_snapshot(self):
        db = FixtureDB(self.module); db.engine = 'MyISAM'
        result = self.inspect(db)
        self.assertEqual(result['diagnosis_state'], 'REVIEW_REQUIRED')
        self.assertTrue(result['two_reads_equal'])
        self.assertFalse(result['consistent_snapshot_supported'])

    def test_wrong_server_closes_before_reading_business_tables(self):
        db = FixtureDB(self.module); db.uuid = '87654321-1234-1234-1234-123456789abc'
        with self.assertRaisesRegex(self.adapter.DiagnosticStop, 'TARGET_IDENTITY_DIFFERS'):
            self.inspect(db)
        self.assertTrue(db.closed)
        self.assertEqual(len(db.queries), 1)

    def test_change_between_observations_fails_closed(self):
        db = FixtureDB(self.module); db.drift = True
        with self.assertRaisesRegex(self.adapter.DiagnosticStop, 'RELATION_OBSERVATION_CHANGED'):
            self.inspect(db)
        self.assertTrue(db.closed)
        self.assertEqual(db.rollbacks, 1)

    def test_query_failure_retains_only_its_number_and_cleans_up(self):
        db = FixtureDB(self.module); db.failure = 'enrollments_with_ambiguous_canonical_curs_candidate'
        with self.assertRaises(RuntimeError) as caught:
            self.inspect(db)
        self.assertEqual(caught.exception.diagnostic_query, 'Q07')
        self.assertTrue(db.closed)
        self.assertEqual(db.rollbacks, 1)

    def test_unexpected_personal_result_column_is_rejected(self):
        db = FixtureDB(self.module); db.extra_field = True
        with self.assertRaisesRegex(self.adapter.DiagnosticStop, 'RELATION_RESULT_COLUMNS_DIFFER'):
            self.inspect(db)
        self.assertTrue(db.closed)

    def test_empty_results_and_nonintegral_counts_are_not_zero(self):
        from decimal import Decimal
        for raw in ([], [{'invalid_enrollment_pk': None}], [{'invalid_enrollment_pk': -1}],
                    [{'invalid_enrollment_pk': Decimal('1.2')}]):
            with self.subTest(raw=raw), self.assertRaises(self.adapter.DiagnosticStop):
                self.module.normalize(3, raw, self.adapter.require)

    def test_builder_keeps_output_files_and_revisions_separate(self):
        with tempfile.TemporaryDirectory() as folder:
            output = Path(folder)/'diagnostic.php'
            build.build(self.repo, output, 'relations')
            text = output.read_text()
            self.assertIn("'diagnostic_revision' => 1", text)
            self.assertIn('/diagnosi-relacions.json', text)
            self.assertNotIn('/diagnosi-idpag.json', text)
            self.assertNotIn('__DIAGNOSTIC_', text)
        with self.assertRaises(ValueError): build.render_python(self.repo, 'apply')

    def test_error_report_does_not_echo_database_details(self):
        import contextlib
        import io
        import json
        error = RuntimeError('synthetic-private-customer-and-password')
        error.diagnostic_query = 'Q07'
        stream = io.StringIO()
        with patch.object(sys, 'argv', ['diagnostic', '/tmp']), \
             patch.object(sys, 'stdin', io.StringIO('{}')), \
             patch.object(self.adapter, 'execute', side_effect=error), \
             contextlib.redirect_stdout(stream):
            self.assertEqual(self.adapter.main(), 2)
        self.assertNotIn('synthetic-private', stream.getvalue())
        result = json.loads(stream.getvalue())
        self.assertEqual(result['status'], 'BLOCKED')
        self.assertEqual(result['diagnostic_query'], 'Q07')

    def test_full_adapter_uses_existing_package_and_web_only_even_with_apply_config(self):
        package = Path(__file__).resolve().parent.parent/'data-package/dades-dev'
        if not package.is_dir(): self.skipTest('private original package not available in this checkout')
        db = FixtureDB(self.module)
        calls = []
        def connect(**kwargs):
            calls.append(kwargs)
            return db
        driver = types.SimpleNamespace(connect=connect, cursors=types.SimpleNamespace(DictCursor=object))
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder); public = root/'public'; public.mkdir()
            work = root/'work'; work.mkdir(mode=0o700); (work/'panel.lock').touch(mode=0o600)
            config = {'document_root': str(public), 'work_dir': str(work),
                      'action': 'apply-admin', 'allow_writes': True,
                      'databases': {'WEB': {'HOST': 'synthetic.invalid', 'PORT': 3306,
                         'USER': 'synthetic', 'PASSWORD': 'synthetic', 'SERVER_UUID': UUID},
                         'SIF': {'HOST': 'must-not-open.invalid'}}}
            prior_path = list(sys.path)
            try:
                with patch.dict(sys.modules, {'pymysql': driver, 'additive_schema_runner': self.ddl}):
                    result = self.adapter.execute(package, config)
            finally:
                sys.path[:] = prior_path
            self.assertEqual(len(calls), 1)
            self.assertEqual(calls[0]['database'], 'web_dev')
            self.assertEqual(result['action'], 'check-relations-readonly')
            self.assertEqual(result['queries_completed'], 21)
            self.assertFalse(result['database_writes'])
            self.assertFalse(result['global_migration_complete'])
            self.assertEqual(list(work.iterdir()), [work/'panel.lock'])


if __name__ == '__main__': unittest.main()
