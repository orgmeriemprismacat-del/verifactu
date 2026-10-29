#!/usr/bin/env python3
"""Synthetic clock/precision regressions and opt-in isolated MySQL timezone trial.

The real test requires PRISMA_TEMPORAL_LAB_SOCKET pointing to a dedicated local
MySQL 8 container started with --network none --default-time-zone=+02:00.
It creates only migration_lab_* schemas and never alters server/global settings.
"""
import datetime as dt
import json
import os
from pathlib import Path
import sys
import tempfile
import unittest
import uuid
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parent))
import nonfiscal_batch_runner as batch
import generate_private_commercial_delta as commercial
import generate_private_intra_delta as intra
from test_private_delta_generators import dump

def synthetic_bundle(root,values):
    root.mkdir(parents=True,exist_ok=True);source=root/'source';source.mkdir()
    pinned={k:{'filename':k+'.sql','sha256':'a'*64} for k in ('legacy_gestio','web_dev','gestio_dev')}
    (root/'source_snapshots_2026_10_29.json').write_text(json.dumps({'sources':pinned}))
    (root/'verified_pk_map.json').write_text(json.dumps({'target_primary_keys':{'web_dev':{'inscripcions':['ID']},'gestio_dev':{}}}))
    sql='USE `web_dev`;\n'+commercial.sql_insert('inscripcions',values,['ID'])
    (source/'rows.sql').write_text(sql)
    (source/'delta_report.json').write_text(json.dumps({'input_sha256':{x['filename']:x['sha256'] for x in pinned.values()},'by_table':{},'sql_files_sha256':{'rows.sql':batch.sha(sql.encode())}}))
    batch.prepare(source,root/'bundle',root,100)
    return root/'bundle'


class TemporalComparison(unittest.TestCase):
    def test_datetime_fraction_normalization_is_exact(self):
        moment=dt.datetime(2026,1,2,12,34,56)
        for text in ('2026-01-02 12:34:56','2026-01-02 12:34:56.000000'):
            self.assertTrue(batch.verify_row_match({'AT':moment},['AT'],[text]))
        self.assertFalse(batch.verify_row_match({'AT':moment},['AT'],['2026-01-02 12:34:56.000001']))
        self.assertFalse(batch.verify_row_match({'AT':moment},['AT'],['2026-01-02 12:34:56+02:00']))
        self.assertFalse(batch.verify_row_match({'AT':moment},['AT'],['2026-99-99 12:34:56']))
        # A VARCHAR remains literal; timestamp-looking strings are not normalized.
        self.assertFalse(batch.verify_row_match({'TXT':'2026-01-02 12:34:56'},['TXT'],['2026-01-02 12:34:56.000000']))
    def test_date_and_time_precision_and_signed_duration(self):
        self.assertTrue(batch.temporal_match(dt.date(2026,1,2),'2026-01-02'))
        self.assertFalse(batch.temporal_match(dt.date(2026,1,2),'2026-01-02 00:00:00'))
        self.assertTrue(batch.temporal_match(dt.time(12,34,56,100000),'12:34:56.1'))
        duration=-dt.timedelta(hours=27,minutes=3,seconds=4,microseconds=123456)
        self.assertTrue(batch.verify_row_match({'D':duration},['D'],['-27:03:04.123456']))
        self.assertTrue(batch.temporal_match(dt.timedelta(hours=838,minutes=59,seconds=59),'838:59:59.000000'))
        self.assertFalse(batch.temporal_match(duration,'27:03:04.123456'))
        self.assertFalse(batch.temporal_match(dt.timedelta(0),'839:00:00'))
        self.assertFalse(batch.temporal_match(dt.timedelta(0),'00:00:00.0000001'))
    def test_zero_date_fraction_normalization_requires_physical_temporal_metadata(self):
        types={'ZERO':{'DATA_TYPE':'datetime','DATETIME_PRECISION':6},
               'TXT':{'DATA_TYPE':'varchar','DATETIME_PRECISION':None}}
        stored={'ZERO':'0000-00-00 00:00:00.000000','TXT':'0000-00-00 00:00:00.000000'}
        self.assertTrue(batch.verify_row_match(stored,['ZERO'],['0000-00-00 00:00:00'],types))
        self.assertFalse(batch.verify_row_match(stored,['ZERO'],['0000-00-00 00:00:00']))
        self.assertFalse(batch.verify_row_match(stored,['TXT'],['0000-00-00 00:00:00'],types))
        self.assertFalse(batch.verify_row_match(stored,['ZERO'],['0000-00-00 00:00:00.000001'],types))
        self.assertFalse(batch.verify_row_match(stored,['ZERO'],['0000-00-01 00:00:00'],types))
        limited={'ZERO':{'DATA_TYPE':'timestamp','DATETIME_PRECISION':3}}
        self.assertFalse(batch.verify_row_match({'ZERO':'0000-00-00 00:00:00.123001'},['ZERO'],['0000-00-00 00:00:00.123001'],limited))
        self.assertTrue(batch.verify_row_match({'ZERO':'0000-00-00 00:00:00.123000'},['ZERO'],['0000-00-00 00:00:00.123'],limited))
    def test_private_generators_declare_the_source_utc_clock(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);src,web,gestio=[root/x for x in ('src.sql','web.sql','gestio.sql')]
            dump(src,[('inscripcions',['ID','NOM'],[['1',"'Synthetic'"]])])
            web.write_text('-- empty\n');gestio.write_text('-- empty\n')
            mapping=root/'pk.json';mapping.write_text(json.dumps({'target_primary_keys':{'web_dev':{'inscripcions':['ID']},'gestio_dev':{}}}))
            commercial.build(src,web,gestio,root/'commercial',mapping)
            sql=(root/'commercial/web_dev/delta_missing_inscripcions.sql').read_text()
            self.assertIn("SET SESSION time_zone='+00:00';",sql)
            empty=root/'intra.sql';empty.write_text('-- empty\n')
            intra.build(empty,empty,root/'intra')
            for file in (root/'intra').glob('*.sql'):
                self.assertIn("SET SESSION time_zone='+00:00';",file.read_text())


@unittest.skipUnless(os.getenv('PRISMA_TEMPORAL_LAB_SOCKET'),'dedicated non-UTC local MySQL lab socket required')
class NonUtcMySQL(unittest.TestCase):
    def test_timestamp_instant_and_datetime_time_readback_survive_non_utc_default(self):
        import pymysql
        socket=os.environ['PRISMA_TEMPORAL_LAB_SOCKET']
        schema='migration_lab_temporal_'+uuid.uuid4().hex
        server=pymysql.connect(unix_socket=socket,user='root',autocommit=True,
                               cursorclass=pymysql.cursors.DictCursor)
        self.addCleanup(server.close)
        with server.cursor() as cur:
            cur.execute('SELECT @@GLOBAL.time_zone AS tz, VERSION() AS version')
            info=cur.fetchone()
            self.assertEqual(info['tz'],'+02:00','This regression needs an isolated server with non-UTC default')
            self.assertTrue(info['version'].startswith('8.'))
            cur.execute('CREATE DATABASE `'+schema+'` CHARACTER SET utf8mb4')
            cur.execute('USE `'+schema+'`')
            cur.execute('CREATE TABLE inscripcions (ID INT PRIMARY KEY, STAMP TIMESTAMP(6), AT DATETIME(6), LENGTH TIME(6), '
                        'ZERO_DATE DATE, ZERO_DATETIME DATETIME(6), ZERO_STAMP TIMESTAMP(6), TEXT_DATE VARCHAR(40), AT_MILLI DATETIME(3)) ENGINE=InnoDB')
        with tempfile.TemporaryDirectory(prefix='prisma-temporal-') as tmp:
            root=Path(tmp)
            values={'ID':'1','STAMP':"'2026-01-02 12:34:56.000000'",'AT':"'2026-01-02 12:34:56.000000'",'LENGTH':"'-27:03:04.123456'",
                    'ZERO_DATE':"'0000-00-00'",'ZERO_DATETIME':"'0000-00-00 00:00:00'",'ZERO_STAMP':"'0000-00-00 00:00:00'",
                    'TEXT_DATE':"'0000-00-00 00:00:00'",'AT_MILLI':"'2026-01-02 12:34:56.123000'"}
            bundle=synthetic_bundle(root/'good',values)
            env={'PRISMA_MIGRATION_DB_SOCKET':socket,'PRISMA_MIGRATION_DEV_APPROVED':'YES',
                 'PRISMA_MIGRATION_REVIEWED_DATA_APPROVED':'YES'}
            with patch.dict(os.environ,env):
                applied=batch.process(bundle,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',0,lab_schema_map={'web_dev':schema})
                verified=batch.process(bundle,'verify',None,0,lab_schema_map={'web_dev':schema})
                replay=batch.process(bundle,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',0,lab_schema_map={'web_dev':schema})
                lossy=synthetic_bundle(root/'lossy',{**values,'ID':'2','AT_MILLI':"'2026-01-02 12:34:56.123001'"})
                with self.assertRaisesRegex(batch.Stop,'BATCH_FAILED_REVIEW_PRIVATE_LOG'):
                    batch.process(lossy,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',0,lab_schema_map={'web_dev':schema})
                self.assertIn('INSERT_READBACK_DIFFERENT',(lossy/'batch_execution_log.jsonl').read_text())
            self.assertEqual(applied['inserted'],1)
            self.assertEqual(verified['already_present'],1)
            self.assertEqual(replay['inserted'],0)
            with server.cursor() as cur:
                # The independently controlled reader establishes the stored instant.
                cur.execute("SET SESSION time_zone='+00:00'")
                cur.execute('SELECT STAMP,AT,LENGTH,ZERO_DATE,ZERO_DATETIME,ZERO_STAMP,TEXT_DATE,AT_MILLI,UNIX_TIMESTAMP(STAMP) AS epoch FROM inscripcions WHERE ID=1')
                stored=cur.fetchone()
                cur.execute('SELECT COUNT(*) AS n FROM inscripcions')
                self.assertEqual(cur.fetchone()['n'],1,'Lossy row must roll back')
            expected=dt.datetime(2026,1,2,12,34,56)
            self.assertEqual(stored['STAMP'],expected)
            self.assertEqual(stored['AT'],expected)
            self.assertEqual(stored['LENGTH'],-dt.timedelta(hours=27,minutes=3,seconds=4,microseconds=123456))
            self.assertEqual(stored['epoch'],int(expected.replace(tzinfo=dt.timezone.utc).timestamp()))
            self.assertEqual(stored['ZERO_DATE'],'0000-00-00')
            self.assertEqual(stored['ZERO_DATETIME'],'0000-00-00 00:00:00.000000')
            self.assertEqual(stored['ZERO_STAMP'],'0000-00-00 00:00:00.000000')
            self.assertEqual(stored['TEXT_DATE'],'0000-00-00 00:00:00')
            self.assertFalse(batch.verify_row_match(stored,['TEXT_DATE'],['0000-00-00 00:00:00.000000'],{'TEXT_DATE':{'DATA_TYPE':'varchar','DATETIME_PRECISION':None}}))

if __name__=='__main__':unittest.main()
