#!/usr/bin/env python3
"""Synthetic tests; optional isolated MySQL socket, no DEV/PROD connections."""
import os
from pathlib import Path
import sys
import unittest
import uuid
sys.path.insert(0,str(Path(__file__).resolve().parent))
import additive_schema_runner as d
import reconcile_idpag_highwater as m

class Pure(unittest.TestCase):
    def test_exact_canonical_monotonic_write_never_reserves_id(self):
        sql=m.canonical_insert()
        self.assertIn('GREATEST',sql)
        self.assertNotIn('LAST_INSERT_ID',sql)
        self.assertNotIn('LAST_IDPAG + 1',sql)
    def test_quiescence_required_before_any_database_access(self):
        with self.assertRaisesRegex(m.Stop,'ALL_IDPAG_WRITERS_MUST_BE_QUIESCED'):m.apply(None,{})

@unittest.skipUnless(os.getenv('PRISMA_MIGRATION_DB_SOCKET'),'local isolated MySQL socket required')
class RealMySQL(unittest.TestCase):
    def setUp(self):
        import pymysql
        schema='migration_lab_idpag_'+uuid.uuid4().hex
        server=pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'],user='root',autocommit=True)
        with server.cursor() as cur:cur.execute('CREATE DATABASE '+d.ident(schema)+' CHARACTER SET utf8mb4')
        server.close();self.db=d.connection(schema);self.addCleanup(self.db.close)
        self.schema=schema
        with self.db.cursor() as cur:
            cur.execute('CREATE TABLE inscripcions (ID INT PRIMARY KEY,IDPAG BIGINT) ENGINE=InnoDB')
            cur.execute('CREATE TABLE respGrups (ID INT PRIMARY KEY,IDPAG BIGINT) ENGINE=InnoDB')
            cur.execute('CREATE TABLE idpag_sequence (ID TINYINT UNSIGNED PRIMARY KEY,LAST_IDPAG BIGINT UNSIGNED NOT NULL,CONSTRAINT chk_idpag_sequence_singleton CHECK (ID=1)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4')
            cur.execute('INSERT INTO inscripcions VALUES (1,70),(2,70)')
            cur.execute('INSERT INTO respGrups VALUES (1,99)')
            cur.execute('INSERT INTO idpag_sequence VALUES (1,10)')
    def test_raise_to_group_max_without_reservation_then_replay_noop(self):
        preview=m.plan(self.db);self.assertEqual(preview['state'],'PENDING')
        self.assertEqual(preview['minimum_highwater'],99)
        with self.db.cursor() as cur:cur.execute('SELECT LAST_INSERT_ID(123)')
        result=m.apply(self.db,preview,writers_quiesced=True)
        self.assertTrue(result['updated']);self.assertEqual(result['postflight']['sequence_current'],99)
        self.assertEqual(d.rows(self.db,'SELECT LAST_INSERT_ID() AS value',())[0]['value'],123)
        self.assertEqual(d.rows(self.db,'SELECT COUNT(*) AS n,MAX(IDPAG) AS max_id FROM inscripcions',()),[{'n':2,'max_id':70}])
        self.assertFalse(m.apply(self.db,m.plan(self.db),writers_quiesced=True)['updated'])
    def test_never_regresses_an_existing_higher_sequence(self):
        with self.db.cursor() as cur:cur.execute('UPDATE idpag_sequence SET LAST_IDPAG=200 WHERE ID=1')
        result=m.apply(self.db,m.plan(self.db),writers_quiesced=True)
        self.assertFalse(result['updated']);self.assertEqual(result['postflight']['sequence_current'],200)
    def test_php_allocator_lock_blocks_reconciliation(self):
        blocker=d.connection(self.schema)
        try:
            self.assertEqual(d.rows(blocker,'SELECT GET_LOCK(%s,0) AS locked',(m.ALLOCATOR_LOCK,))[0]['locked'],1)
            with self.assertRaisesRegex(m.Stop,'IDPAG_ALLOCATOR_LOCKED'):m.apply(self.db,m.plan(self.db),writers_quiesced=True)
            self.assertEqual(d.rows(self.db,'SELECT LAST_IDPAG FROM idpag_sequence WHERE ID=1',())[0]['LAST_IDPAG'],10)
        finally:
            d.rows(blocker,'SELECT RELEASE_LOCK(%s)',(m.ALLOCATOR_LOCK,));blocker.close()
    def test_changed_max_after_plan_is_review(self):
        preview=m.plan(self.db)
        with self.db.cursor() as cur:cur.execute('INSERT INTO inscripcions VALUES (3,150)')
        with self.assertRaisesRegex(m.Stop,'IDPAG_REVIEWED_PLAN_CHANGED'):m.apply(self.db,preview,writers_quiesced=True)
        self.assertEqual(d.rows(self.db,'SELECT LAST_IDPAG FROM idpag_sequence WHERE ID=1',())[0]['LAST_IDPAG'],10)
    def test_explicit_open_transaction_is_rejected(self):
        preview=m.plan(self.db);self.db.begin()
        try:
            with self.assertRaisesRegex(m.Stop,'IDPAG_REQUIRES_DEDICATED_AUTOCOMMIT_SESSION'):
                m.apply(self.db,preview,writers_quiesced=True)
        finally:self.db.rollback()

    def test_select_only_diagnostics_execute_without_changing_counter(self):
        text=(Path(__file__).parent/'web_dev/09_idpag_highwater_prepostflight_readonly.sql').read_text()
        for sql in d.statements(text):
            with self.db.cursor() as cur:cur.execute(sql)
        self.assertEqual(d.rows(self.db,'SELECT LAST_IDPAG FROM idpag_sequence WHERE ID=1',())[0]['LAST_IDPAG'],10)

if __name__=='__main__':unittest.main()
