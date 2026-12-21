<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases as Cases;
use Prisma\Sif\Service\PendingRefundRegistration as Bridge;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;

require dirname(__DIR__).'/src/autoload.php';

// Cross-branch contract: exercise the real #2182 canonical manifest, not a second hash algorithm.
$case=str_repeat('a',64);
$other=str_repeat('b',64);
$movement='11111111-1111-4111-8111-111111111111';
$second='22222222-2222-4222-8222-222222222222';
$baseline=[1=>['idpag'=>10,'before_cents'=>5000]];
$plan=Projection::plan('REFUND',[
    ['movement_uuid'=>$movement,'origin'=>1,'destination'=>null,'cents'=>2000],
],$baseline,$case);
$full=Projection::plan('REFUND',[
    ['movement_uuid'=>$second,'origin'=>1,'destination'=>null,'cents'=>3000],
],[1=>['idpag'=>10,'before_cents'=>3000]],$other);
$transfer=Projection::plan('TRANSFER',[
    ['movement_uuid'=>$movement,'origin'=>1,'destination'=>2,'cents'=>2000],
],$baseline+[2=>['idpag'=>20,'before_cents'=>0]]);
$count=0;
foreach ([$plan,array_reverse($plan,true)] as $manifest) {
    if (Cases::preparedRefundOperation($manifest,$case)!==$plan['operation']) throw new RuntimeException('Changed operation');
    ++$count;
}
if (Cases::preparedRefundOperation($full,$other)!==$full['operation'] || $plan['operation']===$full['operation']) {
    throw new RuntimeException('Distinct partials must keep distinct identities');
}
++$count;
foreach ([
    [$plan,$other],[$transfer,$case],[$full,$case],
    [['operation'=>str_repeat('c',64)]+$plan,$case],
    [['sha256'=>str_repeat('d',64)]+$plan,$case],
    [['refund_case_id'=>$other]+$plan,$case],
    [['movements'=>[$movement,$movement]]+$plan,$case],
    [['rows'=>[['enrollment_id'=>1,'idpag'=>10,'before_cents'=>5000,'after_cents'=>2000]]]+$plan,$case],
    [[], $case],
] as [$manifest,$registration]) {
    try { Cases::preparedRefundOperation($manifest,$registration); }
    catch (DomainException) { ++$count; continue; }
    throw new RuntimeException('Invalid manifest accepted');
}
foreach ([
    ['registered'=>true],['link_required'=>true],
    ['registration'=>$case,'preview_hash'=>str_repeat('e',64),'remaining'=>3000,'beneficiary'=>'Example'],
    ['remaining'=>0,'beneficiary'=>'Example'],[],
] as $expected) {
    $internal=$expected+['projection_operation'=>$plan['operation'],'manifest'=>$plan,'unexpected'=>'private'];
    if (Bridge::receiptResponse($internal)!==$expected) throw new RuntimeException('HTTP response contract changed');
    ++$count;
}
echo "PASS FAC044 projection handoff: $count checks\n";

$preview=['preview_only'=>true,'remaining'=>6500,'beneficiary'=>'Prova'];
if (Bridge::receiptResponse($preview+['registration'=>'private','preview_hash'=>'private','projection_operation'=>'internal','registered'=>true])!==$preview) {
    throw new RuntimeException('Unexpected confirmation or internal identity on preview');
}
echo "PASS FAC044 preview without confirmation ticket\n";
