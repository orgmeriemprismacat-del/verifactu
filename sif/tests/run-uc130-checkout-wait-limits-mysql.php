<?php
declare(strict_types=1);
/** Real PDO blockers/consumers; minimal isolated schemas, no owner intent writes or bank calls. */
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\{Uc130CheckoutWaitLimits,Uc130CourseCheckoutConsumer,Uc130CourseCheckoutContext,
    Uc130LegacyCheckoutOwnershipGuard as Guard,RedsysCoursePaymentIntentService,RedsysPaymentIntentService,RedsysDsOrderGenerator};
use Prisma\Sif\Repository\{LegacyCourseSnapshotRepository,RedsysPaymentIntentRepository};
use Prisma\Sif\Domain\UuidGenerator;

if(getenv('UC130_CHECKOUT_WAIT_MYSQL_TEST')!=='1'||getenv('UC130_CHECKOUT_WAIT_MYSQL_HOST')!=='uc130-fence-review-mysql'){
    fwrite(STDERR,"NO EXECUTAT: explicit disposable uc130-fence-review-mysql required\n");exit(2);
}
const WAIT_SCHEMAS=['uc130_legacy_guard_sif','uc130_legacy_guard_web','uc130_legacy_guard_commercial'];
function waitDsn(?string $schema=null):string{
    if($schema!==null&&!in_array($schema,WAIT_SCHEMAS,true))throw new RuntimeException('Unexpected local schema');
    return 'mysql:host=uc130-fence-review-mysql;'.($schema===null?'':'dbname='.$schema.';').'charset=utf8mb4';
}
function waitDb(?string $schema=null):PDO{return new PDO(waitDsn($schema),'root',getenv('UC130_CHECKOUT_WAIT_MYSQL_PASSWORD')?:'',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);}
function waitReady(string $file):void{$end=microtime(true)+10;while(!is_file($file)){if(microtime(true)>$end)throw new RuntimeException('Barrier timeout');usleep(10000);}}
function waitStart(string $mode,string $prefix,string $schema,string $table=''):array{
    $p=proc_open([PHP_BINARY,__FILE__,'--worker',$mode,$prefix,$schema,$table],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($p))throw new RuntimeException('Worker unavailable');fclose($pipes[0]);waitReady($prefix.'.ready');return[$p,$pipes];
}
function waitFinish(array $worker,string $prefix):void{
    file_put_contents($prefix.'.release','1');[$p,$pipes]=$worker;$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException('Worker failed '.$out.$err);
}
function waitName():string{return 'uc130:admission:'.substr(hash('sha256',WAIT_SCHEMAS[0]),0,32);}
if(($argv[1]??'')==='--worker'){
    [$mode,$prefix,$schema,$table]=array_slice($argv,2);$db=waitDb($schema);
    if($mode==='admission'){$q=$db->prepare('SELECT GET_LOCK(?,2)');$q->execute([waitName()]);if((int)$q->fetchColumn()!==1)throw new RuntimeException('Admission blocker unavailable');}
    elseif($mode==='metadata'){
        if(!in_array($table,['inscripcions','uc130_payment_handoff','uc130_membership'],true))throw new RuntimeException('Unexpected metadata target');
        $db->exec('LOCK TABLES '.$table.' WRITE');
    }elseif($mode==='row'){
        if(!in_array($table,['inscripcions','synthetic_probe'],true))throw new RuntimeException('Unexpected row target');
        $db->beginTransaction();
        // Match the secondary IDPAG range used by the guard. A primary-only
        // lock need not conflict with its covering secondary-index FOR SHARE.
        $db->query('SELECT ID FROM '.$table.($table==='inscripcions'?' WHERE IDPAG=501 ORDER BY ID':' WHERE ID=1').' FOR UPDATE')->fetchColumn();
    }else throw new RuntimeException('Bad worker mode');
    file_put_contents($prefix.'.ready','1');waitReady($prefix.'.release');
    if($mode==='admission'){$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([waitName()]);}
    elseif($mode==='metadata')$db->exec('UNLOCK TABLES');else$db->rollBack();exit;
}
final class WaitFailurePdo extends PDO{
    public bool $failSetup=false;public bool $failRestore=false;
    public bool $silentSetup=false;public bool $silentRestore=false;
    public function exec(string $statement):int|false{
        if($this->failSetup&&$statement==='SET SESSION lock_wait_timeout=1'){$this->failSetup=false;throw new PDOException('Synthetic setup failure');}
        if($this->failRestore&&$statement==='SET SESSION lock_wait_timeout=3'){$this->failRestore=false;throw new PDOException('Synthetic restore failure');}
        if($this->silentSetup&&$statement==='SET SESSION lock_wait_timeout=1'){$this->silentSetup=false;return false;}
        if($this->silentRestore&&$statement==='SET SESSION lock_wait_timeout=3'){$this->silentRestore=false;return false;}
        return parent::exec($statement);
    }
}
$checks=0;$check=static function(bool $ok,string $name)use(&$checks){if(!$ok)throw new RuntimeException('FAIL '.$name);$checks++;};
$root=waitDb();$temp=sys_get_temp_dir().'/uc130-owner-waits-'.bin2hex(random_bytes(6));mkdir($temp,0700);$runtime=$temp.'/private-runtime.php';
$oldEnv=[];foreach(['SIF_ENV','PRISMA_UC130_ENABLED','SIF_UC130_RUNTIME_FILE'] as $name)$oldEnv[$name]=getenv($name);
$connections=[];$observations=[];
try{
    foreach(WAIT_SCHEMAS as $schema){$root->exec('DROP DATABASE IF EXISTS '.$schema);$root->exec('CREATE DATABASE '.$schema);}
    [$sif,$web,$commercial]=array_map('waitDb',WAIT_SCHEMAS);$connections=[$sif,$web,$commercial];
    foreach($connections as $db){$db->exec('SET SESSION innodb_lock_wait_timeout=7');$db->exec('SET SESSION lock_wait_timeout=3');$db->exec('CREATE TABLE synthetic_probe(ID INT PRIMARY KEY,NOTE INT DEFAULT 0)ENGINE=InnoDB');$db->exec('INSERT INTO synthetic_probe VALUES(1,0)');}
    $sif->exec('CREATE TABLE synthetic_staging(ID INT PRIMARY KEY)ENGINE=InnoDB');
    $sif->exec('CREATE TABLE redsys_payment_intent(UUID_INTENT CHAR(36)PRIMARY KEY)ENGINE=InnoDB');
    $web->exec('CREATE TABLE inscripcions(ID INT PRIMARY KEY,IDPAG INT,INDEX(IDPAG))ENGINE=InnoDB');$web->exec('INSERT INTO inscripcions VALUES(1,501)');
    foreach(['curs','aula'] as $table)$web->exec('CREATE TABLE '.$table.'(ID INT PRIMARY KEY)ENGINE=InnoDB');
    foreach(['uc130_payment_handoff','uc130_commercial_group','uc130_commercial_draft','uc130_commercial_line'] as $table)$commercial->exec('CREATE TABLE '.$table.'(ID INT PRIMARY KEY)ENGINE=InnoDB');
    $commercial->exec('CREATE TABLE uc130_membership(ID INT PRIMARY KEY,source_system VARCHAR(30),enrollment_id INT,ended_at DATETIME NULL)ENGINE=InnoDB');
    $key=str_repeat('synthetic-wait-secret-',3);$GLOBALS['uc130_wait_commercial']=$commercial;
    file_put_contents($runtime,"<?php return ['commercial_db'=>\$GLOBALS['uc130_wait_commercial'],'grant_secret'=>str_repeat('synthetic-wait-secret-',3)];\n");
    putenv('SIF_ENV=test');putenv('PRISMA_UC130_ENABLED=1');putenv('SIF_UC130_RUNTIME_FILE='.$runtime);
    $owner=new RedsysCoursePaymentIntentService(new LegacyCourseSnapshotRepository(),new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(),new UuidGenerator()),new RedsysDsOrderGenerator());
    $consumer=new Uc130CourseCheckoutConsumer($owner,$key,1);
    $grant=Uc130CourseCheckoutContext::signGrant(['contract'=>'UC130-OWNER-GRANT-V1','commercial_version'=>1,'expires_at'=>time()+120,
        'company_reference'=>'SYNTHETIC','actor'=>'review','terminal'=>'1','payload_hash'=>str_repeat('a',64),
        'handoff_id'=>'bbbbbbbb-bbbb-4bbb-abbb-bbbbbbbbbbbb','group_id'=>'aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa',
        'consent_uuid'=>'cccccccc-cccc-4ccc-accc-cccccccccccc','checkout_request_id'=>'dddddddd-dddd-4ddd-addd-dddddddddddd'], $key);
    $assertClean=static function(string $name,bool $admissionFree=true)use($connections,$sif,$check):void{
        foreach($connections as $i=>$db){
            $limits=$db->query('SELECT @@SESSION.innodb_lock_wait_timeout AS r,@@SESSION.lock_wait_timeout AS m')->fetch(PDO::FETCH_ASSOC);
            $check((int)$limits['r']===7&&(int)$limits['m']===3,$name.' session'.$i.' limits restored');
            $check(!$db->inTransaction(),$name.' session'.$i.' transaction closed');
        }
        $q=$sif->prepare('SELECT IS_FREE_LOCK(?)');$q->execute([waitName()]);$check(((int)$q->fetchColumn()===1)===$admissionFree,$name.' admission ownership correct');
        $check((int)$sif->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()===0,$name.' no canonical intent created');
    };
    foreach([
        ['consumer-commercial','consumer','metadata',WAIT_SCHEMAS[2],'uc130_payment_handoff'],
        ['consumer-web','consumer','metadata',WAIT_SCHEMAS[1],'inscripcions'],
        ['legacy-commercial','legacy','metadata',WAIT_SCHEMAS[2],'uc130_membership'],
        ['legacy-web','legacy','metadata',WAIT_SCHEMAS[1],'inscripcions'],
        ['legacy-web-row','legacy','row',WAIT_SCHEMAS[1],'inscripcions'],
        ['consumer-busy','consumer','admission',WAIT_SCHEMAS[0],''],
        ['legacy-busy','legacy','admission',WAIT_SCHEMAS[0],'']
    ] as [$name,$kind,$mode,$schema,$table]){
        $prefix=$temp.'/'.$name;$blocker=waitStart($mode,$prefix,$schema,$table);$called=false;$error=null;$start=microtime(true);
        try{
            if($kind==='consumer')$consumer->consume($sif,$web,$commercial,$grant);
            else Guard::withLegacyIdpag($sif,$web,501,function()use(&$called){$called=true;return 'must-not-run';},1);
        }catch(Throwable $e){$error=$e;}
        $elapsed=(microtime(true)-$start)*1000;
        $check($error!==null&&$error->getCode()===503,$name.' blocked source returns REVIEW503; observed '.($error===null?'none':get_class($error).':'.$error->getCode().':'.$error->getMessage()));
        $check($elapsed<2400,$name.'1s bound replaces inherited3s wait');$check(!$called,$name.' never invokes legacy owner callback');
        $assertClean($name,$mode!=='admission');waitFinish($blocker,$prefix);
        $observations[]=['case'=>$name,'elapsed_ms'=>round($elapsed,3),'code'=>$error->getCode(),'callback_entered'=>$called];
    }
    foreach($connections as $i=>$db){
        $name='session-row-'.$i;$prefix=$temp.'/'.$name;$blocker=waitStart('row',$prefix,WAIT_SCHEMAS[$i],'synthetic_probe');$limits=Uc130CheckoutWaitLimits::apply($connections,1);$error=null;$start=microtime(true);
        try{$db->beginTransaction();$db->exec('UPDATE synthetic_probe SET NOTE=NOTE+1 WHERE ID=1');}
        catch(Throwable $e){$error=$e;}finally{if($db->inTransaction())$db->rollBack();$limits->restore();}
        $elapsed=(microtime(true)-$start)*1000;$check($error instanceof PDOException&&(int)($error->errorInfo[1]??0)===1205,$name.' real row wait bounded');
        $check($elapsed<2400,$name.'1s row wait');$assertClean($name);waitFinish($blocker,$prefix);
        $observations[]=['case'=>$name,'elapsed_ms'=>round($elapsed,3),'mysql_error'=>1205];
    }
    // Failed partial setup must restore connections already changed before throwing.
    $failing=new WaitFailurePdo(waitDsn(WAIT_SCHEMAS[2]),'root',getenv('UC130_CHECKOUT_WAIT_MYSQL_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $failing->exec('SET SESSION innodb_lock_wait_timeout=7');$failing->exec('SET SESSION lock_wait_timeout=3');$failing->failSetup=true;$error=null;
    try{Uc130CheckoutWaitLimits::apply([$sif,$failing],1);}catch(Throwable $e){$error=$e;}
    $check($error!==null&&$error->getCode()===503,'partial SET failure fails closed');$assertClean('partial-setup');
    $saved=$failing->query('SELECT @@SESSION.innodb_lock_wait_timeout AS r,@@SESSION.lock_wait_timeout AS m')->fetch(PDO::FETCH_ASSOC);
    $check((int)$saved['r']===7&&(int)$saved['m']===3,'partially configured PDO also restored');
    $failing->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_SILENT);$failing->silentSetup=true;$error=null;
    try{Uc130CheckoutWaitLimits::apply([$sif,$failing],1);}catch(Throwable $e){$error=$e;}
    $check($error!==null&&$error->getCode()===503,'silent-mode SET returning false fails closed');$assertClean('silent-partial-setup');
    $saved=$failing->query('SELECT @@SESSION.innodb_lock_wait_timeout AS r,@@SESSION.lock_wait_timeout AS m')->fetch(PDO::FETCH_ASSOC);
    $check((int)$saved['r']===7&&(int)$saved['m']===3,'silent-mode partial setup restores original values');
    // A rejected business operation retains its original exception and releases all source locks.
    $business=new RuntimeException('Synthetic rejection',409);$error=null;
    try{Guard::withLegacyIdpag($sif,$web,501,fn()=>throw $business,1);}catch(Throwable $e){$error=$e;}
    $check($error===$business,'business error identity preserved');$assertClean('business-rejection');
    // The true owner commits before a simulated SESSION restoration failure.
    // Cleanup logs review but does not convert this known result into a rollback.
    $GLOBALS['uc130_wait_commercial']=$failing;
    $known=Guard::withLegacyIdpag($sif,$web,501,function()use($sif,$failing){
        $sif->beginTransaction();$sif->exec('INSERT INTO synthetic_staging VALUES(1)');$sif->commit();$failing->failRestore=true;return 'KNOWN_OWNER_RESULT';
    },1);
    $check($known==='KNOWN_OWNER_RESULT','known owner result survives injected restore failure');
    $check((int)$sif->query('SELECT COUNT(*) FROM synthetic_staging')->fetchColumn()===1,'native synthetic owner commit remains durable');
    $failing->exec('SET SESSION lock_wait_timeout=3');$GLOBALS['uc130_wait_commercial']=$commercial;$assertClean('known-result');
    $GLOBALS['uc130_wait_commercial']=$failing;
    $known=Guard::withLegacyIdpag($sif,$web,501,function()use($sif,$failing){
        $sif->beginTransaction();$sif->exec('INSERT INTO synthetic_staging VALUES(2)');$sif->commit();$failing->silentRestore=true;return 'KNOWN_SILENT_MODE_RESULT';
    },1);
    $check($known==='KNOWN_SILENT_MODE_RESULT','silent-mode restoration false preserves known owner result');
    $check((int)$sif->query('SELECT COUNT(*) FROM synthetic_staging')->fetchColumn()===2,'both synthetic owner commits stay durable');
    $failing->exec('SET SESSION lock_wait_timeout=3');$GLOBALS['uc130_wait_commercial']=$commercial;$assertClean('known-silent-result');
    $bad=$grant;$bad['signature']=str_repeat('0',64);$error=null;
    try{$consumer->consume($sif,$web,$commercial,$bad);}catch(Throwable $e){$error=$e;}
    $check($error!==null&&$error->getCode()===422,'invalid consumption grant preserves rejection');$assertClean('invalid-grant');
    foreach([0,31] as $bad){
        $error=null;try{new Uc130CourseCheckoutConsumer($owner,$key,$bad);}catch(Throwable $e){$error=$e;}
        $check($error instanceof InvalidArgumentException,'consumer rejects invalid timeout'.$bad);
        $error=null;try{Guard::withLegacyIdpag($sif,$web,501,fn()=>null,$bad);}catch(Throwable $e){$error=$e;}
        $check($error!==null&&$error->getCode()===503,'legacy rejects invalid timeout'.$bad);$assertClean('invalid-timeout'.$bad);
    }
    echo json_encode(['suite'=>'UC130 checkout cross-schema session wait limits','result'=>'PASS','checks'=>$checks,'php'=>PHP_VERSION,
        'mysql'=>$root->getAttribute(PDO::ATTR_SERVER_VERSION),'observations'=>$observations,
        'scope'=>'actual consumer/context/legacy guard/helper and independent MySQL blockers; minimal local schemas; no fiscal snapshot or bank acceptance',
        'partial_setup_restore'=>'PASS','failed_admission_restore'=>'PASS_NO_FOREIGN_LOCK_RELEASE','business_error_preserved'=>'PASS',
        'known_commit_restore_failure'=>'PASS_WITH_INJECTED_PDO_RESTORE_ERROR_OR_FALSE','silent_mode_setup_failure'=>'PASS',
        'invalid_timeout_config'=>'PASS_0_AND_31','no_intents_created'=>true],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),"\n";
}finally{
    foreach($connections as $db)if($db->inTransaction())$db->rollBack();
    foreach(WAIT_SCHEMAS as $schema)$root->exec('DROP DATABASE IF EXISTS '.$schema);
    foreach(glob($temp.'/*')?:[] as $file)unlink($file);rmdir($temp);unset($GLOBALS['uc130_wait_commercial']);
    foreach($oldEnv as $name=>$value)putenv($value===false?$name:$name.'='.$value);
}
