#!/usr/bin/env python3
"""Opt-in canonical1–89 recovery on existing and fresh dashboard profiles.

Faithfully restore original DDL/58 ledger rows/initial governance. Additional
rows are explicitly synthetic, inert preservation fixtures. Stage one original
hash column/index without ledger records to model pre-existing partial DDL.
The canonical runner completes them, owns every new record, and resumes after
committed DDL/CREATE interruptions. Source38 is interrupted after its atomic
CHECK/generated-column transition but before the canonical record. The full
route reconciles dashboard CHECKs at88 and widens UC090 ACTION_CODE at89.
No historical business rows or fiscal services run.
"""
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
import traceback
import unittest
import uuid

import additive_schema_runner as ddl
import dump_schema
import generate_private_commercial_delta as source
import nonfiscal_batch_runner as batches
import private_io
import test_sif_first_block_snapshot_mysql as fixture
from test_private_four_db_support import ordered_readback

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[2]
PRIVATE_ROOT = Path('/workspace/work/migration-1410')
REQUIRED = fixture.REQUIRED
FAMILY = ('sif_panel_notification', 'sif_panel_notification_target',
          'sif_panel_notification_user_state', 'sif_dashboard_user_preference',
          'sif_dashboard_alert_rule')
PROFILES = ('snapshot_zero_checks', 'fresh_canonical_checks')
PHP = r'''<?php
declare(strict_types=1);
umask(0077);
$input=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
require $input['repo'].'/sif/src/autoload.php';
if(preg_match('/^migration_lab_[a-zA-Z0-9_]+$/D',$input['schema'])!==1
 ||!str_starts_with(realpath($input['private_dir']).'/', '/workspace/work/migration-1410/'))
 throw new RuntimeException('NEW_ISOLATED_LAB_REQUIRED');
$assertions=0;
function prove37(bool $value,string $message): void {
 global $assertions;$assertions++;if(!$value)throw new RuntimeException($message);
}
function durableNative(string $name,array $value):void {
 global $input;
 if(preg_match('/^[a-zA-Z0-9_.-]+$/D',$name)!==1||file_exists($input['private_dir'].'/'.$name))
  throw new RuntimeException('PRIVATE_PHASE_NAME_OR_REUSE_INVALID');
 $temp=tempnam($input['private_dir'],'.phase-');chmod($temp,0600);
 $out=fopen($temp,'wb');$bytes=json_encode($value,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
 if(fwrite($out,$bytes)!==strlen($bytes))throw new RuntimeException('PRIVATE_PHASE_SHORT_WRITE');
 fflush($out);if(function_exists('fsync'))fsync($out);fclose($out);
 if(!rename($temp,$input['private_dir'].'/'.$name))throw new RuntimeException('PRIVATE_PHASE_PUBLISH_FAILED');
}
function part37(string $repo,int $step,int $start,int $end):string {
 $files=[
 27=>['2026_10_11_000002_add_commercial_course_invoice_coverage.sql','1a5428a82b20478d2c0199f0e1e23e632bc38974a76aa34a787cf7f78907cc53'],
 23=>['2026_10_10_000039_add_uc111_secretary_delivery_hashes.sql','80fca2a81f50fa8b1c51eac856a00da324509046201e13396f45d565efcda648'],
 24=>['2026_10_10_000040_add_uc111_journal_recipient_lookup_indexes.sql','8a67c5d96128caeeb064ae46ccc9d4dfac3bcf32b947246ac75422f6d55bb601'],
 25=>['2026_10_11_000001_add_sif_panel_dashboard.sql','fce9f310d1233f3931589b50bb0addf7fc6456bcc71b619d9c7786c20569c33a']];
 [$file,$sha]=$files[$step];$path=$repo.'/sif/database/migrations/'.$file;
 prove37(hash_file('sha256',$path)===$sha,'CLOSED_FIXTURE_SOURCE_CHANGED');
 return trim(implode("\n",array_slice(explode("\n",file_get_contents($path)),$start-1,$end-$start+1)));
}
final class AdditivePanelFaultPdo extends PDO {
 public string $fault='';
 public string $firstPanelCreate='';
 public string $firstCommercialCreate='';
 public array $dropNames=[];
 public array $checkDropNames=[];
 public int $ddlCalls=0;
 public int $execCalls=0;
 public int $readCalls=0;
 public int $forbiddenDml=0;
 public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
  $this->readCalls++;return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args);
 }
 public function prepare(string $query,array $options=[]):PDOStatement|false {
  $this->readCalls++;return parent::prepare($query,$options);
 }
 public function exec(string $sql):int|false {
  $this->execCalls++;
  $code=preg_replace('~/\*.*?\*/|--[^\r\n]*~s','',$sql);
  if(preg_match('/\b(?:TRUNCATE|GRANT|REVOKE)\b/i',$code)===1
    ||preg_match('/\bDROP\s+(?!TRIGGER\b|CHECK\b)/i',$code)===1)
   throw new RuntimeException('FORBIDDEN_SCHEMA_EFFECT');
  preg_match_all('/\bDROP\s+CHECK\s+\x60?([A-Za-z0-9_]+)\x60?/i',$code,$checkDrops);
  foreach($checkDrops[1]as$name) {
   if(!in_array($name,['chk_withdrawn_auth_state','chk_uc090_review_action'],true)
     ||preg_match('/^\s*ALTER\s+TABLE\b/i',$code)!==1
     ||preg_match('/\bADD\s+CONSTRAINT\s+\x60?'.preg_quote($name,'/').'\x60?\s+CHECK\b/i',$code)!==1)
    throw new RuntimeException('CHECK_REPLACEMENT_MUST_BE_APPROVED_ATOMIC_ALTER');
   $this->checkDropNames[]=$name;
  }
  if(preg_match('/(?:^|;)\s*(?:UPDATE|DELETE FROM)\s+(?:sif_version|sif_declaration|factura|operational_event|sif_audit_event)\b/i',$sql)===1) {
   $this->forbiddenDml++;throw new RuntimeException('PRESERVED_DATA_DML_FORBIDDEN');
  }
  preg_match_all('/\bDROP\s+TRIGGER\s+(?:IF\s+EXISTS\s+)?\x60?([a-zA-Z0-9_]+)\x60?\s*;/i',$sql,$matches);
  foreach($matches[1]as$name) {
   if(!in_array($name,['trg_sif_version_validate_insert','trg_sif_version_validate_update',
     'trg_sif_declaration_validate_insert','trg_sif_version_activation_validate_insert',
     'trg_sif_version_state_validate_pointer'],true))
    throw new RuntimeException('NEW_DROP_NAME_NOT_AUTHORIZED');
   $this->dropNames[]=$name;
  }
  if(preg_match('/^\s*(?:CREATE|ALTER|DROP)\b/i',$sql)===1)$this->ddlCalls++;
  $normalized=preg_replace('/\s+/',' ',trim($sql));$fault=$this->fault;
  $trip=($fault==='completed23'&&str_starts_with($normalized,
      'ALTER TABLE novice_secretary_decision_journal ADD COLUMN SECRETARY_RECIPIENT_HASH CHAR(64) NULL'))
    ||($fault==='completed24'&&str_starts_with($normalized,
      'ALTER TABLE novice_secretary_decision_journal ADD INDEX idx_uc111_journal_secretary_notice'))
    ||($fault==='first_panel25'&&str_starts_with($sql,$this->firstPanelCreate))
    ||($fault==='first_commercial27'&&$sql===$this->firstCommercialCreate)
    ||($fault==='atomic38'&&in_array('chk_withdrawn_auth_state',$checkDrops[1],true))
    ||($fault==='completed41'&&preg_match('/ALTER\s+TABLE\s+`?group_school_payer_assumption`?\s+ADD\s+COLUMN\s+`?ADMINISTRATIVE_DECISION_JSON`?/i',$normalized)===1)
    ||($fault==='created47'&&preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?fact_relation_maintenance_command`?/i',$normalized)===1)
    ||($fault==='completed49'&&preg_match('/ALTER\s+TABLE\s+`?sif_legacy_summary_projection`?\s+ADD\s+COLUMN\s+`?SUPERSEDED_BY`?/i',$normalized)===1)
    ||($fault==='first_dashboard88'&&preg_match('/^ALTER\s+TABLE\s+`?sif_panel_notification`?\s+ADD\s+CONSTRAINT\s+`?chk_sif_panel_notification_severity`?\s+CHECK/i',$normalized)===1);
  if($trip) {
   $this->fault='';$result=parent::exec($fault==='first_panel25'?$this->firstPanelCreate:$sql);
   throw new RuntimeException('SIMULATED_'.$fault);
  }
  return parent::exec($sql);
 }
}
$db=new AdditivePanelFaultPdo('mysql:unix_socket='.$input['socket'].';dbname='.$input['schema'].';charset=utf8mb4',
 'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$db->exec('SET NAMES utf8mb4');$db->exec("SET SESSION time_zone='+00:00'");
prove37($db->query('SELECT @@server_uuid')->fetchColumn()===$input['uuid'],'WRONG_ISOLATED_SERVER');
$runner=new \Prisma\Sif\Database\MigrationRunner($input['repo'].'/sif/database');
prove37(count($runner->files())===147,'COMPLETE_SOURCE_INVENTORY_REQUIRED');
$args=[$db,$input['plan'],hash_file('sha256',$input['plan']),$input['schema'],$input['uuid']];
$review=fn(int $limit):array=>$runner->planStructurePrefix(...[...$args,$limit]);
$apply=fn(int $limit,array $r):array=>$runner->migrateStructurePrefix(...[...$args,$limit,$r,'APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',true]);
$count=fn(string $table):int=>(int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
$blocked=function(callable $operation):string{
 try{$operation();}catch(Throwable $error){return $error->getMessage();}
 throw new RuntimeException('EXPECTED_INTERRUPTION_OR_REVIEW_ABSENT');
};
$digest=function(string $table,?array $columns=null)use($db):array{
 $projection=$columns===null?'*':implode(',',array_map(fn(string $c):string=>chr(96).$c.chr(96),$columns));
 $key=in_array($table,['commercial_operation','novice_secretary_decision_journal'],true)
  ?($table==='commercial_operation'?'UUID_OPERATION':'UUID_JOURNAL')
  :($table==='sif_panel_notification'?'UUID_NOTIFICATION':($table==='sif_dashboard_alert_rule'?'UUID_RULE':'ID'));
 $rows=$db->query('SELECT '.$projection.' FROM '.$table.' ORDER BY '.$key)->fetchAll(PDO::FETCH_ASSOC);
 return['rows'=>count($rows),'sha256_private'=>hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR))];
};
$family=['sif_panel_notification','sif_panel_notification_target','sif_panel_notification_user_state',
 'sif_dashboard_user_preference','sif_dashboard_alert_rule'];
$checks=function()use($db,$family):int{
 $s=$db->prepare("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA=DATABASE() AND CONSTRAINT_TYPE='CHECK' AND TABLE_NAME IN (?,?,?,?,?)");
 $s->execute($family);return(int)$s->fetchColumn();
};
prove37($count('sif_schema_migration')===58,'ORIGINAL58_REQUIRED');
$initialChecks=$checks();$fresh=$input['profile']==='fresh_canonical_checks';
prove37($initialChecks===0,'INITIAL_DASHBOARD_PROFILE_NOT_ZERO_CHECKS');
$base=$apply(20,$review(20));
prove37($base['newly_registered']===20&&$count('sif_schema_migration')===78,'CANONICAL20_BASE_FAILED');
prove37(count($db->dropNames)===6&&count(array_unique($db->dropNames))===5,'BASE20_DROP_SCOPE_DIFFERS');

// Explicit inert synthetic fixtures, with no invoice/payment reference or writer.
for($i=1;$i<=3;$i++) {
 $s=$db->prepare('INSERT INTO sif_audit_event(UUID_EVENT,REQUEST_ID,CORRELATION_ID,ACTION,RESULT,RESOURCE_TYPE,
  SOURCE_ENVIRONMENT,SOURCE_CHANNEL,ACTOR_TYPE,OCCURRED_AT) VALUES(?,?,?,?,?,?,?,?,?,?)');
 $s->execute([sprintf('aaaaaaaa-aaaa-4aaa-8aaa-%012d',$i),'synthetic-duplicate-request','synthetic-correlation',
  $i===1?'VERSION_ACTIVATED':'LAB_FIXTURE','RECORDED',$i===1?'SIF_VERSION':'LAB_FIXTURE',
  'LAB','LAB','TEST','2020-01-02 03:04:05.123456']);
}
for($i=1;$i<=2;$i++) {
 $s=$db->prepare('INSERT INTO operational_event(UUID_OPERATIONAL_EVENT,OPERATION_TYPE,SOURCE_TYPE,
  FISCAL_IMPACT,ECONOMIC_IMPACT,REASON_CODE,ACTOR_TYPE,SOURCE_CHANNEL,CORRELATION_ID,OCCURRED_AT)
  VALUES(?,?,?,?,?,?,?,?,?,?)');
 $s->execute([sprintf('bbbbbbbb-bbbb-4bbb-8bbb-%012d',$i),$i===1?'VERSION_ACTIVATED':'LAB_FIXTURE',
  $i===1?'SIF_VERSION':'LAB_FIXTURE','NONE','NONE','SYNTHETIC_TEST','TEST','LAB',
  'synthetic-correlation','2020-01-02 03:04:05.123456']);
 $s=$db->prepare('INSERT INTO commercial_operation(UUID_OPERATION,IDEMPOTENCY_KEY,OPERATION_TYPE,
  SOURCE_CHANNEL,SOURCE_TYPE,PRODUCT_TYPE,CLASSIFICATION,CLASSIFICATION_REASON,STATUS,
  PRICE_SNAPSHOT_JSON,TAX_SNAPSHOT_JSON) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
 $s->execute([sprintf('cccccccc-cccc-4ccc-8ccc-%012d',$i),'synthetic-parent-'.$i,'LAB_FIXTURE',
  'LAB','LAB_FIXTURE','SYNTHETIC','NON_FISCAL','SYNTHETIC_TEST','DRAFT','{}','{}']);
}
$preserved=[];
foreach(['sif_audit_event','operational_event','commercial_operation']as$table)$preserved[$table]=$digest($table);
$panelFixture=function()use($db):void{
 $db->exec("INSERT INTO sif_panel_notification(UUID_NOTIFICATION,EVENT_KEY,SOURCE_COMPONENT,CATEGORY,TITLE,SUMMARY)
  VALUES('dddddddd-dddd-4ddd-8ddd-000000000001','synthetic-panel-event','LAB','SYSTEM','Synthetic fixture','Inert projection fixture')");
 $db->exec("INSERT INTO sif_panel_notification_target(UUID_NOTIFICATION,CHANNEL,TARGET_TYPE,TARGET_KEY)
  VALUES('dddddddd-dddd-4ddd-8ddd-000000000001','SIF_PANEL','ALL','*')");
 $db->exec("INSERT INTO sif_panel_notification_user_state(UUID_NOTIFICATION,CHANNEL,ACTOR_SOURCE,ACTOR_ID)
  VALUES('dddddddd-dddd-4ddd-8ddd-000000000001','SIF_PANEL','LAB','synthetic-actor')");
 $db->exec("INSERT INTO sif_dashboard_user_preference(ACTOR_SOURCE,ACTOR_ID,SETTINGS_JSON)
  VALUES('LAB','synthetic-actor','{}')");
 $db->exec("INSERT INTO sif_dashboard_alert_rule(UUID_RULE,RULE_CODE,METRIC_CODE,COMPARISON_OPERATOR,THRESHOLD_VALUE,CREATED_BY)
  VALUES('eeeeeeee-eeee-4eee-8eee-000000000001','synthetic-rule','SYNTHETIC','>',1,'synthetic-actor')");
};
if(!$fresh){$panelFixture();foreach($family as$table)$preserved[$table]=$digest($table);}
$next=$apply(22,$review(22));
prove37($next['newly_registered']===2&&$count('sif_schema_migration')===80,'CANONICAL21_22_FAILED');
foreach(['sif_audit_event','operational_event','commercial_operation']as$table)
 prove37($digest($table)===$preserved[$table],'TRACE_CHANGED_DURING_CREATE21');
for($i=1;$i<=2;$i++) {
 $s=$db->prepare('INSERT INTO novice_secretary_decision_journal(UUID_JOURNAL,REQUEST_ID,UUID_OPERATION,
  ID_INSC,DESIRED_VALIDAT,ACTOR_ID,REQUEST_FINGERPRINT,STUDENT_UUID_NOTIFICATION,SECRETARY_UUID_NOTIFICATION)
  VALUES(?,?,?,?,?,?,?,?,?)');
 $s->execute([sprintf('ffffffff-ffff-4fff-8fff-%012d',$i),'synthetic-journal-'.$i,
  sprintf('cccccccc-cccc-4ccc-8ccc-%012d',$i),777770+$i,1,'synthetic-actor',str_repeat('a',64),
  'dddddddd-dddd-4ddd-8ddd-000000000002','dddddddd-dddd-4ddd-8ddd-000000000003']);
}
$journalColumns=$db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='novice_secretary_decision_journal' ORDER BY ORDINAL_POSITION")->fetchAll(PDO::FETCH_COLUMN);
prove37(count($journalColumns)===18,'BASE_JOURNAL_NOT18_COLUMNS');
$journalBefore=$digest('novice_secretary_decision_journal',$journalColumns);
// Model known partial additive DDL from an earlier structural attempt. No ledger edit.
$partial23=rtrim(part37($input['repo'],23,4,5),',').';';
$partial24=rtrim(part37($input['repo'],24,4,5),',').';';
$db->exec($partial23);$db->exec($partial24);
prove37($count('sif_schema_migration')===80,'STAGED_PARTIAL_WROTE_LEDGER');
prove37($digest('novice_secretary_decision_journal',$journalColumns)===$journalBefore,'STAGED_PARTIAL_CHANGED_ROWS');
$r=$review(37);$db->fault='completed23';
prove37($blocked(fn()=>$apply(37,$r))==='SIMULATED_completed23','EXPECTED23_COMMITTED_DDL_INTERRUPTION_MISSING');
prove37($count('sif_schema_migration')===80,'INTERRUPTED23_RECORDED');
prove37($review(37)['review_binding']===$r['review_binding'],'PARTIAL23_CHANGED_BINDING');
$db->fault='completed24';
prove37($blocked(fn()=>$apply(37,$r))==='SIMULATED_completed24','EXPECTED24_COMMITTED_DDL_INTERRUPTION_MISSING');
prove37($count('sif_schema_migration')===81,'INTERRUPTED24_LEDGER_DIFFERS');
prove37($review(37)['review_binding']===$r['review_binding'],'PARTIAL24_CHANGED_BINDING');
$panelPrefix=null;
if($fresh) {
 $db->firstPanelCreate=part37($input['repo'],25,7,32);$db->fault='first_panel25';
 prove37($blocked(fn()=>$apply(37,$r))==='SIMULATED_first_panel25','EXPECTED25_FIRST_CREATE_INTERRUPTION_MISSING');
 prove37($count('sif_schema_migration')===82,'INTERRUPTED25_RECORDED');
 prove37($checks()===2,'FIRST_CREATE25_NOT_CANONICAL2_CHECKS');
 $db->exec("INSERT INTO sif_panel_notification(UUID_NOTIFICATION,EVENT_KEY,SOURCE_COMPONENT,CATEGORY,TITLE,SUMMARY)
  VALUES('dddddddd-dddd-4ddd-8ddd-000000000001','synthetic-partial-panel','LAB','SYSTEM','Synthetic partial fixture','Preserve after CREATE')");
 $panelPrefix=$digest('sif_panel_notification');
 prove37($review(37)['review_binding']===$r['review_binding'],'PARTIAL25_CHANGED_BINDING');
}
// Source27 is a closed CREATE-only file. Interrupt after its committed CREATE,
// before its canonical ledger record; keep the exact binding for recovery.
$db->firstCommercialCreate=part37($input['repo'],27,1,1000);$db->fault='first_commercial27';
prove37($blocked(fn()=>$apply(37,$r))==='SIMULATED_first_commercial27','EXPECTED27_COMMITTED_CREATE_INTERRUPTION_MISSING');
prove37($count('sif_schema_migration')===84,'INTERRUPTED27_WROTE_LEDGER_OR_PREFIX26_INCOMPLETE');
prove37($count('commercial_course_invoice_coverage')===0,'INTERRUPTED27_SYNTHESIZED_BUSINESS_ROWS');
prove37($review(37)['review_binding']===$r['review_binding'],'PARTIAL27_CHANGED_BINDING');
$completed=$apply(37,$r);
prove37($completed['newly_registered']===11&&$count('sif_schema_migration')===95,'CANONICAL37_NOT_COMPLETE');
$newCommercialTables=['commercial_course_invoice_coverage','redsys_course_balance_lock',
 'course_payment_fiscal_link','course_payment_fiscal_allocation','shared_receipt_fund_ownership',
 'enrollment_payment_flow_lock','shared_receipt_verified_owner','manual_shared_receipt_payer_source',
 'redsys_payment_intent_revocation','payment_link_source_block','withdrawn_course_debt_authorization'];
foreach($newCommercialTables as$table)prove37($count($table)===0,'HISTORICAL_BUSINESS_BACKFILL_INFERRED_'.$table);
prove37($checks()===($fresh?8:0),'DASHBOARD_CHECK_PROFILE_WAS_MISREPRESENTED');
if($fresh)prove37($digest('sif_panel_notification')===$panelPrefix,'PARTIAL25_ROWS_CHANGED');
foreach($preserved as$table=>$before)prove37($digest($table)===$before,'SYNTHETIC_PREEXISTING_ROWS_CHANGED_'.$table);
prove37($digest('novice_secretary_decision_journal',$journalColumns)===$journalBefore,'JOURNAL_ORIGINAL_CELLS_CHANGED');
prove37((int)$db->query('SELECT COUNT(*) FROM novice_secretary_decision_journal
 WHERE STUDENT_RECIPIENT_HASH IS NOT NULL OR SECRETARY_RECIPIENT_HASH IS NOT NULL')->fetchColumn()===0,'HASH_BACKFILL_WAS_INFERRED');
$idx=$db->query("SELECT INDEX_NAME,NON_UNIQUE,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS COLS
 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()
 AND INDEX_NAME IN ('idx_uc111_journal_student_notice','idx_uc111_journal_secretary_notice','idx_sif_audit_uc074_lookup')
 GROUP BY INDEX_NAME,NON_UNIQUE ORDER BY INDEX_NAME")->fetchAll(PDO::FETCH_ASSOC);
prove37($idx===[
 ['INDEX_NAME'=>'idx_sif_audit_uc074_lookup','NON_UNIQUE'=>1,'COLS'=>'ACTION,REQUEST_ID,ID'],
 ['INDEX_NAME'=>'idx_uc111_journal_secretary_notice','NON_UNIQUE'=>1,'COLS'=>'SECRETARY_UUID_NOTIFICATION'],
 ['INDEX_NAME'=>'idx_uc111_journal_student_notice','NON_UNIQUE'=>1,'COLS'=>'STUDENT_UUID_NOTIFICATION']],
 'LOOKUP_INDEX_DEFINITION_DIFFERS');
$ddl=$db->ddlCalls;$exec=$db->execCalls;$replay37=$apply(37,$r);
prove37($replay37['newly_registered']===0&&$ddl===$db->ddlCalls&&$exec===$db->execCalls,'REPLAY37_EXECUTED_SQL');
prove37(count($db->dropNames)===6&&count(array_unique($db->dropNames))===5,'NEW21_37_TRIGGER_DROP_OCCURRED');
$withdrawn37=$db->query("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,GENERATION_EXPRESSION
 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME='withdrawn_course_debt_authorization' ORDER BY ORDINAL_POSITION")->fetchAll(PDO::FETCH_ASSOC);
prove37(count($withdrawn37)===11&&!str_contains($withdrawn37[10]['GENERATION_EXPRESSION'],'LINK_ISSUED'),
 'SOURCE37_PREDECESSOR_METADATA_NOT_ORIGINAL');
$review89=$review(89);durableNative('review89-before-first-effect.json',$review89);$db->fault='atomic38';
prove37($blocked(fn()=>$apply(89,$review89))==='SIMULATED_atomic38','EXPECTED38_ATOMIC_DDL_INTERRUPTION_MISSING');
prove37($count('sif_schema_migration')===95,'ATOMIC38_INTERRUPTION_WROTE_LEDGER');
prove37($review(89)['review_binding']===$review89['review_binding'],'ATOMIC38_INTERRUPTION_CHANGED_BINDING');
$column38=$db->query("SELECT GENERATION_EXPRESSION FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='withdrawn_course_debt_authorization'
 AND COLUMN_NAME='ACTIVE_ID_INSC'")->fetchColumn();
prove37(is_string($column38)&&str_contains($column38,'LINK_ISSUED')&&str_contains($column38,'REDSYS_PENDING'),
 'ATOMIC38_COMMITTED_WITHOUT_GENERATED_SUCCESSOR');
durableNative('resumable89-after-atomic38.json',$review(89));
foreach(['completed41'=>98,'created47'=>104,'completed49'=>106]as$fault=>$expectedLedger) {
 $db->fault=$fault;
 prove37($blocked(fn()=>$apply(89,$review89))==='SIMULATED_'.$fault,'EXPECTED_PARTIAL_DDL_INTERRUPTION_MISSING_'.$fault);
 prove37($count('sif_schema_migration')===$expectedLedger,'PARTIAL_DDL_RECORDED_OR_PREDECESSOR_INCOMPLETE_'.$fault);
 prove37($review(89)['review_binding']===$review89['review_binding'],'PARTIAL_DDL_CHANGED_BINDING_'.$fault);
 durableNative('resumable89-after-'.$fault.'.json',$review(89));
}
if(!$fresh) {
 $db->fault='first_dashboard88';
 prove37($blocked(fn()=>$apply(89,$review89))==='SIMULATED_first_dashboard88','EXPECTED88_FIRST_ADD_INTERRUPTION_MISSING');
 prove37($count('sif_schema_migration')===145&&$checks()===1,'PARTIAL88_LEDGER_OR_CHECKS_DIFFERS');
 durableNative('resumable89-after-first-dashboard88-check.json',$review(89));
}
$completed89=$apply(89,$review89);durableNative('completed89-before-replay.json',$completed89);
prove37($completed89['newly_registered']===($fresh?41:2)&&$count('sif_schema_migration')===147,'CANONICAL89_NOT_COMPLETE');
prove37($checks()===8,'SOURCE88_DID_NOT_RECONCILE_EIGHT_DASHBOARD_CHECKS');
foreach($preserved as$table=>$before)prove37($digest($table)===$before,'PREEXISTING_ROWS_CHANGED38_89_'.$table);
prove37($digest('novice_secretary_decision_journal',$journalColumns)===$journalBefore,'JOURNAL_ORIGINAL_CELLS_CHANGED38_89');
foreach(array_unique([...$newCommercialTables,...$input['new_business_tables']])as$table)
 prove37($count($table)===0,'FULL_PREFIX_SYNTHESIZED_BUSINESS_ROWS_'.$table);
$width=$db->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
 AND TABLE_NAME='uc090_postpayment_reviewer_grant' AND COLUMN_NAME='ACTION_CODE'")->fetchColumn();
prove37($width==='varchar(64)','UC090_ACTION_CODE_NOT_WIDENED_TO64');
prove37($db->checkDropNames===['chk_withdrawn_auth_state','chk_uc090_review_action','chk_uc090_review_action',
 'chk_uc090_review_action','chk_uc090_review_action','chk_uc090_review_action','chk_uc090_review_action'],
 'EXACT_SEVEN_APPROVED_CHECK_TRANSITIONS_REQUIRED');
$ddl=$db->ddlCalls;$exec=$db->execCalls;$replay=$apply(89,$review89);
prove37($replay['newly_registered']===0&&$ddl===$db->ddlCalls&&$exec===$db->execCalls,'REPLAY89_EXECUTED_SQL');
prove37(count($db->dropNames)===6&&count(array_unique($db->dropNames))===5,'NEW38_89_TRIGGER_DROP_OCCURRED');
prove37($count('sif_seed_migration')===0,'SEED_PAYLOAD_EXECUTED');
$reads=$db->readCalls;$blocked(fn()=>$review(90));prove37($reads===$db->readCalls,'LIMIT90_READ_METADATA');
$reads=$db->readCalls;
$blocked(fn()=>$runner->planStructurePrefix($db,$input['plan'],hash_file('sha256',$input['plan']),'sif_dev',$input['uuid'],89));
prove37($reads===$db->readCalls,'PREFIX89_READ_PROTECTED_TARGET');
$final=['profile'=>$input['profile'],'assertions'=>$assertions,'new_records_only_canonical_runner'=>89,
 'ledger_rows'=>147,'replay_new_records'=>0,'replay_ddl_calls'=>0,'replay_exec_calls'=>0,'canonical_check_count'=>$checks(),
 'source25_check_count_claim'=>$fresh?'CREATED_CANONICAL8':'PRESERVED_SNAPSHOT0_UNTIL88',
 'source88_dashboard_check_reconciliation_executed'=>true,'atomic38_interruption_same_binding_resumed'=>true,
 'legacy_first_add88_interruption_resumed'=>!$fresh,
 'completed41_created47_completed49_before_ledger_same_binding_resumed'=>true,
 'source89_action_code_capacity64'=>true,'approved_check_replacements'=>$db->checkDropNames,
 'new_business_tables38_89_empty'=>count($input['new_business_tables']), 'private_original37_columns'=>$withdrawn37,
 'preexisting_partial23_column_and24_index_without_ledger'=>true,
 'completion23_and24_committed_ddl_interruption_resumed'=>true,
 'first_create25_interruption_resumed'=>$fresh,'partial25_rows_preserved'=>$fresh,
 'first_create27_interruption_resumed'=>true,'new_commercial_tables_empty'=>11,
 'all_synthetic_preexisting_cells_preserved'=>true,'journal_recipient_hashes_remain_null'=>true,
 'authorized_drop_names'=>$db->dropNames,'additional_drop_names21_37'=>[],
 'forbidden_preserved_data_dml'=>$db->forbiddenDml,'seed_payloads_executed'=>false,
 'limit90_and_protected89_rejected_before_metadata'=>true,'index_metadata_verified'=>$idx,
 'private_preservation_fingerprints'=>$preserved,'private_journal_original_columns'=>$journalColumns,
 'private_journal_before'=>$journalBefore,'private_completed_result'=>$completed89,'private_prefix37_result'=>$completed];
durableNative('native-final-result.json',$final);echo json_encode($final,JSON_THROW_ON_ERROR),PHP_EOL;
'''


def restore_definitions(path, fresh_dashboard):
    """Reuse the original extractor; omit this exact family only in a NEW lab."""
    definitions = dump_schema.extract(path)
    if len(definitions) != 307:
        raise RuntimeError('ORIGINAL307_SCHEMA_DEFINITIONS_REQUIRED')
    selected = []
    omitted = []
    for sql in definitions:
        match = re.match(r'^(?:CREATE TABLE|ALTER TABLE)\s+\x60?([A-Za-z0-9_]+)\x60?(?:\s|\()', sql)
        if not match:
            raise RuntimeError('UNEXPECTED_EXTRACTED_DDL_TARGET')
        (omitted if fresh_dashboard and match[1] in FAMILY else selected).append(sql)
    if fresh_dashboard:
        created = [re.match(r'^CREATE TABLE\s+\x60?([A-Za-z0-9_]+)', sql)[1]
                   for sql in omitted if sql.startswith('CREATE TABLE')]
        if set(created) != set(FAMILY):
            raise RuntimeError('EXACT_FIVE_DASHBOARD_TABLES_NOT_OMITTED')
    return selected, omitted


@unittest.skipUnless(all(os.getenv(name) for name in REQUIRED) and
                     os.getenv('PRISMA_TEST_SIF_ADDITIVE_DASHBOARD_PREFIX') == 'YES',
                     'explicit isolated SIF prefix89 opt-in required')
class SifAdditiveDashboardPrefixMySQL(unittest.TestCase):
    def test_snapshot_and_fresh_dashboard_partial_journal_preservation_and_replay(self):
        private = Path(tempfile.mkdtemp(prefix='sif-prefix89-', dir=PRIVATE_ROOT))
        private.chmod(0o700)
        try:
            self._exercise(private)
        except Exception:
            private_io.write(private / 'failure-private.log', traceback.format_exc())
            raise AssertionError('Canonical prefix89 proof failed; inspect retained private lab log') from None

    def _exercise(self, private):
        import pymysql
        path = fixture.pinned_sources(Path(os.environ['PRISMA_TEST_FOUR_DB_SOURCES']))
        selected = fixture.selected_rows(path)
        canonical = sorted((REPO / 'sif/database/migrations').glob('*.sql'))
        runtime = [REPO / 'sif/src/Database' / name for name in (
            'MigrationRunner.php', 'StructureMigrationPlan.php', 'Uc010MigrationSafetyGuard.php',
            'DirectTriggerMetadataVisibility.php', 'StructureAdditivePrefixGuard.php',
            'Uc010GovernancePrefixRecoveryGuard.php', 'UsocValidationSerializationSchemaInspector.php',
            'HistoricalInvoiceIdentityMigrationRecoveryGuard.php', 'SifUnregisteredDashboardSchemaGuard.php')]
        runtime += sorted((REPO / 'sif/src/Database').glob('*.php'))
        runtime += sorted((REPO / 'sif/src/Database').glob('*.json'))
        runtime += [REPO / 'sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php',
                    REPO / 'sif/src/autoload.php', REPO / 'sif/scripts/apply-structure-migration-prefix.php']
        plan_source = REPO / 'scripts/migration/structure-2026-10-29/sif_dev/pending_current.json'
        pins = {str(p): source.sha256(p) for p in
                (path, Path(__file__), Path(fixture.__file__), Path(ddl.__file__), Path(dump_schema.__file__),
                 Path(source.__file__), Path(batches.__file__), Path(private_io.__file__),
                 HERE / 'test_private_four_db_support.py', HERE / 'source_snapshots_2026_10_29.json',
                 plan_source, *runtime, *canonical)}
        reviewed_plan = json.loads(plan_source.read_text())
        new_business_tables = sorted({match[1] for record in reviewed_plan['files'][37:89]
            for statement in ddl.statements((REPO / record['canonical_path']).read_text())
            if (match := re.match(r'^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)',
                                  statement, re.I))})
        expected_uuid = os.environ['PRISMA_TEST_FOUR_DB_EXPECTED_SERVER_UUID']
        self.assertRegex(expected_uuid, r'^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$')
        env = {k: v for k, v in os.environ.items() if k not in
               ('DOCKER_HOST', 'DOCKER_CONTEXT', 'DOCKER_TLS', 'DOCKER_TLS_VERIFY', 'DOCKER_CERT_PATH')}
        docker = ['docker', '--host=unix:///var/run/docker.sock']
        info = json.loads(subprocess.run(docker + ['inspect', os.environ['PRISMA_MYSQL_LAB_CONTAINER']],
                                        env=env, capture_output=True, text=True, check=True).stdout)[0]
        self.assertEqual(info['HostConfig']['NetworkMode'], 'none')
        self.assertTrue(info['State']['Running'])
        socket = os.environ['PRISMA_MIGRATION_DB_SOCKET']
        admin = pymysql.connect(unix_socket=socket, user='root', autocommit=True)
        self.addCleanup(admin.close)
        with admin.cursor() as cur:
            cur.execute('SELECT @@server_uuid,VERSION(),DATABASE()')
            self.assertEqual(cur.fetchone(), (expected_uuid, '8.0.40', None))
        results = {}
        for profile in PROFILES:
            fresh = profile == 'fresh_canonical_checks'
            schema = 'migration_lab_p89_' + uuid.uuid4().hex
            with admin.cursor() as cur:
                cur.execute('CREATE DATABASE ' + ddl.ident(schema) +
                            ' CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci')
            db = pymysql.connect(unix_socket=socket, user='root', database=schema,
                                 autocommit=True, charset='utf8mb4',
                                 cursorclass=pymysql.cursors.DictCursor)
            self.addCleanup(db.close)
            definitions, omitted = restore_definitions(path, fresh)
            with db.cursor() as cur:
                cur.execute("SET SESSION time_zone='+00:00'")
                cur.execute("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_AUTO_VALUE_ON_ZERO'")
                for sql in definitions:
                    cur.execute(sql)
                cur.execute('SELECT COUNT(*) AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')
                self.assertEqual(cur.fetchone()['n'], 90 if fresh else 95)
                for table, rows in selected.items():
                    for row in rows:
                        columns = list(row)
                        cur.execute('INSERT INTO ' + ddl.ident(table) + ' (' +
                                    ','.join(batches.safe_identifier(c) for c in columns) + ') VALUES (' +
                                    ','.join(['%s'] * len(columns)) + ')',
                                    tuple(batches.decode_sql(row[c]) for c in columns))
                cur.execute('SELECT * FROM sif_schema_migration ORDER BY MIGRATION_FILE')
                original_ledger = cur.fetchall()
                self.assertEqual(len(original_ledger), 58)
            original_singleton = ordered_readback(db, 'sif_version_state', ['ID'])
            folder = private / profile
            folder.mkdir(mode=0o700)
            plan = folder / 'reviewed-plan.json'
            script = folder / 'exercise.php'
            params = folder / 'input.json'
            private_io.write(plan, plan_source.read_text())
            private_io.write(script, PHP)
            private_io.write(params, json.dumps({'repo': str(REPO), 'schema': schema,
                                                'socket': socket, 'uuid': expected_uuid,
                                                'plan': str(plan), 'profile': profile, 'private_dir': str(folder),
                                                'new_business_tables': new_business_tables}))
            command = docker + ['run', '--rm', '--network=none', '--user', str(os.getuid()) + ':' + str(os.getgid()),
                        '--mount', 'type=bind,src=' + str(REPO) + ',dst=' + str(REPO) + ',readonly',
                        '--mount', 'type=bind,src=' + str(PRIVATE_ROOT) + ',dst=' + str(PRIVATE_ROOT),
                        'verifactu-php:8.4', 'php', str(script), str(params)]
            native = subprocess.run(command, env=env, capture_output=True, text=True)
            private_io.write(folder / 'native-result.log', native.stdout + native.stderr)
            self.assertEqual(native.returncode, 0, 'Native prefix89 profile failed; inspect private log')
            result = json.loads(native.stdout)
            self.assertEqual(json.loads((folder / 'native-final-result.json').read_text()), result)
            self.assertEqual(result['ledger_rows'], 147)
            self.assertEqual(result['replay_new_records'], 0)
            self.assertEqual(result['replay_ddl_calls'], 0)
            self.assertEqual(result['replay_exec_calls'], 0)
            self.assertEqual(result['canonical_check_count'], 8)
            self.assertEqual(result['additional_drop_names21_37'], [])
            self.assertEqual(result['forbidden_preserved_data_dml'], 0)
            self.assertFalse(result['seed_payloads_executed'])
            self.assertTrue(result['first_create27_interruption_resumed'])
            self.assertTrue(result['atomic38_interruption_same_binding_resumed'])
            self.assertTrue(result['source89_action_code_capacity64'])
            self.assertEqual(result['legacy_first_add88_interruption_resumed'], not fresh)
            self.assertTrue(result['completed41_created47_completed49_before_ledger_same_binding_resumed'])
            self.assertEqual(len(result['approved_check_replacements']), 7)
            self.assertEqual(result['new_commercial_tables_empty'], 11)
            self.assertEqual(result['new_business_tables38_89_empty'], len(new_business_tables))
            self.assertTrue(result['all_synthetic_preexisting_cells_preserved'])
            self.assertTrue(result['journal_recipient_hashes_remain_null'])
            if not fresh:
                cli = REPO / 'sif/scripts/apply-structure-migration-prefix.php'
                cli_review = folder / 'cli-review89.json'
                cli_result = folder / 'cli-result89.json'
                settings = ['SIF_ENV=test', 'SIF_DB_DSN=mysql:unix_socket=' + socket +
                            ';dbname=' + schema + ';charset=utf8mb4',
                            'SIF_DB_USER=root', 'SIF_DB_PASSWORD=']
                common = ['--reviewed-plan=' + str(plan), '--expected-plan-sha256=' + source.sha256(plan),
                          '--expected-schema=' + schema, '--expected-server-uuid=' + expected_uuid, '--limit=89']

                def cli_run(arguments, label):
                    flags = [word for setting in settings for word in ('-e', setting)]
                    cmd = command[:command.index('verifactu-php:8.4')] + flags + [
                        'verifactu-php:8.4', 'php', str(cli), *arguments]
                    process = subprocess.run(cmd, env=env, capture_output=True, text=True)
                    private_io.write(folder / (label + '.log'), process.stdout + process.stderr)
                    return process

                planned = cli_run(['--plan', *common, '--out-private=' + str(cli_review)], 'cli-plan89')
                self.assertEqual(planned.returncode, 1, 'Native CLI89 plan failed; inspect private log')
                replayed = cli_run(['--execute', *common, '--reviewed-prefix=' + str(cli_review),
                                    '--expected-prefix-sha256=' + source.sha256(cli_review),
                                    '--confirm=APPLY_REVIEWED_CANONICAL_SIF_STRUCTURE_PREFIX',
                                    '--writers-quiesced', '--out-private=' + str(cli_result)], 'cli-replay89')
                self.assertEqual(replayed.returncode, 0, 'Native CLI89 replay failed; inspect private log')
                self.assertEqual(json.loads(cli_result.read_text())['newly_registered'], 0)
                self.assertEqual(cli_review.stat().st_mode & 0o777, 0o600)
                self.assertEqual(cli_result.stat().st_mode & 0o777, 0o600)
                unsupported = cli_run(['--plan', *[arg for arg in common if not arg.startswith('--limit=')],
                                       '--limit=90'], 'cli-unsupported90')
                self.assertEqual(unsupported.returncode, 2)
                self.assertEqual(json.loads(unsupported.stderr)['error_code'], 'STRUCTURE_PREFIX_LIMIT_UNSUPPORTED')
                settings[1] = 'SIF_DB_DSN=mysql:unix_socket=' + str(folder / 'must-not-connect.sock') + ';dbname=sif_dev'
                protected = cli_run(['--plan', *[arg for arg in common if not arg.startswith('--expected-schema=')],
                                     '--expected-schema=sif_dev'], 'cli-protected89-before-connect')
                self.assertEqual(protected.returncode, 2)
                self.assertEqual(json.loads(protected.stderr)['error_code'],
                                 'STRUCTURE_TRANSITION_PREFIX_REQUIRES_ISOLATED_LAB')
                result['native_cli89_plan_and_replay_passed'] = True
                result['native_cli90_and_protected89_before_connection_passed'] = True
            with db.cursor() as cur:
                cur.execute('SELECT * FROM sif_schema_migration ORDER BY MIGRATION_FILE')
                ledger = cur.fetchall()
                names = {row['MIGRATION_FILE'] for row in original_ledger}
                self.assertEqual([row for row in ledger if row['MIGRATION_FILE'] in names], original_ledger)
                self.assertEqual(len(ledger), 147)
                for table in fixture.GOVERNANCE:
                    cur.execute('SELECT COUNT(*) AS n FROM ' + ddl.ident(table))
                    self.assertEqual(cur.fetchone()['n'], 1 if table == 'sif_version_state' else 0)
                cur.execute('SELECT COUNT(*) AS n FROM factura')
                self.assertEqual(cur.fetchone()['n'], 0)
                cur.execute('SELECT COUNT(*) AS n FROM payment_transaction')
                self.assertEqual(cur.fetchone()['n'], 0)
            self.assertEqual(ordered_readback(db, 'sif_version_state', ['ID']), original_singleton)
            result['initial_restored_tables'] = 90 if fresh else 95
            result['original_ddl_statements_restored'] = len(definitions)
            result['dashboard_ddl_statements_omitted_without_drop'] = len(omitted)
            results[profile] = result
            print(json.dumps({'prefix89_profile': profile, 'ledger_rows': 147,
                              'canonical_dashboard_checks': result['canonical_check_count']}), flush=True)
        self.assertTrue(all(source.sha256(Path(name)) == digest for name, digest in pins.items()))
        evidence = {
            'format': 'PRISMA_SIF_COMPLETE_PREFIX89_LAB_V1', 'status': 'PASS',
            'source_sha256': source.sha256(path), 'isolated_labs': len(PROFILES),
            'faithful_original_ledger_rows_per_lab': 58, 'canonical_new_records_per_lab': 89,
            'final_ledger_rows_per_lab': 147, 'replay_new_records': 0, 'replay_exec_calls': 0,
            'original_ledger_and_singleton_all_cells_preserved': True,
            'synthetic_trace_operation_journal_preservation_verified': True,
            'historical_audit_or_operational_rows_restored': False,
            'journal_hashes_remain_null_without_backfill': True,
            'source25_existing_profile_checks': 0, 'source25_fresh_profile_checks': 8,
            'source88_dashboard_check_reconciliation_executed': True,
            'source38_atomic_check_and_generated_transition_same_binding_resume': True,
            'source89_action_code_widened_to64': True, 'approved_check_replacements_per_lab': 7,
            'legacy_source88_first_add_committed_before_ledger_resume_verified': True,
            'source41_nullable_add_source47_non_if_exists_create_source49_revision_add_before_ledger_resumes': True,
            'staged_partial23_column_and24_index_then_real_committed_ddl_resume_verified': True,
            'fresh_source25_first_create_interruption_resume_verified': True,
            'source27_committed_create_before_ledger_interruption_resume_verified': True,
            'new_commercial_tables27_37_empty_without_historical_backfill': 11,
            'new_business_tables38_89_empty_without_historical_backfill': len(new_business_tables),
            'protected89_and_limit90_rejected_before_metadata': True,
            'native_cli89_plan_replay_and90_protected89_before_connection_passed': True,
            'additional_drop_statements21_37': 0, 'seed_payloads_executed': False,
            'invoice_payment_rows_created': 0, 'fiscal_services_invoked': False,
            'source_runtime_and_test_pins_revalidated': True, 'private_pins_sha256': pins,
            'private_profile_results': results, 'network': 'none',
            'only_new_migration_lab_schemas': True, 'full_sif_data_restore': False,
            'hosting_certified': False, 'application_allowed': False,
        }
        output = os.environ.get('PRISMA_TEST_SIF_ADDITIVE_DASHBOARD_PREFIX_EVIDENCE')
        if output:
            private_io.write(Path(output), json.dumps(evidence, indent=2) + '\n')


if __name__ == '__main__':
    unittest.main()
