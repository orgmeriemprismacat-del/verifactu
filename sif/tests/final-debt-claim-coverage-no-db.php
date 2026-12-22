<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy;
use Prisma\Sif\Service\CoursePayerInvitation;
use Prisma\Sif\Service\FinalGroupPayableDebtEvidence;

function check(bool $valid,string $label): void
{
    if(!$valid) throw new RuntimeException($label);
}
$policy=new ConfirmedReceiptInvoiceRoutingPolicy();
$receipt='UC014-PREFLIGHT-IDPAG-27';
$empty=$policy->plan('100.00','0.00','100.00',[],27,$receipt);
check($empty['new_invoice_amount']==='100.00'&&$empty['existing_coverage_total']==='0.00','Unbilled commercial obligation read-only plan');
$coverage=[['uuid_factura'=>'12345678-1234-4234-8234-123456789abc','issue_order'=>1,'covered_amount'=>'30.00','allocated_before'=>'30.00']];
$partial=$policy->plan('100.00','30.00','70.00',$coverage,27,$receipt);
check($partial['new_invoice_amount']==='70.00'&&$partial['invoice_allocations']===[],'Unbilled remainder excludes paid coverage');
$full=[array_replace($coverage[0],['covered_amount'=>'100.00'])];
$plan=$policy->plan('100.00','30.00','70.00',$full,27,$receipt);
check($plan['new_invoice_amount']===null&&$plan['invoice_allocations'][0]['amount']==='70.00','Full fiscal coverage not duplicated');
foreach([
    fn()=>$policy->plan('100.00','20.00','80.00',$coverage,27,$receipt),
    fn()=>$policy->plan('100.00','30.00','70.00',$coverage,27,$receipt,'PREINVOICE_REQUIRED')
] as $bad){
    try {$bad();} catch(SifException $e){if($e->getCode()===409) continue;throw $e;}
    throw new RuntimeException('Invalid/missing mandatory fiscal evidence accepted');
}
$row=['ID'=>27,'IDPAG'=>42,'TIPUS_INSC'=>'I','active'=>'1','A_PAGAR'=>'100.00','PAGAMENT'=>'30.00','TIPUS_DESC'=>'0','VALID_DESC'=>'1'];
$job=['enrollment_id'=>27,'idpag'=>42,'pending_cents'=>7000];
$profile=['send'=>true,'rotate'=>false];
check(CoursePayerInvitation::eligible($row,$job,$profile),'Ordinary payer invitation active');
check(!CoursePayerInvitation::eligible(array_replace($row,['A_PAGAR'=>'invalid']),$job,['send'=>false,'rotate'=>false]),'Denied ordinary profile short circuits before reading amounts');
check(!CoursePayerInvitation::eligible(array_replace($row,['active'=>'M']),$job,$profile),'Ordinary Payer V2 does not gain a new M mutation path');
echo "FAC027 canonical receipt coverage and ordinary invitation boundaries PASS\n";

$member=['ID'=>10,'TIPUS_INSC'=>'G','ENTITAT'=>null,'state'=>'1','A_PAGAR'=>'100.00','PAGAMENT'=>'30.00'];
$group=[$member,array_replace($member,['ID'=>20,'state'=>'M','PAGAMENT'=>'100.00']),array_replace($member,['ID'=>30,'PAGAMENT'=>'0.00'])];
$amounts=FinalGroupPayableDebtEvidence::memberAmounts($group,10);
check($amounts['total']===30000&&$amounts['paid']===13000&&$amounts['pending']===7000,'Only selected member balance is claimed');
foreach([
    fn()=>FinalGroupPayableDebtEvidence::memberAmounts($group,20),
    fn()=>FinalGroupPayableDebtEvidence::memberAmounts([$member,$member],10),
    fn()=>FinalGroupPayableDebtEvidence::memberAmounts([array_replace($member,['state'=>'X'])],10),
    fn()=>FinalGroupPayableDebtEvidence::memberAmounts([array_replace($member,['PAGAMENT'=>'101.00'])],10),
    fn()=>FinalGroupPayableDebtEvidence::memberAmounts([array_replace($member,['ENTITAT'=>2])],10)
] as $bad){
    try {$bad();} catch(SifException $e){if($e->getCode()===409) continue;throw $e;}
    throw new RuntimeException('Invalid original group proof accepted');
}
echo "FAC027 individual group member balance boundaries PASS\n";
