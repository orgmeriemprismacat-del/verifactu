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
import contextlib
import io
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).parent))
import nonfiscal_batch_runner as m

FAKE_SERVER_UUID='00000000-0000-4000-8000-000000000001'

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
    def test_retired_intranet_is_rejected_during_preparation_even_without_password(self):
        sql=("USE `gestio_dev`;\nINSERT INTO `intranet` (`id`, `contrasenya`)\n"
             "SELECT 1, 'production-secret' FROM DUAL WHERE NOT EXISTS (\n"
             " SELECT 1 FROM `intranet` AS t WHERE t.`id` = 1);\n")
        path=self.root/'intranet.sql';path.write_text(sql)
        mapping={'gestio_dev':{'intranet':['id']}}
        with self.assertRaisesRegex(m.Stop,'FISCAL_OR_RUNTIME_TABLE_NOT_ALLOWED'):
            list(m.source_records(path,mapping))
        path.write_text(sql.replace("'production-secret'","''"))
        with self.assertRaisesRegex(m.Stop,'FISCAL_OR_RUNTIME_TABLE_NOT_ALLOWED'):
            list(m.source_records(path,mapping))

class FakeDB:
    def __init__(self,store,schema,server_uuid=FAKE_SERVER_UUID):
        self.store=store;self.schema=schema;self.server_uuid=server_uuid;self.pending={}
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
            self.results=[{'name':self.db.schema,'server_uuid':self.db.server_uuid,'mode':'STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO','fk':1,'uq':1,'tz':'+00:00'}]
        elif sql.startswith('SELECT CURRENT_USER()'):
            self.results=[{'account':'synthetic@localhost','partial_revokes':0,'schema_name':self.db.schema}]
        elif 'information_schema.USER_PRIVILEGES' in sql:
            self.results=[{'GRANT_SCOPE':'SCHEMA','TABLE_NAME':None}]
        elif 'information_schema.TRIGGERS' in sql:self.results=[]
        elif sql.endswith(' LIMIT 0'):self.results=[]
        elif 'GET_LOCK(' in sql:self.results=[{'locked':1}]
        elif 'RELEASE_LOCK' in sql:self.results=[{'released':1}]
        elif sql.startswith('SELECT ENGINE'):self.results=[{'ENGINE':'InnoDB'}]
        elif 'SELECT COLUMN_NAME, DATA_TYPE, DATETIME_PRECISION FROM information_schema.COLUMNS' in sql:
            self.results=[{'COLUMN_NAME':'ID','DATA_TYPE':'int','DATETIME_PRECISION':None},
                          {'COLUMN_NAME':'NOM','DATA_TYPE':'varchar','DATETIME_PRECISION':None}]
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
            env={'PRISMA_MIGRATION_DB_SOCKET':'','PRISMA_MIGRATION_DEV_APPROVED':'YES','PRISMA_MIGRATION_REVIEWED_DATA_APPROVED':'YES',
                 'PRISMA_MIGRATION_DB_HOST':'fake','PRISMA_MIGRATION_DB_USER':'test',
                 'PRISMA_MIGRATION_DB_PASSWORD':'fixture','PRISMA_MIGRATION_DB_SERVER_UUID':FAKE_SERVER_UUID}
            with patch.dict(os.environ,env),patch.dict(sys.modules,{'pymysql':fake}), \
                patch.object(m,'key_map',return_value={'web_dev':{'inscripcions':['ID']}}):
                preview=m.process(package,'dry-run',None,0)
                self.assertEqual((preview['missing'],preview['divergent'],len(storage)),(5,0,0))
                a=m.process(package,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',2)
                self.assertEqual((a['new_batches'],len(storage)),(2,4))
                b=m.process(package,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',2)
                self.assertEqual((b['new_batches'],b['resumed_verified_batches'],len(storage)),(1,2,5))
                self.assertTrue(m.process(package,'verify',None,0)['all_batches_visited'])
                storage[1]['NOM']='a different value'
                preview=m.process(package,'dry-run',None,0)
                self.assertEqual((preview['missing'],preview['divergent'],preview['already_present']),(0,1,4))
                self.assertTrue(preview['review_required'])
                self.assertEqual(storage[1]['NOM'],'a different value')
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
            env={'PRISMA_MIGRATION_DB_SOCKET':'','PRISMA_MIGRATION_DEV_APPROVED':'YES',
                 'PRISMA_MIGRATION_REVIEWED_DATA_APPROVED':'YES',
                 'PRISMA_MIGRATION_DB_HOST':'fake',
                 'PRISMA_MIGRATION_DB_USER':'test',
                 'PRISMA_MIGRATION_DB_PASSWORD':'fixture','PRISMA_MIGRATION_DB_SERVER_UUID':FAKE_SERVER_UUID}
            with patch.dict(os.environ,env),patch.dict(sys.modules,{'pymysql':fake}), \
                patch.object(m,'key_map',return_value={'web_dev':{'inscripcions':['ID']}}):
                with self.assertRaisesRegex(m.Stop,'BATCH_FAILED_REVIEW_PRIVATE_LOG'):
                    m.process(package,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',0)
            self.assertEqual(storage,{2:{'ID':2,'NOM':'divergent'}})
            self.assertIn('REVIEW_REQUIRED',
                (package/'batch_execution_log.jsonl').read_text())

    def test_server_uuid_drift_blocks_second_batch_and_stable_resume_preserves_first(self):
        with tempfile.TemporaryDirectory() as directory:
            root=Path(directory)
            source,_sql=self.source(root,row('inscripcions',1,'original-first')+
                                         row('inscripcions',2,'original-second'))
            package=root/'out';m.prepare(source,package,root,1)
            manifest_path=package/'manifest.json'
            manifest_bytes=manifest_path.read_bytes()
            uuid_a='00000000-0000-4000-8000-000000000001'
            uuid_b='00000000-0000-4000-8000-000000000002'
            storage={99:{'ID':99,'NOM':'preexisting-unrelated'}}
            connection_uuids=iter([uuid_a,uuid_b])
            def connect(**kwargs):
                return FakeDB(storage,kwargs['database'],next(connection_uuids))
            fake=types.SimpleNamespace(connect=connect,
                                      cursors=types.SimpleNamespace(DictCursor=object))
            env={'PRISMA_MIGRATION_DB_SOCKET':'','PRISMA_MIGRATION_DEV_APPROVED':'YES',
                 'PRISMA_MIGRATION_REVIEWED_DATA_APPROVED':'YES',
                 'PRISMA_MIGRATION_DB_HOST':'fake','PRISMA_MIGRATION_DB_USER':'test',
                 'PRISMA_MIGRATION_DB_PASSWORD':'fixture','PRISMA_MIGRATION_DB_SERVER_UUID':FAKE_SERVER_UUID}
            with patch.dict(os.environ,env),patch.dict(sys.modules,{'pymysql':fake}), \
                 patch.object(m,'key_map',return_value={'web_dev':{'inscripcions':['ID']}}):
                with self.assertRaisesRegex(m.Stop,'BATCH_FAILED_REVIEW_PRIVATE_LOG'):
                    m.process(package,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',0)
                # First commit survives, but no write is made through the
                # second connection after it reports another server identity.
                self.assertEqual(storage,{99:{'ID':99,'NOM':'preexisting-unrelated'},
                                          1:{'ID':1,'NOM':'original-first'}})
                log=package/'batch_execution_log.jsonl'
                events=[json.loads(line) for line in log.read_text().splitlines()]
                self.assertEqual([(event['batch_id'],event['status']) for event in events],
                                 [(1,'COMMITTED'),(2,'REVIEW_REQUIRED')])
                self.assertEqual(events[-1]['error_code'],'TARGET_SERVER_IDENTITY_CHANGED')
                # A deliberate stable-target retry verifies the already
                # committed first batch, then inserts only the missing second.
                connection_uuids=iter([uuid_a,uuid_a])
                resumed=m.process(package,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',0)
            self.assertEqual((resumed['inserted'],resumed['already_present'],
                              resumed['resumed_verified_batches']),(1,1,1))
            self.assertEqual(resumed['target_identity'],
                             {'web_dev':{'schema':'web_dev','server_uuid':uuid_a}})
            self.assertEqual(storage,{99:{'ID':99,'NOM':'preexisting-unrelated'},
                                      1:{'ID':1,'NOM':'original-first'},
                                      2:{'ID':2,'NOM':'original-second'}})
            self.assertEqual(manifest_path.read_bytes(),manifest_bytes)

    def test_selection_preserves_global_review_and_resumes_only_selected_batches(self):
        with tempfile.TemporaryDirectory() as directory:
            root=Path(directory)
            source,sql=self.source(root,row('inscripcions',1,'new'))
            package=root/'out';m.prepare(source,package,root,1)
            manifest=json.loads((package/'manifest.json').read_text())
            excluded=dict(manifest['batches'][0],id=2,table='other',kind='CORE',rows=7,
                          file='excluded.jsonl',unresolved_snapshot_conflicts=3)
            manifest['batches'].append(excluded)
            manifest['unresolved_source_vs_dest_conflicts']={'web_dev.other':3}
            # An unselected payload is deliberately unavailable. It must never
            # be represented as verified or touched by this table selection.
            manifest_path=package/'manifest.json';manifest_path.write_text(json.dumps(manifest))
            original_manifest=manifest_path.read_bytes()
            storage={};connections=[]
            def connect(**kw):
                connections.append(kw['database'])
                return FakeDB(storage,kw['database'])
            fake=types.SimpleNamespace(connect=connect,cursors=types.SimpleNamespace(DictCursor=object))
            env={'PRISMA_MIGRATION_DB_SOCKET':'','PRISMA_MIGRATION_DEV_APPROVED':'YES',
                 'PRISMA_MIGRATION_REVIEWED_DATA_APPROVED':'YES','PRISMA_MIGRATION_DB_HOST':'fake',
                 'PRISMA_MIGRATION_DB_USER':'test','PRISMA_MIGRATION_DB_PASSWORD':'fixture','PRISMA_MIGRATION_DB_SERVER_UUID':FAKE_SERVER_UUID}
            with patch.dict(os.environ,env),patch.dict(sys.modules,{'pymysql':fake}), \
                 patch.object(m,'key_map',return_value={'web_dev':{'inscripcions':['ID'],'other':['ID']}}):
                result=m.process(package,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',0,
                                 only_tables=['web_dev.inscripcions'])
                self.assertEqual(result['inserted'],1)
                self.assertTrue(result['review_required'])
                self.assertEqual(result['unresolved_snapshot_conflict_rows'],3)
                self.assertTrue(result['all_selected_batches_visited'])
                self.assertFalse(result['all_batches_visited'])
                self.assertEqual((result['selected_batch_count'],result['selected_row_count'],
                                  result['excluded_batch_count'],result['excluded_row_count']),(1,1,1,7))
                resumed=m.process(package,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',0,
                                  only_tables=['web_dev.inscripcions'])
                self.assertEqual((resumed['inserted'],resumed['resumed_verified_batches']),(0,1))
                before=len(connections)
                with self.assertRaisesRegex(m.Stop,'UNRESOLVED_TABLE_AUTHORITY_CONFLICTS'):
                    m.process(package,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',0,
                              only_tables=['web_dev.other'])
                self.assertEqual(len(connections),before)
            self.assertEqual(manifest_path.read_bytes(),original_manifest)
            self.assertEqual(storage,{1:{'ID':1,'NOM':'new'}})

    def test_invalid_selection_is_rejected_before_a_database_is_needed(self):
        with tempfile.TemporaryDirectory() as directory:
            root=Path(directory)
            source,sql=self.source(root,row('inscripcions',1,'new'))
            package=root/'out';m.prepare(source,package,root,1)
            for selection in ([],['web_dev.unknown'],'web_dev.inscripcions',['sif_dev.factura']):
                with self.subTest(selection=selection),self.assertRaises(m.Stop):
                    m.process(package,'dry-run',None,0,only_tables=selection)

    def test_duplicate_batch_ids_in_excluded_tables_are_still_rejected(self):
        batches=[{'id':1,'schema':'web_dev','table':'inscripcions','rows':1},
                 {'id':1,'schema':'web_dev','table':'other','rows':1}]
        with self.assertRaisesRegex(m.Stop,'DUPLICATED_OR_INVALID_BATCH_ID'):
            m.select_batches(batches,['web_dev.inscripcions'])

    def test_existing_destination_conflicts_block_table_before_connect(self):
        with tempfile.TemporaryDirectory() as directory:
            root=Path(directory)
            source,sql=self.source(root,row('inscripcions',1,'new'))
            report=source/'delta_report.json'
            info=json.loads(report.read_text())
            info['by_table']={'web_dev.inscripcions':{'changed_existing':3}}
            report.write_text(json.dumps(info))
            package=root/'out'
            m.prepare(source,package,root,10)
            manifest=json.loads((package/'manifest.json').read_text())
            self.assertEqual(manifest['batches'][0]['unresolved_snapshot_conflicts'],3)
            fake=types.SimpleNamespace(
                connect=lambda **kw:(_ for _ in ()).throw(AssertionError('No SQL connection')),
                cursors=types.SimpleNamespace(DictCursor=object))
            env={'PRISMA_MIGRATION_DB_SOCKET':'','PRISMA_MIGRATION_DEV_APPROVED':'YES',
                 'PRISMA_MIGRATION_REVIEWED_DATA_APPROVED':'YES',
                 'PRISMA_MIGRATION_DB_HOST':'fake',
                 'PRISMA_MIGRATION_DB_USER':'test',
                 'PRISMA_MIGRATION_DB_PASSWORD':'fixture','PRISMA_MIGRATION_DB_SERVER_UUID':FAKE_SERVER_UUID}
            with patch.dict(os.environ,env),patch.dict(sys.modules,{'pymysql':fake}):
                with self.assertRaisesRegex(m.Stop,'UNRESOLVED_TABLE_AUTHORITY_CONFLICTS'):
                    m.process(package,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',0)

class TestDryRunExit(unittest.TestCase):
    def test_divergent_preview_is_no_go_with_counts(self):
        result={'review_required':True,'missing':2,'divergent':1,'inserted':0}
        with patch.object(m,'process',return_value=result),contextlib.redirect_stdout(io.StringIO()) as out:
            code=m.main(['--mode','dry-run','--bundle','/private/synthetic'])
        self.assertEqual(code,2)
        response=json.loads(out.getvalue())
        self.assertFalse(response['ok'])
        self.assertEqual((response['missing'],response['divergent']),(2,1))
    def test_cli_forwards_repeated_table_selection(self):
        with patch.object(m,'process',return_value={}) as process,contextlib.redirect_stdout(io.StringIO()):
            self.assertEqual(m.main(['--mode','dry-run','--bundle','/private/synthetic',
                                    '--only-table','web_dev.inscripcions',
                                    '--only-table','gestio_dev.informe_tutor']),0)
        self.assertEqual(process.call_args.kwargs['only_tables'],
                         ['web_dev.inscripcions','gestio_dev.informe_tutor'])

class TestExecutionInertValues(unittest.TestCase):
    def test_retired_intranet_batches_never_connect_even_with_old_or_tampered_maps(self):
        for schema in ('gestio_dev','web_dev','intra_dev'):
            for mode in ('apply','dry-run','verify'):
                for kind in ('CORE','REVIEW',None):
                    with self.subTest(schema=schema,mode=mode,kind=kind), tempfile.TemporaryDirectory() as tmp:
                        package=Path(tmp)
                        payload=json.dumps({'columns':['id','contrasenya'],'pk':['id'],
                                            'values':['1',"''"]})+'\n'
                        (package/'rows.jsonl').write_text(payload)
                        item={'id':1,'schema':schema,'table':'intranet','file':'rows.jsonl',
                              'sha256':m.sha(payload.encode()),'rows':1}
                        if kind is not None:item['kind']=kind
                        (package/'manifest.json').write_text(json.dumps({
                            'format':'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1','batches':[item]}))
                        connections=[]
                        fake=types.SimpleNamespace(connect=lambda **kw:connections.append(kw),
                            cursors=types.SimpleNamespace(DictCursor=object))
                        env={'PRISMA_MIGRATION_DB_SOCKET':'','PRISMA_MIGRATION_DB_HOST':'fake',
                             'PRISMA_MIGRATION_DB_USER':'test','PRISMA_MIGRATION_DB_PASSWORD':'fixture','PRISMA_MIGRATION_DB_SERVER_UUID':FAKE_SERVER_UUID,
                             'PRISMA_MIGRATION_DEV_APPROVED':'YES',
                             'PRISMA_MIGRATION_REVIEWED_DATA_APPROVED':'YES'}
                        with patch.dict(os.environ,env),patch.dict(sys.modules,{'pymysql':fake}), \
                             patch.object(m,'key_map',return_value={schema:{'intranet':['id']}}):
                            with self.assertRaisesRegex(m.Stop,'BATCH_TARGET_OUT_OF_SCOPE'):
                                m.process(package,mode,'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',0)
                        self.assertEqual(connections,[])

    def test_tampered_credentials_blocked_even_with_rehashed_package(self):
        for schema,table,column,error in (('intra_dev','usuaris','PASSWORD','CREDENTIAL_VALUE_NOT_INERT'),
                                   ('intra_dev','params','VALOR','CONFIG_VALUE_NOT_INERT')):
            with self.subTest(table=table), tempfile.TemporaryDirectory() as tmp:
                package=Path(tmp)
                payload=json.dumps({'columns':['ID',column],'pk':['ID'],
                                    'values':['1',"'must-not-be-written'"]})+'\n'
                (package/'rows.jsonl').write_text(payload)
                (package/'manifest.json').write_text(json.dumps({
                    'format':'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1',
                    'batches':[{'id':1,'schema':schema,'table':table,'kind':'REVIEW',
                                'file':'rows.jsonl','sha256':m.sha(payload.encode()),'rows':1}]}))
                storage={}
                fake=types.SimpleNamespace(connect=lambda **kw:FakeDB(storage,kw['database']),
                        cursors=types.SimpleNamespace(DictCursor=object))
                env={'PRISMA_MIGRATION_DB_SOCKET':'','PRISMA_MIGRATION_DB_HOST':'fake','PRISMA_MIGRATION_DB_USER':'test',
                     'PRISMA_MIGRATION_DB_PASSWORD':'fixture','PRISMA_MIGRATION_DB_SERVER_UUID':FAKE_SERVER_UUID}
                with patch.dict(os.environ,env),patch.dict(sys.modules,{'pymysql':fake}), \
                     patch.object(m,'key_map',return_value={schema:{table:['ID']}}):
                    with self.assertRaisesRegex(m.Stop,'BATCH_FAILED_REVIEW_PRIVATE_LOG'):
                        m.process(package,'dry-run',None,0)
                self.assertEqual(storage,{})
                log=(package/'batch_execution_log.jsonl').read_text()
                self.assertIn(error,log)
                self.assertNotIn('must-not-be-written',log)

if __name__=='__main__':unittest.main()
