<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases as Cases;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection as Projection;
use Prisma\Sif\Exception\SifException;
require dirname(__DIR__).'/src/autoload.php';

$caseId='11111111-1111-4111-8111-111111111111';
$payment='22222222-2222-4222-8222-222222222222';
$movement='33333333-3333-4333-8333-333333333333';
$registration=str_repeat('a',64);
$other='44444444-4444-4444-8444-444444444444';
$case=['case_id'=>$registration,'state'=>'COMPLETED','input'=>['decision_ref'=>'FAC044:'.$caseId],
    'reservation_proof'=>['case_id'=>$caseId,'version'=>3],'result'=>['uuid_payment'=>$payment],
    'evidence'=>['amount'=>'20.00','allocations'=>[['amount'=>'20.00','source_enrollment_id'=>12]]]];
$row=['case_id'=>$caseId,'uuid_payment'=>$payment,'cents'=>'2000','version'=>'5','action_name'=>'PARTIAL'];
$base=[12=>['idpag'=>20,'before_cents'=>5000]];
$effects=[['movement_uuid'=>$movement,'origin'=>12,'destination'=>null,'cents'=>2000]];
$plan=Projection::plan('REFUND',$effects,$base,$registration);
$count=0;
foreach ([$row,['action_name'=>'COMPLETED','version'=>6,'cents'=>2000]+$row] as $r) {
    if (Cases::assertProjectionRecoveryBinding($caseId,$plan,$r,$case)!==$payment) {
        throw new RuntimeException('Unexpected settlement identity');
    }
    ++$count;
}
foreach ([
    [$other,$plan,$row,$case],
    [$caseId,$plan,['case_id'=>$other]+$row,$case],
    [$caseId,$plan,['uuid_payment'=>$other]+$row,$case],
    [$caseId,$plan,['cents'=>'2001']+$row,$case],
    [$caseId,$plan,['version'=>'3']+$row,$case],
    [$caseId,$plan,['action_name'=>'incident']+$row,$case],
    [$caseId,$plan,$row,['state'=>'PREVIEWED']+$case],
    [$caseId,$plan,$row,['input'=>['decision_ref'=>'FAC044:'.$other]]+$case],
    [$caseId,$plan,$row,['reservation_proof'=>['case_id'=>$other,'version'=>3]]+$case],
    [$caseId,$plan,$row,['reservation_proof'=>['case_id'=>$caseId,'version'=>'3']]+$case],
    [$caseId,$plan,$row,['result'=>['uuid_payment'=>'invalid']]+$case],
    [$caseId,$plan,$row,['evidence'=>['amount'=>'20.01']]+$case],
    [$caseId,$plan,$row,['evidence'=>[]]+$case],
    [$caseId,Projection::plan('REFUND',$effects,$base,str_repeat('b',64)),$row,$case],
    [$caseId,Projection::plan('REFUND',[['cents'=>1999]+$effects[0]],$base,$registration),$row,$case],
    [$caseId,Projection::plan('TRANSFER',[['destination'=>13]+$effects[0]],$base+[13=>['idpag'=>21,'before_cents'=>0]]),$row,$case],
    [$caseId,['sha256'=>str_repeat('c',64)]+$plan,$row,$case],
] as [$id,$manifest,$settlement,$journal]) {
    try { Cases::assertProjectionRecoveryBinding($id,$manifest,$settlement,$journal); }
    catch (DomainException|SifException) { ++$count; continue; }
    throw new RuntimeException('Invalid recovery binding accepted');
}
echo "PASS FAC044 recovery binding: $count checks\n";
