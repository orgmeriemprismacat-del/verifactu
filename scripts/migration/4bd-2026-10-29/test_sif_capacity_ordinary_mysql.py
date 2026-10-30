#!/usr/bin/env python3
"""Opt-in fresh58->canonical146->ordinary147->bounded148 native lab test.

Fixture restoration reuses the existing pinned95 DDL and original58 ledger
fixture. Every subsequent record is written by the real MigrationRunner.
Durable named PHP processes survive caller loss. No application data import.
"""
from __future__ import annotations
import argparse
import datetime
import json
import os
from pathlib import Path
import re
import shutil
import tempfile
import uuid

import additive_schema_runner as ddl
import nonfiscal_batch_runner as batches
import test_sif_additive_dashboard_prefix_mysql as full
import test_sif_baseline_checks_increment_mysql as baseline
from test_private_four_db_support import ordered_readback

REPO, BASE, PLAN = baseline.REPO, baseline.BASE, baseline.PLAN
prior = baseline.prior
need, sha, save, docker = baseline.need, baseline.sha, baseline.save, baseline.docker
LAB = prior.LABS['fresh']
CAPACITY = '2026_10_30_000001_widen_uc090_reviewer_action_code.sql'
CAPACITY_SHA = 'e40fe65af1e689937f9ccf2dd93c77e8c92b82680276163fe5b6937564de7089'
PHP = r'''<?php
declare(strict_types=1);
umask(0077);
$input=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
require $input['repo'].'/sif/src/autoload.php';
use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Database\Uc090ReviewerActionCapacityMigrationGuard as Capacity;
use Prisma\Sif\Database\SifBaselineCheckReconciliationGuard as Baseline;
$assertions=0;
function prove(bool $ok,string $why):void {global $assertions;++$assertions;if(!$ok)throw new RuntimeException($why);}
function durable(string $name,array $value):void {
 global $input;prove(preg_match('/^[A-Za-z0-9_.-]+$/D',$name)===1,'PRIVATE_FILENAME_REQUIRED');
 $path=$input['private_dir'].'/'.$name;prove(!file_exists($path),'PRIVATE_PROOF_ALREADY_EXISTS');
 $tmp=tempnam($input['private_dir'],'.proof-');prove(is_string($tmp),'PRIVATE_TEMP_FAILED');chmod($tmp,0600);
 $f=fopen($tmp,'wb');$raw=json_encode($value,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
 prove(fwrite($f,$raw)===strlen($raw)&&fflush($f),'PRIVATE_WRITE_FAILED');if(function_exists('fsync'))fsync($f);fclose($f);
 prove(link($tmp,$path),'PRIVATE_PUBLISH_FAILED');unlink($tmp);
}
function blocked(callable $f):?string {try{$f();return null;}catch(Throwable $e){return $e->getMessage();}}
final class CapacityStatement extends PDOStatement {
 private ?array $boundParams=null;
 protected function __construct(private CapacityPdo $owner){}
 public function execute(?array $params=null):bool {
  $this->boundParams=$params;$record=$this->owner->beforeStatement($this->queryString,$params);
  $ok=parent::execute($params);if($record&&$ok)$this->owner->afterRecord($params);return $ok;
 }
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {
  return $this->owner->metadataFault($this->queryString,$this->boundParams,parent::fetchAll($mode,...$args));
 }
}
final class CapacityPdo extends PDO {
 public string $stage='INITIAL';public int $phase=0,$execCalls=0,$capacityAlters=0,$baselineGroups=0,$ledgerPrepares=0,$seedTripwires=0,$metadataFaultCount=0,$fullPlans=0;
 public array $newRecords=[],$triggerDrops=[],$checkDrops=[],$baselineNames=[],$postflights=[],$ordinaryCapacityPost=[],$ordinaryBaselinePost=[];
 private const LEDGER='INSERT INTO sif_schema_migration (MIGRATION_FILE, SHA256) VALUES (?, ?)';
 public function __construct(private array $input){
  parent::__construct('mysql:unix_socket='.$input['socket'].';dbname='.$input['schema'].';charset=utf8mb4','root','',
   [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
  parent::exec('SET NAMES utf8mb4');parent::exec("SET SESSION time_zone='+00:00'");
  $this->setAttribute(PDO::ATTR_STATEMENT_CLASS,[CapacityStatement::class,[$this]]);
 }
 public function pin():void {
  foreach($this->input['pins']as$p=>$s)prove(hash_file('sha256',$p)===$s,'C22_FROZEN_SOURCE_CHANGED');
  prove(hash_file('sha256',$this->input['baseline'])===$this->input['baseline_sha256'],'C22_FIXTURE_BASELINE_CHANGED');
 }
 private function noSeed():void {
  foreach(debug_backtrace(0)as$f)if(($f['class']??null)===MigrationRunner::class&&($f['function']??null)==='seed'){
   ++$this->seedTripwires;throw new RuntimeException('STOP_BEFORE_ANY_SEED_SQL');
  }
 }
 private function readOnly(string $sql):void {
  $this->noSeed();prove(preg_match('/^\s*SELECT\b/i',$sql)===1,'ONLY_SELECT_OR_CANONICAL_LEDGER_PREPARE');
  if(str_starts_with($sql,'SELECT DATABASE() AS SCHEMA_NAME,@@server_uuid AS SERVER_UUID,'))++$this->fullPlans;
  $inPlan=false;$file=null;$capacityPost=false;$baselinePost=false;
  foreach(debug_backtrace(0)as$f){
   if(($f['class']??null)===MigrationRunner::class){
    if(($f['function']??null)==='planStructurePrefix')$inPlan=true;
    if(($f['function']??null)==='assertStructurePrefixAfter')$file=basename((string)($f['args'][1]??''));
   }
   if(($f['class']??null)===Capacity::class&&in_array($f['function']??null,['assertAfterOrdinary','assertRegisteredOrdinary'],true))$capacityPost=true;
   if(($f['class']??null)===Baseline::class&&($f['function']??null)==='assertAfter')$baselinePost=true;
  }
  if($capacityPost&&str_contains($sql,'UC090_CAPACITY_MYSQL_VERSION'))$this->ordinaryCapacityPost[$this->stage]=true;
  if($baselinePost&&str_contains($sql,'BASELINE_CHECK_MYSQL_VERSION'))$this->ordinaryBaselinePost[$this->stage]=true;
  if($this->stage==='PREFIX90_REPLAY'&&!$inPlan&&is_string($file))$this->postflights[$file]=true;
  if($this->stage==='REGISTERED147_REPLAY'&&str_contains($sql,'BASELINE_CHECK_MYSQL_VERSION'))throw new RuntimeException('STOP_BEFORE_PENDING90');
 }
 public function query(string $sql,?int $mode=null,mixed ...$args):PDOStatement|false {
  $this->readOnly($sql);return $mode===null?parent::query($sql):parent::query($sql,$mode,...$args);
 }
 public function prepare(string $sql,array $options=[]):PDOStatement|false {
  $this->noSeed();
  if($sql===self::LEDGER){prove($this->stage!=='PREFIX90_REPLAY','ZERO_REPLAY_PREPARED_LEDGER_INSERT');++$this->ledgerPrepares;}
  else $this->readOnly($sql);
  return parent::prepare($sql,$options);
 }
 public function beforeStatement(string $sql,?array $params):bool {
  if($sql!==self::LEDGER){$this->readOnly($sql);return false;}
  $this->pin();prove(is_array($params)&&count($params)===2&&($this->input['canonical'][$params[0]]??null)===$params[1],'EXACT_CANONICAL_RECORD_ARGUMENTS_REQUIRED');
  $canonical=false;foreach(debug_backtrace(0)as$f)if(($f['class']??null)===MigrationRunner::class&&($f['function']??null)==='recordCanonicalMigration')$canonical=true;
  prove($canonical&&!isset($this->newRecords[$params[0]]),'ONLY_CANONICAL_RUNNER_MAY_WRITE_EACH_RECORD_ONCE');
  if(str_starts_with($this->stage,'ORDINARY89'))prove($params[0]===Capacity::MIGRATION,'ORDINARY_STOP_MUST_PRECEDE90_RECORD');
  if(str_starts_with($this->stage,'REGISTERED'))throw new RuntimeException('REGISTERED_REPLAY_ATTEMPTED_RECORD');
  return true;
 }
 public function afterRecord(?array $params):void {
  $this->newRecords[$params[0]]=$params[1];$this->checkpoint('after-canonical-record');
  if($this->stage==='ORDINARY89_RESUME'){
   prove($params[0]===Capacity::MIGRATION,'EXPECTED89_RECORD');throw new RuntimeException('STOP_AFTER_CANONICAL89_RECORD_BEFORE90');
  }
 }
 public function checkpoint(string $label):void {
  durable(sprintf('phase-%03d-%s.json',++$this->phase,$label),['stage'=>$this->stage,
   'canonical_records_observed'=>count($this->newRecords),'ledger_rows'=>(int)$this->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn(),
   'capacity_alters'=>$this->capacityAlters,'baseline90_groups'=>$this->baselineGroups,'fixture_sha256'=>$this->input['baseline_sha256']]);
 }
 public function metadataFault(string $sql,?array $params,array $rows):array {
  if($this->stage==='REGISTERED147_METADATA128'&&$params===['uc090_postpayment_reviewer_grant']
    &&str_contains($sql,'information_schema.COLUMNS')&&str_contains($sql,'COLUMN_TYPE')){
   $changed=false;foreach($rows as&$row)if(($row['COLUMN_NAME']??null)==='ACTION_CODE'){
    prove($row['COLUMN_TYPE']==='varchar(64)','NATIVE_COLUMN_MUST_BE64_BEFORE_SIMULATED_FAULT');$row['COLUMN_TYPE']='varchar(128)';$changed=true;
   }unset($row);prove($changed,'EXPLICIT_METADATA_FAULT_NOT_APPLIED');++$this->metadataFaultCount;
  }
  return $rows;
 }
 private function code(string $sql):string {return trim((string)preg_replace('~/\*.*?\*/|--[^\r\n]*~s','',$sql));}
 public function exec(string $sql):int|false {
  $this->noSeed();++$this->execCalls;prove($this->stage!=='PREFIX90_REPLAY','ZERO_REPLAY_EXECUTED_SQL');$code=$this->code($sql);
  if(preg_match('/^CREATE TABLE IF NOT EXISTS sif_schema_migration\s*\(/D',$code)===1){
   prove(str_starts_with($this->stage,'ORDINARY')||str_starts_with($this->stage,'REGISTERED'),'ORDINARY_LEDGER_ENSURE_ONLY');return parent::exec($sql);
  }
  if(str_starts_with($this->stage,'ORDINARY89')){
   $this->pin();prove($code===$this->code((string)file_get_contents($this->input['capacity_file'])),'ONLY_ORIGINAL_CAPACITY89_SQL_ALLOWED');
   $result=parent::exec($sql);prove($result!==false,'CAPACITY89_ALTER_FAILED');++$this->capacityAlters;$this->checkpoint('after-capacity89-alter-before-ledger');
   if($this->stage==='ORDINARY89_FAULT')throw new RuntimeException('INJECTED_AFTER_CAPACITY89_ALTER_BEFORE_LEDGER');return $result;
  }
  prove(!str_starts_with($this->stage,'REGISTERED'),'REGISTERED_REPLAY_MUST_NOT_EXECUTE_DDL');
  if($this->stage==='PREFIX90'){
   prove(preg_match('/^ALTER\s+TABLE\s+`[A-Za-z0-9_]+`\s+ADD\s+CONSTRAINT\b/i',$code)===1
    &&preg_match('/\b(?:DROP|TRUNCATE|GRANT|REVOKE|INSERT|UPDATE|DELETE|REPLACE|SET)\b/i',$code)!==1,'ONLY_ADDITIVE90_CHECK_GROUPS_ALLOWED');
   preg_match_all('/\bADD\s+CONSTRAINT\s+`([A-Za-z0-9_]+)`\s+CHECK\b/i',$code,$names);
   foreach($names[1]as$name){prove(!isset($this->baselineNames[$name]),'DUPLICATE90_CHECK');$this->baselineNames[$name]=true;}
   $result=parent::exec($sql);prove($result!==false,'BASELINE90_ADD_FAILED');++$this->baselineGroups;return $result;
  }
  prove($this->stage==='PREFIX88','UNAPPROVED_SQL_STAGE');
  // The existing EXEC17/20 exceptions are used only by the canonical bounded
  // fixture route. No exception reaches ordinary89 or its registered replay.
  prove(preg_match('/\b(?:TRUNCATE|GRANT|REVOKE)\b/i',$code)!==1&&preg_match('/\bDROP\s+(?!TRIGGER\b|CHECK\b)/i',$code)!==1,'NONAPPROVED_DESTRUCTIVE_SQL');
  prove(preg_match('/(?:^|;)\s*(?:UPDATE|DELETE FROM)\s+(?:sif_version|sif_declaration|factura|operational_event|sif_audit_event)\b/i',$sql)!==1,'PRESERVED_ROW_DML_FORBIDDEN');
  prove(preg_match('/\bSET\s+(?:SESSION\s+)?(?:FOREIGN_KEY_CHECKS|UNIQUE_CHECKS|SQL_MODE)\b/i',$code)!==1,'CONSTRAINT_RELAXATION_FORBIDDEN');
  preg_match_all('/\bDROP\s+TRIGGER\s+(?:IF\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?\s*;/i',$sql,$triggers);
  foreach($triggers[1]as$name){prove(in_array($name,['trg_sif_version_validate_insert','trg_sif_version_validate_update','trg_sif_declaration_validate_insert','trg_sif_version_activation_validate_insert','trg_sif_version_state_validate_pointer'],true),'TRIGGER_DROP_NOT_AUTHORIZED');$this->triggerDrops[]=$name;}
  preg_match_all('/\bDROP\s+CHECK\s+`?([A-Za-z0-9_]+)`?/i',$code,$checks);
  foreach($checks[1]as$name){prove(in_array($name,['chk_withdrawn_auth_state','chk_uc090_review_action'],true)
   &&preg_match('/^ALTER\s+TABLE\b/i',$code)===1&&preg_match('/\bADD\s+CONSTRAINT\s+`?'.preg_quote($name,'/').'`?\s+CHECK\b/i',$code)===1,'CHECK_REPLACEMENT_NOT_AUTHORIZED_ATOMIC_ALTER');$this->checkDrops[]=$name;}
  return parent::exec($sql);
 }
}
prove(preg_match('/^migration_lab_c22_capacity_[a-f0-9]{32}$/D',$input['schema'])===1,'EXACT_NEW_LAB_TARGET_REQUIRED');
$db=new CapacityPdo($input);$db->pin();
prove($db->query('SELECT @@server_uuid')->fetchColumn()===$input['uuid']&&$db->query('SELECT VERSION()')->fetchColumn()==='8.0.40'&&$db->query('SELECT DATABASE()')->fetchColumn()===$input['schema'],'EXACT_NATIVE_CONTEXT_REQUIRED');
prove((int)$db->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn()===58,'FAITHFUL58_ONLY_REQUIRED');
$probe=$db->prepare('SELECT 1');prove($probe instanceof CapacityStatement&&$probe->execute()&&(int)$probe->fetchColumn()===1,'NATIVE_OBSERVER_FACTORY_REQUIRED');
$runner=new MigrationRunner($input['repo'].'/sif/database');prove(count($runner->files())===148,'EXACT148_IMMUTABLE_SOURCES_REQUIRED');
$args=[$db,$input['plan'],$input['plan_sha256'],$input['schema'],$input['uuid']];$prefixes=[];
$db->stage='PREFIX88';
foreach([14,20,26,37,88]as$limit){
 $db->pin();$review=$runner->planStructurePrefix(...[...$args,$limit]);durable('original-prefix'.$limit.'-review.json',$review);
 $result=$runner->migrateStructurePrefix(...[...$args,$limit,$review,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]);
 prove((int)$db->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn()===58+$limit,'CANONICAL_PREFIX_LEDGER_COUNT_DIFFERS');
 durable('completed-prefix'.$limit.'-result.json',$result);$prefixes[$limit]=$result['newly_registered'];$db->checkpoint('completed-prefix'.$limit);
}
$width=fn()=>$db->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='uc090_postpayment_reviewer_grant' AND COLUMN_NAME='ACTION_CODE'")->fetchColumn();
prove($width()==='varchar(30)'&&count($db->newRecords)===88,'NATURAL146_EXACT_PREDECESSOR30_REQUIRED');
$ledger=fn()=>$db->query('SELECT MIGRATION_FILE,SHA256,APPLIED_AT FROM sif_schema_migration ORDER BY MIGRATION_FILE')->fetchAll(PDO::FETCH_ASSOC);
$ledger146=$ledger();durable('natural146-canonical-ledger-private.json',$ledger146);
$db->stage='ORDINARY89_FAULT';$fault=blocked(fn()=>$runner->migrate($db));
prove($fault==='INJECTED_AFTER_CAPACITY89_ALTER_BEFORE_LEDGER'&&$width()==='varchar(64)'&&$ledger()===$ledger146&&$db->capacityAlters===1,'FAULT89_MUST_PRESERVE146_LEDGER_AFTER_COMMITTED_ALTER');
durable('committed89-alter-before-ledger147.json',['reason'=>$fault,'ledger_rows'=>146,'native_width'=>'varchar(64)','canonical89_record_absent'=>true]);
$db->stage='ORDINARY89_RESUME';$execBefore=$db->execCalls;$resume=blocked(fn()=>$runner->migrate($db));
prove($resume==='STOP_AFTER_CANONICAL89_RECORD_BEFORE90'&&$db->capacityAlters===1&&count($db->newRecords)===89
 &&(int)$db->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn()===147,'ORDINARY89_RESUME_MUST_RECORD_WITHOUT_SECOND_ALTER');
$ledger147=$ledger();durable('natural147-after-ordinary89-private.json',$ledger147);
prove(count($ledger147)===147&&array_values(array_filter($ledger147,fn($r)=>$r['MIGRATION_FILE']!==Capacity::MIGRATION))===$ledger146,'ALL146_LEDGER_CELLS_AND_TIMESTAMPS_MUST_SURVIVE_NEW89');
$db->stage='REGISTERED147_METADATA128';$before=[$db->capacityAlters,count($db->newRecords),$db->baselineGroups];$divergent=blocked(fn()=>$runner->migrate($db));
prove(is_string($divergent)&&str_contains($divergent,'REVIEW')&&$db->metadataFaultCount===1
 &&$before===[$db->capacityAlters,count($db->newRecords),$db->baselineGroups]&&$ledger()===$ledger147,'SIMULATED128_REGISTERED89_MUST_BLOCK_BEFORE_DDL_OR_RECORD');
durable('registered147-simulated-column128-review.json',['reason'=>$divergent,'metadata_faults'=>1,'actual_physical_width_unchanged'=>'varchar(64)','ledger_unchanged'=>true,'simulation_not_real_ddl'=>true]);
$db->stage='REGISTERED147_REPLAY';$registered=blocked(fn()=>$runner->migrate($db));
prove($registered==='STOP_BEFORE_PENDING90'&&isset($db->ordinaryCapacityPost['REGISTERED147_REPLAY'])&&$width()==='varchar(64)'&&$ledger()===$ledger147,'REGISTERED147_MUST_PHYSICALLY_RECHECK89_AND_PRESERVE_LEDGER');
$db->stage='PREFIX90';$db->pin();$review90=$runner->planStructurePrefix(...[...$args,90]);durable('original-prefix90-review.json',$review90);
prove($review90['remaining_selected_count']===1,'ONLY90_MAY_REMAIN_AFTER_ORDINARY89');
$complete90=$runner->migrateStructurePrefix(...[...$args,90,$review90,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]);
prove($complete90['newly_registered']===1&&$db->baselineGroups===19&&count($db->baselineNames)===52,'CANONICAL90_MUST_ADD52_IN19_GROUPS');
$db->stage='PREFIX90_REPLAY';$old=[$db->execCalls,$db->ledgerPrepares,count($db->newRecords)];$db->fullPlans=0;
$replay90=$runner->migrateStructurePrefix(...[...$args,90,$review90,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]);
prove($replay90['newly_registered']===0&&$old===[$db->execCalls,$db->ledgerPrepares,count($db->newRecords)]&&$db->fullPlans===2
 &&array_keys($db->postflights)===array_keys($review90['review_binding']['selected_files']),'BOUNDED90_REPLAY_MUST_BE_ZERO_WORK_AND90_PHYSICAL_POSTFLIGHTS');
$replayPlans=$db->fullPlans;$db->stage='ORDINARY148_REPLAY';$seedStop=blocked(fn()=>$runner->migrate($db));
prove($seedStop==='STOP_BEFORE_ANY_SEED_SQL'&&$db->seedTripwires===1&&isset($db->ordinaryCapacityPost['ORDINARY148_REPLAY'])
 &&isset($db->ordinaryBaselinePost['ORDINARY148_REPLAY'])&&count($db->newRecords)===90,'REGISTERED148_ORDINARY_MUST_QUALIFY89_AND90_BEFORE_SEEDS');
$guard=(new Baseline())->inspect($db);prove($guard['present_count']===53&&$guard['missing_count']===0,'FINAL53_BASELINE_CONTRACTS_REQUIRED');
prove((int)$db->query('SELECT COUNT(*) FROM historical_invoice_legacy_coverage')->fetchColumn()===0,'NO_TECHNICAL_OR_BUSINESS_BACKFILL_ROWS_EXPECTED');
prove($db->checkDrops===['chk_withdrawn_auth_state','chk_uc090_review_action','chk_uc090_review_action','chk_uc090_review_action','chk_uc090_review_action','chk_uc090_review_action','chk_uc090_review_action']
 &&count($db->triggerDrops)===6&&count(array_unique($db->triggerDrops))===5,'EXACT_EXISTING_LAB_ONLY_DROP_EXCEPTIONS_REQUIRED');
$db->pin();$result=['status'=>'PASS','assertions'=>$assertions,'canonical_initial_count'=>58,'naturally_created_prefix88_count'=>146,'ordinary_capacity_after'=>147,'final_canonical_count'=>148,
 'prefix_stages_new_records'=>$prefixes,'canonical_records_observed'=>count($db->newRecords),'capacity89_actual_alter_calls'=>1,
 'fault_after89_alter_before_record'=>$fault,'resume89_stop'=>$resume,'ordinary89_second_alter_calls'=>0,
 'all146_ledger_cells_timestamps_preserved_at147'=>true,'registered147_metadata128_fault_explicitly_simulated'=>true,'registered147_simulated_review'=>$divergent,
 'registered147_exact_replay_stop'=>$registered,'registered148_exact_replay_stop'=>$seedStop,'ordinary_success_return_claimed'=>false,'seeds_executed'=>false,
 'bounded90_new_records'=>$complete90['newly_registered'],'bounded90_replay_new_records'=>$replay90['newly_registered'],'bounded90_replay_exec_or_insert_prepare'=>0,
 'bounded90_replay_full_plans'=>$replayPlans,'bounded90_replay_physical_postflights'=>count($db->postflights),'baseline90_add_groups'=>19,'baseline90_added_checks'=>52,
 'approved_lab_only_trigger_drop_occurrences'=>$db->triggerDrops,'approved_lab_only_check_replacements'=>$db->checkDrops,'ordinary_drop_occurrences'=>0,'final_guard53_qualified'=>true];
durable('native-final-result.json',$result);echo json_encode($result,JSON_THROW_ON_ERROR),PHP_EOL;
'''


def helpers():
    names = ('test_sif_additive_dashboard_prefix_mysql.py', 'test_sif_first_block_snapshot_mysql.py',
             'source_snapshots_2026_10_29.json', 'sif_snapshot.py', 'dump_schema.py',
             'additive_schema_runner.py', 'generate_private_commercial_delta.py',
             'nonfiscal_batch_runner.py', 'private_io.py', 'test_private_four_db_support.py',
             'test_sif_prefix89_durable_profiles_mysql.py', 'test_sif_baseline_checks_increment_mysql.py')
    return {str(Path(__file__).resolve().parent / n): sha(Path(__file__).resolve().parent / n) for n in names}


def original_columns(db):
    with db.cursor() as cur:
        cur.execute('SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION')
        result = {}
        for row in cur.fetchall():
            result.setdefault(row['TABLE_NAME'], []).append(row['COLUMN_NAME'])
    return result


def projected_cells(db, before, *, exclude_pending=False):
    pending = [(r['migration_file'],) for r in json.loads(PLAN.read_text())['files']]
    return {table: ordered_readback(db, table, before['keys'][table],
                pending if exclude_pending and table == 'sif_schema_migration' else (), columns=columns)
            for table, columns in before['columns'].items()}


def prepare_fixture(folder, schema):
    folder = prior.private_path(folder)
    need(re.fullmatch(r'migration_lab_c22_capacity_[a-f0-9]{32}', schema), 'EXACT_NEW_C22_CAPACITY_SCHEMA_REQUIRED')
    source = full.fixture.pinned_sources(BASE / 'private-sources')
    source_sha = sha(source)
    canonical = {p.name: sha(p) for p in sorted((REPO / 'sif/database/migrations').glob('*.sql'))}
    need(len(canonical) == 148 and canonical[CAPACITY] == CAPACITY_SHA, 'UNCHANGED148_CANONICAL_FILES_REQUIRED')
    selected = full.fixture.selected_rows(source)
    definitions, omitted = full.restore_definitions(source, True)
    helper_pins = helpers()
    folder.mkdir(mode=0o700, exist_ok=False)
    save(folder / 'fixture-started.json', {'schema': schema, 'lab': LAB, 'source_sha256': source_sha,
         'canonical_sql_sha256': canonical, 'helper_sha256': helper_pins,
         'original_ledger_rows_to_restore': 58, 'created_fresh_only': True})
    db = prior.connection(LAB)
    with db.cursor() as cur:
        cur.execute('CREATE DATABASE ' + ddl.ident(schema) + ' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
    db.close()
    db = prior.connection(LAB, schema)
    with db.cursor() as cur:
        cur.execute("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO'")
        for sql in definitions:
            cur.execute(sql)
        for table, rows in selected.items():
            for row in rows:
                columns = list(row)
                cur.execute('INSERT INTO ' + ddl.ident(table) + ' (' + ','.join(ddl.ident(c) for c in columns)
                            + ') VALUES (' + ','.join(['%s'] * len(columns)) + ')',
                            tuple(batches.decode_sql(row[c]) for c in columns))
    before = {'keys': baseline.primary_keys(db), 'columns': original_columns(db),
              'original58_ledger': ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE']),
              'singleton': ordered_readback(db, 'sif_version_state', ['ID']),
              'counters': prior.catalog_counter(db), 'counts': prior.schema_counts(db)}
    need(len(before['keys']) == 90 and before['original58_ledger']['rows'] == 58
         and before['singleton']['rows'] == 1, 'FAITHFUL90_TABLE58_LEDGER_SINGLETON_REQUIRED')
    before['cells'] = projected_cells(db, before)
    need(sum(v['rows'] for v in before['cells'].values()) == 59, 'ONLY_SOURCE58_LEDGER_AND_SINGLETON_MAY_BE_RESTORED')
    db.close()
    need(sha(source) == source_sha and all(sha(p) == h for p, h in helper_pins.items()), 'FIXTURE_SOURCE_CHANGED')
    save(folder / 'before-private.json', before)
    fixture = {'schema': schema, 'lab': LAB, 'source_dump_private': str(source), 'source_sha256': source_sha,
               'canonical_sql_sha256': canonical, 'helper_sha256': helper_pins,
               'before_private': str(folder / 'before-private.json'), 'before_sha256': sha(folder / 'before-private.json'),
               'restored_ddl_statements': len(definitions), 'omitted_dashboard_statements': len(omitted),
               'original58_faithful_fixture_restoration_not_synthetic146': True}
    save(folder / 'fixture.json', fixture)
    return {'status': 'FIXTURE_PREPARED_ONLY_NO_CANONICAL_MIGRATION_EXECUTED', 'schema': schema,
            'fixture_private': str(folder / 'fixture.json')}


def freeze(folder):
    folder = prior.private_path(folder); fixture = json.loads((folder / 'fixture.json').read_text())
    need(PHP.startswith('<?php'), 'NATIVE_TEST_HARNESS_NOT_COMPLETE')
    need(fixture['lab'] == LAB and all(sha(p) == h for p, h in fixture['helper_sha256'].items()), 'FIXTURE_HELPER_CHANGED')
    need(sha(fixture['before_private']) == fixture['before_sha256'], 'FIXTURE_PRESTATE_CHANGED')
    source_pins = baseline.pins() | helpers() | {str(Path(__file__).resolve()): sha(__file__)}
    need({p.name: sha(p) for p in (REPO / 'sif/database/migrations').glob('*.sql')} == fixture['canonical_sql_sha256'],
         'ORIGINAL148_SQL_CHANGED')
    script = prior.write_text(folder / 'native.php', PHP)
    inputs = {'repo': str(REPO), 'schema': fixture['schema'], 'socket': LAB['socket'], 'uuid': LAB['uuid'],
              'private_dir': str(folder), 'plan': str(PLAN), 'plan_sha256': sha(PLAN), 'pins': source_pins,
              'baseline': fixture['before_private'], 'baseline_sha256': fixture['before_sha256'],
              'canonical': fixture['canonical_sql_sha256'], 'capacity_file': str(REPO / 'sif/database/migrations' / CAPACITY)}
    inp = save(folder / 'input.json', inputs)
    case = {'schema': fixture['schema'], 'lab': LAB, 'pins': source_pins, 'php': str(script), 'php_sha256': sha(script),
            'input': str(inp), 'input_sha256': sha(inp), 'baseline': fixture['before_private'],
            'baseline_sha256': fixture['before_sha256'], 'fixture': str(folder / 'fixture.json'),
            'fixture_sha256': sha(folder / 'fixture.json'), 'container_name': 'migration-capacity22-' + uuid.uuid4().hex[:12]}
    save(folder / 'case.json', case)
    return {'status': 'RUNTIME_FROZEN_NO_SQL_EXECUTED', 'case_private': str(folder / 'case.json'), 'pin_count': len(source_pins)}


def load_case(folder):
    folder = prior.private_path(folder); case = json.loads((folder / 'case.json').read_text())
    need(case['lab'] == LAB and re.fullmatch(r'migration_lab_c22_capacity_[a-f0-9]{32}', case['schema']), 'CLOSED_C22_LAB_REQUIRED')
    need(all(sha(p) == h for p, h in case['pins'].items()), 'FROZEN_C22_RUNTIME_CHANGED')
    for key in ('php', 'input', 'baseline', 'fixture'):
        need(sha(prior.private_path(case[key])) == case[key + '_sha256'], 'PRIVATE_C22_CASE_CHANGED')
    return folder, case


def launch(folder):
    folder, case = load_case(folder)
    need(not (folder / 'launch.json').exists(), 'ALREADY_LAUNCHED_NO_AUTOMATIC_REEXECUTION')
    need(shutil.disk_usage(BASE).free > 1_500_000_000, 'AT_LEAST1_5GB_FREE_REQUIRED')
    need(len(docker(['ps', '--filter', 'ancestor=verifactu-php:8.4', '--format', '{{.ID}}']).stdout.splitlines()) < 2, 'TWO_PHP_SLOTS_BUSY')
    db = prior.connection(LAB, case['schema']); before = json.loads(Path(case['baseline']).read_text())
    need(projected_cells(db, before) == before['cells'] and prior.schema_counts(db) == before['counts'], 'ORIGINAL58_FIXTURE_CONSUMED_OR_CHANGED')
    db.close()
    docker(['run', '--detach', '--name', case['container_name'], '--network=none', '--user', str(os.getuid()) + ':' + str(os.getgid()),
            '--mount', 'type=bind,src=' + str(REPO) + ',dst=' + str(REPO) + ',readonly',
            '--mount', 'type=bind,src=' + str(BASE) + ',dst=' + str(BASE), 'verifactu-php:8.4', 'php', case['php'], case['input']])
    info = baseline.verify_container(case)
    save(folder / 'launch.json', {'container_id': info['Id'], 'image_id': info['Image'], 'started_at': info['State']['StartedAt'], 'network': 'none', 'auto_remove': False})
    return {'status': 'LAUNCHED_DURABLE_CANONICAL_TEST', 'container_name': case['container_name']}


def collect(folder):
    folder, case = load_case(folder); info = baseline.verify_container(case)
    if info['State']['Running']:
        return {'status': 'STILL_RUNNING', 'container_name': case['container_name']}
    attempt = Path(tempfile.mkdtemp(prefix='collect-', dir=folder)); attempt.chmod(0o700)
    logs = docker(['logs', case['container_name']], check=False); prior.write_text(attempt / 'native.log', logs.stdout + logs.stderr)
    need(info['State']['ExitCode'] == 0 and not info['State']['Error'], 'ACTUAL_NATIVE_EXIT_NONZERO')
    native_file = folder / 'native-final-result.json'; native = json.loads(logs.stdout)
    need(native == json.loads(native_file.read_text()), 'ATOMIC_NATIVE_STDOUT_DIFFERS')
    before = json.loads(Path(case['baseline']).read_text()); db = prior.connection(LAB, case['schema'])
    need(projected_cells(db, before, exclude_pending=True) == before['cells'], 'ORIGINAL90_TABLE_CELLS_OR58_LEDGER_TIMESTAMPS_CHANGED')
    counters = prior.catalog_counter(db)
    need(all(counters.get(k) == v for k, v in before['counters'].items()), 'ORIGINAL_TABLE_COUNTER_CHANGED')
    counts = prior.schema_counts(db)
    need(counts == {'tables': 169, 'columns': 2220, 'indexes_distinct_per_table': 669,
                    'indexed_columns': 966, 'foreign_keys': 215, 'checks': 192}, 'FINAL_CANONICAL_STRUCTURE_COUNTS_DIFFERS')
    keys = baseline.primary_keys(db); cells = baseline.data_state(db, keys)
    need(cells['sif_schema_migration']['rows'] == 148 and sum(v['rows'] for v in cells.values()) == 149,
         'UNEXPECTED_BUSINESS_SEED_OR_FISCAL_ROWS')
    with db.cursor() as cur:
        cur.execute('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE')
        need({r['MIGRATION_FILE']: r['SHA256'] for r in cur.fetchall()} == json.loads(Path(case['input']).read_text())['canonical'], 'FINAL_CANONICAL148_LEDGER_DIFFERS')
    db.close(); load_case(folder)
    result = {'format': 'PRISMA_SIF_CAPACITY89_ORDINARY_REAL_CANONICAL_V1', 'status': 'PASS', 'actual_docker_exit': 0,
              'actual_collector_completed': True, 'canonical_initial58_fixture_restored_faithfully': True,
              'canonical146_naturally_created_by_prefix88': True, 'ordinary146_to147_actual_guard_and_ledger': True,
              'original58_timestamps_and90_original_table_cells_counters_preserved': True,
              'metadata128_fault_explicitly_simulated_not_actual_schema_drift': True,
              'final_schema_counts': counts, 'final_ledger_rows': 148, 'final_total_rows_all169_tables': 149,
              'seeds_fiscal_activation_or_protected_database_sql_executed': False,
              'full_original95_dataset_loaded_or_certified': False, 'runtime_and148_sql_pins_stable': True,
              'pin_count': len(case['pins']), 'private_case_sha256': sha(folder / 'case.json'),
              'private_native_result_sha256': sha(native_file), 'native': native}
    path = save(attempt / 'evidence.json', result)
    return {'status': 'PASS', 'evidence_private': str(path), 'evidence_sha256': sha(path)}


def main():
    p = argparse.ArgumentParser(description=__doc__); p.add_argument('action', choices=('prepare-fixture', 'freeze', 'launch', 'collect'))
    p.add_argument('--case-private', required=True); p.add_argument('--schema'); args = p.parse_args()
    need(os.getenv('PRISMA_TEST_SIF_CAPACITY22') == 'YES', 'EXPLICIT_C22_ISOLATED_TEST_OPT_IN_REQUIRED')
    if args.action == 'prepare-fixture':
        need(args.schema is not None, 'EXACT_NEW_SCHEMA_REQUIRED'); result = prepare_fixture(args.case_private, args.schema)
    else:
        result = {'freeze': freeze, 'launch': launch, 'collect': collect}[args.action](args.case_private)
    print(json.dumps(result)); return 3 if result['status'] == 'STILL_RUNNING' else 0


if __name__ == '__main__':
    try:
        raise SystemExit(main())
    except prior.Stop as error:
        print(json.dumps({'status': 'REVIEW', 'reason': str(error)})); raise SystemExit(2)
