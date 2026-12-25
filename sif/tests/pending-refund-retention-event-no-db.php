<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases as Cases;
require dirname(__DIR__).'/src/autoload.php';

function check(bool $ok):void { if (!$ok) throw new LogicException('Unexpected retention anchor'); }
function reject(callable $fn):void {
    try { $fn(); } catch (DomainException) { return; }
    throw new RuntimeException('Unsafe retention anchor accepted');
}
$id='11111111-1111-4111-8111-111111111111';
$a='22222222-2222-4222-8222-222222222222';
$b='33333333-3333-4333-8333-333333333333';
$before=[$a=>6000,$b=>4000];$after=[$a=>3500,$b=>0];
$reason='Acord acreditat: A-1 · Justificació: motiu';
$locked=[['enrollment_id'=>42,'lot_uuid'=>$a,'reserved_cents'=>6000],
    ['enrollment_id'=>42,'lot_uuid'=>$b,'reserved_cents'=>4000]];
$scope=Cases::retentionScope($id,2,'actor','split',$reason,42,$before,$after);
$legacy=Cases::splitDecisionEvidence($locked,[3500,0],10000);
$sealed=Cases::sealRetentionAllocation($scope,$legacy);
$event=['version'=>'3','actor_id'=>'actor','action_name'=>'split',
    'reason'=>$reason.' · Retorn: 35.00 EUR · Conservat: 65.00 EUR',
    'allocation_json'=>json_encode($sealed,JSON_THROW_ON_ERROR)];
$expected=$scope+['event_version'=>3,'retained_cents'=>6500];
$count=0;
check(Cases::decodeRetentionEvent($id,$event)===$expected);++$count;
check(Cases::splitReplaySelection($sealed)===[3500,0]);++$count;
check(Cases::splitReplaySelection($legacy)===[3500,0]);++$count;
check(Cases::splitReplaySelection([3500,0])===[3500,0]);++$count;
$reordered=array_reverse($sealed,true);
$reordered['lots']=array_map(static fn(array $r):array=>array_reverse($r,true),$sealed['lots']);
check(Cases::decodeRetentionEvent($id,array_replace($event,['allocation_json'=>json_encode($reordered)]))===$expected);++$count;
foreach (['version'=>'4','actor_id'=>'other','action_name'=>'retain',
    'reason'=>$reason.' · Retorn: 35.00 EUR · Conservat: 65.01 EUR'] as $k=>$v) {
    reject(fn()=>Cases::decodeRetentionEvent($id,array_replace($event,[$k=>$v])));++$count;
}
reject(fn()=>Cases::decodeRetentionEvent('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',$event));++$count;
reject(fn()=>Cases::decodeRetentionEvent($id,array_replace($event,['reason'=>str_replace('A-1','A-2',$event['reason'])])));++$count;
foreach ([$legacy,[3500,0],array_replace($sealed,['retention_scope_hash'=>str_repeat('f',64)]),
    array_replace($sealed,['requested_cents'=>9999]),array_replace($sealed,['selected'=>[3499,1]])] as $bad) {
    reject(fn()=>Cases::decodeRetentionEvent($id,array_replace($event,['allocation_json'=>json_encode($bad)])));++$count;
}
$bad=$sealed;$bad['lots'][1]['enrollment_id']=43;
reject(fn()=>Cases::decodeRetentionEvent($id,array_replace($event,['allocation_json'=>json_encode($bad)])));++$count;
$other=Cases::retentionScope($id,2,'actor','split',$reason,42,$before,[$a=>3499,$b=>1]);
reject(fn()=>Cases::sealRetentionAllocation($other,$legacy));++$count;
$retain=Cases::retentionScope($id,2,'actor','retain',$reason,42,$before,[$a=>0,$b=>0]);
$full=Cases::sealRetentionAllocation($retain,[]);
$fullEvent=['version'=>3,'actor_id'=>'actor','action_name'=>'retain','reason'=>$reason,
    'allocation_json'=>json_encode($full)];
check(Cases::decodeRetentionEvent($id,$fullEvent)===$retain+['event_version'=>3,'retained_cents'=>10000]);++$count;
foreach ([[],array_replace($full,['requested_cents'=>9999]),array_replace($full,['retention_scope_hash'=>str_repeat('f',64)])] as $bad) {
    reject(fn()=>Cases::decodeRetentionEvent($id,array_replace($fullEvent,['allocation_json'=>json_encode($bad)])));++$count;
}
$bad=$full;$bad['lots'][0]['authorized_cents']=1;$bad['lots'][0]['retained_cents']=5999;
reject(fn()=>Cases::decodeRetentionEvent($id,array_replace($fullEvent,['allocation_json'=>json_encode($bad)])));++$count;
echo "PASS FAC044 retention event anchors: $count scenarios\n";

$owner=Prisma\Sif\Service\NativeProtectedRefundProjectionOwner::class;
$fence=Prisma\Sif\Service\SharedTransitionalProjectionFence::class;
$provider=Prisma\Sif\Service\PendingRefundRetentionEvidenceProvider::class;
$base=['legacy_db'=>['user'=>'reader']];
$private=['web_writer'=>['dsn'=>'mysql:dbname=web_dev','user'=>'writer','password'=>'fake-test'], 'all_channel_coverage'=>static fn()=>false];
check(!($fence::fromPrivateConfiguration($base,$private) instanceof $provider));
check($fence::fromPrivateConfiguration($base,$private+['retention_protection'=>static fn()=>[], 'retention_receipt_approval'=>static fn()=>false]) instanceof $provider);
$source=['enrollment_id'=>42,'idpag'=>12,'state'=>'X'];
$proof=['enrollment_id'=>42,'idpag'=>12,'state'=>'X','basis'=>'VERIFIED_RETENTION_DECISION','approved'=>true,
    'evidence_ref'=>'A-1','retention_scope_hash'=>$scope['scope_hash'],'protected_cents'=>6500];
check($owner::validateProof($source,$scope,$proof)===$proof);
foreach (['protected_cents'=>6499,'idpag'=>13,'approved'=>false,'retention_scope_hash'=>str_repeat('a',64)] as $key=>$value)
    reject(fn()=>$owner::validateProof($source,$scope,array_replace($proof,[$key=>$value])));
echo "PASS FAC044 native protected proof binding (synthetic)\n";
