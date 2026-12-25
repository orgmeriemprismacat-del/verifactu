<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundRuntimeOwner as Owner;
use Prisma\Sif\Service\PendingRefundRuntimeFence;
require dirname(__DIR__).'/src/autoload.php';

function check(bool $ok):void { if (!$ok) throw new Exception('FAC044 runtime assertion failed'); }
function rejects(Closure $work):void {
    try { $work(); } catch (DomainException|LogicException|RuntimeException $e) { return; }
    throw new Exception('Unsafe FAC044 runtime request accepted');
}
$cmd=['action'=>'recover_projection','case_id'=>'11111111-1111-4111-8111-111111111111','version'=>2];
check(Owner::recoveryCommand($cmd)===[$cmd['case_id'],2]);
$transfer=array_replace($cmd,['action'=>'recover_transfer_projection']);
check(Owner::recoveryCommand($transfer)===[$cmd['case_id'],2]);
foreach (['operation','destination','cents','plan','actor_id'] as $field)
    rejects(fn()=>Owner::recoveryCommand($transfer+[$field=>'untrusted']));

foreach (['operation','registration','cents','actor_id','digest'] as $extra) rejects(fn()=>Owner::recoveryCommand($cmd+[$extra=>'untrusted']));
foreach ([0,-1,'2',4294967296,true] as $n) rejects(fn()=>Owner::recoveryCommand(array_replace($cmd,['version'=>$n])));
rejects(fn()=>Owner::recoveryCommand(array_replace($cmd,['case_id'=>'bad'])));
foreach ([[],['FAC044_READ'],['FAC044_WRITE'],['SECRETARIA']] as $roles)
    rejects(fn()=>Owner::assertRouteGrant(['roles'=>$roles]));
$identity=['actor_id'=>'current','roles'=>['FAC044_WRITE','SECRETARIA','FAC044_READ'],'effective_role'=>'FAC044_WRITE'];
check(Owner::economicIdentity($identity)===['actor_id'=>'current','roles'=>['SECRETARIA']]);
putenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV=0');
check(Owner::load([])===null);
putenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV=1');
putenv('SIF_ENV=production');
rejects(fn()=>Owner::load([]));
putenv('SIF_ENV=development');
if (!is_file(dirname(__DIR__).'/private/config/fac044-projection-owner.php'))
    rejects(fn()=>Owner::load([])); // No private owner in test checkout.

final class Fac044RuntimePdo extends PDO {
    public bool $active=false;
    public bool $rollbackOk=true;
    public function __construct() {}
    public function inTransaction():bool { return $this->active; }
    public function rollBack():bool {
        if (!$this->rollbackOk) return false;
        $this->active=false; return true;
    }
}
final class Fac044RuntimeFence implements PendingRefundRuntimeFence {
    public int $acquisitions=0;
    public int $releases=0;
    public bool $grant=true;
    public bool $live=true;
    public bool $releaseOk=true;
    public function openWeb(bool $projectionWriter):PDO { throw new LogicException('Not a real database'); }
    public function acquire(PDO $sif,PDO $web,array $scope):bool { ++$this->acquisitions; return $this->grant; }
    public function held(PDO $sif,PDO $web,array $scope):bool { return $this->live; }
    public function release(PDO $sif,PDO $web):bool {
        check(!$sif->inTransaction()&&!$web->inTransaction());
        ++$this->releases;
        return $this->releaseOk;
    }
}
// Test orchestration without any physical DB, real channel lease or effects.
$f=new Fac044RuntimeFence();$s=new Fac044RuntimePdo();$w=new Fac044RuntimePdo();
$ref=new ReflectionClass(Owner::class);$owner=$ref->newInstanceWithoutConstructor();
$ref->getConstructor()->invoke($owner,$f,[]);
$acquire=Closure::bind(function(bool &$attempted) use($s,$w) {
    return $this->acquire($s,$w,[12=>['idpag'=>13,'before_cents'=>10000]],$attempted);
},$owner,Owner::class);
$finish=Closure::bind(function(bool &$attempted) use($s,$w) {
    return $this->finish($s,$w,$attempted);
},$owner,Owner::class);
$attempted=false;$s->active=$w->active=true;
check($acquire($attempted) && $attempted);
rejects(function()use($acquire,&$attempted){$acquire($attempted);});
check($finish($attempted) && !$attempted && $f->acquisitions===1 && $f->releases===1);
check($finish($attempted) && $f->releases===1);
$f->live=false;
check(!$acquire($attempted) && $attempted);
check($finish($attempted) && $f->releases===2);
$f->live=true;$f->grant=false;
check(!$acquire($attempted) && $attempted);
$f->releaseOk=false;
rejects(function()use($finish,&$attempted){$finish($attempted);});
check(!$attempted && $f->releases===3);
$f->grant=$f->releaseOk=true;
check($acquire($attempted));
$s->active=true;$s->rollbackOk=false;
rejects(function()use($finish,&$attempted){$finish($attempted);});
check($attempted && $f->releases===3); // Never release while txn remains.
// New protected retention HTTP command: a reference, never a proof.
$decision=['action'=>'retain_protected','case_id'=>$cmd['case_id'],'version'=>3,
    'name'=>'Gestió','reason'=>'Acord acreditat: RET-1 · Justificació: acord comprovat','selected'=>[]];
check(Owner::retentionCommand($decision)===[$cmd['case_id'],3,'Gestió',$decision['reason']]);
foreach (['cents','reserved_cents','proof','lot_uuid','owner_key','actor_id'] as $extra)
    rejects(fn()=>Owner::retentionCommand($decision+[$extra=>'untrusted']));
foreach (['reason'=>'Sense prova','version'=>'3','selected'=>[6500],'name'=>'','case_id'=>'bad'] as $field=>$bad)
    rejects(fn()=>Owner::retentionCommand(array_replace($decision,[$field=>$bad])));
$remaining=['decide'=>true,'state'=>'DECISION_REQUIRED','origin'=>'Baixa','enrollment_ids'=>[12],
    'requested_cents'=>10000,'confirmed_cents'=>3500,'authorized_cents'=>3500,
    'reserved_cents'=>6500,'projection_status'=>'ACKNOWLEDGED'];
check(Owner::canOfferRetention($remaining));
check(Owner::canOfferRetention(array_replace($remaining,['origin'=>'Anul·lació de curs'])));
check(Owner::canOfferRetention(array_replace($remaining,['confirmed_cents'=>0,'authorized_cents'=>0,
    'reserved_cents'=>10000,'projection_status'=>null])));
foreach (['decide'=>false,'state'=>'PARTIAL','origin'=>'Canvi de curs','enrollment_ids'=>[12,13],
    'projection_status'=>'REVIEW','authorized_cents'=>10000,'reserved_cents'=>6499,
    'resolution'=>'CHANGE_PENDING'] as $field=>$bad)
    check(!Owner::canOfferRetention(array_replace($remaining,[$field=>$bad])));
putenv('SIF_PENDING_REFUNDS_RETENTION_DEV=0');
check(!Owner::retentionAvailable([]));
rejects(fn()=> $owner->retainProtected($s,$identity,$decision));
foreach (['SIF_PENDING_REFUNDS_DEV','SIF_PENDING_REFUNDS_WRITE_DEV',
    'SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV','SIF_PENDING_REFUNDS_RETENTION_DEV'] as $flag) putenv($flag.'=1');
putenv('SIF_ENV=development');
rejects(fn()=> $owner->retainProtected($s,$identity,$decision)); // fence lacks independent capability
rejects(fn()=> $owner->retainProtected($s,['actor_id'=>'current','roles'=>['FAC044_READ']],$decision));
$cur010=['action'=>'reconcile_course_cancellation_child','event_id'=>'11111111-1111-4111-8111-111111111111',
    'edition'=>'2026:12:TEST','enrollment_id'=>17,'name'=>'Editor'];
$before=$f->acquisitions;
putenv('SIF_PENDING_REFUNDS_RECONCILE_DEV=0');
rejects(fn()=> $owner->reconcileCourseCancellationChild($s,$identity,$cur010));
putenv('SIF_PENDING_REFUNDS_RECONCILE_DEV=1');
rejects(fn()=> $owner->reconcileCourseCancellationChild($s,$identity,$cur010)); // owner lacks durable course capability
rejects(fn()=> $owner->reconcileCourseCancellationChild($s,['actor_id'=>'current','roles'=>['FAC044_READ']],$cur010));
check($f->acquisitions===$before);
echo "PASS FAC044 runtime owner gate, route grant, exact event, protected retention and lease cleanup (synthetic)\n";

$split=array_replace($decision,['action'=>'split_protected','selected'=>[3500,0]]);
check(Owner::protectedDispositionCommand($split)===[$cmd['case_id'],3,'Gestió',$decision['reason'],'split',[3500,0]]);
foreach ([[],[0,0],[-1],[1.5],[999999999999,1],['3500']] as $bad)
    rejects(fn()=>Owner::protectedDispositionCommand(array_replace($split,['selected'=>$bad])));
rejects(fn()=>Owner::retentionCommand($split));
echo "PASS FAC044 protected split request validation (synthetic)\n";
