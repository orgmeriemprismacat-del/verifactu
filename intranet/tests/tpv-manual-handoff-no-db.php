<?php
declare(strict_types=1);
require __DIR__.'/../app/IntranetTpvManualHandoff.php';
use IntranetTpvManualHandoff as H;
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
$row=['record'=>2,'type'=>'AUTHORIZATION','status'=>'MISSING_SOURCE','sif_status'=>'MISSING_SOURCE','legacy_status'=>'NOT_FOUND','sif_movement_count'=>0,'holder'=>'12345678X','order'=>'00001234','eur_cents'=>8000,'date'=>'2022-04-21','concept'=>'12345678X | Formació avançada'];
$result=['sif_available'=>true,'history_available'=>true,'rows'=>[$row,array_replace($row,['status'=>'HISTORICAL']),array_replace($row,['type'=>'REFUND']),array_replace($row,['status'=>'SIF_UNAVAILABLE']),array_replace($row,['sif_movement_count'=>1]),array_replace($row,['holder'=>''])]];
$session=[];H::remember($session,'meriem',$result);$token=$result['rows'][0]['manual_handoff'];
check(preg_match('/^[a-f0-9]{32}$/D',$token)===1,'opaque token');
foreach(array_slice($result['rows'],1) as $r)check(!isset($r['manual_handoff']),'ineligible row');
$h=H::resolve($session,'meriem',$token);
check($h===['holder'=>'12345678X','order'=>'00001234','amount'=>'80.00','date'=>'2022-04-21','concept'=>'12345678X | Formació avançada','method'=>'TPV'],'exact source fields');
foreach([['other',$token],['meriem','wrong'],['meriem',str_repeat('f',32)]] as [$actor,$id]){
    try{H::resolve($session,$actor,$id);throw new RuntimeException('Invalid token accepted');}
    catch(RuntimeException $e){check($e->getCode()===409,'invalid token rejected');}
}
$scope=['key'=>'I:12','kind'=>'CURS','fingerprint'=>str_repeat('a',64),'members'=>[['dni'=>'12345678X','title'=>'Formació avançada']]];
$p=['scopes'=>[$scope],'requires_review'=>0];$hist=['scopes'=>[$scope+['historical_search'=>true]],'requires_review'=>0];
$combined=H::mergeSearches($p,$hist);
check(count($combined['scopes'])===1&&!isset($combined['scopes'][0]['historical_search']),'dedupe normal and historical search');
check(H::suggest($h,$combined,false)==='I:12','exact unique holder / course candidate');
$other=array_replace($scope,['key'=>'I:13']);
check(H::suggest($h,['scopes'=>[$scope,$other],'requires_review'=>0],false)===null,'multiple editions require selection');
check(H::suggest($h,['scopes'=>[$scope],'requires_review'=>1],false)===null,'incomplete search no auto selection');
check(H::suggest($h,$combined,true)===null,'specialist uncertainty no auto selection');
check(H::suggest($h,['scopes'=>[array_replace($scope,['kind'=>'PACK'])],'requires_review'=>0],false)===null,'shared scope not auto selected');
check(H::suggest(array_replace($h,['concept'=>'other course']),$combined,false)===null,'different title not inferred');
$changed=H::mergeSearches($p,['scopes'=>[array_replace($scope,['fingerprint'=>str_repeat('b',64)])],'requires_review'=>0]);
check($changed['scopes']===[]&&$changed['requires_review']===1,'changed scope rejected');
$expired=$session;$expired['_tpv_manual_handoff']['at']=time()-901;
try{H::resolve($expired,'meriem',$token);throw new RuntimeException('Expired token accepted');}catch(RuntimeException $e){check($e->getCode()===409,'expired token');}
$incomplete=['sif_available'=>false,'history_available'=>true,'rows'=>[$row]];
H::remember($session,'meriem',$incomplete);
check(!isset($incomplete['rows'][0]['manual_handoff']),'unavailable SIF no handoff');
try{H::resolve($session,'meriem',$token);throw new RuntimeException('Stale token accepted');}catch(RuntimeException $e){check($e->getCode()===409,'new analysis invalidates tokens');}
echo "PASS FAC001 handoff, safe eligibility, actor/TTL, exact unique candidate and ambiguity\n";
