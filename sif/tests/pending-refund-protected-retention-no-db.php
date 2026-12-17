<?php
declare(strict_types=1);

use Prisma\Sif\Service\PendingRefundCases as Cases;
require dirname(__DIR__).'/src/Domain/TransitionalEnrollmentFundAvailability.php';
require dirname(__DIR__).'/src/Service/PendingRefundCases.php';

function check(bool $ok):void { if (!$ok) throw new LogicException('Unexpected retention result'); }
function reject(callable $fn):void {
    try { $fn(); } catch (DomainException) { return; }
    throw new RuntimeException('Unsafe retention accepted');
}
$id='11111111-1111-4111-8111-111111111111';
$a='22222222-2222-4222-8222-222222222222';
$b='33333333-3333-4333-8333-333333333333';
$c='44444444-4444-4444-8444-444444444444';
$before=[$a=>6000,$b=>4000];$after=[$a=>3500,$b=>0];
$reason='Acord acreditat: A-1 · Justificació: motiu';
$scope=Cases::retentionScope($id,2,'actor','split',$reason,42,$before,$after);
$source=['enrollment_id'=>42,'state'=>'X'];
$proof=['basis'=>'VERIFIED_RETENTION_DECISION','approved'=>true,'evidence_ref'=>'A-1',
    'retention_scope_hash'=>$scope['scope_hash']];
$snapshot=['ledger_cents'=>10000,'web_cents'=>10000,'protected_cents'=>6500,
    'receipts_verified'=>true,'owner_verified'=>true,'eligible_lots'=>$before];
$count=0;
Cases::assertProtectedRetention($snapshot,$before,$after);++$count;
Cases::assertProtectedRetention(array_replace($snapshot,['protected_cents'=>10000]),$before,[$a=>0,$b=>0]);++$count;
check(Cases::assertRetentionProof($scope,$source,$proof)===$proof);++$count;
check(Cases::assertRetentionProof($scope,array_replace($source,['state'=>'C']),$proof)===$proof);++$count;
check(Cases::retentionScope($id,2,'actor','split',$reason,42,array_reverse($before,true),array_reverse($after,true))===$scope);++$count;
foreach (['ledger_cents'=>9999,'web_cents'=>10001,'protected_cents'=>6499,
    'receipts_verified'=>false,'owner_verified'=>false,'eligible_lots'=>[$a=>5999,$b=>4001]] as $field=>$value) {
    reject(fn()=>Cases::assertProtectedRetention(array_replace($snapshot,[$field=>$value]),$before,$after));++$count;
}
foreach ([[$a=>3500],[$a=>3500,$b=>0,$c=>0],[$a=>6001,$b=>0],[$a=>-1,$b=>0],
    [$a=>'3500',$b=>0],$before] as $target) {
    reject(fn()=>Cases::assertProtectedRetention($snapshot,$before,$target));++$count;
}
reject(fn()=>Cases::assertProtectedRetention(array_replace($snapshot,['protected_cents'=>null]),$before,$after));++$count;
reject(fn()=>Cases::assertProtectedRetention(array_replace($snapshot,['protected_cents'=>6501]),$before,$after));++$count;
foreach (['basis'=>'OTHER','approved'=>false,'evidence_ref'=>'A-2','retention_scope_hash'=>str_repeat('c',64)] as $field=>$value) {
    reject(fn()=>Cases::assertRetentionProof($scope,$source,array_replace($proof,[$field=>$value])));++$count;
}
reject(fn()=>Cases::assertRetentionProof($scope,array_replace($source,['state'=>'1']),$proof));++$count;
reject(fn()=>Cases::assertRetentionProof($scope,array_replace($source,['enrollment_id'=>43]),$proof));++$count;
foreach ([[3,'actor','split',$reason,42,$after],[2,'other','split',$reason,42,$after],
    [2,'actor','retain',$reason,42,$after],[2,'actor','split',$reason.' diferent',42,$after],
    [2,'actor','split',$reason,43,$after],[2,'actor','split',$reason,42,[$a=>3499,$b=>1]]] as $args) {
    [$v,$actor,$action,$why,$enrollment,$target]=$args;
    $changed=Cases::retentionScope($id,$v,$actor,$action,$why,$enrollment,$before,$target);
    reject(fn()=>Cases::assertRetentionProof($changed,['enrollment_id'=>$enrollment,'state'=>'X'],$proof));++$count;
}
reject(fn()=>Cases::retentionScope($id,2,'actor','split','sense acord',42,$before,$after));++$count;
echo "PASS FAC044 independent retention scope and availability: $count scenarios\n";
