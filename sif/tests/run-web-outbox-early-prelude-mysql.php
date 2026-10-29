<?php
declare(strict_types=1);

// Only new migration_lab_* schemas, synthetic rows and four canonical files.
// No DROP/TRUNCATE, seed payload, historical import or manual ledger record.
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Database\{MigrationRunner,StructureMigrationPlan,Uc010MigrationReadinessInspector,WebInvoiceRelationOutboxMigrationGuard};

$socket=getenv('PRISMA_OUTBOX_EARLY_MYSQL_SOCKET');
if(!is_string($socket)||$socket===''){fwrite(STDERR,"SKIP: isolated MySQL socket required\n");exit(77);}
$expected=getenv('PRISMA_OUTBOX_EARLY_SERVER_UUID');
if(!is_string($expected)||preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$expected)!==1)throw new RuntimeException('Explicit lab server UUID required');
$dsn='mysql:unix_socket='.$socket.';charset=utf8mb4';
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$user=getenv('PRISMA_OUTBOX_EARLY_MYSQL_USER')?:'root';
$password=getenv('PRISMA_OUTBOX_EARLY_MYSQL_PASSWORD')?:'';
$admin=new PDO($dsn,$user,$password,$options);
$version=$admin->query('SELECT VERSION()')->fetchColumn();
if($version!=='8.0.40'||$admin->query('SELECT @@server_uuid')->fetchColumn()!==$expected)throw new RuntimeException('Wrong isolated lab identity');

const OUTBOX_STATIC=WebInvoiceRelationOutboxMigrationGuard::STATIC_PRELUDE;
const OUTBOX_DYNAMIC=WebInvoiceRelationOutboxMigrationGuard::MIGRATION;
const OUTBOX_OLD=WebInvoiceRelationOutboxMigrationGuard::HISTORICAL;
const OUTBOX_SEED_LEDGER='2026_10_08_000008_add_seed_migration_ledger.sql';
const OUTBOX_UUID='aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';

final class EarlyOutboxReadOnlyPdo extends PDO
{
    public int $reads=0;
    public int $writeAttempts=0;
    private function read(string $sql):void
    {
        if(preg_match('/^SELECT\b/',ltrim($sql))!==1){++$this->writeAttempts;throw new LogicException('Guard attempted non-SELECT');}
        ++$this->reads;
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{$this->read($query);return parent::prepare($query,$options);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$this->read($query);return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args);}
    public function exec(string $statement):int|false{++$this->writeAttempts;throw new LogicException('Guard must not exec');}
}

$database=dirname(__DIR__).'/database';
$sources=[];
foreach([OUTBOX_SEED_LEDGER,OUTBOX_STATIC,OUTBOX_DYNAMIC,OUTBOX_OLD]as$name)$sources[$name]=(string)file_get_contents($database.'/migrations/'.$name);
$hashes=array_map(static fn(string $sql):string=>hash('sha256',$sql),$sources);
// Keep fixture SQL independent from mutable source edits and pin its provenance.
$expectedHashes=[
    OUTBOX_SEED_LEDGER=>'ca8ff02e16e3660e368be8ef61c14b456aed4db5a93db18e7ba91c107165f5c6',
    OUTBOX_STATIC=>'671c4198def551559ed5dc1efc96020ee4fe995a0689230cee524fa332bdacaf',
    OUTBOX_DYNAMIC=>'75ee89b2ccf9922dcd5f4aef95278deb448e5200c2efd4a506ec948c8e95060d',
    OUTBOX_OLD=>'69de262736a672fb95456355d29c20b7d51aaf96246bdc71c03dc759d9ccec15',
];
if($hashes!==$expectedHashes)throw new RuntimeException('Canonical fixture SQL source changed');
$temporary=sys_get_temp_dir().'/migration-lab-outbox-early-'.bin2hex(random_bytes(6));
mkdir($temporary.'/complete/migrations',0700,true);mkdir($temporary.'/seed-only/migrations',0700,true);
mkdir($temporary.'/historical/migrations',0700,true);mkdir($temporary.'/preludes/migrations',0700,true);
foreach($sources as$name=>$sql)file_put_contents($temporary.'/complete/migrations/'.$name,$sql);
file_put_contents($temporary.'/seed-only/migrations/'.OUTBOX_SEED_LEDGER,$sources[OUTBOX_SEED_LEDGER]);
foreach([OUTBOX_SEED_LEDGER,OUTBOX_OLD]as$name)file_put_contents($temporary.'/historical/migrations/'.$name,$sources[$name]);
foreach([OUTBOX_SEED_LEDGER,OUTBOX_STATIC,OUTBOX_DYNAMIC]as$name)file_put_contents($temporary.'/preludes/migrations/'.$name,$sources[$name]);
$runner=new MigrationRunner($temporary.'/complete');$seedOnly=new MigrationRunner($temporary.'/seed-only');
$historicalRunner=new MigrationRunner($temporary.'/historical');$preludesRunner=new MigrationRunner($temporary.'/preludes');
$prefix='migration_lab_outboxearly_'.bin2hex(random_bytes(4));
$results=[];$checks=0;
function earlyCheck(bool $condition,string $label):void
{
    global $checks;
    if(!$condition)throw new RuntimeException('FAIL '.$label);
    ++$checks;
}
function earlyRows(PDO $db):array
{
    $tables=$db->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_COLUMN);
    $result=[];
    foreach(['factura','web_invoice_relation_outbox','web_invoice_relation_projection_event']as$table){
        if(in_array($table,$tables,true))$result[$table]=$db->query('SELECT * FROM '.$table)->fetchAll(PDO::FETCH_ASSOC);
    }
    return $result;
}
function earlyLedger(PDO $db):array
{
    return $db->query('SELECT MIGRATION_FILE,SHA256,APPLIED_AT FROM sif_schema_migration ORDER BY MIGRATION_FILE')->fetchAll(PDO::FETCH_ASSOC);
}
function earlyPlan(array $hashes,array $pending,int $applied):array
{
    $files=[];
    foreach($pending as$i=>$name)$files[]=[
        'step'=>$i+1,'migration_file'=>$name,'canonical_path'=>'sif/database/migrations/'.$name,'sha256'=>$hashes[$name],
        'existing_create_names'=>[],'already_present_added_columns'=>[],'missing_alter_targets'=>[],
        'data_write_targets'=>[],'foreign_key_collation_issues'=>[],'requires_review'=>false,'prohibited_in_current_task'=>false,
    ];
    // Synthetic reviewed-plan fixture; not a claim about the real 88-file plan.
    return ['release'=>'4bd-2026-10-29','canonical_runner'=>'sif/src/Database/MigrationRunner.php',
        'required_db'=>'sif_dev','application_allowed'=>false,'canonical_files_sha_verified'=>true,
        'source_sif_sha256'=>str_repeat('a',64),'source_applied_count'=>$applied,'pending_migration_count'=>count($pending),
        'files'=>$files,'preexisting_schema_and_destructive_migration_reviews'=>[],'prohibited_in_current_task'=>[]];
}
function earlyCreateChildren(PDO $db,string $shape):void
{
    global $sources;
    if($shape==='none')return;
    if($shape==='bad-queue'){
        $db->exec('CREATE TABLE web_invoice_relation_outbox(UUID_FACTURA CHAR(36) NOT NULL PRIMARY KEY) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $db->prepare('INSERT INTO web_invoice_relation_outbox VALUES(?)')->execute([OUTBOX_UUID]);
        return;
    }
    $sql=$sources[OUTBOX_STATIC];
    if(str_starts_with($shape,'ascii'))$sql=str_replace('UUID_FACTURA CHAR(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci','UUID_FACTURA CHAR(36) CHARACTER SET ascii COLLATE ascii_bin',$sql);
    if(str_starts_with($shape,'0900'))$sql=str_replace('UUID_FACTURA CHAR(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci','UUID_FACTURA CHAR(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci',$sql);
    if(str_ends_with($shape,'-partial')){
        $start=strpos($sql,'CREATE TABLE');$end=strpos($sql,';',$start);
        if($start===false||$end===false)throw new LogicException('Missing canonical fixture CREATE');
        $sql=substr($sql,$start,$end-$start+1);
    }
    $db->exec($sql);
    $db->prepare("INSERT INTO web_invoice_relation_outbox(UUID_FACTURA,STATUS,ATTEMPTS,LAST_CODE)VALUES(?,'RETRY',3,'SYNTHETIC_PRESERVE')")->execute([OUTBOX_UUID]);
    if(!str_ends_with($shape,'-partial'))$db->prepare("INSERT INTO web_invoice_relation_projection_event(UUID_FACTURA,LEASE_TOKEN,ATTEMPT,RESULT_STATUS,RESULT_CODE)VALUES(?,REPEAT('a',32),3,'RETRY','SYNTHETIC_PRESERVE')")->execute([OUTBOX_UUID]);
}
function earlyCase(string $label,string $collation,string $shape,?string $expectedError=null,string $engine='InnoDB',bool $parent=true,bool $historicalOnly=false,bool $preludesAlreadyRecorded=false):void
{
    global $admin,$dsn,$user,$password,$options,$prefix,$results,$runner,$seedOnly,$historicalRunner,$preludesRunner,$expected,$hashes;
    $selectedRunner=$historicalOnly?$historicalRunner:$runner;
    $schema=$prefix.'_'.str_pad((string)count($results),2,'0',STR_PAD_LEFT);
    if(preg_match('/^migration_lab_[a-z0-9_]{1,50}$/D',$schema)!==1)throw new LogicException('Unsafe lab name');
    $admin->exec('CREATE DATABASE `'.$schema.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $db=new PDO($dsn.';dbname='.$schema,$user,$password,$options);
    earlyCheck($db->query('SELECT DATABASE()')->fetchColumn()===$schema,'explicit new schema');
    if($parent){
        $charset=$collation==='ascii_bin'?'ascii':'utf8mb4';
        $db->exec('CREATE TABLE factura(UUID_FACTURA CHAR(36) CHARACTER SET '.$charset.' COLLATE '.$collation.' NOT NULL UNIQUE) ENGINE='.$engine);
        $db->prepare('INSERT INTO factura VALUES(?)')->execute([OUTBOX_UUID]);
    }
    earlyCreateChildren($db,$shape);
    // The canonical runner creates/records the sole seed-ledger migration.
    // No fixture SQL writes a migration ledger or creates a fake applied hash.
    $seedOnly->migrate($db);
    if($preludesAlreadyRecorded){
        $preludesRunner->migrate($db);
        if($shape==='drift-after-preludes')$db->exec("ALTER TABLE web_invoice_relation_outbox MODIFY COLUMN STATUS VARCHAR(23) NOT NULL DEFAULT 'PENDING'");
    }
    $beforeRows=earlyRows($db);$beforeLedger=earlyLedger($db);
    $pending=array_values(array_diff(array_map('basename',$selectedRunner->files()),array_column($beforeLedger,'MIGRATION_FILE')));
    $next=$pending[0];
    $readonly=new EarlyOutboxReadOnlyPdo($dsn.';dbname='.$schema,$user,$password,$options);
    $directError=null;
    try{(new WebInvoiceRelationOutboxMigrationGuard())->assertBefore($readonly,$next);}
    catch(RuntimeException $error){$directError=$error->getMessage();}
    earlyCheck($readonly->writeAttempts===0,'direct guard SELECT-only');
    $readiness=(new Uc010MigrationReadinessInspector())->inspect($readonly,$selectedRunner->files(),$schema,$expected);
    $runtimeChecks=$selectedRunner->inspect($readonly);
    $composed=(new StructureMigrationPlan($selectedRunner))->inspect($readonly,earlyPlan($hashes,$pending,count($beforeLedger)),$schema,$expected);
    earlyCheck($readiness['next_pending']===$next,'selected first pending propagated');
    earlyCheck($composed['application_allowed']===false,'planner never authorizes');
    earlyCheck($readonly->writeAttempts===0,'all inspectors SELECT-only');
    earlyCheck(earlyRows($db)===$beforeRows&&earlyLedger($db)===$beforeLedger,'preflight preserves rows and ledger');
    $runnerError=null;
    try{$selectedRunner->migrate($db);}catch(RuntimeException $error){$runnerError=$error->getMessage();}
    if($expectedError!==null){
        earlyCheck($directError!==null&&str_contains($directError,$expectedError),'direct expected rejection');
        earlyCheck($runnerError!==null&&str_contains($runnerError,$expectedError),'runner rejects before target DDL');
        earlyCheck($readiness['status']==='BLOCKED','readiness reports blocker');
        earlyCheck(($runtimeChecks['next_web_outbox_bootstrap_preflight']??null)===false,'runtime inspect reports blocker');
        earlyCheck(in_array('CANONICAL_READINESS_GUARD_BLOCKED',$composed['blockers'],true),'composed plan propagates blocker');
        earlyCheck(earlyRows($db)===$beforeRows,'blocked rows and child presence unchanged');
        earlyCheck(earlyLedger($db)===$beforeLedger,'no outbox migration prematurely recorded');
    }else{
        earlyCheck($directError===null&&$runnerError===null,'known-compatible runner completes');
        earlyCheck($readiness['status']==='READY_FOR_MANUAL_REVIEW','readiness remains manual review only');
        earlyCheck(($runtimeChecks['next_web_outbox_bootstrap_preflight']??null)===true,'runtime inspect qualifies known predecessor');
        $after=earlyRows($db);
        foreach($beforeRows as$table=>$rows)earlyCheck(($after[$table]??null)===$rows,'existing rows preserved '.$table);
        earlyCheck(isset($after['web_invoice_relation_outbox'],$after['web_invoice_relation_projection_event']),'both children now present');
        $ledger=earlyLedger($db);earlyCheck(count($ledger)===count($selectedRunner->files()),'complete canonical files recorded');
        foreach($ledger as$row)earlyCheck(($hashes[$row['MIGRATION_FILE']]??null)===$row['SHA256'],'original source SHA recorded');
        (new WebInvoiceRelationOutboxMigrationGuard())->assertAfter($readonly);
        $selectedRunner->migrate($db);
        earlyCheck(earlyLedger($db)===$ledger&&earlyRows($db)===$after,'replay preserves rows ledger hashes and timestamps');
        earlyCheck($db->query('SELECT COUNT(*) FROM sif_seed_migration')->fetchColumn()===0,'zero seed payloads');
    }
    $results[]=['label'=>$label,'schema'=>$schema,'passed'=>true,'first_pending'=>$next,'applied_before'=>count($beforeLedger),'expected_error'=>$expectedError,'direct_error'=>$directError,'runner_error'=>$runnerError,
        'guard_and_inspector_selects'=>$readonly->reads,'guard_and_inspector_writes'=>$readonly->writeAttempts,
        'readiness_status'=>$readiness['status'],'composed_application_allowed'=>$composed['application_allowed'],
        'existing_rows_preserved'=>true,'canonical_ledger_only'=>true];
    echo 'PASS '.$label."\n";
}

try{
    earlyCheck(WebInvoiceRelationOutboxMigrationGuard::handles(OUTBOX_STATIC),'static dispatch enabled');
    earlyCheck(WebInvoiceRelationOutboxMigrationGuard::handles(OUTBOX_DYNAMIC),'dynamic dispatch retained');
    earlyCheck(WebInvoiceRelationOutboxMigrationGuard::handles(OUTBOX_OLD),'historical family dispatch enabled');
    earlyCheck(!WebInvoiceRelationOutboxMigrationGuard::handles('unrelated.sql'),'unrelated migration dispatch unchanged');
    earlyCase('fresh unicode parent creates both children','utf8mb4_unicode_ci','none');
    earlyCase('fresh 0900 parent blocked before static DDL','utf8mb4_0900_ai_ci','none','Static WEB outbox prelude');
    earlyCase('existing complete ascii children preserved','ascii_bin','ascii-complete');
    earlyCase('existing complete 0900 children preserved','utf8mb4_0900_ai_ci','0900-complete');
    earlyCase('unicode partial child resumes missing event','utf8mb4_unicode_ci','unicode-partial');
    earlyCase('0900 partial child blocked before event CREATE','utf8mb4_0900_ai_ci','0900-partial','Static WEB outbox prelude');
    earlyCase('divergent existing queue blocked before record','utf8mb4_unicode_ci','bad-queue','Existing WEB outbox schema is incompatible');
    earlyCase('nontransactional parent blocked before children','utf8mb4_unicode_ci','none','known InnoDB factura UUID','MyISAM');
    earlyCase('absent parent blocked before children','utf8mb4_unicode_ci','none','known InnoDB factura UUID','InnoDB',false);
    earlyCase('historical first pending missing unicode children blocked','utf8mb4_unicode_ci','none','Historical WEB outbox migration','InnoDB',true,true);
    earlyCase('historical first pending missing ascii children supported','ascii_bin','none',null,'InnoDB',true,true);
    earlyCase('historical first pending existing unicode children preserved','utf8mb4_unicode_ci','unicode-complete',null,'InnoDB',true,true);
    earlyCase('historical first pending divergent queue blocked','utf8mb4_unicode_ci','bad-queue','Existing WEB outbox schema is incompatible','InnoDB',true,true);
    earlyCase('historical first pending after naturally recorded preludes','utf8mb4_unicode_ci','unicode-complete',null,'InnoDB',true,false,true);
    earlyCase('historical rejects physical drift after naturally recorded preludes','utf8mb4_unicode_ci','drift-after-preludes','Existing WEB outbox schema is incompatible','InnoDB',true,false,true);
    foreach($hashes as$name=>$hash)earlyCheck(hash_equals($hash,hash_file('sha256',dirname(__DIR__).'/database/migrations/'.$name)),'canonical SQL bytes unchanged');
    $evidence=['format'=>'PRISMA_WEB_OUTBOX_EARLY_PRELUDE_NATIVE_V1','mysql_version'=>$version,'server_uuid'=>$expected,
        'cases'=>$results,'passed'=>count($results),'failed'=>0,'assertions'=>$checks,'canonical_source_sha256'=>$hashes,
        'runtime_source_sha256'=>[
            'WebInvoiceRelationOutboxMigrationGuard.php'=>hash_file('sha256',dirname(__DIR__).'/src/Database/WebInvoiceRelationOutboxMigrationGuard.php'),
            'MigrationRunner.php'=>hash_file('sha256',dirname(__DIR__).'/src/Database/MigrationRunner.php'),
            'Uc010MigrationReadinessInspector.php'=>hash_file('sha256',dirname(__DIR__).'/src/Database/Uc010MigrationReadinessInspector.php'),
        ],'only_new_lab_schemas'=>true,'drop_truncate_executed'=>false,'manual_ledger_changes'=>false,
        'seed_payloads_executed'=>0,'historical_or_fiscal_services_called'=>false,'original_sql_modified'=>false,
        'limits'=>['Four-file fixture only; not the complete SIF migration prefix or a recovery route',
            'Existing guard checks selected shape/FK/index properties, not complete CHECK/default/index-expression/trigger equivalence',
            'No real hosting, concurrent DDL or original personal/business rows qualified']];
    $output=getenv('PRISMA_OUTBOX_EARLY_EVIDENCE');
    if(is_string($output)&&$output!==''){
        if(file_exists($output)||!is_dir(dirname($output)))throw new RuntimeException('Evidence output must be new');
        $file=fopen($output,'x');if($file===false)throw new RuntimeException('Cannot create evidence');
        fwrite($file,json_encode($evidence,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");fclose($file);chmod($output,0600);
    }
    echo json_encode(['passed'=>count($results),'failed'=>0,'assertions'=>$checks,'manual_ledger_changes'=>false,'drop_truncate_executed'=>false],JSON_THROW_ON_ERROR),"\n";
}finally{
    // Only this process's generated source-copy files are removed. Schemas and
    // their canonical ledgers remain available for inspection; no SQL cleanup.
    foreach(['complete','seed-only','historical','preludes']as$part){foreach(glob($temporary.'/'.$part.'/migrations/*')?:[]as$file)unlink($file);rmdir($temporary.'/'.$part.'/migrations');rmdir($temporary.'/'.$part);}
    rmdir($temporary);
}
