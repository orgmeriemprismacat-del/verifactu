<?php
declare(strict_types=1);
use Prisma\Sif\Service\PendingRefundRuntimeOwner as Owner;
require dirname(__DIR__,2).'/sif/src/autoload.php';
require dirname(__DIR__).'/app/IntranetWalletRetention.php';

$id='11111111-2222-4333-8444-555555555555';
$row=['case_id'=>$id,'dni'=>'D','enrollment_ids'=>[42],'version'=>2,'decide'=>true,
    'state'=>'DECISION_REQUIRED','origin'=>'Baixa','reserved_cents'=>500,'requested_cents'=>500,
    'authorized_cents'=>0,'confirmed_cents'=>0,'retention_preview_only'=>false,'protected_split_available'=>true,
    'decision_lots'=>[['short'=>'aaaaaaaa','enrollment'=>42,'cents'=>300],['short'=>'bbbbbbbb','enrollment'=>42,'cents'=>200]]];
$pick=static fn(array $rows)=>IntranetWalletRetention::selection($rows,42,'D',$id);
$case=$pick([$row]);
if (!Owner::canOfferRetention($row)||isset($case['dni'])) throw new LogicException();
$cmd=static fn(array $fields)=>IntranetWalletRetention::command($case,$fields+['case_id'=>$id,'version'=>2,
    'agreement'=>'Document 12','reason'=>'Baixa','selected'=>[]],'Operador');
foreach ([[],[300,1],[0,1]] as $amounts) {
    $out=Owner::protectedDispositionCommand($cmd(['selected'=>$amounts]));
    if ($out[4]!==($amounts?'split':'retain')||$out[5]!==$amounts) throw new LogicException();
}
function rejected(callable $run):void {
    try {$run();} catch (RuntimeException $e) {if ($e->getCode()===409)return;throw $e;}
    throw new LogicException('Expected refusal');
}
rejected(fn()=>$pick([$row,$row]));
foreach ([['dni'=>'B'],['enrollment_ids'=>[42,43]],['usoc_entity_account'=>true],['decide'=>false],
    ['retention_preview_only'=>true],['resolution'=>'CHANGE_PENDING'],['authorized_cents'=>1],
    ['transferred_cents'=>50,'requested_cents'=>550],['decision_lots'=>[]]] as $change) rejected(fn()=>$pick([$change+$row]));
foreach ([['version'=>1],['reason'=>' '],['agreement'=>''],['case_id'=>'B']] as $change) rejected(fn()=>$cmd($change));
foreach ([[0,0],[300,200],[301,0],[1,-1],[1],['1',0],[0,201]] as $bad) rejected(fn()=>$cmd(['selected'=>$bad]));
echo "OK FAC044 wallet retention\n";
