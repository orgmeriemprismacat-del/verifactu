#!/usr/bin/env python3
"""Pure contracts and opt-in native MySQL UC118 structural preservation tests."""
import copy
import os
from pathlib import Path
import sys
import unittest
import uuid
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parent))
import additive_schema_runner as ddl
import test_mysql_server_identity as native


def operation():
    return next(op for op in ddl.load_contract()['operations'] if op['id']=='alter:uc118_group_contact_document')


def fixture(width=10,ready=False):
    value={'table':{'ENGINE':'InnoDB','TABLE_COLLATION':'latin1_swedish_ci','CREATE_OPTIONS':''},
        'columns':[{'COLUMN_NAME':'ID','COLUMN_TYPE':'int','IS_NULLABLE':'NO','COLUMN_DEFAULT':None,
            'EXTRA':'','CHARACTER_SET_NAME':None,'COLLATION_NAME':None,'GENERATION_EXPRESSION':''},
            {'COLUMN_NAME':'DNI','COLUMN_TYPE':'varchar('+str(width)+')','IS_NULLABLE':'NO',
            'COLUMN_DEFAULT':'TEST','EXTRA':'','CHARACTER_SET_NAME':'latin1',
            'COLLATION_NAME':'latin1_bin','GENERATION_EXPRESSION':''}],
        'indexes':[],'foreign_keys':[],'checks':[],
        'uc118_dni_comment':"kept 'comment'",'uc118_dni_foreign_keys':[]}
    if ready:value['columns']+=copy.deepcopy(operation()['expected']['columns'])
    return value


class Pure(unittest.TestCase):
    def test_one_atomic_canonical_alter_no_wrapper_or_historical_backfill(self):
        op=operation();self.assertEqual(len(ddl.load_contract()['operations']),36)
        self.assertTrue(op['requires_dba_review']);self.assertFalse(op['historical_data_write_allowed'])
        source=ddl.source_sql(op);self.assertEqual(len(source),2)
        self.assertTrue(all(statement.startswith('SELECT ')for statement in source))
        for term in ('GREATEST(30,@uc118_contact_dni_length)','QUOTE(@uc118_contact_dni_default)',
                     'QUOTE(@uc118_contact_dni_comment)'):
            self.assertIn(term,source[1])
        self.assertNotIn('DATABASE() IN',source[1]);self.assertNotIn('EXECUTE uc118',source[1])

    def test_source_scope_and_safety_flags_are_pinned(self):
        for key,value in (('source_sha256','0'*64),('table','other_table'),('id','alter:other'),
                ('kind','CREATE'),('dni_guard',False),('requires_dba_review',False),
                ('historical_data_write_allowed',True)):
            with self.subTest(key=key):
                op=operation();op[key]=value
                with self.assertRaises(ddl.Stop):ddl.source_sql(op)

    def test_pending_ready_and_wider_dni_without_narrowing(self):
        for width in (10,30,80):self.assertEqual(ddl.state(operation(),fixture(width)),'PENDING')
        for width in (30,80):self.assertEqual(ddl.state(operation(),fixture(width,True)),'ALREADY_PRESENT')
        self.assertEqual(ddl.state(operation(),fixture(29,True)),'REVIEW')

    def test_partial_or_unknown_shape_requires_review(self):
        actual=fixture();actual['columns'].append(copy.deepcopy(operation()['expected']['columns'][0]))
        self.assertEqual(ddl.state(operation(),actual),'REVIEW')
        for key,value in (('COLUMN_TYPE','char(10)'),('IS_NULLABLE','YES'),('EXTRA','INVISIBLE'),
                ('GENERATION_EXPRESSION','computed'),('COLLATION_NAME','invalid-name')):
            with self.subTest(key=key):
                actual=fixture();actual['columns'][1][key]=value
                self.assertEqual(ddl.state(operation(),actual),'REVIEW')
        for key in ('uc118_dni_comment','uc118_dni_foreign_keys'):
            actual=fixture();actual.pop(key);self.assertEqual(ddl.state(operation(),actual),'REVIEW')
        actual=fixture();actual['table']['ENGINE']='MyISAM'
        self.assertEqual(ddl.state(operation(),actual),'REVIEW')

    def test_dni_foreign_key_is_review_until_structure_already_ready(self):
        actual=fixture();actual['uc118_dni_foreign_keys']=[{'CONSTRAINT_NAME':'existing_fk'}]
        self.assertEqual(ddl.state(operation(),actual),'REVIEW')
        actual=fixture(80,True);actual['uc118_dni_foreign_keys']=[{'CONSTRAINT_NAME':'existing_fk'}]
        self.assertEqual(ddl.state(operation(),actual),'ALREADY_PRESENT')

    def test_readback_preserves_all_untouched_attributes(self):
        before=fixture();after=fixture(30,True)
        self.assertTrue(ddl.group_contact_preserved(operation(),before,after))
        self.assertTrue(ddl.group_contact_preserved(operation(),fixture(80),fixture(80,True)))
        for change in ('default','comment','collation','extra_column','index','foreign_key','narrow'):
            bad=copy.deepcopy(after)
            if change=='default':bad['columns'][1]['COLUMN_DEFAULT']=None
            elif change=='comment':bad['uc118_dni_comment']='changed'
            elif change=='collation':bad['columns'][1]['COLLATION_NAME']='latin1_swedish_ci'
            elif change=='extra_column':bad['columns'].append(dict(bad['columns'][0],COLUMN_NAME='UNREVIEWED'))
            elif change=='index':bad['indexes']=[{'INDEX_NAME':'unreviewed'}]
            elif change=='foreign_key':bad['foreign_keys']=[{'CONSTRAINT_NAME':'unreviewed'}]
            elif change=='narrow':bad['columns'][1]['COLUMN_TYPE']='varchar(29)'
            with self.subTest(change=change):self.assertFalse(ddl.group_contact_preserved(operation(),before,bad))

    def test_execution_uses_canonical_expression_and_detects_metadata_drift(self):
        statement='ALTER TABLE `respGrups` MODIFY COLUMN `DNI` VARCHAR(30) NOT NULL';actual=fixture()
        results=[[{'sql_mode':'STRICT_ALL_TABLES'}],[],[{'prisma_group_contact_ddl':statement}]]
        with patch.object(ddl,'rows',side_effect=results),patch.object(ddl,'physical',return_value=actual):
            self.assertEqual(ddl.execution_sql(None,operation(),actual),[statement])
        with patch.object(ddl,'rows',side_effect=results),patch.object(ddl,'physical',return_value=fixture(80)):
            with self.assertRaisesRegex(ddl.Stop,'METADATA_CHANGED'):ddl.execution_sql(None,operation(),actual)

    def test_unsafe_sql_mode_or_unqualified_state_never_evaluates_expression(self):
        with patch.object(ddl,'rows',return_value=[{'sql_mode':'NO_BACKSLASH_ESCAPES'}]) as calls:
            with self.assertRaisesRegex(ddl.Stop,'SQL_MODE_REQUIRES_REVIEW'):
                ddl.execution_sql(None,operation(),fixture())
            self.assertEqual(calls.call_count,1)
        with patch.object(ddl,'rows') as calls:
            with self.assertRaisesRegex(ddl.Stop,'QUALIFIED_PENDING_STATE'):
                ddl.execution_sql(None,operation(),fixture(80,True))
            calls.assert_not_called()


@unittest.skipUnless(os.getenv(native.SOCKET_A) and os.getenv(native.SOCKET_B),
                     'two private isolated MySQL sockets required')
class RealMySQL(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        import pymysql
        cls.pymysql=pymysql
        cls.sockets=[native.private_socket(os.environ[k])for k in (native.SOCKET_A,native.SOCKET_B)]
        identities=[]
        for socket in cls.sockets:
            db=cls.connect(socket)
            try:
                row=ddl.rows(db,'SELECT VERSION() AS version,@@server_uuid AS server_uuid,@@skip_networking AS skip_networking',())[0]
                if row['version'].split('-')[0]!='8.0.40' or row['skip_networking']!=1:
                    raise AssertionError('ISOLATED_MYSQL_8_0_40_REQUIRED')
                identities.append(row['server_uuid'])
            finally:db.close()
        if identities[0]==identities[1]:raise AssertionError('DISTINCT_NATIVE_SERVERS_REQUIRED')

    @classmethod
    def connect(cls,socket,schema=None):
        return cls.pymysql.connect(unix_socket=socket,user='root',database=schema,charset='utf8mb4',
                                  autocommit=True,cursorclass=cls.pymysql.cursors.DictCursor)

    def setUp(self):
        self.schema='migration_lab_uc118_'+uuid.uuid4().hex;server=self.connect(self.sockets[0])
        try:
            with server.cursor()as cur:cur.execute('CREATE DATABASE '+ddl.ident(self.schema)+' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
        finally:server.close()
        self.db=self.connect(self.sockets[0],self.schema);self.addCleanup(self.db.close)
        self.contract={**ddl.load_contract(),'operations':[operation()]}

    def create_contacts(self,width=10):
        with self.db.cursor()as cur:
            cur.execute('CREATE TABLE owner_reference (IDPAG BIGINT PRIMARY KEY) ENGINE=InnoDB')
            cur.execute('INSERT INTO owner_reference VALUES (7001)')
            cur.execute('CREATE TABLE respGrups (ID INT PRIMARY KEY,DNI VARCHAR('+str(width)+') CHARACTER SET latin1 COLLATE latin1_bin NOT NULL DEFAULT %s COMMENT %s,IDPAG BIGINT NOT NULL,OPAQUE VARBINARY(16),UNIQUE KEY uq_dni(DNI),KEY ix_idpag(IDPAG),CONSTRAINT fk_group_payment_key FOREIGN KEY(IDPAG) REFERENCES owner_reference(IDPAG),CONSTRAINT ck_group_positive CHECK(ID>0)) ENGINE=InnoDB',("D'EF","kept 'comment' \\ tail"))
            cur.execute('INSERT INTO respGrups VALUES (%s,%s,%s,%s),(%s,%s,%s,%s)',(1,'TEST-A',7001,b'\x00\xff',2,'TEST-B',7001,b'\x01'))
        return ddl.rows(self.db,'SELECT * FROM respGrups ORDER BY ID',())

    def apply(self,preview=None,db=None):
        db=db or self.db;preview=preview or ddl.plan(db,self.contract)
        with patch.dict(os.environ,{'PRISMA_MIGRATION_DBA_APPROVED':'YES'}):return ddl.apply(db,self.contract,preview)

    def test_populated_alter_preserves_rows_attributes_keys_and_null_history(self):
        original=self.create_contacts();before=ddl.physical(self.db,operation())
        result=self.apply();self.assertEqual(result['applied'],1)
        after=ddl.physical(self.db,operation());self.assertTrue(ddl.group_contact_preserved(operation(),before,after))
        self.assertEqual(ddl.column_map(after)['DNI']['COLUMN_TYPE'],'varchar(30)')
        stored=ddl.rows(self.db,'SELECT * FROM respGrups ORDER BY ID',())
        for old,new in zip(original,stored):
            self.assertEqual({k:new[k]for k in old},old)
            self.assertIsNone(new['TIPUS_DOCUMENT']);self.assertIsNone(new['PAIS_EMISSOR_DOCUMENT'])
        self.assertEqual(self.apply()['applied'],0)
        self.assertEqual(ddl.rows(self.db,'SELECT * FROM respGrups ORDER BY ID',()),stored)

    def test_existing_wider_dni_and_incoming_other_key_relationship_are_preserved(self):
        self.create_contacts(80)
        with self.db.cursor()as cur:
            cur.execute('CREATE TABLE child_reference (ID INT PRIMARY KEY,CONTACT_ID INT,CONSTRAINT fk_contact_id FOREIGN KEY(CONTACT_ID) REFERENCES respGrups(ID)) ENGINE=InnoDB')
            cur.execute('INSERT INTO child_reference VALUES (1,1)')
        before=ddl.catalog(self.db,'child_reference');self.assertEqual(self.apply()['applied'],1)
        self.assertEqual(ddl.column_map(ddl.catalog(self.db,'respGrups'))['DNI']['COLUMN_TYPE'],'varchar(80)')
        self.assertEqual(ddl.catalog(self.db,'child_reference'),before)
        self.assertEqual(ddl.rows(self.db,'SELECT * FROM child_reference',()),[{'ID':1,'CONTACT_ID':1}])

    def test_partial_columns_block_before_ddl(self):
        self.create_contacts()
        with self.db.cursor()as cur:cur.execute('ALTER TABLE respGrups ADD COLUMN TIPUS_DOCUMENT VARCHAR(24) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER DNI')
        before=ddl.physical(self.db,operation());preview=ddl.plan(self.db,self.contract)
        self.assertTrue(preview['review_required'])
        with self.assertRaisesRegex(ddl.Stop,'DIVERGENT_OR_PARTIAL_SCHEMA'):self.apply(preview)
        self.assertEqual(ddl.physical(self.db,operation()),before)

    def test_dni_foreign_key_blocks_without_removing_relationship(self):
        self.create_contacts()
        with self.db.cursor()as cur:
            cur.execute('CREATE TABLE child_document (ID INT PRIMARY KEY,DNI VARCHAR(10) CHARACTER SET latin1 COLLATE latin1_bin,CONSTRAINT fk_contact_dni FOREIGN KEY(DNI) REFERENCES respGrups(DNI)) ENGINE=InnoDB')
            cur.execute("INSERT INTO child_document VALUES (1,'TEST-A')")
        before=ddl.physical(self.db,operation());child=ddl.catalog(self.db,'child_document');preview=ddl.plan(self.db,self.contract)
        self.assertTrue(preview['review_required'])
        with self.assertRaisesRegex(ddl.Stop,'DIVERGENT_OR_PARTIAL_SCHEMA'):self.apply(preview)
        self.assertEqual(ddl.physical(self.db,operation()),before);self.assertEqual(ddl.catalog(self.db,'child_document'),child)

    def test_comment_drift_invalidates_plan(self):
        self.create_contacts();preview=ddl.plan(self.db,self.contract)
        with self.db.cursor()as cur:cur.execute('ALTER TABLE respGrups MODIFY COLUMN DNI VARCHAR(10) CHARACTER SET latin1 COLLATE latin1_bin NOT NULL DEFAULT %s COMMENT %s',("D'EF",'changed comment'))
        with self.assertRaisesRegex(ddl.Stop,'REVIEWED_PLAN_CHANGED'):self.apply(preview)
        self.assertNotIn('TIPUS_DOCUMENT',ddl.column_map(ddl.catalog(self.db,'respGrups')))

    def test_no_backslash_sql_mode_and_DBA_gate_refuse_changes(self):
        before=self.create_contacts();preview=ddl.plan(self.db,self.contract)
        with patch.dict(os.environ,{'PRISMA_MIGRATION_DBA_APPROVED':'NO'}):
            with self.assertRaisesRegex(ddl.Stop,'DBA_REVIEW_REQUIRED'):ddl.apply(self.db,self.contract,preview)
        with self.db.cursor()as cur:cur.execute("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_BACKSLASH_ESCAPES'")
        preview=ddl.plan(self.db,self.contract);self.assertTrue(preview['review_required'])
        with self.assertRaisesRegex(ddl.Stop,'DIVERGENT_OR_PARTIAL_SCHEMA'):self.apply(preview)
        self.assertEqual(ddl.rows(self.db,'SELECT * FROM respGrups ORDER BY ID',()),before)

    def test_wrong_server_rejected_before_lock_or_ddl(self):
        self.create_contacts();preview=ddl.plan(self.db,self.contract);server=self.connect(self.sockets[1])
        try:
            with server.cursor()as cur:cur.execute('CREATE DATABASE '+ddl.ident(self.schema)+' CHARACTER SET utf8mb4')
        finally:server.close()
        peer=self.connect(self.sockets[1],self.schema);self.addCleanup(peer.close);traced=native.TraceConnection(peer)
        with self.assertRaisesRegex(ddl.Stop,'REVIEWED_TARGET_SERVER_IDENTITY_CHANGED'):self.apply(preview,traced)
        self.assertEqual(traced.queries,[native.IDENTITY_QUERY])


if __name__=='__main__':unittest.main()
