<?php

declare(strict_types=1);

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SensitiveDiscountDenialOfferPlanner;

if (PHP_SAPI !== 'cli') {http_response_code(404);exit(1);}
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Domain/DecimalAmount.php';
require __DIR__.'/../src/Service/SensitiveDiscountDenialOfferPlanner.php';
$operation = ['UUID_OPERATION'=>'11111111-1111-4111-8111-111111111111',
    'GROSS_AMOUNT'=>'100.00','DISCOUNT_AMOUNT'=>'25.00','NET_AMOUNT'=>'75.00',
    'UUID_FACTURA'=>null,'UUID_PAYMENT'=>null,'UUID_INTENT'=>null];
$case = ['UUID_OPERATION'=>$operation['UUID_OPERATION'],'STATUS'=>'REJECTED',
    'DISCOUNT_TYPE'=>'8','VALIDATED_BY'=>'secretary','VALIDATED_AT'=>'2026-10-16 13:30:00'];
$ap = ['authoritative'=>true,'basis'=>'ORIGINAL_PRICE','revision'=>'r2026','base'=>'100.00',
    'ap_eligible'=>true,'ap_net'=>'90.00'];
$ordinary=$ap;$ordinary['ap_eligible']=false;$ordinary['ap_net']=null;
$planner=new SensitiveDiscountDenialOfferPlanner();
$passes=0;$fails=0;
function passIf(bool $yes,string $name):void{global $passes,$fails;if($yes){++$passes;echo '[PASS] '.$name.PHP_EOL;}else{++$fails;fwrite(STDERR,'[FAIL] '.$name.PHP_EOL);}}
function failsClosed(int $status,callable $fn,string $name):void{try{$fn();passIf(false,$name);}catch(SifException $e){passIf($e->getCode()===$status,$name);}catch(Throwable $e){passIf(false,$name.' wrong exception');}}
$offer=$planner->plan($case,$operation,$ap);
passIf($offer['discount_type']===1&&$offer['amount']==='90.00','AP fallback when explicitly eligible');
passIf($offer['requires_reconfirmation']===true&&!$offer['payment_enabled'],'never bypasses confirmation or payment guard');
passIf(!str_contains(json_encode($offer,JSON_THROW_ON_ERROR),'secretary'),'no reviewer in outward offer');
$offer2=$planner->plan($case,$operation,$ordinary);
passIf($offer2['discount_type']===0&&$offer2['amount']==='100.00','ordinary fallback when explicitly AP-ineligible');
passIf($offer2['source_revision']==='r2026','quote revision retained');
$bad=$case;$bad['STATUS']='PENDING';failsClosed(409,fn()=>$planner->plan($bad,$operation,$ap),'PENDING blocked');
$bad=$case;$bad['STATUS']='APPROVED';failsClosed(409,fn()=>$planner->plan($bad,$operation,$ap),'APPROVED not denied');
$bad=$case;$bad['DISCOUNT_TYPE']='4';failsClosed(409,fn()=>$planner->plan($bad,$operation,$ap),'USOC separate');
$bad=$case;$bad['VALIDATED_BY']='';failsClosed(409,fn()=>$planner->plan($bad,$operation,$ap),'no reviewer blocked');
$badOp=$operation;$badOp['UUID_FACTURA']='issued';failsClosed(409,fn()=>$planner->plan($case,$badOp,$ap),'issued invoice requires separate fiscal UC');
$badOp=$operation;$badOp['UUID_INTENT']='issued';failsClosed(409,fn()=>$planner->plan($case,$badOp,$ap),'pending payment intent blocked');
$badOp=$operation;$badOp['GROSS_AMOUNT']='110.00';failsClosed(409,fn()=>$planner->plan($case,$badOp,$ap),'stale gross amount blocked');
$bad=$ap;$bad['ap_eligible']=null;failsClosed(503,fn()=>$planner->plan($case,$operation,$bad),'unknown AP eligibility blocked');
$bad=$ap;$bad['authoritative']=false;failsClosed(503,fn()=>$planner->plan($case,$operation,$bad),'untrusted quote blocked');
$bad=$ap;$bad['ap_net']='100.01';failsClosed(409,fn()=>$planner->plan($case,$operation,$bad),'AP more expensive than base blocked');
$bad=$ap;$bad['ap_net']='0.00';failsClosed(409,fn()=>$planner->plan($case,$operation,$bad),'zero AP price blocked');
$bad=$ap;$bad['ap_net']='90.001';failsClosed(409,fn()=>$planner->plan($case,$operation,$bad),'sub-cent price blocked');
$bad=$ordinary;$bad['ap_net']='90.00';failsClosed(409,fn()=>$planner->plan($case,$operation,$bad),'AP price without eligibility blocked');
$bad=$ap;$bad['rejection_reason']='private';failsClosed(503,fn()=>$planner->plan($case,$operation,$bad),'additional private quote fields blocked');
$bad=$ap;$bad['basis']='DISCOUNTED_PRICE';failsClosed(503,fn()=>$planner->plan($case,$operation,$bad),'stacking inferred from reduced base blocked');
echo 'UC020b denial offer: '.$passes.' PASS / '.$fails.' FAIL'.PHP_EOL;
exit($fails>0?1:0);
