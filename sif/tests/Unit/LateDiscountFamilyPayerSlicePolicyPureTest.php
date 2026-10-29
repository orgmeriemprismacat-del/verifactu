<?php

declare(strict_types=1);

require dirname(__DIR__,2).'/src/autoload.php';

use Prisma\Sif\Service\LateDiscountFamilyData;
use Prisma\Sif\Service\LateDiscountFamilyPayerSlicePolicy;

$a='verified-receipt-'.str_repeat('a',64);
$b='verified-receipt-'.str_repeat('b',64);
$source=str_repeat('c',64);
$case='UC090-CASE-12345';
$lotA=['uuid_movement'=>'11111111-1111-4111-8111-111111111111',
    'line_ref'=>'F1:101','payer_party_key'=>$a,'return_cents'=>1300];
$lotB=['uuid_movement'=>'22222222-2222-4222-8222-222222222222',
    'line_ref'=>'F1:101','payer_party_key'=>$b,'return_cents'=>700];
$sorted=[$lotA,$lotB];
$allocation=[
    'status'=>'FAMILY_OWNER_ALLOCATION_PRIVATE_REVIEW_REQUIRED',
    'case_id'=>$case,
    'source_fingerprint'=>$source,
    'allocation_fingerprint'=>LateDiscountFamilyData::digest(['source'=>$source,'lots'=>$sorted]),
    'total_candidate_surplus_cents'=>2000,
    'by_payer_candidate_cents'=>[$a=>1300,$b=>700],
    'selected_fund_lots'=>[$lotB,$lotA],
    'financial_effect_authorized'=>false,
    'payer_consent_verified'=>false,
    'owner_legal_review_confirmed'=>false,
];
$p=new LateDiscountFamilyPayerSlicePolicy();
$n=0;
$yes=static function(bool $v,string $label)use(&$n):void{
    if(!$v)throw new RuntimeException('UC090 per-payer split '.$label);
    ++$n;
};
$deny=static function(Closure $run,string $label)use($yes):void{
    try{$run();}catch(DomainException|InvalidArgumentException $e){
        $yes(true,$label);return;
    }
    throw new RuntimeException('Expected UC090 split rejection '.$label);
};
$r=$p->preview($allocation,$a);
$yes($r['candidate_cents']===1300,'first owner exact amount');
$yes(count($r['selected_fund_lots'])===1,'first owner sees exactly one fund lot');
$yes($r['selected_fund_lots'][0]['uuid_movement']===$lotA['uuid_movement'],'no foreign movement leaked');
$yes($r['financial_effect_authorized']===false,'no money authorization');
$yes($r['payer_consent_verified']===false,'no invented consent');
$yes($r['owner_legal_review_confirmed']===false,'staff review still needed');
$yes($r['receipt_owner_verified_at_capture']===true,'historic bank ownership only');
$yes($r['current_bank_owner_reverified']===false,'no live bank revalidation assumed');
$yes($r['payer_identity_authenticated']===false,'no authenticated customer without portal');
$yes($r['settlement_ready']===false,'cannot route candidate to UC028/029');
$yes(strlen($r['payer_slice_fingerprint'])===64,'per-payer fingerprint present');
$yes($r['status']==='FAMILY_PAYER_SCOPE_PRIVATE_REVIEW_REQUIRED','never executable');
$s=$p->preview($allocation,$b);
$yes($s['candidate_cents']===700,'second payer independent amount');
$yes($s['payer_slice_fingerprint']!==$r['payer_slice_fingerprint'],'different payer distinct hash');
$yes(!isset($s['selected_fund_lots'][1]),'only own lot for second payer');
$swapped=$allocation;$swapped['selected_fund_lots']=[$lotA,$lotB];
$yes($p->preview($swapped,$a)['payer_slice_fingerprint']===$r['payer_slice_fingerprint'],'stable reordered source');
$deny(fn()=>$p->preview($allocation,'verified-receipt-'.str_repeat('f',64)),'unknown owner denied');
$bad=$allocation;$bad['by_payer_candidate_cents'][$a]=1400;
$deny(fn()=>$p->preview($bad,$a),'stated owner amount mismatch');
$bad=$allocation;$bad['selected_fund_lots'][0]['return_cents']=701;
$deny(fn()=>$p->preview($bad,$a),'tampered movement amount');
$bad=$allocation;$bad['selected_fund_lots'][0]['payer_party_key']=$a;
$deny(fn()=>$p->preview($bad,$a),'unmatched selected movement owner');
$bad=$allocation;$bad['selected_fund_lots'][]=$lotA;
$deny(fn()=>$p->preview($bad,$a),'duplicate original fund');
$bad=$allocation;$bad['source_fingerprint']=str_repeat('d',64);
$deny(fn()=>$p->preview($bad,$a),'parent source changed');
$bad=$allocation;$bad['financial_effect_authorized']=true;
$deny(fn()=>$p->preview($bad,$a),'cannot infer money effect');
$bad=$allocation;$bad['payer_consent_verified']=true;
$deny(fn()=>$p->preview($bad,$a),'cannot infer consent');
$bad=$allocation;$bad['selected_fund_lots'][0]['return_cents']=700.0;
$deny(fn()=>$p->preview($bad,$a),'float amount denied');
$bad=$allocation;$bad['total_candidate_surplus_cents']=2001;
$deny(fn()=>$p->preview($bad,$a),'global sum cannot drift');
echo "$n PASS / 0 FAIL\n";
