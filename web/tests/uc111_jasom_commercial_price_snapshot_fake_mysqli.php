<?php

declare(strict_types=1);

require __DIR__.'/support/Uc111JasomPriceFixtures.php';
require dirname(__DIR__).'/app/inc/Uc111JasomEnrollmentPriceSource.php';
require dirname(__DIR__).'/app/inc/Uc111JasomStageOutbox.php';
$pass=0;
function quoteCheck(bool $ok,string $case):void {global $pass;if(!$ok)throw new RuntimeException('FAIL '.$case);++$pass;}
function quoteDenied(callable $fn,string $code):void {
    try {$fn();}catch(RuntimeException $error){quoteCheck($error->getMessage()===$code,'denial '.$code);return;}
    throw new RuntimeException('Unsafe approval '.$code);
}
function quoteInput(int $type=0,string $net='100.00'):array {return [
    'tipusDescompte'=>(string)$type,'preuCar'=>'100.00','preuDescompte'=>$net,
    'checkDiscapacitat'=>'1','promocioAplicada'=>'','promocioATrobadaplicada'=>'',
];}
function basePlan(array $extra=[]):array {return array_replace(['rows'=>[['100.00','2026-01-01',null]]],$extra);}
$baseDb=new mysqli([basePlan()]);
$approved=CourseRegistrationPriceGuard::validate($baseDb,12,'JASOM','30','10','12345678Z','N',quoteInput());
quoteCheck($approved['quote_source']['authority']==='WEB_COURSE_PRICE_GUARD_V1','real calculator issues provenance');
quoteCheck($approved['quote_source']['base_amount']==='100.00','base from WEB');
quoteCheck($baseDb->statements[0]->closed,'calculator closes source query');
$json=Uc111JasomCommercialPriceSnapshot::freeze($approved,77,90,2026,'10');
$quote=Uc111JasomCommercialPriceSnapshot::read($json,77,90);
quoteCheck($quote['gross_amount']==='100.00'&&$quote['net_amount']==='100.00'&&$quote['discount_amount']==='0.00','ordinary full price');
quoteCheck(!str_contains($json,'12345678Z')&&!str_contains($json,'tax_snapshot'),'no PII or invented tax authority');
quoteCheck(Uc111JasomCommercialPriceSnapshot::sourceRef($json,77,90)==='WEB:JASOM:77:'.hash('sha256',$json),'exact persisted bytes reference');
$db=new mysqli([['affected'=>1]]);Uc111JasomStageOutbox::enqueue($db,77,90,$json);
quoteCheck($db->statements[0]->inputs[0]==='sssssss'&&$db->statements[0]->inputs[1][6]===$json,'outbox stores exact quote');
quoteCheck(str_contains($db->sql[0],'SOURCE_SNAPSHOT_JSON'),'same durable intent, no parallel queue');
quoteCheck($db->statements[0]->closed,'outbox insertion closes');
foreach([5,11] as $type) {
    $db=new mysqli([basePlan(),['rows'=>[['80.00']]]]);
    $discounted=CourseRegistrationPriceGuard::validate($db,12,'JASOM','30','10','12345678Z','N',quoteInput($type,'80.00'));
    $discountJson=Uc111JasomCommercialPriceSnapshot::freeze($discounted,77,90,2026,'10');
    $discountQuote=Uc111JasomCommercialPriceSnapshot::read($discountJson,77,90);
    quoteCheck($discountQuote['gross_amount']==='100.00'&&$discountQuote['discount_amount']==='20.00'
        &&$discountQuote['net_amount']==='80.00'&&$discountQuote['discount_type']===$type,'documentary/temporal quote frozen');
}
$largeDb=new mysqli([['rows'=>[['100000000.00','2026-01-01',null]]],['rows'=>[['80.00']]]]);
$largeInput=quoteInput(5,'80.00');$largeInput['preuCar']='100000000.00';
$large=CourseRegistrationPriceGuard::validate($largeDb,12,'JASOM','30','10','12345678Z','N',$largeInput);
$largeQuote=Uc111JasomCommercialPriceSnapshot::read(
    Uc111JasomCommercialPriceSnapshot::freeze($large,77,90,2026,'10'),77,90
);
quoteCheck($largeQuote['gross_amount']==='100000000.00'&&$largeQuote['net_amount']==='80.00',
    'gross follows calculator bound independently of enrollment net DECIMAL(10,2)');
$zeroDb=new mysqli([basePlan()]);
$zero=CourseRegistrationPriceGuard::validate($zeroDb,12,'JASOM','30','10','12345678Z','S',quoteInput(0,'0.00'));
quoteCheck(Uc111JasomCommercialPriceSnapshot::read(
    Uc111JasomCommercialPriceSnapshot::freeze($zero,77,90,2026,'10'),77,90
)['net_amount']==='0.00','capture a legitimate zero quote without granting or enabling payment');
// Preserve existing UNIQUE/MEETING authoritative proofs without leaking codes.
foreach(['UNIQUE','MEETING'] as $kind) {
    $coupon=$approved;$coupon['net']='75.00';
    $coupon['quote_source']['net_amount']='75.00';
    $coupon['promotion']=['kind'=>$kind,'net_cents'=>7500,'code'=>'DO_NOT_PERSIST',
        ($kind==='MEETING'?'meeting_row_fingerprint':'row_fingerprint')=>str_repeat('a',64)];
    $couponJson=Uc111JasomCommercialPriceSnapshot::freeze($coupon,77,90,2026,'10');
    $couponQuote=Uc111JasomCommercialPriceSnapshot::read($couponJson,77,90);
    quoteCheck($couponQuote['discount_amount']==='25.00'&&!str_contains($couponJson,'DO_NOT_PERSIST'),'existing promotion provenance '.$kind);
}
foreach(['bind_ok','execute_ok','store_ok','result_ok','fetch_error','prepare_ok'] as $fault) {
    $bad=[$fault=>$fault==='fetch_error'];
    $db=new mysqli([basePlan($bad)]);
    quoteDenied(static fn()=>CourseRegistrationPriceGuard::validate($db,12,'JASOM','30','10','12345678Z','N',quoteInput()),'COURSE_BASE_PRICE_QUERY_FAILED');
    if($db->statements!==[])quoteCheck($db->statements[0]->closed,'base SQL failure closes');
    $db=new mysqli([basePlan(),array_replace(['rows'=>[['80.00']]],$bad)]);
    quoteDenied(static fn()=>CourseRegistrationPriceGuard::validate($db,12,'JASOM','30','10','12345678Z','N',quoteInput(5,'80.00')),'COURSE_DISCOUNT_QUERY_FAILED');
    quoteCheck(array_reduce($db->statements,static fn($ok,$st)=>$ok&&$st->closed,true),'discount SQL failure closes');
    $db=new mysqli([basePlan(),array_replace(['rows'=>[[1]]],$bad)]);
    if(in_array($fault,['bind_ok','execute_ok','store_ok','prepare_ok'],true)) {
        quoteDenied(static fn()=>CourseRegistrationPriceGuard::validate($db,12,'JASOM','30','10','12345678Z','N',quoteInput(1,'80.00')),'COURSE_DISCOUNT_HISTORY_QUERY_FAILED');
        quoteCheck(array_reduce($db->statements,static fn($ok,$st)=>$ok&&$st->closed,true),'eligibility SQL failure closes');
    }
}
$bare=['base'=>'100.00','net'=>'100.00','discount_type'=>0,'promotion'=>null];
quoteDenied(static fn()=>Uc111JasomCommercialPriceSnapshot::freeze($bare,77,90,2026,'10'),'UC111_STAGE_COMMERCIAL_PRICE_UNAVAILABLE');
foreach([
 ['base'=>100.0],['net'=>'1e2'],['net'=>'100.01'],['net'=>'0.00'],['net'=>'90.00'],['discount_type'=>'0'],['discount_type'=>5],
 ['quote_source'=>array_replace($approved['quote_source'],['course'=>'OTHER'])],
 ['quote_source'=>array_replace($approved['quote_source'],['edition'=>'11'])],
 ['quote_source'=>array_replace($approved['quote_source'],['base_tariff_sha256'=>str_repeat('b',64)])],
 ['quote_source'=>array_replace($approved['quote_source'],['authority'=>'POST'])],
 ['quote_source'=>array_replace($approved['quote_source'],['tax_snapshot'=>['regime'=>'EXEMPT']])],
] as $delta)quoteDenied(static fn()=>Uc111JasomCommercialPriceSnapshot::freeze(array_replace($approved,$delta),77,90,2026,'10'),'UC111_STAGE_COMMERCIAL_PRICE_UNAVAILABLE');
foreach(['',$json.' ',json_encode(array_replace($quote,['enrollment_id'=>78])),json_encode(array_replace($quote,['discount_amount'=>'1.00'])),
    json_encode(array_replace($quote,['tax_snapshot'=>['regime'=>'EXEMPT']]))] as $badJson) {
    quoteDenied(static fn()=>Uc111JasomCommercialPriceSnapshot::read($badJson,77,90),'UC111_STAGE_COMMERCIAL_PRICE_UNAVAILABLE');
}
$fingerprint=hash('sha256','uc111:stage-intent:v1|77|90');
$readRow=['77',$fingerprint,$json,90,'JASOM','100.00',0,2026,'10'];
$reader=new Uc111JasomEnrollmentPriceSource();$db=new mysqli([['rows'=>[$readRow]]]);
$result=$reader->resolve($db,77,90,$fingerprint);
quoteCheck($result['quote']===$quote&&$result['sha256']===hash('sha256',$json),'real stored price reader');
quoteCheck(!str_contains($db->sql[0],'FROM preu')&&!str_contains($db->sql[0],'descomptes'),'never reconstruct from changed tariffs');
quoteCheck($db->statements[0]->inputs===['is',[77,'UC111|JASOM|INSCRIPCIO:77']],'bound enrollment and intent');
quoteCheck($db->statements[0]->closed,'read success closes');
foreach([ [0=>'78'],[1=>str_repeat('a',64)],[2=>null],[3=>91],[4=>'OTHER'],[5=>'90.00'],[6=>1],[7=>2027],[8=>'11'] ] as $delta) {
    $db=new mysqli([['rows'=>[array_replace($readRow,$delta)]]]);
    quoteDenied(static fn()=>$reader->resolve($db,77,90,$fingerprint),'UC111_STAGE_PERSISTED_PRICE_UNAVAILABLE');
    quoteCheck($db->statements[0]->closed,'changed source closes');
}
foreach([['rows'=>[]],['rows'=>[$readRow,$readRow]],['prepare_ok'=>false],['execute_ok'=>false],['store_ok'=>false],['result_ok'=>false],['fetch_error'=>true],['bind_ok'=>false]] as $plan) {
    $db=new mysqli([$plan]);quoteDenied(static fn()=>$reader->resolve($db,77,90,$fingerprint),'UC111_STAGE_PERSISTED_PRICE_UNAVAILABLE');
}
echo "UC111 authoritative commercial quote/outbox/reader: {$pass} PASS / 0 FAIL; no MySQL or tax inference.\n";
