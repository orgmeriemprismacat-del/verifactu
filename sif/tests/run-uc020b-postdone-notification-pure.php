<?php

declare(strict_types=1);

/** Exact real production coordinator with PDO doubles; no DB, HTTP or mail. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require dirname(__DIR__).'/src/Exception/SifException.php';
require dirname(__DIR__).'/src/Service/SensitiveDiscountProjectionCoordinator.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountProjectionCoordinator as Coordinator;

final class PostDoneDb extends PDO {
    public bool $active = false;
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
}
const REQ = 'uc020b:business:request:1';
const CASE_ID = '22222222-2222-4222-8222-222222222222';
const NOTICE_ID = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$pass=0;$fail=0;
function expect(bool $value,string $name):void {
    global $pass,$fail;
    if($value){++$pass;echo '[PASS] '.$name.PHP_EOL;}
    else{++$fail;fwrite(STDERR,'[FAIL] '.$name.PHP_EOL);}
}
function blocked(int $status,callable $call,string $name):void {
    try{$call();expect(false,$name);}catch(SifException $e){expect($e->getCode()===$status,$name);}catch(Throwable $e){expect(false,$name.' unexpected '.$e::class);}
}
function coordinator(array &$events,?Closure $notice=null,?array $badFinalizer=null,bool $webReceipt=true):Coordinator {
    return new Coordinator(
        static fn(PDO $sif,string $actor,string $id,array $proposal):array=>[
            'request_id'=>$id,'status'=>'WAITING_RECONFIRMATION','requires_reconfirmation'=>true,
            'idempotency_reused'=>false,'web_applied'=>false,'payment_enabled'=>false],
        static fn(PDO $sif,string $actor,string $id,array $proposal,string $proof,DateTimeImmutable $at):array=>[
            'request_id'=>$id,'status'=>'READY_FOR_WEB',
            'idempotency_reused'=>false,'web_applied'=>false,'payment_enabled'=>false],
        static function(PDO $sif,PDO $web,string $actor,string $id,array $proposal)use(&$events,$webReceipt):array {
            $events[]='web';
            return ['request_id'=>$id,'status'=>'WEB_APPLIED_AWAITING_SIF','idempotency_reused'=>false,
                'web_applied'=>true,'payment_enabled'=>false,'receipt'=>['committed'=>$webReceipt]];
        },
        static function(PDO $sif,PDO $web,string $actor,string $id)use(&$events,$badFinalizer):array {
            $events[]='finalize';
            return $badFinalizer??['request_id'=>$id,'uuid_validation'=>CASE_ID,'status'=>'DONE','idempotency_reused'=>false,
                'web_applied'=>true,'payment_enabled'=>false];
        },$notice
    );
}
function notice(array &$events,array $changes=[],bool $throw=false):Closure {
    return static function(PDO $sif,PDO $web,string $actor,string $id)use(&$events,$changes,$throw):array {
        $events[]='notify';
        if($throw) throw new RuntimeException('sensitive failed delivery diagnostics');
        return array_replace([
            'request_id'=>$id,'uuid_validation'=>CASE_ID,'uuid_notification'=>NOTICE_ID,'status'=>'PENDING',
            'idempotency_reused'=>false,'delivery_performed'=>false,
            'payment_enabled'=>false,'recipient'=>'private@example.test',
            'personal_cause'=>'DO_NOT_ECHO'], $changes);
    };
}
$sif=new PostDoneDb();$web=new PostDoneDb();$events=[];
$plain=coordinator($events);
$result=$plain->complete($sif,$web,'operator',REQ,[]);
expect(array_keys($result)===['request_id','uuid_validation','status','idempotency_reused','web_applied','payment_enabled'], 'without optional service DONE contract preserves an explicit request binding');
expect($events===['web','finalize'],'no default notification side effect');
$events=[];$withNotice=coordinator($events,notice($events));
$result=$withNotice->complete($sif,$web,'operator',REQ,[]);
expect($events===['web','finalize','notify'],'notification enqueued only after finalizer DONE');
expect($result['notification_recorded']===true && $result['notification_delivery_performed']===false,'queued is distinct from delivered');
expect($result['payment_enabled']===false && !isset($result['recipient']) && !isset($result['personal_cause']) && !isset($result['uuid_notification']),'no sensitive outbox metadata leaked');
$events=[];$result=coordinator($events,notice($events))->reconcile($sif,$web,'operator',REQ);
expect($events===['finalize','notify'],'reconciliation never retries WEB CAS');
expect($result['notification_recorded']===true,'reconciled notification is recorded');
$events=[];$failedQueue=coordinator($events,notice($events,[],true));
try{$failedQueue->complete($sif,$web,'operator',REQ,[]);expect(false,'failed queue must not produce successful response');}
catch(SifException $e){expect($e->getCode()===409&&!str_contains($e->getMessage(),'sensitive'), 'post-commit queue failure yields generic 409');
expect($e->getPrevious() instanceof RuntimeException && $e->getPrevious()->getMessage()==='sensitive failed delivery diagnostics', 'internal previous failure retained without public reason');}
expect($events===['web','finalize','notify'],'queue failure cannot undo or repeat WEB commit');
$events=[];$uncertain=coordinator($events,notice($events,[],true));blocked(409,fn()=>$uncertain->reconcile($sif,$web,'operator',REQ),'reconcile after uncertain queue still fails closed');
expect($events===['finalize','notify'],'failed reconciliation never writes WEB');
foreach([
    ['uuid_notification'=>'invalid'],['status'=>''],['idempotency_reused'=>'true'],
    ['delivery_performed'=>true],['payment_enabled'=>true],['notification_sent'=>true,'delivery_performed'=>true],
] as $case) {
    $events=[];$broken=coordinator($events,notice($events,$case));blocked(409,fn()=>$broken->reconcile($sif,$web,'operator',REQ),'outbox confirmation contract rejects malformed '.array_key_first($case));
    expect($events===['finalize','notify'],'bad outbox reply does not repeat WEB');
}
$events=[];$bad=['uuid_validation'=>'bad','status'=>'DONE','idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>false];
$invalid=coordinator($events,notice($events),$bad);blocked(409,fn()=>$invalid->reconcile($sif,$web,'operator',REQ),'bad finalized validation cannot enqueue');
expect($events===['finalize'],'invalid finalizer prevents queue execution');
$events=[];$missing=coordinator($events,notice($events),null,false);blocked(409,fn()=>$missing->complete($sif,$web,'operator',REQ,[]),'uncommitted WEB receipt prevents finalizer/notification');
expect($events===['web'],'uncommitted WEB stage short-circuits both SIF and outbox');
$events=[];$sif->active=true;blocked(409,fn()=>coordinator($events,notice($events))->complete($sif,$web,'operator',REQ,[]),'external SIF transaction blocked');
expect($events===[],'external transaction prevents side effects');$sif->active=false;
$events=[];$web->active=true;blocked(409,fn()=>coordinator($events,notice($events))->reconcile($sif,$web,'operator',REQ),'external WEB transaction blocked');
expect($events===[],'external WEB transaction prevents any service');$web->active=false;
$events=[];blocked(422,fn()=>coordinator($events,notice($events))->reconcile($sif,$web,'','invalid'), 'invalid actor and request rejected');
expect($events===[],'invalid identity triggers no service calls');
$events=[];$retryOnce=false;$retry=static function(PDO $sif,PDO $web,string $actor,string $id)use(&$events,&$retryOnce):array {
    $events[]='notify';if(!$retryOnce){$retryOnce=true;throw new RuntimeException('uncertain');}
    return ['request_id'=>$id,'uuid_validation'=>CASE_ID,'uuid_notification'=>NOTICE_ID,'status'=>'PENDING','idempotency_reused'=>true,'delivery_performed'=>false,'payment_enabled'=>false];
};
$c=coordinator($events,$retry);
blocked(409,fn()=>$c->complete($sif,$web,'operator',REQ,[]),'initial post-DONE uncertain enqueue');
$result=$c->reconcile($sif,$web,'operator',REQ);
expect($result['notification_recorded']===true && $result['payment_enabled']===false,'idempotent reconciling a committed outbox succeeds');
expect($events===['web','finalize','notify','finalize','notify'],'failed queue recovered without replaying WEB');
$events=[];$noticeOnly=coordinator($events,notice($events));
$res=$noticeOnly->reconcileNotification($sif,$web,'operator',REQ);
expect($events===['notify'],'post-DONE notification reconciliation skips both WEB and price finalizer');
expect($res===['request_id'=>REQ,'uuid_validation'=>CASE_ID,'status'=>'NOTIFICATION_RECORDED','notification_recorded'=>true,'notification_delivery_performed'=>false,'payment_enabled'=>false],'notification-only response is restricted and does not claim mail delivered');
$events=[];$withoutNotice=coordinator($events);
blocked(503,fn()=>$withoutNotice->reconcileNotification($sif,$web,'operator',REQ),'notification-only recovery requires explicitly configured outbox');
expect($events===[],'missing outbox has no effects');
$events=[];$notDone=coordinator($events,notice($events),['status'=>'PENDING','uuid_validation'=>CASE_ID,'idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>false]);
$notDone->reconcileNotification($sif,$web,'operator',REQ);
expect($events===['notify'],'notification-only recovery does not borrow a possibly blocked payment finalizer');
$events=[];$badNotice=coordinator($events,notice($events,[],true));
blocked(409,fn()=>$badNotice->reconcileNotification($sif,$web,'operator',REQ),'notification-only recovery propagates uncertain outbox as 409');
expect($events===['notify'],'failed notification-only recovery never runs WEB or finalize');
$events=[];$web->active=true;
blocked(409,fn()=>$noticeOnly->reconcileNotification($sif,$web,'operator',REQ),'notification-only recovery refuses external WEB transaction');
$web->active=false;
$events=[];
blocked(422,fn()=>$noticeOnly->reconcileNotification($sif,$web,'','invalid'),'notification-only recovery validates actor and request');
expect($events===[],'invalid recovery identity does not invoke notifier');
foreach([['request_id'=>null],['request_id'=>'other:request:99'],['uuid_validation'=>null],['uuid_validation'=>'44444444-4444-4444-8444-444444444444']] as $bad){
    $events=[];
    $boundSubject=coordinator($events,notice($events,$bad));
    blocked(409,fn()=>$boundSubject->reconcile($sif,$web,'operator',REQ),'outbox result must bind request and completed case');
    expect($events===['finalize','notify'],'mismatched outbox confirmation never repeats WEB CAS');
}
$events=[];
$boundSubject=coordinator($events,notice($events,['request_id'=>'other:request:99']));
blocked(409,fn()=>$boundSubject->reconcileNotification($sif,$web,'operator',REQ),'notification-only recovery refuses foreign request result');
expect($events===['notify'],'notification-only binding failure never calls price finalizer');

echo "UC020b post-DONE outbox coordinator: $pass PASS / $fail FAIL".PHP_EOL;
exit($fail?1:0);
