<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FinalDebtClaimExecution as FinalClaim;

function check(bool $valid,string $message): void
{
    if(!$valid) throw new RuntimeException($message);
}
$prefix='Reclamació final de pagament (UC012).';
$zero=['choice'=>'NO_PAYMENT','notes'=>$prefix,'reason'=>'Baixa no aprovat i no pagat','paid'=>0,
    'refund'=>0,'keep'=>0,'hold'=>0,'skip'=>false];
check(FinalClaim::validFinalIntent($zero),'Zero fixed original intent');
$partial=array_replace($zero,['choice'=>'KEEP','notes'=>$prefix."\nAcord acreditat i condicions de reserva.",'paid'=>3050,'keep'=>3050]);
check(FinalClaim::validFinalIntent($partial),'Partial full preservation');
foreach([['choice'=>'REVIEW'],['notes'=>$prefix],['notes'=>"Other agreement"],['keep'=>2000],['refund'=>100],['hold'=>3050],['skip'=>true]] as $bad){
    check(!FinalClaim::validFinalIntent(array_replace($partial,$bad)),'Invalid partial intent accepted');
}
$ticket=str_repeat('a',64);
$p=['web_hash'=>$ticket,'idpag'=>27,'paid_amount'=>'30.50','total_due'=>'100.00','tutor_hash'=>null];
$event=['RESULT'=>'REQUESTED','PAYLOAD_JSON'=>json_encode($p,JSON_THROW_ON_ERROR)];
$approval=['final_ticket'=>$ticket,'price_cents'=>10000,'idpag'=>27,'state'=>'1','decision'=>$partial+['tutor_hash'=>null],
    'fiscal'=>['fiscal_action'=>'RECTIFICATION_COMPLETED'],'protected_cents'=>0,
    'release'=>['basis'=>'APPROVED_CANCELLATION_RELEASE','approved'=>true,'released_cents'=>10000]];
FinalClaim::assertTransitionalApproval($event,$approval);
$unpaid=$approval;$unpaid['decision']=$zero+['tutor_hash'=>null];$unpaid['release']=null;
FinalClaim::assertTransitionalApproval(array_replace($event,['PAYLOAD_JSON'=>json_encode(array_replace($p,['paid_amount'=>'0.00']),JSON_THROW_ON_ERROR)]),$unpaid);
foreach([['protected_cents'=>100],['final_ticket'=>str_repeat('b',64)],['idpag'=>31],
    ['fiscal'=>['fiscal_action'=>'NO_FISCAL_EFFECT']],['release'=>['basis'=>'APPROVED_CANCELLATION_RELEASE','approved'=>true,'released_cents'=>3050]],
    ['decision'=>array_replace($approval['decision'],['choice'=>'REFUND_TOTAL','keep'=>0,'refund'=>3050])]] as $bad){
    try { FinalClaim::assertTransitionalApproval($event,array_replace($approval,$bad)); }
    catch(SifException) { continue; }
    throw new RuntimeException('Invalid FINAL fiscal approval accepted');
}
$native=['binding'=>['owner'=>'PACK'],'intent'=>$zero,'request'=>'SPECIALIST-'.str_repeat('a',32),
    'final_ticket'=>$ticket,'plan'=>['partitions'=>['UNPAID'=>['lots'=>[],'invoice_ids'=>[]]],'receipt_proofs'=>[]]];
FinalClaim::assertSpecialistPackPlan($native);
foreach([
    ['binding'=>['owner'=>'GRUP']],['intent'=>$partial],['final_ticket'=>'bad'],
    ['plan'=>['partitions'=>['UNPAID'=>['lots'=>['lot'=>1],'invoice_ids'=>[]]],'receipt_proofs'=>[]]],
    ['plan'=>['partitions'=>['UNPAID'=>['lots'=>[],'invoice_ids'=>['doc']]],'receipt_proofs'=>[]]],
    ['plan'=>['partitions'=>['UNPAID'=>['lots'=>[],'invoice_ids'=>[]]],'receipt_proofs'=>['lot'=>'proof']]]
] as $bad){
    try { FinalClaim::assertSpecialistPackPlan(array_replace($native,$bad)); }
    catch(SifException) { continue; }
    throw new RuntimeException('Invalid native FINAL PACK approval accepted');
}
echo "FINAL X cancellation policy no-db: PASS\n";
