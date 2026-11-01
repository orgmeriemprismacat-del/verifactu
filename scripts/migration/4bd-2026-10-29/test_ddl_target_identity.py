"""Synthetic endpoint binding for the four existing reviewed-plan executors."""
import copy
from contextlib import contextmanager, ExitStack
from pathlib import Path
import sys
import types
import unittest
from unittest.mock import patch

sys.path.insert(0,str(Path(__file__).resolve().parent))
import additive_schema_runner as ddl
import prepare_gestio_estat_engine as estat
import prepare_idpag_sequence_schema as singleton
import reconcile_idpag_highwater as highwater

UUID_A='aaaaaaaa-1111-4111-8111-000000000001'
UUID_B='bbbbbbbb-2222-4222-8222-000000000002'
IDENTITY_QUERY='SELECT DATABASE() AS schema_name, @@server_uuid AS server_uuid'
ENVIRONMENT={'charset':'utf8mb4','collation':'utf8mb4_unicode_ci',
    'sql_mode':'STRICT_ALL_TABLES','client_charset':'utf8mb4',
    'connection_collation':'utf8mb4_unicode_ci'}
EXPECTED={'table':{'ENGINE':'InnoDB','TABLE_COLLATION':'utf8mb4_unicode_ci','CREATE_OPTIONS':''},
    'columns':[],'indexes':[],'checks':[],'foreign_keys':[]}
OP={'id':'create:synthetic_endpoint_fixture','kind':'CREATE',
    'table':'synthetic_endpoint_fixture','expected':EXPECTED}
CONTRACT={'format':'PRISMA_ADDITIVE_SCHEMA_CONTRACT_V1','domain':'web','operations':[OP]}
FORMATS={'additive':('PRISMA_ADDITIVE_SCHEMA_PLAN_V2','PRISMA_ADDITIVE_SCHEMA_PLAN_V1'),
    'estat':('PRISMA_GESTIO_ESTAT_ENGINE_PLAN_V2','PRISMA_GESTIO_ESTAT_ENGINE_PLAN_V1'),
    'singleton':('PRISMA_IDPAG_SINGLETON_SCHEMA_PLAN_V3','PRISMA_IDPAG_SINGLETON_SCHEMA_PLAN_V2'),
    'highwater':('PRISMA_IDPAG_HIGHWATER_PLAN_V2','PRISMA_IDPAG_HIGHWATER_PLAN_V1')}


class Endpoint:
    def __init__(self,schema,server_uuid=UUID_A):
        self.schema=schema;self.server_uuid=server_uuid;self.identity_sequence=[]
        self.queries=[];self.mocked_writes=[];self.server_status=0
        self.created=False;self.estat_engine='MyISAM';self.counter=None

    def rows(self,query,params):
        self.queries.append(query)
        if query==IDENTITY_QUERY:
            value=self.identity_sequence.pop(0) if self.identity_sequence else self.server_uuid
            return [{'schema_name':self.schema,'server_uuid':value}]
        if query.startswith('SELECT @@character_set_database'):return [dict(ENVIRONMENT)]
        if query.startswith('SELECT @@SESSION.autocommit'):
            return [{'a':1}] if query.endswith(' AS a') else [{'autocommit':1}]
        if query.startswith('SELECT GET_LOCK'):return [{'locked':1}]
        if query.startswith('SELECT RELEASE_LOCK'):return [{'released':1}]
        if query.startswith('SELECT TRIGGER_NAME') or 'REFERENCED_TABLE_SCHEMA' in query:return []
        if query.startswith('SELECT ID,LAST_IDPAG'):return []
        if query.startswith('SELECT COUNT(*) AS row_count'):
            return [{'row_count':12,'max_idpag':7001,'negative_idpags':0}]
        raise AssertionError('Unexpected synthetic query: '+query)

    def cursor(self):return Cursor(self)


class Cursor:
    def __init__(self,db):self.db=db
    def __enter__(self):return self
    def __exit__(self,*args):return False
    def execute(self,query):
        self.db.queries.append(query)
        if query.startswith('LOCK TABLES') or query=='UNLOCK TABLES':return
        self.db.mocked_writes.append(query)
        if query.startswith('CREATE TABLE synthetic_endpoint_fixture'):self.db.created=True
        elif query.startswith('ALTER TABLE estat'):self.db.estat_engine='InnoDB'
        elif query.startswith('CREATE TABLE') and 'idpag_sequence' in query:self.db.created=True
        elif query.startswith('INSERT INTO idpag_sequence'):self.db.counter=7001
        else:raise AssertionError('Unexpected synthetic write')


@contextmanager
def fixture(kind):
    """Reuse real plan/apply logic; synthetic catalogs isolate identity checks."""
    status=types.ModuleType('pymysql.constants.SERVER_STATUS')
    status.SERVER_STATUS_IN_TRANS=1
    pymysql=types.ModuleType('pymysql')
    def forbidden(*args,**kwargs):raise AssertionError('No database connection permitted')
    pymysql.connect=forbidden
    with ExitStack() as stack:
        stack.enter_context(patch.dict(sys.modules,{'pymysql':pymysql,
            'pymysql.constants':types.ModuleType('pymysql.constants'),
            'pymysql.constants.SERVER_STATUS':status}))
        stack.enter_context(patch.object(ddl,'rows',side_effect=lambda db,q,p:db.rows(q,p)))
        stack.enter_context(patch.object(ddl,'constraint_owners',return_value={}))
        if kind=='additive':
            stack.enter_context(patch.object(ddl,'physical',side_effect=lambda db,op:
                copy.deepcopy(EXPECTED) if db.created else None))
            stack.enter_context(patch.object(ddl,'source_sql',return_value=[
                'CREATE TABLE synthetic_endpoint_fixture (ID INT)']))
            make_plan=lambda db:ddl.plan(db,CONTRACT)
            apply_plan=lambda db,reviewed:ddl.apply(db,CONTRACT,reviewed)
        elif kind=='estat':
            stack.enter_context(patch.object(ddl,'catalog',side_effect=lambda db,table:
                {'table':{'ENGINE':db.estat_engine},'columns':[]}))
            stack.enter_context(patch.object(estat,'schema_issues',return_value=[]))
            stack.enter_context(patch.object(estat,'row_proof',return_value={
                'row_count':2,'rows_sha256':'a'*64,'zero_dates':0}))
            stack.enter_context(patch.object(estat,'extra_metadata',return_value='b'*64))
            make_plan=estat.plan
            apply_plan=lambda db,reviewed:estat.apply(db,reviewed,writers_quiesced=True)
        elif kind=='singleton':
            stack.enter_context(patch.object(ddl,'catalog',side_effect=lambda db,table:
                {'checks':[{'CONSTRAINT_NAME':singleton.CHECK_NAME}]} if db.created else None))
            stack.enter_context(patch.object(singleton,'schema_issues',return_value=[]))
            make_plan=singleton.plan
            apply_plan=lambda db,reviewed:singleton.apply(db,reviewed,writers_quiesced=True)
        elif kind=='highwater':
            stack.enter_context(patch.object(highwater,'inspect_sequence',side_effect=lambda db:
                ({'table':{'ENGINE':'InnoDB'}},db.counter,[])))
            stack.enter_context(patch.object(ddl,'catalog',return_value={
                'columns':[{'COLUMN_NAME':'IDPAG','COLUMN_TYPE':'bigint'}]}))
            make_plan=highwater.plan
            apply_plan=lambda db,reviewed:highwater.apply(db,reviewed,writers_quiesced=True)
        else:raise AssertionError(kind)
        yield make_plan,apply_plan


class IdentityCases:
    def endpoint(self,server_uuid=UUID_A):
        return Endpoint('gestio_dev' if self.KIND=='estat' else 'web_dev',server_uuid)

    def test_plan_records_canonical_identity_and_new_format(self):
        with fixture(self.KIND) as (make_plan,_):
            db=self.endpoint(UUID_A.upper());reviewed=make_plan(db)
        self.assertEqual(reviewed['format'],FORMATS[self.KIND][0])
        self.assertEqual(reviewed['target_identity'],{'schema':db.schema,'server_uuid':UUID_A})
        self.assertEqual(reviewed['schema'],db.schema)

    def test_identical_schema_on_another_server_produces_a_different_plan(self):
        with fixture(self.KIND) as (make_plan,_):
            first=make_plan(self.endpoint());second=make_plan(self.endpoint(UUID_B))
        self.assertNotEqual(first,second)
        clean=lambda value:{k:v for k,v in value.items() if k not in ('target_identity','plan_sha256')}
        self.assertEqual(clean(first),clean(second))

    def test_other_server_is_rejected_before_locks_or_writes(self):
        with fixture(self.KIND) as (make_plan,apply_plan):
            reviewed=make_plan(self.endpoint());other=self.endpoint(UUID_B)
            with self.assertRaisesRegex(ddl.Stop,'REVIEWED_TARGET_SERVER_IDENTITY_CHANGED'):
                apply_plan(other,reviewed)
        self.assertEqual(other.queries,[IDENTITY_QUERY]);self.assertEqual(other.mocked_writes,[])

    def test_old_unbound_or_noncanonical_plan_is_rejected_before_query(self):
        with fixture(self.KIND) as (make_plan,apply_plan):
            reviewed=make_plan(self.endpoint())
            variants=[]
            old=copy.deepcopy(reviewed);old['format']=FORMATS[self.KIND][1];variants.append(old)
            old=copy.deepcopy(reviewed);del old['target_identity'];variants.append(old)
            old=copy.deepcopy(reviewed);old['target_identity']['server_uuid']='invalid';variants.append(old)
            old=copy.deepcopy(reviewed);old['schema']='another_schema';variants.append(old)
            for old in variants:
                with self.subTest(plan=old['format']):
                    db=self.endpoint()
                    with self.assertRaisesRegex(ddl.Stop,'REVIEWED_TARGET_PLAN_REQUIRES_REPLAN'):
                        apply_plan(db,old)
                    self.assertEqual(db.queries,[]);self.assertEqual(db.mocked_writes,[])

    def test_unavailable_or_malformed_observed_uuid_blocks_planning(self):
        with fixture(self.KIND) as (make_plan,_):
            for value in (None,True,'','not-a-uuid',' '+UUID_A):
                with self.subTest(uuid=value):
                    db=self.endpoint(value)
                    with self.assertRaisesRegex(ddl.Stop,'TARGET_SERVER_IDENTITY_UNAVAILABLE'):make_plan(db)
                    self.assertEqual(db.queries,[IDENTITY_QUERY]);self.assertEqual(db.mocked_writes,[])

    def test_same_server_apply_then_replay_does_not_repeat_writes(self):
        with fixture(self.KIND) as (make_plan,apply_plan):
            db=self.endpoint();apply_plan(db,make_plan(db));first=list(db.mocked_writes)
            self.assertEqual(len(first),1)
            apply_plan(db,make_plan(db))
            self.assertEqual(db.mocked_writes,first)

    def test_identity_drift_after_lock_is_rejected_before_write(self):
        with fixture(self.KIND) as (make_plan,apply_plan):
            db=self.endpoint();reviewed=make_plan(db);db.queries=[]
            db.identity_sequence=[UUID_A,UUID_B]
            with self.assertRaises((ddl.Stop,estat.Stop,singleton.Stop,highwater.Stop)):
                apply_plan(db,reviewed)
        self.assertTrue(any(q.startswith('SELECT GET_LOCK') for q in db.queries))
        self.assertEqual(db.mocked_writes,[])

    def test_identity_drift_at_postflight_cannot_report_success(self):
        with fixture(self.KIND) as (make_plan,apply_plan):
            db=self.endpoint();reviewed=make_plan(db);db.identity_sequence=[UUID_A,UUID_A,UUID_B]
            with self.assertRaises((ddl.Stop,estat.Stop,singleton.Stop,highwater.Stop)):
                apply_plan(db,reviewed)
        self.assertEqual(len(db.mocked_writes),1)


class AdditiveIdentity(IdentityCases,unittest.TestCase):
    KIND='additive'

    def assert_late_object_change_is_rejected(self,late):
        earlier={**copy.deepcopy(OP),'id':'create:synthetic_existing_fixture',
                 'table':'synthetic_existing_fixture'}
        contract={**copy.deepcopy(CONTRACT),'operations':[earlier,copy.deepcopy(OP)]}
        observed=[]
        with fixture('additive'):
            db=self.endpoint();original=ddl.physical.side_effect
            def physical(target,op):
                if op['table']==earlier['table']:
                    observed.append(target.created)
                    return copy.deepcopy(late if target.created else EXPECTED)
                return original(target,op)
            with patch.object(ddl,'physical',side_effect=physical):
                reviewed=ddl.plan(db,contract)
                self.assertEqual([item['state'] for item in reviewed['operations']],
                                 ['ALREADY_PRESENT','PENDING'])
                with self.assertRaisesRegex(ddl.Stop,'DDL_POSTFLIGHT_FAILED'):
                    ddl.apply(db,contract,reviewed)
        self.assertEqual(observed,[False,False,False,True])
        self.assertEqual(len(db.mocked_writes),1)
        self.assertTrue(db.queries[-1].startswith('SELECT RELEASE_LOCK'))

    def test_late_review_of_earlier_object_cannot_report_success(self):
        late=copy.deepcopy(EXPECTED);late['table']['ENGINE']='MyISAM'
        self.assert_late_object_change_is_rejected(late)

    def test_late_missing_earlier_object_cannot_report_success(self):
        self.assert_late_object_change_is_rejected(None)


class EstatIdentity(IdentityCases,unittest.TestCase):KIND='estat'
class SingletonIdentity(IdentityCases,unittest.TestCase):KIND='singleton'
class HighwaterIdentity(IdentityCases,unittest.TestCase):KIND='highwater'


class SharedIdentityReader(unittest.TestCase):
    def test_ambiguous_or_missing_identity_row_is_rejected(self):
        valid={'schema_name':'web_dev','server_uuid':UUID_A}
        for observed in (None,[],[valid,valid],[{}],[{'schema_name':'web_dev'}],
                         [{**valid,'extra':'unreviewed'}],[{'schema_name':None,'server_uuid':UUID_A}]):
            with self.subTest(observed=observed),patch.object(ddl,'rows',return_value=observed):
                with self.assertRaises(ddl.Stop):ddl.target_identity(None)

    def test_same_uuid_in_a_different_schema_is_rejected(self):
        with fixture('additive') as (make_plan,apply_plan):
            reviewed=make_plan(Endpoint('web_dev'));other=Endpoint('migration_lab_other')
            with self.assertRaisesRegex(ddl.Stop,'REVIEWED_TARGET_SERVER_IDENTITY_CHANGED'):
                apply_plan(other,reviewed)
        self.assertEqual(other.queries,[IDENTITY_QUERY]);self.assertEqual(other.mocked_writes,[])


if __name__=='__main__':unittest.main()
