<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Exception/SifException.php';
require_once dirname(__DIR__) . '/src/Service/UsocDeniedPrismaStudentDecisionPolicy.php';
require_once dirname(__DIR__) . '/src/Service/UsocPrismaStudentCheckoutStatePolicy.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocPrismaStudentCheckoutStatePolicy as Route;

$pass=0;
$eq=static function($want,$got,$name) use (&$pass):void{
    if ($want !== $got) throw new RuntimeException("$name wanted ".var_export($want,true)." got ".var_export($got,true));
    ++$pass;
};
$reject=static function(callable $fn,string $name)use(&$pass):void{
    try{$fn();}catch(SifException $e){if($e->getCode()!==409)throw new RuntimeException("$name expected 409");++$pass;return;}
    throw new RuntimeException("$name incorrectly allowed");
};
$enrollment=['TIPUS_DESC'=>1,'VALID_DESC'=>2,'USOC_PAYMENT_MODEL'=>null,'ENTITAT'=>null];
$frozen='UC019_DENIED_AP_FROZEN_V1';
$eq(Route::DENIED_USOC,Route::resolve($enrollment,$frozen),'denied with frozen rule');
$ordinary=$enrollment;$ordinary['VALID_DESC']=1;
$eq(Route::ORDINARY,Route::resolve($ordinary,'LEGACY_AP_TARIFF_AT_ENROLLMENT_V1'),'ordinary AP unchanged');
$eq(Route::ORDINARY,Route::resolve(['TIPUS_DESC'=>'01','VALID_DESC'=>'01'], 'LEGACY_AP_TARIFF_AT_ENROLLMENT_V1'),'leading zero SQL state ordinary');
$eq(Route::DENIED_USOC,Route::resolve(['TIPUS_DESC'=>'01','VALID_DESC'=>'02','USOC_PAYMENT_MODEL'=>null],$frozen),'leading zero SQL state denial');
foreach ([0,3,4,5,8,9,'0','3','4','4e0',1.0,'garbage',null,(string)PHP_INT_MAX.'1'] as $type){
    $bad=$enrollment;$bad['TIPUS_DESC']=$type;
    $reject(static fn()=>Route::resolve($bad,$frozen),'non AP type');
}
foreach ([0,1,3,4,5,8,'0','3','2.0','2garbage',2.0,null,(string)PHP_INT_MAX.'1'] as $validation){
    $bad=$enrollment;$bad['VALID_DESC']=$validation;
    $reject(static fn()=>Route::resolve($bad,$frozen),'malformed or wrong validated state');
}
foreach (['','LEGACY_AP_TARIFF_AT_ENROLLMENT_V1','STUDENT_AP','UC019_DENIED_AP_FROZEN_V2'] as $rule){
    $reject(static fn()=>Route::resolve($enrollment,$rule),'denial cannot bypass frozen rule');
}
foreach ([null,12,[],true] as $rule){
    $reject(static fn()=>Route::resolve($enrollment,$rule),'invalid rule identity');
}
$reject(static fn()=>Route::resolve($ordinary,$frozen),'forged denial rule on approved AP');
foreach (['ENTITY_FINANCING','AFFILIATE_DISCOUNT',''] as $model){
    $bad=$enrollment;$bad['USOC_PAYMENT_MODEL']=$model;
    $reject(static fn()=>Route::resolve($bad,$frozen),'USOC payer persisted');
}
$bad=$enrollment;$bad['ENTITAT']='USOC';
$reject(static fn()=>Route::resolve($bad,$frozen),'entity payer non-null');
$bad=$enrollment;unset($bad['USOC_PAYMENT_MODEL']);
$reject(static fn()=>Route::resolve($bad,$frozen),'source model field missing');
$bad=$enrollment;$bad['VALID_DESC']='02';
$eq(Route::DENIED_USOC,Route::resolve($bad,$frozen),'SQL padded denial state');
echo "UC019 AP checkout route: {$pass} PASS / 0 FAIL (pure state / no DB)\n";
