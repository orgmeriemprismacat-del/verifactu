<?php

declare(strict_types=1);

require dirname(__DIR__,2).'/src/autoload.php';

use Prisma\Sif\Service\LateDiscountFamilyPayerCapturedReplay as Replay;
use Prisma\Sif\Service\LateDiscountFamilyData as Data;

$a='11111111-1111-4111-8111-111111111111';
$b='22222222-2222-4222-8222-222222222222';
$payload=[['uuid_movement'=>$a,'return_cents'=>1300],['uuid_movement'=>$b,'return_cents'=>700]];
$hash='';
$record=['status'=>'FAMILY_OWNER_ALLOCATION_PRIVATE_REVIEW_REQUIRED',
    'financial_effect_authorized'=>false,'payer_consent_verified'=>false,
    'source_fingerprint'=>str_repeat('c',64),
    'allocation_fingerprint'=>$hash,
    'selected_fund_lots'=>[
        ['uuid_movement'=>$a,'line_ref'=>'F1:101','payer_party_key'=>'verified-receipt-'.str_repeat('a',64),'return_cents'=>1300],
        ['uuid_movement'=>$b,'line_ref'=>'F1:101','payer_party_key'=>'verified-receipt-'.str_repeat('b',64),'return_cents'=>700],
    ]];
$hash=Data::digest(['source'=>$record['source_fingerprint'],'lots'=>$record['selected_fund_lots']]);
$record['allocation_fingerprint']=$hash;
$n=0;
$yes=static function(bool $condition,string $label)use(&$n):void{
    if(!$condition)throw new RuntimeException('UC090 captured replay '.$label);
    ++$n;
};
$deny=static function(Closure $fn,string $label)use($yes):void{
    try{$fn();}catch(DomainException|InvalidArgumentException){$yes(true,$label);return;}
    throw new RuntimeException('UC090 expected rejection '.$label);
};
Replay::assertSame($record,$payload,$hash);$yes(true,'exact original replay');
Replay::assertSame($record,array_reverse($payload),$hash);$yes(true,'order-independent replay');
$uppercase=$payload;$uppercase[0]['uuid_movement']=strtoupper($a);
Replay::assertSame($record,$uppercase,$hash);$yes(true,'normalized UUID case');
$modified=$payload;$modified[0]['return_cents']=1301;
$deny(fn()=>Replay::assertSame($record,$modified,$hash),'different amount');
$modified=$payload;$modified[0]['return_cents']=1300.0;
$deny(fn()=>Replay::assertSame($record,$modified,$hash),'floating amount');
$modified=$payload;$modified[1]=$payload[0];
$deny(fn()=>Replay::assertSame($record,$modified,$hash),'duplicated movement');
$deny(fn()=>Replay::assertSame($record,[$payload[0]],$hash),'omitted original lot');
$modified=$payload;$modified[0]['uuid_movement']='33333333-3333-4333-8333-333333333333';
$deny(fn()=>Replay::assertSame($record,$modified,$hash),'foreign movement');
$modified=$payload;$modified[0]['payer_party_key']='other';
$deny(fn()=>Replay::assertSame($record,$modified,$hash),'extra untrusted field');
$deny(fn()=>Replay::assertSame($record,$payload,str_repeat('f',64)),'wrong preview fingerprint');
$modified=$record;$modified['selected_fund_lots'][0]['return_cents']=1301;
$deny(fn()=>Replay::assertSame($modified,$payload,$hash),'mutated durable amount');
$modified=$record;$modified['financial_effect_authorized']=true;
$deny(fn()=>Replay::assertSame($modified,$payload,$hash),'forged monetary authority');
$modified=$record;$modified['selected_fund_lots'][0]['line_ref']='other';
$deny(fn()=>Replay::assertSame($modified,$payload,$hash),'mutated captured line');
$modified=$record;$modified['selected_fund_lots'][0]['uuid_movement']=$b;
$deny(fn()=>Replay::assertSame($modified,$payload,$hash),'duplicate frozen movement');
$modified=$payload;$modified[0]['return_cents']=0;
$deny(fn()=>Replay::assertSame($record,$modified,$hash),'zero cash lot denied');
$modified=$record;$modified['status']='FAMILY_PAYER_ALLOCATION_CAPTURED_REVIEW_REQUIRED';
$deny(fn()=>Replay::assertSame($modified,$payload,$hash),'untrusted frozen state');
$modified=$payload;$modified[0]['return_cents']=999999999999;
$deny(fn()=>Replay::assertSame($record,$modified,$hash),'out of bounds');
$modified=$record;$modified['selected_fund_lots'][]=$record['selected_fund_lots'][1];
$deny(fn()=>Replay::assertSame($modified,$payload,$hash),'extra stored funds');
$deny(fn()=>Replay::assertSame($record,[],$hash),'empty request denied');
$deny(fn()=>Replay::assertSame($record,$payload,'not-hex'),'malformed hash denied');
echo "$n PASS / 0 FAIL\n";
