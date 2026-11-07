<?php
declare(strict_types=1);
/**
 * C51 DEV / preparació estructural sense TRIGGER. No equival a MigrationRunner.
 * Sense seeds, DML, emissió fiscal, hold UC011 ni cap escrit al ledger.
 * Ús exclusiu CLI privat; amb cap argument fa PLAN i no escriu res.
 */
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\SifBaselineCheckContractManifest;

const C51_STAGING_SERVER = '3d870c36-e324-11e4-9158-002590e1d9aa';
const C51_STAGING_PROFILE = 'e6d5d88bfcd755f2b673a4020c4f80a1db27bee4f09a5f7bf5ab5eaeee5d6302';
const C51_STAGING_CONFIRM = 'APPLY_C51_TRIGGERLESS_SCHEMA_ONLY_WITHOUT_LEDGER';

function c51require(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException('C51_SCHEMA_REVIEW: '.$message);
}
function c51rows(PDO $db, string $sql, array $args=[]): array {
    $st=$db->prepare($sql);
    c51require($st!==false && $st->execute($args),'READ_FAILED');
    return $st->fetchAll(PDO::FETCH_ASSOC);
}
function c51count(PDO $db, string $sql): int {
    $st=$db->query($sql);
    c51require($st!==false,'COUNT_UNAVAILABLE');
    $raw=$st->fetchColumn();
    c51require(is_numeric($raw),'COUNT_UNQUALIFIED');
    $value=(int)$raw;
    c51require($value>=0,'COUNT_INVALID');
    return $value;
}
function c51file(string $path, ?string $sha=null): array {
    c51require(is_file($path)&&!is_link($path),'SOURCE_MISSING');
    $raw=file_get_contents($path);
    c51require(is_string($raw)&&($sha===null||hash_equals($sha,hash('sha256',$raw))),'SOURCE_SHA_DRIFT');
    $doc=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    c51require(is_array($doc),'SOURCE_JSON_INVALID');
    return $doc;
}
function c51sources(PDO $db): array {
    $root=dirname(__DIR__,2);
    $profile=c51file($root.'/scripts/migration/4bd-2026-10-29/current_source_profile_c51.json',C51_STAGING_PROFILE);
    c51require(($profile['profile']??'')==='current91-c51','PROFILE_CHANGED');
    $pins=array_filter($profile['baseline_code_inputs']??[],static fn($k)=>str_starts_with($k,'sif/database/migrations/'),ARRAY_FILTER_USE_KEY);
    c51require(count($pins)===149,'NOT_149_CANONICAL_SOURCES');
    foreach ($pins as $file=>$sha) {
        c51require(preg_match('~^sif/database/migrations/[A-Za-z0-9_]+\.sql$~D',$file)===1
            &&is_file($root.'/'.$file)&&!is_link($root.'/'.$file)
            &&hash_equals((string)$sha,(string)hash_file('sha256',$root.'/'.$file)),'SOURCE_CHANGED: '.$file);
    }
    $gap=c51file($root.'/scripts/migration/4bd-2026-10-29/sif_dev/migration_ledger_gap_2026_10_28.json',
        '3e11ee500b450e7f5b63259f9049dcc7807baab826b63dd611d1165fb81d7ef6');
    c51require(count($gap['applied_ledger_filenames']??[])===58,'BASELINE58_DRIFT');
    $expected=array_fill_keys($gap['applied_ledger_filenames'],true);
    $expected['2026_10_02_000033_allow_usoc_course_change_execution.sql']=true;
    $ledger=c51rows($db,'SELECT MIGRATION_FILE,SHA256 FROM sif_dev.sif_schema_migration ORDER BY MIGRATION_FILE');
    c51require(count($ledger)===59,'LEDGER59_CHANGED');
    foreach($ledger as $row) {
        $name=(string)$row['MIGRATION_FILE'];
        c51require(isset($expected[$name]) && isset($pins['sif/database/migrations/'.$name])
            && hash_equals($pins['sif/database/migrations/'.$name],(string)$row['SHA256']),
            'LEDGER_NAME_OR_SHA_CHANGED: '.$name);
        unset($expected[$name]);
    }
    c51require($expected===[],'LEDGER_BASELINE_MISSING');
    return ['profile_sha256'=>C51_STAGING_PROFILE,'ledger_sha256'=>hash('sha256',json_encode($ledger,JSON_THROW_ON_ERROR)),
        'registered'=>59,'canonical_files'=>149];
}
function c51identity(PDO $db): array {
    $rows=c51rows($db,"SELECT DATABASE() AS db,@@server_uuid AS uuid,VERSION() AS version,
        @@SESSION.foreign_key_checks AS fk,@@SESSION.unique_checks AS uq,
        @@SESSION.autocommit AS ac,@@SESSION.sql_mode AS modes");
    c51require(count($rows)===1,'IDENTITY_UNAVAILABLE');
    $r=$rows[0];
    c51require($r['db']==='sif_dev'&&strcasecmp((string)$r['uuid'],C51_STAGING_SERVER)===0,'WRONG_TARGET');
    c51require($r['version']==='8.0.40'&&(int)$r['fk']===1&&(int)$r['uq']===1&&(int)$r['ac']===1,'MYSQL_SESSION_UNQUALIFIED');
    $m=explode(',',(string)$r['modes']);
    c51require(in_array('NO_ENGINE_SUBSTITUTION',$m,true)
        &&(in_array('STRICT_TRANS_TABLES',$m,true)||in_array('STRICT_ALL_TABLES',$m,true)),'STRICT_MODE_REQUIRED');
    return ['schema'=>'sif_dev','uuid'=>strtolower(C51_STAGING_SERVER),'version'=>'8.0.40'];
}
function c51dashboard(): array {
    // Expressions i clàusules nadiues de SifUnregisteredDashboardSchemaGuard.
    return [
      ['sif_panel_notification','chk_sif_panel_notification_severity',"SEVERITY IN ('INFO','LOW','MEDIUM','HIGH','CRITICAL')","(`SEVERITY` in (_utf8mb4'INFO',_utf8mb4'LOW',_utf8mb4'MEDIUM',_utf8mb4'HIGH',_utf8mb4'CRITICAL'))"],
      ['sif_panel_notification','chk_sif_panel_notification_status',"STATUS IN ('ACTIVE','RESOLVED','WITHDRAWN')","(`STATUS` in (_utf8mb4'ACTIVE',_utf8mb4'RESOLVED',_utf8mb4'WITHDRAWN'))"],
      ['sif_panel_notification_target','chk_sif_panel_target_channel',"CHANNEL IN ('SIF_PANEL','INTRANET')","(`CHANNEL` in (_utf8mb4'SIF_PANEL',_utf8mb4'INTRANET'))"],
      ['sif_panel_notification_target','chk_sif_panel_target_type',"TARGET_TYPE IN ('USER','ROLE','ALL')","(`TARGET_TYPE` in (_utf8mb4'USER',_utf8mb4'ROLE',_utf8mb4'ALL'))"],
      ['sif_panel_notification_target','chk_sif_panel_target_all',"TARGET_TYPE <> 'ALL' OR TARGET_KEY = '*'","((`TARGET_TYPE` <> _utf8mb4'ALL') or (`TARGET_KEY` = _utf8mb4'*'))"],
      ['sif_panel_notification_user_state','chk_sif_panel_user_state_channel',"CHANNEL IN ('SIF_PANEL','INTRANET')","(`CHANNEL` in (_utf8mb4'SIF_PANEL',_utf8mb4'INTRANET'))"],
      ['sif_dashboard_alert_rule','chk_sif_dashboard_alert_operator',"COMPARISON_OPERATOR IN ('>','>=','<','<=','=','!=')","(`COMPARISON_OPERATOR` in (_utf8mb4'>',_utf8mb4'>=',_utf8mb4'<',_utf8mb4'<=',_utf8mb4'=',_utf8mb4'!='))"],
      ['sif_dashboard_alert_rule','chk_sif_dashboard_alert_severity',"SEVERITY IN ('INFO','LOW','MEDIUM','HIGH','CRITICAL')","(`SEVERITY` in (_utf8mb4'INFO',_utf8mb4'LOW',_utf8mb4'MEDIUM',_utf8mb4'HIGH',_utf8mb4'CRITICAL'))"]
    ];
}
function c51check(PDO $db,string $table,string $name,string $predicate,string $native): ?array {
    c51require((bool)preg_match('/^[a-z0-9_]{1,64}$/D',$table)&&(bool)preg_match('/^[a-z0-9_]{1,64}$/D',$name),'INVALID_IDENTIFIER');
    $t=c51rows($db,"SELECT TABLE_TYPE,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA='sif_dev' AND TABLE_NAME=?",[$table]);
    c51require($t===[['TABLE_TYPE'=>'BASE TABLE','ENGINE'=>'InnoDB']],'TABLE_NOT_QUALIFIED: '.$table);
    $found=c51rows($db,"SELECT tc.TABLE_NAME,tc.CONSTRAINT_TYPE,tc.ENFORCED,cc.CHECK_CLAUSE
      FROM information_schema.TABLE_CONSTRAINTS tc LEFT JOIN information_schema.CHECK_CONSTRAINTS cc
      ON cc.CONSTRAINT_SCHEMA=tc.CONSTRAINT_SCHEMA AND cc.CONSTRAINT_NAME=tc.CONSTRAINT_NAME
      WHERE tc.CONSTRAINT_SCHEMA='sif_dev' AND tc.CONSTRAINT_NAME=?",[$name]);
    if($found!==[]) {
        c51require(count($found)===1&&$found[0]['TABLE_NAME']===$table
          &&$found[0]['CONSTRAINT_TYPE']==='CHECK'&&$found[0]['ENFORCED']==='YES'
          &&str_replace("\\'","'",(string)$found[0]['CHECK_CLAUSE'])===str_replace("\\'","'",$native),
          'CHECK_COLLISION_OR_DIFFERENT_CLAUSE: '.$name);
        return null;
    }
    c51require(!str_contains($predicate,';')&&!preg_match('/\b(TRIGGER|INSERT|UPDATE|DELETE|DROP|ALTER|GRANT|CALL)\b/i',$predicate),'CHECK_PREDICATE_UNSAFE');
    c51require(c51count($db,"SELECT COUNT(*) FROM `sif_dev`.`$table` WHERE NOT ($predicate)")===0,'EXISTING_DATA_VIOLATES_CHECK: '.$name);
    return ['table'=>$table,'name'=>$name,'sql'=>"ALTER TABLE `sif_dev`.`$table` ADD CONSTRAINT `$name` CHECK ($predicate)"];
}
function c51capacity(PDO $db,string $table,string $column,int $width,int $from,bool $nullable): ?array {
    $rows=c51rows($db,"SELECT DATA_TYPE,CHARACTER_MAXIMUM_LENGTH,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,
      CHARACTER_SET_NAME,COLLATION_NAME,COLUMN_COMMENT FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA='sif_dev' AND TABLE_NAME=? AND COLUMN_NAME=?",[$table,$column]);
    c51require(count($rows)===1,'WIDTH_COLUMN_MISSING');
    $r=$rows[0];$current=(int)$r['CHARACTER_MAXIMUM_LENGTH'];
    c51require($r['DATA_TYPE']==='varchar'&&$r['CHARACTER_SET_NAME']==='utf8mb4'
      &&$r['COLLATION_NAME']==='utf8mb4_unicode_ci'&&$r['EXTRA']===''&&$r['COLUMN_COMMENT']===''
      &&$r['COLUMN_DEFAULT']===null&&$r['IS_NULLABLE']===($nullable?'YES':'NO'),'WIDTH_LAYOUT_DIFFERS: '.$table.'.'.$column);
    if($current>=$width)return null;
    c51require($current===$from,'WIDTH_PREDECESSOR_DIFFERS');
    $tail=$nullable?'NULL DEFAULT NULL':'NOT NULL';
    return ['table'=>$table,'name'=>$column,'sql'=>"ALTER TABLE `sif_dev`.`$table` MODIFY COLUMN `$column` VARCHAR($width) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci $tail"];
}
function c51plan(PDO $db): array {
    $id=c51identity($db);$source=c51sources($db);
    $m=SifBaselineCheckContractManifest::load(); // C51: 53 CHECK, 147 hashes verificats.
    $pending=[];
    foreach($m['checks'] as $c) {
        $a=c51check($db,$c['table'],$c['name'],$c['predicate_sql'],$c['native_check_clause']);
        if($a!==null)$pending[]=$a;
    }
    $dashboardSource=dirname(__DIR__).'/database/migrations/2026_10_29_000001_reconcile_existing_dashboard_checks.sql';
    c51require(hash_equals('ef299382e3e851b58a48955726733a5b238a6bb10732db070afa060c075ac97d',
         (string)hash_file('sha256',$dashboardSource)),'DASHBOARD_SOURCE_CHANGED');
    foreach(c51dashboard() as [$table,$name,$pred,$native]) {
        $a=c51check($db,$table,$name,$pred,$native);
        if($a!==null)$pending[]=$a;
    }
    $actions=[];
    foreach([
        ['uc090_postpayment_reviewer_grant','ACTION_CODE',64,40,false],
        ['commercial_operation_party','NIF_CIF',30,20,true]
    ] as [$table,$column,$to,$from,$nullable]) {
        $a=c51capacity($db,$table,$column,$to,$from,$nullable);
        if($a!==null)$actions[]=$a;
    }
    $groups=[];
    foreach($pending as $a) {
        $prefix='ALTER TABLE `sif_dev`.`'.$a['table'].'` ';
        c51require(str_starts_with($a['sql'],$prefix),'CHECK_PREFIX_MISMATCH');
        $groups[$a['table']][]=substr($a['sql'],strlen($prefix));
    }
    ksort($groups,SORT_STRING);
    foreach($groups as $table=>$clauses) {
        $actions[]=['table'=>$table,'name'=>'CHECK_GROUP',
           'sql'=>'ALTER TABLE `sif_dev`.`'.$table.'` '.implode(', ', $clauses)];
    }
    $binding=['target'=>$id,'sources'=>$source,'actions'=>$actions,'checks_expected'=>61,'ledger_writes'=>false,'trigger_ddl'=>false];
    return ['format'=>'C51_TRIGGERLESS_SCHEMA_STAGE_PLAN_V1','status'=>'READY_FOR_REVIEW',
      'sha256'=>hash('sha256',json_encode($binding,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),
      'binding'=>$binding,'actions_pending'=>count($actions),'canonical_migrations_complete'=>false,
      'ready_for_uc011'=>false,'unresolved'=>['UC010_IMMUTABILITY','UC011_FISCAL_SEQUENCE_HOLD']];
}
function c51apply(PDO $db,string $expected,string $confirm,bool $writers): array {
    c51require($confirm===C51_STAGING_CONFIRM&&$writers,'REVIEW_AND_WRITERS_QUIESCED_REQUIRED');
    c51require(preg_match('/^[a-f0-9]{64}$/D',$expected)===1,'EXPECTED_PLAN_SHA_REQUIRED');
    // Reuse MigrationRunner's advisory lock; never compete with canonical DDL.
    $lock='sif:schema-migrate:'.substr(hash('sha256','sif_dev'),0,32);
    $got=c51count($db,"SELECT GET_LOCK('".$lock."',0)");
    c51require($got===1,'MIGRATION_LOCK_BUSY');
    $done=[];
    try {
        $plan=c51plan($db);
        c51require(hash_equals($expected,$plan['sha256']),'PHYSICAL_PLAN_CHANGED');
        foreach($plan['binding']['actions'] as $a) {
            $sql=$a['sql'];
            c51require(str_starts_with($sql,'ALTER TABLE `sif_dev`.`')
                &&preg_match('/\b(TRIGGER|INSERT|UPDATE|DELETE|DROP|GRANT|CALL)\b/i',$sql)!==1
                &&!str_contains($sql,';'),'DDL_NOT_ALLOWED');
            $db->exec($sql); // Cada DDL confirma implícitament: no inventar rollback.
            $done[]=$a['table'].'.'.$a['name'];
        }
        $after=c51plan($db);
        c51require($after['actions_pending']===0,'POSTFLIGHT_INCOMPLETE');
        return ['format'=>'C51_TRIGGERLESS_SCHEMA_STAGE_RESULT_V1','status'=>'SCHEMA_ONLY_STAGED',
          'applied'=>$done,'ledger_writes'=>0,'trigger_ddl_executed'=>0,'business_dml_executed'=>0,
          'canonical_migrations_complete'=>false,'ready_for_uc011'=>false];
    } catch(Throwable $e) {
        throw new RuntimeException('PARTIAL_DDL_COUNT='.count($done).' '.$e->getMessage(),0,$e);
    } finally {
        $db->query("SELECT RELEASE_LOCK('".$lock."')");
    }
}
try {
    c51require(PHP_SAPI==='cli','CLI_ONLY_NOT_A_PUBLIC_ENDPOINT');
    $config=require dirname(__DIR__).'/config/sif.php';
    c51require(($config['env']??null)==='development','SIF_ENV_MUST_BE_DEVELOPMENT');
    $db=ConnectionFactory::make($config);
    $db->exec("SET SESSION time_zone = '+00:00'");
    $mode=getenv('C51_TRIGGERLESS_MODE')?:($argv[1]??'plan');
    $result=$mode==='plan'?c51plan($db):($mode==='apply'
      ?c51apply($db,(string)(getenv('C51_TRIGGERLESS_PLAN_SHA256')?:($argv[2]??'')),
        (string)(getenv('C51_TRIGGERLESS_CONFIRM')?:($argv[3]??'')),
        getenv('C51_TRIGGERLESS_WRITERS_QUIESCED')==='YES')
      :throw new RuntimeException('MODE_MUST_BE_PLAN_OR_APPLY'));
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
} catch(Throwable $e) {
    fwrite(STDERR,json_encode(['format'=>'C51_TRIGGERLESS_SCHEMA_STAGE_ERROR_V1',
      'status'=>'STOPPED_REVIEW_REQUIRED','reason'=>$e->getMessage(),
      'ddl_may_have_committed'=>true,'canonical_ledger_written'=>false],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n");
    exit(2);
}
