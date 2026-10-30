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


class OfflineTemporalGenerators(unittest.TestCase):
    def run_case(self, source_type, target_type, before, after, *, allow_zero_dates=False):
        temporary = tempfile.TemporaryDirectory()
        self.addCleanup(temporary.cleanup)
        root = Path(temporary.name)
        source,target,empty = (root/name for name in ('source.sql','target.sql','empty.sql'))
        def snapshot(path, table, dtype, value):
            dump(path, [(table,['ID','AT'],[['1',value]])])
            if dtype is not None:
                path.write_text('CREATE TABLE `' + table + '` (\n  `ID` int,\n  `AT` ' + dtype +
                                ' NULL\n);\n' + path.read_text())
        snapshot(source,'inscripcions',source_type,before)
        snapshot(target,'inscripcions',target_type,after)
        empty.write_text('-- empty\n')
        mapping = root/'mapping.json'
        mapping.write_text(json.dumps({'target_primary_keys':{
            'web_dev':{'inscripcions':['ID']},'gestio_dev':{}}}))
        captured = []
        commercial_report = commercial.build(source,target,empty,root/'commercial',mapping,
            allow_zero_dates=allow_zero_dates,on_conflict=lambda *record:captured.append(record))
        # Execute the real INTRA generator using the same declared metadata and
        # literals, not a mocked comparator or a replacement row classifier.
        snapshot(source,'motiu_canvi',source_type,before)
        snapshot(target,'motiu_canvi',target_type,after)
        intra_report = intra.build(source,target,root/'intra',allow_zero_dates=allow_zero_dates)
        self.assertEqual(commercial_report['rows_missing']['web_dev'], 0)
        self.assertEqual(commercial_report['files_created'], 0)
        self.assertEqual(intra_report['counts'].get('motiu_canvi:missing',0), 0)
        return commercial_report, intra_report, captured

    def test_declared_temporal_renderings_match_in_both_real_generators(self):
        cases = [
            ('datetime(6)','datetime(6)',"'2026-01-02 12:34:56.000000'","'2026-01-02 12:34:56'"),
            ('timestamp(3)','timestamp(6)',"'2026-01-02 12:34:56.123'","'2026-01-02 12:34:56.123000'"),
            ('datetime','datetime(6)',"'2026-01-02 12:34:56'","'2026-01-02 12:34:56.000000'"),
            ('datetime(6)','datetime(6)',"'0000-00-00 00:00:00'","'0000-00-00 00:00:00.000000'"),
        ]
        for case in cases:
            for policy in (False,True):
                with self.subTest(case=case,allow_zero_dates=policy):
                    commerce,internal,captured=self.run_case(*case,allow_zero_dates=policy)
                    self.assertEqual(commerce['by_table']['web_dev.inscripcions'],{'matching':1})
                    self.assertEqual(commerce['rows_same_after_integer_to_text_projection_by_table'],{})
                    self.assertEqual(internal['counts'],{'motiu_canvi:already_present':1})
                    self.assertEqual(captured,[])

    def test_ineligible_or_lossy_temporal_comparisons_remain_conflicts(self):
        plain="'2026-01-02 12:34:56'"; padded="'2026-01-02 12:34:56.000000'"
        cases = [
            ('datetime(6)','datetime(6)',"'2026-01-02 12:34:56.000001'",padded),
            ('datetime(6)','datetime(3)',"'2026-01-02 12:34:56.123001'","'2026-01-02 12:34:56.123'"),
            ('datetime','datetime(6)',"'2026-01-02 12:34:56.000001'","'2026-01-02 12:34:56.0000010'"),
            ('varchar(40)','varchar(40)',plain,padded),
            ('datetime(6)','timestamp(6)',plain,padded),
            ('datetime(6)','varchar(40)',plain,padded),
            ('date','date',"'2026-01-02'","'2026-01-02 00:00:00'"),
            ('datetime(6)','datetime(6)',"'2026-01-02 12:34:56+00:00'",plain),
            ('datetime(6)','datetime(6)','NULL',"'0000-00-00 00:00:00'"),
            ('datetime(6)','datetime(6)',"''","'0000-00-00 00:00:00'"),
            ('decimal(12,2)','decimal(12,2)','12.00','12.0'),
            ('time(6)','time(6)',"'25:00:00'","'25:00:00.000000'"),
            (None,'datetime(6)',plain,padded),
            ('datetime(6)',None,plain,padded),
        ]
        cases.extend((dtype,'datetime(6)',plain,padded) for dtype in
                     ('datetime(8)','datetime (8)','datetime(-1)','datetime(x)',
                      'datetime(6,2)','datetime(6)junk'))
        cases.extend(('datetime(6)',dtype,plain,padded) for dtype in
                     ('datetime(8)','datetime (8)','datetime(-1)','datetime(x)',
                      'datetime(6,2)','datetime(6)junk'))
        for case in cases:
            with self.subTest(case=case):
                commerce,internal,captured=self.run_case(*case)
                self.assertEqual(commerce['by_table']['web_dev.inscripcions'],{'changed_existing':1})
                self.assertEqual(commerce['rows_same_after_integer_to_text_projection_by_table'],{})
                self.assertEqual(internal['counts'],{'motiu_canvi:existing_conflict_review':1})
                self.assertEqual(len(captured),1)

    def test_missing_metadata_never_justifies_temporal_normalization(self):
        source={'AT':"'2026-01-02 12:34:56.000000'"};target={'AT':"'2026-01-02 12:34:56'"}
        self.assertEqual(commercial.records_match(source,target,['AT'],{'AT':'datetime'},
                                                 {'AT':'datetime'}),(False,False))
        valid={'AT':{'DATA_TYPE':'datetime','DATETIME_PRECISION':6,
                     'TEMPORAL_DECLARATION_VALID':True}}
        self.assertEqual(commercial.records_match(source,target,['AT'],{}, {},valid,valid),
                         (True,False))
        for precision in (None,False,True,'6',-1,7):
            invalid={'AT':{'DATA_TYPE':'datetime','DATETIME_PRECISION':precision,
                           'TEMPORAL_DECLARATION_VALID':True}}
            self.assertEqual(commercial.records_match(source,target,['AT'],{}, {},invalid,valid),
                             (False,False))
            self.assertEqual(commercial.records_match(source,target,['AT'],{}, {},valid,invalid),
                             (False,False))
        for flag in (False,None,1):
            invalid={'AT':{'DATA_TYPE':'datetime','DATETIME_PRECISION':6}}
            if flag is not None:invalid['AT']['TEMPORAL_DECLARATION_VALID']=flag
            self.assertEqual(commercial.records_match(source,target,['AT'],{}, {},invalid,valid),
                             (False,False))
            self.assertEqual(commercial.records_match(source,target,['AT'],{}, {},valid,invalid),
                             (False,False))
        # Exact literal matching is the established contract, even when no
        # semantic normalization can be established from physical metadata.
        self.assertEqual(commercial.records_match(source,source,['AT'],{},{}),(True,False))

    def test_intra_keeps_its_existing_integer_text_policy(self):
        commerce,internal,_=self.run_case('int','varchar(20)','123',"'123'")
        self.assertEqual(commerce['by_table']['web_dev.inscripcions'],{'matching':1})
        self.assertEqual(commerce['rows_same_after_integer_to_text_projection_by_table'],
                         {'web_dev.inscripcions':1})
        self.assertEqual(internal['counts'],{'motiu_canvi:existing_conflict_review':1})

    def test_missing_intra_zero_date_keeps_its_separate_copy_policy(self):
        with tempfile.TemporaryDirectory() as temporary:
            root=Path(temporary);source,target=root/'source.sql',root/'target.sql'
            dump(source,[('motiu_canvi',['ID','AT'],[['1',"'0000-00-00 00:00:00'"]])])
            source.write_text('CREATE TABLE `motiu_canvi` (\n  `ID` int,\n'
                              '  `AT` datetime(6) NULL\n);\n'+source.read_text())
            target.write_text('-- empty target\n')
            reviewed=intra.build(source,target,root/'review')
            preserved=intra.build(source,target,root/'preserve',allow_zero_dates=True)
            self.assertEqual(reviewed['counts'],{'motiu_canvi:zero_date_review':1})
            self.assertEqual(preserved['counts'],{'motiu_canvi:missing':1})
            self.assertNotIn('INSERT INTO `motiu_canvi`',(root/'review/01_legacy_business_missing.sql').read_text())
            self.assertIn("'0000-00-00 00:00:00'",(root/'preserve/01_legacy_business_missing.sql').read_text())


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
