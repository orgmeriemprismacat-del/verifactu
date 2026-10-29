#!/usr/bin/env python3
"""Synthetic-only tests for private, resumable four-DB nonfiscal batches."""
import json
from decimal import Decimal
from pathlib import Path
import tempfile
import unittest
import os
import sys
import types
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).parent))
import nonfiscal_batch_runner as m

PREFIX='USE \x60web_dev\x60;\nSET NAMES utf8mb4;\nSTART TRANSACTION;\n'
def row(table,i,value):
    return (f'INSERT INTO \x60{table}\x60 (\x60ID\x60, \x60NOM\x60)\n'
            f"SELECT {i}, '{value}' FROM DUAL WHERE NOT EXISTS (\n"
            f' SELECT 1 FROM \x60{table}\x60 AS t WHERE t.\x60ID\x60 = {i});\n')

class TestBatches(unittest.TestCase):
    def setUp(self):
        self.t=tempfile.TemporaryDirectory()
        self.addCleanup(self.t.cleanup)
        self.root=Path(self.t.name)
        (self.root/'verified_pk_map.json').write_text(json.dumps({
            'target_primary_keys':{'web_dev':{'inscripcions':['ID']},'gestio_dev':{}}}))
        origins={'legacy_gestio':'src.sql','web_dev':'web.sql','gestio_dev':'gestio.sql',
                 'intranet_original':'intra.sql','intra_dev':'intra-dev.sql'}
        pinned={k:{'filename':v,'sha256':(k[0]*64)} for k,v in origins.items()}
        (self.root/'source_snapshots_2026_10_29.json').write_text(json.dumps({'sources':pinned}))
        self.src=self.root/'source';self.src.mkdir()
        (self.src/'delta_report.json').write_text(json.dumps({'input_sha256':
          {x['filename']:x['sha256'] for k,x in pinned.items()
             if k in ('legacy_gestio','web_dev','gestio_dev')}}))
        self.out=self.root/'output'
    def write(self,sql):
        source=self.src/'delta_missing_inscripcions.sql'
        source.write_text(sql)
        report=self.src/'delta_report.json'
        data=json.loads(report.read_text())
        data['sql_files_sha256']={source.name:m.sha(source.read_bytes())}
        report.write_text(json.dumps(data))
    def test_chunked_and_private_manifest(self):
        self.write(PREFIX+''.join(row('inscripcions',i,'Example'+str(i)) for i in range(1,6))+'COMMIT;\n')
        result=m.prepare(self.src,self.out,self.root,2)
        self.assertEqual(result,{'batches':3,'rows':5,'targets':1})
        manifest=json.loads((self.out/'manifest.json').read_text())
        self.assertEqual([r['rows'] for r in manifest['batches']],[2,2,1])
        self.assertEqual(manifest['batches'][0]['kind'],'REVIEW')
        self.assertNotIn('Example',str(manifest))
    def test_fiscal_table_refused(self):
        self.write('USE \x60gestio_dev\x60;\n'+row('factures',1,'x'))
        with self.assertRaisesRegex(m.Stop,'FISCAL_OR_RUNTIME_TABLE_NOT_ALLOWED'):
            m.prepare(self.src,self.out,self.root,1)
    def test_duplicate_pk_refused(self):
        self.write(PREFIX+row('inscripcions',1,'a')+row('inscripcions',1,'b'))
        with self.assertRaisesRegex(m.Stop,'DUPLICATE_SOURCE_PRIMARY_KEY'):
            m.prepare(self.src,self.out,self.root,20)
    def test_missing_provenance_refused(self):
        self.write(PREFIX+row('inscripcions',1,'x'))
        (self.src/'delta_report.json').unlink()
        with self.assertRaisesRegex(m.Stop,'PRIVATE_DELTA_PROVENANCE_REPORT_MISSING'):
            m.prepare(self.src,self.out,self.root,10)
    def test_sql_scalars_and_byte_difference(self):
        self.assertEqual(m.tokens("3, 'O\\'Brien', NULL"),['3',"'O\\'Brien'",'NULL'])
        self.assertEqual(m.decode_sql("'O\\'Brien'"),"O'Brien")
        self.assertTrue(m.verify_row_match({'ID':3,'PREU':Decimal('2.50')},
            ['ID','PREU'],[Decimal(3),Decimal('2.5')]))
        self.assertFalse(m.verify_row_match({'ID':3,'NOM':'edited'},
            ['ID','NOM'],[Decimal(3),'original']))
    def test_apply_not_possible_without_confirmation(self):
        self.write(PREFIX+row('inscripcions',1,'x'))
        m.prepare(self.src,self.out,self.root,10)
        with self.assertRaisesRegex(m.Stop,'EXPLICIT_APPLY_CONFIRMATION_REQUIRED'):
            m.process(self.out,'apply',None,0)

class FakeDB:
    def __init__(self,store,schema):self.store=store;self.schema=schema;self.pending={}
    def cursor(self):return FakeCursor(self)
    def begin(self):self.pending={}
    def commit(self):self.store.update(self.pending);self.pending={}
    def rollback(self):self.pending={}
    def close(self):pass
class FakeCursor:
    def __init__(self,db):self.db=db;self.results=[];self.rowcount=0
    def __enter__(self):return self
    def __exit__(self,*args):pass
    def execute(self,sql,params=()):
        self.rowcount=0
        if sql.startswith('SELECT DATABASE()'):
            self.results=[{'name':self.db.schema,'mode':'STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO','fk':1,'uq':1}]
        elif 'GET_LOCK(' in sql:self.results=[{'locked':1}]
        elif 'RELEASE_LOCK' in sql:self.results=[{'released':1}]
        elif sql.startswith('SELECT ENGINE'):self.results=[{'ENGINE':'InnoDB'}]
        elif 'SELECT COLUMN_NAME FROM information_schema.COLUMNS' in sql:
            self.results=[{'COLUMN_NAME':'ID'},{'COLUMN_NAME':'NOM'}]
        elif 'SELECT COLUMN_NAME FROM information_schema.STATISTICS' in sql:
            self.results=[{'COLUMN_NAME':'ID'}]
        elif sql.startswith('SELECT \x60ID\x60, \x60NOM\x60 FROM \x60inscripcions\x60'):
            key=int(params[0]);v=self.db.pending.get(key,self.db.store.get(key))
            self.results=[v] if v else []
        elif sql.startswith('INSERT INTO \x60inscripcions\x60'):
            key=int(params[0]);self.db.pending[key]={'ID':key,'NOM':params[1]}
            self.rowcount=1;self.results=[]
        else:raise AssertionError('unexpected synthetic SQL')
    def fetchone(self):return self.results[0] if self.results else None
    def fetchall(self):return list(self.results)

class TestLiveResume(unittest.TestCase):
    def test_verified_resume_and_conflict_detection(self):
        with tempfile.TemporaryDirectory() as tmp:
            root=Path(tmp);source=root/'src';source.mkdir()
            (root/'verified_pk_map.json').write_text(json.dumps({
                'target_primary_keys':{'web_dev':{'inscripcions':['ID']},'gestio_dev':{}}}))
            srcs={k:{'filename':v,'sha256':k[0]*64}
                  for k,v in {'legacy_gestio':'src.sql','web_dev':'web.sql',
                               'gestio_dev':'gestio.sql'}.items()}
            (root/'source_snapshots_2026_10_29.json').write_text(json.dumps({'sources':srcs}))
            (source/'delta_report.json').write_text(json.dumps({'input_sha256':{
                v['filename']:v['sha256'] for v in srcs.values()}}))
            (source/'rows.sql').write_text(PREFIX+
                ''.join(row('inscripcions',i,'Name'+str(i)) for i in range(1,6))+'COMMIT;\n')
            report=source/'delta_report.json'
            data=json.loads(report.read_text())
            data['sql_files_sha256']={'rows.sql':m.sha((source/'rows.sql').read_bytes())}
            report.write_text(json.dumps(data))
            package=root/'out';m.prepare(source,package,root,2)
            storage={}
            fake=types.SimpleNamespace(
                connect=lambda **kw:FakeDB(storage,kw['database']),
                cursors=types.SimpleNamespace(DictCursor=object))
            env={'PRISMA_MIGRATION_DEV_APPROVED':'YES','PRISMA_MIGRATION_REVIEWED_DATA_APPROVED':'YES',
                 'PRISMA_MIGRATION_DB_HOST':'fake','PRISMA_MIGRATION_DB_USER':'test',
                 'PRISMA_MIGRATION_DB_PASSWORD':'fixture'}
            with patch.dict(os.environ,env),patch.dict(sys.modules,{'pymysql':fake}), \
                patch.object(m,'key_map',return_value={'web_dev':{'inscripcions':['ID']}}):
                a=m.process(package,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',2)
                self.assertEqual((a['new_batches'],len(storage)),(2,4))
                b=m.process(package,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',2)
                self.assertEqual((b['new_batches'],b['resumed_verified_batches'],len(storage)),(1,2,5))
                self.assertTrue(m.process(package,'verify',None,0)['all_batches_visited'])
                storage[1]['NOM']='a different value'
                with self.assertRaisesRegex(m.Stop,'BATCH_FAILED_REVIEW_PRIVATE_LOG'):
                    m.process(package,'verify',None,0)


class TestRollbackAndTamper(unittest.TestCase):
    def source(self,root,source_rows):
        source=root/'src';source.mkdir()
        (root/'verified_pk_map.json').write_text(json.dumps({
            'target_primary_keys':{'web_dev':{'inscripcions':['ID']},'gestio_dev':{}}}))
        hashes={k:{'filename':v,'sha256':k[0]*64}
                for k,v in {'legacy_gestio':'a.sql','web_dev':'b.sql','gestio_dev':'c.sql'}.items()}
        (root/'source_snapshots_2026_10_29.json').write_text(json.dumps({'sources':hashes}))
        sql=source/'rows.sql';sql.write_text(PREFIX+source_rows)
        (source/'delta_report.json').write_text(json.dumps({
            'input_sha256':{v['filename']:v['sha256'] for v in hashes.values()},
            'sql_files_sha256':{'rows.sql':m.sha(sql.read_bytes())}}))
        return source,sql
    def test_private_sql_changed_after_generator_report_is_rejected(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d)
            source,sql=self.source(root,row('inscripcions',1,'first'))
            sql.write_text(PREFIX+row('inscripcions',1,'tampered'))
            with self.assertRaisesRegex(m.Stop,'SOURCE_SQL_SHA_MISMATCH'):
                m.prepare(source,root/'out',root,2)
    def test_late_conflict_rolls_back_entire_batch(self):
        with tempfile.TemporaryDirectory() as d:
            root=Path(d)
            source,sql=self.source(root,row('inscripcions',1,'original')+
                                         row('inscripcions',2,'expected'))
            package=root/'out';m.prepare(source,package,root,2)
            storage={2:{'ID':2,'NOM':'divergent'}}
            fake=types.SimpleNamespace(
                connect=lambda **kw:FakeDB(storage,kw['database']),
                cursors=types.SimpleNamespace(DictCursor=object))
            env={'PRISMA_MIGRATION_DEV_APPROVED':'YES',
                 'PRISMA_MIGRATION_REVIEWED_DATA_APPROVED':'YES',
                 'PRISMA_MIGRATION_DB_HOST':'fake',
                 'PRISMA_MIGRATION_DB_USER':'test',
                 'PRISMA_MIGRATION_DB_PASSWORD':'fixture'}
            with patch.dict(os.environ,env),patch.dict(sys.modules,{'pymysql':fake}), \
                patch.object(m,'key_map',return_value={'web_dev':{'inscripcions':['ID']}}):
                with self.assertRaisesRegex(m.Stop,'BATCH_FAILED_REVIEW_PRIVATE_LOG'):
                    m.process(package,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',0)
            self.assertEqual(storage,{2:{'ID':2,'NOM':'divergent'}})
            self.assertIn('REVIEW_REQUIRED',
                (package/'batch_execution_log.jsonl').read_text())

if __name__=='__main__':unittest.main()
