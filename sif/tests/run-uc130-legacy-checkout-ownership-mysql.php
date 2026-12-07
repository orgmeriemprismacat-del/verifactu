<?php

declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc130LegacyCheckoutOwnershipGuard as Guard;

if(getenv('UC130_LEGACY_GUARD_MYSQL_TEST')!=='1'||getenv('UC130_MYSQL_HOST')!=='uc130-test-mysql') {
    fwrite(STDERR,"SKIP: requires explicit opt-in and exact disposable Docker MySQL host\n");exit(2);
}
$password=(string)getenv('UC130_MYSQL_PASSWORD');
$base='mysql:host=uc130-test-mysql;port=3306;charset=utf8mb4';
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
$connect=static fn(string $name):PDO=>new PDO($base.';dbname='.$name,'root',$password,$options);
$admin=new PDO($base,'root',$password,$options);
$schemas=['uc130_legacy_guard_sif','uc130_legacy_guard_web','uc130_legacy_guard_commercial'];
foreach($schemas as $name) { $admin->exec('DROP DATABASE IF EXISTS '.$name);$admin->exec('CREATE DATABASE '.$name.' CHARACTER SET utf8mb4'); }
[$sif,$web,$commercial]=array_map($connect,$schemas);
$checks=0;
function guardCheck(bool $ok,string $message):void {global $checks;++$checks;if(!$ok)throw new RuntimeException('FAIL '.$message);}
function guardReject(callable $call,int $code,string $message):void {
    try{$call();}catch(SifException $e){guardCheck($e->getCode()===$code,$message);return;}
    throw new RuntimeException('FAIL accepted '.$message);
}
$runtime=tempnam(sys_get_temp_dir(),'uc130-legacy-guard-');
$GLOBALS['uc130_guard_commercial']=$commercial;
file_put_contents($runtime,"<?php return ['commercial_db'=>\$GLOBALS['uc130_guard_commercial'],'grant_secret'=>str_repeat('synthetic-guard-secret-',3)];\n");
try {
    $sif->exec('CREATE TABLE synthetic_staging (ID BIGINT AUTO_INCREMENT PRIMARY KEY) ENGINE=InnoDB');
    $web->exec('CREATE TABLE inscripcions (ID BIGINT PRIMARY KEY,IDPAG BIGINT NOT NULL,INDEX(IDPAG)) ENGINE=InnoDB');
    $web->exec('INSERT INTO inscripcions VALUES(101,501),(102,502),(103,503),(104,504),(105,501)');
    $commercial->exec('CREATE TABLE uc130_membership (membership_id BIGINT AUTO_INCREMENT PRIMARY KEY,source_system VARCHAR(64),enrollment_id BIGINT,ended_at DATETIME NULL) ENGINE=InnoDB');
    $commercial->exec("INSERT INTO uc130_membership(source_system,enrollment_id,ended_at) VALUES('WEB',101,NULL),('WEB',103,UTC_TIMESTAMP()),('OTHER',104,NULL)");
    putenv('PRISMA_UC130_ENABLED=0');putenv('SIF_UC130_RUNTIME_FILE=/missing');
    guardCheck(Guard::withLegacyIdpag($sif,$web,'old-input',static fn()=>17)===17,'flag off preserves callback without source/config validation');
    guardCheck(Guard::withConfiguredLegacyIdpag($sif,'old-input',static fn()=>19)===19,'PACK flag off never opens native WEB config');
    putenv('PRISMA_UC130_ENABLED=1');putenv('SIF_ENV=test');putenv('SIF_UC130_RUNTIME_FILE='.$runtime);
    $admission='uc130:admission:'.substr(hash('sha256',$schemas[0]),0,32);
    $operation=static function()use($sif,$web,$admin,$admission):string {
        guardCheck(!$sif->inTransaction(),'admission is acquired before owner SIF transaction');
        guardCheck($web->inTransaction(),'WEB source row and insertion range remain locked through owner callback');
        $q=$admin->prepare('SELECT IS_FREE_LOCK(?)');$q->execute([$admission]);
        guardCheck((int)$q->fetchColumn()===0,'global admission retained throughout owner callback');
        $sif->beginTransaction();$sif->exec('INSERT INTO synthetic_staging VALUES(NULL)');$sif->commit();
        return 'existing-owner-result';
    };
    guardReject(fn()=>Guard::withLegacyIdpag($sif,$web,501,$operation),409,'any active shared original IDPAG member blocks legacy checkout');
    guardCheck((int)$sif->query('SELECT COUNT(*) FROM synthetic_staging')->fetchColumn()===0,'denied legacy request performs no staging writes');
    guardCheck(Guard::withLegacyIdpag($sif,$web,502,$operation)==='existing-owner-result','unassigned original source uses existing owner callback');
    guardCheck(Guard::withLegacyIdpag($sif,$web,503,static fn()=>true)===true,'ended membership does not own current source');
    guardCheck(Guard::withLegacyIdpag($sif,$web,504,static fn()=>true)===true,'foreign source-system ID does not own WEB enrollment');
    // A second actual PHP/MySQL process attempts to move an active UC130
    // enrollment into this guarded IDPAG between source check and owner reload.
    $childCode=<<<'PHP'
        $db=new PDO('mysql:host=uc130-test-mysql;dbname=uc130_legacy_guard_web;charset=utf8mb4',
            'root',(string)getenv('UC130_MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $db->exec('SET SESSION innodb_lock_wait_timeout=1');
        try{$db->exec('UPDATE inscripcions SET IDPAG=502 WHERE ID=101');echo "UNEXPECTED\n";exit(3);}
        catch(PDOException $e){if(($e->errorInfo[1]??0)!==1205)throw $e;echo "BLOCKED\n";flush();}
        if(trim((string)fgets(STDIN))!=='RETRY')exit(4);
        $db->exec('UPDATE inscripcions SET IDPAG=502 WHERE ID=101');echo "RELEASED\n";
        PHP;
    $child=null;$pipes=[];
    try {
        Guard::withLegacyIdpag($sif,$web,502,static function()use($childCode,&$child,&$pipes):void {
            $child=proc_open([PHP_BINARY,'-r',$childCode],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
            if(!is_resource($child))throw new RuntimeException('Cannot start independent lock probe');
            stream_set_timeout($pipes[1],8);
            guardCheck(trim((string)fgets($pipes[1]))==='BLOCKED','actual concurrent WEB reassignment waits on guarded IDPAG range');
        });
        fwrite($pipes[0],"RETRY\n");fclose($pipes[0]);
        guardCheck(trim((string)fgets($pipes[1]))==='RELEASED','concurrent WEB reassignment succeeds after owner callback releases source locks');
        fclose($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[2]);
        guardCheck(proc_close($child)===0,'two-process source race probe exits successfully: '.$stderr);$child=null;
        guardCheck(!$web->inTransaction(),'guard source read transaction is closed after owner callback');
        $web->exec('UPDATE inscripcions SET IDPAG=501 WHERE ID=101');
    } finally {
        if(is_resource($child)){proc_terminate($child);foreach($pipes as $pipe)if(is_resource($pipe))fclose($pipe);proc_close($child);}
    }
    putenv('SIF_UC130_RUNTIME_FILE=/missing');
    guardReject(fn()=>Guard::withLegacyIdpag($sif,$web,502,$operation),503,'missing private ownership authority fails closed');
    putenv('SIF_UC130_RUNTIME_FILE='.$runtime);
    $GLOBALS['uc130_guard_commercial']=$connect($schemas[0]);
    guardReject(fn()=>Guard::withLegacyIdpag($sif,$web,502,$operation),503,'wrong commercial database authority fails closed');
    $GLOBALS['uc130_guard_commercial']=$commercial;
    guardReject(fn()=>Guard::withLegacyIdpag($sif,$web,999,$operation),409,'unknown original source fails closed');
    $sif->beginTransaction();
    try{Guard::withLegacyIdpag($sif,$web,502,$operation);throw new RuntimeException('FAIL accepted nested transaction');}
    catch(LogicException){guardCheck(true,'nested SIF transaction rejected before admission acquisition');}
    finally{$sif->rollBack();}
    // Real public entrypoint wrappers must deny before touching owner stagers.
    $input=['idpag'=>501,'uc130_commercial_snapshot'=>['browser'=>'cannot bypass']];
    foreach([
        ['Prisma\\Sif\\Service\\RedsysCoursePaymentIntentService','createForPayCheckout'],
        ['Prisma\\Sif\\Service\\RedsysCoursePaymentIntentService','create'],
        ['Prisma\\Sif\\Service\\RedsysGroupPaymentIntentService','create'],
    ] as [$class,$method]) {
        $owner=(new ReflectionClass($class))->newInstanceWithoutConstructor();
        guardReject(fn()=>$owner->$method($sif,$web,$input),409,$class.'::'.$method.' denies assigned source before staging');
    }
    putenv('SIF_LEGACY_DB_DSN='.$base.';dbname='.$schemas[1]);
    putenv('SIF_LEGACY_DB_USER=root');putenv('SIF_LEGACY_DB_PASSWORD='.$password);
    $pack=(new ReflectionClass('Prisma\\Sif\\Service\\RedsysPackPaymentIntentService'))->newInstanceWithoutConstructor();
    guardReject(fn()=>$pack->create($sif,$input),409,'PACK native configured WEB reader denies assigned source before staging');
    guardCheck((int)$sif->query('SELECT COUNT(*) FROM synthetic_staging')->fetchColumn()===1,'all rejected wrappers leave existing owner staging unchanged');
    $q=$admin->prepare('SELECT IS_FREE_LOCK(?)');$q->execute([$admission]);
    guardCheck((int)$q->fetchColumn()===1,'admission is released on success and rejected source');
    echo "PASS UC130 legacy checkout ownership: {$checks} MySQL checks\n";
} finally {
    if($sif->inTransaction())$sif->rollBack();if($web->inTransaction())$web->rollBack();if($commercial->inTransaction())$commercial->rollBack();
    unlink($runtime);unset($GLOBALS['uc130_guard_commercial']);
    foreach($schemas as $name)$admin->exec('DROP DATABASE IF EXISTS '.$name);
    putenv('PRISMA_UC130_ENABLED');putenv('SIF_UC130_RUNTIME_FILE');
}
