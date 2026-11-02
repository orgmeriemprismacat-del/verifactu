<?php

declare(strict_types=1);
/** Execute: php -n web/tests/uc111_jasom_stage_dispatcher_offline.php. No DB. */
if (class_exists('mysqli',false)) { fwrite(STDERR,"Requires php -n; no tests executed\n"); exit(2); }
if (!class_exists('mysqli',false)) { class mysqli {} }
// Coordinator is loaded only after both fakes are defined; otherwise its
// conditional production includes trigger a fatal class redeclaration.
final class Uc111JasomStageSourceInspector {
    public static array $events=[];
    public static array $values=[];
    public static function inspect(mysqli $db,int $id,string $state='PENDING',?string $token=null): array {
        self::$events[]='read:'.$state;
        $value=array_shift(self::$values);
        if($value instanceof Throwable)throw $value;
        if(!is_array($value))throw new RuntimeException('source gone');
        return $value;
    }
}
final class Uc111JasomStageOutboxDelivery {
    public static array $events=[];
    public static bool $denyClaim=false;
    public static bool $denyAck=false;
    public static bool $denyReview=false;
    public static function claim(mysqli $db,int $id): string {
        self::$events[]='claim';
        if(self::$denyClaim)throw new RuntimeException('claim denied');
        return 'a981d09c-f820-4f54-93aa-e33a17ab2012';
    }
    public static function assertSuccessfulStageResult(array $result): void {
        self::$events[]='validate-ack';
        if(($result['status']??null)!=='PENDING_VALIDATION')throw new RuntimeException('bad reply');
    }
    public static function acknowledge(mysqli $db,int $id,string $token,array $result,int $idpag,?string $commercialHash=null): void {
        if ($idpag!==90) throw new RuntimeException('wrong acknowledged source');
        self::$events[]='ack';if(self::$denyAck)throw new RuntimeException('ack uncertain');
    }
    public static function requireReview(mysqli $db,int $id,string $token,string $code): void {
        self::$events[]='review:'.$code;
        if(self::$denyReview)throw new RuntimeException('review failure');
    }
}
final class Uc111JasomStageSessionGuard {
    public static int $checks=0;
    public static int $failAt=0;
    public static function assertOutsideTransaction(mysqli $db):void {
        ++self::$checks;
        if (self::$checks===self::$failAt)
            throw new RuntimeException('UC111_STAGE_WEB_SESSION_UNTRUSTED',503);
    }
}
final class Uc111JasomEnrollmentFacts {
    public static int $reads=0;
    public static int $changeAt=0;
    public static function witness(mysqli $db,int $id):array {
        ++self::$reads;
        return ['sha256'=>self::$reads===self::$changeAt
            ?str_repeat('b',64):str_repeat('a',64),'idpag'=>90];
    }
}
require dirname(__DIR__).'/app/inc/Uc111JasomStageDispatchCoordinator.php';

final class TrustedStageFixture implements Uc111JasomStageTrustedContextSource {
    public int $calls=0;
    public bool $changed=false;
    public bool $changedAfterPay=false;
    public bool $unavailable=false;
    public bool $unavailableAfterPay=false;
    public function resolve(mysqli $db,int $enrollmentId,int $idpag,string $fingerprint): array {
        ++$this->calls;
        if ($this->unavailable || ($this->unavailableAfterPay&&$this->calls===3)) {
            throw new RuntimeException('identity lookup failed');
        }
        $a=fixture($enrollmentId,$idpag,$fingerprint);
        if($this->changed&&$this->calls===2)$a['person']['party_key']='person:other-verified-registry-key';
        if($this->changedAfterPay&&$this->calls===3)$a['person']['party_key']='person:other-verified-registry-key';
        return $a;
    }
}
final class StageTransportFixture {
    public int $calls=0;
    public bool $failure=false;
    public bool $invalid=false;
    public bool $sourceChangedAfterPay=false;
    public function stageCommitted(int $id,string $person,array $price): array {
        ++$this->calls;
        if($this->failure)throw new RuntimeException('timeout with unknown PAY outcome');
        if($this->invalid)return ['status'=>'FAILED'];
        if($id!==77||$person!=='person:verified-172')throw new RuntimeException('bad trusted context');
        if($this->sourceChangedAfterPay) {
            Uc111JasomStageSourceInspector::$values[0]=[
                'idpag'=>91,'fingerprint'=>hash('sha256','uc111:stage-intent:v1|77|90')
            ];
        }
        return [
            'uuid_operation'=>'a981d09c-f820-4f54-93aa-e33a17ab2013',
            'uuid_validation'=>'a981d09c-f820-4f54-93aa-e33a17ab2014',
            'status'=>'PENDING_VALIDATION','idempotency_reused'=>false,
        ];
    }
}
function canonical(mixed $v):mixed {
    if(!is_array($v))return $v;
    if(array_is_list($v))return array_map('canonical',$v);
    ksort($v,SORT_STRING);
    foreach($v as $k=>$x)$v[$k]=canonical($x);
    return $v;
}
function fixture(int $id=77,int $idpag=90,?string $fp=null):array {
    $fp??=hash('sha256','uc111:stage-intent:v1|77|90');
    $snapshot=[
        'gross_amount'=>'100.00','discount_amount'=>'10.00','net_amount'=>'90.00',
        'price_rule_version'=>'JASOM_TEST_FIXTURE_V1',
        'tax_snapshot'=>['regime'=>'EXEMPT','fiscal_decision_ref'=>'synthetic-unit-test-only'],
        'price_source_ref'=>'FROZEN:WEB:77',
        'fiscal_verification_sha256'=>hash('sha256','synthetic-fiscal-evidence'),
    ];
    $snapshot['frozen_snapshot_sha256']=hash('sha256', 'uc111:approved-fiscal-snapshot:v1|'.json_encode(canonical($snapshot),JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
    return [
        'enrollment_id'=>$id,'idpag'=>$idpag,'event_fingerprint'=>$fp,
        'person'=>[
            'party_key'=>'person:verified-172','authority'=>'VERIFIED_PERSON_DIRECTORY',
            'person_ref'=>'directory:PERSON-172',
            'verification_sha256'=>hash('sha256','synthetic-verified-registry-record'),
        ],'price'=>$snapshot,
    ];
}
$passed=0;
function check(bool $ok,string $desc):void {global $passed;if(!$ok)throw new RuntimeException('FAIL '.$desc);++$passed;}
function denies(callable $fn,string $desc):void {global $passed;try{$fn();}catch(Throwable $e){++$passed;return;}throw new RuntimeException('accepted '.$desc);}
$base=fixture();$fp=$base['event_fingerprint'];
$valid=Uc111JasomStageTrustedContext::validate($base,77,90,$fp);
check($valid['party_key']==='person:verified-172','stable person');
check(count($valid['price'])===8,'price no internal seal');
check(strlen($valid['seal'])===64,'seal format');
check($valid['price']['net_amount']==='90.00','exact money');
$bad=[
 ['enrollment_id'=>78],['idpag'=>91],['event_fingerprint'=>str_repeat('b',64)],
 ['person'=>array_replace($base['person'],['party_key'=>''])],
 ['person'=>array_replace($base['person'],['party_key'=>'dni:12345678X','authority'=>'UNVERIFIED_DNI'])],
 ['person'=>array_replace($base['person'],['verification_sha256'=>'bad'])],
 ['person'=>array_replace($base['person'],['person_ref'=>''])],
 ['person'=>array_replace($base['person'],['authority'=>'MOODLE_USERNAME'])],
 ['price'=>array_replace($base['price'],['gross_amount'=>'99.99'])],
 ['price'=>array_replace($base['price'],['net_amount'=>'89.99'])],
 ['price'=>array_replace($base['price'],['net_amount'=>'9e1'])],
 ['price'=>array_replace($base['price'],['net_amount'=>90.0])],
 ['price'=>array_replace($base['price'],['discount_amount'=>'10.001'])],
 ['price'=>array_replace($base['price'],['tax_snapshot'=>[]])],
 ['price'=>array_replace($base['price'],['tax_snapshot'=>['a']])],
 ['price'=>array_replace($base['price'],['price_source_ref'=>''])],
 ['price'=>array_replace($base['price'],['fiscal_verification_sha256'=>'bad'])],
 ['price'=>array_replace($base['price'],['frozen_snapshot_sha256'=>$fp])],
 ['price'=>array_replace($base['price'],['price_rule_version'=>''])],
 ['extra'=>'browser-supplied'],
];
foreach($bad as $case)denies(static fn()=>Uc111JasomStageTrustedContext::validate(array_replace($base,$case),77,90,$fp),'bad context');
foreach([0,10,90,100] as $v)denies(static fn()=>Uc111JasomStageTrustedContext::validate($base,77,$v,str_repeat('a',64)),'wrong binding');
check(Uc111JasomStageTrustedContext::validate($base,77,90,$fp)['seal']===$valid['seal'],'stable seal');
function resetFixture():void {
    $base=fixture();
    Uc111JasomStageSourceInspector::$values=[
        ['idpag'=>90,'fingerprint'=>$base['event_fingerprint']],
        ['idpag'=>90,'fingerprint'=>$base['event_fingerprint']],
        ['idpag'=>90,'fingerprint'=>$base['event_fingerprint']],
    ];
    Uc111JasomStageSourceInspector::$events=[];
    Uc111JasomStageOutboxDelivery::$events=[];
    Uc111JasomStageOutboxDelivery::$denyClaim=false;
    Uc111JasomStageOutboxDelivery::$denyAck=false;
    Uc111JasomStageOutboxDelivery::$denyReview=false;
    Uc111JasomStageSessionGuard::$checks=0;
    Uc111JasomStageSessionGuard::$failAt=0;
    Uc111JasomEnrollmentFacts::$reads=0;
    Uc111JasomEnrollmentFacts::$changeAt=0;
    putenv('SIF_ENV=test');
    putenv('UC111_STAGE_OUTBOX_DISPATCH_ENABLED=1');
    putenv('SIF_NOVICE_ENROLLMENT_STAGE_ENABLED=1');
}
$db=new mysqli();resetFixture();$source=new TrustedStageFixture();$transport=new StageTransportFixture();
$svc=new Uc111JasomStageDispatchCoordinator($source,$transport);
putenv('UC111_STAGE_OUTBOX_DISPATCH_ENABLED=0');
denies(static fn()=>$svc->dispatch($db,77),'default off');
check($source->calls===0&&$transport->calls===0,'disabled before any work');
resetFixture();putenv('SIF_NOVICE_ENROLLMENT_STAGE_ENABLED=0');
denies(static fn()=>$svc->dispatch($db,77),'remote flag off');
check($source->calls===0,'remote off before work');
resetFixture();putenv('SIF_ENV=production');
$beforeEvents=Uc111JasomStageSourceInspector::$events;
denies(static fn()=>$svc->dispatch($db,77),'production direct dispatcher disabled');
check(Uc111JasomStageSourceInspector::$events===$beforeEvents
    && Uc111JasomStageOutboxDelivery::$events===[]
    && $transport->calls===0,'production denies before reads, claims or PAY');
resetFixture();$result=$svc->dispatch($db,77);
check($result===['ok'=>true,'stage_status'=>'ACKNOWLEDGED'],'happy ack');
check(Uc111JasomStageSessionGuard::$checks===4,'session checked at every boundary');
check(Uc111JasomEnrollmentFacts::$reads===3,'academic source read three times');
check($source->calls===3,'three source resolutions including post-PAY');
check($transport->calls===1,'one send');
check(Uc111JasomStageSourceInspector::$events===['read:PENDING','read:PROCESSING','read:PROCESSING'],'pre/post-PAY read order');
check(Uc111JasomStageOutboxDelivery::$events===['claim','validate-ack','ack'],'transitions');
resetFixture();$source=new TrustedStageFixture();$tx=new StageTransportFixture();
Uc111JasomStageSessionGuard::$failAt=1;
$svc=new Uc111JasomStageDispatchCoordinator($source,$tx);
denies(static fn()=>$svc->dispatch($db,77),'uncommitted session before source');
check(Uc111JasomStageSourceInspector::$events===[]
    && Uc111JasomStageOutboxDelivery::$events===[]
    && $tx->calls===0,'session denial before WEB and PAY');
resetFixture();$source=new TrustedStageFixture();$tx=new StageTransportFixture();
Uc111JasomStageSessionGuard::$failAt=2;
$svc=new Uc111JasomStageDispatchCoordinator($source,$tx);
denies(static fn()=>$svc->dispatch($db,77),'initial resolver left a transaction');
check($source->calls===1 && $tx->calls===0
    && Uc111JasomStageOutboxDelivery::$events===[], 'no claim inside resolver transaction');
resetFixture();$source=new TrustedStageFixture();$tx=new StageTransportFixture();
Uc111JasomStageSessionGuard::$failAt=3;
$svc=new Uc111JasomStageDispatchCoordinator($source,$tx);
denies(static fn()=>$svc->dispatch($db,77),'new transaction before PAY');
check($tx->calls===0
    && Uc111JasomStageOutboxDelivery::$events===['claim','review:SOURCE_CHANGED'],
    'session drift before PAY requires review');
resetFixture();$source=new TrustedStageFixture();$tx=new StageTransportFixture();
Uc111JasomStageSessionGuard::$failAt=4;
$svc=new Uc111JasomStageDispatchCoordinator($source,$tx);
denies(static fn()=>$svc->dispatch($db,77),'transaction before ACK');
check($tx->calls===1
    && Uc111JasomStageOutboxDelivery::$events===['claim','validate-ack','review:NETWORK_OUTCOME_UNKNOWN'],
    'post-PAY session drift never ACKs');
resetFixture();$src=new TrustedStageFixture();$tx=new StageTransportFixture();
Uc111JasomEnrollmentFacts::$changeAt=2;
$svc=new Uc111JasomStageDispatchCoordinator($src,$tx);
denies(static fn()=>$svc->dispatch($db,77),'academic name or price changed before PAY');
check($tx->calls===0 &&
    Uc111JasomStageOutboxDelivery::$events===['claim','review:SOURCE_CHANGED'],
    'source drift pre-PAY never sends');
resetFixture();$src=new TrustedStageFixture();$tx=new StageTransportFixture();
Uc111JasomEnrollmentFacts::$changeAt=3;
$svc=new Uc111JasomStageDispatchCoordinator($src,$tx);
denies(static fn()=>$svc->dispatch($db,77),'academic name or price changed after PAY');
check($tx->calls===1 &&
    Uc111JasomStageOutboxDelivery::$events===['claim','validate-ack','review:SOURCE_CHANGED'],
    'source drift post-PAY never ACKs');
resetFixture();$source=new TrustedStageFixture();$source->unavailable=true;$tx=new StageTransportFixture();$svc=new Uc111JasomStageDispatchCoordinator($source,$tx);
denies(static fn()=>$svc->dispatch($db,77),'unavailable authority');
check(Uc111JasomStageOutboxDelivery::$events===[]&&$tx->calls===0,'no claim before proof');
resetFixture();$src=new TrustedStageFixture();$src->changed=true;$tx=new StageTransportFixture();$svc=new Uc111JasomStageDispatchCoordinator($src,$tx);
denies(static fn()=>$svc->dispatch($db,77),'context changed');
check(Uc111JasomStageOutboxDelivery::$events===['claim','review:SOURCE_CHANGED'],'context change review');
check($tx->calls===0,'no send on context race');
resetFixture();$src=new TrustedStageFixture();$tx=new StageTransportFixture();$tx->failure=true;$svc=new Uc111JasomStageDispatchCoordinator($src,$tx);
denies(static fn()=>$svc->dispatch($db,77),'network uncertain');
check(Uc111JasomStageOutboxDelivery::$events===['claim','review:NETWORK_OUTCOME_UNKNOWN'],'timeout review');
resetFixture();$src=new TrustedStageFixture();$tx=new StageTransportFixture();$tx->invalid=true;$svc=new Uc111JasomStageDispatchCoordinator($src,$tx);
denies(static fn()=>$svc->dispatch($db,77),'untrusted response');
check(Uc111JasomStageOutboxDelivery::$events===['claim','validate-ack','review:PAY_RESULT_UNTRUSTED'],'bad reply review');
resetFixture();$src=new TrustedStageFixture();$tx=new StageTransportFixture();$svc=new Uc111JasomStageDispatchCoordinator($src,$tx);
Uc111JasomStageOutboxDelivery::$denyAck=true;
denies(static fn()=>$svc->dispatch($db,77),'ack uncertain');
check(Uc111JasomStageOutboxDelivery::$events===['claim','validate-ack','ack','review:NETWORK_OUTCOME_UNKNOWN'],'ack uncertain review');
// PAY already accepted staging, but WEB source or identity changes before ACK.
// The result is not discarded and no second POST is attempted: manual review.
resetFixture();$src=new TrustedStageFixture();$src->changedAfterPay=true;$tx=new StageTransportFixture();$svc=new Uc111JasomStageDispatchCoordinator($src,$tx);
denies(static fn()=>$svc->dispatch($db,77),'verified person changed after PAY');
check($src->calls===3&&$tx->calls===1,'post-PAY drift after one transport');
check(Uc111JasomStageOutboxDelivery::$events===['claim','validate-ack','review:SOURCE_CHANGED'],'post-PAY identity mismatch never ACKs');
resetFixture();$src=new TrustedStageFixture();$tx=new StageTransportFixture();$tx->sourceChangedAfterPay=true;$svc=new Uc111JasomStageDispatchCoordinator($src,$tx);
denies(static fn()=>$svc->dispatch($db,77),'enrollment mutated during PAY request');
check($tx->calls===1,'one PAY request even on source drift');
check(Uc111JasomStageOutboxDelivery::$events===['claim','validate-ack','review:SOURCE_CHANGED'],'post-PAY enrollment drift requires review');
resetFixture();$src=new TrustedStageFixture();$src->unavailableAfterPay=true;$tx=new StageTransportFixture();$svc=new Uc111JasomStageDispatchCoordinator($src,$tx);
denies(static fn()=>$svc->dispatch($db,77),'source resolver unavailable after PAY');
check($tx->calls===1,'no retry after losing authority');
check(Uc111JasomStageOutboxDelivery::$events===['claim','validate-ack','review:SOURCE_CHANGED'],'post-PAY resolver failure blocks ACK');

resetFixture();$src=new TrustedStageFixture();$tx=new StageTransportFixture();$svc=new Uc111JasomStageDispatchCoordinator($src,$tx);
Uc111JasomStageSourceInspector::$values[1]=['idpag'=>91,'fingerprint'=>$fp];
denies(static fn()=>$svc->dispatch($db,77),'source changed after claim');
check(Uc111JasomStageOutboxDelivery::$events===['claim','review:SOURCE_CHANGED'],'source race review');
resetFixture();Uc111JasomStageOutboxDelivery::$denyClaim=true;$src=new TrustedStageFixture();$tx=new StageTransportFixture();$svc=new Uc111JasomStageDispatchCoordinator($src,$tx);
denies(static fn()=>$svc->dispatch($db,77),'claim conflict');
check($tx->calls===0,'no send when claim is lost');
resetFixture();Uc111JasomStageOutboxDelivery::$denyReview=true;$src=new TrustedStageFixture();$src->changed=true;$tx=new StageTransportFixture();$svc=new Uc111JasomStageDispatchCoordinator($src,$tx);
denies(static fn()=>$svc->dispatch($db,77),'review unavailable');
check($tx->calls===0,'review fail safe');
denies(static fn()=>new Uc111JasomStageDispatchCoordinator(new TrustedStageFixture(),new stdClass()),'wrong stage transport');
echo "UC111 HMAC staging dispatch contract: $passed PASS / 0 FAIL, no DB/network.\n";
