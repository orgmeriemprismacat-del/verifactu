#!/usr/bin/env python3
"""Opt-in rehearsal of a private four-DB package on fresh local schemas.

Requires a network-none lab, pinned original SQL paths and a PREPARED package.
Restores up to 3 existing destination rows per delta table, preserves those rows,
then exercises full dry-run and apply/resume/readback of tables without conflicts.
Historical fiscal tables are excluded by the production batch allowlist.
This is a bounded destination sample, not a full destination data restoration.
"""
import collections,json,os,shutil,subprocess,tempfile,unittest,uuid
from pathlib import Path
from unittest.mock import patch
import additive_schema_runner as ddl
import dump_schema,nonfiscal_batch_runner as batch
import generate_private_commercial_delta as src
import prepare_idpag_sequence_schema as idguard
import prepare_gestio_estat_engine as eg

REQUIRED=('PRISMA_TEST_FOUR_DB_BUNDLE','PRISMA_TEST_FOUR_DB_SOURCES',
          'PRISMA_MIGRATION_DB_SOCKET','PRISMA_MYSQL_LAB_CONTAINER')
@unittest.skipUnless(all(os.getenv(k) for k in REQUIRED),'opt-in private sources and isolated lab required')
class PrivateFourDbMySQL(unittest.TestCase):
    def test_existing_destination_sample_and_resumable_safe_tables(self):
        import pymysql
        container=os.environ['PRISMA_MYSQL_LAB_CONTAINER']
        env={k:v for k,v in os.environ.items() if not k.startswith('DOCKER_')}
        info=json.loads(subprocess.run(['docker','--host=unix:///var/run/docker.sock','inspect',container],
            env=env,capture_output=True,text=True,check=True).stdout)[0]
        self.assertEqual(info['HostConfig']['NetworkMode'],'none')
        source=Path(os.environ['PRISMA_TEST_FOUR_DB_SOURCES'])
        original=Path(os.environ['PRISMA_TEST_FOUR_DB_BUNDLE'])
        for path in (source,original):batch.outside_repo(path)
        folder=tempfile.TemporaryDirectory(prefix='prisma-private-four-db-')
        self.addCleanup(folder.cleanup);root=Path(folder.name);bundle=root/'batches'
        # Copy only immutable package inputs; original journals are never reused
        # against another destination and the source package is not modified.
        manifest=json.loads((original/'manifest.json').read_text())
        bundle.mkdir(mode=0o700)
        shutil.copyfile(original/'manifest.json',bundle/'manifest.json')
        for item in manifest['batches']:
            if Path(item['file']).is_absolute() or '..' in Path(item['file']).parts:
                raise RuntimeError('UNSAFE_PRIVATE_BATCH_PATH')
            target=bundle/item['file'];target.parent.mkdir(parents=True,exist_ok=True,mode=0o700)
            shutil.copyfile(original/item['file'],target);target.chmod(0o600)
        socket=os.environ['PRISMA_MIGRATION_DB_SOCKET']
        server=pymysql.connect(unix_socket=socket,user='root',autocommit=True)
        mapping={key:'migration_lab_actual_'+uuid.uuid4().hex+'_'+key.removesuffix('_dev') for key in ('web_dev','gestio_dev','intra_dev')}
        files={'web_dev':'web_dev (5).sql','gestio_dev':'gestio_dev (5).sql','intra_dev':'intra_dev (2).sql'}
        connections={};stats={};proofs={};samples=collections.Counter()
        for logical,physical in mapping.items():
         with server.cursor() as cur:cur.execute('CREATE DATABASE '+ddl.ident(physical)+' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
         db=ddl.connection(physical);connections[logical]=db
         with db.cursor() as cur:
          cur.execute("SET SESSION time_zone='+00:00'")
          cur.execute("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO'")
          for sql in dump_schema.extract(source/files[logical]):cur.execute(sql)
         db.close();db=ddl.connection(physical);connections[logical]=db
         if logical in ('web_dev','intra_dev'):
          domain=logical.split('_')[0]
          contract=ddl.load_contract(domain)
          plan=ddl.plan(db,contract)
          if plan['review_required']:raise RuntimeError('STRUCTURE_REVIEW:'+logical)
          os.environ['PRISMA_MIGRATION_DBA_APPROVED']='YES'
          ddl.apply(db,contract,plan)
          stats[logical]={'operations':sum(x['state']=='PENDING' for x in plan['operations'])}
         if logical=='web_dev':
          plan=idguard.plan(db)
          idguard.apply(db,plan,writers_quiesced=True)
         if logical=='gestio_dev':
          plan=eg.plan(db)
          eg.apply(db,plan,writers_quiesced=True)
         with db.cursor() as cur:cur.execute("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO'")
         # Seed only a bounded sample of already-existing destination records. Fiscal
         # tables and runtime queues are never loaded. Source credential projection is inert.
         tables={entry['table'] for entry in manifest['batches'] if entry['schema']==logical}
         for table,row in src.dump_rows(source/files[logical],tables):
          if samples[(logical,table)]>=3:continue
          if logical=='gestio_dev' and table=='intranet':row['contrasenya']="''"
          if logical=='intra_dev' and table=='usuaris':row['PASSWORD']="''"
          if logical=='intra_dev' and table=='params':row['VALOR']="''"
          columns=list(row);values=[batch.decode_sql(row[c]) for c in columns]
          with db.cursor() as cur:
           cur.execute('INSERT INTO '+ddl.ident(table)+' ('+','.join(batch.safe_identifier(c) for c in columns)+') VALUES ('+','.join(['%s']*len(columns))+')',values)
          samples[(logical,table)]+=1
         # Full sorted sample readback hash per table, kept private; verify unchanged later.
         for table in tables:
          with db.cursor() as cur:
           cur.execute('SELECT * FROM '+ddl.ident(table))
           rows=cur.fetchall()
          proofs[(logical,table)]=rows
         print(json.dumps({'prepared_lab_schema':logical,'sample_rows':sum(n for (s,t),n in samples.items() if s==logical)}),flush=True)
        result={'initial_existing_rows_sampled':sum(samples.values()),'sample_scope':'up to 3 preexisting destination rows per delta table; not a full destination restore','schema':stats}
        result['dry_run']=batch.process(bundle,'dry-run',None,0,lab_schema_map=mapping)
        conflicts=manifest['unresolved_source_vs_dest_conflicts']
        selected=sorted({x['schema']+'.'+x['table'] for x in manifest['batches'] if not conflicts.get(x['schema']+'.'+x['table'],0)})
        with patch.dict(os.environ,{'PRISMA_MIGRATION_DEV_APPROVED':'YES','PRISMA_MIGRATION_REVIEWED_DATA_APPROVED':'YES'}):
         result['partial_apply']=batch.process(bundle,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',3,lab_schema_map=mapping,only_tables=selected)
         result['resume_apply']=batch.process(bundle,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',0,lab_schema_map=mapping,only_tables=selected)
        result['verify']=batch.process(bundle,'verify',None,0,lab_schema_map=mapping,only_tables=selected)
        for (logical,table),rows in proofs.items():
         db=connections[logical]
         pk=batch.key_map(Path(__file__).resolve().parent)[logical][table]
         for row in rows:
          with db.cursor() as cur:
           cur.execute('SELECT * FROM '+ddl.ident(table)+' WHERE '+' AND '.join(batch.safe_identifier(c)+'=%s' for c in pk),[row[c] for c in pk])
           if cur.fetchone()!=row:raise RuntimeError('PREEXISTING_SAMPLE_CHANGED')
        result['preexisting_sample_unchanged']=True
        result['local_lab_only']=True
        result['no_student_payment_or_fiscal_rows_imported']=True
        result['selected_tables']=selected
        self.assertEqual(result['dry_run']['missing'],manifest['total_rows'])
        self.assertEqual(result['verify']['divergent'],0)
        self.assertTrue(result['verify']['all_selected_batches_visited'])
        self.assertTrue(result['preexisting_sample_unchanged'])
        self.assertEqual(result['verify']['already_present'],result['verify']['selected_row_count'])
        if conflicts:self.assertTrue(result['verify']['review_required'])
        print(json.dumps({'status':'PASS','sample_rows_preserved':sum(samples.values()),'selected_tables':len(selected),'rows_verified':result['verify']['already_present']}))
        for db in connections.values():db.close()
        server.close()

if __name__=='__main__':unittest.main()
