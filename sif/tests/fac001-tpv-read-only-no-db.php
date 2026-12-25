<?php
declare(strict_types=1);
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Service/TpvMovementInspection.php';
require __DIR__.'/../../intranet/app/IntranetTpvInspection.php';

use Prisma\Sif\Service\TpvMovementInspection as I;
use Prisma\Sif\Exception\SifException;

function same(mixed $actual,mixed $expected,string $label): void {
    if ($actual!==$expected) throw new RuntimeException($label.': '.var_export($actual,true).' expected '.var_export($expected,true));
}
$r=['source_line'=>2,'ds_order'=>'00001234','movement_type'=>'CHARGE','amount'=>'50.00','movement_date'=>'2026-12-24'];
$p=['UUID_PAYMENT'=>'uuid1','TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'REDSYS','IMPORT'=>'50.00','DATA_MOVIMENT'=>'2026-12-24 10:00:00','DS_ORDER'=>'00001234','ESTAT'=>'CONFIRMED'];
$n=['DS_ORDER'=>'00001234','IMPORT'=>'50.00','RESPONSE_CODE'=>'0000','STATUS'=>'VALIDATED','SIGNATURE_VALID'=>1,'PAYLOAD_HASH'=>'hash'];
$e=['DS_ORDER'=>'00001234','IMPORT'=>'50.00','RESPONSE_CODE'=>'0000','STATUS'=>'CAPTURED','PAYLOAD_HASH'=>'hash'];
$a=['k:UUID1'=>[['INVOICE_UUID'=>'f1','IMPORT_ASSIGNAT'=>'20.00'],['INVOICE_UUID'=>'f2','IMPORT_ASSIGNAT'=>'30.00']]];
same(I::validate(['action'=>'inspect_tpv_file','rows'=>[$r]]),[$r],'valid request');
foreach ([
    ['action'=>'reconcile_tpv_file','rows'=>[$r]],
    ['action'=>'inspect_tpv_file','rows'=>[$r,$r]],
    ['action'=>'inspect_tpv_file','rows'=>[array_replace($r,['movement_date'=>'2026-02-31'])]],
    ['action'=>'inspect_tpv_file','rows'=>[array_replace($r,['amount'=>'-1.00'])]],
] as $bad) {
    try { I::validate($bad); throw new RuntimeException('Invalid payload accepted'); }
    catch(SifException $ex) { same($ex->getCode(),422,'validation error'); }
}
$status=static fn(array $payments=[],array $notifs=[],array $signed=[],array $alloc=[],bool $dup=false)=>I::classify($r,$payments,$notifs,$signed,$alloc,$dup);
same($status()['status'],'MISSING_SOURCE','no movements');
same($status([$p])['sif_movement_count'],1,'payment found even without notification');
same($status([$p],[],[],$a)['difference_code'],'SIF_CHARGE_WITH_UNCONFIRMED_SOURCE','existing payment not hidden');
$migration=array_replace($p,['SOURCE_CHANNEL'=>'MIGRATION']);
same($status([$migration],[],[],$a)['status'],'MATCHED','verified historical import');
same($status([$migration],[],[],$a)['difference_code'],'SIF_HISTORICAL_NO_TPV_EVIDENCE','historical reason');
same($status([$migration],[],[],[])['status'],'CONFLICT','historical allocation still required');
same($status([array_replace($migration,['IMPORT'=>'49.99'])],[],[],$a)['status'],'CONFLICT','historical amount still checked');
same($status([$migration],[array_replace($n,['SIGNATURE_VALID'=>0])],[],$a)['status'],'CONFLICT','invalid historical evidence not ignored');
same($status([array_replace($p,['SOURCE_CHANNEL'=>'REDSYS_CALLBACK'])],[],[],$a)['difference_code'],'SIF_CHARGE_WITH_UNCONFIRMED_SOURCE','new payment warning');
same($status([],[$n])['status'],'PENDING','worker pending');
same($status([],[],[$e])['status'],'PENDING','signed evidence pending');
same($status([$p],[$n],[$e],$a)['status'],'MATCHED','multi-invoice full allocation');
same($status([$p],[$n],[$e],[])['difference_code'],'SIF_ALLOCATION_AMOUNT_MISMATCH','no allocation');
same($status([$p],[$n],[],['k:UUID1'=>[['INVOICE_UUID'=>null,'IMPORT_ASSIGNAT'=>'50.00']]])['difference_code'],'SIF_INVALID_ALLOCATION','orphan invoice');
same($status([$p],[$n],[],['k:UUID1'=>[['INVOICE_UUID'=>'a','IMPORT_ASSIGNAT'=>'49.99']]])['status'],'CONFLICT','allocation mismatch');
same($status([array_replace($p,['IMPORT'=>'49.99'])],[$n],[],$a)['status'],'CONFLICT','amount mismatch');
same($status([array_replace($p,['DATA_MOVIMENT'=>'2026-12-25'])],[$n],[],$a)['status'],'CONFLICT','date mismatch');
same($status([array_replace($p,['ESTAT'=>'PENDING'])],[$n],[],$a)['status'],'PENDING','movement pending');
same($status([$p,$p],[$n],[],$a)['status'],'DUPLICATE','multiple payment matches');
same($status([$p],[$n],[],$a,true)['status'],'DUPLICATE','duplicate csv');
same($status([$p],[$n],[array_replace($e,['PAYLOAD_HASH'=>'different'])],$a)['status'],'CONFLICT','signed source conflict');
$refund=array_replace($r,['movement_type'=>'REFUND','amount'=>'20.00']);
$refundP=array_replace($p,['UUID_PAYMENT'=>'r1','TIPUS_MOVIMENT'=>'REFUND','IMPORT'=>'20.00']);
$another=array_replace($refundP,['UUID_PAYMENT'=>'r2','IMPORT'=>'10.00']);
$refundAlloc=['k:R1'=>[['INVOICE_UUID'=>'f1','IMPORT_ASSIGNAT'=>'20.00']]];
same(I::classify($refund,[$p,$refundP,$another],[$n],[$e],$refundAlloc)['status'],'MATCHED','distinct partial refund, original notification for 50');
same(I::classify($refund,[$p],[$n],[$e],[])['status'],'MISSING_SOURCE','original charge is not a refund');
same(I::classify($refund,[$refundP,$refundP],[$n],[$e],$refundAlloc)['status'],'DUPLICATE','ambiguous same partial refund');

$base=['record'=>2,'status'=>'PARSED','order'=>'00001234','type'=>'AUTHORIZATION','eur_cents'=>5000,'date'=>'2026-12-24','legacy_status'=>'ORDER_CANDIDATE'];
$reply=['_http_status'=>200,'ok'=>true,'status'=>'INSPECTED','mutation_performed'=>false,'items'=>[$status()]];
$project=static fn(array $rows,?array $reply,bool $history=true)=>IntranetTpvInspection::project($rows,$reply,$history);
same($project([$base],$reply)['rows'][0]['status'],'HISTORICAL','exact historical only');
same($project([array_replace($base,['legacy_status'=>'HOLDER_CANDIDATE'])],$reply)['rows'][0]['status'],'POSSIBLE_MATCH','holder candidate is not exact');
same($project([array_replace($base,['legacy_status'=>'NOT_FOUND'])],$reply)['rows'][0]['status'],'MISSING_SOURCE','both sources checked absent');
same($project([array_replace($base,['legacy_status'=>'NOT_CHECKED'])],$reply,false)['rows'][0]['status'],'INCOMPLETE','GESTIO unavailable');
same($project([$base],null)['rows'][0]['status'],'SIF_UNAVAILABLE','no SIF coverage');
same($project([$base],array_replace($reply,['items'=>[]]))['rows'][0]['status'],'SIF_UNAVAILABLE','incomplete SIF coverage');
same($project([$base],array_replace($reply,['mutation_performed'=>true]))['rows'][0]['status'],'SIF_UNAVAILABLE','mutation response rejected');
same($project([array_replace($base,['legacy_status'=>'NOT_FOUND'])],array_replace($reply,['items'=>[$status([$p],[$n],[$e],$a)]]))['rows'][0]['status'],'MATCHED','SIF sufficient, no historical movement required');
same($project([array_replace($base,['legacy_status'=>'AMOUNT_CONFLICT'])],array_replace($reply,['items'=>[$status([$p],[$n],[$e],$a)]]))['rows'][0]['status'],'CONFLICT','cross-source amount conflict');
$imported=$project([$base],array_replace($reply,['items'=>[$status([$migration],[],[],$a)]]))['rows'][0];
same($imported['status'],'MATCHED','imported row registered');
same($imported['difference_code'],'SIF_HISTORICAL_NO_TPV_EVIDENCE','retain historical explanation');
$unconfirmed=array_replace($reply,['items'=>[$status([$p],[],[],$a)]]);
$warning=$project([$base],$unconfirmed)['rows'][0];
same($warning['status'],'REGISTERED_EVIDENCE_PENDING','historic registered vs missing callback');
same($warning['sif_status'],'REGISTERED_EVIDENCE_PENDING','SIF warning not discrepancy');
same($warning['difference_code'],'SIF_CHARGE_WITH_UNCONFIRMED_SOURCE','retain evidence warning');
same($project([array_replace($base,['legacy_status'=>'NOT_FOUND'])],$unconfirmed)['rows'][0]['status'],'REGISTERED_EVIDENCE_PENDING','registered SIF even without legacy');
same($project([array_replace($base,['legacy_status'=>'AMOUNT_CONFLICT'])],$unconfirmed)['rows'][0]['status'],'CONFLICT','actual historical conflict is not hidden');
same($project([$base],array_replace($reply,['items'=>[$status([array_replace($p,['IMPORT'=>'49.99'])],[],[],$a)]]))['rows'][0]['status'],'CONFLICT','actual amount mismatch retained');

same($project([array_replace($base,['status'=>'IGNORED'])],null)['rows'][0]['status'],'IGNORED','denials not analyzed');
echo "PASS FAC001 read-only movement classification and source projection\n";
