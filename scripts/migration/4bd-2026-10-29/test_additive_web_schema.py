#!/usr/bin/env python3
"""Pure and opt-in real MySQL tests for structural replay; synthetic fixtures only."""
import copy
import os
from pathlib import Path
import sys
import unittest
import uuid
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parent))
import additive_schema_runner as d

BASELINE="""CREATE TABLE inscripcions (ID INT PRIMARY KEY,DNI VARCHAR(10) NOT NULL,ENTITAT INT,IDPAG BIGINT) ENGINE=InnoDB;
CREATE TABLE descomptes (ID INT PRIMARY KEY,ID_PREU INT,TIPUS INT) ENGINE=InnoDB;
CREATE TABLE descomptes_grup (ID INT PRIMARY KEY,ID_PREU INT,NUM_ALUMN_MIN INT,NUM_ALUMN_MAX INT,DATAI DATE,DATAF DATE) ENGINE=InnoDB;
CREATE TABLE web_sif_integration_outbox (ID INT PRIMARY KEY) ENGINE=InnoDB;"""

class Pure(unittest.TestCase):
    def test_all_canonical_sources_pinned(self):
        c=d.load_contract();self.assertEqual(len(c['operations']),34)
        self.assertEqual(sum(x['kind']=='TRIGGER' for x in c['operations']),8)
    def test_sql_tokenizer_preserves_trigger_body_and_quoted_semicolon(self):
        sql="DELIMITER $$\nCREATE TRIGGER t BEFORE UPDATE ON a FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='a; b'; END$$\nDELIMITER ;\nSELECT 'x; y';"
        result=d.statements(sql)
        self.assertEqual(len(result),2);self.assertIn("'a; b'; END",result[0])
        for forbidden in ('DROP TABLE a;','TRUNCATE a;','USE web_dev;'):
            with self.assertRaises(d.Stop):d.statements(forbidden)
    def test_same_name_wrong_definition_is_review(self):
        op=d.load_contract()['operations'][0];actual=copy.deepcopy(op['expected'])
        actual['columns'][0]['COLUMN_TYPE']='varchar(1)'
        self.assertEqual(d.state(op,actual),'REVIEW')
    def test_equivalent_index_alias_is_review_without_adding_a_duplicate(self):
        op=next(x for x in d.load_contract()['operations'] if x['id']=='alter:uc091_group_tier_lookup')
        actual={'table':{'ENGINE':'InnoDB','TABLE_COLLATION':'utf8mb4_0900_ai_ci'},
                'columns':[],'checks':[],'indexes':copy.deepcopy(op['expected']['indexes'])}
        for item in actual['indexes']:item['INDEX_NAME']='existing_equivalent_index'
        self.assertEqual(d.state(op,actual),'REVIEW')
    def test_constraint_names_are_schema_scoped_but_index_names_are_not(self):
        op=d.load_contract()['operations'][0]
        name=op['expected']['checks'][0]['CONSTRAINT_NAME']
        owners={('CHECK',name.upper().casefold()):'another_table'}
        self.assertEqual(len(d.constraint_collisions(op,owners)),1)
        self.assertEqual(d.constraint_collisions(op,{('CHECK',name.casefold()):op['table']}),[])

    def test_partial_alter_is_review(self):
        op=next(x for x in d.load_contract()['operations'] if x['id']=='alter:2026_10_16_usoc_financing_discount_tariff.sql')
        actual={'table':{'ENGINE':'InnoDB','TABLE_COLLATION':'utf8mb4_0900_ai_ci'},'columns':[op['expected']['columns'][0]],'indexes':[],'checks':[]}
        self.assertEqual(d.state(op,actual),'REVIEW')

@unittest.skipUnless(os.getenv('PRISMA_MIGRATION_DB_SOCKET'),'local isolated MySQL socket required')
class RealMySQL(unittest.TestCase):
    def setUp(self):
        self.schema='migration_lab_ddl_'+uuid.uuid4().hex
        import pymysql
        server=pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'],user='root',autocommit=True)
        with server.cursor() as cur:cur.execute('CREATE DATABASE '+d.ident(self.schema)+' CHARACTER SET utf8mb4')
        server.close();self.db=d.connection(self.schema);self.addCleanup(self.db.close)
        for stmt in d.statements(BASELINE):
            with self.db.cursor() as cur:cur.execute(stmt)
        self.contract=d.load_contract()
    def test_apply_replay_and_identity_preservation(self):
        with self.db.cursor() as cur:cur.execute("INSERT INTO inscripcions VALUES (1,'SYNTHETIC',0,7001),(2,'TEST',0,7001)")
        preview=d.plan(self.db,self.contract)
        self.assertFalse(preview['review_required'])
        with patch.dict(os.environ,{'PRISMA_MIGRATION_DBA_APPROVED':'YES'}):
            result=d.apply(self.db,self.contract,preview)
        self.assertEqual(result['applied'],34)
        replay=d.plan(self.db,self.contract)
        self.assertTrue(all(x['state']=='ALREADY_PRESENT' for x in replay['operations']))
        self.assertEqual(d.apply(self.db,self.contract,replay)['applied'],0)
        self.assertEqual(d.rows(self.db,'SELECT COUNT(*) AS n,MIN(IDPAG) AS p,MAX(IDPAG) AS q FROM inscripcions',()),
                         [{'n':2,'p':7001,'q':7001}])
    def test_existing_table_collation_and_wider_dni_are_preserved(self):
        with self.db.cursor() as cur:
            cur.execute('ALTER TABLE descomptes DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')
            cur.execute('ALTER TABLE inscripcions DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')
            cur.execute('ALTER TABLE inscripcions MODIFY DNI VARCHAR(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL')
        with patch.dict(os.environ,{'PRISMA_MIGRATION_DBA_APPROVED':'YES'}):
            result=d.apply(self.db,self.contract,d.plan(self.db,self.contract))
        self.assertEqual(result['applied'],34)
        columns=d.column_map(d.catalog(self.db,'inscripcions'))
        self.assertEqual((columns['DNI']['COLUMN_TYPE'],columns['DNI']['COLLATION_NAME']),('varchar(80)','utf8mb4_bin'))
        self.assertEqual(columns['USOC_PAYMENT_MODEL']['COLLATION_NAME'],'utf8mb4_unicode_ci')

    def test_reference_contract_is_reproducible_from_canonical_sources(self):
        import build_web_schema_contract as builder
        import pymysql
        schema='migration_lab_ref_'+uuid.uuid4().hex
        server=pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'],user='root',autocommit=True)
        with server.cursor() as cur:cur.execute('CREATE DATABASE '+d.ident(schema)+' CHARACTER SET utf8mb4')
        server.close();reference=d.connection(schema)
        try:self.assertEqual(builder.build(reference),self.contract)
        finally:reference.close()

    def test_divergent_table_blocks_before_any_other_ddl(self):
        with self.db.cursor() as cur:cur.execute('CREATE TABLE group_enrollment_attempts (ID INT PRIMARY KEY) ENGINE=InnoDB')
        preview=d.plan(self.db,self.contract)
        self.assertTrue(preview['review_required'])
        with self.assertRaisesRegex(d.Stop,'DIVERGENT_OR_PARTIAL_SCHEMA'):d.apply(self.db,self.contract,preview)
        self.assertIsNone(d.catalog(self.db,'course_enrollment_pricing_snapshot'))
    def test_equivalent_uc091_index_blocks_before_any_create(self):
        with self.db.cursor() as cur:
            cur.execute('ALTER TABLE descomptes_grup ADD INDEX prior_equivalent (ID_PREU,NUM_ALUMN_MIN,NUM_ALUMN_MAX,DATAI,DATAF)')
        preview=d.plan(self.db,self.contract)
        item=next(x for x in preview['operations'] if x['id']=='alter:uc091_group_tier_lookup')
        self.assertEqual(item['state'],'REVIEW')
        with self.assertRaisesRegex(d.Stop,'DIVERGENT_OR_PARTIAL_SCHEMA'):d.apply(self.db,self.contract,preview)
        self.assertIsNone(d.catalog(self.db,'course_enrollment_pricing_snapshot'))
    def test_check_name_collision_in_unrelated_table_blocks_before_any_create(self):
        later=next(x for x in self.contract['operations'] if x['table']=='usoc_affiliate_enrollment_price_snapshot' and x['kind']=='CREATE')
        name=later['expected']['checks'][0]['CONSTRAINT_NAME']
        with self.db.cursor() as cur:
            cur.execute('CREATE TABLE other_existing_table (VALUE_COL INT,CONSTRAINT '+d.ident(name)+' CHECK (VALUE_COL>=0)) ENGINE=InnoDB')
        preview=d.plan(self.db,self.contract)
        item=next(x for x in preview['operations'] if x['id']==later['id'])
        self.assertEqual(item['state'],'REVIEW')
        self.assertEqual(item['constraint_collisions'][0]['existing_table'],'other_existing_table')
        with self.assertRaisesRegex(d.Stop,'DIVERGENT_OR_PARTIAL_SCHEMA'):d.apply(self.db,self.contract,preview)
        self.assertIsNone(d.catalog(self.db,'course_enrollment_pricing_snapshot'))

    def test_foreign_key_name_collision_in_unrelated_table_blocks_before_any_create(self):
        later=next(x for x in self.contract['operations'] if x.get('expected',{}).get('foreign_keys'))
        name=later['expected']['foreign_keys'][0]['CONSTRAINT_NAME']
        with self.db.cursor() as cur:
            cur.execute('CREATE TABLE other_fk_parent (ID INT PRIMARY KEY) ENGINE=InnoDB')
            cur.execute('CREATE TABLE other_fk_child (REF_ID INT,CONSTRAINT '+d.ident(name)+' FOREIGN KEY (REF_ID) REFERENCES other_fk_parent(ID)) ENGINE=InnoDB')
        preview=d.plan(self.db,self.contract)
        item=next(x for x in preview['operations'] if x['id']==later['id'])
        self.assertEqual(item['state'],'REVIEW')
        self.assertEqual(item['constraint_collisions'][0]['existing_table'],'other_fk_child')
        with self.assertRaisesRegex(d.Stop,'DIVERGENT_OR_PARTIAL_SCHEMA'):d.apply(self.db,self.contract,preview)
        self.assertIsNone(d.catalog(self.db,'course_enrollment_pricing_snapshot'))

    def test_reviewed_plan_drift_is_rejected(self):
        preview=d.plan(self.db,self.contract)
        with self.db.cursor() as cur:cur.execute('ALTER TABLE descomptes ADD COLUMN unrelated INT NULL')
        with self.assertRaisesRegex(d.Stop,'REVIEWED_PLAN_CHANGED'):d.apply(self.db,self.contract,preview)
        self.assertIsNone(d.catalog(self.db,'course_enrollment_pricing_snapshot'))
    def test_resume_after_partial_completed_operations(self):
        op=self.contract['operations'][0]
        with self.db.cursor() as cur:cur.execute(d.source_sql(op)[0])
        preview=d.plan(self.db,self.contract)
        with patch.dict(os.environ,{'PRISMA_MIGRATION_DBA_APPROVED':'YES'}):result=d.apply(self.db,self.contract,preview)
        self.assertEqual((result['applied'],result['already_present']),(33,1))

if __name__=='__main__':unittest.main()
