<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/src/Exception/SifException.php';
require_once dirname(__DIR__).'/src/Domain/DecimalAmount.php';
require_once dirname(__DIR__).'/src/Service/UsocDeniedOrdinaryPricePolicy.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocDeniedOrdinaryPricePolicy as Policy;
$pass=0;
$eq=static function($want,$got,$name)use(&$pass):void{
    if($want!==$got)throw new RuntimeException("$name wanted ".var_export($want,true)." got ".var_export($got,true));
    ++$pass;
};
$reject=static function(callable $fn,$name)use(&$pass):void{
    try{$fn();}catch(SifException $e){if($e->getCode()!==409)throw new RuntimeException("$name: expected 409");++$pass;return;}
    throw new RuntimeException("$name: expected failure");
};
$context=['inscription'=>['ID'=>101,'IDPAG'=>201,'TIPUS_DESC'=>0,'VALID_DESC'=>2,
    'A_PAGAR'=>'100.00'],'course'=>['ID_PREU'=>42,'HORES'=>20]];
$request='12345678-1234-4234-8234-1234567890ab';
$proof=['source'=>'WEB_USOC_DENIAL_OFFER_AND_SIF_COMMITTED','target_type'=>0,
    'request_id'=>$request,'id_insc'=>101,'idpag'=>201,'price_id'=>42,
    'base_amount'=>'100.00','discount_amount'=>'0.00','net_amount'=>'100.00'];
$price=Policy::fromProof($proof,$context);
foreach(['origin'=>'DENIED_USOC_ORDINARY','price_rule_version'=>'UC019_DENIED_ORDINARY_FROZEN_V1',
 'request_id'=>$request,'base_amount'=>'100.00','discount_amount'=>'0.00',
 'net_amount'=>'100.00','entity_amount'=>'0.00','price_id'=>42,'id_insc'=>101,'idpag'=>201] as $k=>$val){
 $eq($val,$price[$k],$k);
}
foreach ([['target_type',1],['request_id','nonsense'],['source','BROWSER'],
 ['id_insc',102],['idpag',202],['price_id',43],['base_amount','120.00'],
 ['net_amount','99.00'],['discount_amount','20.00'],['net_amount',100.0],
 ['discount_amount','0.001'],['id_insc',(string)PHP_INT_MAX.'1']] as [$k,$v]){
 $bad=$proof;$bad[$k]=$v;
 $reject(static fn()=>Policy::fromProof($bad,$context),"proof.$k");
}
foreach ([['ID',102],['IDPAG',202],['TIPUS_DESC',1],['VALID_DESC',1],
 ['TIPUS_DESC',4],['VALID_DESC',0],['TIPUS_DESC','0garbage'],
 ['VALID_DESC','2.0'],['TIPUS_DESC',0.0],['A_PAGAR','120.00'],['A_PAGAR',100.0],
 ['USOC_PAYMENT_MODEL','ENTITY_FINANCING'],['ID',(string)PHP_INT_MAX.'1']] as [$k,$v]){
 $bad=$context;$bad['inscription'][$k]=$v;
 $reject(static fn()=>Policy::fromProof($proof,$bad),"enrollment.$k");
}
$bad=$context;$bad['course']['ID_PREU']=43;
$reject(static fn()=>Policy::fromProof($proof,$bad),'course wrong price');
$bad=$context;$bad['inscription']['USOC_PAYMENT_MODEL']=null;
$eq('100.00',Policy::fromProof($proof,$bad)['net_amount'],'allow explicitly null model');
$bad=$context;$bad['inscription']['VALID_DESC']='02';
$eq('100.00',Policy::fromProof($proof,$bad)['net_amount'],'zero padded DB status');
$bad=$context;$bad['inscription']['ID']='000101';
$eq('100.00',Policy::fromProof($proof,$bad)['net_amount'],'zero padded DB id');
echo "UC019 denied ordinary price: {$pass} PASS / 0 FAIL (pure frozen offer, no DB)\n";
