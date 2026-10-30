#!/usr/bin/env python3
"""Opt-in original-data preservation for SIF sources57 and58, component scope.

Restore95 table definitions and ONLY12930 original fund movements plus118484
original commercial parties in a NEW isolated lab. Missing original FK parents
are explicitly reported, never called original-source orphans. Fixture loading
alone uses FOREIGN_KEY_CHECKS=0 and restores1 in finally. Then only the two
qualified ALTERs execute; no ledger, financial runtime or original trigger runs.
"""
import collections
import datetime
from decimal import Decimal
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
import time
import traceback
import unittest
import uuid

import additive_schema_runner as ddl
import dump_schema
import generate_private_commercial_delta as source
import nonfiscal_batch_runner as batches
import private_io
import sif_snapshot
import test_sif_first_block_snapshot_mysql as fixture
from test_private_four_db_support import ordered_readback, typed_cell

HERE=Path(__file__).resolve().parent
REPO=HERE.parents[2]
PRIVATE=Path('/workspace/work/migration-1410')
LAB_CONTAINER='migration-lab-additive19-8040'
LAB_UUID='d81e3c67-d3ea-11f1-887a-3ccf5d64db1f'
EXPECTED={'enrollment_fund_movement':12930,'commercial_operation_party':118484}
SOURCES={57:'2026_10_26_000001_scope_usoc_course_change_fund_transfers.sql',58:'2026_10_26_000002_uc087_academic_participant_capacity.sql'}
REQUIRED=fixture.REQUIRED
PHP=r'''<?php
declare(strict_types=1);
umask(0077);
$input=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
require $input['repo'].'/sif/src/autoload.php';
if(preg_match('/^migration_lab_remaining_data_[a-f0-9]{32}$/D',$input['schema'])!==1)throw new RuntimeException('NEW_PRIVATE_LAB_REQUIRED');
final class RemainingDataPdo extends PDO {
 public int $reads=0;public int $writes=0;public array $ddls=[];
 public function prepare(string $sql,array $options=[]):PDOStatement|false {
  if(!str_starts_with(ltrim($sql),'SELECT'))throw new RuntimeException('COMPONENT_PREPARE_WRITE_FORBIDDEN');
  ++$this->reads;return parent::prepare($sql,$options);
 }
 public function query(string $sql,?int $mode=null,mixed ...$args):PDOStatement|false {
  if(!str_starts_with(ltrim($sql),'SELECT'))throw new RuntimeException('COMPONENT_QUERY_WRITE_FORBIDDEN');
  ++$this->reads;return $mode===null?parent::query($sql):parent::query($sql,$mode,...$args);
 }
 public function exec(string $sql):int|false {
  $code=preg_replace('/^[ \t]*--[^\r\n]*$/m','',$sql);
  if(preg_match('/^ALTER TABLE\s+`?(enrollment_fund_movement|commercial_operation_party)`?\s/i',ltrim($code),$match)!==1
   ||preg_match('/\b(?:DROP|TRUNCATE|GRANT|REVOKE)\b/i',$code)
   ||preg_match('/(?:^|;)\s*(?:INSERT|UPDATE|DELETE|REPLACE|SET|SELECT|PREPARE|EXECUTE)\b/i',$code))
   throw new RuntimeException('ONLY_TWO_ADDITIVE_COMPONENT_ALTERS_ALLOWED');
  ++$this->writes;$this->ddls[]=$match[1];return parent::exec($sql);
 }
}
$db=new RemainingDataPdo('mysql:unix_socket='.$input['socket'].';dbname='.$input['schema'].';charset=utf8mb4','root','',
 [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$identity=$db->query('SELECT @@server_uuid AS uuid,VERSION() AS version,@@skip_networking AS isolated,@@foreign_key_checks AS fk_checks,@@unique_checks AS unique_checks')->fetch(PDO::FETCH_ASSOC);
if($identity!==['uuid'=>$input['uuid'],'version'=>'8.0.40','isolated'=>1,'fk_checks'=>1,'unique_checks'=>1])throw new RuntimeException('ISOLATED_CONSTRAINED_LAB_REQUIRED');
$selected=json_decode(file_get_contents($input['repo'].'/scripts/migration/structure-2026-10-29/sif_dev/pending_current.json'),true,512,JSON_THROW_ON_ERROR);
$selected=array_column($selected['files'],'migration_file');if(count($selected)!==89)throw new RuntimeException('EXACT_CURRENT89_SELECTION_REQUIRED');
$fund=new \Prisma\Sif\Database\UsocFundScopeMigrationGuard();
$remaining=new \Prisma\Sif\Database\StructureRemainingPrefixGuard();
$fundFile=$input['repo'].'/sif/database/migrations/'.$selected[56];
$partyFile=$input['repo'].'/sif/database/migrations/'.$selected[57];
$beforeWrites=$db->writes;$fundSql=$fund->executionSql($db,$fundFile);$partySql=$remaining->executionSql($db,$partyFile,$selected);
if($db->writes!==$beforeWrites||$fundSql==='DO 0'||$partySql==='DO 0')throw new RuntimeException('BOTH_PENDING_COMPONENTS_REQUIRED');
$db->exec($fundSql);$fund->assertAfter($db);
$db->exec($partySql);$remaining->assertAfter($db,$partyFile,$selected);
$replayWrites=$db->writes;
if($fund->executionSql($db,$fundFile)!=='DO 0'||$remaining->executionSql($db,$partyFile,$selected)!=='DO 0')throw new RuntimeException('COMPONENT_REPLAY_NOT_ZERO_WORK');
if($db->writes!==$replayWrites||$db->writes!==2||$db->ddls!==['enrollment_fund_movement','commercial_operation_party'])throw new RuntimeException('UNEXPECTED_COMPONENT_WRITES');
$result=['status'=>'PASS','php_version'=>PHP_VERSION,'ddl_count'=>$db->writes,'ddl_tables'=>$db->ddls,'guard_read_count'=>$db->reads,
 'replay_ddl_count'=>0,'preflight_sql_writes'=>0,'post_fixture_row_dml'=>0,'ledger_records_written'=>0,
 'uses_existing_usoc_guard'=>true,'uses_existing_remaining_guard'=>true,'canonical_runner_executed'=>false,
 'business_services_invoked'=>false,'fiscal_hashes_generated'=>false,'invoice_or_payment_objects_generated'=>false,
 'foreign_key_checks'=>1,'unique_checks'=>1];
$temp=tempnam($input['private_dir'],'.native-final-');chmod($temp,0600);
$out=fopen($temp,'wb');$bytes=json_encode($result,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
if(fwrite($out,$bytes)!==strlen($bytes))throw new RuntimeException('PRIVATE_NATIVE_SHORT_WRITE');fflush($out);if(function_exists('fsync'))fsync($out);fclose($out);
if(!rename($temp,$input['private_dir'].'/component-native-result.json'))throw new RuntimeException('PRIVATE_NATIVE_RESULT_PUBLISH_FAILED');
echo json_encode($result,JSON_THROW_ON_ERROR),PHP_EOL;
'''


def durable(path,value):
    """Private aggregate receipts only; no source values or personal rows."""
    temp=path.parent/('.'+path.name+'.'+uuid.uuid4().hex)
    private_io.write(temp,json.dumps(value,indent=2)+'\n')
    with temp.open('rb') as stream:os.fsync(stream.fileno())
    os.replace(temp,path)


def metadata(db):
    result={}
    with db.cursor() as cur:
        cur.execute('SELECT TABLE_NAME,TABLE_TYPE,ENGINE,TABLE_COLLATION,CREATE_OPTIONS,TABLE_COMMENT,AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME')
        result['tables']=list(cur.fetchall())
        for kind,sql in {
          'columns':'SELECT COLUMN_NAME,COLUMN_TYPE,DATA_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,GENERATION_EXPRESSION,CHARACTER_SET_NAME,COLLATION_NAME,COLUMN_COMMENT,ORDINAL_POSITION,NUMERIC_SCALE,DATETIME_PRECISION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s ORDER BY ORDINAL_POSITION',
          'indexes':'SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,COLLATION,INDEX_TYPE,IS_VISIBLE,EXPRESSION,INDEX_COMMENT,PACKED FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s ORDER BY INDEX_NAME,SEQ_IN_INDEX',
          'foreign':'SELECT k.CONSTRAINT_NAME,k.COLUMN_NAME,k.ORDINAL_POSITION,k.POSITION_IN_UNIQUE_CONSTRAINT,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,(k.REFERENCED_TABLE_SCHEMA=DATABASE()) AS SAME_SCHEMA,r.UPDATE_RULE,r.DELETE_RULE,r.MATCH_OPTION FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=%s AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.CONSTRAINT_NAME,k.ORDINAL_POSITION',
          'checks':"SELECT t.CONSTRAINT_NAME,t.ENFORCED,c.CHECK_CLAUSE FROM information_schema.TABLE_CONSTRAINTS t JOIN information_schema.CHECK_CONSTRAINTS c ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=%s AND t.CONSTRAINT_TYPE='CHECK' ORDER BY t.CONSTRAINT_NAME",
        }.items():
            result[kind]={}
            for table in EXPECTED:cur.execute(sql,(table,));result[kind][table]=list(cur.fetchall())
        cur.execute('SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME')
        result['triggers']=list(cur.fetchall())
        result['unloaded_financial_and_technical_counts']={}
        for table in ('fiscal_sequence','fiscal_chain_state','sif_schema_migration','sif_version_state','factura','payment_transaction','commercial_operation'):
            cur.execute('SELECT COUNT(*) AS n FROM '+ddl.ident(table));result['unloaded_financial_and_technical_counts'][table]=cur.fetchone()['n']
    return result


def orphan_counts(db,foreign):
    result={}
    with db.cursor() as cur:
        for table,rows in foreign.items():
            groups=collections.defaultdict(list)
            for row in rows:groups[row['CONSTRAINT_NAME']].append(row)
            result[table]={}
            for name,parts in groups.items():
                parent=parts[0]['REFERENCED_TABLE_NAME']
                nonnull=' AND '.join('c.'+ddl.ident(x['COLUMN_NAME'])+' IS NOT NULL' for x in parts)
                equal=' AND '.join('p.'+ddl.ident(x['REFERENCED_COLUMN_NAME'])+'=c.'+ddl.ident(x['COLUMN_NAME']) for x in parts)
                cur.execute('SELECT COUNT(*) AS n FROM '+ddl.ident(table)+' c WHERE '+nonnull+' AND NOT EXISTS (SELECT 1 FROM '+ddl.ident(parent)+' p WHERE '+equal+')')
                result[table][name]={'rows':cur.fetchone()['n'],'parent':parent,'parent_dataset_loaded':parent in EXPECTED,
                  'interpretation':'COMPLETE_RESTORED_PARENT' if parent in EXPECTED else 'ORIGINAL_PARENT_DATASET_NOT_RESTORED_NOT_A_SOURCE_ORPHAN_ASSERTION'}
    return result


def typed_source_value(raw,column):
    """Reuse SQL scalar decoder and the native driver's temporal conversions."""
    from pymysql import converters
    value=batches.decode_sql(raw)
    if value is None:return None
    kind=column['DATA_TYPE']
    if kind in ('bigint','int','smallint','tinyint','mediumint'):
        number=Decimal(str(value))
        if number!=number.to_integral_value():raise RuntimeError('NONINTEGRAL_ORIGINAL_INTEGER')
        return int(number)
    if kind=='decimal':
        number=Decimal(str(value));exact=number.quantize(Decimal(10)**(-column['NUMERIC_SCALE']))
        if number!=exact:raise RuntimeError('SOURCE_DECIMAL_REQUIRES_ROUNDING')
        return exact
    if kind in ('datetime','timestamp'):return converters.convert_datetime(value)
    if kind=='date':return converters.convert_date(value)
    if kind=='time':return converters.convert_timedelta(value)
    if not isinstance(value,str):raise RuntimeError('UNQUALIFIED_ORIGINAL_SCALAR_TYPE')
    return value


@unittest.skipUnless(all(os.getenv(k) for k in REQUIRED) and os.getenv('PRISMA_TEST_SIF_POPULATED_REMAINING_DDL')=='YES',
 'explicit isolated populated57/58 component opt-in required')
class SifPopulatedRemainingDdlMySQL(unittest.TestCase):
    def test_original_fund_and_party_rows_survive_the_two_qualified_additive_alters(self):
        private=Path(tempfile.mkdtemp(prefix='sif-populated-remaining57-58-',dir=PRIVATE));private.chmod(0o700)
        try:self.exercise(private)
        except Exception:
            private_io.write(private/'private-failure.log',traceback.format_exc())
            raise AssertionError('Populated57/58 component failed; inspect retained private evidence '+str(private)) from None

    def exercise(self,private):
        import pymysql
        started=time.monotonic();socket=os.environ['PRISMA_MIGRATION_DB_SOCKET']
        self.assertEqual(os.environ['PRISMA_MYSQL_LAB_CONTAINER'],LAB_CONTAINER)
        self.assertEqual(os.environ['PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID'],LAB_UUID)
        self.assertEqual(socket,str(PRIVATE/'additive19-8040-socket/mysqld.sock'))
        original=fixture.pinned_sources(Path(os.environ['PRISMA_TEST_FOUR_DB_SOURCES']))
        original_stat=original.stat();original_sha=source.sha256(original)
        self.assertEqual(original_sha,'5545d753b09a17e9583bcef80772de80678bcb12e1975dc5681325f93fddf7a8')
        canonical=sorted((REPO/'sif/database/migrations').glob('*.sql'));self.assertEqual(len(canonical),147)
        pin_paths=[Path(__file__),original,HERE/'source_snapshots_2026_10_29.json',HERE/'dump_schema.py',HERE/'generate_private_commercial_delta.py',HERE/'nonfiscal_batch_runner.py',HERE/'private_io.py',HERE/'sif_snapshot.py',HERE/'test_private_four_db_support.py',Path(fixture.__file__),REPO/'sif/src/autoload.php',REPO/'scripts/migration/structure-2026-10-29/sif_dev/pending_current.json',*sorted((REPO/'sif/src/Database').glob('*.php')),*sorted((REPO/'sif/src/Database').glob('*.json')),*canonical]
        pins={str(p):source.sha256(p) for p in pin_paths};durable(private/'source-and-code-freeze-before.json',pins)
        env={k:v for k,v in os.environ.items() if k not in ('DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH')}
        docker=['docker','--host=unix:///var/run/docker.sock']
        info=json.loads(subprocess.run(docker+['inspect',LAB_CONTAINER],env=env,capture_output=True,text=True,check=True).stdout)[0]
        self.assertEqual(info['HostConfig']['NetworkMode'],'none');self.assertTrue(info['State']['Running']);self.assertEqual(info['NetworkSettings'].get('Ports'),{})
        admin=pymysql.connect(unix_socket=socket,user='root',autocommit=True)
        with admin.cursor() as cur:
            cur.execute('SELECT @@server_uuid,VERSION(),DATABASE(),@@skip_networking,@@foreign_key_checks,@@unique_checks')
            self.assertEqual(cur.fetchone(),(LAB_UUID,'8.0.40',None,1,1,1))
        resume_context=os.getenv('PRISMA_SIF_POPULATED_REMAINING_RESUME_CONTEXT')
        resume_prefix={t:0 for t in EXPECTED};resume_proof=None
        definitions=dump_schema.extract(original);self.assertEqual(len(definitions),307)
        if resume_context:
            observation_path=private_io.outside(Path(resume_context))
            observation=json.loads(observation_path.read_text())
            self.assertEqual(observation.get('status'),'INTERRUPTED_NO_PASS')
            self.assertEqual(observation.get('verified_lab_server_uuid'),LAB_UUID)
            self.assertFalse(observation.get('migration_component_alters_executed'))
            resume_prefix=observation['loaded_counts']
            self.assertEqual(resume_prefix,{'commercial_operation_party':100600,'enrollment_fund_movement':0})
            schema=observation['schema'];self.assertRegex(schema,r'^migration_lab_remaining_data_[a-f0-9]{32}$')
            old_private=private_io.outside(Path(os.environ['PRISMA_SIF_POPULATED_REMAINING_RESUME_PRIVATE']))
            old_freeze=old_private/'source-and-code-freeze-before.json';old_pins=json.loads(old_freeze.read_text())
            retained_source=private_io.outside(Path(os.environ['PRISMA_SIF_POPULATED_REMAINING_RESUME_SOURCE']))
            self.assertEqual(source.sha256(retained_source),old_pins[str(Path(__file__))])
            self.assertTrue(all(source.sha256(Path(path))==sha for path,sha in old_pins.items() if Path(path)!=Path(__file__)),
                'Resume source/runtime/configuration differs from retained interrupted attempt')
            resume_proof={'observation_sha256':source.sha256(observation_path),'prior_freeze_sha256':source.sha256(old_freeze),
                'prior_fixture_source_sha256':source.sha256(retained_source),'source_and_all_prior_runtime_pins_match':True,
                'initial_loaded_prefix_counts':resume_prefix,'no_reset_or_overwrite':True}
        else:
            schema='migration_lab_remaining_data_'+uuid.uuid4().hex
            with admin.cursor() as cur:cur.execute('CREATE DATABASE '+ddl.ident(schema)+' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
        admin.close()
        db=pymysql.connect(unix_socket=socket,user='root',database=schema,autocommit=True,charset='utf8mb4',cursorclass=pymysql.cursors.DictCursor);self.addCleanup(db.close)
        with db.cursor() as cur:
            cur.execute("SET SESSION time_zone='+00:00'");cur.execute("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO'")
            if not resume_context:
                for sql in definitions:cur.execute(sql)
        initial=metadata(db);self.assertEqual(len(initial['tables']),95);self.assertEqual(initial['triggers'],[])
        if resume_context:
            oracle=os.environ['PRISMA_SIF_POPULATED_REMAINING_SCHEMA_ORACLE']
            self.assertRegex(oracle,r'^migration_lab_remaining_data_[a-f0-9]{32}$');self.assertNotEqual(oracle,schema)
            reference=pymysql.connect(unix_socket=socket,user='root',database=oracle,autocommit=True,charset='utf8mb4',cursorclass=pymysql.cursors.DictCursor)
            try:
                reference_meta=metadata(reference)
                def structural(value):
                    result=json.loads(json.dumps(value))
                    for row in result['tables']:row.pop('AUTO_INCREMENT',None)
                    return result
                self.assertEqual(structural(initial),structural(reference_meta),'Interrupted fixture schema diverges from retained original95 DDL oracle')
                with reference.cursor() as cur:
                    for table in EXPECTED:
                        cur.execute('SELECT COUNT(*) AS n FROM '+ddl.ident(table));self.assertEqual(cur.fetchone()['n'],0)
            finally:reference.close()
            with db.cursor() as cur:
                for table_info in initial['tables']:
                    table=table_info['TABLE_NAME'];cur.execute('SELECT COUNT(*) AS n FROM '+ddl.ident(table))
                    self.assertEqual(cur.fetchone()['n'],resume_prefix.get(table,0),'Interrupted fixture contains unexpected rows')
            resume_proof['original95_structure_matches_empty_retained_oracle']=True
        durable(private/'fixture-context-before-source-validation.json',{'schema':schema,'server_uuid':LAB_UUID,'source_sha256':original_sha,'resume':resume_proof})
        columns={t:tuple(row['COLUMN_NAME'] for row in initial['columns'][t]) for t in EXPECTED}
        fields={t:{row['COLUMN_NAME']:row for row in initial['columns'][t]} for t in EXPECTED}
        digests={t:hashlib.sha256(json.dumps(columns[t],ensure_ascii=False).encode('utf8')+b'\n') for t in EXPECTED}
        prefix_digests={t:hashlib.sha256(json.dumps(columns[t],ensure_ascii=False).encode('utf8')+b'\n') for t in EXPECTED}
        counts=collections.Counter();last_id={t:None for t in EXPECTED}
        # First pass is read-only: prove every existing row is an exact original
        # prefix before authorizing a single missing-row fixture INSERT.
        for table,row in source.dump_rows(original,frozenset(EXPECTED)):
            self.assertTrue(tuple(row)==columns[table],'Original tuple/physical column order differs')
            values=[typed_source_value(row[c],fields[table][c]) for c in columns[table]]
            record_id=values[columns[table].index('ID')]
            self.assertTrue(type(record_id) is int and (last_id[table] is None or record_id>last_id[table]),'Original ID stream is not strictly ordered')
            last_id[table]=record_id;counts[table]+=1
            raw=json.dumps([typed_cell(v) for v in values],ensure_ascii=False,separators=(',',':')).encode('utf8');framed=len(raw).to_bytes(8,'big')+raw
            digests[table].update(framed)
            if counts[table]<=resume_prefix[table]:prefix_digests[table].update(framed)
            if counts[table]%10000==0:print(json.dumps({'phase':'source_typed_readonly_validation','table':table,'rows':counts[table]}),flush=True)
        self.assertEqual(dict(counts),EXPECTED)
        source_typed={t:{'rows':counts[t],'sha256':digests[t].hexdigest()} for t in EXPECTED}
        prefix_typed={t:{'rows':resume_prefix[t],'sha256':prefix_digests[t].hexdigest()} for t in EXPECTED}
        existing={t:ordered_readback(db,t,['ID'],columns=columns[t]) for t in EXPECTED}
        self.assertEqual(existing,prefix_typed,'Existing PK/content differs from exact original prefix; REVIEW without overwrite')
        durable(private/'exact-source-prefix-authorized.json',{'source_typed_full':source_typed,'existing_prefix_typed':prefix_typed,'resume':resume_proof,'missing_rows':{t:counts[t]-resume_prefix[t] for t in EXPECTED}})
        buffers={t:[] for t in EXPECTED};inserted=collections.Counter();already=collections.Counter();batch_no=0
        inserts={t:'INSERT INTO '+ddl.ident(t)+' ('+','.join(batches.safe_identifier(c) for c in columns[t])+') VALUES ('+','.join(['%s']*len(columns[t]))+')' for t in EXPECTED}
        class MissingEligibility:
            def __init__(self):self.seen=collections.Counter()
            def __contains__(self,table):
                if table not in EXPECTED:return False
                self.seen[table]+=1;return self.seen[table]>resume_prefix[table]
        eligible=MissingEligibility()
        with db.cursor() as cur:
            def flush(table):
                nonlocal batch_no
                buffer=buffers[table]
                if not buffer:return
                ids=[row[columns[table].index('ID')] for row in buffer]
                cur.execute('SELECT '+','.join(ddl.ident(c) for c in columns[table])+' FROM '+ddl.ident(table)+' WHERE ID IN ('+','.join(['%s']*len(ids))+')',ids)
                resident={row['ID']:row for row in cur.fetchall()};pending=[]
                for row in buffer:
                    key=row[columns[table].index('ID')]
                    if key in resident:
                        self.assertTrue(all(typed_cell(resident[key][c])==typed_cell(v) for c,v in zip(columns[table],row)),
                            'Concurrent existing PK has divergent content: REVIEW without overwrite')
                        already[table]+=1
                    else:pending.append(row)
                if pending:cur.executemany(inserts[table],pending);inserted[table]+=len(pending)
                buffer.clear();batch_no+=1
                durable(private/('loading-checkpoint-'+str(batch_no).zfill(5)+'.json'),{'batch':batch_no,'table':table,
                    'source_prefix_validated':True,'inserted_this_attempt':dict(inserted),'exact_concurrent_existing':dict(already),
                    'expected_rows_after_this_checkpoint':{t:resume_prefix[t]+inserted[t]+already[t] for t in EXPECTED},
                    'row_updates_or_overwrites':0,'foreign_key_checks_disabled_only_in_fixture_loader_session':True})
            cur.execute('SET SESSION FOREIGN_KEY_CHECKS=0')
            try:
                for table,row in source.dump_rows(original,eligible):
                    self.assertTrue(tuple(row)==columns[table],'Remaining original tuple shape differs')
                    buffers[table].append(tuple(typed_source_value(row[c],fields[table][c]) for c in columns[table]))
                    if len(buffers[table])==200:flush(table)
                for table in EXPECTED:flush(table)
            finally:cur.execute('SET SESSION FOREIGN_KEY_CHECKS=1')
            cur.execute('SELECT @@foreign_key_checks AS fk,@@unique_checks AS uq');self.assertEqual(cur.fetchone(),{'fk':1,'uq':1})
        self.assertEqual(dict(eligible.seen),EXPECTED)
        self.assertTrue(all(inserted[t]+already[t]==EXPECTED[t]-resume_prefix[t] for t in EXPECTED))
        before={t:ordered_readback(db,t,['ID'],columns=columns[t]) for t in EXPECTED}
        self.assertEqual(before,source_typed,'Source typed originals differ from restored SQL values')
        meta_before=metadata(db);old_orphans_before=orphan_counts(db,meta_before['foreign'])
        self.assertTrue(all(n==0 for n in meta_before['unloaded_financial_and_technical_counts'].values()))
        durable(private/'private-before-preservation.json',{'schema':schema,'source_typed':source_typed,'original_cells':before,'metadata':meta_before,'fixture_old_fk_orphans':old_orphans_before})
        print(json.dumps({'phase':'two_original_datasets_restored','rows':dict(counts),'source_typed_readback_exact':True,'no_other_original_datasets_restored':True}),flush=True)
        params=private/'input.json';script=private/'component-exercise.php'
        private_io.write(script,PHP);private_io.write(params,json.dumps({'repo':str(REPO),'socket':socket,'uuid':LAB_UUID,'schema':schema,'private_dir':str(private)}))
        native_name='migration-remaining-data57-58-'+uuid.uuid4().hex[:12]
        durable(private/'native-container-context.json',{'container_name':native_name,'schema':schema,'socket':socket,'server_uuid':LAB_UUID,'original_code_pins':pins})
        command=docker+['run','-d','--name',native_name,'--network=none','--user',str(os.getuid())+':'+str(os.getgid()),'--read-only','--cap-drop=ALL','--security-opt=no-new-privileges',
          '--mount','type=bind,src='+str(REPO)+',dst='+str(REPO)+',readonly','--mount','type=bind,src='+str(private)+',dst='+str(private),
          '--mount','type=bind,src='+str(Path(socket).parent)+',dst='+str(Path(socket).parent)+',readonly',
          'verifactu-php:8.4','php',str(script),str(params)]
        launched=subprocess.run(command,env=env,capture_output=True,text=True,check=True)
        print(json.dumps({'phase':'native_component_container_launched','container_name':native_name}),flush=True)
        while True:
            state=json.loads(subprocess.run(docker+['inspect','--format','{{json .State}}',native_name],env=env,capture_output=True,text=True,check=True).stdout)
            if not state['Running']:break
            time.sleep(1)
        durable(private/'native-container-final-state.json',{'container_name':native_name,'exit_code':state['ExitCode'],'oom_killed':state['OOMKilled'],'running':state['Running'],'container_retained':True})
        native=subprocess.run(docker+['logs',native_name],env=env,capture_output=True,text=True);private_io.write(private/'component-php.log',native.stdout+native.stderr)
        self.assertEqual(state['ExitCode'],0,'Native component failed; inspect retained private PHP log')
        receipt=json.loads((private/'component-native-result.json').read_text());self.assertEqual(receipt,json.loads(native.stdout));self.assertEqual(receipt['ddl_count'],2)
        after={t:ordered_readback(db,t,['ID'],columns=columns[t]) for t in EXPECTED};self.assertEqual(after,before)
        meta_after=metadata(db)
        self.assertEqual(meta_before['tables'],meta_after['tables'],'Table options/defaults/lab counters changed')
        self.assertEqual(meta_before['triggers'],meta_after['triggers'])
        self.assertEqual(meta_before['unloaded_financial_and_technical_counts'],meta_after['unloaded_financial_and_technical_counts'])
        party_before=meta_before['columns']['commercial_operation_party'];party_after=meta_after['columns']['commercial_operation_party']
        expected_party=[dict(row,COLUMN_TYPE='varchar(30)') if row['COLUMN_NAME']=='NIF_CIF' else row for row in party_before]
        self.assertEqual(party_after,expected_party,'Capacity changed an attribute beyond NIF_CIF width')
        fund_before=meta_before['columns']['enrollment_fund_movement'];fund_after=meta_after['columns']['enrollment_fund_movement']
        self.assertEqual(fund_after[:len(fund_before)],fund_before);self.assertEqual([x['COLUMN_NAME'] for x in fund_after[len(fund_before):]],['SOURCE_UUID_FACTURA','DESTINATION_UUID_FACTURA'])
        for column in fund_after[len(fund_before):]:
            self.assertTrue(column['COLUMN_TYPE']=='char(36)' and column['IS_NULLABLE']=='YES' and column['COLUMN_DEFAULT'] is None and column['EXTRA']=='' and column['GENERATION_EXPRESSION']=='' and column['CHARACTER_SET_NAME']=='utf8mb4' and column['COLLATION_NAME']=='utf8mb4_unicode_ci')
        added_indexes={'fk_fund_transfer_source_invoice','fk_fund_transfer_destination_invoice'}
        for kind in ('indexes','foreign','checks'):
            self.assertEqual(meta_before[kind]['commercial_operation_party'],meta_after[kind]['commercial_operation_party'])
            key='INDEX_NAME' if kind=='indexes' else 'CONSTRAINT_NAME';added={'chk_fund_transfer_invoice_scope'} if kind=='checks' else added_indexes
            self.assertEqual(meta_before[kind]['enrollment_fund_movement'],[x for x in meta_after[kind]['enrollment_fund_movement'] if x[key] not in added])
        old_orphans_after=orphan_counts(db,meta_before['foreign']);self.assertEqual(old_orphans_after,old_orphans_before)
        with db.cursor() as cur:
            cur.execute('SELECT COUNT(*) AS n FROM enrollment_fund_movement WHERE SOURCE_UUID_FACTURA IS NOT NULL OR DESTINATION_UUID_FACTURA IS NOT NULL');self.assertEqual(cur.fetchone()['n'],0)
            cur.execute('SELECT @@foreign_key_checks AS fk,@@unique_checks AS uq');self.assertEqual(cur.fetchone(),{'fk':1,'uq':1})
        pins_after={p:source.sha256(Path(p)) for p in pins};self.assertEqual(pins_after,pins)
        self.assertTrue((original_stat.st_ino,original_stat.st_size,original_stat.st_mtime_ns)==(original.stat().st_ino,original.stat().st_size,original.stat().st_mtime_ns))
        durable(private/'source-and-code-freeze-after.json',pins_after)
        durable(private/'private-after-preservation.json',{'original_cells':after,'metadata':meta_after,'fixture_old_fk_orphans':old_orphans_after})
        result={'status':'PASS','format':'PRISMA_POPULATED_REMAINING57_58_COMPONENT_V1','completed_at_utc':datetime.datetime.now(datetime.timezone.utc).isoformat(),'elapsed_seconds':round(time.monotonic()-started,3),
          'private_dir':str(private),'schema':schema,'source_sif_sha256':original_sha,'source_sif_bytes':original_stat.st_size,'source_sha_before_after_match':True,
          'resume_fixture_prefix_proof':resume_proof,'fixture_rows_inserted_this_attempt':dict(inserted),'fixture_exact_concurrent_existing_rows':dict(already),'fixture_batch_checkpoints':batch_no,'native_container_name':native_name,'native_container_exit_code':state['ExitCode'],'original_data_rows_loaded':dict(counts),'total_original_data_rows_loaded':sum(counts.values()),'original_source_typed_fingerprints_match_restored':True,'all_original_loaded_cells_preserved':True,
          'all_original_loaded_columns_metadata_preserved_except_exact_nif_width':True,'original_indexes_fks_checks_preserved':True,'table_defaults_options_comments_preserved':True,'lab_auto_increment_counters_preserved':True,
          'new_fund_scope_columns_all_null':True,'original_code_source_pins_match':True,'code_source_pin_count':len(pins),'canonical_sql_count':147,'ddl_count':2,'replay_ddl_count':0,
          'fixture_foreign_key_checks_temporarily_disabled_only_during_two_table_original_data_load':True,'foreign_key_checks_restored_before_guards':True,'unique_checks_never_disabled':True,
          'original_ddl_definitions_restored':307,'original_schema_tables_restored':95,'original_data_tables_restored':2,'canonical_ledger_rows_restored_or_written':0,'canonical_runner_execution_claimed':False,
          'fiscal_sequence_and_chain_original_rows_restored':False,'fiscal_sequence_and_chain_rows_generated':False,'post_fixture_row_dml':0,'original_triggers_restored':False,'runtime_business_services_invoked':False,
          'new_financial_or_fiscal_objects_generated':False,'full_sif95_data_restore_or_global_orphan_validation_claimed':False,'private_original_fingerprints_before':before,'private_original_fingerprints_after':after,
          'fixture_old_fk_orphans_due_to_unrestored_parent_datasets':old_orphans_before,'private_native_component_result':receipt,
          'limits':['Original FK-parent datasets such as113006 commercial operations,12056 payments and63977 invoices are not loaded here. Reported old FK misses are partial-fixture diagnostics, not original-source orphans.','Only two component ALTERs are exercised; separate full89 fixtures own canonical ledger and interruption/resumption proof.','This does not certify all1,104,645 source SIF rows, original snapshot triggers, original snapshot AUTO_INCREMENT counters, custody, fiscal correctness, bank/hosting or business E2E.']}
        durable(private/'result.json',result)
        target=os.getenv('PRISMA_SIF_POPULATED_REMAINING_RESULT')
        if target:durable(private_io.outside(Path(target)),result)
        print(json.dumps({'status':'PASS','component_original_rows':dict(counts),'total_rows':sum(counts.values()),'ddl_count':2,'replay_ddl_count':0,'pin_count':len(pins),'full95_data_restore_claimed':False}),flush=True)


if __name__=='__main__':unittest.main()
