<?php
declare(strict_types=1);
foreach(['Service/ExpiredRedsysRecoveryProof','Service/SignedDeniedCourseIntentProof','Service/ExpiredRedsysRecoveryProducer'] as $p)require __DIR__.'/../src/'.$p.'.php';
use Prisma\Sif\Service\ExpiredRedsysRecoveryProof as Proof;
use Prisma\Sif\Service\ExpiredRedsysRecoveryProducer as Producer;
$n=0;function check(bool $v):void{global $n;if(!$v)throw new RuntimeException('fixture failed');++$n;}
function rejected(callable $f):void{try{$f();}catch(RuntimeException|JsonException $e){check(true);return;}throw new RuntimeException('fixture unexpectedly accepted');}
$now=strtotime('2027-01-01T04:30:00Z');$key=str_repeat('a',64);
$fixture=['version'=>1,'environment'=>'production','merchant_code'=>'01234567','generated_at'=>'2027-01-01 04:00:00','orders'=>[]];
foreach(Proof::SOURCES as $idx=>$source)$fixture['orders'][]=['uuid_intent'=>sprintf('00000000-0000-4000-8000-%012d',$idx),'ds_order'=>'9999Test000'.$idx,'source_type'=>$source,'amount'=>'60.00','currency'=>'EUR','terminal'=>'001','expires_at'=>'2027-01-01 03:00:00'];
// Fixture only: not a real provider, bank response or approved query contract.
$provider=fn(array $row)=>$row+['outcome'=>'FINAL_UNPAID','verified_at'=>'2027-01-01 04:00:00','bank_final_closed'=>true,'bank_verified_unpaid'=>true,'bank_non_payable'=>true,'bank_reference'=>'FIXTURE-'.$row['ds_order'],'authenticated_evidence'=>'TEST ONLY '.$row['ds_order']];
foreach(['01234567','012345678'] as $merchant){
    $fixture['merchant_code']=$merchant;
    $collect=fn($q,$b=null)=>Producer::collect(json_encode($b??$fixture),$key,$merchant,'production',$q,$now);
    $res=$collect($provider);check(count($res['evidence'])===5&&$res['unresolved']===0);
    $proofs=Proof::authenticate($res['manifest'],$key,$merchant,fn($h)=>hash('sha256',$res['evidence'][$h]),$now,'production');
    foreach($proofs as $i=>$proof)check($proof->sourceType()===Proof::SOURCES[$i]);
    $res=$collect(fn($r)=>null);check($res['unresolved']===5&&$res['evidence']===[]);
    $res=$collect(fn($r)=>array_replace($provider($r),['outcome'=>'UNKNOWN']));check($res['unresolved']===5&&$res['evidence']===[]);
    foreach(['merchant_code'=>'OTHER','terminal'=>'002','ds_order'=>'9999Other','amount'=>'1.00','environment'=>'development','bank_final_closed'=>false,'bank_non_payable'=>false,'bank_verified_unpaid'=>false,'verified_at'=>'2027-01-01 02:00:00','authenticated_evidence'=>''] as $k=>$v)rejected(fn()=>$collect(fn($r)=>array_replace($provider($r),[$k=>$v])));
    $bad=$fixture;$bad['orders'][]=$bad['orders'][0];$called=0;$spy=function($r)use(&$called){++$called;return null;};rejected(fn()=>$collect($spy,$bad));check($called===0);
    rejected(fn()=>$collect(fn($r)=>throw new RuntimeException('provider unavailable')));
}
echo 'PASS '.$n.' offline producer checks'.PHP_EOL;
