<?php

declare(strict_types=1);

// Minimal adapters model the existing four service signatures. The coordinator
// itself, not an imitation of its implementation, is loaded and executed.
namespace Prisma\Sif\Service {
    final class SensitiveDiscountProjectionJournal {
        public function prepare(\PDO $db, string $actor, string $requestId, array $proposal, bool $requireExisting = false): array {
            $GLOBALS['events'][] = 'actual-journal';
            return ['request_id'=>$requestId,'status'=>'WAITING_RECONFIRMATION', 'requires_reconfirmation'=>true,
                'idempotency_reused'=>false,'web_applied'=>false,'payment_enabled'=>false];
        }
    }
    final class SensitiveDiscountProjectionReconfirmation {
        public function acknowledge(\PDO $db,string $actor,string $requestId,array $proposal,string $proof,\DateTimeImmutable $now):array {
            $GLOBALS['events'][]='actual-confirm';
            return ['request_id'=>$requestId,'status'=>'READY_FOR_WEB',
                'idempotency_reused'=>false,'web_applied'=>false,'payment_enabled'=>false];
        }
    }
    final class SensitiveDiscountWebProjectionWriter {
        public function apply(\PDO $sif,\PDO $web,string $actor,string $requestId,array $proposal):array {
            $GLOBALS['events'][]='actual-web';
            return ['request_id'=>$requestId,'status'=>'WEB_APPLIED_AWAITING_SIF','idempotency_reused'=>false,
                'web_applied'=>true,'payment_enabled'=>false,'receipt'=>['committed'=>true]];
        }
    }
    final class SensitiveDiscountNeutralNotificationOutboxService {
        public bool $fail=false;
        public array $reply=[
            'uuid_notification'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'status'=>'PENDING','idempotency_reused'=>false,
            'delivery_performed'=>false,'payment_enabled'=>false,
        ];
        public function enqueue(\PDO $sif,\PDO $web,string $actor,string $requestId):array {
            $GLOBALS['events'][]='actual-notify';
            if ($this->fail) throw new \RuntimeException('Fake post-commit outbox uncertainty');
            return $this->reply+['request_id'=>$requestId,'uuid_validation'=>'22222222-2222-4222-8222-222222222222'];
        }
    }
    final class SensitiveDiscountProjectionFinalizer {
        public function finalize(\PDO $sif,\PDO $web,string $actor,string $requestId):array {
            $GLOBALS['events'][]='actual-finalize';
            return ['request_id'=>$requestId,'uuid_validation'=>'22222222-2222-4222-8222-222222222222','status'=>'DONE','idempotency_reused'=>false,
                'web_applied'=>true,'payment_enabled'=>false];
        }
    }
}

namespace {
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountProjectionCoordinator as Coordinator;
use Prisma\Sif\Service\SensitiveDiscountProjectionJournal;
use Prisma\Sif\Service\SensitiveDiscountProjectionReconfirmation;
use Prisma\Sif\Service\SensitiveDiscountWebProjectionWriter;
use Prisma\Sif\Service\SensitiveDiscountProjectionFinalizer;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
require __DIR__ . '/../src/Exception/SifException.php';
require __DIR__ . '/../src/Service/SensitiveDiscountProjectionCoordinator.php';

final class Uc020bCoordinatorFakePdo extends \PDO {
    public bool $active = false;
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
}

const ID = 'uc020b:business:request:1';
$passed=0;$failed=0;
function check(bool $cond,string $label):void {
    global $passed,$failed;
    if ($cond) {++$passed; echo '[PASS] '.$label.PHP_EOL;}
    else {++$failed;fwrite(STDERR,'[FAIL] '.$label.PHP_EOL);}
}
function rejects(int $code, callable $fn,string $label):void {
    try{$fn();check(false,$label);}catch(SifException $e){check($e->getCode()===$code,$label);}
    catch(\Throwable $e){check(false,$label.' unexpected '.$e::class);}
}
function fixture(array &$events, array $replies=[],array $throws=[], ?\Closure $notice=null):Coordinator {
    return new Coordinator(
        static function(\PDO $sif,string $actor,string $requestId,array $proposal)use(&$events,$replies,$throws):array {
            $events[]='prepare';
            if(isset($throws['prepare']))throw SifException::conflict('prepare failed');
            return $replies['prepare']??['request_id'=>$requestId,'status'=>'WAITING_RECONFIRMATION','requires_reconfirmation'=>true,'idempotency_reused'=>false,'web_applied'=>false,'payment_enabled'=>false];
        },
        static function(\PDO $sif,string $actor,string $requestId,array $proposal,string $proof,\DateTimeImmutable $now)use(&$events,$replies,$throws):array {
            $events[]='acknowledge';
            if(isset($throws['acknowledge']))throw SifException::conflict('consent failed');
            return $replies['acknowledge']??['request_id'=>$requestId,'status'=>'READY_FOR_WEB','idempotency_reused'=>false,'web_applied'=>false,'payment_enabled'=>false];
        },
        static function(\PDO $sif,\PDO $web,string $actor,string $requestId,array $proposal)use(&$events,$replies,$throws):array {
            $events[]='web';
            if(isset($throws['web']))throw SifException::conflict('ambiguous WEB commit');
            return $replies['web']??['request_id'=>$requestId,'status'=>'WEB_APPLIED_AWAITING_SIF','idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>false,'receipt'=>['committed'=>true]];
        },
        static function(\PDO $sif,\PDO $web,string $actor,string $requestId)use(&$events,$replies,$throws):array {
            $events[]='finalize';
            if(isset($throws['finalize']))throw SifException::conflict('reconciliation required');
            return $replies['finalize']??['request_id'=>$requestId,'uuid_validation'=>'22222222-2222-4222-8222-222222222222','status'=>'DONE','idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>false];
        },
        $notice
    );
}
$now=new \DateTimeImmutable('2026-10-17T00:10:00+02:00');$sif=new Uc020bCoordinatorFakePdo();$web=new Uc020bCoordinatorFakePdo();
$events=[];$c=fixture($events);
$p=$c->prepare($sif,'operator',ID,['opaque'=>'safe']);
check($p['status']==='WAITING_RECONFIRMATION','SIF prepare returns pending only');
$q=$c->acknowledge($sif,'operator',ID,['opaque'=>'safe'],'confirmation-proof-length-at-least-16',$now);
check($q['status']==='READY_FOR_WEB'&&$q['payment_enabled']===false,'server verification does not enable payment');
$done=$c->complete($sif,$web,'operator',ID,['opaque'=>'safe']);
check($done['status']==='DONE'&&$done['web_applied']===true,'WEB and SIF success produces DONE');
check($done['payment_enabled']===false,'DONE never creates payment authorization');
check($events===['prepare','acknowledge','web','finalize'],'stages run in safe order');
check(($p['requires_reconfirmation']??null)===true,'prepare always declares reconfirmation');
check(array_keys($done)===['request_id','uuid_validation','status','idempotency_reused','web_applied','payment_enabled'],'return has no sensitive fields');
$events=[];$c=fixture($events,['prepare'=>['request_id'=>ID,'status'=>'WAITING_RECONFIRMATION','requires_reconfirmation'=>true,'idempotency_reused'=>false,'web_applied'=>false,'payment_enabled'=>false,'private_reason'=>'SECRET']]);
$safe=$c->prepare($sif,'operator',ID,[]);
check(!array_key_exists('private_reason',$safe),'prepare never exposes additional private fields');
$events=[];$c=fixture($events,['acknowledge'=>['request_id'=>ID,'status'=>'READY_FOR_WEB','idempotency_reused'=>false,'web_applied'=>false,'payment_enabled'=>false,'private_evidence'=>'SECRET']]);
$safe=$c->acknowledge($sif,'operator',ID,[],'confirmation-proof-length-at-least-16',$now);
check(!array_key_exists('private_evidence',$safe),'acknowledge never exposes additional private fields');
$events=[];$c=fixture($events,['prepare'=>['request_id'=>ID,'status'=>'WAITING_RECONFIRMATION','idempotency_reused'=>false,'web_applied'=>false,'payment_enabled'=>false]]);
rejects(409,fn()=>$c->prepare($sif,'operator',ID,[]),'missing reconfirmation flag rejected');
$events=[];$c=fixture($events,['finalize'=>['uuid_validation'=>'bad','status'=>'DONE','idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>false]]);
rejects(409,fn()=>$c->reconcile($sif,$web,'operator',ID),'invalid finalized case id rejected');
$events=[];$c=fixture($events);
$recovered=$c->reconcile($sif,$web,'operator',ID);
check($recovered['status']==='DONE'&&$events===['finalize'],'recover reads finalizer without another WEB write');
$events=[];$c=fixture($events,[],['web'=>true]);
rejects(409,fn()=>$c->complete($sif,$web,'operator',ID,[]),'ambiguous WEB commit propagated as conflict');
check($events===['web'],'ambiguous WEB never calls finalizer');
$events=[];$c=fixture($events,[],['finalize'=>true]);
rejects(409,fn()=>$c->complete($sif,$web,'operator',ID,[]),'SIF failure after WEB commit propagated');
check($events===['web','finalize'],'failed SIF commit not masked by status success');
$events=[];$c=fixture($events,[],['finalize'=>true]);
rejects(409,fn()=>$c->reconcile($sif,$web,'operator',ID),'failed recovery reports conflict');
check($events===['finalize'],'failed recovery never repeats WEB');
$events=[];$c=fixture($events,['web'=>['status'=>'DONE','idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>false,'receipt'=>['committed'=>true]]]);
rejects(409,fn()=>$c->complete($sif,$web,'operator',ID,[]),'WEB cannot claim SIF already DONE');
check($events===['web'],'wrong WEB stage stops before finalizer');
$events=[];$c=fixture($events,['web'=>['status'=>'WEB_APPLIED_AWAITING_SIF','idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>true,'receipt'=>['committed'=>true]]]);
rejects(409,fn()=>$c->complete($sif,$web,'operator',ID,[]),'WEB cannot grant payment');
$events=[];$c=fixture($events,['web'=>['status'=>'WEB_APPLIED_AWAITING_SIF','idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>false]]);
rejects(409,fn()=>$c->complete($sif,$web,'operator',ID,[]),'WEB must return its committed receipt');
$events=[];$c=fixture($events,['web'=>['status'=>'WEB_APPLIED_AWAITING_SIF','idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>false,'receipt'=>['committed'=>false]]]);
rejects(409,fn()=>$c->complete($sif,$web,'operator',ID,[]),'uncommitted WEB receipt blocks SIF finalization');
$events=[];$c=fixture($events,['finalize'=>['status'=>'DONE','idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>true]]);
rejects(409,fn()=>$c->reconcile($sif,$web,'operator',ID),'SIF cannot grant payment after reconciliation');
$events=[];$c=fixture($events,['finalize'=>['status'=>'PENDING','idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>false]]);
rejects(409,fn()=>$c->reconcile($sif,$web,'operator',ID),'SIF cannot claim unfinished status complete');
$events=[];$c=fixture($events,['prepare'=>['request_id'=>'other-request','status'=>'WAITING_RECONFIRMATION','requires_reconfirmation'=>true,'idempotency_reused'=>false,'web_applied'=>false,'payment_enabled'=>false]]);
rejects(409,fn()=>$c->prepare($sif,'operator',ID,[]),'prepare response must bind same business request');
$events=[];$c=fixture($events,['acknowledge'=>['request_id'=>ID,'status'=>'READY_FOR_WEB','idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>false]]);
rejects(409,fn()=>$c->acknowledge($sif,'operator',ID,[],'confirmation-proof-length-at-least-16',$now),'acknowledge cannot claim WEB changed');
$events=[];$c=fixture($events);
rejects(422,fn()=>$c->acknowledge($sif,'operator',ID,[],'short',$now),'short proof rejected before consent callback');
check($events===[],'invalid proof invokes no callback');
$events=[];$c=fixture($events);
rejects(422,fn()=>$c->complete($sif,$web,'',ID,[]),'blank actor rejected');
rejects(422,fn()=>$c->reconcile($sif,$web,'operator','invalid'), 'bad business request id rejected');
check($events===[],'invalid identity invokes no callbacks');
$events=[];$c=fixture($events);$sif->active=true;
rejects(409,fn()=>$c->complete($sif,$web,'operator',ID,[]),'external SIF transaction prohibited');
check($events===[],'borrowed SIF transaction invokes no writers');$sif->active=false;
$web->active=true;
rejects(409,fn()=>$c->reconcile($sif,$web,'operator',ID),'external WEB transaction prohibited');
check($events===[],'borrowed WEB transaction invokes no finalizer');$web->active=false;
$events=[];
$real=Coordinator::fromServices(new SensitiveDiscountProjectionJournal(),new SensitiveDiscountProjectionReconfirmation(),new SensitiveDiscountWebProjectionWriter(),new SensitiveDiscountProjectionFinalizer());
$real->prepare($sif,'operator',ID,[]);
$real->acknowledge($sif,'operator',ID,[],'confirmation-proof-length-at-least-16',$now);
$real->complete($sif,$web,'operator',ID,[]);
$real->reconcile($sif,$web,'operator',ID);
check($events===['actual-journal','actual-confirm','actual-web','actual-finalize','actual-finalize'],'service factory invokes actual method signatures in order');
// UC020b: optional notification outbox is a post-COMMIT, distinct step.
$events=[];
$approvedNotice=static function(\PDO $sif,\PDO $web,string $actor,string $id)use(&$events):array {
    $events[]='notice';
    return ['request_id'=>$id,'uuid_validation'=>'22222222-2222-4222-8222-222222222222','uuid_notification'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'status'=>'PENDING','idempotency_reused'=>false,
        'delivery_performed'=>false,'payment_enabled'=>false,
        'recipient'=>'private@example.com','sensitive_reason'=>'DO_NOT_ECHO'];
};
$c=fixture($events,[],[],$approvedNotice);
$done=$c->complete($sif,$web,'operator',ID,[]);
check($done['status']==='DONE'&&$done['notification_recorded']===true,'post-DONE durable outbox is reported separately');
check($done['notification_delivery_performed']===false&&!isset($done['recipient'])&&!isset($done['sensitive_reason']),'notification response never leaks PII or claims SMTP');
check($events===['web','finalize','notice'],'outbox runs after WEB and SIF commits');
$events=[];$c=fixture($events,[],[],$approvedNotice);
$reconciled=$c->reconcile($sif,$web,'operator',ID);
check($reconciled['notification_recorded']===true&&$events===['finalize','notice'],'reconcile repeats only finalized SIF and outbox, not WEB');
$events=[];$failureNotice=static function(\PDO $sif,\PDO $web,string $actor,string $id)use(&$events):array {
    $events[]='notice-uncertain';
    throw new \RuntimeException('provider detail or private data must not leak');
};
$c=fixture($events,[],[],$failureNotice);
try{$c->complete($sif,$web,'operator',ID,[]);check(false,'notification failure never claims DONE response');}
catch(SifException $e){check($e->getCode()===409&&!str_contains($e->getMessage(),'provider detail'),'notification after SIF commit produces generic recovery conflict');}
check($events===['web','finalize','notice-uncertain'],'failed enqueue never tries WEB CAS again in the same call');
$events=[];$c=fixture($events,[],[],$failureNotice);
rejects(409,fn()=>$c->reconcile($sif,$web,'operator',ID),'reconciliation failure remains conflict, not false success');
check($events===['finalize','notice-uncertain'],'reconciliation does not mutate WEB after notice failure');
$events=[];$malformed=static function(\PDO $sif,\PDO $web,string $actor,string $id)use(&$events):array {
    $events[]='notice-bad';
    return ['request_id'=>$id,'uuid_validation'=>'22222222-2222-4222-8222-222222222222','uuid_notification'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'status'=>'PENDING','idempotency_reused'=>'true',
        'delivery_performed'=>false,'payment_enabled'=>false];
};
rejects(409,fn()=>fixture($events,[],[],$malformed)->reconcile($sif,$web,'operator',ID),'untrusted string replay claim from outbox refused');
$events=[];$claimPayment=static function(\PDO $sif,\PDO $web,string $actor,string $id)use(&$events):array {
    $events[]='notice-unsafe';
    return ['request_id'=>$id,'uuid_validation'=>'22222222-2222-4222-8222-222222222222','uuid_notification'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'status'=>'PENDING','idempotency_reused'=>true,
        'delivery_performed'=>false,'payment_enabled'=>true];
};
rejects(409,fn()=>fixture($events,[],[],$claimPayment)->reconcile($sif,$web,'operator',ID),'outbox cannot authorize payment');
$events=[];$claimDelivery=static function(\PDO $sif,\PDO $web,string $actor,string $id)use(&$events):array {
    $events[]='notice-smtp';
    return ['request_id'=>$id,'uuid_validation'=>'22222222-2222-4222-8222-222222222222','uuid_notification'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'status'=>'PENDING','idempotency_reused'=>true,
        'delivery_performed'=>true,'payment_enabled'=>false];
};
rejects(409,fn()=>fixture($events,[],[],$claimDelivery)->reconcile($sif,$web,'operator',ID),'outbox producer cannot claim SMTP sent');
$events=[];$c=fixture($events,['finalize'=>['uuid_validation'=>'bad','status'=>'DONE','idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>false]],[],$approvedNotice);
rejects(409,fn()=>$c->reconcile($sif,$web,'operator',ID),'invalid DONE cannot enqueue notification');
check($events===['finalize'],'invalid DONE prevents enqueue entirely');
$events=[];$sif->active=true;
rejects(409,fn()=>fixture($events,[],[],$approvedNotice)->complete($sif,$web,'operator',ID,[]),'active SIF txn cannot enqueue');
check($events===[],'active transaction rejected before any service call');$sif->active=false;
$events=[];$factoryNotice=new \Prisma\Sif\Service\SensitiveDiscountNeutralNotificationOutboxService();
$realWithNotice=Coordinator::fromServices(new SensitiveDiscountProjectionJournal(),new SensitiveDiscountProjectionReconfirmation(),new SensitiveDiscountWebProjectionWriter(),new SensitiveDiscountProjectionFinalizer(),$factoryNotice);
$realResult=$realWithNotice->reconcile($sif,$web,'operator',ID);
check($realResult['notification_recorded']===true&&$events===['actual-finalize','actual-notify'],'real service factory wires post-DONE outbox without WEB mutation');
$events=[];$factoryNotice->fail=true;
rejects(409,fn()=>$realWithNotice->reconcile($sif,$web,'operator',ID),'factory outbox uncertain outcome requires idempotent reconciliation');
check($events===['actual-finalize','actual-notify'],'failed factory outbox cannot re-run WEB');
// Every potentially committed phase must bind its response to this journal.
foreach([null,'other:business:request:99'] as $wrong){
    $events=[];$reply=['request_id'=>$wrong,'status'=>'WEB_APPLIED_AWAITING_SIF','idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>false,'receipt'=>['committed'=>true]];
    $boundSubject=fixture($events,['web'=>$reply]);
    rejects(409,fn()=>$boundSubject->complete($sif,$web,'operator',ID,[]),'foreign or missing WEB response request refused');
    check($events===['web'],'unbound WEB result cannot invoke finalizer');
    $events=[];$reply=['request_id'=>$wrong,'uuid_validation'=>'22222222-2222-4222-8222-222222222222','status'=>'DONE','idempotency_reused'=>false,'web_applied'=>true,'payment_enabled'=>false];
    $boundSubject=fixture($events,['finalize'=>$reply]);
    rejects(409,fn()=>$boundSubject->reconcile($sif,$web,'operator',ID),'foreign or missing DONE request refused');
    check($events===['finalize'],'unbound DONE cannot enqueue notification');
}

echo "UC020b projection coordinator: {$passed} PASS / {$failed} FAIL".PHP_EOL;
exit($failed ? 1 : 0);
}
