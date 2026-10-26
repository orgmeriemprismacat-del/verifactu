<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Service/LateDiscountMultiPayerSettlementPreview.php';
require_once __DIR__ . '/../../src/Service/LateDiscountFrozenLotPreviewAdapter.php';

use Prisma\Sif\Service\LateDiscountFrozenLotPreviewAdapter;

$passes=0;
$ok=static function(bool $yes,string $name)use(&$passes):void{
    if(!$yes)throw new RuntimeException('UC090 lot bridge FAIL '.$name);
    ++$passes;
};
$reject=static function(callable $check,string $name)use($ok):void{
    try{$check();}catch(DomainException|InvalidArgumentException $e){$ok(true,$name);return;}
    throw new RuntimeException('UC090 lot bridge expected rejection '.$name);
};
$a='11111111-1111-4111-8111-111111111111';
$b='22222222-2222-4222-8222-222222222222';
$c='33333333-3333-4333-8333-333333333333';
$d='44444444-4444-4444-8444-444444444444';
$hash=str_repeat('b',64);
$coverage=[
    'status'=>'FROZEN_EVIDENCE_PREVIEW_ONLY',
    'source_fingerprint'=>$hash,
    'recorded_evidence_hash'=>$hash,
    'reconciliation_complete'=>false,'financial_effect_authorized'=>false,
    'fiscal_effect_authorized'=>false,
    'evidence'=>[
      'invoices'=>[$a=>['lines'=>[
         ['ID'=>'8','UUID_FACTURA'=>$a,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'42','TOTAL'=>'100.00'],
      ]]],
      'payments'=>[$b=>['UUID_PAYMENT'=>$b,'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','IMPORT'=>'100.00']],
      'fund_movements'=>[$c=>[
         'UUID_MOVEMENT'=>$c,'UUID_PAYMENT'=>$b,'UUID_FACTURA'=>$a,
         'ID_FACTURA_LINIA'=>'8','ID_INSC_DESTI'=>'42',
         'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','CURRENCY'=>'EUR',
         'IMPORT'=>'100.00','REVERSES_UUID_MOVEMENT'=>null,
      ]],
      'global_confirmed_charge_scopes'=>[$b=>[
         'has_attribution_gaps'=>false,'has_unreviewed_allocation_type'=>false,'reversal_count'=>'0',
      ]],
      'fund_provenance'=>[],'rectification_relations'=>[],'credit_balances'=>[],
    ],
];
$quotes=[['line_ref'=>'LEGACY-INSC-42','invoice_uuid'=>$a,'invoice_line_id'=>8,
  'id_insc'=>42,'net_before_cents'=>10000,'net_after_cents'=>8000]];
$payer=[$b=>['party_key'=>'COMPANY-1','origin'=>'PAY_CHECKOUT_DECLARED']];
$adapter=new LateDiscountFrozenLotPreviewAdapter();
$x=$adapter->inspect($coverage,$quotes,$payer,2000);
$ok($x['candidate_surplus_cents']===2000,'candidate 20 EUR');
$ok($x['remaining_debt_cents']===0,'no debt');
$ok($x['coverage_fingerprint']===$hash,'frozen SIF source bound');
$ok($x['reconciliation_complete']===false,'not reconciled');
$ok($x['payer_verified']===false,'payer is not bank verified');
$ok($x['financial_effect_authorized']===false,'no payout authorization');
$ok($x['fiscal_effect_authorized']===false,'no fiscal authorization');
$ok($x['payer_provenance_by_payment'][$b]==='PAY_CHECKOUT_DECLARED','declared provenance retained');
$m=$coverage;$m['evidence']['fund_movements'][$c]['IMPORT']='50.00';
$x=$adapter->inspect($m,$quotes,$payer,2000);
$ok($x['remaining_debt_cents']===3000 && $x['candidate_surplus_cents']===0,'partial amount debt 30');
$m=$coverage;$m['status']='SIF_COVERAGE_CHANGED_REVIEW';
$reject(fn()=>$adapter->inspect($m,$quotes,$payer,2000),'reject drifted snapshot');
$m=$coverage;$m['financial_effect_authorized']=true;
$reject(fn()=>$adapter->inspect($m,$quotes,$payer,2000),'reject premature financial authority');
$m=$coverage;$m['evidence']['global_confirmed_charge_scopes'][$b]['has_attribution_gaps']=true;
$reject(fn()=>$adapter->inspect($m,$quotes,$payer,2000),'reject incompletely attributed CHARGE');
$m=$coverage;$m['evidence']['fund_movements'][$c]['MOVEMENT_TYPE']='REFUND_EXIT';
$reject(fn()=>$adapter->inspect($m,$quotes,$payer,2000),'no refund lot treated as charge');
$m=$coverage;$m['evidence']['fund_movements'][$c]['REVERSES_UUID_MOVEMENT']=$d;
$reject(fn()=>$adapter->inspect($m,$quotes,$payer,2000),'reversal requires lineage review');
$m=$coverage;$m['evidence']['fund_provenance']=['17'=>['UUID_SOURCE_MOVEMENT'=>$c]];
$reject(fn()=>$adapter->inspect($m,$quotes,$payer,2000),'provenance consumption requires full reconciliation');
$m=$coverage;$m['evidence']['credit_balances'][$d]=['UUID_CREDIT'=>$d];
$reject(fn()=>$adapter->inspect($m,$quotes,$payer,2000),'related credit requires full reconciliation');
$m=$coverage;$m['evidence']['rectification_relations']['1']=['UUID_FACTURA_RECTIFICADA'=>$a];
$reject(fn()=>$adapter->inspect($m,$quotes,$payer,2000),'fiscal correction requires classification');
$m=$coverage;$m['evidence']['payments'][$b]['ESTAT']='PENDING';
$reject(fn()=>$adapter->inspect($m,$quotes,$payer,2000),'unconfirmed charge');
$m=$coverage;$m['evidence']['invoices'][$a]['lines'][0]['SOURCE_ID']='999';
$reject(fn()=>$adapter->inspect($m,$quotes,$payer,2000),'foreign invoice line rejected');
$m=$coverage;$m['evidence']['invoices'][$a]['lines'][]=['ID'=>'9','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'42'];
$reject(fn()=>$adapter->inspect($m,$quotes,$payer,2000),'unquoted enrollment invoice line');
$m=$coverage;$m['evidence']['fund_movements'][$c]['IMPORT']='100.001';
$reject(fn()=>$adapter->inspect($m,$quotes,$payer,2000),'third decimal denied');
$reject(fn()=>$adapter->inspect($coverage,$quotes,[],2000),'missing commercial payer provenance');
$reject(fn()=>$adapter->inspect($coverage,$quotes,[$b=>['party_key'=>'COMPANY-1','origin'=>'BROWSER_CLAIM']],2000),
  'browser identity cannot prove payment origin');
$reject(fn()=>$adapter->inspect($coverage,[$quotes[0],$quotes[0]],$payer,2000),'duplicate fiscal quote');
$reject(fn()=>$adapter->inspect($coverage,$quotes,$payer,1999),'approved reduction mismatch');
$m=$coverage;$m['evidence']['fund_movements'][$c]['UUID_PAYMENT']=$d;
$reject(fn()=>$adapter->inspect($m,$quotes,$payer,2000),'foreign CHARGE excluded');

echo "{$passes} PASS / 0 FAIL\n";
