<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/Service/LateDiscountPostpaymentGroupEvidenceService.php';

use Prisma\Sif\Service\LateDiscountPostpaymentGroupEvidenceService as Binder;

$anchor='aaaaaaaa-1111-4222-8333-123456789012';
$other='bbbbbbbb-1111-4222-8333-123456789012';
$postpay=[
    'status'=>'POSTPAY_COMMERCIAL_APPROVAL_FISCAL_AND_PAYER_REVIEW',
    'id_insc'=>99, 'idpag'=>441, 'uuid_payment'=>$anchor,
    'snapshot_fingerprint'=>str_repeat('a',64),
    'financial_effect_authorized'=>false, 'fiscal_effect_authorized'=>false,
    'payer_party_key'=>null,'available_surplus_cents'=>null,
    'reconciliation_complete'=>false,
];
$ledger=[
    'status'=>'REVIEW_REQUIRED','id_insc'=>99,'invoice_count'=>1,'payment_count'=>1,
    'original_charge_payment_uuids'=>[$anchor], 'registered_refund_payment_uuids'=>[],
    'compensation_payment_uuids'=>[], 'unmatched_fund_payment_uuids'=>[],
    'has_unconfirmed_payment_sources'=>false,'has_unclassified_payment_sources'=>false,
    'has_ambiguous_relation'=>false,'has_shared_invoice'=>false,'has_multi_charge_scope'=>false,
    'snapshot_fingerprint'=>str_repeat('b',64),
    'reconciliation_complete'=>false,'financial_effect_authorized'=>false,
    'payer_party_key'=>null,'available_surplus_cents'=>null,
];
$n=0;
$ok=static function(bool $yes,string $reason)use(&$n):void{
    if(!$yes) throw new RuntimeException('FAIL '.$reason);
    ++$n;
};
$reject=static function(array $p,array $l,string $reason)use($ok):void{
    try{Binder::bindLedgerCoverage($p,$l);}
    catch(DomainException|InvalidArgumentException){$ok(true,$reason);return;}
    $ok(false,$reason);
};
$a=Binder::bindLedgerCoverage($postpay,$ledger);
$ok($a['status']==='POSTPAY_PAYER_FISCAL_SETTLEMENT_REVIEW','one charge still blocked for payer/fiscal review');
$ok($a['approved_charge_present_in_invoice_coverage']===true,'approved CHARGE must exist among invoice allocations');
$ok($a['requires_full_multi_payment_reconciliation']===false,'no extra receipt known in simple case');
$ok($a['payment_count']===1 && $a['invoice_count']===1,'counts retained');
$ok($a['original_charge_payment_uuids']===[$anchor],'original payment retained');
$ok($a['available_surplus_cents']===null && $a['payer_party_key']===null,'no payee or surplus inferred');
$ok($a['financial_effect_authorized']===false && $a['fiscal_effect_authorized']===false,'no economic or fiscal action');
$ok($a['reconciliation_complete']===false && $a['bank_payer_verified']===false,'no false completeness');
$ok(strlen($a['snapshot_fingerprint'])===64,'WEB-SIF-approval+ledger SHA-256');
$ok(Binder::bindLedgerCoverage($postpay,$ledger)['snapshot_fingerprint']===$a['snapshot_fingerprint'],'stable composite hash');
$l=$ledger;$l['original_charge_payment_uuids'][]=$other;$l['has_multi_charge_scope']=true;$l['payment_count']=2;
$b=Binder::bindLedgerCoverage($postpay,$l);
$ok($b['status']==='POSTPAY_MULTI_CHARGE_SCOPE_REVIEW','second fractional CHARGE detected');
$ok($b['requires_full_multi_payment_reconciliation']===true,'full N:M receipt coverage required');
$ok($b['available_surplus_cents']===null,'two charges do not create a refund');
$l=$ledger;$l['registered_refund_payment_uuids']=[$other];$l['payment_count']=2;
$ok(Binder::bindLedgerCoverage($postpay,$l)['status']==='POSTPAY_REFUND_CREDIT_HISTORY_REVIEW','REFUND counted separately');
$l=$ledger;$l['compensation_payment_uuids']=[$other];$l['payment_count']=2;
$ok(Binder::bindLedgerCoverage($postpay,$l)['status']==='POSTPAY_REFUND_CREDIT_HISTORY_REVIEW','compensation counted separately');
$l=$ledger;$l['unmatched_fund_payment_uuids']=[$other];
$ok(Binder::bindLedgerCoverage($postpay,$l)['status']==='POSTPAY_FUND_SOURCE_REVIEW','unmatched funds require investigation');
$l=$ledger;$l['has_unconfirmed_payment_sources']=true;
$ok(Binder::bindLedgerCoverage($postpay,$l)['status']==='POSTPAY_FUND_SOURCE_REVIEW','pending source requires investigation');
$l=$ledger;$l['has_shared_invoice']=true;
$ok(Binder::bindLedgerCoverage($postpay,$l)['status']==='POSTPAY_FUND_SOURCE_REVIEW','shared fiscal invoice requires investigation');
$l=$ledger;$l['has_ambiguous_relation']=true;
$ok(Binder::bindLedgerCoverage($postpay,$l)['status']==='POSTPAY_FUND_SOURCE_REVIEW','ambiguous fiscal relation requires investigation');
$l=$ledger;$l['original_charge_payment_uuids']=[$other];
$c=Binder::bindLedgerCoverage($postpay,$l);
$ok($c['status']==='POSTPAY_INVOICE_COVERAGE_REVIEW'&&!$c['approved_charge_present_in_invoice_coverage'],'wrong original charge cannot be accepted');
$l=$ledger;$l['invoice_count']=0;
$ok(Binder::bindLedgerCoverage($postpay,$l)['status']==='POSTPAY_INVOICE_COVERAGE_REVIEW','no invoice not sufficient');
$l=$ledger;$l['payment_count']=2;$l['has_unclassified_payment_sources']=true;
$ok(Binder::bindLedgerCoverage($postpay,$l)['status']==='POSTPAY_FUND_SOURCE_REVIEW','unknown payment kind requires review');
$l=$ledger;$l['payment_count']=2;
$reject($postpay,$l,'unclassified payment missing marker rejected');
$l=$ledger;$l['payment_count']=0;
$reject($postpay,$l,'payment count less than unique sources rejected');
$l=$ledger;$l['original_charge_payment_uuids'][]=$anchor;$l['has_multi_charge_scope']=true;$l['payment_count']=2;
$reject($postpay,$l,'duplicate charge UUID rejected');
$l=$ledger;$l['registered_refund_payment_uuids']=[$anchor];$l['payment_count']=2;
$reject($postpay,$l,'charge and refund cannot share payment UUID');
$l=$ledger;$l['has_multi_charge_scope']=true;
$reject($postpay,$l,'false multi-charge flag rejected');
$l=$ledger;$l['unmatched_fund_payment_uuids']=['bad-uuid'];
$reject($postpay,$l,'foreign malformed fund source rejected');
$l=$ledger;$l['unmatched_fund_payment_uuids']=[$other,$other];
$reject($postpay,$l,'duplicate unmatched fund UUID rejected');
$l=$ledger;$l['snapshot_fingerprint']='INVALID';
$reject($postpay,$l,'bad ledger fingerprint rejected');
$l=$ledger;$l['reconciliation_complete']=true;
$reject($postpay,$l,'fake reconciled ledger rejected');
$l=$ledger;$l['financial_effect_authorized']=true;
$reject($postpay,$l,'fake financial permission rejected');
$l=$ledger;$l['payer_party_key']='PAYER-ABC';
$reject($postpay,$l,'fake bank payer rejected');
$l=$ledger;$l['available_surplus_cents']=2000;
$reject($postpay,$l,'fake liquidable surplus rejected');
$l=$ledger;$l['id_insc']=100;
$reject($postpay,$l,'different enrollment rejected');
$p=$postpay;$p['financial_effect_authorized']=true;
$reject($p,$ledger,'prior fake fund permission rejected');
$p=$postpay;$p['status']='READY_TO_SETTLE';
$reject($p,$ledger,'wrong postpayment approval state rejected');
$p=$postpay;$p['snapshot_fingerprint']='INVALID';
$reject($p,$ledger,'invalid postpay snapshot fingerprint rejected');
echo "UC090 postpayment all-invoice payment coverage: {$n} PASS / 0 FAIL\n";
