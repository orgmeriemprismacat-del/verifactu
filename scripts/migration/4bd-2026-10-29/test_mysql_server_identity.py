#!/usr/bin/env python3
"""Opt-in native MySQL identity tests; two private local sockets, synthetic lab schemas."""
import os
from pathlib import Path
import stat
import sys
import tempfile
import unittest
import uuid
from unittest.mock import patch

sys.path.insert(0,str(Path(__file__).resolve().parent))
import additive_schema_runner as ddl
import prepare_gestio_estat_engine as estat
import prepare_idpag_sequence_schema as singleton
import reconcile_idpag_highwater as highwater
import test_gestio_estat_engine as estat_fixture
import test_idpag_sequence_schema as singleton_fixture

SOCKET_A='PRISMA_MIGRATION_DB_SOCKET'
SOCKET_B='PRISMA_MIGRATION_DB_PEER_SOCKET'
IDENTITY_QUERY='SELECT DATABASE() AS schema_name, @@server_uuid AS server_uuid'


def private_socket(value):
    path=Path(value)
    if not path.is_absolute() or path.is_symlink():
        raise AssertionError('PRIVATE_LAB_SOCKET_REQUIRED')
    resolved=path.resolve(strict=True)
    allowed=(Path('/dev/shm'),Path(tempfile.gettempdir()).resolve())
    parent=resolved.parent.stat()
    if not any(resolved.is_relative_to(root) for root in allowed) or \
            not stat.S_ISSOCK(resolved.stat().st_mode) or parent.st_uid!=os.getuid() or \
            stat.S_IMODE(parent.st_mode)&0o077:
        raise AssertionError('PRIVATE_LAB_SOCKET_REQUIRED')
    return str(resolved)


class TraceCursor:
    """Record actual SQL; every cursor operation delegates to native PyMySQL."""
    def __init__(self,inner,queries):
        self.inner=inner
        self.queries=queries
    def __enter__(self):
        self.inner.__enter__()
        return self
    def __exit__(self,*args):
        return self.inner.__exit__(*args)
    def __getattr__(self,name):
        return getattr(self.inner,name)
    def __iter__(self):
        return iter(self.inner)
    def execute(self,query,params=None):
        self.queries.append(query)
        return self.inner.execute(query,params)


class TraceConnection:
    def __init__(self,inner):
        self.inner=inner
        self.queries=[]
    def __getattr__(self,name):
        return getattr(self.inner,name)
    def cursor(self,*args,**kwargs):
        return TraceCursor(self.inner.cursor(*args,**kwargs),self.queries)


@unittest.skipUnless(os.getenv(SOCKET_A) and os.getenv(SOCKET_B),
                     'two private isolated MySQL sockets required')
class RealMySQLServerIdentity(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        import pymysql
        cls.pymysql=pymysql
        cls.execution_audit=[]
        cls.sockets=[private_socket(os.environ[name]) for name in (SOCKET_A,SOCKET_B)]
        if cls.sockets[0]==cls.sockets[1]:
            raise AssertionError('TWO_DISTINCT_NATIVE_SERVERS_REQUIRED')
        cls.identities=[]
        for socket in cls.sockets:
            connection=cls.connect(socket)
            try:
                with connection.cursor() as cursor:
                    cursor.execute('SELECT VERSION() AS version,@@server_uuid AS server_uuid,@@skip_networking AS skip_networking')
                    value=cursor.fetchone()
                    if value['version'].split('-')[0]!='8.0.40' or value['skip_networking']!=1:
                        raise AssertionError('QUALIFIED_ISOLATED_MYSQL_8_0_40_REQUIRED')
                    cls.identities.append(value['server_uuid'])
            finally:
                connection.close()
        if cls.identities[0]==cls.identities[1]:
            raise AssertionError('TWO_DISTINCT_NATIVE_SERVER_UUIDS_REQUIRED')

    @classmethod
    def connect(cls,socket,schema=None):
        return cls.pymysql.connect(unix_socket=socket,user='root',database=schema,
            charset='utf8mb4',autocommit=True,cursorclass=cls.pymysql.cursors.DictCursor,
            connect_timeout=3)

    def setUp(self):
        self.schema='migration_lab_server_identity_'+uuid.uuid4().hex
        self.connections=[]
        for socket in self.sockets:
            connection=self.connect(socket)
            try:
                with connection.cursor() as cursor:
                    cursor.execute('CREATE DATABASE '+ddl.ident(self.schema)+
                                   ' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
            finally:
                connection.close()
            traced=TraceConnection(self.connect(socket,self.schema))
            self.connections.append(traced)
            self.addCleanup(traced.close)
        self.a,self.b=self.connections

    def sql(self,db,statement):
        with db.cursor() as cursor:
            cursor.execute(statement)

    def prepare_both(self,statements):
        for db in self.connections:
            for statement in statements:
                self.sql(db,statement)

    def reject_peer_before_lock(self,make_plan,apply_plan):
        reviewed=make_plan(self.a)
        peer=make_plan(self.b)
        self.assertEqual(reviewed['schema'],peer['schema'])
        self.assertNotEqual(reviewed['target_identity'],peer['target_identity'])
        clean=lambda value:{key:item for key,item in value.items()
                            if key not in ('target_identity','plan_sha256')}
        self.assertEqual(clean(reviewed),clean(peer))
        self.b.queries.clear()
        with self.assertRaisesRegex(ddl.Stop,'REVIEWED_TARGET_SERVER_IDENTITY_CHANGED'):
            apply_plan(self.b,reviewed)
        self.assertEqual(self.b.queries,[IDENTITY_QUERY])
        self.execution_audit.append({'test':self._testMethodName,
            'same_schema':self.schema,'plan_format':reviewed['format'],
            'source_identity':reviewed['target_identity'],'peer_identity':peer['target_identity'],
            'peer_actual_SQL_before_rejection':list(self.b.queries),
            'peer_lock_or_write_query_executed':False})
        return reviewed

    def assert_identity(self,result):
        self.assertEqual(result['postflight']['target_identity'],
                         {'schema':self.schema,'server_uuid':self.identities[0]})

    def test_additive_peer_rejected_then_apply_and_replay_preserve_master(self):
        self.prepare_both([
            'CREATE TABLE mailing (mail VARCHAR(100) NOT NULL) ENGINE=InnoDB',
            "INSERT INTO mailing VALUES ('kept@example.invalid'),('kept@example.invalid')"])
        contract=ddl.load_contract()
        contract={**contract,'operations':[next(operation for operation in contract['operations']
                                               if operation['id']=='create:subscriptors')]}
        make_plan=lambda db:ddl.plan(db,contract)
        def apply_plan(db,reviewed):
            with patch.dict(os.environ,{'PRISMA_MIGRATION_DBA_APPROVED':'YES'}):
                return ddl.apply(db,contract,reviewed)
        reviewed=self.reject_peer_before_lock(make_plan,apply_plan)
        before=ddl.rows(self.a,'SELECT mail FROM mailing ORDER BY mail',())
        result=apply_plan(self.a,reviewed)
        self.assertEqual(result['applied'],1)
        self.assert_identity(result)
        self.assertTrue(all(item['state']=='ALREADY_PRESENT'
                            for item in result['postflight']['operations']))
        self.assertEqual(ddl.rows(self.a,'SELECT COUNT(*) AS n FROM subscriptors',()),[{'n':0}])
        self.assertEqual(ddl.rows(self.a,'SELECT mail FROM mailing ORDER BY mail',()),before)
        self.assertEqual(apply_plan(self.a,make_plan(self.a))['applied'],0)
        self.assertIsNone(ddl.catalog(self.b,'subscriptors'))

    def test_estat_peer_rejected_then_engine_apply_and_replay_preserve_rows(self):
        self.prepare_both([estat_fixture.BASELINE,
            "INSERT INTO estat VALUES (3,'DOC-SYNTHETIC','synthetic','2026-10-29','test note'),(5,'DOC-TWO','active','2026-10-28',NULL)"])
        apply_plan=lambda db,reviewed:estat.apply(db,reviewed,writers_quiesced=True)
        reviewed=self.reject_peer_before_lock(estat.plan,apply_plan)
        before=estat.row_proof(self.a)
        metadata=estat.extra_metadata(self.a)
        result=apply_plan(self.a,reviewed)
        self.assertTrue(result['applied'])
        self.assert_identity(result)
        self.assertEqual(result['postflight']['state'],'ALREADY_PRESENT')
        self.assertEqual(estat.row_proof(self.a),before)
        self.assertEqual(estat.extra_metadata(self.a),metadata)
        self.assertFalse(apply_plan(self.a,estat.plan(self.a))['applied'])
        self.assertEqual(ddl.catalog(self.b,'estat')['table']['ENGINE'],'MyISAM')

    def test_singleton_peer_rejected_then_add_check_and_replay_preserve_counter(self):
        self.prepare_both([singleton_fixture.BASELINE,
                           'INSERT INTO idpag_sequence VALUES (1,7001)'])
        apply_plan=lambda db,reviewed:singleton.apply(db,reviewed,writers_quiesced=True)
        reviewed=self.reject_peer_before_lock(singleton.plan,apply_plan)
        before=ddl.rows(self.a,'SELECT * FROM idpag_sequence',())
        result=apply_plan(self.a,reviewed)
        self.assertTrue(result['applied'])
        self.assert_identity(result)
        self.assertEqual(result['postflight']['state'],'ALREADY_PRESENT')
        self.assertEqual(ddl.rows(self.a,'SELECT * FROM idpag_sequence',()),before)
        self.assertFalse(apply_plan(self.a,singleton.plan(self.a))['applied'])
        self.assertFalse(ddl.catalog(self.b,'idpag_sequence')['checks'])

    def test_highwater_peer_rejected_then_monotonic_apply_and_replay_preserve_ids(self):
        self.prepare_both([
            'CREATE TABLE inscripcions (ID INT PRIMARY KEY,IDPAG BIGINT) ENGINE=InnoDB',
            'CREATE TABLE respGrups (ID INT PRIMARY KEY,IDPAG BIGINT) ENGINE=InnoDB',
            singleton.canonical_create(),
            'INSERT INTO inscripcions VALUES (1,70),(2,70)',
            'INSERT INTO respGrups VALUES (1,99)',
            'INSERT INTO idpag_sequence VALUES (1,10)'])
        apply_plan=lambda db,reviewed:highwater.apply(db,reviewed,writers_quiesced=True)
        reviewed=self.reject_peer_before_lock(highwater.plan,apply_plan)
        before=ddl.rows(self.a,'SELECT * FROM inscripcions ORDER BY ID',())
        self.sql(self.a,'SELECT LAST_INSERT_ID(123)')
        result=apply_plan(self.a,reviewed)
        self.assertTrue(result['updated'])
        self.assert_identity(result)
        self.assertEqual(result['postflight']['sequence_current'],99)
        self.assertEqual(ddl.rows(self.a,'SELECT LAST_INSERT_ID() AS value',()),[{'value':123}])
        self.assertEqual(ddl.rows(self.a,'SELECT * FROM inscripcions ORDER BY ID',()),before)
        self.assertFalse(apply_plan(self.a,highwater.plan(self.a))['updated'])
        self.assertEqual(ddl.rows(self.b,'SELECT LAST_IDPAG FROM idpag_sequence WHERE ID=1',()),
                         [{'LAST_IDPAG':10}])


if __name__=='__main__':
    unittest.main()

