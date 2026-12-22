<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetCourseChangeCommand.php';
use IntranetCourseChangeCommand as Command;
use IntranetCourseChangePreparationEvidence as Evidence;
$n=0;
$check=static function(bool $ok)use(&$n):void{if(!$ok)throw new RuntimeException('Assertion '.($n+1));++$n;};
$reject=static function(Closure $f)use($check):void{
    try{$f();}catch(RuntimeException|DomainException|JsonException){$check(true);return;}throw new RuntimeException('Unsafe intent accepted');
};
$d=['version'=>str_repeat('a',64),'kind'=>1,'reason'=>'Canvi','notes'=>'Test','skip'=>false,
    'price'=>6000,'fee'=>0,'why'=>'','choice'=>'NONE','partial'=>0,'expected'=>[6000,0,5000],'paid'=>3000];
$input=['target'=>['year'=>'2027','month'=>'01','course'=>'B'],'draft'=>$d];
$clean=Command::input($input);
$hash=Command::hash($input,'secretaria',11,101);
$b=$input;$b['target']=array_reverse($b['target'],true);$b['draft']=array_reverse($d,true);
$b['draft']['consent']=false;
$check(Command::hash($b,'secretaria',11,101)===$hash);
$check(Command::input($b)===$clean);
foreach (['reason'=>'Altres','price'=>5900,'skip'=>true,'version'=>str_repeat('b',64)] as $k=>$v) {
    $b=$input;$b['draft'][$k]=$v;$check(Command::hash($b,'secretaria',11,101)!==$hash);
}
$check(Command::nextPreparationPhase(null,'PAID_PREPARED'));
$check(Command::nextPreparationPhase('PAID_PREPARED','PAID_PAY_BLOCKED'));
foreach ([null,'PAY_PENDING','MOODLE_PENDING'] as $phase)
    $check(Command::nextPreparationPhase($phase,'UNPAID_MOODLE_ACKNOWLEDGED'));
foreach ([[null,null],['UNPAID_MOODLE_ACKNOWLEDGED','UNPAID_MOODLE_ACKNOWLEDGED'],['PAID_PREPARED','PAID_PREPARED'],
    ['PAID_PAY_BLOCKED','PAID_DESTINATION_STAGED'],['PAID_PAY_BLOCKED','PAID_PREPARED'],
    ['PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED']] as $pair) $check(!Command::nextPreparationPhase(...$pair));
$check(Command::hash($input,'other',11,101)!==$hash);
$check(Command::hash($input,'secretaria',12,101)!==$hash);
$check(Command::hash($input,'secretaria',11,102)!==$hash);
foreach (['paid'=>'3000','kind'=>9,'notes'=>'[SIF_TEST]','reason'=>'','version'=>'bad','price'=>-1] as $k=>$v) {
    $b=$input;$b['draft'][$k]=$v;$reject(fn()=>Command::input($b));
}
$req=['source_id'=>'11','source_idpag'=>'101','actor'=>'secretaria','operation_key'=>'cc2007:test','input_hash'=>$hash];
$key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
if ($key===false) throw new RuntimeException('OpenSSL test key unavailable');
$pem=openssl_pkey_get_details($key)['key'];
$a=['origin'=>11,'source_idpag'=>101,'actor'=>'secretaria','operation_key'=>'cc2007:test','request_input_hash'=>$hash];
$json=json_encode(['schema'=>'UC071_PREPARATION_APPROVAL_V1','issued'=>1000,'expires'=>1200,'approval'=>$a],JSON_THROW_ON_ERROR);
openssl_sign("PRISMA/DEV/COURSE_CHANGE/PREPARATION/1\n".$json,$sig,$key,OPENSSL_ALGO_SHA256);
$sig=base64_encode($sig);
$check(Evidence::verify($req,$json,$sig,$pem,1100)===$a);
$reject(fn()=>Evidence::verify($req,$json,$sig,$pem,1200));
$reject(fn()=>Evidence::verify($req,$json.' ',$sig,$pem,1100));
$b=$req;$b['source_idpag']='102';$reject(fn()=>Evidence::verify($b,$json,$sig,$pem,1100));
$review=['source'=>['economic_evidence'=>['status'=>'NO_DOCUMENTS','incomplete'=>false,'rows'=>[]],
    'refund_review'=>false,'refunds'=>[],'charge_check'=>'NO_DIRECT_MATCH','payment_attribution'=>'NO_MATCH'],
    'review'=>['paid'=>0],'equal_price_review'=>'PAY_OPEN'];
$check(Command::canConfirmEvidence($review));
foreach ([null,[['open'=>true,'reserved'=>1000,'authorized'=>0,'confirmed'=>0]],
    [['open'=>false,'reserved'=>null,'authorized'=>0,'confirmed'=>0]],['bad']] as $rows) {
    $b=$review;$b['source']['refunds']=$rows;
    $check(!Command::canConfirmEvidence($b));
    $b['source']['economic_evidence']['status']='DOCUMENTS_ONLY';
    $check(!Command::canConfirmEvidence($b));
}
$b=$review;unset($b['source']['refunds']);$check(!Command::canConfirmEvidence($b));
$b=$review;$b['source']['economic_evidence']['status']='DOCUMENTS_ONLY';
$check(Command::canConfirmEvidence($b));

foreach (['charge_check'=>'UNAVAILABLE','payment_attribution'=>'REVIEW','refund_review'=>true] as $k=>$v) {
    $b=$review;$b['source'][$k]=$v;$check(!Command::canConfirmEvidence($b));
}
$b=$review;$b['equal_price_review']='REVIEW';$check(!Command::canConfirmEvidence($b));
$b=$review;$b['source']['economic_evidence']['incomplete']=true;$check(!Command::canConfirmEvidence($b));
$b=$review;$b['review']['paid']=5000;$check(!Command::canConfirmEvidence($b));
$b['source']['payment_attribution']='MATCH';$check(Command::canConfirmEvidence($b));
$completed=['origin_id'=>'11','origin_idpag'=>'101','origin_state'=>'C','origin_paid'=>'10.00',
    'destination_id'=>'12','destination_idpag'=>'102','destination_price'=>'100.00','destination_paid'=>'80.00',
    'destination_state'=>'0','destination_year'=>'2027','destination_month'=>'01','destination_course'=>'B'];
$result=Command::completionProjection($completed,11,101,12,102);
$check($result['destination_pending_cents']===2000&&$result['origin_paid_cents']===1000
    &&$result['destination_paid_cents']===8000&&$result['destination_excess_cents']===0);
$after=$completed;$after['destination_paid']='100.00';$after['origin_paid']='0.00';
$check(Command::completionProjection($after,11,101,12,102)['destination_pending_cents']===0);
$after['destination_paid']='110.00';
$check(Command::completionProjection($after,11,101,12,102)['destination_excess_cents']===1000);
foreach (['origin_state'=>'1','destination_idpag'=>'999','destination_price'=>'100.001','destination_paid'=>'-1.00'] as $k=>$v)
    $check(Command::completionProjection(array_replace($completed,[$k=>$v]),11,101,12,102)===null);
$reviewed=['price'=>8000,'fee'=>2000,'fee_prior'=>1000,'fee_increment'=>1000,
    'paid'=>10000,'due'=>0,'refund'=>0,'treatment'=>'','destination_paid'=>10000,
    'reserved_at_origin'=>0,'kept_at_destination'=>0,'pending'=>0,'excess'=>0,'adjustment'=>0];
$scope=['fee_prior_cents'=>1000,'fee_increment_cents'=>1000,'destination_price_cents'=>10000];
$check(Command::completionFees($result,$reviewed,$scope)===['course_price_cents'=>8000,
    'fee_prior_cents'=>1000,'fee_increment_cents'=>1000]);
$check(Command::completionFees(array_replace($result,['destination_price_cents'=>11000]),$reviewed,$scope)===[]);
$bad=$scope;$bad['fee_increment_cents']=999;$reject(fn()=>Command::completionFees($result,$reviewed,$bad));
$unpaidScope=['schema'=>'UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1','origin'=>11,'paid_cents'=>0,
    'requires_invoice_scope'=>true,'fee_prior_cents'=>500,'fee_increment_cents'=>1000,'destination_price_cents'=>9500,
    'source_invoice'=>null,'fiscal_plan'=>'MANUAL_UNPAID_NEW'];
$unpaidAmounts=['price'=>8000,'fee'=>1500,'fee_prior'=>500,'fee_increment'=>1000,'paid'=>0,'due'=>9500];
$work=Command::unpaidFiscalWork($unpaidScope,$unpaidAmounts,12);
$check($work===['origin_id'=>11,'destination_id'=>12,'rectification_required'=>false,'course_cents'=>8000,'fee_cents'=>1500,'total_cents'=>9500]);
$replacement=array_replace($unpaidScope,['source_invoice'=>'11111111-1111-4111-8111-111111111111','fiscal_plan'=>'MANUAL_UNPAID_REPLACEMENT']);
$check(Command::unpaidFiscalWork($replacement,$unpaidAmounts,12)===array_replace($work,['rectification_required'=>true]));
foreach (['paid_cents'=>1,'source_invoice'=>'11111111-1111-4111-8111-111111111111','fee_increment_cents'=>999,
    'fiscal_plan'=>'MANUAL_REPLACEMENT','requires_invoice_scope'=>false] as $k=>$v)
    $reject(fn()=>Command::unpaidFiscalWork(array_replace($unpaidScope,[$k=>$v]),$unpaidAmounts,12));
foreach (['due'=>9499,'fee'=>0,'paid'=>1,'price'=>8001] as $k=>$v)
    $reject(fn()=>Command::unpaidFiscalWork($unpaidScope,array_replace($unpaidAmounts,[$k=>$v]),12));
$reject(fn()=>Command::unpaidFiscalWork($unpaidScope,$unpaidAmounts,11));
echo "PASS $n command and preparation evidence assertions\n";
