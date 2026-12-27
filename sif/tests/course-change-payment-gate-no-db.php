<?php
declare(strict_types=1);
use Prisma\Sif\Service\TransitionalCourseChangePaymentGate as Gate;
require_once __DIR__.'/../src/Service/TransitionalCourseChangeEventBinding.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangePaymentGate.php';
$a=['event'=>'11111111-1111-4111-8111-111111111111','actor'=>'secretaria',
    'origin'=>11,'destination'=>12,'baseline'=>[11=>['idpag'=>101,'before_cents'=>5000],
    12=>['idpag'=>102,'before_cents'=>0]],'parts'=>['lot'=>4000]];
$block=['SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'11','IDPAG'=>'101',
    'REASON_CODE'=>'COURSE_CHANGE','ACTOR_ID'=>'secretaria'];
$n=0;
$check=static function(bool $ok) use (&$n):void {
    if (!$ok) throw new RuntimeException('Assertion '.($n+1));
    ++$n;
};
$reject=static function(callable $fn) use ($check):void {
    try { $fn(); } catch (DomainException) { $check(true); return; }
    throw new RuntimeException('Unsafe PAY proof accepted');
};
Gate::assertOriginalBlock([$block],11,101,'secretaria');$check(true);
$reject(fn()=>Gate::assertOriginalBlock([],11,101,'secretaria'));
$reject(fn()=>Gate::assertOriginalBlock([$block,$block],11,101,'secretaria'));
foreach (['SOURCE_TYPE'=>'USOC_ALUMNE','SOURCE_ID'=>'12','IDPAG'=>'102',
    'REASON_CODE'=>'WITHDRAWAL','ACTOR_ID'=>'other'] as $k=>$v) {
    $b=$block;$b[$k]=$v;$reject(fn()=>Gate::assertOriginalBlock([$b],11,101,'secretaria'));
}
$scope=Gate::scope($a,true);
$fields=['destination_staged','destination_checkout_blocked','origin_sessions_safe',
    'destination_sessions_safe','bank_outcomes_reconciled','manual_and_bank_writers_excluded',
    'late_callback_writers_excluded'];
$proof=['scope'=>$scope,'evidence_ref'=>'independent-approval-1']+array_fill_keys($fields,true);
Gate::assertChannelProof($scope,$proof);$check(true);
$check($scope['origin_idpag']===101&&$scope['destination_idpag']===102);
foreach ($fields as $key) {
    $b=$proof;$b[$key]=false;$reject(fn()=>Gate::assertChannelProof($scope,$b));
    $b=$proof;unset($b[$key]);$reject(fn()=>Gate::assertChannelProof($scope,$b));
    $b=$proof;$b[$key]=1;$reject(fn()=>Gate::assertChannelProof($scope,$b));
}
$reject(fn()=>Gate::assertChannelProof($scope,true));
$b=$proof;$b['evidence_ref']='';$reject(fn()=>Gate::assertChannelProof($scope,$b));
$b=$proof;$b['evidence_ref']=str_repeat('a',161);$reject(fn()=>Gate::assertChannelProof($scope,$b));
foreach (['event'=>'22222222-2222-4222-8222-222222222222','actor'=>'other',
    'origin'=>13,'destination'=>14,'origin_idpag'=>103,'destination_idpag'=>104,
    'approval_sha256'=>str_repeat('0',64),'new_effect'=>false] as $k=>$v) {
    $b=$proof;$b['scope'][$k]=$v;$reject(fn()=>Gate::assertChannelProof($scope,$b));
}
$b=$a;$b['parts']['lot']=3999;
$reject(fn()=>Gate::assertChannelProof(Gate::scope($b,true),$proof));
$reject(fn()=>Gate::assertChannelProof(Gate::scope($a,false),$proof));
$recovery=Gate::scope($a,false);$b=$proof;$b['scope']=$recovery;
Gate::assertChannelProof($recovery,$b);$check(true);
// Removing payer consent must not weaken any independent channel fence.
$withoutConsent=$proof;
unset($withoutConsent['destination_consent'],$withoutConsent['destination_consent_service']);
Gate::assertChannelProof($scope,$withoutConsent);$check(true);
foreach ($fields as $key) {
    $b=$withoutConsent;$b[$key]=false;$b['destination_consent']=true;
    $reject(fn()=>Gate::assertChannelProof($scope,$b));
}
// Contract regression: existing callers cannot implicitly opt into the
// course-change ownership exception; the policy is an explicit argument.
$method=new ReflectionMethod(Gate::class,'commercialEvidence');
$params=$method->getParameters();
$check(count($params)===5);
$check($params[3]->getName()==='courseChangeContext' && $params[3]->isOptional());
$check($params[4]->getName()==='reviewScope' && $params[4]->isOptional());
$check($params[2]->getName()==='authorizedCourseChange');
$check($params[2]->isOptional() && $params[2]->getDefaultValue()===null);
$check($params[2]->getType() instanceof ReflectionNamedType
    && $params[2]->getType()->getName()===Closure::class);
require_once __DIR__.'/../src/Service/TransitionalCourseChangeFunds.php';
class CourseChangePolicyTestPDO extends PDO {
    public bool $active=true;
    public function __construct() {}
    public function inTransaction():bool { return $this->active; }
}
$sif=new CourseChangePolicyTestPDO();
$web=new CourseChangePolicyTestPDO();
$noPayProof=static function():never { throw new RuntimeException('Unexpected PAY reader'); };
$a['uuid_operation']='22222222-2222-4222-8222-222222222222';
$a['approved']=true;$a['origin_kind']='COURSE_CHANGE';
$policy=\Prisma\Sif\Service\TransitionalCourseChangeFunds::ordinaryOwnershipPolicy($sif,$web,11,12,$a,$noPayProof);
$from=['enrollment_id'=>11,'idpag'=>101];
$to=['enrollment_id'=>12,'idpag'=>102];
// Exact matching scalar identity is not authorization. A positive result
// requires the real persisted UC071 event and PAY/WEB checks (MySQL suite).
// The following negative checks must return without reaching those readers.
foreach (['enrollment_id'=>99,'idpag'=>999] as $key=>$value) {
    $check(!$policy($sif,$web,array_replace($from,[$key=>$value]),$to));
    $check(!$policy($sif,$web,$from,array_replace($to,[$key=>$value])));
}
$check(!$policy(new CourseChangePolicyTestPDO(),$web,$from,$to));
$check(!$policy($sif,new CourseChangePolicyTestPDO(),$from,$to));
$sif->active=false;$check(!$policy($sif,$web,$from,$to));$sif->active=true;
$web->active=false;$check(!$policy($sif,$web,$from,$to));$web->active=true;
$bad=$a;unset($bad['baseline'][12]['idpag']);
$invalid=\Prisma\Sif\Service\TransitionalCourseChangeFunds::ordinaryOwnershipPolicy($sif,$web,11,12,$bad,$noPayProof);
$check($invalid($sif,$web,$from,['enrollment_id'=>12])===null);
foreach (['event'=>'invalid','uuid_operation'=>$a['event'],'approved'=>false,'origin_kind'=>'REFUND'] as $key=>$value) {
    $invalid=\Prisma\Sif\Service\TransitionalCourseChangeFunds::ordinaryOwnershipPolicy(
        $sif,$web,11,12,array_replace($a,[$key=>$value]),$noPayProof);
    $check($invalid($sif,$web,$from,$to)===null);
}
Gate::assertChannelProof($scope,$proof,'independent-approval-1');$check(true);
$reject(fn()=>Gate::assertChannelProof($scope,$proof,'different-stage-lease'));
echo "PASS $n course-change PAY gate assertions\n";
