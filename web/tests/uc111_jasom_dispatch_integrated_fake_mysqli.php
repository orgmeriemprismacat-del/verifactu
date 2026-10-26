<?php

declare(strict_types=1);
/**
 * Real #1109 inspector, CAS delivery, and dispatcher wired together against a
 * deterministic MySQL statement emulator, with an approved-context stub and
 * a PAY transport stub. NO actual MySQL, HMAC, HTTP, SMTP, or fiscal mutation.
 * Run php -n web/tests/uc111_jasom_dispatch_integrated_fake_mysqli.php
 */
if (class_exists('mysqli',false)) { fwrite(STDERR,"Requires php -n\n"); exit(2); }
if (!class_exists('mysqli',false)) {
class mysqli {
    public string $state='PENDING';
    public ?string $token=null;
    public int $attempts=0;
    public bool $changedAfterClaim=false;
    public bool $failClaim=false;
    public bool $failAck=false;
    public bool $failReview=false;
    public bool $badFingerprint=false;
    public bool $noviceApproved=false;
    public array $sql=[];
    public array $statements=[];
    public function prepare(string $sql): MockUc111Statement|false {
        $this->sql[]=$sql;
        $stmt=new MockUc111Statement($this,$sql);
        $this->statements[]=$stmt;
        return $stmt;
    }
}
}
final class MockUc111Statement {
    public int $num_rows=1;
    public int $affected_rows=0;
    public bool $closed=false;
    public array $inputs=[];
    private array $output=[];
    private bool $fetched=false;
    public function __construct(private mysqli $db,private string $sql) {}
    public function bind_param(string $types,&...$values):bool {
        $this->inputs=['types'=>$types,'values'=>$values];return true;
    }
    public function store_result():bool {
        $this->num_rows=str_contains($this->sql,'SELECT o.SOURCE_KIND')?1:0;
        return true;
    }
    public function bind_result(&...$refs):bool {
        foreach($refs as &$r)$this->output[]=&$r;
        return true;
    }
    public function execute():bool {
        if(str_contains($this->sql,"SET STATUS='PROCESSING'")) {
            $this->affected_rows=$this->db->failClaim?0:1;
            if($this->affected_rows===1){
                $this->db->state='PROCESSING';$this->db->token=$this->inputs['values'][0];$this->db->attempts++;
            }
        }elseif(str_contains($this->sql,"SET STATUS='ACKNOWLEDGED'")){
            $this->affected_rows=$this->db->failAck?0:1;
            if($this->affected_rows===1){$this->db->state='ACKNOWLEDGED';$this->db->token=null;}
        }elseif(str_contains($this->sql,"SET STATUS='REVIEW_REQUIRED'")){
            $this->affected_rows=$this->db->failReview?0:1;
            if($this->affected_rows===1){$this->db->state='REVIEW_REQUIRED';$this->db->token=null;}
        }
        return true;
    }
    public function fetch():?bool {
        if($this->fetched)return null;
        $this->fetched=true;
        if(!str_contains($this->sql,'SELECT o.SOURCE_KIND'))return null;
        $idpag=($this->db->changedAfterClaim&&$this->db->state==='PROCESSING')?91:90;
        $digest=hash('sha256','uc111:stage-intent:v1|77|90');
        if($this->db->badFingerprint)$digest=str_repeat('b',64);
        $row=[
            'INSCRIPCIO','77','NOVICE_JASOM_STAGE_REQUESTED',$digest,
            $this->db->state,$this->db->token,null,$this->db->attempts,
            'JASOM',$idpag,'0',$this->db->noviceApproved?1:0,
            'CURS','COMMITTED',90,
        ];
        foreach($row as $i=>$value)$this->output[$i]=$value;
        return true;
    }
    public function close():void {$this->closed=true;}
}
// The real transaction guard has its own fixture against the actual class.
// The coordinator fixture injects failures at each of its four boundaries.
final class Uc111JasomStageSessionGuard {
    public static int $checks=0;
    public static int $failAt=0;
    public static int $failFrom=0;
    public static function assertOutsideTransaction(mysqli $db):void {
        ++self::$checks;
        if (self::$checks===self::$failAt || (self::$failFrom>0 && self::$checks>=self::$failFrom))
            throw new RuntimeException('UC111_STAGE_WEB_SESSION_UNTRUSTED',503);
    }
}
// Deterministic witness of persisted academic facts; real SQL reader is
// independently covered by uc111_jasom_enrollment_facts_fake_mysqli.php.
final class Uc111JasomEnrollmentFacts {
    public static int $reads=0;
    public static int $changeAt=0;
    public static function witness(mysqli $db,int $id):array {
        ++self::$reads;
        return ['sha256'=>self::$reads===self::$changeAt
            ?str_repeat('b',64):str_repeat('a',64),'idpag'=>90];
    }
}
require dirname(__DIR__).'/inc/Uc111JasomStageDispatchCoordinator.php';
function sortAll(mixed $v):mixed {
    if(!is_array($v))return $v;
    if(array_is_list($v))return array_map('sortAll',$v);
    ksort($v,SORT_STRING);foreach($v as $k=>$value)$v[$k]=sortAll($value);return $v;
}
function trusted(int $id,int $idpag,string $eventFingerprint):array {
    $price=[
        'gross_amount'=>'100.00','discount_amount'=>'10.00','net_amount'=>'90.00',
        'price_rule_version'=>'JASOM_SYNTHETIC_OFFLINE_V1',
        'tax_snapshot'=>['regime'=>'EXEMPT','fiscal_authority'=>'OFFLINE_NOT_APPROVED'],
        'price_source_ref'=>'FROZEN:OFFLINE:77',
        'fiscal_verification_sha256'=>hash('sha256','offline-only'),
    ];
    $price['frozen_snapshot_sha256']=hash('sha256','uc111:approved-fiscal-snapshot:v1|'.json_encode(sortAll($price),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
    return [
        'enrollment_id'=>$id,'idpag'=>$idpag,'event_fingerprint'=>$eventFingerprint,
        'person'=>[
            'authority'=>'VERIFIED_PERSON_DIRECTORY','party_key'=>'person:verified-172',
            'person_ref'=>'directory:PERSON-172',
            'verification_sha256'=>hash('sha256','synthetic registry proof'),
        ],'price'=>$price,
    ];
}
final class TrustedContextFake implements Uc111JasomStageTrustedContextSource {
    public int $calls=0;
    public bool $unavailable=false;
    public bool $changeSecond=false;
    public bool $changeThird=false;
    public function resolve(mysqli $db,int $enrollmentId,int $idpag,string $eventFingerprint):array {
        ++$this->calls;
        if($this->unavailable)throw new RuntimeException('no authority');
        $ctx=trusted($enrollmentId,$idpag,$eventFingerprint);
        if($this->changeSecond&&$this->calls===2)$ctx['person']['party_key']='person:verified-but-different';
        if($this->changeThird&&$this->calls===3)$ctx['person']['party_key']='person:verified-but-different';
        return $ctx;
    }
}
final class StageClientFake {
    public int $calls=0;
    public bool $timeout=false;
    public bool $untrusted=false;
    public bool $changeSourceAfterPay=false;
    public ?mysqli $dbForMutation=null;
    public function stageCommitted(int $id,string $person,array $price):array {
        ++$this->calls;
        if($this->timeout)throw new RuntimeException('HTTP outcome unknown');
        if($this->untrusted)return ['status'=>'FAILED'];
        if($id!==77||$person!=='person:verified-172')throw new RuntimeException('unexpected caller');
        if($this->changeSourceAfterPay && $this->dbForMutation!==null) {
            $this->dbForMutation->noviceApproved=true;
        }
        return [
            'uuid_operation'=>'a981d09c-f820-4f54-93aa-e33a17ab2013',
            'uuid_validation'=>'a981d09c-f820-4f54-93aa-e33a17ab2014',
            'status'=>'PENDING_VALIDATION','idempotency_reused'=>false,
        ];
    }
}
$passed=0;
function yes(bool $x,string $msg):void {global $passed;if(!$x)throw new RuntimeException('FAILED '.$msg);++$passed;}
function denied(callable $fn,string $msg):void {global $passed;try{$fn();}catch(Throwable $e){++$passed;return;}throw new RuntimeException('Unexpected acceptance '.$msg);}
function resetRun():void {putenv('SIF_ENV=test');putenv('UC111_STAGE_OUTBOX_DISPATCH_ENABLED=1');putenv('SIF_NOVICE_ENROLLMENT_STAGE_ENABLED=1');Uc111JasomStageSessionGuard::$checks=0;Uc111JasomStageSessionGuard::$failAt=0;Uc111JasomStageSessionGuard::$failFrom=0;Uc111JasomEnrollmentFacts::$reads=0;Uc111JasomEnrollmentFacts::$changeAt=0;}
// The public BatchProcessor has a DEV/TEST guard, but a direct caller can
// instantiate this coordinator. Both entrypoints must reject non-test env
// before source/authority/claim, never send a signed PAY request.
foreach (['production','preproduction','local','', 'TEST'] as $environment) {
    resetRun();putenv('SIF_ENV='.$environment);
    $db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
    $sut=new Uc111JasomStageDispatchCoordinator($source,$client);
    try {
        $sut->dispatch($db,77);
        throw new RuntimeException('unexpected direct dispatch accepted');
    } catch (RuntimeException $denial) {
        yes($denial->getMessage()==='UC111_STAGE_DISPATCH_DISABLED'
            && $denial->getCode()===503,'invalid environment rejects direct dispatch');
    }
    yes($db->sql===[] && $source->calls===0 && $client->calls===0,
        'invalid environment never queries WEB or contacts PAY');
}
// An unset environment must reject direct calls even if both flags are enabled.
resetRun();putenv('SIF_ENV');
$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'missing environment');
yes($db->sql===[] && $source->calls===0 && $client->calls===0,
    'unset environment never reads WEB or contacts PAY');
// Explicit DEV is allowed, using the same guarded fake and no real transport.
resetRun();putenv('SIF_ENV=development');
$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
yes($sut->dispatch($db,77)===['ok'=>true,'stage_status'=>'ACKNOWLEDGED'],
    'development direct dispatch remains available only with both flags');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
$result=$sut->dispatch($db,77);
yes($result===['ok'=>true,'stage_status'=>'ACKNOWLEDGED'],'happy ACK');
yes($db->state==='ACKNOWLEDGED'&&$db->token===null,'DB terminal');
yes($source->calls===3&&$client->calls===1,'three authority reads, one PAY call');
yes(Uc111JasomStageSessionGuard::$checks===4,'four clean-session checks before read, claim, PAY and ACK');
yes(Uc111JasomEnrollmentFacts::$reads===3,'three academic witnesses before and after PAY');
yes(count($db->sql)===7,'five source reads two CAS updates');
yes(count(array_filter($db->sql,static fn($s)=>str_contains($s,'SELECT o.SOURCE_KIND')))===5,'source reads');
yes(array_reduce($db->statements,static fn($a,$st)=>$a&&$st->closed,true),'all statements closed');
// If the connection is untrusted, a direct dispatch cannot rely on a
// caller's claim that a prior WEB transaction has committed.
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
Uc111JasomStageSessionGuard::$failAt=1;
denied(static fn()=>(new Uc111JasomStageDispatchCoordinator($source,$client))->dispatch($db,77),'session guard before source');
yes($db->sql===[]&&$source->calls===0&&$client->calls===0,'bad session before any SQL or PAY');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
Uc111JasomStageSessionGuard::$failAt=2;
denied(static fn()=>(new Uc111JasomStageDispatchCoordinator($source,$client))->dispatch($db,77),'transaction opened by initial resolver');
yes($db->state==='PENDING'&&$db->attempts===0&&$source->calls===1&&$client->calls===0,
    'initial resolver cannot create an uncommitted claim');
yes(count($db->sql)===1,'no mutation before clean-session proof');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
Uc111JasomStageSessionGuard::$failFrom=3;
denied(static fn()=>(new Uc111JasomStageDispatchCoordinator($source,$client))->dispatch($db,77),'persistent transaction after claim');
yes($db->state==='PROCESSING'&&$db->token!==null&&$client->calls===0,
    'committed claim stays non-retryable without pretending review committed');
yes(!array_filter($db->sql,static fn($s)=>str_contains($s,"SET STATUS='REVIEW_REQUIRED'")),
    'no review write inside untrusted transaction');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
Uc111JasomStageSessionGuard::$failAt=3;
denied(static fn()=>(new Uc111JasomStageDispatchCoordinator($source,$client))->dispatch($db,77),'transaction opened during source checks');
yes($db->state==='REVIEW_REQUIRED'&&$client->calls===0,'pre-PAY session change reviewed, no send');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
Uc111JasomStageSessionGuard::$failAt=4;
denied(static fn()=>(new Uc111JasomStageDispatchCoordinator($source,$client))->dispatch($db,77),'transaction opened after PAY');
yes($db->state==='REVIEW_REQUIRED'&&$client->calls===1,'post-PAY transaction drift never ACKs');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
Uc111JasomEnrollmentFacts::$changeAt=2;
denied(static fn()=>(new Uc111JasomStageDispatchCoordinator($source,$client))->dispatch($db,77),'legacy academic facts changed before PAY');
yes($db->state==='REVIEW_REQUIRED'&&$client->calls===0,
    'academic drift before PAY requires review and zero transport');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();
Uc111JasomEnrollmentFacts::$changeAt=3;
denied(static fn()=>(new Uc111JasomStageDispatchCoordinator($source,$client))->dispatch($db,77),'legacy academic facts changed after PAY');
yes($db->state==='REVIEW_REQUIRED'&&$client->calls===1,
    'academic drift after PAY requires review and never ACK');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$source->unavailable=true;$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'not verified');
yes($db->state==='PENDING'&&$client->calls===0,'no send before authority');
resetRun();$db=new mysqli();$db->badFingerprint=true;$source=new TrustedContextFake();$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'bad event fingerprint');
yes($db->state==='PENDING'&&$client->calls===0,'bad origin no send');
resetRun();$db=new mysqli();$db->noviceApproved=true;$source=new TrustedContextFake();$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'already validated');
yes($db->state==='PENDING'&&$client->calls===0,'secretary state not silently restaged');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$source->changeSecond=true;$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'identity revoked between checks');
yes($db->state==='REVIEW_REQUIRED'&&$client->calls===0,'identity drift review');
// Post-PAY drift must not produce ACK even when PAY responded success.
resetRun();$db=new mysqli();$source=new TrustedContextFake();$source->changeThird=true;$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'identity revoked after PAY response');
yes($db->state==='REVIEW_REQUIRED'&&$client->calls===1&&$source->calls===3,'post-PAY identity change is review, never ACK');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();$client->dbForMutation=$db;$client->changeSourceAfterPay=true;$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'WEB novice state changed during PAY');
yes($db->state==='REVIEW_REQUIRED'&&$client->calls===1,'post-PAY WEB drift requires review without resend');
resetRun();$db=new mysqli();$db->changedAfterClaim=true;$source=new TrustedContextFake();$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'source changed after claim');
yes($db->state==='REVIEW_REQUIRED'&&$client->calls===0,'source drift review no send');
resetRun();$db=new mysqli();$db->failClaim=true;$source=new TrustedContextFake();$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'claim conflict');
yes($db->state==='PENDING'&&$client->calls===0,'claim conflict no send');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();$client->timeout=true;$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'remote timeout');
yes($db->state==='REVIEW_REQUIRED','timeout manual review');
resetRun();$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();$client->untrusted=true;$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'remote response invalid');
yes($db->state==='REVIEW_REQUIRED','remote invalid response review');
resetRun();$db=new mysqli();$db->failAck=true;$source=new TrustedContextFake();$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'ACK uncertain');
yes($db->state==='REVIEW_REQUIRED','ack failure manual review');
resetRun();$db=new mysqli();$db->failReview=true;$source=new TrustedContextFake();$source->changeSecond=true;$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'review failure');
yes($db->state==='PROCESSING'&&$client->calls===0,'review failure remains claimed');
putenv('UC111_STAGE_OUTBOX_DISPATCH_ENABLED=0');$db=new mysqli();$source=new TrustedContextFake();$client=new StageClientFake();$sut=new Uc111JasomStageDispatchCoordinator($source,$client);
denied(static fn()=>$sut->dispatch($db,77),'default OFF');
yes($db->sql===[]&&$source->calls===0&&$client->calls===0,'default off before SQL');
echo "UC111 integrated fake-mysqli coordinator: {$passed} PASS / 0 FAIL; no real DB, HTTP, HMAC.\n";
