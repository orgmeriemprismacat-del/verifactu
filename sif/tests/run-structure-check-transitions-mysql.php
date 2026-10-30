<?php
declare(strict_types=1);

/**
 * Real MySQL8 component proof using inert synthetic tables and a read-only
 * canonical-ledger test double. NO ledger rows are inserted/changed here.
 * The independent full-prefix fixture verifies the actual canonical ledger.
 */
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\StructureCheckTransitionGuard;
use Prisma\Sif\Database\Uc090ReviewerActionCapacityMigrationGuard;

$socket=getenv('MIGRATION_CHECK_LAB_SOCKET')?:'';$uuid=getenv('MIGRATION_CHECK_LAB_UUID')?:'';
if($socket===''||!preg_match('/^[a-f0-9-]{36}$/D',$uuid))throw new RuntimeException('EXPLICIT_ISOLATED_LAB_SOCKET_UUID_REQUIRED');
$admin=new PDO('mysql:unix_socket='.$socket.';dbname=information_schema;charset=utf8mb4','root','',
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$identity=$admin->query('SELECT @@server_uuid AS uuid,VERSION() AS version,@@skip_networking AS isolated')->fetch(PDO::FETCH_ASSOC);
if($identity!==['uuid'=>$uuid,'version'=>'8.0.40','isolated'=>1])throw new RuntimeException('WRONG_OR_NETWORKED_LAB');
$repo=dirname(__DIR__,2);$plan=json_decode(file_get_contents($repo.'/scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json'),true,512,JSON_THROW_ON_ERROR);
$pending=array_column($plan['files'],'migration_file');$capacity='2026_10_30_000001_widen_uc090_reviewer_action_code.sql';
if(is_file($repo.'/sif/database/migrations/'.$capacity))$pending[]=$capacity;
$baselineChecks='2026_10_30_000002_reconcile_registered_baseline_checks.sql';
if(is_file($repo.'/sif/database/migrations/'.$baselineChecks))$pending[]=$baselineChecks;
$canonical=[];foreach(glob($repo.'/sif/database/migrations/*.sql')?:[]as$file)$canonical[basename($file)]=hash_file('sha256',$file);ksort($canonical);
$baseline=array_diff_key($canonical,array_flip($pending));if(count($baseline)!==58)throw new RuntimeException('ORIGINAL58_SOURCE_CONTRACT_REQUIRED');

final class CheckReadOnlyLedgerStatement extends PDOStatement
{
    public function __construct(private array $rows){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return$this->rows;}
}
final class CheckNativePdo extends PDO
{
    public int $registered=37;public int $writes=0;public int $reads=0;public array $drops=[];
    public array $baseline=[];public array $pending=[];public array $canonical=[];
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        ++$this->reads;
        if($query==='SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE'){
            $map=$this->baseline;foreach(array_slice($this->pending,0,$this->registered)as$name)$map[$name]=$this->canonical[$name];ksort($map);
            $rows=[];foreach($map as$name=>$hash)$rows[]=['MIGRATION_FILE'=>$name,'SHA256'=>$hash];return new CheckReadOnlyLedgerStatement($rows);
        }
        if(!str_starts_with(ltrim($query),'SELECT'))throw new RuntimeException('GUARD_PREPARE_WRITE_FORBIDDEN');
        return parent::prepare($query,$options);
    }
    public function exec(string $sql):int|false
    {
        ++$this->writes;$code=preg_replace('~/\*.*?\*/|--[^\r\n]*~s','',$sql);
        if(preg_match('/\b(?:TRUNCATE|GRANT|REVOKE)\b/i',$code)||preg_match('/\bDROP\s+(?!CHECK\b)/i',$code))throw new RuntimeException('UNAPPROVED_DROP_FORBIDDEN');
        preg_match_all('/\bDROP\s+CHECK\s+([a-zA-Z0-9_]+)/i',$code,$matches);
        foreach($matches[1]as$name){if(!in_array($name,['chk_withdrawn_auth_state','chk_uc090_review_action'],true)
            ||!preg_match('/\bADD\s+CONSTRAINT\s+'.preg_quote($name,'/').'\s+CHECK\b/i',$code))throw new RuntimeException('CHECK_MUST_BE_ATOMIC_APPROVED_REPLACEMENT');$this->drops[]=$name;}
        return parent::exec($sql);
    }
}
$schemas=[];$passed=0;$failures=[];$assertions=0;
function checkProve(bool $ok,string $reason):void{global$assertions;++$assertions;if(!$ok)throw new RuntimeException($reason);}
function checkCase(string $label,callable $test):void{global$passed,$failures;try{$test();++$passed;echo 'PASS '.$label."\n";}catch(Throwable $error){$failures[]=$label.': '.$error->getMessage();echo 'FAIL '.$label.': '.$error->getMessage()."\n";}}
function checkReview(callable $operation):void{try{$operation();}catch(RuntimeException $e){checkProve(str_starts_with($e->getMessage(),'SIF CHECK transition REVIEW:'),'Unexpected exception: '.$e->getMessage());return;}throw new RuntimeException('EXPECTED_REVIEW_NOT_RAISED');}
function checkSource(int $step):string{global$repo,$pending;return$repo.'/sif/database/migrations/'.$pending[$step-1];}
function checkDb(int $registered,string $kind='withdrawn',?callable $change=null):CheckNativePdo
{
    global$admin,$socket,$baseline,$pending,$canonical,$schemas;
    $schema='migration_lab_chk20_'.bin2hex(random_bytes(12));$schemas[]=$schema;
    $admin->exec('CREATE DATABASE `'.$schema.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $db=new CheckNativePdo('mysql:unix_socket='.$socket.';dbname='.$schema.';charset=utf8mb4','root','',
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
    $db->registered=$registered;$db->baseline=$baseline;$db->pending=$pending;$db->canonical=$canonical;
    if($kind==='withdrawn'){
        $db->exec('CREATE TABLE factura(UUID_FACTURA CHAR(36) NOT NULL PRIMARY KEY) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $source=file_get_contents(checkSource(37));
    }else{
        $db->exec('CREATE TABLE uc090_postpayment_request(REQUEST_ID CHAR(36) NOT NULL PRIMARY KEY) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $source=file_get_contents(checkSource(67));$source=substr($source,0,strpos($source,'CREATE TABLE IF NOT EXISTS uc090_postpayment_rule_registry'));
    }
    if($change!==null)$source=$change($source);$db->exec($source);return$db;
}
function grantSource(int $count):callable{return static function(string $sql)use($count):string{
    $values=implode(',',array_map(static fn(string$x):string=>"'$x'",array_slice(StructureCheckTransitionGuard::reviewerActionCodes(),0,$count)));
    return preg_replace('/ACTION_CODE IN \(.*?\)/s','ACTION_CODE IN ('.$values.')',$sql);
};}
$guard=new StructureCheckTransitionGuard();

checkCase('38 base two atomic chunks, preservation, completed-before-record resume, exact replay',static function()use($guard,$pending):void{
    $db=checkDb(37);$db->exec("INSERT INTO factura VALUES('00000000-0000-4000-8000-000000000001')");
    foreach(['PREPARED_NOT_PAYABLE','CANCELLED','REVIEW_REQUIRED']as$i=>$state)$db->exec("INSERT INTO withdrawn_course_debt_authorization(UUID_AUTH,ID_INSC,IDPAG,UUID_FACTURA,AMOUNT,SNAPSHOT_SHA256,STATE,ACTOR_ID) VALUES('00000000-0000-4000-8000-00000000000".($i+2)."',".($i+1).",100,'00000000-0000-4000-8000-000000000001',10,REPEAT('a',64),'$state','synthetic')");
    $before=$db->query('SELECT * FROM withdrawn_course_debt_authorization ORDER BY UUID_AUTH')->fetchAll(PDO::FETCH_ASSOC);$writes=$db->writes;
    $chunks=$guard->executionStatements($db,checkSource(38),$pending);checkProve(count($chunks)===2,'Expected additive and atomicreplacement');checkProve($db->writes===$writes,'Preflight wrote SQL');
    $db->exec($chunks[0]);$guard->assertWithdrawnReplay($db,$pending);$remaining=$guard->executionStatements($db,checkSource(38),$pending);checkProve(count($remaining)===1,'Additiveprefix notresumable');
    checkProve(str_contains($remaining[0],'DROP CHECK chk_withdrawn_auth_state')&&str_contains($remaining[0],'ADD CONSTRAINT chk_withdrawn_auth_state')&&str_contains($remaining[0],'MODIFY COLUMN ACTIVE_ID_INSC'),'Atomic coupled transition incomplete');
    $db->exec($remaining[0]);$guard->assertAfter($db,checkSource(38),$pending);$guard->assertWithdrawnReplay($db,$pending);
    checkProve($guard->executionStatements($db,checkSource(38),$pending)===[],'Completedbeforeledger notexact');
    $columns=implode(',',array_map(static fn(string$x):string=>'`'.$x.'`',array_keys($before[0])));
    checkProve($db->query('SELECT '.$columns.' FROM withdrawn_course_debt_authorization ORDER BY UUID_AUTH')->fetchAll(PDO::FETCH_ASSOC)===$before,'Originalcells changed');
    $db->registered=38;checkProve($guard->executionSql($db,checkSource(38),$pending)==='DO 0','ReplayneedsDDL');
    checkProve($db->drops===['chk_withdrawn_auth_state'],'Replacement count/name differs');
});
checkCase('38 invalid atomic ALTER preserves predecessor check/generated together',static function()use($guard,$pending):void{
    $db=checkDb(37);$chunks=$guard->executionStatements($db,checkSource(38),$pending);$db->exec($chunks[0]);
    $bad=str_replace('THEN ID_INSC ELSE NULL','THEN DOES_NOT_EXIST ELSE NULL',$chunks[1]);$failed=false;
    try{$db->exec($bad);}catch(PDOException){$failed=true;}checkProve($failed,'InducedALTER didnotfail');
    checkProve($guard->executionStatements($db,checkSource(38),$pending)===[$chunks[1]],'Atomicfailure leftpartialconstraint/generated');
});
foreach([
    'missing CHECK'=>static fn(string$s):string=>preg_replace('/,\s*CONSTRAINT chk_withdrawn_auth_state CHECK \(.*?\)\s*\)/s',' ',$s),
    'divergent CHECK'=>static fn(string$s):string=>str_replace("'CANCELLED', 'REVIEW_REQUIRED'","'CANCELLED', 'REVIEW_REQUIRED', 'UNKNOWN'",$s),
    'NOT ENFORCED'=>static fn(string$s):string=>str_replace("'CANCELLED', 'REVIEW_REQUIRED')\n    )","'CANCELLED', 'REVIEW_REQUIRED')\n    ) NOT ENFORCED",$s),
    'unknown column'=>static fn(string$s):string=>str_replace('UUID_AUTH CHAR(36)','EXTRA_FIELD INT NULL, UUID_AUTH CHAR(36)',$s),
    'wrong ASCII hash'=>static fn(string$s):string=>str_replace('CHARACTER SET ascii COLLATE ascii_bin','CHARACTER SET utf8mb4 COLLATE utf8mb4_bin',$s),
    'wrong unique'=>static fn(string$s):string=>str_replace('UNIQUE KEY uq_withdrawn_active_origin','KEY uq_withdrawn_active_origin',$s),
    'wrong generated'=>static fn(string$s):string=>str_replace("STATE = 'PREPARED_NOT_PAYABLE'","STATE = 'CANCELLED'",$s),
]as$label=>$mutate)checkCase('38 rejects '.$label,static function()use($guard,$pending,$mutate):void{$db=checkDb(37,'withdrawn',$mutate);$writes=$db->writes;checkReview(static fn()=>$guard->executionSql($db,checkSource(38),$pending));checkProve($db->writes===$writes,'ReviewwroteSQL');});
checkCase('38 refuses sixstates/oldgenerated externally partial profile',static function()use($guard,$pending):void{
    $db=checkDb(37,'withdrawn',static fn(string$s):string=>str_replace("'CANCELLED', 'REVIEW_REQUIRED'","'LINK_ISSUED','REDSYS_PENDING','SETTLED','CANCELLED','REVIEW_REQUIRED'",$s));
    checkReview(static fn()=>$guard->executionSql($db,checkSource(38),$pending));
});
checkCase('38 refuses alreadyregistered incomplete successor',static function()use($guard,$pending):void{$db=checkDb(38);checkReview(static fn()=>$guard->executionSql($db,checkSource(38),$pending));});
checkCase('38 refuses future execution before predecessor ledger37',static function()use($guard,$pending):void{$db=checkDb(36);checkReview(static fn()=>$guard->executionStatements($db,checkSource(38),$pending));});

$vectors=[76=>[7,7],78=>[7,8],80=>[8,11],84=>[11,12],85=>[12,13],86=>[13,14],87=>[14,15]];
foreach($vectors as$step=>[$before,$after])checkCase('UC090 source'.$step.' exact producer transition and replay',static function()use($guard,$pending,$step,$before,$after):void{
    $db=checkDb($step-1,'grant',grantSource($before));$writes=$db->writes;$chunks=$guard->executionStatements($db,checkSource($step),$pending);
    checkProve($db->writes===$writes,'UC090preflight wroteSQL');checkProve(count($chunks)===($before===$after?0:1),'UnexpectedCHECKDDL count');
    foreach($chunks as$sql)$db->exec($sql);$guard->assertAfter($db,checkSource($step),$pending);
    checkProve($guard->executionStatements($db,checkSource($step),$pending)===[],'UC090beforeledgerresume notexact');$db->registered=$step;
    checkProve($guard->executionSql($db,checkSource($step),$pending)==='DO 0','UC090replay hasDDL');
    checkProve(count($db->drops)===($before===$after?0:1),'UC090DROP count differs');
});
foreach([
    'future15 action clause at firstpending78'=>[77,15],
    'missing predecessor8 at firstpending80'=>[79,7],
    'registered87 stale14 clause'=>[87,14],
    'futuretable beforefirstpending67'=>[65,7],
]as$label=>[$registered,$count])checkCase('UC090 rejects '.$label,static function()use($guard,$pending,$registered,$count):void{
    $db=checkDb($registered,'grant',grantSource($count));checkReview(static fn()=>$guard->assertUc090ReviewerTable($db,$pending));
});
foreach([
    'missing CHECK'=>static fn(string$s):string=>preg_replace('/,\s*CONSTRAINT chk_uc090_review_action CHECK\s*\(ACTION_CODE IN \(.*?\)\)/s','',$s),
    'NOT ENFORCED'=>static fn(string$s):string=>preg_replace('/(UC090_SETTLE_REFUND\x27\)\))/','$1 NOT ENFORCED',$s),
    'unknown field'=>static fn(string$s):string=>str_replace('ACTOR_ID VARCHAR(100)','UNKNOWN_FIELD INT NULL, ACTOR_ID VARCHAR(100)',$s),
    'wrong PK'=>static fn(string$s):string=>str_replace('PRIMARY KEY (REQUEST_ID, ACTOR_ID, ACTION_CODE)','PRIMARY KEY (REQUEST_ID, ACTOR_ID)',$s),
    'unknown width'=>static fn(string$s):string=>str_replace('ACTION_CODE VARCHAR(30)','ACTION_CODE VARCHAR(35)',$s),
]as$label=>$mutate)checkCase('UC090 rejects '.$label,static function()use($guard,$pending,$mutate):void{$db=checkDb(77,'grant',$mutate);checkReview(static fn()=>$guard->assertUc090ReviewerTable($db,$pending));});
checkCase('UC090 capacity64 cannot arrive before88',static function()use($guard,$pending):void{
    $db=checkDb(87,'grant',static fn(string$s):string=>str_replace('ACTION_CODE VARCHAR(30)','ACTION_CODE VARCHAR(64)',grantSource(15)($s)));
    checkReview(static fn()=>$guard->assertUc090ReviewerTable($db,$pending));
});
if(count($pending)>=89)checkCase('UC090 width64 firstpending89 and registered89 preserve exact15 CHECK',static function()use($guard,$pending):void{
    $db=checkDb(88,'grant',static fn(string$s):string=>str_replace('ACTION_CODE VARCHAR(30)','ACTION_CODE VARCHAR(64)',grantSource(15)($s)));
    $state=$guard->assertUc090ReviewerTable($db,$pending);checkProve($state['action_width']===64&&$state['action_count']===15,'Capacitysuccessor rejected');
    $db->registered=89;$guard->assertUc090ReviewerTable($db,$pending);
});
foreach([89,90]as$limit)if(count($pending)>=$limit)checkCase('capacity guard preserves selected'.$limit.' through canonical89 and registered'.$limit,static function()use($pending,$limit):void{
    $db=checkDb(88,'grant',grantSource(15));$selected=array_slice($pending,0,$limit);$capacityGuard=new Uc090ReviewerActionCapacityMigrationGuard();$file=checkSource(89);
    $writes=$db->writes;$chunks=$capacityGuard->executionStatements($db,$file,$selected);checkProve(count($chunks)===1&&$db->writes===$writes,'Capacity preparation not one readonly qualified ALTER');
    $db->exec($chunks[0]);$capacityGuard->assertAfter($db,$file,$selected);$db->registered=89;$capacityGuard->assertAfter($db,$file,$selected);
    checkProve($capacityGuard->executionStatements($db,$file,$selected)===[],'Registered89 replay hasDDL');
    if($limit===90){$db->registered=90;$capacityGuard->assertAfter($db,$file,$selected);checkProve($capacityGuard->executionStatements($db,$file,$selected)===[],'Registered90 wrongly rejects earlier89 replay');}
});
// Ordinary additive89 uses the same physical validator and a separate actual
// ledger qualification. It never reaches the lab-only DROP transition API.
checkCase('ordinary89 exact30 widens once and preserves all synthetic cells, resume and registered replay',static function():void{
    $db=checkDb(88,'grant',grantSource(15));$capacityGuard=new Uc090ReviewerActionCapacityMigrationGuard();$file=checkSource(89);
    $id='00000000-0000-4000-8000-000000000099';$db->exec("INSERT INTO uc090_postpayment_request VALUES('$id')");
    $db->exec("INSERT INTO uc090_postpayment_reviewer_grant(REQUEST_ID,ACTOR_ID,ACTION_CODE,GRANTED_BY,EXPIRES_AT) VALUES('$id','synthetic','UC090_APPROVE_POSTPAY','synthetic','2030-01-01 00:00:00')");
    $before=$db->query('SELECT * FROM uc090_postpayment_reviewer_grant')->fetchAll(PDO::FETCH_ASSOC);$writes=$db->writes;
    $chunks=$capacityGuard->ordinaryExecutionStatements($db,$file);checkProve(count($chunks)===1&&$db->writes===$writes,'Ordinarypreflight notsinglequalifiedreadonly ALTER');
    $db->exec($chunks[0]);$capacityGuard->assertAfterOrdinary($db,$file);
    checkProve($capacityGuard->ordinaryExecutionStatements($db,$file)===[],'AfterDDLbeforeledger ordinaryresume reissues ALTER');
    checkProve($db->query('SELECT * FROM uc090_postpayment_reviewer_grant')->fetchAll(PDO::FETCH_ASSOC)===$before,'Ordinarycapacity changedoriginalcells');
    $db->registered=89;$capacityGuard->assertRegisteredOrdinary($db,$file);checkProve($capacityGuard->ordinaryExecutionStatements($db,$file)===[],'Ordinaryregistered89 replay reissuesDDL');
    $db->registered=90;$capacityGuard->assertRegisteredOrdinary($db,$file);checkProve($db->drops===[],'Ordinarycapacity generatedDROP');
});
foreach([
    'width128 cannot shrink'=>static fn(string$s):string=>str_replace('ACTION_CODE VARCHAR(30)','ACTION_CODE VARCHAR(128)',grantSource(15)($s)),
    'width35 is not predecessor'=>static fn(string$s):string=>str_replace('ACTION_CODE VARCHAR(30)','ACTION_CODE VARCHAR(35)',grantSource(15)($s)),
    'ACTION_CODE default differs'=>static fn(string$s):string=>str_replace('ACTION_CODE VARCHAR(30) NOT NULL',"ACTION_CODE VARCHAR(30) NOT NULL DEFAULT 'UC090_APPROVE_POSTPAY'",grantSource(15)($s)),
    'ACTION_CODE comment differs'=>static fn(string$s):string=>str_replace('ACTION_CODE VARCHAR(30) NOT NULL',"ACTION_CODE VARCHAR(30) NOT NULL COMMENT 'legacy'",grantSource(15)($s)),
    'ACTION_CODE collation differs'=>static fn(string$s):string=>str_replace('ACTION_CODE VARCHAR(30) NOT NULL','ACTION_CODE VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL',grantSource(15)($s)),
    'grantor nullability differs'=>static fn(string$s):string=>str_replace('GRANTED_BY VARCHAR(100) NOT NULL','GRANTED_BY VARCHAR(100) NULL',grantSource(15)($s)),
    'primary key differs'=>static fn(string$s):string=>str_replace('PRIMARY KEY (REQUEST_ID, ACTOR_ID, ACTION_CODE)','PRIMARY KEY (REQUEST_ID, ACTOR_ID)',grantSource(15)($s)),
    'expiry index differs'=>static fn(string$s):string=>str_replace('KEY idx_uc090_review_expiry (EXPIRES_AT, REVOKED_AT)','KEY idx_uc090_review_expiry (EXPIRES_AT)',grantSource(15)($s)),
    'foreign delete rule differs'=>static fn(string$s):string=>str_replace('REFERENCES uc090_postpayment_request(REQUEST_ID)','REFERENCES uc090_postpayment_request(REQUEST_ID) ON DELETE CASCADE',grantSource(15)($s)),
    'CHECK absent'=>static fn(string$s):string=>preg_replace('/,\s*CONSTRAINT chk_uc090_review_action CHECK\s*\(ACTION_CODE IN \(.*?\)\)/s','',grantSource(15)($s)),
    'CHECK14 is stale'=>grantSource(14),
    'CHECK16 is unknown successor'=>static fn(string$s):string=>str_replace("'UC090_RECONCILE_FAMILY_NOTIFICATION'","'UC090_RECONCILE_FAMILY_NOTIFICATION','UNKNOWN_ACTION'",grantSource(15)($s)),
    'CHECK NOT ENFORCED'=>static fn(string$s):string=>str_replace("'UC090_RECONCILE_FAMILY_NOTIFICATION'))","'UC090_RECONCILE_FAMILY_NOTIFICATION')) NOT ENFORCED",grantSource(15)($s)),
]as$label=>$mutate)checkCase('ordinary89 rejects '.$label.' beforeDDL/record',static function()use($mutate):void{
    $db=checkDb(88,'grant',$mutate);$before=$db->query('SHOW CREATE TABLE uc090_postpayment_reviewer_grant')->fetchAll(PDO::FETCH_ASSOC);$writes=$db->writes;
    checkReview(static fn()=>(new Uc090ReviewerActionCapacityMigrationGuard())->ordinaryExecutionStatements($db,checkSource(89)));
    checkProve($db->writes===$writes&&$db->query('SHOW CREATE TABLE uc090_postpayment_reviewer_grant')->fetchAll(PDO::FETCH_ASSOC)===$before,'Ordinaryreview modified divergent metadata');
});
checkCase('ordinary registered89 rejects physical30 regression before skip',static function():void{
    $db=checkDb(89,'grant',grantSource(15));$writes=$db->writes;
    checkReview(static fn()=>(new Uc090ReviewerActionCapacityMigrationGuard())->assertRegisteredOrdinary($db,checkSource(89)));checkProve($db->writes===$writes,'Ordinaryregisteredregression wroteDDL');
});
checkCase('ordinary recorded snapshot cannot conceal missing actual89 row',static function():void{
    $db=checkDb(88,'grant',static fn(string$s):string=>str_replace('ACTION_CODE VARCHAR(30)','ACTION_CODE VARCHAR(64)',grantSource(15)($s)));$caught=null;$writes=$db->writes;
    try{(new Uc090ReviewerActionCapacityMigrationGuard())->assertRegisteredOrdinary($db,checkSource(89));}catch(RuntimeException$e){$caught=$e->getMessage();}
    checkProve(is_string($caught)&&str_contains($caught,'registered capacity89 record is absent')&&$db->writes===$writes,'Actual89 missingrecord adoptedby skip');
});
checkCase('38 protected schema refused by guard before anyDDL',static function()use($guard,$pending,$admin):void{
    // information_schema is metadata only. No protected application connection.
    checkReview(static fn()=>$guard->executionSql($admin,checkSource(38),$pending));
});
$result=['format'=>'PRISMA_CHECK_TRANSITIONS_NATIVE_COMPONENT_V1','passed'=>$passed,'failed'=>count($failures),'assertions'=>$assertions,
    'failures'=>$failures,'mysql_version'=>'8.0.40','isolated_lab_server_uuid'=>$uuid,'created_lab_schemas'=>$schemas,
    'ordinary_additive_capacity_covered'=>true,'ledger_read_only_test_double'=>true,'actual_ledger_rows_written'=>0,'business_services_called'=>false,'real_application_databases_connected'=>false,
    'schema_cleanup_drop_performed'=>false];
echo json_encode($result,JSON_THROW_ON_ERROR),"\n";
if(($out=getenv('MIGRATION_CHECK_RESULT_PRIVATE'))!==false&&$out!==''){
    $temporary=$out.'.tmp-'.bin2hex(random_bytes(6));file_put_contents($temporary,json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");chmod($temporary,0600);rename($temporary,$out);
}
exit($failures===[]?0:1);
