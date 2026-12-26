<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundIntakePreparation as Producer;
require dirname(__DIR__).'/src/Domain/TransitionalEnrollmentFundAvailability.php';
require dirname(__DIR__).'/src/Service/PendingRefundCases.php';
require dirname(__DIR__).'/src/Service/CourseReceiptOwnershipJournal.php';
require dirname(__DIR__).'/src/Service/PendingRefundIntakePreparation.php';

function check(bool $v):void {if (!$v) throw new LogicException('FAC044 native reduction assertion');}
function rejected(callable $fn):void {
    try {$fn();} catch (DomainException) {return;} throw new LogicException('FAC044 unverified path accepted');
}
$pay='00000000-0000-4000-8000-000000000001';$invoice='00000000-0000-4000-8000-000000000002';
$a='00000000-0000-4000-8000-000000000003';$b='00000000-0000-4000-8000-000000000004';
$r=['reduction'=>['payment'=>$pay,'invoice'=>$invoice,'line_id'=>1,'reduction_cents'=>4000]];
$root=['uuid_payment'=>$pay,'uuid_factura'=>$invoice,'line_id'=>1];
$s=['ledger_cents'=>10000,'web_cents'=>10000,'protected_cents'=>7000,'receipts_verified'=>true,'owner_verified'=>true,
    'eligible_lots'=>[$a=>2000,$b=>8000],'receipt_attributions_by_lot'=>[
        $a=>$root+['root_movement_uuid'=>$a],$b=>$root+['root_movement_uuid'=>$b]]];
check(Producer::nativeReductionLots($s,[],$r,$pay)===[$a=>2000,$b=>1000]);
$bad=$s;$bad['receipt_attributions_by_lot'][$b]['uuid_payment']=$invoice;
rejected(fn()=>Producer::nativeReductionLots($bad,[],$r,$pay));
$bad=$s;$bad['receipt_attributions_by_lot'][$a]['incoming_transfer_uuid']=$a;
rejected(fn()=>Producer::nativeReductionLots($bad,[],$r,$pay));
$bad=$s;$bad['owner_verified']=false;
rejected(fn()=>Producer::nativeReductionLots($bad,[],$r,$pay));
rejected(fn()=>Producer::nativeReductionLots($s,[$a=>100],$r,$pay));
$bad=$s;$bad['web_cents']=9999;
rejected(fn()=>Producer::nativeReductionLots($bad,[],$r,$pay));
$grants=[['actor_id'=>'svc-fac044-intake','manage'=>true,'decide'=>false],
    ['actor_id'=>'operator','manage'=>true,'decide'=>true]];
check(Producer::nativeGrants(array_reverse($grants))===array_reverse($grants));
$bad=$grants;$bad[0]['decide']=true;
rejected(fn()=>Producer::nativeGrants($bad));
rejected(fn()=>Producer::nativeGrants([$grants[0]]));
check(Producer::nativeIdentity('case',1,$pay,'')===Producer::nativeIdentity('case',1,$pay,''));
check(Producer::nativeIdentity('request',1,$pay,'approval1')!==Producer::nativeIdentity('request',1,$pay,'approval2'));
$issuer=file_get_contents(dirname(__DIR__).'/scripts/issue-fac044-source.php');
check(str_contains($issuer,'prepareNativeReduction($sif,$web,') && str_contains($issuer,'native-reduction-grants.json')
    && str_contains($issuer,'signReviewed($pair,$fresh,$purpose,$approved,$key)'));
$cron=file_get_contents(dirname(__DIR__,2).'/intranet/scripts/cron/devolucions-incorporar-peticions.php');
check(str_contains($cron,"PHP_SAPI!=='cli'") && str_contains($cron,"getenv('SIF_ENV')!=='development'")
    && str_contains($cron,"getenv('INTRA_PENDING_REFUNDS_DIRECT_INTAKE_DEV')!=='1'")
    && str_contains($cron,"'--apply'") && !str_contains($cron,'putenv('));
echo "PASS FAC044 native UC090 lots, deterministic identity, independent grants, cron gates\n";
