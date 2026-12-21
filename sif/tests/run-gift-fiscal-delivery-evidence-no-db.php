<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\GiftCheckoutFiscalEvidence;
use Prisma\Sif\Service\GiftFiscalDeliveryEvidence;

$invoice = '00000000-0000-4000-8000-000000000001';
$payment = '00000000-0000-4000-8000-000000000002';
$operation = '00000000-0000-4000-8000-000000000003';
$intent = '00000000-0000-4000-8000-000000000004';
$entitlement = '00000000-0000-4000-8000-000000000005';
$billing = ['name'=>'Fiscal Example','nif'=>'TEST123','email'=>'fiscal@example.test',
    'address'=>'Test address 1','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES'];
$codeHash = hash('sha256','synthetic-gift');
$snapshot = [
    'gift'=>['ID'=>42,'CODI'=>'synthetic-gift','MAILC'=>'buyer@example.test','IMPORT'=>'100.00'],
    'operation'=>['uuid'=>$operation],
    'confirmed_billing'=>$billing,
    'declared_payer'=>['name'=>'Buyer Example','document'=>'TEST456','source'=>'PAY_CHECKOUT_DECLARED'],
    'confirmed_gift_scope'=>['gift_id'=>42,'amount'=>'100.00','code_sha256'=>$codeHash],
    'billing_confirmed_at'=>'2026-11-28T12:00:00Z',
];
$snapshot['fiscal_checkout_evidence'] = [
    'policy'=>GiftCheckoutFiscalEvidence::POLICY,
    'hmac_request_uuid'=>'00000000-0000-4000-8000-000000000006',
    'signed_path'=>'/api/redsys/gift-intent.php','body_sha256'=>str_repeat('a',64),
    'actor_sha256'=>str_repeat('b',64),'confirmation_sha256'=>GiftCheckoutFiscalEvidence::confirmationHash($snapshot),
];
$origin = [
    'UUID_FACTURA'=>$invoice,'UUID_PAYMENT'=>$payment,'UUID_OPERATION'=>$operation,
    'UUID_INTENT'=>$intent,'UUID_ENTITLEMENT'=>$entitlement,
    'SOURCE_TYPE'=>'REGAL','SOURCE_ID'=>'42','OPERATION_TYPE'=>'GIFT_PURCHASE','operation_status'=>'COMPLETED',
    'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','METODE'=>'REDSYS','DS_ORDER'=>'1234ABC','IMPORT'=>'100.00',
    'intent_order'=>'1234ABC','intent_source'=>'REGAL','intent_source_id'=>'42','IDPAG'=>null,
    'intent_status'=>'PENDING','entitlement_rule'=>['legacy_gift_id'=>42],'CODE_HASH'=>$codeHash,'NET_AMOUNT'=>'100.00',
    'EXPECTED_AMOUNT'=>'100.00','FACE_VALUE'=>'100.00','IMPORT_ASSIGNAT'=>'100.00',
    'operation_currency'=>'EUR','intent_currency'=>'EUR','entitlement_currency'=>'EUR',
];
$current = ['UUID_FACTURA'=>$invoice,'ESTAT_FACTURA'=>'ISSUED','BILLING_NOM_RAO'=>$billing['name'],
    'BILLING_NIF_CIF'=>$billing['nif'],'BILLING_EMAIL'=>$billing['email']];
$relation = ['SOURCE_TYPE'=>'REGAL','SOURCE_ID'=>'42'];
$frozen = ['invoice'=>['uuid_factura'=>$invoice,'invoice_status'=>'ISSUED'],
    'record'=>['record_type'=>'ALTA','hash'=>str_repeat('c',64)],
    'payload'=>['billing'=>$billing,'type'=>'F1','totals'=>['total'=>'100.00']]];

$tests = 0;
$check = static function(bool $ok, string $label) use (&$tests): void {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$tests;
    echo 'PASS: '.$label.PHP_EOL;
};
$run = static fn(array $o, array $s, array $c, array $r, array $f): array =>
    GiftFiscalDeliveryEvidence::assertBound($invoice,$o,$s,$c,$r,$f);
$proof = $run($origin,$snapshot,$current,$relation,$frozen);
$check($proof['delivery_scope']==='SEPARATE_REQUIRED','different recipients');
$check($proof['send_allowed']===false,'provenance never authorizes SMTP');
$check($proof['ds_order']==='1234ABC' && $proof['gift_id']==='42','resguard order and gift identity bound');
$check(!str_contains(json_encode($proof),'@') && !str_contains(json_encode($proof),'synthetic-gift'),'no raw address or gift code');
$same = $snapshot;
$same['gift']['MAILC'] = 'Fiscal@Example.test';
$check($run($origin,$same,$current,$relation,$frozen)['delivery_scope']==='BUYER_SCOPE','same normalized mailbox');
$reordered = $frozen;
$reordered['payload']['billing'] = array_reverse($billing,true);
$check($run($origin,$snapshot,$current,$relation,$reordered)===$proof,'billing object order irrelevant');

$cases = [
    'wrong charge'=>['origin','ESTAT','PENDING'],
    'transfer cannot use automatic PAY fiscal authorization'=>['origin','METODE','TRANSFERENCIA'],
    'missing bank method'=>['origin','METODE',null],
    'wrong allocation'=>['origin','IMPORT_ASSIGNAT','90.00'],
    'wrong order'=>['origin','intent_order','1234DEF'],
    'wrong currency'=>['origin','intent_currency','USD'],
    'queue state confused with intent state'=>['origin','intent_status','PROCESSED'],
    'unknown intent'=>['origin','intent_status','UNKNOWN'],
    'malformed charge'=>['origin','IMPORT','bad'],
    'review intent'=>['origin','intent_status','REVIEW'],
    'cancelled intent'=>['origin','intent_status','CANCELLED'],
    'wrong entitlement rule'=>['origin','entitlement_rule',['legacy_gift_id'=>43]],
    'missing entitlement rule'=>['origin','entitlement_rule',null],
    'wrong relation'=>['relation','SOURCE_ID','43'],
    'wrong operation'=>['origin','UUID_OPERATION',$payment],
    'wrong code hash'=>['origin','CODE_HASH',str_repeat('d',64)],
    'missing HMAC evidence'=>['snapshot','fiscal_checkout_evidence',null],
    'altered current recipient'=>['current','BILLING_EMAIL','other@example.test'],
    'altered current NIF'=>['current','BILLING_NIF_CIF','OTHER'],
];
foreach ($cases as $label=>[$part,$key,$value]) {
    $fixture = compact('origin','snapshot','current','relation','frozen');
    $fixture[$part][$key] = $value;
    $failed = false;
    try {
        $run($fixture['origin'],$fixture['snapshot'],$fixture['current'],$fixture['relation'],$fixture['frozen']);
    } catch (\Prisma\Sif\Exception\SifException) { $failed = true; }
    $check($failed,$label);
}
$altered = $snapshot;
$altered['confirmed_billing']['address'] = 'Changed address';
$failed=false;
try { $run($origin,$altered,$current,$relation,$frozen); }
catch (\Prisma\Sif\Exception\SifException) { $failed=true; }
$check($failed,'tampered confirmation fingerprint');
$altered = $frozen;
$altered['payload']['billing']['address'] = 'Changed address';
$failed=false;
try { $run($origin,$snapshot,$current,$relation,$altered); }
catch (\Prisma\Sif\Exception\SifException) { $failed=true; }
$check($failed,'ALTA billing differs');
$allocation = ['UUID_FACTURA'=>$invoice,'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','IMPORT_ASSIGNAT'=>'100.00'];
$check(GiftFiscalDeliveryEvidence::assertAllocations([$allocation],$invoice,10000)===10000,'exact complete ledger');
$split = [array_replace($allocation,['IMPORT_ASSIGNAT'=>'30.00']),array_replace($allocation,['IMPORT_ASSIGNAT'=>'70.00'])];
$check(GiftFiscalDeliveryEvidence::assertAllocations($split,$invoice,10000)===10000,'split lines on same invoice');
foreach ([
    'no allocations'=>[],
    'foreign extra allocation'=>[$allocation,array_replace($allocation,['UUID_FACTURA'=>$payment,'IMPORT_ASSIGNAT'=>'1.00'])],
    'excess same invoice'=>[$allocation,$allocation],
    'different allocation type'=>[array_replace($allocation,['TIPUS_ASSIGNACIO'=>'CREDIT'])],
    'short allocation'=>[array_replace($allocation,['IMPORT_ASSIGNAT'=>'99.99'])],
    'float allocation'=>[array_replace($allocation,['IMPORT_ASSIGNAT'=>100.0])],
    'malformed allocation'=>[array_replace($allocation,['IMPORT_ASSIGNAT'=>'bad'])],
    'negative allocation'=>[array_replace($allocation,['IMPORT_ASSIGNAT'=>'-100.00'])],
] as $label=>$rows) {
    $failed=false;
    try { GiftFiscalDeliveryEvidence::assertAllocations($rows,$invoice,10000); }
    catch (\Prisma\Sif\Exception\SifException) { $failed=true; }
    $check($failed,$label);
}
$settlement=['status'=>'CONFIRMED','queue_status'=>'PROCESSED','uuid_factura'=>$invoice,'uuid_payment'=>$payment,'ds_order'=>'1234ABC'];
GiftFiscalDeliveryEvidence::assertSettlement($settlement,$invoice,$payment,'1234ABC');
$check(true,'confirmed status bound to invoice payment and order');
foreach ([
    'unconfirmed settlement'=>['status'=>'PROCESSING'],
    'queue not processed'=>['queue_status'=>'RETRY'],
    'settlement wrong invoice'=>['uuid_factura'=>$payment],
    'settlement wrong payment'=>['uuid_payment'=>$invoice],
    'settlement wrong order'=>['ds_order'=>'1234DEF'],
    'missing settlement'=>['status'=>null],
] as $label=>$change) {
    $failed=false;
    try { GiftFiscalDeliveryEvidence::assertSettlement(array_replace($settlement,$change),$invoice,$payment,'1234ABC'); }
    catch (\Prisma\Sif\Exception\SifException) { $failed=true; }
    $check($failed,$label);
}

// The automatic fiscal policy has a stricter journal requirement than the
// historical read-only Redsys payment status.
$receipt = ['evidence_hash'=>str_repeat('a',64),'notification_hash'=>str_repeat('a',64),
    'evidence_amount'=>'100.00','notification_amount'=>'100.00',
    'evidence_response'=>'0000','notification_response'=>'0000',
    'evidence_status'=>'CAPTURED','notification_status'=>'VALIDATED','SIGNATURE_VALID'=>1];
GiftFiscalDeliveryEvidence::assertSignedReceipt($receipt,10000);
$check(true,'positive signed callback and validated notification match');
foreach ([
    'missing signed custody'=>[],
    'journal review'=>array_replace($receipt,['evidence_status'=>'REVIEW_REQUIRED']),
    'notification review'=>array_replace($receipt,['notification_status'=>'REVIEW']),
    'unsigned notification'=>array_replace($receipt,['SIGNATURE_VALID'=>0]),
    'invalid journal hash'=>array_replace($receipt,['evidence_hash'=>'bad']),
    'different notification hash'=>array_replace($receipt,['notification_hash'=>str_repeat('b',64)]),
    'bank denial'=>array_replace($receipt,['evidence_response'=>'0190','notification_response'=>'0190']),
    'different response'=>array_replace($receipt,['notification_response'=>'0001']),
    'wrong journal amount'=>array_replace($receipt,['evidence_amount'=>'99.99']),
    'wrong notification amount'=>array_replace($receipt,['notification_amount'=>'99.99']),
    'missing response'=>array_replace($receipt,['evidence_response'=>null]),
] as $label=>$candidate) {
    $failed=false;
    try { GiftFiscalDeliveryEvidence::assertSignedReceipt($candidate,10000); }
    catch (\Prisma\Sif\Exception\SifException) { $failed=true; }
    $check($failed,$label);
}

// #2137/#2138: both checkout routes converge on the signed fiscal snapshot.
// These fixtures verify post-settlement binding, not session/OTP ownership,
// HMAC journal authentication, or permission to send mail.
$typedFixture = static function(array $recipient, array $payer) use ($snapshot,$current,$frozen): array {
    $s = $snapshot;
    $s['confirmed_billing'] = $recipient;
    $s['declared_payer'] = $payer;
    $s['fiscal_checkout_evidence']['confirmation_sha256'] = GiftCheckoutFiscalEvidence::confirmationHash($s);
    $c = array_replace($current, ['BILLING_NOM_RAO'=>$recipient['name'],
        'BILLING_NIF_CIF'=>$recipient['nif'], 'BILLING_EMAIL'=>$recipient['email']]);
    $f = $frozen;
    $f['payload']['billing'] = $recipient;
    return [$s,$c,$f];
};
$buyerBilling = array_replace($billing, ['name'=>'Buyer Example','nif'=>'12345678Z',
    'email'=>'buyer@example.test','id_type'=>'NIF','id_country'=>'ES']);
$buyerPayer = ['name'=>'Buyer Example','document'=>'12345678Z','source'=>'PAY_CHECKOUT_DECLARED'];
[$fresh,$freshCurrent,$freshFrozen] = $typedFixture($buyerBilling,$buyerPayer);
$freshProof = $run($origin,$fresh,$freshCurrent,$relation,$freshFrozen);
$check($freshProof['delivery_scope']==='BUYER_SCOPE' && $freshProof['send_allowed']===false,
    'fresh buyer typed billing: buyer scope is not delivery authorization');
$recoveredBilling = array_replace($billing, ['name'=>'Fiscal Example','nif'=>'87654321X',
    'id_type'=>'NIF','id_country'=>'ES']);
[$recovered,$recoveredCurrent,$recoveredFrozen] = $typedFixture($recoveredBilling,$buyerPayer);
$recoveredProof = $run($origin,$recovered,$recoveredCurrent,$relation,$recoveredFrozen);
$check($recoveredProof['delivery_scope']==='SEPARATE_REQUIRED' && $recoveredProof['send_allowed']===false,
    'recovered manual recipient differs from declared payer and buyer');
$check($recoveredProof['confirmation_sha256']!==$freshProof['confirmation_sha256'],
    'different fiscal recipient changes immutable confirmation fingerprint');
[$sameContact,$sameCurrent,$sameFrozen] = $typedFixture($buyerBilling,
    ['name'=>'Other Payer','document'=>'AB/12','source'=>'PAY_CHECKOUT_DECLARED']);
$check($run($origin,$sameContact,$sameCurrent,$relation,$sameFrozen)['delivery_scope']==='BUYER_SCOPE',
    'declared payer is not fiscal mailbox or bank cardholder evidence');
$check($run($origin,$recovered,$recoveredCurrent,$relation,$recoveredFrozen)===$recoveredProof,
    'replay uses committed confirmation independent of browser session');
foreach (['id_type'=>'06','id_country'=>'FR','nif'=>'87654321-X','email'=>'buyer@example.test'] as $field=>$value) {
    $changed = $recovered;
    $changed['confirmed_billing'][$field] = $value;
    $failed = false;
    try { $run($origin,$changed,$recoveredCurrent,$relation,$recoveredFrozen); }
    catch (\Prisma\Sif\Exception\SifException) { $failed=true; }
    $check($failed,'post-confirmation mutation rejected: '.$field);
}
foreach (['id_type','id_country'] as $field) {
    $changed = $recoveredFrozen;
    unset($changed['payload']['billing'][$field]);
    $failed = false;
    try { $run($origin,$recovered,$recoveredCurrent,$relation,$changed); }
    catch (\Prisma\Sif\Exception\SifException) { $failed=true; }
    $check($failed,'ALTA cannot drop confirmed fiscal classification: '.$field);
}
$changed = $recovered;
$changed['declared_payer']['document']='AB/12';
$failed=false;
try { $run($origin,$changed,$recoveredCurrent,$relation,$recoveredFrozen); }
catch (\Prisma\Sif\Exception\SifException) { $failed=true; }
$check($failed,'post-confirmation payer mutation rejected independently of billing');

echo $tests.' checks passed'.PHP_EOL;
