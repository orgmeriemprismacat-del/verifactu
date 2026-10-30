#!/usr/bin/env python3
"""Opt-in natural82/145 dashboard ordinary migrations, never a data importer.

Restore only original95 DDL (or the exact fresh five-table omission), source58
ledger and singleton. All subsequent records use the real MigrationRunner.
Named networkless PHP runs and immutable private evidence survive caller loss.
"""
from __future__ import annotations
import argparse
import json
import os
from pathlib import Path
import re
import shutil
import tempfile
import uuid

import test_sif_capacity_ordinary_mysql as infrastructure
from test_private_four_db_support import ordered_readback

REPO, BASE, PLAN = infrastructure.REPO, infrastructure.BASE, infrastructure.PLAN
prior, full, ddl, batches = infrastructure.prior, infrastructure.full, infrastructure.ddl, infrastructure.batches
baseline = infrastructure.baseline
need, sha, save, docker = infrastructure.need, infrastructure.sha, infrastructure.save, infrastructure.docker
LAB = infrastructure.LAB
# Reuse the already exercised C22 native PDO observer, not its test scenario.
# Removing final applies only to the generated test subclasses. Production
# classes and the previous harness bytes are unchanged and remain pinned.
_marker = "prove(preg_match('/^migration_lab_c22_capacity_"
need(infrastructure.PHP.count(_marker) == 1, 'C22_OBSERVER_REUSE_ANCHOR_CHANGED')
_prelude = infrastructure.PHP.split(_marker)[0]
for _class in ('CapacityStatement', 'CapacityPdo'):
    need(_prelude.count('final class ' + _class + ' ') == 1, 'EXACT_C22_OBSERVER_CLASS_REQUIRED')
    _prelude = _prelude.replace('final class ' + _class + ' ', 'class ' + _class + ' ', 1)
PHP = _prelude + r'''
use Prisma\Sif\Database\SifUnregisteredDashboardSchemaGuard as Dashboard;
final class DashboardStatement extends CapacityStatement {
 protected function __construct(private DashboardPdo $dashboard){parent::__construct($dashboard);}
 public function fetchColumn(int $column=0):mixed {
  return $this->dashboard->scalarFault($this->queryString,parent::fetchColumn($column));
 }
}
final class DashboardPdo extends CapacityPdo {
 public array $dashboardCreates=[],$dashboardAdds=[],$dashboardPost=[];
 public int $dashboardPhase=0,$metadataFaults=0,$scalarFaults=0,$regressionReads=0;
 private array $createStatements=[];
 public function __construct(private array $dashboardInput){
  parent::__construct($dashboardInput);
  $this->setAttribute(PDO::ATTR_STATEMENT_CLASS,[DashboardStatement::class,[$this]]);
  $file=$dashboardInput['repo'].'/sif/database/migrations/'.Dashboard::MIGRATION;
  $lines=explode("\n",(string)file_get_contents($file));
  foreach([[7,32],[36,51],[54,70],[73,83],[86,105]]as[$first,$last]){
   $sql=trim(implode("\n",array_slice($lines,$first-1,$last-$first+1)));
   prove(preg_match('/^CREATE TABLE IF NOT EXISTS ([A-Za-z0-9_]+)/',$sql,$m)===1,'CANONICAL25_CREATE_RANGE_CHANGED');
   $this->createStatements[$m[1]]=$sql;
  }
 }
 private function clean(string $sql):string {return trim((string)preg_replace('~/\*.*?\*/|--[^\r\n]*~s','',$sql));}
 private function dashboardFile():?string {
  foreach(debug_backtrace(0)as$f)if(($f['class']??null)===Dashboard::class
    &&in_array($f['function']??null,['ordinaryState','assertRegisteredOrdinary','assertAfterOrdinary'],true)){
   $file=$f['args'][1]??null;if(is_string($file))return basename($file);
  }
  return null;
 }
 private function observe(string $sql):void {
  if(str_contains($sql,'DASHBOARD_MYSQL_VERSION')){
   $file=$this->dashboardFile();if($file!==null)$this->dashboardPost[$this->stage][$file]=true;
  }
 }
 public function query(string $sql,?int $mode=null,mixed ...$args):PDOStatement|false {
  $this->observe($sql);return parent::query($sql,$mode,...$args);
 }
 public function prepare(string $sql,array $options=[]):PDOStatement|false {
  $this->observe($sql);return parent::prepare($sql,$options);
 }
 public function beforeStatement(string $sql,?array $params):bool {
  $this->observe($sql);
  if($sql==='INSERT INTO sif_schema_migration (MIGRATION_FILE, SHA256) VALUES (?, ?)'){
   if(str_starts_with($this->stage,'ORDINARY25'))prove(($params[0]??null)===Dashboard::MIGRATION,'25_MUST_STOP_BEFORE26_RECORD');
   if(str_starts_with($this->stage,'ORDINARY88'))prove(($params[0]??null)===Dashboard::RECONCILIATION_MIGRATION,'88_MUST_STOP_BEFORE89_RECORD');
  }
  return parent::beforeStatement($sql,$params);
 }
 public function afterRecord(?array $params):void {
  parent::afterRecord($params);
  if(str_starts_with($this->stage,'ORDINARY25'))throw new RuntimeException('STOP_AFTER_CANONICAL25_BEFORE26');
  if($this->stage==='ORDINARY88_RESUME')throw new RuntimeException('STOP_AFTER_CANONICAL88_BEFORE89');
 }
 public function scalarFault(string $sql,mixed $value):mixed {
  if($this->stage==='COUNT_FALSE_FAULT'&&preg_match('/^SELECT COUNT\(\*\) FROM (?:sif_panel_|sif_dashboard_alert_rule)/',$sql)===1){
   prove($value===0||$value==='0','NATIVE_DASHBOARD_DATA_COUNT_MUST_REALLY_BE_ZERO');++$this->scalarFaults;return false;
  }
  return $value;
 }
 public function metadataFault(string $sql,?array $params,array $rows):array {
  if($this->stage==='DEFAULT_VECTOR_FAULT'&&str_contains($sql,'TABLE_COLLATION')&&str_contains($sql,'information_schema.TABLES')){
   foreach($rows as&$row)if(($row['TABLE_NAME']??null)==='sif_dashboard_user_preference'){
    prove($row['TABLE_COLLATION']==='utf8mb4_unicode_ci','NATIVE_PREFERENCE_DEFAULT_MUST_BE_CANONICAL_UNICODE');
    $row['TABLE_COLLATION']='utf8mb4_0900_ai_ci';++$this->metadataFaults;
   }unset($row);
  }
  if($this->stage==='MISSING25_RECORD_FAULT'&&$this->dashboardFile()===Dashboard::MIGRATION
    &&str_starts_with($sql,'SELECT MIGRATION_FILE,SHA256')&&array_is_list($rows)){
   $found=false;$rows=array_values(array_filter($rows,function($row)use(&$found){if(($row['MIGRATION_FILE']??null)===Dashboard::MIGRATION){$found=true;return false;}return true;}));
   if($found)++$this->metadataFaults;
  }
  if($this->stage==='MISSING88_RECORD_FAULT'&&$this->dashboardFile()===Dashboard::RECONCILIATION_MIGRATION
    &&str_starts_with($sql,'SELECT MIGRATION_FILE,SHA256')&&array_is_list($rows)){
   $found=false;$rows=array_values(array_filter($rows,function($row)use(&$found){if(($row['MIGRATION_FILE']??null)===Dashboard::RECONCILIATION_MIGRATION){$found=true;return false;}return true;}));
   if($found)++$this->metadataFaults;
  }
  if(str_contains($sql,'c.CHECK_CLAUSE')&&str_contains($sql,'information_schema.TABLE_CONSTRAINTS')){
   if($this->stage==='ORDINARY88_REGRESSION'&&$this->dashboardFile()===Dashboard::RECONCILIATION_MIGRATION&&++$this->regressionReads===2){
    prove(count($rows)===1,'REAL_FIRST88_CHECK_MUST_REMAIN_INSTALLED');$rows=[];++$this->metadataFaults;
   }
   if(in_array($this->stage,['BAD_CLAUSE_FAULT','NOT_ENFORCED_FAULT'],true)&&$rows!==[]){
    prove(count($rows)===8,'NATIVE_ALL8_CHECKS_REQUIRED_BEFORE_SIMULATION');
    if($this->stage==='BAD_CLAUSE_FAULT')$rows[0]['CHECK_CLAUSE']='(1)';else $rows[0]['ENFORCED']='NO';
    ++$this->metadataFaults;
   }
  }
  return $rows;
 }
 private function event(string $label):void {
  durable(sprintf('dashboard-%03d-%s.json',++$this->dashboardPhase,$label),['stage'=>$this->stage,
   'create_tables'=>array_keys($this->dashboardCreates),'add_check_names'=>array_keys($this->dashboardAdds),
   'ledger_rows'=>(int)$this->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn()]);
 }
 public function exec(string $sql):int|false {
  $code=$this->clean($sql);
  if(preg_match('/^CREATE TABLE IF NOT EXISTS sif_schema_migration\s*\(/D',$code)===1){
   // The inherited observer permits this unchanged runner no-op only in an
   // ordinary/registered phase. Fault names remain explicit for later reads.
   $saved=$this->stage;
   if(!str_starts_with($saved,'ORDINARY')&&!str_starts_with($saved,'REGISTERED'))$this->stage='REGISTERED_DASHBOARD_FAULT';
   try{return parent::exec($sql);}finally{$this->stage=$saved;}
  }
  if(str_starts_with($this->stage,'REGISTERED25'))throw new RuntimeException('STOP_BEFORE_PENDING26_DDL');
  if(str_starts_with($this->stage,'REGISTERED88'))throw new RuntimeException('STOP_BEFORE_PENDING89_DDL');
  if(in_array($this->stage,['DEFAULT_VECTOR_FAULT','MISSING25_RECORD_FAULT','MISSING88_RECORD_FAULT','BAD_CLAUSE_FAULT','NOT_ENFORCED_FAULT','COUNT_FALSE_FAULT'],true))throw new RuntimeException('NEGATIVE_FAULT_MUST_BLOCK_BEFORE_DDL');
  if($this->stage==='ORDINARY25_ADOPT')throw new RuntimeException('LEGACY25_MUST_NOT_EXECUTE_TABLE_DDL');
  if(in_array($this->stage,['ORDINARY25_FIRST','ORDINARY25_RESUME'],true)){
   $this->pin();prove(preg_match('/^CREATE TABLE IF NOT EXISTS ([A-Za-z0-9_]+)/',$sql,$m)===1
    &&($this->createStatements[$m[1]]??null)===$sql&&!isset($this->dashboardCreates[$m[1]]),'ONLY_REMAINING_CANONICAL25_CREATE_ALLOWED');
   ++$this->execCalls;$result=PDO::exec($sql);prove($result!==false,'DASHBOARD25_CREATE_FAILED');$this->dashboardCreates[$m[1]]=true;$this->event('after-committed25-create');
   if($this->stage==='ORDINARY25_FIRST')throw new RuntimeException('INJECTED_AFTER_FIRST25_CREATE_BEFORE_LEDGER');return $result;
  }
  if(in_array($this->stage,['ORDINARY88_FIRST','ORDINARY88_REGRESSION','ORDINARY88_RESUME'],true)){
   $this->pin();prove($this->stage!=='ORDINARY88_REGRESSION','REGRESSION_MUST_BLOCK_BEFORE_SECOND88_ADD');
   prove(preg_match('/^ALTER TABLE `([A-Za-z0-9_]+)` ADD CONSTRAINT `(chk_sif_[A-Za-z0-9_]+)` CHECK /',$sql,$m)===1
    &&isset($this->createStatements[$m[1]])&&!isset($this->dashboardAdds[$m[2]])
    &&preg_match('/\b(?:DROP|TRUNCATE|INSERT|UPDATE|DELETE|REPLACE|GRANT|REVOKE)\b/i',$code)!==1,'ONLY_NEW_CLOSED_DASHBOARD88_ADD_ALLOWED');
   ++$this->execCalls;$result=PDO::exec($sql);prove($result!==false,'DASHBOARD88_ADD_FAILED');$this->dashboardAdds[$m[2]]=true;$this->event('after-committed88-add');
   if($this->stage==='ORDINARY88_FIRST')throw new RuntimeException('INJECTED_AFTER_FIRST88_ADD_BEFORE_LEDGER');return $result;
  }
  return parent::exec($sql);
 }
}
prove(preg_match('/^migration_lab_c23_(?:legacy|fresh)_[a-f0-9]{32}$/D',$input['schema'])===1,'EXACT_NEW_C23_SCHEMA_REQUIRED');
$db=new DashboardPdo($input);$db->pin();
prove($db->query('SELECT @@server_uuid')->fetchColumn()===$input['uuid']&&$db->query('SELECT VERSION()')->fetchColumn()==='8.0.40'
 &&$db->query('SELECT DATABASE()')->fetchColumn()===$input['schema'],'EXACT_NATIVE_C23_CONTEXT_REQUIRED');
$probe=$db->prepare('SELECT 1');prove($probe instanceof DashboardStatement&&$probe->execute()&&(int)$probe->fetchColumn()===1&&$probe->errorCode()==='00000','NATIVE_STRICT_PREPARE_EXECUTE_SQLSTATE_REQUIRED');
$runner=new MigrationRunner($input['repo'].'/sif/database');prove(count($runner->files())===148,'ORIGINAL148_SOURCE_FILES_REQUIRED');
$args=[$db,$input['plan'],$input['plan_sha256'],$input['schema'],$input['uuid']];
$count=fn()=>(int)$db->query('SELECT COUNT(*) FROM sif_schema_migration')->fetchColumn();
$ledger=fn()=>$db->query('SELECT MIGRATION_FILE,SHA256,APPLIED_AT FROM sif_schema_migration ORDER BY MIGRATION_FILE')->fetchAll(PDO::FETCH_ASSOC);
$applyPrefix=function(int $limit)use($runner,$args,$db,$count){
 $db->stage='PREFIX88';$db->pin();$r=$runner->planStructurePrefix(...[...$args,$limit]);durable('prefix'.$limit.'-review.json',$r);
 $result=$runner->migrateStructurePrefix(...[...$args,$limit,$r,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]);
 prove($count()===58+$limit,'NATURAL_PREFIX_LEDGER_COUNT_DIFFERS');durable('prefix'.$limit.'-result.json',$result);return $result;
};
prove($count()===58,'FAITHFUL58_INITIAL_LEDGER_REQUIRED');foreach([14,20,24]as$limit)$applyPrefix($limit);
prove($count()===82&&count($db->newRecords)===24,'NATURAL82_FROM_REAL_PREFIX24_REQUIRED');
$ledger82=$ledger();durable('natural82-ledger-private.json',$ledger82);$faults=[];
if($input['profile']==='fresh'){
 $db->stage='ORDINARY25_FIRST';$fault=blocked(fn()=>$runner->migrate($db));
 prove($fault==='INJECTED_AFTER_FIRST25_CREATE_BEFORE_LEDGER'&&count($db->dashboardCreates)===1&&$ledger()===$ledger82,'FIRST25_CREATE_FAULT_MUST_KEEP82_LEDGER');
 $faults[]=$fault;$db->stage='ORDINARY25_RESUME';$stop=blocked(fn()=>$runner->migrate($db));
 prove($stop==='STOP_AFTER_CANONICAL25_BEFORE26'&&count($db->dashboardCreates)===5&&$count()===83,'RESUME25_MUST_CREATE5_TOTAL_NO_REPEAT_AND_RECORD83');
}else{
 $db->stage='ORDINARY25_ADOPT';$stop=blocked(fn()=>$runner->migrate($db));
 prove($stop==='STOP_AFTER_CANONICAL25_BEFORE26'&&$db->dashboardCreates===[]&&$count()===83,'LEGACY25_ADOPTION_MUST_RECORD83_WITHOUT_DDL');
}
$ledger83=$ledger();prove(array_values(array_filter($ledger83,fn($r)=>$r['MIGRATION_FILE']!==Dashboard::MIGRATION))===$ledger82,'ALL82_CELLS_TIMESTAMPS_MUST_SURVIVE25');
durable('natural83-after-ordinary25-private.json',$ledger83);
$db->stage='MISSING25_RECORD_FAULT';$n=$db->metadataFaults;$missing25=blocked(fn()=>$runner->migrate($db));
prove($missing25==='Dashboard ordinary actual source record absent'&&$db->metadataFaults===$n+1&&$ledger()===$ledger83,'REGISTERED25_MUST_REQUIRE_ACTUAL_RECORD');
$db->stage='REGISTERED25_REPLAY';$registered25=blocked(fn()=>$runner->migrate($db));
prove($registered25==='STOP_BEFORE_PENDING26_DDL'&&isset($db->dashboardPost['REGISTERED25_REPLAY'][Dashboard::MIGRATION])&&$ledger()===$ledger83,'REGISTERED25_EXACT_PHYSICAL_SKIP_REQUIRED');
$negatives=['missing25_actual_record_metadata_only'=>$missing25];
if($input['profile']==='legacy'){
 $db->stage='DEFAULT_VECTOR_FAULT';$n=$db->metadataFaults;$wrongDefault=blocked(fn()=>$runner->migrate($db));
 prove($wrongDefault==='Dashboard table default collation profile differs'&&$db->metadataFaults===$n+1&&$ledger()===$ledger83,'MIXED_DEFAULT_VECTOR_MUST_BE_REVIEWED_WITHOUT_DDL');$negatives['mixed_table_default_vector_metadata_only']=$wrongDefault;
 $applyPrefix(37);$applyPrefix(87);prove($count()===145&&count($db->newRecords)===87,'NATURAL145_FROM_REAL_PREFIX87_REQUIRED');
 $ledger145=$ledger();durable('natural145-ledger-private.json',$ledger145);
 $db->stage='ORDINARY88_FIRST';$first88=blocked(fn()=>$runner->migrate($db));
 prove($first88==='INJECTED_AFTER_FIRST88_ADD_BEFORE_LEDGER'&&count($db->dashboardAdds)===1&&$ledger()===$ledger145,'FIRST88_ADD_FAULT_MUST_KEEP145_LEDGER');$faults[]=$first88;
 $db->stage='ORDINARY88_REGRESSION';$n=$db->metadataFaults;$regression=blocked(fn()=>$runner->migrate($db));
 prove($regression==='Dashboard ordinary physical progress regressed'&&$db->metadataFaults===$n+1&&count($db->dashboardAdds)===1&&$ledger()===$ledger145,'SIMULATED_CHECK_PREFIX_REGRESSION_MUST_STOP_BEFORE_NEXT_ADD');$negatives['regressive_check_metadata_prefix_only']=$regression;
 $db->stage='ORDINARY88_RESUME';$resume88=blocked(fn()=>$runner->migrate($db));
 prove($resume88==='STOP_AFTER_CANONICAL88_BEFORE89'&&count($db->dashboardAdds)===8&&$count()===146,'88_RESUME_MUST_ADD8_TOTAL_NO_REPEAT_AND_RECORD146');
 $ledger146=$ledger();prove(array_values(array_filter($ledger146,fn($r)=>$r['MIGRATION_FILE']!==Dashboard::RECONCILIATION_MIGRATION))===$ledger145,'ALL145_CELLS_TIMESTAMPS_MUST_SURVIVE88');durable('natural146-after-ordinary88-private.json',$ledger146);
 foreach(['MISSING88_RECORD_FAULT','BAD_CLAUSE_FAULT','NOT_ENFORCED_FAULT','COUNT_FALSE_FAULT']as$stage){
  $db->stage=$stage;$n=$db->metadataFaults;$s=$db->scalarFaults;$before=[count($db->dashboardCreates),count($db->dashboardAdds),count($db->newRecords)];$reason=blocked(fn()=>$runner->migrate($db));
  prove(is_string($reason)&&!str_starts_with($reason,'NEGATIVE_FAULT_')&&($db->metadataFaults>$n||$db->scalarFaults>$s)
   &&$before===[count($db->dashboardCreates),count($db->dashboardAdds),count($db->newRecords)]&&$ledger()===$ledger146,'REGISTERED_DASHBOARD_NEGATIVE_MUST_STOP_WITHOUT_PHYSICAL_OR_LEDGER_CHANGE');
  $negatives[$stage]=$reason;
 }
 $db->stage='REGISTERED88_REPLAY';$registered88=blocked(fn()=>$runner->migrate($db));
 prove($registered88==='STOP_BEFORE_PENDING89_DDL'&&isset($db->dashboardPost['REGISTERED88_REPLAY'][Dashboard::MIGRATION],$db->dashboardPost['REGISTERED88_REPLAY'][Dashboard::RECONCILIATION_MIGRATION])
  &&$ledger()===$ledger146,'REGISTERED25_AND88_MUST_BOTH_PHYSICALLY_RECHECK');
 $db->stage='ORDINARY89_RESUME';$stop89=blocked(fn()=>$runner->migrate($db));
 prove($stop89==='STOP_AFTER_CANONICAL89_RECORD_BEFORE90'&&$count()===147&&$db->capacityAlters===1,'ORDINARY89_MUST_QUALIFY_AND_RECORD147');
 $db->stage='PREFIX90';$r90=$runner->planStructurePrefix(...[...$args,90]);durable('prefix90-review.json',$r90);
 $completed=$runner->migrateStructurePrefix(...[...$args,90,$r90,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]);
 prove($completed['newly_registered']===1&&$db->baselineGroups===19&&count($db->baselineNames)===52&&$count()===148,'CANONICAL90_MUST_COMPLETE148');
 $db->stage='PREFIX90_REPLAY';$old=[$db->execCalls,$db->ledgerPrepares,count($db->newRecords)];$db->fullPlans=0;
 $replay=$runner->migrateStructurePrefix(...[...$args,90,$r90,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]);
 prove($replay['newly_registered']===0&&$old===[$db->execCalls,$db->ledgerPrepares,count($db->newRecords)]&&$db->fullPlans===2
  &&array_keys($db->postflights)===array_keys($r90['review_binding']['selected_files']),'FINAL_REPLAY_ZERO_EXEC_INSERT_PREPARE_90_POSTFLIGHTS_REQUIRED');
 $db->stage='ORDINARY148_REPLAY';$seedStop=blocked(fn()=>$runner->migrate($db));
 prove($seedStop==='STOP_BEFORE_ANY_SEED_SQL'&&$db->seedTripwires===1
  &&isset($db->dashboardPost['ORDINARY148_REPLAY'][Dashboard::MIGRATION],$db->dashboardPost['ORDINARY148_REPLAY'][Dashboard::RECONCILIATION_MIGRATION]),'REGISTERED_FINAL25_88_MUST_QUALIFY_BEFORE_ANY_SEED_SQL');
 $finalGuard=(new Baseline())->inspect($db);prove($finalGuard['present_count']===53&&$finalGuard['missing_count']===0,'BASELINE53_FINAL_CONTRACTS_REQUIRED');
}else{$seedStop='NOT_REACHED_STOP_AFTER25';$registered88=null;$replay=null;}
$db->pin();$result=['status'=>'PASS','profile'=>$input['profile'],'assertions'=>$assertions,'initial58_source_fixture'=>true,'natural82_created_by_runner'=>true,
 'natural145_created_by_runner'=>$input['profile']==='legacy','ordinary25_new_record'=>true,'ordinary25_create_calls'=>count($db->dashboardCreates),
 'ordinary88_add_calls'=>count($db->dashboardAdds),'faults'=>$faults,'negative_metadata_or_count_faults_explicitly_simulated'=>$negatives,
 'registered25_exact_stop'=>$registered25,'registered88_exact_stop'=>$registered88,'final_ledger_count'=>$count(),
 'final_registered_stop_before_seed_sql'=>$seedStop,'ordinary_success_return_claimed'=>false,'seeds_executed'=>false,
 'bounded90_replay_new_records'=>$replay['newly_registered']??null,'approved_lab_only_trigger_drops'=>$db->triggerDrops,'approved_lab_only_check_replacements'=>$db->checkDrops,
 'ordinary_dashboard_drop_occurrences'=>0,'physical_source25_88_not_fabricated_ledger'=>true];
durable('native-final-result.json',$result);echo json_encode($result,JSON_THROW_ON_ERROR),PHP_EOL;
'''


def prepare_fixture(folder, schema, profile):
    folder = prior.private_path(folder)
    need(re.fullmatch('migration_lab_c23_' + profile + r'_[a-f0-9]{32}', schema), 'EXACT_NEW_C23_SCHEMA_REQUIRED')
    source = full.fixture.pinned_sources(BASE / 'private-sources'); source_sha = sha(source)
    canonical = {p.name: sha(p) for p in sorted((REPO / 'sif/database/migrations').glob('*.sql'))}
    need(len(canonical) == 148 and sha(PLAN) == baseline.PLAN_SHA, 'UNCHANGED148_SQL_AND90_PLAN_REQUIRED')
    helper_pins = infrastructure.helpers() | {str(Path(infrastructure.__file__).resolve()): sha(infrastructure.__file__)}
    selected = full.fixture.selected_rows(source)
    definitions, omitted = full.restore_definitions(source, profile == 'fresh')
    folder.mkdir(mode=0o700, exist_ok=False)
    save(folder / 'fixture-started.json', {'schema': schema, 'profile': profile, 'lab': LAB,
         'source_sha256': source_sha, 'helper_sha256': helper_pins, 'canonical_sql_sha256': canonical,
         'faithful_source58_fixture_only_not_synthetic82_or145': True})
    db = prior.connection(LAB)
    with db.cursor() as cur:
        cur.execute('CREATE DATABASE ' + ddl.ident(schema) + ' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
    db.close(); db = prior.connection(LAB, schema)
    with db.cursor() as cur:
        cur.execute("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO'")
        for statement in definitions:
            cur.execute(statement)
        for table, rows in selected.items():
            for row in rows:
                columns = list(row)
                cur.execute('INSERT INTO ' + ddl.ident(table) + ' (' + ','.join(ddl.ident(c) for c in columns)
                            + ') VALUES (' + ','.join(['%s'] * len(columns)) + ')',
                            tuple(batches.decode_sql(row[c]) for c in columns))
    before = {'keys': baseline.primary_keys(db), 'columns': infrastructure.original_columns(db),
              'original58_ledger': ordered_readback(db, 'sif_schema_migration', ['MIGRATION_FILE']),
              'singleton': ordered_readback(db, 'sif_version_state', ['ID']),
              'counters': prior.catalog_counter(db), 'counts': prior.schema_counts(db)}
    need(len(before['keys']) == (95 if profile == 'legacy' else 90)
         and before['original58_ledger']['rows'] == 58 and before['singleton']['rows'] == 1,
         'FAITHFUL_INITIAL_TABLES58_LEDGER_AND_SINGLETON_REQUIRED')
    before['cells'] = infrastructure.projected_cells(db, before)
    need(sum(v['rows'] for v in before['cells'].values()) == 59, 'ONLY_SOURCE58_AND_SINGLETON_MAY_BE_LOADED')
    db.close()
    need(sha(source) == source_sha and all(sha(p) == h for p, h in helper_pins.items()), 'FIXTURE_SOURCE_CHANGED')
    save(folder / 'before-private.json', before)
    fixture = {'schema': schema, 'profile': profile, 'lab': LAB, 'source_sha256': source_sha,
               'canonical_sql_sha256': canonical, 'helper_sha256': helper_pins,
               'before_private': str(folder / 'before-private.json'), 'before_sha256': sha(folder / 'before-private.json'),
               'restored_ddl_statements': len(definitions), 'omitted_dashboard_statements': len(omitted)}
    save(folder / 'fixture.json', fixture)
    return {'status': 'FIXTURE_PREPARED_ONLY', 'profile': profile, 'schema': schema}


def freeze(folder):
    folder = prior.private_path(folder); fixture = json.loads((folder / 'fixture.json').read_text())
    need(PHP.startswith('<?php'), 'NATIVE_HARNESS_NOT_COMPLETE')
    need(fixture['lab'] == LAB and all(sha(p) == h for p, h in fixture['helper_sha256'].items()), 'FIXTURE_HELPERS_CHANGED')
    need(sha(fixture['before_private']) == fixture['before_sha256'], 'ORIGINAL_FIXTURE_CHANGED')
    pins = baseline.pins() | fixture['helper_sha256'] | {str(Path(__file__).resolve()): sha(__file__)}
    need({p.name: sha(p) for p in (REPO / 'sif/database/migrations').glob('*.sql')} == fixture['canonical_sql_sha256'], 'CANONICAL148_SQL_CHANGED')
    script = prior.write_text(folder / 'native.php', PHP)
    inputs = {'repo': str(REPO), 'profile': fixture['profile'], 'schema': fixture['schema'], 'socket': LAB['socket'], 'uuid': LAB['uuid'],
              'private_dir': str(folder), 'plan': str(PLAN), 'plan_sha256': sha(PLAN), 'pins': pins,
              'baseline': fixture['before_private'], 'baseline_sha256': fixture['before_sha256'],
              'canonical': fixture['canonical_sql_sha256'],
              'capacity_file': str(REPO / 'sif/database/migrations' / infrastructure.CAPACITY)}
    inp = save(folder / 'input.json', inputs)
    case = {'schema': fixture['schema'], 'profile': fixture['profile'], 'lab': LAB, 'pins': pins,
            'php': str(script), 'php_sha256': sha(script), 'input': str(inp), 'input_sha256': sha(inp),
            'baseline': fixture['before_private'], 'baseline_sha256': fixture['before_sha256'],
            'fixture': str(folder / 'fixture.json'), 'fixture_sha256': sha(folder / 'fixture.json'),
            'container_name': 'migration-dashboard23-' + fixture['profile'] + '-' + uuid.uuid4().hex[:12]}
    save(folder / 'case.json', case)
    return {'status': 'RUNTIME_FROZEN_NO_SQL_EXECUTED', 'profile': case['profile'], 'pin_count': len(pins), 'container_name': case['container_name']}


def load_case(folder):
    folder = prior.private_path(folder); case = json.loads((folder / 'case.json').read_text())
    need(case['lab'] == LAB and case['profile'] in ('legacy', 'fresh') and
         re.fullmatch('migration_lab_c23_' + case['profile'] + r'_[a-f0-9]{32}', case['schema']), 'CLOSED_C23_CASE_REQUIRED')
    need(all(sha(p) == h for p, h in case['pins'].items()), 'C23_FROZEN_SOURCE_CHANGED')
    for key in ('php', 'input', 'baseline', 'fixture'):
        need(sha(prior.private_path(case[key])) == case[key + '_sha256'], 'C23_PRIVATE_CASE_CHANGED')
    return folder, case


def launch(folder):
    folder, case = load_case(folder)
    need(not (folder / 'launch.json').exists(), 'ALREADY_LAUNCHED_NO_AUTOMATIC_REEXECUTION')
    need(shutil.disk_usage(BASE).free > 2_500_000_000, 'REQUIRES2_5GB_FREE_BEFORE_NEW_PHP_LAYER')
    need(len(docker(['ps', '--filter', 'ancestor=verifactu-php:8.4', '--format', '{{.ID}}']).stdout.splitlines()) < 2, 'TWO_PHP_SLOTS_BUSY')
    before = json.loads(Path(case['baseline']).read_text()); db = prior.connection(LAB, case['schema'])
    need(infrastructure.projected_cells(db, before) == before['cells'] and prior.schema_counts(db) == before['counts'], 'SOURCE58_FIXTURE_CONSUMED')
    db.close()
    docker(['run', '--detach', '--name', case['container_name'], '--network=none', '--user', str(os.getuid()) + ':' + str(os.getgid()),
            '--mount', 'type=bind,src=' + str(REPO) + ',dst=' + str(REPO) + ',readonly',
            '--mount', 'type=bind,src=' + str(BASE) + ',dst=' + str(BASE), 'verifactu-php:8.4', 'php', case['php'], case['input']])
    info = baseline.verify_container(case)
    save(folder / 'launch.json', {'container_id': info['Id'], 'image_id': info['Image'], 'started_at': info['State']['StartedAt'], 'network': 'none', 'auto_remove': False})
    return {'status': 'LAUNCHED_DURABLE', 'profile': case['profile'], 'container_name': case['container_name']}


def collect(folder):
    folder, case = load_case(folder); info = baseline.verify_container(case)
    if info['State']['Running']:
        return {'status': 'STILL_RUNNING', 'profile': case['profile'], 'container_name': case['container_name']}
    attempt = Path(tempfile.mkdtemp(prefix='collect-', dir=folder)); attempt.chmod(0o700)
    logs = docker(['logs', case['container_name']], check=False); prior.write_text(attempt / 'native.log', logs.stdout + logs.stderr)
    need(info['State']['ExitCode'] == 0 and not info['State']['Error'], 'ACTUAL_C23_NATIVE_EXIT_NONZERO')
    native = json.loads(logs.stdout); native_file = folder / 'native-final-result.json'
    need(native == json.loads(native_file.read_text()), 'ATOMIC_NATIVE_STDOUT_MISMATCH')
    before = json.loads(Path(case['baseline']).read_text()); db = prior.connection(LAB, case['schema'])
    need(infrastructure.projected_cells(db, before, exclude_pending=True) == before['cells'], 'ORIGINAL_TABLE_CELLS_OR58_TIMESTAMPS_CHANGED')
    counters = prior.catalog_counter(db)
    need(all(counters.get(k) == v for k, v in before['counters'].items()), 'ORIGINAL_TABLE_COUNTER_CHANGED')
    counts = prior.schema_counts(db); keys = baseline.primary_keys(db); cells = baseline.data_state(db, keys)
    final_ledger = 148 if case['profile'] == 'legacy' else 83
    need(cells['sif_schema_migration']['rows'] == final_ledger and sum(v['rows'] for v in cells.values()) == final_ledger + 1,
         'UNEXPECTED_BUSINESS_SEED_OR_FISCAL_ROWS')
    if case['profile'] == 'legacy':
        need(counts == {'tables': 169, 'columns': 2220, 'indexes_distinct_per_table': 669,
                        'indexed_columns': 966, 'foreign_keys': 215, 'checks': 192}, 'FINAL_FULL_STRUCTURE_DIFFERS')
    with db.cursor() as cur:
        cur.execute('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE')
        actual = {r['MIGRATION_FILE']: r['SHA256'] for r in cur.fetchall()}
    canonical = json.loads(Path(case['input']).read_text())['canonical']
    pending = json.loads(PLAN.read_text())['files']; expected = canonical if case['profile'] == 'legacy' else {
        k: v for k, v in canonical.items() if k not in {r['migration_file'] for r in pending[25:]}}
    need(actual == expected, 'CANONICAL_LEDGER_IDENTITY_DIFFERS'); db.close(); load_case(folder)
    result = {'format': 'PRISMA_DASHBOARD23_NATURAL_ORDINARY_NATIVE_V1', 'status': 'PASS', 'profile': case['profile'],
        'actual_docker_exit': 0, 'actual_collector_completed': True, 'runtime_and148_sql_pins_stable': True,
        'pin_count': len(case['pins']), 'source58_faithful_fixture_restoration_not_fake82_or145': True,
        'all_original_table_cells_counters_and58_ledger_timestamps_preserved': True,
        'final_ledger_rows': final_ledger, 'final_total_rows': final_ledger + 1, 'final_schema_counts': counts,
        'simulated_negative_metadata_faults_not_real_schema_changes': True,
        'seeds_fiscal_activation_or_protected_database_sql_executed': False,
        'full_original95_data_loaded_or_certified': False, 'private_case_sha256': sha(folder / 'case.json'),
        'private_native_result_sha256': sha(native_file), 'native': native}
    proof = save(attempt / 'evidence.json', result)
    return {'status': 'PASS', 'profile': case['profile'], 'evidence_private': str(proof), 'evidence_sha256': sha(proof)}


def main():
    p = argparse.ArgumentParser(description=__doc__); p.add_argument('action', choices=('prepare-fixture', 'freeze', 'launch', 'collect'))
    p.add_argument('--case-private', required=True); p.add_argument('--schema'); p.add_argument('--profile', choices=('legacy', 'fresh')); args = p.parse_args()
    need(os.getenv('PRISMA_TEST_SIF_DASHBOARD23') == 'YES', 'EXPLICIT_ISOLATED_C23_OPT_IN_REQUIRED')
    if args.action == 'prepare-fixture':
        need(args.schema is not None and args.profile is not None, 'EXACT_NEW_SCHEMA_AND_PROFILE_REQUIRED')
        result = prepare_fixture(args.case_private, args.schema, args.profile)
    else:
        result = {'freeze': freeze, 'launch': launch, 'collect': collect}[args.action](args.case_private)
    print(json.dumps(result)); return 3 if result['status'] == 'STILL_RUNNING' else 0


if __name__ == '__main__':
    try:
        raise SystemExit(main())
    except prior.Stop as error:
        print(json.dumps({'status': 'REVIEW', 'reason': str(error)})); raise SystemExit(2)
