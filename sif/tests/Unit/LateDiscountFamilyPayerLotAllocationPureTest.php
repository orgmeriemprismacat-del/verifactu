<?php

declare(strict_types=1);

require dirname(__DIR__,2).'/src/autoload.php';

use Prisma\Sif\Service\LateDiscountFamilyPayerLotAllocationPolicy;

$u1='11111111-1111-4111-8111-111111111111';
$u2='22222222-2222-4222-8222-222222222222';
$u3='33333333-3333-4333-8333-333333333333';
$p1='verified-receipt-'.str_repeat('a',64);
$p2='verified-receipt-'.str_repeat('b',64);
$source=[
    'status'=>'FAMILY_VERIFIED_PAYER_CANDIDATE_REVIEW',
    'case_id'=>'UC090-CASE-12345','source_fingerprint'=>str_repeat('c',64),
    'family_fiscal_complete'=>true,'bank_owner_verified'=>true,
    'customer_consent_verified'=>false,'financial_effect_authorized'=>false,
    'candidate_surplus_cents'=>2000,
    'line_results'=>[
        'F1:101'=>['candidate_surplus_cents'=>2000,'payer_party_keys'=>[$p1,$p2]],
        'F1:102'=>['candidate_surplus_cents'=>0,'payer_party_keys'=>[$p1]],
    ],
    'verified_fund_lots'=>[
        ['uuid_movement'=>$u1,'line_ref'=>'F1:101','payer_party_key'=>$p1,'available_cents'=>6000],
        ['uuid_movement'=>$u2,'line_ref'=>'F1:101','payer_party_key'=>$p2,'available_cents'=>4000],
        ['uuid_movement'=>$u3,'line_ref'=>'F1:102','payer_party_key'=>$p1,'available_cents'=>3000],
    ]
];
$chosen=[
    ['uuid_movement'=>$u1,'return_cents'=>1300],
    ['uuid_movement'=>$u2,'return_cents'=>700],
];
$p=new LateDiscountFamilyPayerLotAllocationPolicy();
$n=0;
$ok=static function(bool $yes,string $reason)use(&$n):void {
    if(!$yes)throw new RuntimeException('UC090 payer lot policy: '.$reason);
    ++$n;
};
$deny=static function(callable $call,string $reason)use($ok):void {
    try{$call();}catch(DomainException|InvalidArgumentException|TypeError $e){
        $ok(true,$reason);return;
    }
    throw new RuntimeException('UC090 expected payer allocation rejection: '.$reason);
};
$r=$p->preview($source,$chosen);
$ok($r['status']==='FAMILY_OWNER_ALLOCATION_PRIVATE_REVIEW_REQUIRED','never executable without private owner review');
$ok($r['financial_effect_authorized']===false,'no payout authorized');
$ok($r['payer_consent_verified']===false,'no forged customer consent');
$ok($r['owner_legal_review_confirmed']===false,'verified bank payer does not grant legal entitlement');
$ok($r['total_candidate_surplus_cents']===2000,'exact sum');
$ok($r['by_payer_candidate_cents'][$p1]===1300,'owner 1 selected manually');
$ok($r['by_payer_candidate_cents'][$p2]===700,'owner 2 selected manually');
$ok(count($r['selected_fund_lots'])===2,'unused lot remains unused');
$ok($p->preview($source,array_reverse($chosen))['allocation_fingerprint']===$r['allocation_fingerprint'],
    'human selection order does not change immutable hash');
$deny(fn()=>$p->preview($source,[$chosen[0]]),'missing second owner cash allocation');
$deny(fn()=>$p->preview($source,[$chosen[0],$chosen[0]]),'duplicate lot selection');
$deny(fn()=>$p->preview($source,[['uuid_movement'=>$u1,'return_cents'=>6001]]),'overdraw paid source');
$deny(fn()=>$p->preview($source,[['uuid_movement'=>$u1,'return_cents'=>2001]]),'exceed invoice surplus');
$deny(fn()=>$p->preview($source,[['uuid_movement'=>$u1,'return_cents'=>2000],
    ['uuid_movement'=>$u3,'return_cents'=>1]]),'cannot return funds from debt-only line');
$deny(fn()=>$p->preview($source,[['uuid_movement'=>$u1,'return_cents'=>2000.0]]),'no floating point money');
$deny(fn()=>$p->preview($source,[['uuid_movement'=>'44444444-4444-4444-8444-444444444444','return_cents'=>2000]]),'foreign movement');
$bad=$source;$bad['verified_fund_lots'][0]['payer_party_key']='other';
$deny(fn()=>$p->preview($bad,$chosen),'not a verified bank/accounting owner');
$bad=$source;$bad['verified_fund_lots'][1]['uuid_movement']=$u1;
$deny(fn()=>$p->preview($bad,$chosen),'duplicate source movement');
$bad=$source;$bad['customer_consent_verified']=true;
$deny(fn()=>$p->preview($bad,$chosen),'does not reuse an already consented source');
$bad=$source;$bad['family_fiscal_complete']=false;
$deny(fn()=>$p->preview($bad,$chosen),'partial UC005 family cannot allocate money');
$bad=$source;$bad['source_fingerprint']=str_repeat('x',64);
$deny(fn()=>$p->preview($bad,$chosen),'source hash must be canonical');
$bad=$source;$bad['candidate_surplus_cents']=2100;
$deny(fn()=>$p->preview($bad,$chosen),'cannot omit portion of aggregate entitlement');
$bad=$source;$bad['line_results']['F1:101']['candidate_surplus_cents']=1900;
$deny(fn()=>$p->preview($bad,$chosen),'per-line surplus immutable');
echo "$n PASS / 0 FAIL\n";
