#!/usr/bin/env python3
"""Transactional-engine preservation/review behavior, in isolated MySQL only."""
import os
from pathlib import Path
import sys
import unittest
import uuid
sys.path.insert(0,str(Path(__file__).resolve().parent))
import additive_schema_runner as ddl
import prepare_gestio_estat_engine as guard

BASELINE='''CREATE TABLE estat (
 ID int NOT NULL AUTO_INCREMENT PRIMARY KEY,
 DNI varchar(20) NOT NULL,
 SITUACIO varchar(400) NOT NULL,
 DATA date NOT NULL,
 observacions text NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci'''

class Pure(unittest.TestCase):
    def test_only_the_pinned_engine_alter_is_allowed(self):
        self.assertEqual(guard.canonical_alter(),'ALTER TABLE estat ENGINE=InnoDB')
    def test_missing_table_is_review(self):
        self.assertEqual(guard.schema_issues(None,[],[]),['ESTAT_TABLE_MISSING_REVIEW_REQUIRED'])

@unittest.skipUnless(os.getenv('PRISMA_MIGRATION_DB_SOCKET'),'local isolated MySQL socket required')
class MySQL(unittest.TestCase):
    def setUp(self):
        import pymysql
        self.schema='migration_lab_gestio_engine_'+uuid.uuid4().hex
        server=pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'],user='root',autocommit=True)
        with server.cursor() as c:c.execute('CREATE DATABASE '+ddl.ident(self.schema)+' CHARACTER SET utf8mb4')
        server.close();self.db=guard.connection(self.schema);self.addCleanup(self.db.close)
        self.sql(BASELINE)
    def sql(self,q):
        with self.db.cursor() as c:c.execute(q)
    def test_preserves_widened_columns_all_values_counter_and_replay(self):
        self.sql("INSERT INTO estat VALUES (3,'DOC-SYNTHETIC-20','synthetic','2026-10-29','test note'),(5,'DOC-TWO','active','2026-10-28',NULL)")
        self.sql('ALTER TABLE estat AUTO_INCREMENT=1000')
        before=ddl.catalog(self.db,'estat');proof=guard.row_proof(self.db);extras=guard.extra_metadata(self.db)
        preview=guard.plan(self.db);self.assertEqual(preview['state'],'PENDING')
        result=guard.apply(self.db,preview,writers_quiesced=True)
        self.assertTrue(result['applied']);self.assertEqual(result['postflight']['state'],'ALREADY_PRESENT')
        before['table']['ENGINE']='InnoDB';self.assertEqual(ddl.catalog(self.db,'estat'),before)
        self.assertEqual(guard.row_proof(self.db),proof);self.assertEqual(guard.extra_metadata(self.db),extras)
        self.assertFalse(guard.apply(self.db,guard.plan(self.db),writers_quiesced=True)['applied'])
    def test_zero_date_policy_preserves_originals(self):
        self.sql("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO'")
        self.sql("INSERT INTO estat VALUES (7,'SYNTHETIC','history','0000-00-00',NULL)")
        self.assertEqual(guard.plan(self.db)['state'],'REVIEW')
        proof=guard.row_proof(self.db)
        self.sql("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE'")
        result=guard.apply(self.db,guard.plan(self.db,'preserve-legacy'),writers_quiesced=True)
        self.assertTrue(result['applied']);self.assertEqual(guard.row_proof(self.db),proof)
    def test_physical_schema_drift_blocks_before_alter(self):
        self.sql('ALTER TABLE estat MODIFY DNI varchar(21) NOT NULL')
        preview=guard.plan(self.db)
        self.assertIn('ESTAT_PHYSICAL_SCHEMA_DIFF',preview['review_codes'])
        with self.assertRaisesRegex(guard.Stop,'ESTAT_SCHEMA_OR_DATA_REVIEW_REQUIRED'):
            guard.apply(self.db,preview,writers_quiesced=True)
        self.assertEqual(ddl.catalog(self.db,'estat')['table']['ENGINE'],'MyISAM')
    def test_reviewed_row_or_metadata_drift_blocks(self):
        preview=guard.plan(self.db)
        self.sql("INSERT INTO estat VALUES (9,'SYNTHETIC','test','2026-10-29',NULL)")
        with self.assertRaisesRegex(guard.Stop,'ESTAT_REVIEWED_PLAN_CHANGED'):
            guard.apply(self.db,preview,writers_quiesced=True)
        preview=guard.plan(self.db);self.sql("ALTER TABLE estat COMMENT='newly changed'")
        with self.assertRaisesRegex(guard.Stop,'ESTAT_REVIEWED_PLAN_CHANGED'):
            guard.apply(self.db,preview,writers_quiesced=True)
        self.assertEqual(ddl.catalog(self.db,'estat')['table']['ENGINE'],'MyISAM')
    def test_quiescence_and_autocommit_session_required(self):
        with self.assertRaisesRegex(guard.Stop,'ALL_ESTAT_WRITERS_MUST_BE_QUIESCED'):
            guard.apply(self.db,guard.plan(self.db))
        self.sql('START TRANSACTION')
        with self.assertRaisesRegex(guard.Stop,'ESTAT_REQUIRES_DEDICATED_AUTOCOMMIT_SESSION'):
            guard.apply(self.db,guard.plan(self.db),writers_quiesced=True)
        self.db.rollback()
    def test_held_engine_lock_blocks_before_ddl(self):
        import hashlib
        other=guard.connection(self.schema)
        try:
            lock='prisma:gestio-estat-engine:'+hashlib.sha256(self.schema.encode()).hexdigest()[:24]
            self.assertEqual(ddl.rows(other,'SELECT GET_LOCK(%s,0) AS locked',(lock,))[0]['locked'],1)
            with self.assertRaisesRegex(guard.Stop,'ESTAT_ENGINE_LOCKED'):
                guard.apply(self.db,guard.plan(self.db),writers_quiesced=True)
            self.assertEqual(ddl.catalog(self.db,'estat')['table']['ENGINE'],'MyISAM')
        finally:other.close()
    def test_new_inbound_fk_is_review_even_after_conversion(self):
        guard.apply(self.db,guard.plan(self.db),writers_quiesced=True)
        self.sql('CREATE TABLE estat_link (ID int PRIMARY KEY,STAT_ID int,CONSTRAINT fk_estat_test FOREIGN KEY (STAT_ID) REFERENCES estat(ID)) ENGINE=InnoDB')
        self.assertIn('ESTAT_UNREVIEWED_INBOUND_FOREIGN_KEYS',guard.plan(self.db)['review_codes'])
    def test_unreviewed_trigger_blocks(self):
        self.sql('CREATE TRIGGER estat_guard BEFORE INSERT ON estat FOR EACH ROW SET NEW.ID=NEW.ID')
        self.assertIn('ESTAT_UNREVIEWED_TRIGGERS',guard.plan(self.db)['review_codes'])

if __name__=='__main__':unittest.main()
