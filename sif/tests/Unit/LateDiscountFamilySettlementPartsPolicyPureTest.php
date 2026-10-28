<?php

declare(strict_types=1);

require dirname(__DIR__,2).'/src/autoload.php';

use Prisma\Sif\Service\LateDiscountFamilyData as D;
use Prisma\Sif\Service\LateDiscountFamilySettlementPartsPolicy as Policy;

$u1='11111111-1111-4111-8111-111111111111';
$u2='22222222-2222-4222-8222-222222222222';
$f1='33333333-3333-4333-8333-333333333333';
$f2='44444444-4444-4444-8444-444444444444';
$pay1='55555555-5555-4555-8555-555555555555';
$pay2='66666666-6666-4666-8666-666666666666';
$request='77777777-7777-4777-8777-777777777777';
$payer='verified-receipt-'.str_repeat('a',64);
$case='UC090.FAMILY.'.str_repeat('b',64);
$grant='UC090-APPROVAL-123';
$mandate=['version'=>'UC090_FAMILY_PAYER_MANDATE_V1','case_id'=>$case,
    'request_id'=>$request,'approval_id'=>$grant,'id_insc'=>98,
    'payer_party_key'=>$payer,'candidate_cents'=>2000,
    'payer_slice_fingerprint'=>str_repeat('c',64),
    'locked_fund_scope_hash'=>str_repeat('d',64),
    'mandate_snapshot_hash'=>str_repeat('e',64)];
$consent=['case_id'=>$case,'payer_party_key'=>$payer,'status'=>'CHOICE_RECORDED_PENDING_SETTLEMENT',
    'verified_private_consent'=>true,'choice'=>'CREDIT_BALANCE',
    'amount_cents'=>2000,'payer_slice_fingerprint'=>$mandate['payer_slice_fingerprint'],
    'locked_fund_scope_hash'=>$mandate['locked_fund_scope_hash'],'proof_hash'=>str_repeat('f',64)];
$lots=[
    ['uuid_movement'=>$u2,'uuid_payment'=>$pay2,'uuid_factura'=>$f2,'invoice_line_id'=>12,
        'line_ref'=>$f2.':12','payer_party_key'=>$payer,'return_cents'=>700],
    ['uuid_movement'=>$u1,'uuid_payment'=>$pay1,'uuid_factura'=>$f1,'invoice_line_id'=>11,
        'line_ref'=>$f1.':11','payer_party_key'=>$payer,'return_cents'=>1300],
];
$live=['status'=>'FAMILY_ORIGINAL_PAYER_LOTS_LOCKED_VERIFIED',
    'source_scope_fingerprint'=>$mandate['locked_fund_scope_hash'],
    'payer_party_key'=>$payer,'candidate_cents'=>2000,'original_lots'=>$lots,
    'financial_effect_authorized'=>false,'settlement_ready'=>false];
$fiscal=['plan_hash'=>str_repeat('1',64),'plan'=>[
    'version'=>'UC090_FAMILY_FISCAL_ALLOCATION_V1','intake_request_id'=>$request,
    'approval_id'=>$grant,'id_insc'=>98,'invoices'=>[
        $f1=>['lines'=>[['invoice_line_id'=>11,'before_cents'=>10000,'after_cents'=>8500,'reduction_cents'=>1500]]],
        $f2=>['lines'=>[['invoice_line_id'=>12,'before_cents'=>5000,'after_cents'=>4300,'reduction_cents'=>700]]],
    ],
]];
$n=0;
$ok=static function(bool $v,string $label)use(&$n):void{if(!$v)throw new RuntimeException('UC090 settlement plan '.$label);++$n;};
$deny=static function(Closure $f,string $label)use($ok):void{try{$f();}catch(DomainException|InvalidArgumentException){$ok(true,$label);return;}throw new RuntimeException('Expected rejection '.$label);};
$p=new Policy();$result=$p->build($mandate,$consent,$live,$fiscal);
$ok($result['status']==='FAMILY_EXACT_MONEY_PLAN_PENDING_EXECUTION','no automatic settlement');
$ok($result['amount_cents']===2000,'total right');
$ok($result['invoice_count']===2,'multiple F1 sources preserved');
$ok($result['plan']['invoices'][0]['invoice_uuid']===$f1,'invoice order canonical');
$ok($result['plan']['invoices'][0]['amount_cents']===1300,'invoice 1 exact');
$ok($result['plan']['invoices'][1]['amount_cents']===700,'invoice 2 exact');
$ok($result['payer_consent_verified']===true,'consent verified upstream');
$ok($result['bank_refund_confirmed']===false,'never forge bank attestation');
$ok($result['financial_effect_authorized']===false,'no financial effect');
$ok(strlen($result['plan_hash'])===64,'plan hash');
$swapped=$live;$swapped['original_lots']=array_reverse($lots);
$ok($p->build($mandate,$consent,$swapped,$fiscal)['plan_hash']===$result['plan_hash'],'order-independent hash');
$refund=$consent;$refund['choice']='REFUND';
$ok($p->build($mandate,$refund,$live,$fiscal)['plan_hash']!==$result['plan_hash'],'choice changes hash');
$invalid=$consent;$invalid['verified_private_consent']=false;$deny(fn()=>$p->build($mandate,$invalid,$live,$fiscal),'no staff-asserted consent');
$invalid=$mandate;$invalid['locked_fund_scope_hash']=str_repeat('2',64);$deny(fn()=>$p->build($invalid,$consent,$live,$fiscal),'live mismatch');
$invalid=$live;$invalid['original_lots'][0]['uuid_movement']=$u1;$deny(fn()=>$p->build($mandate,$consent,$invalid,$fiscal),'duplicated original movement');
$invalid=$live;$invalid['original_lots'][0]['return_cents']=800;$deny(fn()=>$p->build($mandate,$consent,$invalid,$fiscal),'excess whole amount');
$invalid=$live;$invalid['original_lots'][0]['return_cents']=700.0;$deny(fn()=>$p->build($mandate,$consent,$invalid,$fiscal),'no floats');
$invalid=$live;$invalid['original_lots'][0]['payer_party_key']='verified-receipt-'.str_repeat('3',64);$deny(fn()=>$p->build($mandate,$consent,$invalid,$fiscal),'other owner');
$invalid=$live;$invalid['original_lots'][0]['invoice_line_id']=99;$deny(fn()=>$p->build($mandate,$consent,$invalid,$fiscal),'unallocated invoice line');
$invalid=$fiscal;$invalid['plan']['invoices'][$f2]['lines'][0]['reduction_cents']=100;$deny(fn()=>$p->build($mandate,$consent,$live,$invalid),'tampered fiscal delta');
$invalid=$consent;$invalid['amount_cents']=1999;$deny(fn()=>$p->build($mandate,$invalid,$live,$fiscal),'consent amount drift');
$invalid=$live;$invalid['original_lots'][1]['return_cents']=1600;$deny(fn()=>$p->build($mandate,$consent,$invalid,$fiscal),'over-allocate fiscal line');
$invalid=$mandate;$invalid['case_id']='UC090.FAMILY.bad';$deny(fn()=>$p->build($invalid,$consent,$live,$fiscal),'case invalid');
$invalid=$fiscal;$invalid['plan']['approval_id']='wrong';$deny(fn()=>$p->build($mandate,$consent,$live,$invalid),'fiscal approval changed');
$invalid=$live;$invalid['status']='PENDING_REVIEW';$deny(fn()=>$p->build($mandate,$consent,$invalid,$fiscal),'unverified live source');
echo "$n PASS / 0 FAIL\n";
