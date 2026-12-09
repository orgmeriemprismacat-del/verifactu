<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\NovicePromotionVerifiedHolderSummary as Balance;
use Prisma\Sif\Exception\SifException;
$p=0;
function check(bool $ok):void{global $p;if(!$ok)throw new RuntimeException('UC111 holder balance check failed');$p++;}
function rejects(callable $fn):void{global $p;try{$fn();}catch(SifException $e){$p++;return;}throw new RuntimeException('Expected rejection');}
check(Balance::emptyBalance()===['total_available_amount'=>'0.00',
  'monetary_available_amount'=>'0.00','promotional_available_amount'=>'0.00','monetary_credits'=>[],'promotional_rights'=>[]]);
$source=[
 'total_available_amount'=>'35.00','monetary_available_amount'=>'10.00',
 'promotional_available_amount'=>'25.00','uuid'=>'SECRET',
 'details'=>['monetary_credits'=>[[
   'source_type'=>'WITHDRAWAL_CREDIT','source_id'=>'SECRET-ID',
   'original_amount'=>'15.00','available_amount'=>'10.00','status'=>'ACTIVE',
 ]],'promotional_rights'=>[[
   'display_status'=>'PARTIALLY_USED','delivery_status'=>'SENT',
   'original_amount'=>'70.00','applied_amount'=>'40.00','reserved_amount'=>'5.00',
   'available_amount'=>'25.00','issued_at'=>'2026-10-17 00:00:00',
   'expires_at'=>'2027-10-17 00:00:00',
   'uuid_entitlement'=>'SECRET-UUID','identity'=>'SECRET-NIF',
   'origin'=>['product_code'=>'JASOM','product_edition'=>'2026/10','enrollment_id'=>'SECRET-ENROLLMENT'],
   'applications'=>[[
     'status'=>'APPLIED','amount'=>'40.00','destination_product_code'=>'CURS-01',
     'uuid_application'=>'SECRET-APPLICATION','invoice_number'=>'SENSITIVE-INVOICE',
   ]],
 ]]]
];
$projected=Balance::publicProjection($source);
check(count($projected)===5);
check($projected['total_available_amount']==='35.00');
check($projected['promotional_available_amount']==='25.00');
check(count($projected['promotional_rights'])===1);
check($projected['monetary_credits']===[['source_type'=>'WITHDRAWAL_CREDIT','original_amount'=>'15.00','available_amount'=>'10.00','status'=>'ACTIVE']]);
$right=$projected['promotional_rights'][0];
foreach(['uuid_entitlement','identity','delivery_status','token','code','id_insc'] as $secret){check(!array_key_exists($secret,$right));}
check($right['origin']===['product_code'=>'JASOM','product_edition'=>'2026/10']);
check($right['applications']===[['status'=>'APPLIED','amount'=>'40.00','destination_product_code'=>'CURS-01']]);
check(!str_contains(json_encode($projected),'SECRET'));
foreach(['total_available_amount','monetary_available_amount','promotional_available_amount'] as $name){
  foreach(['-1.00','1e2','01.00',null,1.0,'999999999999.00'] as $value){
    $bad=$source;$bad[$name]=$value;rejects(static fn()=>Balance::publicProjection($bad));
  }
}
$bad=$source;$bad['details']['promotional_rights']='not array';rejects(static fn()=>Balance::publicProjection($bad));
$bad=$source;$bad['details']['promotional_rights']=[['available_amount'=>'5.00']];rejects(static fn()=>Balance::publicProjection($bad));
$bad=$source;unset($bad['details']['promotional_rights'][0]['origin']);rejects(static fn()=>Balance::publicProjection($bad));
$bad=$source;$bad['details']['promotional_rights'][0]['applications']='broken';rejects(static fn()=>Balance::publicProjection($bad));
$bad=$source;$bad['details']['promotional_rights']=array_fill(0,101,$source['details']['promotional_rights'][0]);rejects(static fn()=>Balance::publicProjection($bad));
echo "UC111 verified holder balance pure: {$p} PASS / 0 FAIL; no database, HMAC or HTTP.\n";
