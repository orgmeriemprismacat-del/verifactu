<?php
declare(strict_types=1);
require_once __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\Cur010HistoricalReceiptEvidence as Evidence;
use Prisma\Sif\Service\CourseCancellationPendingDecision as Pending;
use Prisma\Sif\Service\EnrollmentCancellationReservation as Reservation;
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$physical='11111111-1111-4111-a111-111111111111';
$lot='22222222-2222-4222-a222-222222222222';
$original='33333333-3333-4333-a333-333333333333';
$current='44444444-4444-4444-a444-444444444444';
$rect='55555555-5555-4555-a555-555555555555';
$direct=['root_enrollment_id'=>124976,'root_movement_uuid'=>$physical,'uuid_factura'=>$original];
$root=['root_enrollment_id'=>124706,'root_movement_uuid'=>$physical,'uuid_factura'=>$original,
    'incoming_transfer_uuid'=>$lot,'current_invoice_uuid'=>$current];
check(Evidence::currentInvoice($physical,$direct,124976,false)===$original,'ordinary original scope unchanged');
check(Evidence::currentInvoice($lot,$root,124976,true)===$current,'transferred money bound to current fiscal invoice, not original');
check(Evidence::currentInvoice($lot,$root,124976,false)===null,'ordinary signed route cannot widen historical scope');
foreach(['current_invoice_uuid'=>null,'incoming_transfer_uuid'=>$physical,'root_movement_uuid'=>$lot,
    'root_enrollment_id'=>124976,'historical_receipt_parts'=>[],'compensation_receipt_uuid'=>$physical] as $k=>$v)
    check(Evidence::currentInvoice($lot,array_replace($root,[$k=>$v]),124976,true)===null,'reject changed root '.$k);
$d=['historical_receipts'=>true,'mode'=>'INTRA_2008','economic_action'=>'REVIEW','fiscal_action'=>'RECTIFICATION_COMPLETED',
    'paid'=>17200,'keep'=>0,'refund'=>0,'hold'=>17200,'uuid_original'=>$current,'uuid_rectifying_invoice'=>$rect];
$a=['released_cents'=>17200,'reuse'=>['original_reservation'=>['request_id'=>'original']],'display'=>[]];
check(Pending::historicalFullHold(['decision'=>$d],$a),'historical exact full hold recognized');
foreach(['historical_receipts'=>false,'paid'=>0,'hold'=>16000,'refund'=>100,'keep'=>100,'fiscal_action'=>'NO_FISCAL_EFFECT'] as $k=>$v)
    check(!Pending::historicalFullHold(['decision'=>array_replace($d,[$k=>$v])],$a),'reject changed decision '.$k);
foreach(['settlements','retention','split_version'] as $k){
    $other=$a;$other['reuse'][$k]=1;
    check(!Pending::historicalFullHold(['decision'=>$d],$other),'historical full-hold path cannot replace '.$k);
}
$runtime=file_get_contents(__DIR__.'/../src/Service/Fac044MassCancellationRectification.php');
check(strpos($runtime,'reconcileMissingLedger')<strpos($runtime,'->confirm('),'reconcile real lot attribution before fiscal confirmation');
check(str_contains($runtime,"['ledger_reconciled']")&&str_contains($runtime,'$input=$inspect()'),'refresh and re-inspect same request after backfill');
check(str_contains(file_get_contents(__DIR__.'/../src/Service/EnrollmentCancellationExecutionService.php'),"['historical_receipts']=true"),'historical branch sealed into immutable UC006 decision');
check(str_contains(file_get_contents(__DIR__.'/../src/Service/CourseCancellationPendingDecision.php'),'CUR010_HISTORICAL_OWNER_CHANGED'),'FAC044 checks original authority hash');
