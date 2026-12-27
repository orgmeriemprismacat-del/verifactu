<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy;
use Prisma\Sif\Service\CoursePayerInvitation;
use Prisma\Sif\Service\FinalGroupPayableDebtEvidence;
use Prisma\Sif\Service\FinalDebtClaimExecution;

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

$pack=array_map(static fn(array $m):array=>array_replace($m,['TIPUS_INSC'=>'P']),$group);
$packAmounts=FinalGroupPayableDebtEvidence::memberAmounts($pack,10,'PACK');
check($packAmounts['pending']===7000&&$packAmounts['total']===30000,'PACK selected course not whole purchase');
foreach([
    fn()=>FinalGroupPayableDebtEvidence::memberAmounts([$pack[0]],10,'PACK'),
    fn()=>FinalGroupPayableDebtEvidence::memberAmounts([$pack[0],$group[1]],10,'PACK'),
    fn()=>FinalGroupPayableDebtEvidence::memberAmounts([$pack[0],array_replace($pack[1],['state'=>'X'])],10,'PACK')
] as $bad){
    try {$bad();} catch(SifException $e){if($e->getCode()===409) continue;throw $e;}
    throw new RuntimeException('Invalid PACK proof accepted');
}
$expiry=(new DateTimeImmutable('@'.(time()+600)))->format(DATE_ATOM);
foreach(['GRUP','PACK'] as $source){
    $url='https://pay-dev.prisma.cat/pagaments/gp4.'.$source.'.17.';
    $inv=['source'=>$source,'idpag'=>27,'status'=>'ROTATED','version'=>17,'expires_at'=>$expiry,'url'=>$url.'randomCipherA'];
    $a=FinalDebtClaimExecution::groupedInvitationEvidence($inv,$source,27);
    $b=FinalDebtClaimExecution::groupedInvitationEvidence(array_replace($inv,['url'=>$url.'randomCipherB']),$source,27);
    check($a['url']!==$b['url']&&$a['generation_hash']===$b['generation_hash'],'Random encryption does not replace invitation generation');
    $new=FinalDebtClaimExecution::groupedInvitationEvidence(array_replace($inv,['version'=>18,'url'=>'https://pay-dev.prisma.cat/pagaments/gp4.'.$source.'.18.randomCipher']),$source,27);
    check($new['generation_hash']!==$a['generation_hash'],'Rotated generation requires reconciliation');
    foreach([['status'=>'REVOKED'],['version'=>18],['idpag'=>28],['expires_at'=>(new DateTimeImmutable('@1'))->format(DATE_ATOM)]] as $bad){
        try {FinalDebtClaimExecution::groupedInvitationEvidence(array_replace($inv,$bad),$source,27);}
        catch(SifException $e){if($e->getCode()===409) continue;throw $e;}
        throw new RuntimeException('Invalid shared generation accepted');
    }
}
echo "FAC027 PACK and randomized native generation boundaries PASS\n";

foreach(['GRUP'=>$group,'PACK'=>$pack] as $source=>$members){
    $entityMembers=array_map(static fn(array $m):array=>array_replace($m,['ENTITAT'=>'B12345678']),$members);
    $proof=FinalGroupPayableDebtEvidence::memberAmounts($entityMembers,10,$source,'B12345678');
    check($proof['pending']===7000,'Only selected shared entity member debt');
    foreach([null,'','B87654321'] as $foreign){
        $mixed=$entityMembers;$mixed[1]['ENTITAT']=$foreign;
        try {FinalGroupPayableDebtEvidence::memberAmounts($mixed,10,$source,'B12345678');}
        catch(SifException $e){if($e->getCode()===409) continue;throw $e;}
        throw new RuntimeException('Mixed entity scope accepted');
    }
}
$mandate=['CIF'=>'B12345678','ID_RESP'=>'11','NOM'=>'Nom','COGNOMS'=>'Responsable','CORREU'=>'payer@example.test','DATAI'=>'2026-01-01','DATAF'=>null];
$contact=['id_insc'=>10,'uuid'=>'authorization','version'=>17,'document'=>'DOCUMENT',
    'email_hash'=>hash('sha256','payer@example.test'),'scope_hash'=>hash('sha256','before-M')];
foreach(['GRUP','PACK'] as $source){
    [$resolved,$scope,$authority]=Prisma\Sif\Service\DebtClaimDefaulterSharedScope::validateEntityMandate('B12345678',$source,$contact,$mandate);
    [$after,$afterScope,$afterAuthority]=Prisma\Sif\Service\DebtClaimDefaulterSharedScope::validateEntityMandate(
        'B12345678',$source,array_replace($contact,['scope_hash'=>hash('sha256','after-M')]),$mandate);
    check($scope!==$afterScope&&$authority===$afterAuthority&&$resolved['greeting']==='Nom','M changes OTP scope, not mandate authority');
    [,, $changed]=Prisma\Sif\Service\DebtClaimDefaulterSharedScope::validateEntityMandate(
        'B12345678',$source,$contact,array_replace($mandate,['ID_RESP'=>'12']));
    check($changed!==$authority,'Changed mandate invalidates FINAL proof');
    [,, $rotated]=Prisma\Sif\Service\DebtClaimDefaulterSharedScope::validateEntityMandate(
        'B12345678',$source,array_replace($contact,['version'=>18]),$mandate);
    check($rotated!==$authority,'Rotated generation invalidates FINAL proof');
}
try {Prisma\Sif\Service\DebtClaimDefaulterSharedScope::validateEntityMandate(
    'B12345678','PACK',array_replace($contact,['uuid'=>'']),$mandate);}
catch(DomainException) {echo "FAC027 shared entity amount and mandate boundaries PASS\n";return;}
throw new RuntimeException('Entity PACK without explicit authorization accepted');
