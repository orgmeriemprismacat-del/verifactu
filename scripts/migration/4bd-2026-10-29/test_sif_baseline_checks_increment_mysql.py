#!/usr/bin/env python3
"""Opt-in canonical147->148 laboratory test, with durable prepare/launch/collect.

Consumes an already completed C20 fixture without restoring or editing its
ledger. PHP calls the real MigrationRunner; this file is not a migration tool.
Both named networkless containers and private evidence survive caller loss.
"""
from __future__ import annotations

import argparse
import datetime
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import tempfile
import uuid

import additive_schema_runner as ddl
import test_sif_prefix89_durable_profiles_mysql as prior
from test_private_four_db_support import ordered_readback, typed_cell

REPO = Path(__file__).resolve().parents[3]
BASE = prior.BASE
PLAN = REPO / 'scripts/migration/structure-2026-10-29/sif_dev/pending_current90.json'
MIGRATION = '2026_10_30_000002_reconcile_registered_baseline_checks.sql'
SQL_SHA = '56b70f3d9160944dfb18a65951ea32d6ffb3308057ce27a2f6d5f3a35e356987'
PLAN_SHA = '609e4417dd4c6b62defef4e35ea29241982ea288b2b7b692fa5d91f5e765a5f7'
need, sha, save, docker = prior.need, prior.sha, prior.save, prior.docker

PHP = r'''<?php
declare(strict_types=1);
umask(0077);
$input=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
require $input['repo'].'/sif/src/autoload.php';
use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Database\SifBaselineCheckReconciliationGuard as Baseline;
$assertions=0;
function prove(bool $ok,string $reason):void {global $assertions;++$assertions;if(!$ok)throw new RuntimeException($reason);}
function durable(string $name,array $data):void {
 global $input;
 prove(preg_match('/^[a-zA-Z0-9_.-]+$/D',$name)===1,'PRIVATE_FILENAME_REQUIRED');
 $path=$input['private_dir'].'/'.$name;prove(!file_exists($path),'PRIVATE_PROOF_ALREADY_EXISTS');
 $tmp=tempnam($input['private_dir'],'.proof-');prove(is_string($tmp),'PRIVATE_TEMP_FAILED');chmod($tmp,0600);
 $f=fopen($tmp,'wb');$raw=json_encode($data,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
 prove(fwrite($f,$raw)===strlen($raw)&&fflush($f),'PRIVATE_PROOF_WRITE_FAILED');if(function_exists('fsync'))fsync($f);fclose($f);
 prove(link($tmp,$path),'PRIVATE_PROOF_PUBLISH_FAILED');unlink($tmp);
}
final class ObserverStatement extends PDOStatement {
 protected function __construct(private ObserverPdo $owner){}
 public function execute(?array $params=null):bool {
  $record=$this->owner->beforeStatement($this->queryString,$params);$ok=parent::execute($params);
  if($record&&$ok)$this->owner->afterRecord();return $ok;
 }
}
final class ObserverPdo extends PDO {
 public string $stage='INITIAL';public int $ddl=0,$execs=0,$prepares=0,$records=0,$fullPlans=0,$phase=0,$seedAttempts=0,$ordinaryEnsure=0;
 public array $postflights=[],$checkNames=[],$targets=[],$ordinaryGuardFiles=[];public int $ordinarySkippedGuard=0;
 private const LEDGER='INSERT INTO sif_schema_migration (MIGRATION_FILE, SHA256) VALUES (?, ?)';
 public function __construct(private array $input){
  parent::__construct('mysql:unix_socket='.$input['socket'].';dbname='.$input['schema'].';charset=utf8mb4','root','',
   [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
  parent::exec('SET NAMES utf8mb4');parent::exec("SET SESSION time_zone='+00:00'");
  $this->setAttribute(PDO::ATTR_STATEMENT_CLASS,[ObserverStatement::class,[$this]]);
 }
 private function seedTripwire():void {
  foreach(debug_backtrace(0)as$f)if(($f['class']??null)===MigrationRunner::class&&($f['function']??null)==='seed'){
   ++$this->seedAttempts;throw new RuntimeException('STOP_BEFORE_ANY_SEED_SQL');
  }
 }
 private function readonlySql(string $sql):void {
  $this->seedTripwire();prove(preg_match('/^\s*SELECT\b/i',$sql)===1,'ONLY_SELECT_OR_CANONICAL_LEDGER_ALLOWED');
  if(str_starts_with($sql,'SELECT DATABASE() AS SCHEMA_NAME,@@server_uuid AS SERVER_UUID,'))++$this->fullPlans;
  $inside=false;$file=null;$ordinary=false;$baselinePost=false;
  foreach(debug_backtrace(0)as$f){
   if(($f['class']??null)===MigrationRunner::class){
    if(($f['function']??null)==='planStructurePrefix')$inside=true;
    if(($f['function']??null)==='assertStructurePrefixAfter')$file=basename((string)($f['args'][1]??''));
    if(($f['function']??null)==='migrateLocked')$ordinary=true;
   }
   if(($f['class']??null)===Baseline::class&&($f['function']??null)==='assertAfter')$baselinePost=true;
  }
  if($this->stage==='REPLAY'&&!$inside&&is_string($file))$this->postflights[$file]=true;
  // prepare() and PDOStatement::execute() both pass the observer. Count the
  // distinct physical migration contract, rather than its SQL observations.
  if($this->stage==='ORDINARY_REPLAY'&&$ordinary&&$baselinePost&&str_contains($sql,'BASELINE_CHECK_MYSQL_VERSION')){
   $this->ordinaryGuardFiles[Baseline::MIGRATION]=true;$this->ordinarySkippedGuard=count($this->ordinaryGuardFiles);
  }
 }
 public function query(string $sql,?int $mode=null,mixed ...$args):PDOStatement|false {
  $this->readonlySql($sql);return $mode===null?parent::query($sql):parent::query($sql,$mode,...$args);
 }
 public function prepare(string $sql,array $options=[]):PDOStatement|false {
  $this->seedTripwire();
  if($sql===self::LEDGER){prove($this->stage!=='REPLAY','REPLAY_PREPARED_LEDGER_INSERT');++$this->prepares;}
  else $this->readonlySql($sql);
  return parent::prepare($sql,$options);
 }
 public function pin():void {
  foreach($this->input['pins']as$file=>$expected)prove(hash_file('sha256',$file)===$expected,'FROZEN_SOURCE_CHANGED');
  prove(hash_file('sha256',$this->input['baseline'])===$this->input['baseline_sha256'],'PRIVATE_BASELINE_CHANGED');
 }
 public function checkpoint(string $label):void {
  $this->pin();durable(sprintf('phase-%03d-%s.json',++$this->phase,$label),[
   'stage'=>$this->stage,'ddl_groups'=>$this->ddl,'ledger_rows'=>(int)$this->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn(),
   'records_observed'=>$this->records,'baseline_sha256'=>$this->input['baseline_sha256']]);
 }
 public function beforeStatement(string $sql,?array $params):bool {
  if($sql!==self::LEDGER){$this->readonlySql($sql);return false;}
  $this->pin();prove($params===[Baseline::MIGRATION,Baseline::SOURCE_SHA256],'ONLY_NEW90_CANONICAL_RECORD_ALLOWED');
  $canonical=false;foreach(debug_backtrace(0)as$f)if(($f['class']??null)===MigrationRunner::class&&($f['function']??null)==='recordCanonicalMigration')$canonical=true;
  prove($canonical,'LEDGER_WRITE_MUST_USE_CANONICAL_RECORD_METHOD');
  prove($this->ddl===19&&count($this->checkNames)===52,'RECORD_BEFORE_ALL19_GROUPS_AND52_CHECKS');
  $this->checkpoint('before-canonical90-record');
  if($this->stage==='ALL_DDL_FAULT')throw new RuntimeException('INJECTED_AFTER_ALL_DDL_BEFORE_LEDGER90');
  return true;
 }
 public function afterRecord():void {
  ++$this->records;$this->checkpoint('after-canonical90-record');
  if($this->stage==='ORDINARY_NEW')throw new RuntimeException('STOP_AFTER_CANONICAL90_RECORD_BEFORE_SEEDS');
 }
 public function exec(string $sql):int|false {
  $this->seedTripwire();$this->pin();++$this->execs;prove($this->stage!=='REPLAY','REPLAY_EXECUTED_SQL');
  $code=trim((string)preg_replace('~/\*.*?\*/|--[^\r\n]*~s','',$sql));
  if(str_starts_with($this->stage,'ORDINARY')&&preg_match('/^CREATE TABLE IF NOT EXISTS sif_schema_migration\s*\(/D',$code)===1){
   prove(!str_contains($code,';'),'ORDINARY_LEDGER_ENSURE_MULTISTATEMENT');++$this->ordinaryEnsure;return parent::exec($sql);
  }
  prove(preg_match('/\b(?:DROP|TRUNCATE|GRANT|REVOKE|INSERT|UPDATE|DELETE|REPLACE|SET|PREPARE|EXECUTE|DEALLOCATE)\b/i',$code)!==1,'NO_DROP_DML_OR_SESSION_RELAXATION');
  prove(preg_match('/^ALTER\s+TABLE\s+`([a-zA-Z0-9_]+)`\s+ADD\s+CONSTRAINT\b/i',$code,$target)===1,'ONLY_GROUPED_BASELINE_ADD_CHECK');
  prove(!str_contains(rtrim($code,';'),';'),'ONE_ATOMIC_ALTER_REQUIRED');
  preg_match_all('/\bADD\s+CONSTRAINT\s+`([a-zA-Z0-9_]+)`\s+CHECK\b/i',$code,$names);
  prove($names[1]!==[],'CHECK_NAMES_REQUIRED');
  foreach($names[1]as$name){prove(($this->input['allowed_checks'][$name]??null)===$target[1]&&!isset($this->checkNames[$name]),'CHECK_OUTSIDE_REVIEWED_MISSING_SET');$this->checkNames[$name]=true;}
  $this->checkpoint('before-grouped-add');$ok=parent::exec($sql);prove($ok!==false,'ATOMIC_ADD_FAILED');++$this->ddl;$this->targets[]=$target[1];$this->checkpoint('after-committed-add');
  if($this->stage==='FIRST_GROUP_FAULT'&&$this->ddl===1)throw new RuntimeException('INJECTED_AFTER_FIRST_GROUP_BEFORE_LEDGER90');
  return $ok;
 }
}
final class NoConnectionPdo extends PDO {
 public int $calls=0;public function __construct(){}
 public function query(string $s,?int $m=null,mixed ...$a):PDOStatement|false{++$this->calls;throw new RuntimeException('BOUNDARY_TOUCHED_PDO');}
 public function prepare(string $s,array $o=[]):PDOStatement|false{++$this->calls;throw new RuntimeException('BOUNDARY_TOUCHED_PDO');}
 public function exec(string $s):int|false{++$this->calls;throw new RuntimeException('BOUNDARY_TOUCHED_PDO');}
 public function inTransaction():bool{++$this->calls;throw new RuntimeException('BOUNDARY_TOUCHED_PDO');}
}
function caught(callable $f):?string {try{$f();return null;}catch(Throwable $e){return $e->getMessage();}}
prove(preg_match('/^migration_lab_[A-Za-z0-9_]+$/D',$input['schema'])===1,'ISOLATED_TARGET_REQUIRED');
$db=new ObserverPdo($input);$db->pin();
prove($db->query('SELECT @@server_uuid')->fetchColumn()===$input['uuid']&&$db->query('SELECT VERSION()')->fetchColumn()==='8.0.40'&&$db->query('SELECT DATABASE()')->fetchColumn()===$input['schema'],'EXACT_NATIVE_CONTEXT_REQUIRED');
prove((int)$db->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn()===147,'NATURAL147_BASELINE_REQUIRED');
$probe=$db->prepare('SELECT 1');prove($probe instanceof ObserverStatement&&$probe->execute()&&(int)$probe->fetchColumn()===1,'NATIVE_OBSERVER_FACTORY_REQUIRED');
$runner=new MigrationRunner($input['repo'].'/sif/database');$guard=new Baseline();$before=$guard->inspect($db);
prove($before['present_count']===1&&$before['missing_count']===52,'EXACT1_PRESENT52_MISSING_REQUIRED');
durable('guard-before90.json',$before);
$boundary=new NoConnectionPdo();$rejections=[];$cliRejections=[];
foreach([[$input['schema'],91,'STRUCTURE_PREFIX_LIMIT_UNSUPPORTED'],['web_dev',90,'STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB'],['gestio_dev',90,'STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB'],['intra_dev',90,'STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB'],['sif_dev',90,'STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB']]as[$schema,$limit,$reason]){
 prove(caught(fn()=>$runner->planStructurePrefix($boundary,$input['plan'],$input['plan_sha256'],$schema,$input['uuid'],$limit))===$reason&&$boundary->calls===0,'BOUNDARY_BEFORE_CONNECTION_FAILED');$rejections[]=['limit'=>$limit,'target_kind'=>$limit===91?'isolated':'protected','reason'=>$reason,'pdo_calls'=>0];
 // Exercise the public CLI as well, with an intentionally nonexistent socket.
 // The expected validation error proves ConnectionFactory was never reached.
 $command=[PHP_BINARY,$input['repo'].'/sif/scripts/apply-structure-migration-prefix.php','--plan',
  '--reviewed-plan='.$input['plan'],'--expected-plan-sha256='.$input['plan_sha256'],
  '--expected-schema='.$schema,'--expected-server-uuid='.$input['uuid'],'--limit='.$limit];
 $env=getenv();$env['SIF_ENV']='test';$env['SIF_DB_DSN']='mysql:unix_socket='.$input['private_dir'].'/must-not-exist.sock;dbname='.$schema;
 $env['SIF_DB_USER']='root';$env['SIF_DB_PASSWORD']='';
 $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
 prove(is_resource($process),'CLI_BOUNDARY_PROCESS_FAILED');fclose($pipes[0]);
 $stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
 $cli=json_decode($stderr,true,512,JSON_THROW_ON_ERROR);
 prove($exit===2&&($cli['error_code']??null)===$reason&&$stdout==='','CLI_BOUNDARY_FAILED_BEFORE_CONNECTION');
 $cliRejections[]=['limit'=>$limit,'target_kind'=>$limit===91?'isolated':'protected','exit'=>$exit,'error_code'=>$cli['error_code'],'nonexistent_socket'=>true];
}
$faults=[];$ordinary=[];$replay=[];$review=null;
if($input['mode']==='bounded'){
 $args=[$db,$input['plan'],$input['plan_sha256'],$input['schema'],$input['uuid'],90];
 $review=$runner->planStructurePrefix(...$args);
 prove($review['remaining_selected_count']===1&&$review['review_binding']['baseline90_check_floor']===1&&$review['review_binding']['baseline90_check_names']===$before['present_names'],'NEW90_REVIEW_MUST_BIND_ORIGINAL1_NAME');
 durable('original-review90-used-for-all-resumes.json',$review);
 $apply=fn()=>$runner->migrateStructurePrefix(...[...$args,$review,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]);
 $db->stage='FIRST_GROUP_FAULT';$faults[]=caught($apply);prove(end($faults)==='INJECTED_AFTER_FIRST_GROUP_BEFORE_LEDGER90','FIRST_FAULT_DID_NOT_OCCUR');
 $partial=$runner->planStructurePrefix(...$args);durable('partial90-review-after-first-group.json',$partial);
 $names=$partial['baseline90_progress']['present_names'];
 prove($partial['remaining_selected_count']===1&&count($names)>1&&count($names)<53&&array_diff($before['present_names'],$names)===[],'PARTIAL_PROGRESS_NOT_MONOTONE');
 prove($partial['review_binding']['baseline90_check_names']===$names&&$partial['review_binding']['baseline90_check_floor']===count($names)&&$partial['review_binding_sha256']!==$review['review_binding_sha256'],'PARTIAL_NAMES_AND_COUNT_NOT_SHA_BOUND');
 $db->stage='ALL_DDL_FAULT';$faults[]=caught($apply);prove(end($faults)==='INJECTED_AFTER_ALL_DDL_BEFORE_LEDGER90','SECOND_FAULT_DID_NOT_OCCUR');
 $complete=$runner->planStructurePrefix(...$args);durable('complete90-review-before-ledger.json',$complete);
 prove($complete['remaining_selected_count']===1&&$complete['baseline90_progress']['check_count']===53&&array_diff($names,$complete['baseline90_progress']['present_names'])===[]&&$db->records===0,'COMPLETE_DDL_MUST_KEEP_LEDGER147');
 $db->stage='REGISTER_NO_DDL';$oldExec=$db->execs;$first=$apply();durable('canonical90-increment-result.json',$first);
 prove($first['newly_registered']===1&&$first['remaining_selected_count']===0&&$db->execs===$oldExec&&$db->records===1,'FINAL_RESUME_MUST_ONLY_RECORD90');
 $db->stage='REPLAY';$old=[$db->ddl,$db->execs,$db->prepares,$db->records];$db->fullPlans=0;
 $replay=$apply();prove($replay['newly_registered']===0&&$old===[$db->ddl,$db->execs,$db->prepares,$db->records]&&$db->fullPlans===2,'REPLAY_MUST_HAVE_ZERO_EXEC_INSERT_PREPARE_AND_TWO_GLOBAL_PLANS');
 prove(array_keys($db->postflights)===array_keys($review['review_binding']['selected_files']),'REPLAY_MUST_PHYSICALLY_POSTFLIGHT_ALL90');
}else{
 $db->stage='ORDINARY_NEW';$reason=caught(fn()=>$runner->migrate($db));
 prove($reason==='STOP_AFTER_CANONICAL90_RECORD_BEFORE_SEEDS'&&$db->records===1&&$db->seedAttempts===0,'ORDINARY90_MUST_STOP_AT_RECORD_BEFORE_SEEDS');
 $db->stage='ORDINARY_REPLAY';$oldDdl=$db->ddl;$reason2=caught(fn()=>$runner->migrate($db));
 prove($reason2==='STOP_BEFORE_ANY_SEED_SQL'&&$db->ddl===$oldDdl&&$db->records===1&&$db->ordinarySkippedGuard===1&&$db->seedAttempts===1,'ORDINARY_REGISTERED90_MUST_CHECK_PHYSICAL_STATE_BEFORE_SKIP');
 $ordinary=['new90_expected_stop'=>$reason,'registered90_expected_stop'=>$reason2,'full_ordinary_migrate_success_claimed'=>false,'seeds_executed'=>false,'before_seed_sql_tripwire'=>true,'registered90_physical_postflight'=>1,'canonical_ledger_ensure_noop_calls'=>$db->ordinaryEnsure];
}
$after=$guard->inspect($db);prove($after['present_count']===53&&$after['missing_count']===0&&$db->ddl===19&&count($db->checkNames)===52&&count(array_unique($db->targets))===19,'FINAL53_CHECK_CONTRACTS_REQUIRED');
prove((int)$db->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn()===148&&$db->records===1,'FINAL148_CANONICAL_LEDGER_REQUIRED');
$result=['status'=>'PASS','mode'=>$input['mode'],'same_canonical_runner'=>true,'canonical_ledger_before'=>147,'canonical_ledger_after'=>148,'canonical_records_observed'=>1,'added_check_count'=>52,'atomic_add_groups'=>19,'ddl_drop_or_row_dml_outside_ledger'=>0,'same_original_review_resumed'=>$input['mode']==='bounded','faults'=>$faults,'replay_new_records'=>$replay['newly_registered']??null,'replay_exec_and_insert_prepare_calls'=>$input['mode']==='bounded'?0:null,'replay_full_plans'=>$input['mode']==='bounded'?$db->fullPlans:null,'replay_physical_postflights'=>count($db->postflights),'ordinary'=>$ordinary,'boundary_rejections'=>$rejections,'cli_boundary_rejections'=>$cliRejections,'final_guard'=>$after,'assertions'=>$assertions,'private_result_persisted_before_stdout'=>true];
durable('native-final-result.json',$result);echo json_encode($result,JSON_THROW_ON_ERROR),PHP_EOL;
'''


def pins():
    files = [*sorted((REPO / 'sif/src').rglob('*.php')),
             *sorted((REPO / 'sif/src/Database').glob('*.json')),
             *sorted((REPO / 'sif/database/migrations').glob('*.sql')),
             *sorted((REPO / 'sif/database/seeds').glob('*.sql')),
             REPO / 'sif/scripts/apply-structure-migration-prefix.php', PLAN,
             Path(__file__).resolve(), Path(prior.__file__).resolve(),
             *[Path(__file__).resolve().parent / name for name in (
                 'additive_schema_runner.py', 'private_io.py',
                 'test_private_four_db_support.py', 'nonfiscal_batch_runner.py')]]
    need(sha(PLAN) == PLAN_SHA and sha(REPO / 'sif/database/migrations' / MIGRATION) == SQL_SHA,
         'EXACT_CURRENT90_PLAN_AND_SOURCE_REQUIRED')
    return {str(f): sha(f) for f in files}


def primary_keys(db):
    with db.cursor() as cur:
        cur.execute("SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND INDEX_NAME='PRIMARY' ORDER BY TABLE_NAME,SEQ_IN_INDEX")
        out = {}
        for row in cur.fetchall():
            out.setdefault(row['TABLE_NAME'], []).append(row['COLUMN_NAME'])
    return out


def data_state(db, keys, exclude90=False):
    return {table: ordered_readback(db, table, columns,
                [(MIGRATION,)] if table == 'sif_schema_migration' and exclude90 else ())
            for table, columns in keys.items()}


def structure_state(db):
    """Definitions and counters excluding only CHECKs; no mutable optimizer stats."""
    queries = {
        'tables': 'SELECT TABLE_NAME,TABLE_TYPE,ENGINE,ROW_FORMAT,TABLE_COLLATION,CREATE_OPTIONS,TABLE_COMMENT,AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME',
        'columns': 'SELECT TABLE_NAME,COLUMN_NAME,ORDINAL_POSITION,COLUMN_DEFAULT,IS_NULLABLE,COLUMN_TYPE,CHARACTER_SET_NAME,COLLATION_NAME,EXTRA,COLUMN_COMMENT,GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION',
        'indexes': 'SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,COLLATION,SUB_PART,NULLABLE,INDEX_TYPE,COMMENT,INDEX_COMMENT,IS_VISIBLE,EXPRESSION FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX',
        'foreign_keys': 'SELECT CONSTRAINT_NAME,TABLE_NAME,UNIQUE_CONSTRAINT_NAME,REFERENCED_TABLE_NAME,MATCH_OPTION,UPDATE_RULE,DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME',
        'key_columns': "SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,ORDINAL_POSITION,POSITION_IN_UNIQUE_CONSTRAINT,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION",
        'triggers': 'SELECT TRIGGER_NAME,EVENT_MANIPULATION,EVENT_OBJECT_TABLE,ACTION_ORDER,ACTION_CONDITION,ACTION_STATEMENT,ACTION_ORIENTATION,ACTION_TIMING,SQL_MODE,DEFINER,CHARACTER_SET_CLIENT,COLLATION_CONNECTION,DATABASE_COLLATION FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME',
    }
    result = {}
    with db.cursor() as cur:
        for name, sql in queries.items():
            cur.execute(sql)
            result[name] = [{k: typed_cell(v) for k, v in row.items()} for row in cur.fetchall()]
    return result


def check_state(db):
    with db.cursor() as cur:
        cur.execute("SELECT t.TABLE_NAME,t.CONSTRAINT_NAME,t.ENFORCED,c.CHECK_CLAUSE FROM information_schema.TABLE_CONSTRAINTS t JOIN information_schema.CHECK_CONSTRAINTS c ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME WHERE t.TABLE_SCHEMA=DATABASE() AND t.CONSTRAINT_TYPE='CHECK' ORDER BY t.CONSTRAINT_NAME")
        return cur.fetchall()


def prepare(folder, mode, input_path, receipt_path, receipt_sha):
    folder = prior.private_path(folder)
    source_input = prior.private_path(input_path)
    receipt_path = prior.private_path(receipt_path)
    need(sha(receipt_path) == receipt_sha, 'EXACT_COMPLETED_C20_RECEIPT_REQUIRED')
    receipt = json.loads(receipt_path.read_text())
    need(receipt.get('status') == 'PASS' and receipt.get('canonical_ledger_after') == 147,
         'COMPLETED_C20_LEDGER147_PROOF_REQUIRED')
    old = json.loads(source_input.read_text())
    matching_labs = [lab for lab in prior.LABS.values()
                     if old['socket'] == lab['socket'] and old['uuid'] == lab['uuid']]
    need(len(matching_labs) == 1, 'CLOSED_COMPLETED_C20_LAB_REQUIRED')
    lab = matching_labs[0]
    need(mode == 'ordinary' or lab == prior.LABS['fresh'], 'BOUNDED_INCREMENT_REQUIRES_ORIGINAL_LEGACY_LAB')
    need(re.fullmatch(r'migration_lab_[A-Za-z0-9_]{1,50}', old['schema']), 'PRIVATE_LAB_SCHEMA_REQUIRED')
    source_pins = pins()
    canonical = {p.name: sha(p) for p in sorted((REPO / 'sif/database/migrations').glob('*.sql'))}
    need(len(canonical) == 148, 'EXACT148_CANONICAL_SOURCES_REQUIRED')
    db = prior.connection(lab, old['schema'])
    with db.cursor() as cur:
        cur.execute('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE')
        ledger = cur.fetchall()
        need({r['MIGRATION_FILE']: r['SHA256'] for r in ledger} == {k: v for k, v in canonical.items() if k != MIGRATION}, 'NATURAL_CANONICAL147_REQUIRED_NO_LEDGER_REPAIR')
    counts = prior.schema_counts(db)
    need(counts == {'tables': 169, 'columns': 2220, 'indexes_distinct_per_table': 669,
                    'indexed_columns': 966, 'foreign_keys': 215, 'checks': 140}, 'SEALED_C20_SCHEMA_SHAPE_REQUIRED')
    keys = primary_keys(db)
    need(len(keys) == 169, 'ALL_TABLE_PRIMARY_KEYS_REQUIRED_FOR_PRESERVATION_PROOF')
    checks = check_state(db)
    manifest = json.loads((REPO / 'sif/src/Database/sif-baseline-check-contracts.json').read_text())
    existing = {r['CONSTRAINT_NAME'] for r in checks}
    allowed = {r['name']: r['table'] for r in manifest['checks'] if r['name'] not in existing}
    need(len(allowed) == 52 and len(set(allowed.values())) == 19, 'EXACT52_ABSENT_CHECKS19_GROUPS_REQUIRED')
    baseline = {'all147_ledger_cells': ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE']),
                'primary_keys': keys, 'all169_table_cells': data_state(db, keys), 'structure': structure_state(db),
                'checks': checks, 'counts': counts}
    if mode == 'bounded':
        need(baseline['all147_ledger_cells'] == receipt.get('private_full147_ledger_fingerprint'), 'C20_LEGACY_RECEIPT147_ALL_CELLS_NOT_MATCHED')
    else:
        old_case_path = source_input.parent / 'case.json'
        need(sha(old_case_path) == receipt.get('private_case_sha256'), 'C20_FRESH_PROOF_CASE_NOT_MATCHED')
        old_case = json.loads(old_case_path.read_text())
        need(old_case['input'] == str(source_input) and old_case['input_sha256'] == sha(source_input)
             and old_case['schema'] == old['schema'], 'C20_FRESH_PROOF_INPUT_AND_TARGET_NOT_MATCHED')
        if lab == prior.LABS['historical']:
            old_baseline_path = prior.private_path(old_case['baseline'])
            need(sha(old_baseline_path) == old_case['baseline_sha256'], 'C20_ORIGINAL_DATA_BASELINE_CHANGED')
            original = json.loads(old_baseline_path.read_text())
            columns = original['private_original_columns']
            actual_originals = {table: ordered_readback(db, table, ['ID'], columns=projection)
                                for table, projection in columns.items()}
            claims = ordered_readback(db, 'historical_invoice_legacy_coverage', ['ID'])
            need(actual_originals == original['original_cells'] and claims == original['claims'],
                 'ACCREDITED_C20_ORIGINAL294413_CELLS_OR63977_CLAIMS_DIVERGED')
            need(sum(v['rows'] for k, v in actual_originals.items() if k != 'sif_version_state') == 294413
                 and claims['rows'] == 63977, 'EXACT_ACCREDITED_HISTORICAL_CORPUS_REQUIRED')
            baseline['accredited_historical_originals'] = {
                'columns': columns, 'fingerprints': actual_originals, 'claims': claims,
                'original_rows_excluding_control_singleton': 294413,
                'original_baseline_private': str(old_baseline_path),
                'original_baseline_sha256': sha(old_baseline_path)}
    db.close()
    folder.mkdir(mode=0o700, exist_ok=False)
    baseline_path = save(folder / 'before-private.json', baseline)
    script = prior.write_text(folder / 'native.php', PHP)
    inputs = {'repo': str(REPO), 'schema': old['schema'], 'socket': lab['socket'], 'uuid': lab['uuid'],
              'mode': mode, 'private_dir': str(folder), 'plan': str(PLAN), 'plan_sha256': PLAN_SHA,
              'pins': source_pins, 'baseline': str(baseline_path), 'baseline_sha256': sha(baseline_path),
              'allowed_checks': allowed}
    input_file = save(folder / 'input.json', inputs)
    case = {'format': 'PRISMA_SIF_BASELINE90_INCREMENT_CASE_V1', 'mode': mode, 'schema': old['schema'],
            'lab': lab, 'pins': source_pins, 'php': str(script), 'php_sha256': sha(script),
            'input': str(input_file), 'input_sha256': sha(input_file), 'baseline': str(baseline_path),
            'baseline_sha256': sha(baseline_path), 'prior_input': str(source_input), 'prior_input_sha256': sha(source_input),
            'prior_receipt': str(receipt_path), 'prior_receipt_sha256': receipt_sha,
            'container_name': 'migration-baseline90-' + mode + '-' + uuid.uuid4().hex[:12],
            'prepared_utc': datetime.datetime.now(datetime.timezone.utc).isoformat()}
    save(folder / 'case.json', case)
    return {'status': 'PREPARED_SELECT_ONLY', 'schema': case['schema'], 'case_private': str(folder / 'case.json')}


def load_case(folder):
    folder = prior.private_path(folder)
    case = json.loads((folder / 'case.json').read_text())
    need(case['lab'] in prior.LABS.values() and case['mode'] in ('bounded', 'ordinary'), 'CLOSED_LAB_CASE_REQUIRED')
    need(re.fullmatch(r'migration_lab_[A-Za-z0-9_]{1,50}', case['schema']), 'ISOLATED_SCHEMA_REQUIRED')
    need(all(sha(p) == h for p, h in case['pins'].items()), 'FROZEN_RUNTIME_CHANGED')
    for key in ('input', 'php', 'baseline', 'prior_input', 'prior_receipt'):
        need(sha(prior.private_path(case[key])) == case[key + '_sha256'], 'PRIVATE_CASE_INPUT_CHANGED')
    return folder, case


def verify_container(case):
    info = prior.inspect(case['container_name'])
    need(info['HostConfig']['NetworkMode'] == 'none' and not info['NetworkSettings']['Ports']
         and not info['HostConfig']['AutoRemove'], 'DURABLE_NETWORKLESS_PHP_REQUIRED')
    need(info['Config']['Cmd'] == ['php', case['php'], case['input']], 'DURABLE_PHP_COMMAND_CHANGED')
    mounts = {(m['Source'], m['Destination'], m['RW']) for m in info['Mounts']}
    need((str(REPO), str(REPO), False) in mounts and (str(BASE), str(BASE), True) in mounts, 'DURABLE_PHP_MOUNTS_CHANGED')
    return info


def launch(folder):
    folder, case = load_case(folder)
    if (folder / 'launch.json').exists():
        info = verify_container(case)
        return {'status': 'ALREADY_LAUNCHED_NO_REEXECUTION', 'running': info['State']['Running']}
    names = docker(['ps', '-a', '--filter', 'name=^/' + case['container_name'] + '$', '--format', '{{.ID}}']).stdout.strip()
    if not names:
        need(shutil.disk_usage(BASE).free > 1_500_000_000, 'AT_LEAST1_5GB_DISK_REQUIRED_BEFORE_PHP')
        active = docker(['ps', '--filter', 'ancestor=verifactu-php:8.4', '--format', '{{.ID}}']).stdout.splitlines()
        need(len(active) < 2, 'TWO_PHP_SLOTS_BUSY')
        db = prior.connection(case['lab'], case['schema'])
        baseline = json.loads(Path(case['baseline']).read_text())
        need(ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE']) == baseline['all147_ledger_cells']
             and data_state(db, baseline['primary_keys']) == baseline['all169_table_cells']
             and structure_state(db) == baseline['structure'] and check_state(db) == baseline['checks'],
             'SEALED147_PRESTATE_CHANGED_NO_RESET_ALLOWED')
        db.close()
        docker(['run', '--detach', '--name', case['container_name'], '--network=none', '--user', str(os.getuid()) + ':' + str(os.getgid()),
                '--mount', 'type=bind,src=' + str(REPO) + ',dst=' + str(REPO) + ',readonly',
                '--mount', 'type=bind,src=' + str(BASE) + ',dst=' + str(BASE),
                'verifactu-php:8.4', 'php', case['php'], case['input']])
    info = verify_container(case)
    save(folder / 'launch.json', {'container_id': info['Id'], 'image_id': info['Image'],
         'started_at': info['State']['StartedAt'], 'network': 'none', 'auto_remove': False})
    return {'status': 'LAUNCHED_DURABLE', 'container_name': case['container_name'], 'mode': case['mode']}


def collect(folder):
    folder, case = load_case(folder)
    info = verify_container(case)
    if info['State']['Running']:
        return {'status': 'STILL_RUNNING', 'container_name': case['container_name']}
    attempt = Path(tempfile.mkdtemp(prefix='collect-', dir=folder)); attempt.chmod(0o700)
    logs = docker(['logs', case['container_name']], check=False)
    prior.write_text(attempt / 'native.log', logs.stdout + logs.stderr)
    need(info['State']['ExitCode'] == 0 and not info['State']['Error'], 'ACTUAL_NATIVE_EXIT_NONZERO')
    native = json.loads(logs.stdout)
    native_file = folder / 'native-final-result.json'
    need(native == json.loads(native_file.read_text()) and native_file.stat().st_mode & 0o777 == 0o600, 'ATOMIC_NATIVE_RESULT_NOT_MATCHED')
    baseline = json.loads(Path(case['baseline']).read_text())
    db = prior.connection(case['lab'], case['schema'])
    counts = prior.schema_counts(db)
    need(counts == baseline['counts'] | {'checks': 192}, 'FINAL169_TABLE2220_COLUMN192_CHECK_SHAPE_DIFFERS')
    cells = data_state(db, baseline['primary_keys'], exclude90=True)
    need(cells == baseline['all169_table_cells'], 'PREEXISTING_ALL169_TABLE_CELLS_OR147_LEDGER_TIMESTAMPS_CHANGED')
    need(structure_state(db) == baseline['structure'], 'COLUMNS_INDEXES_FK_TRIGGERS_DEFAULTS_OR_COUNTERS_CHANGED')
    now_checks = check_state(db)
    by_name = {r['CONSTRAINT_NAME']: r for r in now_checks}
    need(all(by_name.get(r['CONSTRAINT_NAME']) == r for r in baseline['checks']), 'PREEXISTING140_CHECKS_CHANGED')
    historical = baseline.get('accredited_historical_originals')
    if historical:
        need(sha(historical['original_baseline_private']) == historical['original_baseline_sha256'],
             'ACCREDITED_ORIGINAL_PRIVATE_BASELINE_CHANGED')
        projected = {table: ordered_readback(db, table, ['ID'], columns=columns)
                     for table, columns in historical['columns'].items()}
        need(projected == historical['fingerprints'] and
             ordered_readback(db, 'historical_invoice_legacy_coverage', ['ID']) == historical['claims'],
             'ORIGINAL294413_CELLS_SINGLETON_OR63977_CLAIMS_CHANGED')
    with db.cursor() as cur:
        cur.execute('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE')
        ledger = cur.fetchall()
        canonical = {p.name: sha(p) for p in sorted((REPO / 'sif/database/migrations').glob('*.sql'))}
        need(len(ledger) == 148 and {r['MIGRATION_FILE']: r['SHA256'] for r in ledger} == canonical, 'FINAL_CANONICAL148_IDENTITY_DIFFERS')
        cur.execute('SELECT @@foreign_key_checks AS fk,@@unique_checks AS uq')
        need(cur.fetchone() == {'fk': 1, 'uq': 1}, 'CONSTRAINT_CHECKS_RELAXED')
    db.close()
    load_case(folder)
    evidence = {'format': 'PRISMA_SIF_BASELINE90_REAL_INCREMENT_EVIDENCE_V1', 'status': 'PASS', 'mode': case['mode'],
        'actual_docker_exit': info['State']['ExitCode'], 'actual_collector_completed': True,
        'canonical_ledger_before': 147, 'canonical_ledger_after': 148, 'all147_original_ledger_cells_timestamps_preserved': True,
        'all169_preexisting_table_cells_preserved': True, 'all140_preexisting_checks_preserved': True,
        'all_columns_indexes_fk_triggers_table_defaults_and_counters_preserved': True,
        'final_schema_counts': counts, 'private_case_sha256': sha(folder / 'case.json'),
        'private_baseline_sha256': case['baseline_sha256'], 'private_native_sha256': sha(native_file),
        'private_prior_receipt_sha256': case['prior_receipt_sha256'], 'runtime_and_sql_pin_count': len(case['pins']),
        'source_pins_stable': True, 'protected_or_real_database_sql_executed': False, 'seeds_or_fiscal_services_executed': False,
        'whole95_dump_data_restored_or_certified': False, 'ledger_manually_modified': False, 'native': native,
        'accredited_original294413_cells_singleton_and63977_claims_preserved': bool(historical),
        'finished_utc': datetime.datetime.now(datetime.timezone.utc).isoformat()}
    path = save(attempt / 'evidence.json', evidence)
    return {'status': 'PASS', 'mode': case['mode'], 'evidence_private': str(path), 'evidence_sha256': sha(path)}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action', choices=('prepare', 'launch', 'collect'))
    parser.add_argument('--case-private', required=True)
    parser.add_argument('--mode', choices=('bounded', 'ordinary'))
    parser.add_argument('--prior-input-private')
    parser.add_argument('--prior-receipt-private')
    parser.add_argument('--expected-prior-receipt-sha256')
    args = parser.parse_args()
    need(os.getenv('PRISMA_TEST_SIF_BASELINE90_INCREMENT') == 'YES', 'EXPLICIT_LAB_ONLY_TEST_OPT_IN_REQUIRED')
    if args.action == 'prepare':
        need(all((args.mode, args.prior_input_private, args.prior_receipt_private, args.expected_prior_receipt_sha256)), 'EXPLICIT_PRIOR_PROOF_AND_MODE_REQUIRED')
        result = prepare(args.case_private, args.mode, args.prior_input_private, args.prior_receipt_private, args.expected_prior_receipt_sha256)
    else:
        result = (launch if args.action == 'launch' else collect)(args.case_private)
    print(json.dumps(result))
    return 3 if result['status'] == 'STILL_RUNNING' else 0


if __name__ == '__main__':
    try:
        raise SystemExit(main())
    except prior.Stop as error:
        print(json.dumps({'status': 'REVIEW', 'reason': str(error)}))
        raise SystemExit(2)
