import copy
import importlib
from pathlib import Path
import re
import sys
import tempfile
import types
import unittest
from unittest.mock import patch
import build


UUID = '12345678-1234-1234-1234-123456789abc'


class FakeDB:
    def __init__(self, *, counter=500, maximum=400, check=True, table=True, negatives=0,
                 check_name='chk_idpag_sequence_singleton', check_clause='(`ID` = 1)',
                 enforced='YES', extra_checks=None):
        self.counter, self.maximum, self.check, self.table = counter, maximum, check, table
        self.negatives = negatives
        self.queries = []
        self.closed = False
        self.rollbacks = 0
        self.uuid = UUID
        self.check_name, self.check_clause, self.enforced = check_name, check_clause, enforced
        self.extra_checks = extra_checks or []

    def cursor(self):
        outer = self
        class Cursor:
            def __enter__(self): return self
            def __exit__(self, *args): pass
            def execute(self, query, args=()):
                outer.queries.append(query)
                self.result = outer.answer(query, args)
            def fetchall(self): return copy.deepcopy(self.result)
            def fetchone(self): return copy.deepcopy(self.result[0]) if self.result else None
        return Cursor()

    def rollback(self): self.rollbacks += 1
    def close(self): self.closed = True

    def answer(self, query, args):
        if query.startswith('START TRANSACTION'): return []
        if 'GET_LOCK' in query: return [{'locked': 1}]
        if 'RELEASE_LOCK' in query: return [{'released': 1}]
        if query.startswith('SELECT DATABASE() AS db'): return [{'db':'web_dev','uuid':self.uuid}]
        if query.startswith('SELECT DATABASE() AS schema_name'):
            return [{'schema_name':'web_dev','server_uuid':self.uuid}]
        if query.startswith('SELECT 1 FROM'): return []
        if query.startswith('SELECT TABLE_NAME FROM information_schema.TABLES'):
            return [] if args[-1]=='idpag_sequence' and not self.table else [{'TABLE_NAME':args[-1]}]
        if 'information_schema.TABLES' in query:
            return [] if args[-1]=='idpag_sequence' and not self.table else [
                {'ENGINE':'InnoDB','TABLE_COLLATION':'utf8mb4_0900_ai_ci','CREATE_OPTIONS':''}]
        if 'information_schema.COLUMNS' in query:
            def col(name, kind):
                return {'COLUMN_NAME':name,'COLUMN_TYPE':kind,'IS_NULLABLE':'NO',
                        'COLUMN_DEFAULT':None,'EXTRA':'','CHARACTER_SET_NAME':None,
                        'COLLATION_NAME':None,'GENERATION_EXPRESSION':''}
            return ([col('ID','tinyint unsigned'),col('LAST_IDPAG','bigint unsigned')]
                    if args[-1]=='idpag_sequence' else [col('IDPAG','bigint')])
        if 'information_schema.STATISTICS' in query:
            return [{'INDEX_NAME':'PRIMARY','NON_UNIQUE':0,'SEQ_IN_INDEX':1,
                'COLUMN_NAME':'ID','COLLATION':'A','SUB_PART':None,'INDEX_TYPE':'BTREE',
                'IS_VISIBLE':'YES','EXPRESSION':None}]
        if 'information_schema.KEY_COLUMN_USAGE' in query: return []
        if 'information_schema.TRIGGERS' in query: return []
        if 'information_schema.TABLE_CONSTRAINTS' in query:
            if not self.check or not self.table: return []
            if 'CHECK_CONSTRAINTS' in query:
                return ([{'CONSTRAINT_NAME':self.check_name,
                         'CHECK_CLAUSE':self.check_clause,'ENFORCED':self.enforced}] + self.extra_checks
                        if args[-1]=='idpag_sequence' else [])
            return [{'TABLE_NAME':'idpag_sequence','CONSTRAINT_NAME':self.check_name,
                     'CONSTRAINT_TYPE':'CHECK'}]
        if query.startswith('SELECT ID,LAST_IDPAG'):
            if not self.table: raise AssertionError('Queried absent table')
            return [] if self.counter is None else [{'ID':1,'LAST_IDPAG':self.counter}]
        if query.startswith('SELECT COUNT(*) AS row_count'):
            return [{'row_count':50,'max_idpag':self.maximum,'negative_idpags':self.negatives}]
        raise AssertionError('Unexpected query: ' + query)


class ReadOnly(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        repo = Path(__file__).parent / 'source-repo'
        if not repo.is_dir():
            repo = next(p for p in Path(__file__).resolve().parents if (p / 'AGENTS.md').is_file())
        cls.module = types.ModuleType('idpag_readonly_adapter')
        exec(compile(build.render_python(repo), 'idpag_readonly_adapter', 'exec'), cls.module.__dict__)
        cls.temp = tempfile.TemporaryDirectory()
        root = Path(cls.temp.name) / 'code'
        cls.module.unpack_sources(root)
        cls.import_dir = str(root / cls.module.MIGRATION_DIR)
        sys.path.insert(0, cls.import_dir)
        cls.ddl = importlib.import_module('additive_schema_runner')
        cls.schema = importlib.import_module('prepare_idpag_sequence_schema')
        cls.highwater = importlib.import_module('reconcile_idpag_highwater')

    @classmethod
    def tearDownClass(cls):
        sys.path.remove(cls.import_dir)
        cls.temp.cleanup()

    def inspect(self, db):
        return self.module.inspect_connection(db, {'expected_server_uuid':UUID},
            self.ddl, self.schema, self.highwater)

    def test_canonical_existing_high_counter_passes_and_never_writes(self):
        db=FakeDB(counter=500,maximum=400)
        result=self.inspect(db)
        self.assertEqual(result['diagnosis_state'],'HIGHWATER_VERIFIED')
        self.assertEqual(result['canonical_plans']['highwater']['sequence_current'],500)
        self.assertFalse(result['apply_authorized_by_this_diagnosis'])
        self.assertEqual(db.counter,500)
        self.assertTrue(db.closed)
        self.assertEqual(db.rollbacks,1)
        self.assertTrue(any('READ ONLY' in q for q in db.queries))
        self.assertFalse(any(re.match(r'(INSERT|UPDATE|DELETE|ALTER|CREATE|DROP)',q) for q in db.queries))

    def test_lower_counter_only_produces_pending_plan(self):
        db=FakeDB(counter=10,maximum=400)
        result=self.inspect(db)
        self.assertEqual(result['diagnosis_state'],'HIGHWATER_RECONCILIATION_PENDING')
        self.assertEqual(result['canonical_plans']['highwater']['target_highwater'],400)
        self.assertEqual(db.counter,10)

    def test_observed_equivalent_alias_reads_counter_without_ddl(self):
        db=FakeDB(counter=184555,maximum=184555,check_name='chk_idpag_seq_singleton')
        result=self.inspect(db)
        self.assertEqual(result['diagnosis_state'],'HIGHWATER_VERIFIED')
        self.assertEqual(result['canonical_plans']['structure']['state'],'ALREADY_PRESENT')
        self.assertEqual(result['canonical_plans']['structure']['row_count'],1)
        self.assertEqual(result['canonical_plans']['structure']['action'],'NONE')
        self.assertEqual(result['canonical_plans']['highwater']['sequence_current'],184555)
        self.assertEqual(db.counter,184555)
        self.assertFalse(any(re.match(r'(INSERT|UPDATE|ALTER|DROP)',q) for q in db.queries))

    def test_equivalent_alias_empty_counter_is_pending_and_observed_empty(self):
        result=self.inspect(FakeDB(counter=None,check_name='chk_idpag_seq_singleton'))
        self.assertEqual(result['canonical_plans']['structure']['state'],'ALREADY_PRESENT')
        self.assertEqual(result['canonical_plans']['structure']['row_count'],0)
        self.assertEqual(result['diagnosis_state'],'HIGHWATER_RECONCILIATION_PENDING')

    def test_equivalent_alias_lower_counter_still_requires_reconciliation(self):
        result=self.inspect(FakeDB(counter=10,maximum=184555,check_name='chk_idpag_seq_singleton'))
        self.assertEqual(result['diagnosis_state'],'HIGHWATER_RECONCILIATION_PENDING')
        self.assertEqual(result['canonical_plans']['highwater']['sequence_current'],10)
        self.assertEqual(result['canonical_plans']['highwater']['target_highwater'],184555)

    def test_alias_does_not_accept_disabled_different_unknown_or_extra_check(self):
        cases=[{'enforced':'NO'}, {'check_clause':'(`ID` >= 1)'},
               {'check_clause':'(`ID` = 1 OR `ID` = 2)'}, {'check_name':'unknown_check'},
               {'extra_checks':[{'CONSTRAINT_NAME':'other','CHECK_CLAUSE':'ID=1','ENFORCED':'YES'}]}]
        for changes in cases:
            with self.subTest(changes=changes):
                kwargs={'check_name':'chk_idpag_seq_singleton',**changes}
                db=FakeDB(**kwargs)
                result=self.inspect(db)
                self.assertEqual(result['diagnosis_state'],'REVIEW_REQUIRED')
                self.assertIn('IDPAG_SEQUENCE_CHECK_DIFF',result['review_codes'])
                self.assertIn('IDPAG_SEQUENCE_SINGLETON_CHECK_DIFF',result['review_codes'])
                self.assertFalse(any(q.startswith('SELECT ID,LAST_IDPAG') for q in db.queries))

    def test_empty_sequence_does_not_initialize_counter(self):
        db=FakeDB(counter=None)
        result=self.inspect(db)
        self.assertEqual(result['diagnosis_state'],'HIGHWATER_RECONCILIATION_PENDING')
        self.assertIsNone(db.counter)

    def test_missing_sequence_is_review_without_querying_missing_table(self):
        db=FakeDB(table=False)
        result=self.inspect(db)
        self.assertEqual(result['diagnosis_state'],'REVIEW_REQUIRED')
        self.assertEqual(result['canonical_plans']['structure']['action'],'CREATE_TABLE')
        self.assertFalse(any(q.startswith('SELECT ID,LAST_IDPAG') for q in db.queries))

    def test_missing_check_is_review_without_ddl(self):
        db=FakeDB(check=False)
        result=self.inspect(db)
        self.assertEqual(result['canonical_plans']['structure']['action'],'ADD_SINGLETON_CHECK')
        self.assertIn('IDPAG_SEQUENCE_SINGLETON_CHECK_DIFF',result['review_codes'])

    def test_negative_source_ids_require_review(self):
        result=self.inspect(FakeDB(negatives=1))
        self.assertEqual(result['diagnosis_state'],'REVIEW_REQUIRED')
        self.assertIn('IDPAG_NEGATIVE_SOURCE_VALUES:inscripcions',result['review_codes'])

    def test_other_server_is_rejected_before_lock_or_plan(self):
        db=FakeDB();db.uuid='87654321-1234-1234-1234-123456789abc'
        with self.assertRaisesRegex(self.module.DiagnosticStop,'TARGET_IDENTITY_DIFFERS'):
            self.inspect(db)
        self.assertFalse(any('GET_LOCK' in q for q in db.queries))
        self.assertTrue(db.closed)

    def test_planner_error_rolls_back_and_releases_lock(self):
        db=FakeDB()
        with patch.object(self.schema,'plan',side_effect=RuntimeError('synthetic')):
            with self.assertRaises(RuntimeError):self.inspect(db)
        self.assertEqual(db.rollbacks,1)
        self.assertTrue(any('RELEASE_LOCK' in q for q in db.queries))
        self.assertTrue(db.closed)

    def test_sql_proxy_rejects_writes_multistatements_and_select_side_effects(self):
        with FakeDB().cursor() as raw:
            cur=self.module.SelectOnlyCursor(raw)
            for query in ('UPDATE idpag_sequence SET LAST_IDPAG=99','DELETE FROM inscripcions',
                          'ALTER TABLE idpag_sequence ADD x INT','CALL other()',
                          'SELECT 1; UPDATE x SET y=1',"SELECT 1 INTO OUTFILE '/tmp/x'",
                          'SELECT LAST_INSERT_ID(999)','SELECT * FROM x FOR UPDATE'):
                with self.subTest(query=query):
                    with self.assertRaisesRegex(self.module.DiagnosticStop,'NON_READONLY_QUERY_REFUSED'):
                        cur.execute(query)

    def test_source_bundle_tamper_is_rejected(self):
        with tempfile.TemporaryDirectory() as t:
            with patch.object(self.module,'BUNDLE_SHA256','0'*64):
                with self.assertRaisesRegex(self.module.DiagnosticStop,'SOURCE_BUNDLE_CHANGED'):
                    self.module.unpack_sources(Path(t))

    def test_drifting_observation_is_not_certified(self):
        db=FakeDB()
        original=self.schema.plan
        n=[0]
        def changing(connection):
            result=original(connection);n[0]+=1
            if n[0]>1:result['plan_sha256']='changed'
            return result
        with patch.object(self.schema,'plan',side_effect=changing):
            with self.assertRaisesRegex(self.module.DiagnosticStop,'IDPAG_OBSERVATION_CHANGED'):
                self.inspect(db)


if __name__=='__main__':unittest.main()
