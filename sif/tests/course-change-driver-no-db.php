<?php
declare(strict_types=1);
use Prisma\Sif\Service\TransitionalCourseChangeDriver as Driver;
use Prisma\Sif\Service\TransitionalCourseChangeOriginalApproval as Approval;
require_once __DIR__.'/../src/Service/TransitionalCourseChangeDriver.php';
require_once __DIR__.'/../src/Service/TransitionalCourseChangeOriginalApproval.php';
$n=0;
$check=static function(bool $ok)use(&$n):void{if(!$ok)throw new RuntimeException('Assertion '.($n+1));++$n;};
$reject=static function(Closure $f)use($check):void{
    try{$f();}catch(DomainException|JsonException){$check(true);return;}throw new RuntimeException('Unsafe driver state accepted');
};
$native=['paid'=>9000,'price'=>10000,'fee'=>0,'refund'=>0,'treatment'=>'',
    'destination_paid'=>9000,'reserved_at_origin'=>0];
Driver::assertNativeAmounts($native,['first'=>4000,'second'=>5000]);
Driver::assertNativeAmounts(['price'=>9000]+$native,[9000]);
foreach ([[],[8999],[9001],[9000,0],[9001,-1],['9000'],[4500,4501]] as $parts)
    $reject(fn()=>Driver::assertNativeAmounts($native,$parts));
foreach (['price'=>8999,'fee'=>1,'refund'=>1,'treatment'=>'reserva','destination_paid'=>8999,
    'reserved_at_origin'=>1,'paid'=>'9000'] as $field=>$value)
    $reject(fn()=>Driver::assertNativeAmounts([$field=>$value]+$native,[4000,5000]));
foreach (['NEW','RECOVER','NOTICE','TERMINAL'] as $mode) {
    foreach ([false,true] as $hasProof) {
        foreach ([false,true] as $accepted) {
            $expected=$mode==='TERMINAL'||($mode==='NOTICE'&&$accepted)?'TERMINAL':($hasProof?$mode:'AWAITING_EVIDENCE');
            $check(Driver::executionMode($mode,$accepted,$hasProof)===$expected);
        }
    }
}
$check(Driver::nextMode(false,null,'PAID_DESTINATION_STAGED')==='NEW');
$check(Driver::nextMode(true,'ECONOMIC_PENDING','PAID_DESTINATION_STAGED')==='RECOVER');
$check(Driver::nextMode(true,'ACADEMIC_PENDING','PAID_MOODLE_PENDING')==='RECOVER');
$check(Driver::nextMode(true,'COMMUNICATION_PENDING','PAID_MOODLE_ACKNOWLEDGED')==='NOTICE');
$check(Driver::nextMode(true,'COMPLETED','PAID_MOODLE_ACKNOWLEDGED')==='TERMINAL');
$check(Driver::nextMode(true,'COMPLETED','COMPLETE')==='TERMINAL');
foreach ([[true,null,'PAID_DESTINATION_STAGED'],[false,'ECONOMIC_PENDING','PAID_DESTINATION_STAGED'],
    [false,null,'PAID_PAY_BLOCKED'],[true,'COMMUNICATION_PENDING','PAID_DESTINATION_STAGED'],
    [true,'COMPLETED','PAID_MOODLE_PENDING'],[true,'UNKNOWN','PAID_DESTINATION_STAGED']] as $v) $reject(fn()=>Driver::nextMode(...$v));
// Positively committed status, same event, bounded monotonic progression.
$event='11111111-1111-4111-8111-111111111111';
$previous=null;
foreach (['PROJECTION_PENDING','MONETARY_ACKNOWLEDGED','ACADEMIC_PENDING','PAID_MOODLE_PENDING',
    'PAID_MOODLE_ACKNOWLEDGED','COMMUNICATION_PENDING'] as $status) {
    $out=['status'=>$status,'event'=>$event];
    $check(Driver::canContinue($previous,$out));
    $check(!Driver::canContinue($out,$out));
    $previous=$out;
}
foreach (['COMPLETE','AWAITING_EVIDENCE','REVIEW','UNKNOWN'] as $status)
    $check(!Driver::canContinue($previous,['status'=>$status,'event'=>$event]));
$check(!Driver::canContinue($previous,['status'=>'MONETARY_ACKNOWLEDGED','event'=>$event]));
$check(!Driver::canContinue(null,['status'=>'PROJECTION_PENDING','event'=>'fabricated']));
$check(!Driver::canContinue(['status'=>'PROJECTION_PENDING','event'=>$event],
    ['status'=>'ACADEMIC_PENDING','event'=>'22222222-2222-4222-8222-222222222222']));
$keys=[];
foreach (['COMMERCIAL','OWNERSHIP'] as $role) {
    $k=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
    if ($k===false) throw new RuntimeException('OpenSSL test key unavailable');
    $keys[$role]=$k;
}
$a=['operation_key'=>'cc2007:test','actor'=>'secretaria','origin_kind'=>'COURSE_CHANGE'];
$json=json_encode(['schema'=>'UC071_ORIGINAL_APPROVAL_V1','issued'=>1000,'expires'=>1200,'approval'=>$a],JSON_THROW_ON_ERROR);
foreach ($keys as $role=>$key) {
    openssl_sign("SIF/DEV/COURSE_CHANGE/ORIGINAL/1/$role\n".$json,$sig,$key,OPENSSL_ALGO_SHA256);
    $sigs[$role]=base64_encode($sig);$pems[$role]=openssl_pkey_get_details($key)['key'];
}
$v=[$json,$sigs['COMMERCIAL'],$sigs['OWNERSHIP'],$pems['COMMERCIAL'],$pems['OWNERSHIP'],'cc2007:test','secretaria',1100];
$check(Approval::verify(...$v)===$a);
foreach ([0=>$json.' ',1=>$sigs['OWNERSHIP'],4=>$pems['COMMERCIAL'],5=>'other',6=>'other',7=>1200] as $i=>$replacement) {
    $b=$v;$b[$i]=$replacement;$reject(fn()=>Approval::verify(...$b));
}
echo "PASS $n driver and independent approval assertions\n";
