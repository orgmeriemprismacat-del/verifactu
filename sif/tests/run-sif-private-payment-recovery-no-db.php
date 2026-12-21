<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Http\PrivatePaymentRecoveryAccess;
use Prisma\Sif\Service\PrivatePaymentRecoveryService;

$count=0;
$check=static function(bool $ok,string $label)use(&$count):void{
    if(!$ok)throw new RuntimeException('FAIL '.$label);
    ++$count;echo 'PASS '.$label.PHP_EOL;
};
putenv('SIF_ENV=development');
putenv('SIF_PAYMENT_RECOVERY_ENABLED=1');
putenv('SIF_PAYMENT_RECOVERY_OWNER_ACTOR_ID=owner-test');
$actor=['actor_id'=>'owner-test','source_channel'=>'SIF_PANEL','authenticated_at'=>1000];
$check(PrivatePaymentRecoveryAccess::allows($actor,1001),'configured exact authenticated actor');
$check(!PrivatePaymentRecoveryAccess::allows(array_replace($actor,['actor_id'=>'other','roles'=>['ADMIN']]),1001),'another administrator denied');
$check(!PrivatePaymentRecoveryAccess::allows($actor,2801),'stale session denied');
$check(!PrivatePaymentRecoveryAccess::allows($actor,999),'future session denied');
$check(!PrivatePaymentRecoveryAccess::allows(array_replace($actor,['source_channel'=>'WEB']),1001),'non-panel actor denied');
putenv('SIF_PAYMENT_RECOVERY_OWNER_ACTOR_ID=');
$check(!PrivatePaymentRecoveryAccess::allows($actor,1001),'missing owner denies all');
putenv('SIF_PAYMENT_RECOVERY_OWNER_ACTOR_ID=owner-test');
putenv('SIF_PAYMENT_RECOVERY_ENABLED=0');
$check(!PrivatePaymentRecoveryAccess::allows($actor,1001),'disabled by default');
putenv('SIF_PAYMENT_RECOVERY_ENABLED=1');
foreach(['production','preproduction','test','local'] as $env){
    putenv('SIF_ENV='.$env);
    $check(!PrivatePaymentRecoveryAccess::allows($actor,1001),'blocked environment '.$env);
}
$row=['SOURCE_TYPE'=>'CURS','INTENT_STATUS'=>'PENDING','BANK_STATUS'=>'ERROR',
 'RESPONSE_CODE'=>'9754','SIGNATURE_VALID'=>1,'PAYMENT_ROWS'=>0,'QUEUE_ROWS'=>0,'CLAIM_ROWS'=>0,'RETIREMENT_ROWS'=>0];
$check(PrivatePaymentRecoveryService::candidate($row),'signed denial is candidate only');
foreach([
 ['SOURCE_TYPE'=>'PACK'],['SOURCE_TYPE'=>'GRUP'],['SOURCE_TYPE'=>'REGAL'],['SOURCE_TYPE'=>'USOC_ALUMNE'],
 ['BANK_STATUS'=>'VALIDATED'],['BANK_STATUS'=>null],['SIGNATURE_VALID'=>0],['RESPONSE_CODE'=>'9999'],
 ['PAYMENT_ROWS'=>1],['QUEUE_ROWS'=>1],['CLAIM_ROWS'=>1],['RETIREMENT_ROWS'=>1],['INTENT_STATUS'=>'REVIEW'],
] as $change){
    $check(!PrivatePaymentRecoveryService::candidate(array_replace($row,$change)),'denied candidate '.json_encode($change));
}
$check(PrivatePaymentRecoveryService::candidate(array_replace($row,['RESPONSE_CODE'=>'9915'])),'signed 9915 candidate');
$external=array_replace($row,['IDPAG'=>123,'NOTIFICATION_ID'=>null,'BANK_STATUS'=>null,
    'RESPONSE_CODE'=>null,'SIGNATURE_VALID'=>null,'EXPIRED_UTC'=>1,'SIGNED_ROWS'=>0,'COURSE_FISCAL_ROWS'=>0]);
foreach(['CURS','USOC_ALUMNE','PACK','GRUP'] as $channel){
    $check(PrivatePaymentRecoveryService::externalCandidate(array_replace($external,['SOURCE_TYPE'=>$channel])),
        'external bank verification candidate '.$channel);
}
foreach([
    ['SOURCE_TYPE'=>'REGAL'],['IDPAG'=>null],['NOTIFICATION_ID'=>9],['BANK_STATUS'=>'ERROR'],
    ['EXPIRED_UTC'=>0],['SIGNED_ROWS'=>1],['PAYMENT_ROWS'=>1],['QUEUE_ROWS'=>1],
    ['CLAIM_ROWS'=>1],['COURSE_FISCAL_ROWS'=>1],['RETIREMENT_ROWS'=>1],['INTENT_STATUS'=>'REVIEW'],
] as $change){
    $check(!PrivatePaymentRecoveryService::externalCandidate(array_replace($external,$change)),
        'external recovery blocked '.json_encode($change));
}
$root=dirname(__DIR__);
foreach([
 'src/Http/PrivatePaymentRecoveryAccess.php','src/Service/PrivatePaymentRecoveryService.php',
 'public/sif/recuperacio-pagaments/index.php','public/sif/incidencies/index.php',
 'src/Service/SignedDeniedCourseIntentRetirement.php'
] as $file){
    token_get_all((string)file_get_contents($root.'/'.$file),TOKEN_PARSE);
}
echo 'Private payment recovery '.$count.' checks PASS; no DB/HTTP'.PHP_EOL;
