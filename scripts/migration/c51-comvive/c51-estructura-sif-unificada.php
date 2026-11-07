<?php
declare(strict_types=1);
/**
 * C51 SIF-DEV unified operator interface: one file, one PREVIEW and one APPLY.
 * No custom DDL or seeds. Uses canonical MigrationRunner for original90 and hold91.
 * APPLY is unavailable until a separately reviewed APPROVED permit is present.
 * This is not an atomic 90-file transaction: MySQL DDL may commit per object.
 */
if (PHP_SAPI !== 'cli') { if (function_exists('http_response_code')) http_response_code(404); exit; }
ini_set('display_errors', '0');
umask(0077);
const C51_ONE_SCHEMA = 'sif_dev';
const C51_ONE_UUID = '3d870c36-e324-11e4-9158-002590e1d9aa';
const C51_ONE_PLAN_SHA = 'a76911700828701eb4f48d7b011a3765abda3d145c08c7a78a6c43f49cc03d0c';
const C51_ONE_SOURCE1 = '2026_10_02_000033_allow_usoc_course_change_execution.sql';
const C51_ONE_SOURCE1_SHA = '6c01df85fc7fdf755b22ebf37cbf76e1f4f2f3d4571816e456df71f792fca980';
const C51_ONE_HOLD = '2026_11_04_000001_add_historical_invoice_coexistence_hold.sql';
const C51_ONE_HOLD_SHA = 'ff53933b62e3653a448c343c985d1acd9fdb19b1e0e49020f3d20df5c427890c';
const C51_ONE_FORMAT = 'PRISMA_C51_UNIFIED_90_PLUS_1_APPROVAL_V1';
const C51_ONE_HOLD_SCOPE = 'APPROVE_CANONICAL_HISTORICAL_COEXISTENCE_HOLD_91_AFTER_EXACT_PREFIX90';
const C51_ONE_BACKUP = 'CURRENT_SIF_DEV_BACKUP_CONFIRMED_BY_OPERATOR';

$private = __DIR__;
$root = dirname($private);
$stage = $root.'/c51-review-sif-exact-v10';
$planFile = $stage.'/sif_pending_plan.json';
$reviewFile = $private.'/c51-unified-reviewed-prefix90.json';
$permitTemplate = $private.'/c51-unified-PENDING-permit.json';
$approvedFile = $private.'/c51-unified-APPROVED-permit.json';
$runMarker = $private.'/c51-unified-migration.executed';
$reportFile = $private.'/c51-unified-migration-result.php';
$report = [
    'format'=>'PRISMA_C51_UNIFIED_SIF_DEV_MIGRATION_V1',
    'utc'=>gmdate('c'),'status'=>'INIT','phase'=>'BOOT',
    'schema'=>C51_ONE_SCHEMA,'target_uuid'=>C51_ONE_UUID,
    'application_enabled'=>false,'backup_restore_proven'=>false,
    'reviewed_prefix_count'=>90,'hold_source'=>C51_ONE_HOLD,
    'staging_checked'=>false,'database_identity_verified'=>false,
    'prefix90_execution_started'=>false,'hold91_execution_started'=>false,
    'ledger_before'=>null,'ledger_after_observed'=>null,
    'prefix90_remaining'=>null,'hold91_registered'=>null,
    'partial_ddl_possible'=>false,'seeds_executed'=>false,
    'permit_file_sha256'=>null,'errors'=>[]
];
function c51oneNeed(bool $yes,string $message):void {if(!$yes)throw new RuntimeException($message);}
function c51oneHash(string $path,string $expected):void {
    c51oneNeed(is_file($path)&&!is_link($path)&&hash_equals($expected,(string)hash_file('sha256',$path)),
        'C51_UNIFIED_SOURCE_OR_FILE_SHA_CHANGED');
}
function c51oneJson(string $path,int $max=5000000):array {
    c51oneNeed(is_file($path)&&!is_link($path)&&filesize($path)<=$max,'C51_UNIFIED_PRIVATE_JSON_REQUIRED');
    $raw=file_get_contents($path);
    c51oneNeed(is_string($raw),'C51_UNIFIED_CANNOT_READ_PRIVATE_JSON');
    $decoded=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    c51oneNeed(is_array($decoded),'C51_UNIFIED_INVALID_PRIVATE_JSON');
    return $decoded;
}
function c51oneWrite(string $path,string $data):void {
    c51oneNeed(!file_exists($path)&&!is_link($path),'C51_UNIFIED_PRIVATE_OUTPUT_ALREADY_EXISTS');
    $h=@fopen($path,'x'); c51oneNeed($h!==false,'C51_UNIFIED_CANNOT_CREATE_PRIVATE_OUTPUT');
    try {c51oneNeed(fwrite($h,$data)===strlen($data)&&fflush($h),'C51_UNIFIED_PRIVATE_OUTPUT_INCOMPLETE');}
    finally {fclose($h);}
}
function c51oneWriteJson(string $path,array $value):void {
    c51oneWrite($path,json_encode($value,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
}
function c51oneReport(string $path,array $value):void {
    if(file_exists($path)||is_link($path))return;
    $body="<?php http_response_code(404); exit; ?>\n".
        json_encode($value,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    $h=@fopen($path,'x');if(!$h)return;
    try{fwrite($h,$body);fflush($h);}finally{fclose($h);}
}
function c51oneFingerprint(Throwable $e):array {
    $message=$e->getMessage();
    return ['error_code'=>preg_match('/^[A-Z][A-Z0-9_]{3,120}$/D',$message)===1
        ?$message:'C51_UNIFIED_REVIEW_REQUIRED',
        'message_fingerprint'=>substr(hash('sha256',$message),0,16),
        'class'=>get_class($e)];
}
function c51oneReviewCheck(array $review,int $remaining,int $outside=1):void {
    $binding=$review['review_binding']??null;
    $files=$review['files']??null;
    c51oneNeed(is_array($binding)&&is_array($files)&&array_is_list($files)
        &&($review['format']??null)==='PRISMA_CANONICAL_SIF_STRUCTURE_PREFIX_REVIEW_V1'
        &&($binding['target']??null)===['schema'=>C51_ONE_SCHEMA,'server_uuid'=>C51_ONE_UUID]
        &&($binding['reviewed_plan_file_sha256']??null)===C51_ONE_PLAN_SHA
        &&($binding['limit']??null)===90
        &&($review['selected_count']??null)===90
        &&($review['remaining_selected_count']??null)===$remaining
        &&($review['remaining_unselected_count']??null)===$outside
        &&($review['read_only']??null)===true
        &&($review['sql_writes_performed']??null)===false
        &&($review['application_allowed']??null)===false
        &&count($files)===90
        &&($files[0]['migration_file']??null)===C51_ONE_SOURCE1
        &&($files[0]['canonical_sha256']??null)===C51_ONE_SOURCE1_SHA
        &&($files[0]['already_registered']??null)===true
        &&($binding['selected_files'][C51_ONE_SOURCE1]??null)===C51_ONE_SOURCE1_SHA
        &&count($binding['selected_files']??[])===90
        &&($binding['canonical_files_sha256'][C51_ONE_HOLD]??null)===C51_ONE_HOLD_SHA
        &&hash_equals((string)($review['review_binding_sha256']??''),
            hash('sha256',json_encode($binding,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)))
        &&array_column($files,'migration_file')===array_keys($binding['selected_files']),
        'C51_UNIFIED_PREFIX90_REVIEW_DIVERGENT');
    if($remaining===89){
        c51oneNeed(count(array_filter(array_slice($files,1),
            static fn($f)=>is_array($f)&&($f['already_registered']??null)===false))===89,
            'C51_UNIFIED_REMAINING89_UNQUALIFIED');
    }
    if($remaining===0){
        c51oneNeed(count(array_filter($files,
            static fn($f)=>is_array($f)&&($f['already_registered']??null)===true))===90,
            'C51_UNIFIED_ALL90_NOT_REGISTERED');
    }
}
function c51oneHoldApproval(array $permit):void {
    $hold=$permit['hold91_approval']??null;
    c51oneNeed(is_array($hold)
        &&($hold['status']??null)==='APPROVED'
        &&($hold['scope']??null)===C51_ONE_HOLD_SCOPE
        &&($hold['source']??null)===C51_ONE_HOLD
        &&($hold['canonical_source_sha256']??null)===C51_ONE_HOLD_SHA
        &&($hold['target_schema']??null)===C51_ONE_SCHEMA
        &&($hold['target_uuid']??null)===C51_ONE_UUID
        &&is_string($hold['approved_by']??null)&&trim($hold['approved_by'])!==''
        &&is_string($hold['approved_at']??null)&&trim($hold['approved_at'])!==''
        &&is_string($hold['approval_reference']??null)&&trim($hold['approval_reference'])!==''
        &&($hold['current_backup_attested']??null)===C51_ONE_BACKUP
        &&($hold['writers_quiesced']??null)===true,
        'C51_UNIFIED_HOLD91_EXPLICIT_APPROVAL_REQUIRED');
}
function c51oneLedgerSummary(PDO $db):array {
    $rows=$db->query('SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration')->fetchAll(PDO::FETCH_KEY_PAIR);
    c51oneNeed(is_array($rows),'C51_UNIFIED_CANNOT_READ_LEDGER');
    return $rows;
}
function c51oneLedgerExact(array $rows,string $folder):void {
    $paths=glob($folder.'/migrations/*.sql')?:[];
    c51oneNeed(count($paths)===149&&count($rows)===149,'C51_UNIFIED_NOT149_LEDGER_ENTRIES');
    foreach($paths as $path){
        $key=basename($path);$sha=hash_file('sha256',$path);
        c51oneNeed(isset($rows[$key])&&is_string($sha)&&hash_equals($rows[$key],$sha),
            'C51_UNIFIED_LEDGER_SHA_OR_SOURCE_MISSING');
    }
}
$mode=is_file($approvedFile)?'APPLY':'PLAN';
$report['mode']=$mode;
$db=null;$lockName=null;$lockAcquired=false;
try {
    $report['phase']='VERIFY_STAGING';
    c51oneNeed(is_dir($stage)&&!is_link($stage)&&realpath($stage)!==false
        &&str_starts_with(realpath($stage),realpath($root).DIRECTORY_SEPARATOR),
        'C51_UNIFIED_STAGING_V10_REQUIRED');
    c51oneHash($planFile,C51_ONE_PLAN_SHA);
    c51oneHash($stage.'/sif/database/migrations/'.C51_ONE_SOURCE1,C51_ONE_SOURCE1_SHA);
    c51oneHash($stage.'/sif/database/migrations/'.C51_ONE_HOLD,C51_ONE_HOLD_SHA);
    $sourcePlan=c51oneJson($planFile);
    c51oneNeed(($sourcePlan['source_applied_count']??null)===58
        &&($sourcePlan['pending_migration_count']??null)===91
        &&($sourcePlan['files'][0]['migration_file']??null)===C51_ONE_SOURCE1
        &&($sourcePlan['files'][90]['migration_file']??null)===C51_ONE_HOLD,
        'C51_UNIFIED_CANONICAL_ORIGINAL91_PLAN_REQUIRED');
    require $stage.'/sif/src/autoload.php';
    $report['staging_checked']=true;
    $report['phase']='CONNECT_NONPRODUCTION_TARGET';
    $configPath=$root.'/config/sif.php';
    c51oneNeed(is_file($configPath)&&!is_link($configPath),'C51_UNIFIED_PRIVATE_CONFIG_REQUIRED');
    $config=require $configPath;
    $dsn=is_array($config)?(string)($config['db']['dsn']??''):'';
    c51oneNeed(is_array($config)&&($config['env']??null)==='development'
        &&preg_match('/(?:^|;)\s*dbname\s*=\s*sif_dev(?:;|$)/iD',$dsn)===1,
        'C51_UNIFIED_NONPRODUCTION_SIF_DEV_CONFIG_REQUIRED');
    $db=\Prisma\Sif\Database\ConnectionFactory::make($config);
    $row=$db->query('SELECT DATABASE() AS db, @@server_uuid AS uuid, VERSION() AS version')
        ->fetch(PDO::FETCH_ASSOC);
    c51oneNeed(is_array($row)&&($row['db']??null)===C51_ONE_SCHEMA
        &&strtolower((string)($row['uuid']??''))===C51_ONE_UUID
        &&($row['version']??null)==='8.0.40','C51_UNIFIED_TARGET_NOT_REVIEWED_MYSQL');
    $report['database_identity_verified']=true;
    $db->exec("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
    $db->exec("SET SESSION time_zone='+00:00'");
    $dev=\Prisma\Sif\Database\StructureDevTransitionAuthority::preview(
        C51_ONE_SCHEMA,C51_ONE_UUID,90,C51_ONE_PLAN_SHA);
    $dbDir=$stage.'/sif/database';
    $previewRunner=new \Prisma\Sif\Database\MigrationRunner($dbDir,$dev);
    if($mode==='PLAN'){
        $report['phase']='READONLY_GLOBAL_PREFIX90_PLAN';
        c51oneNeed(!file_exists($reviewFile)&&!file_exists($permitTemplate),
            'C51_UNIFIED_EXISTING_PRIVATE_REVIEW_REQUIRES_OPERATOR_ACTION');
        $review=$previewRunner->planStructurePrefix($db,$planFile,C51_ONE_PLAN_SHA,
            C51_ONE_SCHEMA,C51_ONE_UUID,90);
        c51oneReviewCheck($review,89);
        $permit=[
            'format'=>C51_ONE_FORMAT,
            'review_file_sha256'=>hash('sha256',json_encode($review,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n"),
            'prefix90_permit'=>$dev->proposal($review),
            'hold91_approval'=>[
                'status'=>'PENDING_EXPLICIT_APPROVAL','scope'=>C51_ONE_HOLD_SCOPE,
                'source'=>C51_ONE_HOLD,'canonical_source_sha256'=>C51_ONE_HOLD_SHA,
                'target_schema'=>C51_ONE_SCHEMA,'target_uuid'=>C51_ONE_UUID,
                'approved_by'=>'','approved_at'=>'','approval_reference'=>'',
                'current_backup_attested'=>'','writers_quiesced'=>false
            ]
        ];
        c51oneWriteJson($reviewFile,$review);
        c51oneWriteJson($permitTemplate,$permit);
        $report['status']='GLOBAL_PLAN_READY_REQUIRES_EXPLICIT_SCOPED_APPROVAL';
        $report['phase']='COMPLETE_READONLY';
        $report['ledger_before']=count(c51oneLedgerSummary($db));
        $report['prefix90_remaining']=89;
        $report['permit_file_sha256']=hash_file('sha256',$permitTemplate);
        $report['plan_file_sha256']=hash_file('sha256',$reviewFile);
    } else {
        $report['phase']='VERIFY_REVIEW_AND_APPROVAL';
        c51oneNeed(!file_exists($runMarker)&&!file_exists($reportFile),
            'C51_UNIFIED_ALREADY_ATTEMPTED_DO_NOT_REPEAT');
        $review=c51oneJson($reviewFile);
        c51oneReviewCheck($review,89);
        $permit=c51oneJson($approvedFile);
        c51oneNeed(($permit['format']??null)===C51_ONE_FORMAT
            &&($permit['review_file_sha256']??null)===(string)hash_file('sha256',$reviewFile)
            &&is_array($permit['prefix90_permit']??null),
            'C51_UNIFIED_APPROVED_PERMIT_MUST_BIND_EXACT_REVIEW_BYTES');
        c51oneHoldApproval($permit);
        $report['permit_file_sha256']=hash_file('sha256',$approvedFile);
        $approvedAuthority=\Prisma\Sif\Database\StructureDevTransitionAuthority::approved(
            $permit['prefix90_permit'],$review,C51_ONE_SCHEMA,C51_ONE_UUID,90,C51_ONE_PLAN_SHA);
        $executor=new \Prisma\Sif\Database\MigrationRunner($dbDir,$approvedAuthority);
        // Keep one schema advisory lock across both canonical calls, preventing
        // another participating migration from interleaving between 90 and 91.
        $lockName='sif:schema-migrate:'.substr(hash('sha256',C51_ONE_SCHEMA),0,32);
        $stmt=$db->prepare('SELECT GET_LOCK(?,0)');
        c51oneNeed($stmt instanceof PDOStatement&&$stmt->execute([$lockName])===true
            &&(int)$stmt->fetchColumn()===1,'C51_UNIFIED_MIGRATION_LOCK_NOT_AVAILABLE');
        $lockAcquired=true;
        $report['phase']='REVERIFY_FRESH_CANONICAL_PREFIX90';
        $fresh=$previewRunner->planStructurePrefix($db,$planFile,C51_ONE_PLAN_SHA,
            C51_ONE_SCHEMA,C51_ONE_UUID,90);
        c51oneReviewCheck($fresh,89);
        c51oneNeed($fresh===$review,'C51_UNIFIED_REVIEW_CHANGED_REQUIRES_FRESH_APPROVAL');
        $rows=c51oneLedgerSummary($db);
        c51oneNeed(count($rows)===59 &&($rows[C51_ONE_SOURCE1]??null)===C51_ONE_SOURCE1_SHA,
            'C51_UNIFIED_EXPECTED_59_LEDGER_PRECONDITION_CHANGED');
        $report['ledger_before']=59;
        c51oneNeed(!file_exists($runMarker),'C51_UNIFIED_ALREADY_ATTEMPTED');
        $marker=@fopen($runMarker,'x'); c51oneNeed($marker!==false,'C51_UNIFIED_CANNOT_ARM_SINGLE_APPLY');
        fclose($marker);
        $report['phase']='APPLY_CANONICAL_PREFIX90';
        $report['prefix90_execution_started']=true;
        $report['partial_ddl_possible']=true;
        $r90=$executor->migrateStructurePrefix($db,$planFile,C51_ONE_PLAN_SHA,
            C51_ONE_SCHEMA,C51_ONE_UUID,90,$review,
            \Prisma\Sif\Database\StructureDevTransitionAuthority::CONFIRMATION,true);
        c51oneNeed(($r90['remaining_selected_count']??null)===0,
            'C51_UNIFIED_PREFIX90_NOT_COMPLETE');
        $after90=$previewRunner->planStructurePrefix($db,$planFile,C51_ONE_PLAN_SHA,
            C51_ONE_SCHEMA,C51_ONE_UUID,90);
        c51oneReviewCheck($after90,0);
        c51oneNeed(count(c51oneLedgerSummary($db))===148,
            'C51_UNIFIED_PREFIX90_LEDGER_NOT148');
        $report['prefix90_remaining']=0;
        $report['phase']='REVIEW_CANONICAL_HOLD91';
        $holdRunner=new \Prisma\Sif\Database\MigrationRunner($dbDir);
        $holdReview=$holdRunner->planHistoricalCoexistenceHoldMigration($db,C51_ONE_SCHEMA,C51_ONE_UUID);
        c51oneNeed(($holdReview['already_registered']??null)===false
            &&($holdReview['canonical_migration_count']??null)===149
            &&($holdReview['selected_count']??null)===1,
            'C51_UNIFIED_HOLD91_REQUIRES_SEPARATE_REVIEW');
        $report['phase']='APPLY_CANONICAL_HOLD91';
        $report['hold91_execution_started']=true;
        $holdRunner->migrateHistoricalCoexistenceHoldMigration($db,C51_ONE_SCHEMA,C51_ONE_UUID,
            $holdReview,'APPLY_REVIEWED_CANONICAL_HISTORICAL_COEXISTENCE_HOLD_SCHEMA',true);
        $report['phase']='FINAL_INDEPENDENT_POSTFLIGHT';
        $fully=$previewRunner->planStructurePrefix($db,$planFile,C51_ONE_PLAN_SHA,
            C51_ONE_SCHEMA,C51_ONE_UUID,90);
        c51oneReviewCheck($fully,0,0);
        $holdDone=$holdRunner->planHistoricalCoexistenceHoldMigration($db,C51_ONE_SCHEMA,C51_ONE_UUID);
        c51oneNeed(($holdDone['already_registered']??null)===true
            &&($holdDone['remaining_fragments']??null)===0,
            'C51_UNIFIED_HOLD91_PHYSICAL_POSTFLIGHT_INCOMPLETE');
        $all=c51oneLedgerSummary($db);
        c51oneLedgerExact($all,$dbDir);
        $report['ledger_after_observed']=149;
        $report['prefix90_remaining']=0;
        $report['hold91_registered']=true;
        $report['status']='COMPLETE_149_149_PHYSICAL_POSTFLIGHT_VERIFIED';
        $report['phase']='COMPLETE';
        $report['partial_ddl_possible']=false;
    }
} catch(Throwable $e){
    $report['status']='BLOCKED_OR_PARTIALLY_APPLIED_REVIEW_REQUIRED';
    $report['errors'][]=c51oneFingerprint($e);
    if($db instanceof PDO && $report['database_identity_verified']){
        try{
            $rows=c51oneLedgerSummary($db);
            $report['ledger_after_observed']=count($rows);
            $report['applied_migrations_after_error']=array_keys($rows);
        }catch(Throwable $ignore){}
    }
} finally {
    if($lockAcquired && $db instanceof PDO && $lockName!==null){
        try{$release=$db->prepare('SELECT RELEASE_LOCK(?)');$release->execute([$lockName]);}
        catch(Throwable $ignore){}
    }
    if($mode==='APPLY') c51oneReport($reportFile,$report);
    else c51oneReport($private.'/c51-unified-plan-result.php',$report);
}
