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
// Isolated configuration tests: real connector policy, no DB and no secrets.
require_once __DIR__.'/../app/IntranetRuntimeEnvironment.php';
$keys=['SIF_ENV','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV','SIF_REDSYS_COURSE_CUTOVER_ENABLED',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED','SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED',
    'INTRA_RUNTIME_SECRETS_FILE','INTRA_LEGACY_WEB_DB_HOST','INTRA_LEGACY_WEB_DB_NAME','INTRA_LEGACY_WEB_DB_USER',
    'INTRA_LEGACY_WEB_DB_PASSWORD','INTRA_LEGACY_WEB_DB_PORT',
    'SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_USER','SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_PASSWORD'];
$originalEnv=[];foreach($keys as $key)$originalEnv[$key]=getenv($key);
$loaded=new ReflectionProperty(IntranetRuntimeEnvironment::class,'loadedPath');
$previousPath=$loaded->getValue();
$tmp=tempnam(sys_get_temp_dir(),'uc071-config-');
if ($tmp===false) throw new RuntimeException('Cannot create private config fixture');
try {
    foreach($keys as $key)putenv($key);
    putenv('SIF_ENV=development');putenv('INTRA_RUNTIME_SECRETS_FILE='.$tmp);
    foreach(['SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV','SIF_REDSYS_COURSE_CUTOVER_ENABLED',
        'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'] as $key)putenv($key.'=1');
    putenv('SIF_AEAT_ENABLED=0');putenv('SIF_FISCAL_QR_ENABLED=0');
    file_put_contents($tmp,"SIF_ENV=development\n");$loaded->setValue(null,null);
    $check(Command::writerProfileStage()==='WRITER_PROFILE_MISSING');
    putenv('INTRA_LEGACY_WEB_DB_USER=fixture_web');
    $check(Command::writerProfileStage()==='WRITER_PROFILE_PASSWORD_MISSING');
    putenv('INTRA_LEGACY_WEB_DB_USER');putenv('INTRA_LEGACY_WEB_DB_PASSWORD=fixture_secret');
    $check(Command::writerProfileStage()==='WRITER_PROFILE_USER_MISSING');
    putenv('INTRA_LEGACY_WEB_DB_USER=fixture_web');
    putenv('INTRA_LEGACY_WEB_DB_HOST=localhost');putenv('INTRA_LEGACY_WEB_DB_NAME=web_dev');putenv('INTRA_LEGACY_WEB_DB_PORT=3306');
    $base=IntranetLegacyDatabaseConfig::read('WEB');
    $check(getenv('SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_USER')===false);
    $check(TransitionalDedicatedWebWriter::settings('COURSE_CHANGE_INTRA',$base)===$base);
    TransitionalDedicatedWebWriter::assertIndependent($base['user'],$base['password'],'COURSE_CHANGE_INTRA');$check(true);
    $reject(static fn()=>TransitionalDedicatedWebWriter::assertIndependent('different','different','COURSE_CHANGE_INTRA'));
    $reject(static fn()=>TransitionalDedicatedWebWriter::settings('COURSE_CHANGE_INTRA',array_replace($base,['user'=>'another'])));
    // Historical UC071 values are ignored, never used to open a second identity.
    putenv('SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_USER=old_unused');
    putenv('SIF_TRANSITIONAL_COURSE_CHANGE_INTRA_DEV_PASSWORD=old_unused_secret');
    $check(TransitionalDedicatedWebWriter::settings('COURSE_CHANGE_INTRA',$base)===$base);
    $check(Command::writerProfileStage()==='WRITER_PROFILE_UNAVAILABLE');
    // The existing WEB bundle remains atomic; partial process replacement
    // is not completed using secret values from an INI file.
    foreach(['HOST','NAME','USER','PASSWORD','PORT'] as $key)putenv('INTRA_LEGACY_WEB_DB_'.$key);
    file_put_contents($tmp,"SIF_ENV=development\nINTRA_LEGACY_WEB_DB_HOST=localhost\nINTRA_LEGACY_WEB_DB_NAME=web_dev\nINTRA_LEGACY_WEB_DB_USER=fixture_web\nINTRA_LEGACY_WEB_DB_PASSWORD=fixture_secret\n");
    putenv('INTRA_LEGACY_WEB_DB_USER=fixture_partial');$loaded->setValue(null,null);
    $check(Command::writerProfileStage()==='WRITER_PROFILE_PASSWORD_MISSING');
    $check(getenv('INTRA_LEGACY_WEB_DB_PASSWORD')===false);
    putenv('SIF_ENV=production');
    $reject(static fn()=>TransitionalDedicatedWebWriter::settings('COURSE_CHANGE_INTRA',$base));
    putenv('SIF_ENV=development');putenv('SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=0');
    $reject(static fn()=>TransitionalDedicatedWebWriter::settings('COURSE_CHANGE_INTRA',$base));
    foreach(IntranetCourseChangeWebScope::statements() as $sql)$check(IntranetCourseChangeWebScope::mutation($sql)===$sql);
    foreach(['UPDATE inscripcions SET PAGAMENT=? WHERE ID=?','DELETE FROM inscripcions WHERE ID=?',
        'UPDATE intra_course_change_2007 SET phase=?','INSERT INTO factures (ID) VALUES (?)',
        'UPDATE web_dev.intra_course_change_notice_2007 SET progress=? WHERE event_id=?'] as $sql)
        $reject(static fn()=>IntranetCourseChangeWebScope::mutation($sql));
} finally {
    $loaded->setValue(null,$previousPath);
    foreach ($originalEnv as $key=>$value) putenv($value===false?$key:$key.'='.$value);
    unlink($tmp);
}

// The authenticated native transport does not require the optional legacy
// provider file; configured transport is not a fiscal or payment fence.
$nativeUrl=getenv('SIF_TRANSITIONAL_COURSE_CHANGE_API_URL');
try {
    putenv('SIF_TRANSITIONAL_COURSE_CHANGE_API_URL');
    $check(Command::runtimeCapabilities([])['native_preparation_dispatch']===false);
    putenv('SIF_TRANSITIONAL_COURSE_CHANGE_API_URL=https://example.invalid/fixture');
    $caps=Command::runtimeCapabilities([]);
    $check($caps['native_preparation_dispatch']===true&&$caps['sif_dispatch']===false
        &&$caps['unpaid_fence']===false&&$caps['paid_fence']===false);
} finally {
    putenv($nativeUrl===false?'SIF_TRANSITIONAL_COURSE_CHANGE_API_URL':'SIF_TRANSITIONAL_COURSE_CHANGE_API_URL='.$nativeUrl);
}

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
foreach ([false,true] as $paid) {
    $check(Command::checkpointProjection('COMPLETE',$paid,false,false)===
        ['status'=>'REVIEW','resume_allowed'=>false,'resume_issue'=>'TERMINAL_RECEIPT_UNVERIFIED']);
    $check(Command::checkpointProjection('COMPLETE',$paid,true,false)===
        ['status'=>'COMPLETE','resume_allowed'=>false]);
    $check(Command::checkpointProjection(null,$paid,false,true)===
        ['status'=>'AWAITING_EVIDENCE','resume_allowed'=>true]);
    $check(Command::checkpointProjection(null,$paid,false,false)===
        ['status'=>'REVIEW','resume_allowed'=>false,'resume_issue'=>'SOURCE_CHANGED']);
    $check(Command::checkpointProjection('REVIEW',$paid,false,true)===
        ['status'=>'REVIEW','resume_allowed'=>false,'resume_issue'=>'CHECKPOINT_REVIEW_REQUIRED']);
}
$check(Command::checkpointProjection('UNPAID_MOODLE_ACKNOWLEDGED',false,false,false)===
    ['status'=>'UNPAID_NOTICE_PENDING','resume_allowed'=>true]);
foreach (['PAY_PENDING','MOODLE_PENDING'] as $phase)
    $check(Command::checkpointProjection($phase,false,false,false)===['status'=>$phase,'resume_allowed'=>true]);
foreach (['PAID_PREPARED','PAID_PAY_BLOCKED','PAID_DESTINATION_STAGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED'] as $phase) {
    $check(Command::checkpointProjection($phase,true,false,false)===['status'=>$phase,'resume_allowed'=>true]);
    $check(Command::checkpointProjection($phase,false,false,true)['resume_allowed']===false);
}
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
$feeQuote=['price'=>8000,'paid'=>11000,'fee'=>1500,'due'=>-1500,'destination_paid'=>9500,
    'reserved_at_origin'=>1500,'treatment'=>'devolucio-total','refund'=>1500];
$check(Command::confirmationBlock(['review'=>$feeQuote])===null);
foreach ([1,2] as $n) {
    $blocked=['source'=>['original_context'=>['generated'=>$n]],'review'=>$feeQuote];
    $check(Command::confirmationBlock($blocked)==='GENERATED_CERTIFICATE');
    $check(!Command::canConfirmEvidence($blocked));
}
$blocked=['source'=>['original_context'=>['event'=>true]],'review'=>$feeQuote];
$check(Command::confirmationBlock($blocked)==='SOURCE_EVENT_QUOTE');
$check(!Command::canConfirmEvidence($blocked));
$held=['treatment'=>'parcial-pendent','refund'=>500]+$feeQuote;
$check(Command::confirmationBlock(['review'=>$held])===null);
foreach (['reserved_at_origin'=>500,'refund'=>1500,'destination_paid'=>10500] as $field=>$value)
    $check(Command::confirmationBlock(['review'=>[$field=>$value]+$held])==='FEE_EXCESS');
$check(Command::confirmationBlock(['review'=>['treatment'=>'decisio-pendent','refund'=>0]+$feeQuote])===null);
foreach ([0,500,1499] as $reserved) {
    $q=['destination_paid'=>11000-$reserved,'reserved_at_origin'=>$reserved,'refund'=>$reserved,
        'treatment'=>$reserved?'devolucio-parcial':'reserva']+$feeQuote;
    $check(Command::confirmationBlock(['review'=>$q])==='FEE_EXCESS');
}
$check(Command::confirmationBlock(['review'=>['price'=>0]+$feeQuote])==='INVALID_TOTAL');
$check(Command::confirmationBlock(['source'=>['change_progress'=>'UNAVAILABLE'],'review'=>$feeQuote])==='PROGRESS_UNVERIFIED');
$check(Command::confirmationBlock(['review'=>['paid'=>3000,'destination_paid'=>3000,'due'=>6500,
    'reserved_at_origin'=>0,'refund'=>0,'treatment'=>'']+$feeQuote])===null);
$check(Command::canConfirmEvidence($review));
require_once __DIR__.'/../app/IntranetCourseChangeNoticeData.php';
$event=['year'=>2027,'month'=>'01','course'=>'B','title'=>'Jornada','start'=>'2027-01-05',
    'end'=>'2027-01-05','hours'=>'6','price_reference'=>'18','event'=>true];
$scope=IntranetCourseChangeNoticeData::eventScope($event);
$check($scope!==IntranetCourseChangeNoticeData::eventScope(['price_reference'=>'19']+$event));
$event['event_scope']=$scope;
$e=['target'=>$event,'review'=>['price'=>6000,'paid'=>0,'fee'=>0,'adjustment'=>0]]+$review;
$check(Command::canConfirmEvidence($e)&&Command::confirmationBlock($e)===null);
foreach(['paid'=>1,'fee'=>1,'adjustment'=>1] as $k=>$v){
    $bad=$e;$bad['review'][$k]=$v;$check(!Command::canConfirmEvidence($bad));
}
$bad=$e;$bad['source']['economic_evidence']['status']='DOCUMENTS_ONLY';$check(!Command::canConfirmEvidence($bad));
$bad=$e;$bad['equal_price_review']='REVIEW';$check(!Command::canConfirmEvidence($bad));
$eventInput=$input;$eventInput['draft']['paid']=0;$eventInput['draft']['event_scope']=$scope;
$check(Command::input($eventInput)['draft']['event_scope']===$scope);
$eventInput['draft']['paid']=1;$check(Command::input($eventInput)['draft']['paid']===1);
$paidEvent=$e;$paidEvent['review']['paid']=3000;$paidEvent['source']['payment_attribution']='MATCH';
$check(Command::canConfirmEvidence($paidEvent)&&Command::confirmationBlock($paidEvent)===null);
$paidEvent['source']['payment_attribution']='NO_MATCH';$check(!Command::canConfirmEvidence($paidEvent));
$eventInput['draft']['fee']=100;$reject(fn()=>Command::input($eventInput));

$sourceEvent=$e;$sourceEvent['target']=['event'=>false];
$sourceEvent['source'] += ['state'=>'0','kind'=>'I','idpag_present'=>true,'shared_idpag'=>false,'gift_relation'=>false,
    'academic_review'=>['course_access'=>'NO_COURSE_WITHDRAWAL','open_classroom'=>false],
    'original_context'=>['event'=>true,'event_scope'=>$scope,'event_lockable'=>true,'certificate_present'=>false,'generated'=>0]];
$check(Command::canConfirmEvidence($sourceEvent)&&Command::confirmationBlock($sourceEvent)===null);
$paidSource=$sourceEvent;$paidSource['review']['paid']=3000;$paidSource['source']['payment_attribution']='MATCH';
$check(Command::canConfirmEvidence($paidSource)&&Command::confirmationBlock($paidSource)===null);
foreach (['event_scope'=>'bad','event_lockable'=>false,'certificate_present'=>true,'generated'=>1] as $k=>$v) {
    $bad=$sourceEvent;$bad['source']['original_context'][$k]=$v;$check(!Command::canConfirmEvidence($bad));
}
foreach (['state'=>'1','kind'=>'P','idpag_present'=>false,'shared_idpag'=>true,'gift_relation'=>true] as $k=>$v) {
    $bad=$sourceEvent;$bad['source'][$k]=$v;$check(!Command::canConfirmEvidence($bad));
}
$bad=$sourceEvent;$bad['source']['academic_review']['open_classroom']=true;$check(!Command::canConfirmEvidence($bad));
foreach (['fee'=>1,'adjustment'=>1] as $k=>$v) {$bad=$sourceEvent;$bad['review'][$k]=$v;$check(!Command::canConfirmEvidence($bad));}
$bad=$sourceEvent;$bad['source']['economic_evidence']['status']='DOCUMENTS_ONLY';$check(!Command::canConfirmEvidence($bad));
$originInput=$input;$originInput['draft']['source_event_scope']=$scope;
$check(Command::input($originInput)['draft']['source_event_scope']===$scope);
$check(Command::hash($originInput,'secretaria',11,101)!==$hash);
foreach (['fee'=>100,'price'=>5900,'source_event_scope'=>'bad'] as $k=>$v) {
    $bad=$originInput;$bad['draft'][$k]=$v;$reject(fn()=>Command::input($bad));
}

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
$multiScope=array_replace($replacement,['fiscal_plan'=>'MANUAL_UNPAID_MULTI_REPLACEMENT',
    'source_invoice'=>['11111111-1111-4111-8111-111111111111','22222222-2222-4222-8222-222222222222'],
    'fee_prior_cents'=>0,'fee_increment_cents'=>1500]);
$multiAmounts=array_replace($unpaidAmounts,['fee_prior'=>0,'fee_increment'=>1500]);
$check(Command::unpaidFiscalWork($multiScope,$multiAmounts,12)===array_replace($work,['rectification_required'=>true,'rectification_count'=>2]));
$reject(fn()=>Command::unpaidFiscalWork(array_replace($multiScope,['source_invoice'=>array_reverse($multiScope['source_invoice'])]),$multiAmounts,12));
$reject(fn()=>Command::unpaidFiscalWork(array_replace($multiScope,['source_invoice'=>array_fill(0,2,$multiScope['source_invoice'][0])]),$multiAmounts,12));
$reject(fn()=>Command::unpaidFiscalWork(array_replace($multiScope,['fee_prior_cents'=>500,'fee_increment_cents'=>1000]),$unpaidAmounts,12));

// Paid staged document task is commercial context, not a fiscal
// decision or assertion that a transfer/refund has occurred.
foreach ([0,1500] as $fee) foreach ([3000,8000,9500,12000] as $paid) {
    $total=8000+$fee;$transfer=min($total,$paid);
    $scope=['schema'=>'PAID_COURSE_CHANGE_PREPARATION_V1','origin'=>11,'paid_cents'=>$paid,
        'requires_invoice_scope'=>true,'destination_price_cents'=>$total,'fiscal_plan'=>'MANUAL_REPLACEMENT'];
    $money=['price'=>8000,'fee'=>$fee,'paid'=>$paid,'due'=>$total-$paid,'destination_paid'=>$transfer,
        'reserved_at_origin'=>$paid-$transfer,'pending'=>max(0,$total-$paid),'excess'=>max(0,$paid-$total)];
    if ($fee>0) {$scope+=['fee_prior_cents'=>500,'fee_increment_cents'=>1000];$money+=['fee_prior'=>500,'fee_increment'=>1000];}
    $check(Command::paidFiscalWork($scope,$money,12)===['origin_id'=>11,'destination_id'=>12,
        'course_cents'=>8000,'fee_cents'=>$fee,'total_cents'=>$total,'paid_cents'=>$paid,
        'transfer_cents'=>$transfer,'pending_cents'=>max(0,$total-$paid),'reserved_at_origin_cents'=>$paid-$transfer]);
    foreach (['paid_cents'=>0,'requires_invoice_scope'=>false,'fiscal_plan'=>'OTHER','destination_price_cents'=>$total+1] as $k=>$v)
        $reject(fn()=>Command::paidFiscalWork(array_replace($scope,[$k=>$v]),$money,12));
    foreach (['destination_paid'=>$transfer+1,'reserved_at_origin'=>$paid-$transfer+1,'pending'=>max(0,$total-$paid)+1,
        'excess'=>max(0,$paid-$total)+1,'due'=>$total-$paid+1] as $k=>$v)
        $reject(fn()=>Command::paidFiscalWork($scope,array_replace($money,[$k=>$v]),12));
    $reject(fn()=>Command::paidFiscalWork($scope,$money,11));
}
$historical=['price'=>9000,'fee'=>1500,'paid'=>12000,'due'=>-1500,'excess'=>1500,'refund'=>600,
    'destination_paid'=>10500,'reserved_at_origin'=>1500,'kept_at_destination'=>0];
$original=['target'=>['year'=>2027,'month'=>'01','course'=>'B'],'draft'=>array_replace($d,[
    'price'=>9000,'fee'=>1500,'paid'=>12000,'partial'=>600,'choice'=>'REFUND_PART_HOLD'])];
$record=['actor'=>'secretaria','source_id'=>11,'source_idpag'=>101,'reviewed_input'=>json_encode($original),
    'input_hash'=>Command::hash($original,'secretaria',11,101)];
$prepared=['target_edition'=>[2027,'01','B'],'paid_cents'=>12000,'destination_price_cents'=>10500];
$check(Command::originalSurplus($record,$historical,$prepared)['original_surplus']===
    ['choice'=>'REFUND_PART_HOLD','excess'=>1500,'reserved'=>1500,'refund_requested'=>600,'kept'=>0]);
$check(Command::originalSurplus(['actor'=>'other']+$record,$historical,$prepared)===[]);
$check(Command::originalSurplus($record,['refund'=>601]+$historical,$prepared)===[]);
$check(Command::originalSurplus($record,$historical,['target_edition'=>[2027,'02','B']]+$prepared)===[]);
echo "PASS $n command and preparation evidence assertions\n";

$multiPaidScope=['schema'=>'PAID_COURSE_CHANGE_PREPARATION_V1','origin'=>11,'fiscal_plan'=>'MANUAL_MULTI_REPLACEMENT',
    'requires_invoice_scope'=>true,'source_price_cents'=>7200,'destination_price_cents'=>6500,'paid_cents'=>5000,
    'fee_prior_cents'=>0,'fee_increment_cents'=>500,
    'source_invoices'=>['00000000-0000-4000-8000-000000000001','00000000-0000-4000-8000-000000000002']];
$multiPaidAmounts=['price'=>6000,'fee'=>500,'paid'=>5000,'destination_paid'=>5000,'reserved_at_origin'=>0,
    'fee_prior'=>0,'fee_increment'=>500,'due'=>1500,'pending'=>1500,'excess'=>0];
$check(Command::paidFiscalWork($multiPaidScope,$multiPaidAmounts,12)['rectification_count']===2);
foreach ([
    ['source_invoices'=>array_reverse($multiPaidScope['source_invoices'])],['source_invoices'=>[$multiPaidScope['source_invoices'][0]]],
    ['fee_prior_cents'=>1],['source_price_cents'=>4999],['paid_cents'=>6500]
] as $patch)$reject(fn()=>Command::paidFiscalWork(array_replace($multiPaidScope,$patch),$multiPaidAmounts,12));
echo "PASS partial multi-first-fee operator work exposes only exact rectification count and amounts\n";
$mixedScope=array_replace($multiPaidScope,['fiscal_plan'=>'MANUAL_MIXED_REPLACEMENT','source_unfunded_invoices'=>[$multiPaidScope['source_invoices'][1]]]);
$check(Command::paidFiscalWork($mixedScope,$multiPaidAmounts,12)['unfunded_count']===1);
foreach ([[], $multiPaidScope['source_invoices'],array_fill(0,2,$multiPaidScope['source_invoices'][1]),['00000000-0000-4000-8000-000000000003']] as $wrong)
    $reject(fn()=>Command::paidFiscalWork(array_replace($mixedScope,['source_unfunded_invoices'=>$wrong]),$multiPaidAmounts,12));
$reject(fn()=>Command::paidFiscalWork(array_replace($mixedScope,['fiscal_plan'=>'MANUAL_MULTI_REPLACEMENT']),$multiPaidAmounts,12));
echo "PASS mixed first-fee fiscal instruction binds unpaid count and does not inflate received money\n";
$mixedApproval=$mixedScope+['actor'=>'secretaria','origin_kind'=>'COURSE_CHANGE','approved'=>true,
    'fiscal_action'=>'NONE','fiscal_resolved'=>false,'target_edition'=>[2027,'01','B'],'source_edition'=>[2026,'12','A'],
    'operation_key'=>'cc2007:'.str_repeat('c',48),'approval_ref'=>'fixture','fiscal_evidence_ref'=>'fixture-fiscal','source_idpag'=>101];
$mixedPrepared=IntranetPaidCourseChangePreparation::scope($mixedApproval,'secretaria',11,[2027,'01','B']);
$check($mixedPrepared['source_invoices']===$mixedScope['source_invoices']&&$mixedPrepared['source_unfunded_invoices']===$mixedScope['source_unfunded_invoices']);
$reject(fn()=>IntranetPaidCourseChangePreparation::scope(array_replace($mixedApproval,['source_unfunded_invoices'=>[]]),'secretaria',11,[2027,'01','B']));
echo "PASS WEB durable preparation signs the actual unpaid subset\n";
$reject(fn()=>IntranetPaidCourseChangePreparation::scope(array_replace($mixedApproval,['fiscal_plan'=>'MANUAL_REPLACEMENT']),'secretaria',11,[2027,'01','B']));
