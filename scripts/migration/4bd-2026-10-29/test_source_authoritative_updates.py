#!/usr/bin/env python3
"""Synthetic contract and row-CAS tests; no connection or real source data."""
import copy
import hashlib
import json
import os
from pathlib import Path
import re
import sys
import tempfile
import types
import unittest
from unittest.mock import patch

sys.path.insert(0,str(Path(__file__).parent))
import nonfiscal_batch_runner as runner
import source_authoritative_updates as updates
import prepare_private_authoritative_updates as producer
from test_nonfiscal_batch_runner import FakeDB, FakeCursor, FAKE_SERVER_UUID


class ContractTests(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory();self.addCleanup(self.temp.cleanup)
        self.root=Path(self.temp.name);self.bundle=self.root/'bundle';self.bundle.mkdir()
        self.manifest=self.bundle/'manifest.json';self.manifest.write_text('{}')
        sources={key:{'sha256':hashlib.sha256(key.encode()).hexdigest()} for key in updates.INPUT_KEYS}
        self.pins=self.root/'pins.json';self.pins.write_text(json.dumps({'sources':sources}))
        self.document={'format':updates.FORMAT,'decision_id':'C37',
            'source_authority':updates.AUTHORITY,
            'batch_manifest_sha256':hashlib.sha256(self.manifest.read_bytes()).hexdigest(),
            'source_paths':{key:str(self.root/(key+'.sql')) for key in updates.INPUT_KEYS},
            'source_snapshots':{key:item['sha256'] for key,item in sources.items()},
            'implementation_sha256':{'synthetic':'a'*64},
            'rows':[{'schema':'web_dev','table':'inscripcions','columns':['ID','IDPAG','NOM'],
                     'pk':['ID'],'before_values':['1','444',"'old'"],
                     'after_values':['1','444',"'new'"],'update_columns':['NOM']}]}
        for target,value in ((updates,'PINS'),):
            manager=patch.object(target,value,self.pins);manager.start();self.addCleanup(manager.stop)
        for manager in (patch.object(updates,'implementation',return_value={'synthetic':'a'*64}),
                        patch.object(runner,'key_map',return_value={'web_dev':{'inscripcions':['ID']}})):
            manager.start();self.addCleanup(manager.stop)
        self.plan=self.root/'plan.json'

    def write(self,document=None,raw=None):
        payload=raw if raw is not None else json.dumps(document or self.document).encode()
        self.plan.write_bytes(payload);os.chmod(self.plan,0o600)
        return hashlib.sha256(payload).hexdigest()

    def test_validates_and_reconstructs_before_accepting_external_sha(self):
        digest=self.write()
        with patch.object(producer,'reconstruct',return_value=copy.deepcopy(self.document)) as rebuild:
            result=updates.load(self.plan,digest,self.bundle)
        self.assertEqual(result.grouped_records()['web_dev.inscripcions'],self.document['rows'])
        self.assertEqual(rebuild.call_args.kwargs['only_tables'],['web_dev.inscripcions'])
        result.assert_unchanged()

    def test_reconstruction_rejects_manually_edited_source_literals(self):
        digest=self.write();different=copy.deepcopy(self.document)
        different['rows'][0]['after_values'][2]="'invented'"
        with patch.object(producer,'reconstruct',return_value=different):
            with self.assertRaisesRegex(updates.Stop,'RECONSTRUCTION_DIFFERS'):
                updates.load(self.plan,digest,self.bundle)

    def test_external_sha_is_required_and_must_match(self):
        self.write()
        for value in (None,'wrong','0'*64):
            with self.assertRaises(updates.Stop):updates.load(self.plan,value,self.bundle)

    def test_duplicate_json_key_refused_even_with_approved_file_hash(self):
        digest=self.write(raw=b'{"format":"injected",'+json.dumps(self.document).encode()[1:])
        with self.assertRaisesRegex(updates.Stop,'DUPLICATE_JSON_KEY'):
            updates.load(self.plan,digest,self.bundle)

    def test_plan_symlink_and_symlink_ancestor_refused(self):
        digest=self.write();link=self.root/'link.json';link.symlink_to(self.plan)
        with self.assertRaisesRegex(updates.Stop,'SYMLINK_REFUSED'):
            updates.load(link,digest,self.bundle)
        alias=self.root/'alias';alias.symlink_to(self.root,target_is_directory=True)
        with self.assertRaisesRegex(updates.Stop,'SYMLINK_REFUSED'):
            updates.load(alias/self.plan.name,digest,self.bundle)

    def test_plan_requires_private_file_mode_and_detects_execution_drift(self):
        digest=self.write();os.chmod(self.plan,0o644)
        with self.assertRaisesRegex(updates.Stop,'PRIVATE_MODE_REQUIRED'):
            updates.load(self.plan,digest,self.bundle)
        os.chmod(self.plan,0o600)
        proof=updates.Plan(self.document,digest,self.plan)
        self.plan.write_bytes(b'{}')
        with self.assertRaisesRegex(updates.Stop,'CHANGED_DURING_EXECUTION'):proof.assert_unchanged()
        with self.assertRaisesRegex(runner.Stop,'CHANGED_DURING_EXECUTION'):runner.check_source_update_plan(proof)

    def test_original_snapshot_code_bundle_and_authority_pins(self):
        for key,value in (('source_authority','DEV'),('decision_id','other'),
                          ('source_snapshots',{}),('implementation_sha256',{}),
                          ('batch_manifest_sha256','0'*64)):
            document=copy.deepcopy(self.document);document[key]=value
            with self.subTest(key=key),self.assertRaises(updates.Stop):updates.validate_document(document,self.bundle)

    def test_pk_idpag_secrets_permissions_cannot_be_updated(self):
        for column in ('ID','IDPAG','PASSWORD','VALOR','ROLS','PERMISSION','API_TOKEN'):
            document=copy.deepcopy(self.document);record=document['rows'][0]
            if column not in record['columns']:
                record['columns'].append(column);record['before_values'].append("'old'");record['after_values'].append("'old'")
            offset=record['columns'].index(column);record['after_values'][offset]="'changed'"
            record['after_values'][2]=record['before_values'][2];record['update_columns']=[column]
            with self.subTest(column=column),self.assertRaisesRegex(updates.Stop,'PROTECTED_COLUMN'):
                updates.validate_document(document,self.bundle)

    def test_runtime_fiscal_invoice_config_and_acl_tables_outside_narrow_scope(self):
        for schema,table in (('sif_dev','factura'),('gestio_dev','factures'),('web_dev','params'),
                             ('web_dev','web_sif_integration_outbox'),('intra_dev','usuaris')):
            document=copy.deepcopy(self.document);document['rows'][0].update(schema=schema,table=table)
            with self.subTest(table=table),self.assertRaisesRegex(updates.Stop,'TARGET_OUT_OF_SCOPE'):
                updates.validate_document(document,self.bundle)

    def test_duplicate_keys_changed_column_lies_and_non_scalar_layout_refused(self):
        cases=[]
        duplicate=copy.deepcopy(self.document);duplicate['rows']*=2;cases.append(duplicate)
        wrong=copy.deepcopy(self.document);wrong['rows'][0]['update_columns']=['IDPAG'];cases.append(wrong)
        wrong=copy.deepcopy(self.document);wrong['rows'][0]['pk']=[{}];cases.append(wrong)
        wrong=copy.deepcopy(self.document);wrong['rows'][0]['after_values'][2]={};cases.append(wrong)
        for document in cases:
            with self.assertRaises(updates.Stop):updates.validate_document(document,self.bundle)


class RowCursor:
    def __init__(self,row):self.row=dict(row);self.result=None;self.updates=[];self.rowcount=0
    def execute(self,sql,parameters):
        if sql.startswith('SELECT *'):
            self.result=dict(self.row) if self.row else None
        elif sql.startswith('UPDATE '):
            self.updates.append((sql,parameters))
            columns=re.findall(r'`([^`]+)`=%s',sql.split(' WHERE ')[0])
            for column,value in zip(columns,parameters):self.row[column]=value
            if '`runtime_stamp`=`runtime_stamp`' not in sql:self.row['runtime_stamp']='changed'
            self.rowcount=1
        else:raise AssertionError('Unexpected synthetic SQL')
    def fetchone(self):return self.result


class RowCASTests(unittest.TestCase):
    def setUp(self):
        self.record={'columns':['ID','IDPAG','NOM'],'pk':['ID'],
                     'before_values':['1','444',"'old'"],'after_values':['1','444',"'new'"],
                     'update_columns':['NOM']}
        self.row={'ID':1,'IDPAG':444,'NOM':'old','runtime_stamp':'preserved',
                  'runtime_revision':9,'runtime_blob':b'\x00\x01\xff'}
    def invoke(self,cursor,mode):
        return runner.source_update_row(cursor,'inscripcions',self.record,mode,{},set(self.row),['runtime_stamp'])
    def test_selective_update_preserves_binary_runtime_and_automatic_timestamp(self):
        cur=RowCursor(self.row)
        self.assertEqual(self.invoke(cur,'apply'),'updated')
        self.assertEqual(cur.row,{**self.row,'NOM':'new'})
        self.assertEqual(len(cur.updates),1)
        self.assertNotIn('`IDPAG`=',cur.updates[0][0])
        self.assertEqual(self.invoke(cur,'apply'),'already')
        self.assertEqual(len(cur.updates),1)
    def test_third_state_missing_and_verify_before_never_issue_update(self):
        for current,mode,code in (({**self.row,'NOM':'later'},'apply','BEFORE_IMAGE_CHANGED'),
                                  ({},'apply','ROW_ABSENT'),(self.row,'verify','NOT_YET_APPLIED')):
            cur=RowCursor(current)
            with self.subTest(code=code),self.assertRaisesRegex(runner.Stop,code):self.invoke(cur,mode)
            self.assertEqual(cur.updates,[])
    def test_dry_run_distinguishes_pending_third_state_and_absent(self):
        for current,expected in ((self.row,'pending'),({**self.row,'NOM':'later'},'divergent'),({},'missing')):
            cur=RowCursor(current);self.assertEqual(self.invoke(cur,'dry-run'),expected);self.assertEqual(cur.updates,[])


class ScopeCursor(FakeCursor):
    def execute(self,sql,params=()):
        if sql.startswith('SELECT COLUMN_NAME, DATA_TYPE, DATETIME_PRECISION'):
            self.results=[{'COLUMN_NAME':name,'DATA_TYPE':kind,'DATETIME_PRECISION':None}
                          for name,kind in (('ID','int'),('IDPAG','int'),('NOM','varchar'))]
        elif sql.startswith('SELECT COLUMN_NAME, EXTRA, GENERATION_EXPRESSION'):
            self.results=[{'COLUMN_NAME':name,'EXTRA':'','GENERATION_EXPRESSION':''}
                          for name in ('ID','IDPAG','NOM')]
        elif sql.startswith('SELECT *'):
            row=self.db.pending.get(int(params[0]),self.db.store.get(int(params[0])))
            self.results=[dict(row)] if row is not None else []
        elif sql.startswith('UPDATE '):
            key=int(params[-1]);row=dict(self.db.pending.get(key,self.db.store.get(key)))
            row['NOM']=params[0];self.db.pending[key]=row;self.rowcount=1;self.results=[]
        else:super().execute(sql,params)


class ScopeDB(FakeDB):
    def cursor(self):return ScopeCursor(self)


class ScopeTests(unittest.TestCase):
    def test_selected_source_updates_complete_while_protected_configuration_stays_review(self):
        with tempfile.TemporaryDirectory() as tmp:
            bundle=Path(tmp);manifest=bundle/'manifest.json'
            manifest.write_text(json.dumps({'format':'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1',
                'batches':[],'unresolved_source_vs_dest_conflicts':{'web_dev.inscripcions':1,'web_dev.params':3}}))
            document={'batch_manifest_sha256':runner.sha(manifest.read_bytes()),
                'source_authority':updates.AUTHORITY,'decision_id':'C37',
                'source_snapshots':{},'implementation_sha256':{},
                'rows':[{'schema':'web_dev','table':'inscripcions','columns':['ID','IDPAG','NOM'],
                         'pk':['ID'],'before_values':['1','444',"'old'"],
                         'after_values':['1','444',"'new'"],'update_columns':['NOM']}]}
            plan=updates.Plan(document,'a'*64);storage={1:{'ID':1,'IDPAG':444,'NOM':'old'}}
            fake=types.SimpleNamespace(connect=lambda **kw:ScopeDB(storage,kw['database']),
                                       cursors=types.SimpleNamespace(DictCursor=object))
            env={'PRISMA_MIGRATION_DB_SOCKET':'','PRISMA_MIGRATION_DEV_APPROVED':'YES',
                 'PRISMA_MIGRATION_REVIEWED_DATA_APPROVED':'YES','PRISMA_MIGRATION_DB_HOST':'synthetic',
                 'PRISMA_MIGRATION_DB_USER':'synthetic','PRISMA_MIGRATION_DB_PASSWORD':'synthetic',
                 'PRISMA_MIGRATION_DB_SERVER_UUID':FAKE_SERVER_UUID}
            with patch.dict(os.environ,env),patch.dict(sys.modules,{'pymysql':fake}), \
                    patch.object(runner,'load_source_update_plan',return_value=plan), \
                    patch.object(runner,'key_map',return_value={'web_dev':{'inscripcions':['ID']}}):
                def run(mode):return runner.process(bundle,mode,'APPLY_REVIEWED_NONFISCAL_SOURCE_UPDATES',0,
                    update_plan=bundle/'reviewed.json',expected_update_plan_sha256='a'*64)
                preview=run('dry-run')
                self.assertEqual((preview['pending_updates'],preview['unresolved_snapshot_conflict_rows']),(1,4))
                self.assertTrue(preview['selected_review_required'])
                applied=run('apply');replayed=run('apply');verified=run('verify')
            self.assertEqual((applied['updated'],replayed['updated'],verified['updated']),(1,0,0))
            for result in (applied,replayed,verified):
                self.assertEqual(result['verified_matching_snapshot_conflict_rows'],1)
                self.assertEqual(result['unresolved_snapshot_conflict_rows'],3)
                self.assertEqual(result['selected_unresolved_snapshot_conflict_rows'],0)
                self.assertFalse(result['selected_review_required']);self.assertTrue(result['review_required'])
            self.assertEqual(storage,{1:{'ID':1,'IDPAG':444,'NOM':'new'}})


if __name__=='__main__':unittest.main()
