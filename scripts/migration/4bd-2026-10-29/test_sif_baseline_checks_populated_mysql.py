#!/usr/bin/env python3
"""Durable original-data component proof for latest registered-baseline CHECKs.

Prepare a NEW95-table lab, copy ONLY already source-verified original fund/party
columns from the retained C20 component, and parse923 original provenance rows.
The C20 source lab is SELECT-only. No original invoice/payment objects are made.
Named detached PHP and prepare/launch/collect stages preserve evidence if the
host loses its process. No product executor or migration ledger is introduced.
"""
import argparse
import collections
import datetime
import json
import hashlib
import os
from pathlib import Path
import re
import subprocess
import tempfile
import time
import uuid

import additive_schema_runner as ddl
import dump_schema
import generate_private_commercial_delta as source
import private_io
from test_private_four_db_support import ordered_readback,typed_cell
from test_sif_populated_remaining_ddl_mysql import typed_source_value

HERE=Path(__file__).resolve().parent
REPO=HERE.parents[2]
PRIVATE=Path('/workspace/work/migration-1410')
EXPECTED={'enrollment_fund_movement':12930,'commercial_operation_party':118484,'enrollment_fund_movement_provenance':923}
UUID='d81e3c67-d3ea-11f1-887a-3ccf5d64db1f'
CONTAINER='migration-lab-additive19-8040'
MIGRATION='2026_10_30_000002_reconcile_registered_baseline_checks.sql'

PHP=r'''<?php
declare(strict_types=1);umask(0077);
$i=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);require $i['repo'].'/sif/src/autoload.php';
if(preg_match('/^migration_lab_bcheck21_[a-f0-9]{32}$/D',$i['schema'])!==1)throw new RuntimeException('NEW_ISOLATED_COMPONENT_REQUIRED');
$db=new PDO('mysql:unix_socket='.$i['socket'].';dbname='.$i['schema'].';charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
if($db->query('SELECT @@server_uuid AS uuid,VERSION() AS version,@@skip_networking AS isolated,@@foreign_key_checks AS fk')->fetch(PDO::FETCH_ASSOC)!==['uuid'=>$i['uuid'],'version'=>'8.0.40','isolated'=>1,'fk'=>1])throw new RuntimeException('ISOLATED_CONSTRAINED_LAB_REQUIRED');
// Prerequisites are the same original source57/58 adapters, without a runner or
// ledger. They preserve original columns and do not infer historical scopes.
$manifest=json_decode(file_get_contents($i['repo'].'/sif/src/Database/sif-baseline-check-contracts.json'),true,512,JSON_THROW_ON_ERROR);
$scope=new \Prisma\Sif\Database\UsocFundScopeMigrationGuard();$scopePath=$i['repo'].'/sif/database/migrations/'.\Prisma\Sif\Database\UsocFundScopeMigrationGuard::MIGRATION;
$remaining=new \Prisma\Sif\Database\StructureRemainingPrefixGuard();$selected=json_decode(file_get_contents($i['repo'].'/scripts/migration/structure-2026-10-29/sif_dev/pending_current.json'),true,512,JSON_THROW_ON_ERROR);$selected=array_column($selected['files'],'migration_file');
$db->exec($scope->executionSql($db,$scopePath));$scope->assertAfter($db);
$partyPath=$i['repo'].'/sif/database/migrations/2026_10_26_000002_uc087_academic_participant_capacity.sql';$db->exec($remaining->executionSql($db,$partyPath,$selected));$remaining->assertAfter($db,$partyPath,$selected);
foreach($manifest['checks']as$c)if($c['name']==='chk_usoc_lifecycle_operation')$db->exec($c['add_sql']);
$guard=new \Prisma\Sif\Database\SifBaselineCheckReconciliationGuard();$path=$i['repo'].'/sif/database/migrations/'.\Prisma\Sif\Database\SifBaselineCheckReconciliationGuard::MIGRATION;
$before=$guard->inspect($db);if($before['present_count']!==1||$before['missing_count']!==52)throw new RuntimeException('EXACT_EXISTING_OPERATION_AND52_MISSING_REQUIRED');
$actions=$guard->executionStatements($db,$path);if(count($actions)!==19)throw new RuntimeException('EXACT19_TABLE_GROUPS_REQUIRED');
$adds=0;foreach($actions as$sql){if(!str_starts_with($sql,'ALTER TABLE ')||preg_match('/\b(?:DROP|TRUNCATE|GRANT|REVOKE)\b/i',$sql))throw new RuntimeException('ADD_ONLY_GROUP_REQUIRED');$adds+=substr_count($sql,'ADD CONSTRAINT');$db->exec($sql);}
$guard->assertAfter($db,$path);$after=$guard->inspect($db);if($adds!==52||$after['present_count']!==53||$guard->executionStatements($db,$path)!==[])throw new RuntimeException('INCOMPLETE_OR_NONIDEMPOTENT_BASELINE');
$r=['status'=>'PASS','php_version'=>PHP_VERSION,'baseline_checks_before'=>1,'baseline_checks_after'=>53,'baseline_checks_added'=>52,'table_groups_executed'=>19,'replay_ddl_count'=>0,'prerequisite_source57_58_alters'=>2,'fixture_existing_operation_check'=>1,'canonical_ledger_rows_written'=>0,'canonical_runner_claimed'=>false,'post_fixture_row_dml'=>0,'fiscal_services_invoked'=>false];
$t=tempnam($i['private'],'.native-');chmod($t,0600);$f=fopen($t,'wb');$raw=json_encode($r,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";if(fwrite($f,$raw)!==strlen($raw))throw new RuntimeException('SHORT_WRITE');fflush($f);if(function_exists('fsync'))fsync($f);fclose($f);rename($t,$i['private'].'/native-result.json');echo json_encode($r,JSON_THROW_ON_ERROR),PHP_EOL;
'''


def write(path,value):
    temp=path.parent/('.'+path.name+'.'+uuid.uuid4().hex);private_io.write(temp,json.dumps(value,indent=2)+'\n');os.replace(temp,path)


def environment():
    return {k:v for k,v in os.environ.items() if k not in ('DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH')}


def connection(schema=None):
    import pymysql
    db=pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'],user='root',database=schema,autocommit=True,charset='utf8mb4',cursorclass=pymysql.cursors.DictCursor)
    with db.cursor()as c:
        c.execute('SELECT @@server_uuid AS uuid,VERSION() AS version,@@skip_networking AS isolated');assert c.fetchone()=={'uuid':UUID,'version':'8.0.40','isolated':1}
        c.execute("SET SESSION time_zone='+00:00'")
    return db


def pins():
    paths=[Path(__file__),HERE/'test_sif_populated_remaining_ddl_mysql.py',HERE/'test_private_four_db_support.py',HERE/'generate_private_commercial_delta.py',HERE/'nonfiscal_batch_runner.py',HERE/'dump_schema.py',HERE/'private_io.py',REPO/'sif/src/autoload.php',
     *(REPO/'sif/src/Database'/p for p in ['SifBaselineCheckReconciliationGuard.php','sif-baseline-check-contracts.json','DirectTriggerMetadataVisibility.php','UsocFundScopeMigrationGuard.php','StructureRemainingPrefixGuard.php','StructureIntermediatePrefixGuard.php','StructureCanonicalCreateContract.php','structure-canonical-parent-contracts.json','structure-remaining-prefix-contracts.json','structure-intermediate-prefix-contracts.json','Uc010GovernancePrefixRecoveryGuard.php']),
     HERE/'sif_dev/07_baseline_checks_preflight_readonly.sql',*sorted((REPO/'sif/database/migrations').glob('*.sql'))]
    return {str(p):source.sha256(p)for p in paths}


def prepare(args):
    original=private_io.outside(Path(os.environ['PRISMA_TEST_FOUR_DB_SOURCES'])/'sif_dev (5).sql');assert source.sha256(original)=='5545d753b09a17e9583bcef80772de80678bcb12e1975dc5681325f93fddf7a8'
    prior_path=private_io.outside(Path(args.prior_component_result));prior=json.loads(prior_path.read_text());assert prior['status']=='PASS'and prior['total_original_data_rows_loaded']==131414 and prior['source_sif_sha256']==source.sha256(original)
    assert prior['private_original_fingerprints_before']==prior['private_original_fingerprints_after'];assert re.fullmatch('migration_lab_[a-z0-9_]+',prior['schema'])
    prior_meta=json.loads((private_io.outside(Path(prior['private_dir']))/'private-before-preservation.json').read_text())['metadata'];columns={t:[c['COLUMN_NAME']for c in prior_meta['columns'][t]]for t in EXPECTED if t!='enrollment_fund_movement_provenance'}
    private=Path(tempfile.mkdtemp(prefix='baseline-check-populated21-',dir=PRIVATE));private.chmod(0o700);freeze=pins();write(private/'code-freeze-before.json',freeze)
    admin=connection();schema='migration_lab_bcheck21_'+uuid.uuid4().hex
    with admin.cursor()as c:c.execute('CREATE DATABASE '+ddl.ident(schema)+' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
    admin.close();db=connection(schema);old=connection(prior['schema']);before_source={t:ordered_readback(old,t,['ID'],columns=columns[t])for t in columns};assert before_source==prior['private_original_fingerprints_after']
    definitions=dump_schema.extract(original);assert len(definitions)==307
    with db.cursor()as c:
        c.execute("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO'")
        for sql in definitions:c.execute(sql)
        c.execute('SELECT COLUMN_NAME,COLUMN_TYPE,DATA_TYPE,NUMERIC_SCALE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s ORDER BY ORDINAL_POSITION',['enrollment_fund_movement_provenance']);meta={x['COLUMN_NAME']:x for x in c.fetchall()};columns['enrollment_fund_movement_provenance']=list(meta)
    write(private/'fixture-context.json',{'schema':schema,'source_schema':prior['schema'],'prior_component_result_sha256':source.sha256(prior_path),'source_sif_sha256':source.sha256(original),'private':str(private),'repo':str(REPO),'socket':os.environ['PRISMA_MIGRATION_DB_SOCKET'],'uuid':UUID,'columns':columns})
    batches=0
    with db.cursor()as c:
        c.execute('SET SESSION FOREIGN_KEY_CHECKS=0')
        try:
            for table in ('enrollment_fund_movement','commercial_operation_party'):
                previous=None;copied=0
                while True:
                    with old.cursor()as r:
                        if previous is None:r.execute('SELECT ID FROM '+ddl.ident(table)+' ORDER BY ID LIMIT 1000')
                        else:r.execute('SELECT ID FROM '+ddl.ident(table)+' WHERE ID>%s ORDER BY ID LIMIT 1000',[previous])
                        ids=[x['ID']for x in r.fetchall()]
                    if not ids:break
                    projection=','.join(ddl.ident(k)for k in columns[table]);marks=','.join(['%s']*len(ids))
                    c.execute('INSERT INTO '+ddl.ident(table)+' ('+projection+') SELECT '+projection+' FROM '+ddl.ident(prior['schema'])+'.'+ddl.ident(table)+' WHERE ID IN ('+marks+') ORDER BY ID',ids)
                    copied+=len(ids);previous=ids[-1];batches+=1;write(private/('load-'+str(batches).zfill(4)+'.json'),{'table':table,'copied':copied,'row_updates':0})
                assert copied==EXPECTED[table]
            buffer=[];count=0;provenance_digest=hashlib.sha256(json.dumps(tuple(meta),ensure_ascii=False).encode('utf8')+b'\n');last_provenance_id=None
            insert='INSERT INTO enrollment_fund_movement_provenance('+','.join(ddl.ident(k)for k in columns['enrollment_fund_movement_provenance'])+') VALUES('+','.join(['%s']*len(meta))+')'
            for table,row in source.dump_rows(original,{'enrollment_fund_movement_provenance'}):
                assert tuple(row)==tuple(meta);values=tuple(typed_source_value(row[k],meta[k])for k in meta);key=values[columns[table].index('ID')];assert last_provenance_id is None or key>last_provenance_id;last_provenance_id=key
                raw=json.dumps([typed_cell(v)for v in values],ensure_ascii=False,separators=(',',':')).encode('utf8');provenance_digest.update(len(raw).to_bytes(8,'big'));provenance_digest.update(raw)
                buffer.append(values);count+=1
                if len(buffer)==200:c.executemany(insert,buffer);buffer.clear();batches+=1;write(private/('load-'+str(batches).zfill(4)+'.json'),{'table':table,'loaded':count,'row_updates':0})
            if buffer:c.executemany(insert,buffer);batches+=1;write(private/('load-'+str(batches).zfill(4)+'.json'),{'table':'enrollment_fund_movement_provenance','loaded':count,'row_updates':0})
            assert count==923
        finally:c.execute('SET SESSION FOREIGN_KEY_CHECKS=1')
    original_fingerprints={t:ordered_readback(db,t,['ID'],columns=columns[t])for t in EXPECTED};assert all(original_fingerprints[t]==before_source[t]for t in before_source)
    assert {t:d['rows']for t,d in original_fingerprints.items()}==EXPECTED
    assert original_fingerprints['enrollment_fund_movement_provenance']=={'rows':923,'sha256':provenance_digest.hexdigest()}
    assert before_source=={t:ordered_readback(old,t,['ID'],columns=columns[t])for t in before_source}
    with db.cursor()as c:
        c.execute((HERE/'sif_dev/07_baseline_checks_preflight_readonly.sql').read_text());diagnostic=list(c.fetchall());assert len(diagnostic)==53
        c.execute('SELECT TABLE_NAME,AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME');counters={x['TABLE_NAME']:x['AUTO_INCREMENT']for x in c.fetchall()}
        c.execute('SELECT COUNT(*)AS n FROM sif_schema_migration');assert c.fetchone()['n']==0
    write(private/'before.json',{'original_fingerprints':original_fingerprints,'counters':counters,'full53_diagnostics':diagnostic,'prior_component_unchanged':True})
    ctx=json.loads((private/'fixture-context.json').read_text());ctx.update({'phase':'PREPARED','batch_checkpoints':batches,'expected':EXPECTED,'before_file':str(private/'before.json'),'code_freeze':freeze});write(private/'context.json',ctx)
    print(json.dumps({'phase':'PREPARED','context':str(private/'context.json'),'rows':EXPECTED,'violating_counts':{x['CHECK_NAME']:x['VIOLATING_ROWS']for x in diagnostic if x['VIOLATING_ROWS']}}),flush=True);db.close();old.close();return private/'context.json'


def launch(context):
    ctx=json.loads(private_io.outside(Path(context)).read_text());private=Path(ctx['private']);assert pins()==ctx['code_freeze'];before=json.loads(Path(ctx['before_file']).read_text());assert all(x['VIOLATING_ROWS']==0 for x in before['full53_diagnostics']),'DIVERGENT_ORIGINAL_DATA_REVIEW_NO90_EXECUTION'
    script=private/'native.php';private_io.write(script,PHP);params=private/'input.json';private_io.write(params,json.dumps(ctx));name='migration-baseline-checks21-'+uuid.uuid4().hex[:12];ctx['container_name']=name;write(private/'native-launch-context.json',ctx)
    command=['docker','--host=unix:///var/run/docker.sock','run','-d','--name',name,'--network=none','--user',str(os.getuid())+':'+str(os.getgid()),'--read-only','--cap-drop=ALL','--security-opt=no-new-privileges',
     '--mount','type=bind,src='+str(REPO)+',dst='+str(REPO)+',readonly','--mount','type=bind,src='+str(private)+',dst='+str(private),'--mount','type=bind,src='+str(Path(ctx['socket']).parent)+',dst='+str(Path(ctx['socket']).parent)+',readonly','verifactu-php:8.4','php',str(script),str(params)]
    subprocess.run(command,env=environment(),capture_output=True,text=True,check=True);print(json.dumps({'phase':'LAUNCHED','container_name':name,'context':str(private/'native-launch-context.json')}),flush=True);return private/'native-launch-context.json'


def collect(context):
    ctx=json.loads(private_io.outside(Path(context)).read_text());private=Path(ctx['private']);name=ctx['container_name'];docker=['docker','--host=unix:///var/run/docker.sock']
    while True:
        state=json.loads(subprocess.run(docker+['inspect','--format','{{json .State}}',name],env=environment(),capture_output=True,text=True,check=True).stdout)
        if not state['Running']:break
        time.sleep(1)
    write(private/'native-state.json',{'container_name':name,'exit_code':state['ExitCode'],'oom_killed':state['OOMKilled']});logs=subprocess.run(docker+['logs',name],env=environment(),capture_output=True,text=True);private_io.write(private/'native.log',logs.stdout+logs.stderr);assert state['ExitCode']==0,'NATIVE_FAILED_REVIEW_PRIVATE_LOG'
    native=json.loads((private/'native-result.json').read_text());assert native['status']=='PASS';db=connection(ctx['schema']);before=json.loads(Path(ctx['before_file']).read_text());after={t:ordered_readback(db,t,['ID'],columns=ctx['columns'][t])for t in EXPECTED};assert after==before['original_fingerprints']
    with db.cursor()as c:
        c.execute((HERE/'sif_dev/07_baseline_checks_preflight_readonly.sql').read_text());diagnostic=list(c.fetchall());assert len(diagnostic)==53 and all(x['VIOLATING_ROWS']==0 for x in diagnostic)
        c.execute('SELECT TABLE_NAME,AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME');assert {x['TABLE_NAME']:x['AUTO_INCREMENT']for x in c.fetchall()}==before['counters']
        c.execute("SELECT COUNT(*) AS n FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND CONSTRAINT_TYPE='CHECK'");assert c.fetchone()['n']==54
        for table in ['sif_schema_migration','fiscal_sequence','fiscal_chain_state','factura','payment_transaction']:
            c.execute('SELECT COUNT(*) AS n FROM '+ddl.ident(table));assert c.fetchone()['n']==0
    assert pins()==ctx['code_freeze'];write(private/'code-freeze-after.json',pins());write(private/'after.json',{'original_fingerprints':after,'full53_diagnostics':diagnostic,'lab_counters_preserved':True});result={'status':'PASS','format':'PRISMA_BASELINE53_ORIGINAL132337_COMPONENT_V1','completed_at_utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'private':str(private),'schema':ctx['schema'],'source_sha256':'5545d753b09a17e9583bcef80772de80678bcb12e1975dc5681325f93fddf7a8','original_rows':EXPECTED,'total_original_rows':sum(EXPECTED.values()),'all_original_cells_preserved':True,'source_C20_component_read_only_unchanged':True,'baseline_checks_before':1,'baseline_checks_after':53,'new_baseline_checks':52,'atomic_table_groups':19,'total_checks_after':54,'existing_fund_scope_preserved':True,'diagnostic_predicates':53,'all_diagnostic_violating_counts_zero':True,'lab_auto_increment_counters_preserved':True,'code_source_pins_unchanged':True,'canonical_source_count':148,'ledger_rows_written':0,'canonical_runner_claimed':False,'row_dml_after_fixture':0,'full95_data_restore_or_global_orphan_validation_claimed':False,'native_exit_code':state['ExitCode'],'private_native_result':native,'private_original_fingerprints_before':before['original_fingerprints'],'private_original_fingerprints_after':after,'limits':['Fund/party original columns reused from a source-verified C20 lab; provenance923 parsed from the pinned original source. No original C20 row or receipt was changed.','Only original fund/provenance and inert party rows are restored; old financial FK-parent datasets remain unrestored, so no global original FK-orphan zero is claimed.','This component does not record a canonical migration ledger; full-prefix90 evidence is independent.']};write(private/'result.json',result)
    print(json.dumps({'phase':'PASS','result':str(private/'result.json'),'original_rows':EXPECTED,'new_checks':52,'table_groups':19,'native_exit_code':0}),flush=True);db.close();return result


if __name__=='__main__':
    parser=argparse.ArgumentParser();parser.add_argument('--phase',choices=['prepare','launch','collect','all'],required=True);parser.add_argument('--context');parser.add_argument('--prior-component-result');args=parser.parse_args()
    if args.phase in ['prepare','all']:args.context=str(prepare(args))
    if args.phase in ['launch','all']:args.context=str(launch(args.context))
    if args.phase in ['collect','all']:collect(args.context)
