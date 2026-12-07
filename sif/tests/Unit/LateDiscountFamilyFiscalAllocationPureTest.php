<?php

declare(strict_types=1);

require_once dirname(__DIR__,2).'/src/autoload.php';

use Prisma\Sif\Service\LateDiscountFamilyData;
use Prisma\Sif\Service\LateDiscountFamilyFiscalAllocationPolicy;
use Prisma\Sif\Service\LateDiscountFamilyFiscalAllocationApplication;
use Prisma\Sif\Service\LateDiscountPayerContext;

$u1='11111111-1111-4111-8111-111111111111';
$u2='22222222-2222-4222-8222-222222222222';
$request='33333333-3333-4333-8333-333333333333';
$pay='44444444-4444-4444-8444-444444444444';
$source=[
    'version'=>'UC090_FAMILY_CONTRACT_V1',
    'intake_request_id'=>$request,'intake_source_hash'=>str_repeat('a',64),
    'id_insc'=>17,'idpag'=>9,'anchor_uuid_payment'=>$pay,
    'contract_net_cents'=>10000,'covered_net_cents'=>8000,'unbilled_net_cents'=>2000,
    'product'=>['C101','2026/10'],'operations'=>[],'commercial_lines'=>[],
    'invoices'=>[
        $u1=>['header'=>['TOTAL'=>'60.00'],
            'target_lines'=>[['invoice_line_id'=>21,'covered_cents'=>6000]],
            'target_coverage_cents'=>6000],
        $u2=>['header'=>['TOTAL'=>'40.00'],
            'target_lines'=>[['invoice_line_id'=>22,'covered_cents'=>2000]],
            'target_coverage_cents'=>2000],
    ]
];
$quote=[
    'status'=>'ORIGINAL_PRICE_FROZEN_ONLY','family_source'=>$source,
    'id_insc'=>17,'intake_source_hash'=>str_repeat('a',64),
    'line_ref'=>'UC090.FAMILY.abc',
    'original_quote_hash'=>LateDiscountFamilyData::digest($source),
    'before_net_cents'=>10000,'after_net_cents'=>null,
    'financial_effect_authorized'=>false,'fiscal_effect_authorized'=>false,
];
$grant=[
    'status'=>'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW',
    'approval_id'=>'UC090-APPROVAL-17','request_id'=>$request,
    'id_insc'=>17,'source_snapshot_hash'=>str_repeat('a',64),
    'line_ref'=>'UC090.FAMILY.abc','before_net_cents'=>10000,
    'after_net_cents'=>7000,'candidate_reduction_cents'=>3000,
    'snapshot_fingerprint'=>str_repeat('b',64),
];
$allocation=[
    ['invoice_uuid'=>$u1,'invoice_line_id'=>21,'reduction_cents'=>1500],
    ['invoice_uuid'=>$u2,'invoice_line_id'=>22,'reduction_cents'=>500],
];
$policy=new LateDiscountFamilyFiscalAllocationPolicy();
$n=0;
$check=static function(bool $condition,string $reason)use(&$n):void {
    if(!$condition)throw new RuntimeException('UC090 family fiscal allocation: '.$reason);
    ++$n;
};
$reject=static function(callable $work,string $reason)use($check):void {
    try{$work();}catch(DomainException|InvalidArgumentException|LogicException|TypeError $e){
        $check(true,$reason);return;
    }
    throw new RuntimeException('UC090 family fiscal allocation did not reject: '.$reason);
};

$ok=$policy->plan($quote,$grant,$allocation,1000);
$check($ok['status']==='FAMILY_FISCAL_ALLOCATION_REVIEW','review-only');
$check($ok['financial_effect_authorized']===false,'no money');
$check($ok['fiscal_effect_authorized']===false,'no fiscal emission');
$check($ok['plan']['before_contract_cents']===10000,'full contract not receipt');
$check($ok['plan']['after_contract_cents']===7000,'approved after contract');
$check($ok['plan']['fiscal_reduction_cents']===2000,'issued F1 fiscal correction only');
$check($ok['plan']['unbilled_reduction_cents']===1000,'unbilled reduction is not an F1');
$check($ok['plan']['invoices'][$u1]['after_total_cents']===4500,'individual corrected invoice total');
$check($ok['plan']['invoices'][$u2]['after_total_cents']===3500,'shared invoice keeps other student 20 EUR');
$check($ok['affected_invoice_uuids']===[$u1,$u2],'explicit affected invoices');
$check($ok['plan_fingerprint']===LateDiscountFamilyData::digest($ok['plan']),'immutable hash');
$reverse=$policy->plan($quote,$grant,array_reverse($allocation),1000);
$check($reverse['plan_fingerprint']===$ok['plan_fingerprint'],'input order does not change fiscal allocation');
$reject(fn()=>$policy->plan($quote,$grant,array_slice($allocation,0,1),1000),'all lines must be accounted for');
$reject(fn()=>$policy->plan($quote,$grant,[$allocation[0],$allocation[0]],1000),'duplicate selected line');
$reject(fn()=>$policy->plan($quote,$grant,[$allocation[0],[
    'invoice_uuid'=>$u2,'invoice_line_id'=>22,'reduction_cents'=>2500]],0),'other member cannot lose money');
$reject(fn()=>$policy->plan($quote,$grant,$allocation,3000),'unbilled overstatement');
$reject(fn()=>$policy->plan($quote,$grant,$allocation,500),'sum not equal to approved discount');
$bad=$allocation;$bad[0]['reduction_cents']=1500.1;
$reject(fn()=>$policy->plan($quote,$grant,$bad,1000),'no floating-point cents');
$bad=$allocation;$bad[0]['invoice_uuid']='55555555-5555-4555-8555-555555555555';
$reject(fn()=>$policy->plan($quote,$grant,$bad,1000),'cannot redirect to foreign invoice');
$bad=$allocation;$bad[1]['invoice_line_id']=21;
$reject(fn()=>$policy->plan($quote,$grant,$bad,1000),'cannot redirect to another fiscal line');
$bad=$allocation;$bad[1]['extra']=true;
$reject(fn()=>$policy->plan($quote,$grant,$bad,1000),'unknown fiscal line claim');
$bad=$quote;$bad['original_quote_hash']=str_repeat('0',64);
$reject(fn()=>$policy->plan($bad,$grant,$allocation,1000),'frozen quote fingerprint changed');
$bad=$quote;$bad['family_source']['invoices'][$u2]['target_coverage_cents']=1000;
$bad['original_quote_hash']=LateDiscountFamilyData::digest($bad['family_source']);
$reject(fn()=>$policy->plan($bad,$grant,$allocation,1000),'target line totals do not match');
$bad=$grant;$bad['candidate_reduction_cents']=2900;
$reject(fn()=>$policy->plan($quote,$bad,$allocation,1000),'approval total cannot change');
$bad=$grant;$bad['line_ref']='UC090.FAMILY.other';
$reject(fn()=>$policy->plan($quote,$bad,$allocation,1000),'cannot use grant for another family');
$bad=$grant;$bad['source_snapshot_hash']=str_repeat('c',64);
$reject(fn()=>$policy->plan($quote,$bad,$allocation,1000),'changed intake source rejected');

$payload=[
    'action'=>'preview','intake_request_id'=>$request,'approval_id'=>'UC090-APPROVAL-17',
    'id_insc'=>17,'uuid_payment'=>$pay,'allocation'=>$allocation,
    'unbilled_reduction_cents'=>1000,
];
$check(LateDiscountFamilyFiscalAllocationApplication::parse($payload)===$payload,
    'preview accepts exactly the explicit line split');
$bad=$payload;$bad['bank_owner_verified']=true;
$reject(fn()=>LateDiscountFamilyFiscalAllocationApplication::parse($bad),'client cannot attest bank ownership');
$bad=$payload;$bad['amount']='30.00';
$reject(fn()=>LateDiscountFamilyFiscalAllocationApplication::parse($bad),'browser cannot supply an extra price');
$bad=$payload;$bad['action']='capture';
$reject(fn()=>LateDiscountFamilyFiscalAllocationApplication::parse($bad),'no capture without preview hash');
$bad=$payload;$bad['action']='capture';$bad['expected_plan_fingerprint']=$ok['plan_fingerprint'];
$check(LateDiscountFamilyFiscalAllocationApplication::parse($bad)===$bad,'capture requires immutable preview hash');
$bad=$payload;$bad['action']='status';unset($bad['allocation'],$bad['unbilled_reduction_cents']);
$check(LateDiscountFamilyFiscalAllocationApplication::parse($bad)===$bad,'read-only recovery by original request');
$bad=$payload;$bad['action']='status';
$reject(fn()=>LateDiscountFamilyFiscalAllocationApplication::parse($bad),'status cannot carry a new allocation');

echo "$n PASS / 0 FAIL\n";
