#!/usr/bin/env python3
"""Guarded singleton CHECK repair, using synthetic local-only counter rows."""
import copy
import os
from pathlib import Path
import sys
import unittest
import uuid
sys.path.insert(0,str(Path(__file__).resolve().parent))
import additive_schema_runner as ddl
import prepare_idpag_sequence_schema as guard

BASELINE='CREATE TABLE idpag_sequence (ID TINYINT UNSIGNED NOT NULL PRIMARY KEY,LAST_IDPAG BIGINT UNSIGNED NOT NULL) ENGINE=InnoDB'

class Pure(unittest.TestCase):
    def test_canonical_alter_is_pinned_and_only_adds_check(self):
        self.assertEqual(guard.canonical_alter().count('ALTER TABLE'),1)
    def test_missing_counter_needs_separate_canonical_ddl(self):
        self.assertEqual(guard.schema_issues(None,[]),['IDPAG_SEQUENCE_MISSING_APPLY_CANONICAL_DDL_SEPARATELY'])

@unittest.skipUnless(os.getenv('PRISMA_MIGRATION_DB_SOCKET'),'local isolated MySQL socket required')
class RealMySQL(unittest.TestCase):
    def setUp(self):
        import pymysql
        self.schema='migration_lab_idpag_schema_'+uuid.uuid4().hex
        server=pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'],user='root',autocommit=True)
        with server.cursor() as cur:cur.execute('CREATE DATABASE '+ddl.ident(self.schema)+' CHARACTER SET utf8mb4')
        server.close();self.db=ddl.connection(self.schema);self.addCleanup(self.db.close)
        self.execute(BASELINE)
    def execute(self,query):
        with self.db.cursor() as cur:cur.execute(query)
    def test_apply_preserves_existing_counter_and_replay_is_noop(self):
        self.execute('INSERT INTO idpag_sequence VALUES (1,7001)')
        before=ddl.rows(self.db,'SELECT * FROM idpag_sequence',())
        self.assertEqual(guard.plan(self.db)['state'],'PENDING')
        result=guard.apply(self.db,guard.plan(self.db),writers_quiesced=True)
        self.assertTrue(result['applied']);self.assertEqual(result['postflight']['state'],'ALREADY_PRESENT')
        self.assertEqual(ddl.rows(self.db,'SELECT * FROM idpag_sequence',()),before)
        self.assertFalse(guard.apply(self.db,guard.plan(self.db),writers_quiesced=True)['applied'])
        with self.assertRaises(Exception):self.execute('INSERT INTO idpag_sequence VALUES (2,9000)')
    def test_empty_counter_is_not_initialized(self):
        result=guard.apply(self.db,guard.plan(self.db),writers_quiesced=True)
        self.assertTrue(result['applied']);self.assertEqual(result['postflight']['row_count'],0)
    def test_non_singleton_blocks_without_modifying_rows(self):
        self.execute('INSERT INTO idpag_sequence VALUES (1,7001),(2,8001)')
        preview=guard.plan(self.db)
        self.assertIn('IDPAG_SEQUENCE_NOT_SINGLETON',preview['review_codes'])
        with self.assertRaisesRegex(guard.Stop,'IDPAG_SCHEMA_REVIEW_REQUIRED'):
            guard.apply(self.db,preview,writers_quiesced=True)
        self.assertEqual(len(ddl.rows(self.db,'SELECT * FROM idpag_sequence',())),2)
        self.assertFalse(ddl.catalog(self.db,'idpag_sequence')['checks'])
    def test_writers_must_be_quiesced_and_counter_drift_blocks(self):
        self.execute('INSERT INTO idpag_sequence VALUES (1,7001)');preview=guard.plan(self.db)
        with self.assertRaisesRegex(guard.Stop,'ALL_IDPAG_WRITERS_MUST_BE_QUIESCED'):
            guard.apply(self.db,preview)
        self.execute('UPDATE idpag_sequence SET LAST_IDPAG=7002 WHERE ID=1')
        with self.assertRaisesRegex(guard.Stop,'IDPAG_SCHEMA_REVIEWED_PLAN_CHANGED'):
            guard.apply(self.db,preview,writers_quiesced=True)
        self.assertFalse(ddl.catalog(self.db,'idpag_sequence')['checks'])
    def test_divergent_columns_and_check_are_review(self):
        self.execute('ALTER TABLE idpag_sequence ALTER COLUMN LAST_IDPAG SET DEFAULT 0')
        self.assertIn('IDPAG_SEQUENCE_COLUMN_DIFF',guard.plan(self.db)['review_codes'])
        physical=copy.deepcopy(ddl.catalog(self.db,'idpag_sequence'))
        physical['columns'][1]['COLUMN_DEFAULT']=None
        physical['checks']=[{'CONSTRAINT_NAME':guard.CHECK_NAME,'CHECK_CLAUSE':'(ID >= 1)','ENFORCED':'YES'}]
        self.assertIn('IDPAG_SEQUENCE_CHECK_DIFF',guard.schema_issues(physical,[]))
    def test_alias_index_check_name_collision_and_trigger_block(self):
        self.execute('CREATE TABLE other_table (ID INT,CONSTRAINT chk_idpag_sequence_singleton CHECK (ID=1)) ENGINE=InnoDB')
        self.assertIn('IDPAG_SEQUENCE_CHECK_NAME_COLLISION',guard.plan(self.db)['review_codes'])
        physical=copy.deepcopy(ddl.catalog(self.db,'idpag_sequence'))
        physical['indexes'].append({**physical['indexes'][0],'INDEX_NAME':'alias_idx'})
        self.assertIn('IDPAG_SEQUENCE_INDEX_DIFF',guard.schema_issues(physical,[]))
        self.assertIn('IDPAG_SEQUENCE_UNREVIEWED_TRIGGERS',guard.schema_issues(ddl.catalog(self.db,'idpag_sequence'),[{'TRIGGER_NAME':'unknown'}]))
    def test_active_transaction_is_rejected(self):
        self.execute('START TRANSACTION')
        with self.assertRaisesRegex(guard.Stop,'IDPAG_REQUIRES_DEDICATED_AUTOCOMMIT_SESSION'):
            guard.apply(self.db,guard.plan(self.db),writers_quiesced=True)
        self.db.rollback()

if __name__=='__main__':unittest.main()
