<?php
declare(strict_types=1);
use Prisma\Sif\Service\RefundRegistrationSharedFamily as F;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as P;
use Prisma\Sif\Service\RefundRegistrationProjectionBaseline as B;
use Prisma\Sif\Service\SharedTransitionalProjectionFence as S;
use Prisma\Sif\Exception\SifException;
foreach(['Exception/SifException','Service/RefundRegistrationBaselineProvider','Service/RefundRegistrationSourceResolver',
    'Service/PendingRefundRuntimeFence','Service/SharedTransitionalProjectionFence','Service/TransitionalProjectionIngress',
    'Service/RefundRegistrationSharedFamily','Service/RefundRegistrationProjectionBaseline','Service/TransitionalEnrollmentPaymentProjection'] as $name)
    require dirname(__DIR__).'/src/'.$name.'.php';
function check(bool $ok):void{if(!$ok)throw new LogicException('shared family regression');}
function reject(callable $fn):void{try{$fn();}catch(DomainException|SifException){return;}throw new LogicException('unsafe shared family accepted');}
$family=['owner'=>'GRUP','members'=>[123=>'2027:01:LING',124=>'2027:01:LING',125=>'2027:02:LOGO']];
$baseline=[123=>['idpag'=>456,'before_cents'=>7700,'shared_family'=>$family]];
$part=['source_enrollment_id'=>123,'amount'=>'20.00','uuid_credit'=>null];
$effect=['movement_uuid'=>'30000000-0000-4000-8000-000000000001','origin'=>123,'destination'=>null,'cents'=>2000];
$case=str_repeat('a',64);
check(F::normalize(['owner'=>'GRUP','members'=>array_reverse($family['members'],true)],123)===$family);
check(B::normalize($baseline,[$part])===$baseline);
check(S::enrollmentIds($baseline)===[123,124,125]);
$p=P::plan('REFUND',[$effect],$baseline,$case);
check($p['rows']=== [['enrollment_id'=>123,'idpag'=>456,'before_cents'=>7700,'after_cents'=>5700,'shared_family'=>$family]]);
check(P::normalizeStored($p)===$p&&S::enrollmentIds($p)===[123,124,125]);
check(P::requireOriginalRefundBaseline($baseline,$baseline)===$baseline);
check(P::recoveryDisposition($p,[123=>7700])==='APPLY'&&P::recoveryDisposition($p,[123=>5700])==='ALREADY_APPLIED');
reject(fn()=>P::recoveryDisposition($p,[123=>7700,124=>7700]));
reject(fn()=>F::normalize(['owner'=>'REGAL','members'=>$family['members']],123));
reject(fn()=>F::normalize($family,126));
reject(fn()=>F::normalize(['owner'=>'GRUP','members'=>[123=>'2027:99:LING']],123));
$changed=$baseline;unset($changed[123]['shared_family']['members'][124]);
reject(fn()=>P::requireOriginalRefundBaseline($changed,$baseline));
$edited=$p;unset($edited['rows'][0]['shared_family']['members'][124]);
reject(fn()=>P::normalizeStored($edited));
reject(fn()=>P::plan('TRANSFER',[array_replace($effect,['destination'=>124])],
    $baseline+[124=>['idpag'=>457,'before_cents'=>0]]));
$other=[123=>['idpag'=>456,'before_cents'=>7700]];
$legacy=P::plan('REFUND',[$effect],$other,$case);
check(!isset($legacy['rows'][0]['shared_family'])&&P::normalizeStored($legacy)===$legacy);
$jointBase=$baseline+[124=>['idpag'=>456,'before_cents'=>7700,'shared_family'=>$family]];
$jointParts=[$part,array_replace($part,['source_enrollment_id'=>124])];
check(B::normalize($jointBase,$jointParts)===$jointBase);
$jointEffect=array_replace($effect,['movement_uuid'=>'30000000-0000-4000-8000-000000000002','origin'=>124]);
$jointPlan=P::plan('REFUND',[$effect,$jointEffect],$jointBase,$case);
check(P::normalizeStored($jointPlan)===$jointPlan&&S::enrollmentIds($jointPlan)===[123,124,125]
    &&P::requireOriginalRefundBaseline($jointBase,$jointBase)===$jointBase);
$bad=$jointBase;unset($bad[124]['shared_family']['members'][125]);
reject(fn()=>B::normalize($bad,$jointParts));
reject(fn()=>P::plan('REFUND',[$effect,$jointEffect],$bad,$case));
$bad=$jointBase;unset($bad[124]['shared_family']);
reject(fn()=>B::normalize($bad,$jointParts));
$usoc=['owner'=>'USOC','members'=>[123=>'2027:01:LING']];
$u=[123=>['idpag'=>456,'before_cents'=>7700,'shared_family'=>$usoc]];
$up=P::plan('REFUND',[$effect],$u,$case);
check(F::normalize($usoc,123)===$usoc&&B::normalize($u,[$part])===$u);
check(S::enrollmentIds($up)===[123]&&P::normalizeStored($up)===$up);
reject(fn()=>F::normalize(['owner'=>'USOC','members'=>$family['members']],123));
reject(fn()=>F::normalize(['owner'=>'USOC_ALUMNE','members'=>$usoc['members']],123));
echo "PASS shared refund: immutable full roster, member-only CAS amount, full fence, legacy digest and joint exact roster and fail-closed mismatched cross-member request\n";
