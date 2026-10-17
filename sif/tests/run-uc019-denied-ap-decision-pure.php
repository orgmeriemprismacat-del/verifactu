<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/src/Exception/SifException.php';
require_once dirname(__DIR__).'/src/Domain/DecimalAmount.php';
require_once dirname(__DIR__).'/src/Service/UsocDeniedPrismaStudentDecisionPolicy.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocDeniedPrismaStudentDecisionPolicy as Policy;

$request='12345678-1234-4234-8234-1234567890ab';
$enrollment=['ID'=>101,'IDPAG'=>201,'DATA_INSC'=>'2026-01-01 10:00:00','A_PAGAR'=>'80.00'];
$proof=['source'=>'WEB_USOC_DENIAL_OFFER_AND_SIF_COMMITTED',
        'id_insc'=>101,'idpag'=>201,'target_type'=>1,'price_id'=>42,'request_id'=>$request,
        'base_amount'=>'100.00','discount_amount'=>'20.00','net_amount'=>'80.00'];
$price=['price_rule_version'=>'UC019_DENIED_AP_FROZEN_V1',
        'price_source'=>['id_preu'=>42,'request_id'=>$request],
        'gross_amount'=>'100.00','discount_amount'=>'20.00','net_amount'=>'80.00'];
$passed=0;
$eq=static function(mixed $expected,mixed $actual,string $label)use(&$passed):void{
    if($expected!==$actual)throw new RuntimeException("$label mismatch: ".var_export($actual,true));
    ++$passed;
};
$reject=static function(callable $f,string $label)use(&$passed):void{
    try{$f();}catch(SifException $e){if($e->getCode()!==409)throw new RuntimeException("$label expected 409");++$passed;return;}
    throw new RuntimeException("$label was accepted");
};
$decision=Policy::fromProof($proof,$price,$enrollment);
$eq(true,$decision['eligible'],'denial-time approved offer accepted');
$eq('ALUMNE_PRISMA',$decision['discount_type'],'student is sole discounted payer');
$eq('UC019_DENIED_AP_FROZEN_V1',$decision['rule_version'],'distinct rule version');
$eq('USOC_DENIAL_OFFER_AT_DECISION_TIME',$decision['reason'],'do not use enrollment-time history');
$eq(['source_type'=>'USOC_DENIAL_OFFER','source_id'=>101,'request_id'=>$request],$decision['evidence'],'bind request');
// Denial after a later paid course is legitimate and its immutable offer
// must not be re-evaluated at the original enrollment date.
$later=$enrollment;$later['DATA_INSC']='2025-01-01 10:00:00';
$eq($decision,Policy::fromProof($proof,$price,$later),'independent from original enrollment clock');
foreach([
 ['source','BROWSER'],['id_insc',102],['idpag',202],['target_type',0],
 ['price_id',43],['request_id','not-a-uuid'],['request_id','00000000-0000-4000-8000-000000000000'],
 ['base_amount','120.00'],['discount_amount','21.00'],['net_amount','90.00'],
 ['discount_amount',20.0],['net_amount','80.001'],['idpag',(string)PHP_INT_MAX.'1'],
]as[$k,$value]){
    $wrong=$proof;$wrong[$k]=$value;
    $reject(static fn()=>Policy::fromProof($wrong,$price,$enrollment),"proof.$k");
}
foreach([
 ['price_rule_version','LEGACY_AP_TARIFF_AT_ENROLLMENT_V1'],
 ['price_source',['id_preu'=>43,'request_id'=>$request]],
 ['price_source',['id_preu'=>42,'request_id'=>'00000000-0000-4000-8000-000000000000']],
 ['gross_amount','120.00'],['discount_amount','40.00'],['net_amount','79.00'],
 ['discount_amount',20.0],['net_amount','8e1'],
] as [$k,$value]){
    $wrong=$price;$wrong[$k]=$value;
    $reject(static fn()=>Policy::fromProof($proof,$wrong,$enrollment),"trusted-price.$k");
}
foreach([['ID',102],['IDPAG',202],['A_PAGAR','81.00'],['A_PAGAR',80.0],['ID','101broken']] as[$k,$value]){
    $wrong=$enrollment;$wrong[$k]=$value;
    $reject(static fn()=>Policy::fromProof($proof,$price,$wrong),"enrollment.$k");
}
$zeroPadded=$enrollment;$zeroPadded['ID']='000101';
$eq(true,Policy::fromProof($proof,$price,$zeroPadded)['eligible'],'allow numeric DB zero padding');

echo "UC019 denied AP decision: {$passed} PASS / 0 FAIL (pure policy, no SIF writes)\n";
