<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Service/SharedDeclaredPayerIdentityPolicy.php';
require dirname(__DIR__) . '/src/Service/SharedReceiptCheckoutPayerResolver.php';
require dirname(__DIR__) . '/src/Service/PackReturnFiscalProjectionPolicy.php';
require dirname(__DIR__) . '/src/Service/PackReturnReceiptStatusPolicy.php';

use Prisma\Sif\Service\PackReturnReceiptStatusPolicy as Policy;

$A = '00000000-0000-4000-8000-000000000001';
$B = '00000000-0000-4000-8000-000000000002';
$C = '00000000-0000-4000-8000-000000000003';
$D = '00000000-0000-4000-8000-000000000004';
$E = '00000000-0000-4000-8000-000000000005'; // Immutable operation
$F = '00000000-0000-4000-8000-000000000006'; // Fund movement #1
$G = '00000000-0000-4000-8000-000000000007'; // Fund movement #2
$order = '123456789012';
$intent = ['IDPAG' => 950, 'SOURCE_ID' => '17', 'SOURCE_TYPE' => 'PACK',
    'DS_ORDER' => $order, 'UUID_INTENT' => $D,
    'EXPECTED_AMOUNT' => '80.00', 'CURRENCY' => 'EUR', 'TERMINAL' => '1', 'STATUS' => 'PENDING',
    'SNAPSHOT_JSON'=>json_encode(['pack'=>['ID_PACK'=>17], 'operation'=>['uuid'=>$E], 'items'=>[
        ['inscription'=>['ID'=>701,'IDPAG'=>950]],
        ['inscription'=>['ID'=>702,'IDPAG'=>950]],
    ]], JSON_THROW_ON_ERROR)];
$notification = ['ID' => 11, 'DS_ORDER' => $order,
    'STATUS' => 'VALIDATED', 'SIGNATURE_VALID' => 1, 'IDPAG' => 950,
    'IMPORT' => '80.00', 'CURRENCY_CODE' => '978', 'RESPONSE_CODE' => '0000', 'TERMINAL' => '1'];
$job = [
    'UUID_INTENT' => $D, 'NOTIFICATION_ID' => 11,
    'STATUS' => 'PROCESSED', 'UUID_PAYMENT' => $A, 'UUID_FACTURA' => $B,
    'RESULT_JSON' => json_encode(['ok' => true, 'uuid_payment' => $A, 'uuid_factura' => $B]),
];
$charge = [['UUID_PAYMENT' => $A, 'DS_ORDER' => $order, 'IDPAG' => 950,
    'IMPORT' => '80.00', 'TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED',
    'METODE'=>'REDSYS', 'SOURCE_CHANNEL'=>'REDSYS', 'PROVIDER_REF'=>$order]];
$allocation = [
    ['TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','UUID_FACTURA' => $B, 'IMPORT_ASSIGNAT' => '30.00', 'ESTAT_FACTURA'=>'ISSUED','FISCAL_RECIPIENT_NIF'=>'12345678Z', 'FISCAL_NUM_VISIBLE'=>'F1/1'],
    ['TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','UUID_FACTURA' => $C, 'IMPORT_ASSIGNAT' => '50.00', 'ESTAT_FACTURA'=>'ISSUED','FISCAL_RECIPIENT_NIF'=>'12345678Z', 'FISCAL_NUM_VISIBLE'=>'F1/2'],
];
$funds = [
    ['UUID_FACTURA'=>$B,'IMPORT'=>'30.00','CURRENCY'=>'EUR','ID_INSC_DESTI'=>701,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'701',
        'UUID_MOVEMENT'=>$F,'UUID_OPERATION'=>$E,'CORRELATION_ID'=>'REDSYS|'.$order,'ID_FACTURA_LINIA'=>101,
        'OWNER_MOVEMENT'=>$F,'OWNER_PAYMENT'=>$A,'FUND_OWNER_SOURCE_TYPE'=>'PACK',
            'OWNER_PAYER_TYPE'=>'PERSON','OWNER_PAYER_REF'=>'NIF:12345678Z',
            'OWNER_FUND_TYPE'=>'PERSON','OWNER_FUND_REF'=>'NIF:12345678Z',
            'OWNER_BASIS'=>'DIRECT','OWNER_EVIDENCE_REF'=>null],
    ['UUID_FACTURA'=>$C,'IMPORT'=>'50.00','CURRENCY'=>'EUR','ID_INSC_DESTI'=>702,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'702',
        'UUID_MOVEMENT'=>$G,'UUID_OPERATION'=>$E,'CORRELATION_ID'=>'REDSYS|'.$order,'ID_FACTURA_LINIA'=>102,
        'OWNER_MOVEMENT'=>$G,'OWNER_PAYMENT'=>$A,'FUND_OWNER_SOURCE_TYPE'=>'PACK',
            'OWNER_PAYER_TYPE'=>'PERSON','OWNER_PAYER_REF'=>'NIF:12345678Z',
            'OWNER_FUND_TYPE'=>'PERSON','OWNER_FUND_REF'=>'NIF:12345678Z',
            'OWNER_BASIS'=>'DIRECT','OWNER_EVIDENCE_REF'=>null],
];
$count = 0;
function checkStatus(string $expected, array $intent, ?array $notification, ?array $job,
    array $charges = [], array $allocations = [], ?array $fundRows = null): void
{
    global $count, $funds;
    $got = Policy::classify($intent, $notification, $job, $charges, $allocations, $fundRows ?? $funds);
    if ($got['status'] !== $expected) {
        throw new RuntimeException("Expected {$expected} got {$got['status']} for case " . ($count + 1));
    }
    if ($expected !== 'CONFIRMED' && ($got['uuid_payment'] !== null || $got['invoice_count'] !== 0)) {
        throw new RuntimeException('Unverified fiscal identifiers leaked');
    }
    ++$count;
}
checkStatus('CONFIRMED', $intent, $notification, $job, $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, $job, $charge, [
    $allocation[0], array_replace($allocation[1], ['FISCAL_RECIPIENT_NIF'=>'B12345678'])
]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, [
    array_diff_key($allocation[0], ['FISCAL_RECIPIENT_NIF'=>true]), $allocation[1]
]);

$yes = Policy::classify($intent, $notification, $job, $charge, $allocation, $funds);
if ($yes['invoice_count'] !== 2 || $yes['uuid_payment'] !== $A) throw new RuntimeException('Multi invoice coverage');
++$count;
checkStatus('CONFIRMED', $intent, $notification, $job, $charge, [
    ['TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','UUID_FACTURA'=>$B,'IMPORT_ASSIGNAT'=>'80.00','ESTAT_FACTURA'=>'ISSUED','FISCAL_RECIPIENT_NIF'=>'12345678Z']],
    [array_replace($funds[0], ['IMPORT'=>'80.00'])]);
checkStatus('PENDING', $intent, null, null);
checkStatus('PENDING', array_replace($intent, ['EXPIRES_AT' => null]), null, null);
checkStatus('PENDING', array_replace($intent, ['EXPIRES_AT' => '']), null, null);
checkStatus('PENDING', array_replace($intent, ['EXPIRES_AT' => '2100-01-01 00:00:00']), null, null);
checkStatus('REVIEW', array_replace($intent, ['STATUS' => 'PROCESSING']), null, null);
checkStatus('REVIEW', array_replace($intent, ['STATUS' => 'PROCESSED']), null, null);
checkStatus('REVIEW', array_replace($intent, ['EXPIRES_AT' => '2100-02-31 12:00:00']), null, null);
checkStatus('REVIEW', array_replace($intent, ['EXPIRES_AT' => '2100-02-29 12:00:00']), null, null);
checkStatus('REVIEW', array_replace($intent, ['EXPIRES_AT' => '2100-01-01']), null, null);
checkStatus('REVIEW', array_replace($intent, ['EXPIRES_AT' => 21000101]), null, null);
checkStatus('REVIEW', array_replace($intent, ['EXPIRES_AT' => '2000-01-01 00:00:00']), null, null);
checkStatus('PROCESSING', $intent, $notification, null);
foreach (['QUEUED', 'RETRY', 'PROCESSING'] as $state) {
    checkStatus('PROCESSING', $intent, $notification, array_replace($job, ['STATUS' => $state]));
}
checkStatus('REVIEW', $intent, $notification, array_replace($job, ['STATUS' => 'INCIDENT']));
checkStatus('REVIEW', array_replace($intent, ['STATUS' => 'REVIEW']), $notification, $job, $charge, $allocation);
checkStatus('REVIEW', array_replace($intent, ['STATUS' => 'CANCELLED']), $notification, $job, $charge, $allocation);
checkStatus('CANCELLED', array_replace($intent, ['STATUS' => 'CANCELLED']), null, null);
checkStatus('REJECTED', $intent, array_replace($notification, ['STATUS' => 'ERROR', 'RESPONSE_CODE' => '0180']), null);
checkStatus('REVIEW', $intent, array_replace($notification, ['STATUS' => 'ERROR']), null);
checkStatus('REVIEW', $intent, array_replace($notification, ['STATUS' => 'ERROR', 'RESPONSE_CODE' => '0180']), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, array_replace($notification, ['STATUS' => 'ERROR', 'RESPONSE_CODE' => '0180', 'SIGNATURE_VALID' => 0]), null);
checkStatus('REVIEW', $intent, array_replace($notification, ['STATUS' => 'ERROR', 'RESPONSE_CODE' => '0180', 'CURRENCY_CODE' => 'EUR']), null);
checkStatus('REVIEW', $intent, array_replace($notification, ['STATUS' => 'ERROR']), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, array_replace($notification, ['STATUS' => 'REVIEW']), null);
checkStatus('REVIEW', $intent, array_replace($notification, ['SIGNATURE_VALID' => 0]), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, array_replace($notification, ['IDPAG' => 951]), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, array_replace($notification, ['IMPORT' => '79.99']), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, array_replace($notification, ['CURRENCY_CODE' => 'USD']), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, array_replace($notification, ['TERMINAL' => '2']), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, $job, [$charge[0], $charge[0]], $allocation);
checkStatus('REVIEW', $intent, $notification, $job, $charge, []);
// A fiscal reference with matching totals is not proof of INVOICE_PAYMENT.
checkStatus('REVIEW', $intent, $notification, $job, $charge, [array_replace($allocation[0], ['TIPUS_ASSIGNACIO'=>'CREDIT_BALANCE']), $allocation[1]]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, [array_diff_key($allocation[0], ['TIPUS_ASSIGNACIO'=>true]), $allocation[1]]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, [
    ['TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','UUID_FACTURA'=>$B,'IMPORT_ASSIGNAT'=>'79.99','ESTAT_FACTURA'=>'ISSUED','FISCAL_RECIPIENT_NIF'=>'12345678Z']]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, [
    ['TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','UUID_FACTURA'=>$B,'IMPORT_ASSIGNAT'=>'80.01','ESTAT_FACTURA'=>'ISSUED','FISCAL_RECIPIENT_NIF'=>'12345678Z']]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, [
    ['TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','UUID_FACTURA'=>$B,'IMPORT_ASSIGNAT'=>'80.001','ESTAT_FACTURA'=>'ISSUED','FISCAL_RECIPIENT_NIF'=>'12345678Z']]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, [
    ['TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','UUID_FACTURA'=>$B,'IMPORT_ASSIGNAT'=>'80.00','ESTAT_FACTURA'=>'RECTIFIED']]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, [
    ['TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','UUID_FACTURA'=>$B,'IMPORT_ASSIGNAT'=>'80.00','ESTAT_FACTURA'=>null]]);
checkStatus('REVIEW', $intent, $notification, array_replace($job,['UUID_PAYMENT'=>$C]), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, array_replace($job,['UUID_FACTURA'=>$A]), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, array_replace($job,['UUID_PAYMENT'=>'bad']), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, array_replace($job,['STATUS'=>'WTF']), $charge, $allocation);
checkStatus('REVIEW', array_replace($intent, ['SOURCE_TYPE'=>'CURS']), $notification, $job, $charge, $allocation);
checkStatus('REVIEW', array_replace($intent, ['CURRENCY'=>'USD']), $notification, $job, $charge, $allocation);
checkStatus('REVIEW', array_replace($intent, ['EXPECTED_AMOUNT'=>'80.001']), $notification, $job, $charge, $allocation);
checkStatus('REVIEW', array_replace($intent, ['EXPIRES_AT'=>'2001-01-01 00:00:00']), null, null);
checkStatus('REVIEW', array_replace($intent, ['SOURCE_ID'=>'not-a-pack']), $notification, $job, $charge, $allocation);
checkStatus('REVIEW', array_replace($intent, ['IDPAG'=>0]), $notification, $job, $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation, []);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation, [$funds[0]]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation, [array_replace($funds[0], ['IMPORT'=>'30.01']), $funds[1]]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation, [array_replace($funds[0], ['SOURCE_ID'=>'999']), $funds[1]]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation, [array_replace($funds[0], ['CURRENCY'=>'USD']), $funds[1]]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation, [array_replace($funds[0], ['UUID_FACTURA'=>$A]), $funds[1]]);
checkStatus('CONFIRMED', $intent, $notification, $job, $charge, $allocation, [$funds[1], $funds[0]]);
checkStatus('REVIEW', $intent, array_replace($notification, ['CURRENCY_CODE' => 'EUR']), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, array_replace($notification, ['DS_ORDER' => '123456789013']), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, array_replace($notification, ['ID' => 12]), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, array_replace($notification, ['RESPONSE_CODE' => '0100']), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, array_replace($notification, ['RESPONSE_CODE' => 'BAD']), $job, $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, array_replace($job, ['UUID_INTENT' => $A]), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, array_replace($job, ['NOTIFICATION_ID' => 12]), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, array_replace($job, ['RESULT_JSON' => '{"ok":false}']), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, array_replace($job, ['RESULT_JSON' => 'invalid']), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, array_replace($job, ['RESULT_JSON' => json_encode(['ok'=>true,'uuid_payment'=>$C,'uuid_factura'=>$B])]), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, array_replace($job, ['RESULT_JSON' => json_encode(['ok'=>true,'uuid_payment'=>$A,'uuid_factura'=>$C])]), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, $job, [array_replace($charge[0], ['DS_ORDER' => '123456789013'])], $allocation);
checkStatus('REVIEW', $intent, $notification, $job, [array_replace($charge[0], ['IDPAG' => 951])], $allocation);
checkStatus('REVIEW', $intent, $notification, $job, [array_replace($charge[0], ['TIPUS_MOVIMENT' => 'REFUND'])], $allocation);
checkStatus('REVIEW', array_replace($intent, ['UUID_INTENT' => $A]), $notification, $job, $charge, $allocation);
checkStatus('REVIEW', array_replace($intent, ['DS_ORDER' => 'A']), $notification, $job, $charge, $allocation);
checkStatus('CONFIRMED', $intent, array_replace($notification, ['RESPONSE_CODE' => '0099']), $job, $charge, $allocation);
// Ledger evidence must not be hidden by a signed ERROR or a pending callback.
checkStatus('REVIEW', $intent,
    array_replace($notification, ['STATUS'=>'ERROR', 'RESPONSE_CODE'=>'0180']),
    null, $charge, [], []);
checkStatus('REVIEW', array_replace($intent, ['STATUS'=>'CANCELLED']),
    null, null, $charge, [], []);
checkStatus('REVIEW', $intent, null, null, $charge, [], []);
checkStatus('REVIEW', $intent, $notification, null, $charge, [], []);
checkStatus('REVIEW', $intent, $notification,
    array_replace($job, ['STATUS'=>'RETRY']), $charge, [], []);
// A coherent invoice/CHARGE may still be allocated to an enrollment that
// does not belong to the frozen PACK. Its amount alone is not enough.
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation,
    [array_replace($funds[0], ['ID_INSC_DESTI'=>703, 'SOURCE_ID'=>'703']), $funds[1]]);
checkStatus('REVIEW', array_replace($intent, ['SNAPSHOT_JSON'=>'not-json']), $notification, $job, $charge, $allocation);
checkStatus('REVIEW', array_replace($intent, ['SNAPSHOT_JSON'=>json_encode([
    'pack'=>['ID_PACK'=>99], 'items'=>[
        ['inscription'=>['ID'=>701,'IDPAG'=>950]], ['inscription'=>['ID'=>702,'IDPAG'=>950]],
    ]], JSON_THROW_ON_ERROR)]), $notification, $job, $charge, $allocation);
checkStatus('REVIEW', array_replace($intent, ['SNAPSHOT_JSON'=>json_encode([
    'pack'=>['ID_PACK'=>17], 'items'=>[
        ['inscription'=>['ID'=>701,'IDPAG'=>999]], ['inscription'=>['ID'=>702,'IDPAG'=>950]],
    ]], JSON_THROW_ON_ERROR)]), $notification, $job, $charge, $allocation);
checkStatus('REVIEW', array_replace($intent, ['SNAPSHOT_JSON'=>json_encode([
    'pack'=>['ID_PACK'=>17], 'items'=>[
        ['inscription'=>['ID'=>701,'IDPAG'=>950]], ['inscription'=>['ID'=>701,'IDPAG'=>950]],
    ]], JSON_THROW_ON_ERROR)]), $notification, $job, $charge, $allocation);
checkStatus('REVIEW', array_replace($intent, ['SNAPSHOT_JSON'=>json_encode([
    'pack'=>['ID_PACK'=>17], 'items'=>[],
    ], JSON_THROW_ON_ERROR)]), $notification, $job, $charge, $allocation);
// A numerically matching CHARGE must belong to this very Redsys order;
// the settlement writer requires all three fields, not just DS_ORDER/IDPAG.
checkStatus('REVIEW', $intent, $notification, $job,
    [array_replace($charge[0], ['METODE'=>'TRANSFER'])], $allocation);
checkStatus('REVIEW', $intent, $notification, $job,
    [array_replace($charge[0], ['SOURCE_CHANNEL'=>'INTRANET'])], $allocation);
checkStatus('REVIEW', $intent, $notification, $job,
    [array_replace($charge[0], ['PROVIDER_REF'=>'123456789013'])], $allocation);
checkStatus('REVIEW', $intent, $notification, $job,
    [array_diff_key($charge[0], ['METODE'=>true])], $allocation);
checkStatus('REVIEW', $intent, $notification, $job,
    [array_diff_key($charge[0], ['SOURCE_CHANNEL'=>true])], $allocation);
checkStatus('REVIEW', $intent, $notification, $job,
    [array_diff_key($charge[0], ['PROVIDER_REF'=>true])], $allocation);
// Frozen SIF operation and immutable ownership/correlation must not be
// bypassed by a numerically balanced external fund movement.
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation,
    [array_replace($funds[0], ['UUID_OPERATION'=>$D]), $funds[1]]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation,
    [array_diff_key($funds[0], ['UUID_OPERATION'=>true]), $funds[1]]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation,
    [array_replace($funds[0], ['CORRELATION_ID'=>'REDSYS|123456789013']), $funds[1]]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation,
    [array_replace($funds[0], ['FUND_OWNER_SOURCE_TYPE'=>'GRUP']), $funds[1]]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation,
    [array_replace($funds[0], ['OWNER_PAYMENT'=>$D]), $funds[1]]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation,
    [array_replace($funds[0], ['OWNER_MOVEMENT'=>null]), $funds[1]]);
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation,
    [array_replace($funds[0], ['ID_FACTURA_LINIA'=>null]), $funds[1]]);
checkStatus('REVIEW', array_replace($intent, ['SNAPSHOT_JSON'=>json_encode([
    'pack'=>['ID_PACK'=>17], 'items'=>[
        ['inscription'=>['ID'=>701,'IDPAG'=>950]], ['inscription'=>['ID'=>702,'IDPAG'=>950]],
    ]], JSON_THROW_ON_ERROR)]), $notification, $job, $charge, $allocation);
// Two separate lot IDs targeting the SAME invoice-line/enrollment, with
// conserved sums, are still a duplicate fund assignment.
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation, [
    array_replace($funds[0], ['IMPORT'=>'15.00']),
    array_replace($funds[0], ['IMPORT'=>'15.00', 'UUID_MOVEMENT'=>$D, 'OWNER_MOVEMENT'=>$D]),
    $funds[1],
]);
// An ownership link may be present but contain a foreign payer/owner
// or an unproved THIRD_PARTY/ASSIGNMENT relationship. Amounts still match.
checkStatus('CONFIRMED', $intent, $notification, $job, $charge, $allocation, [
    $funds[0], array_replace($funds[1], [
        'OWNER_FUND_TYPE'=>'ENTITY', 'OWNER_FUND_REF'=>'NIF:B12345678',
        'OWNER_BASIS'=>'THIRD_PARTY', 'OWNER_EVIDENCE_REF'=>'PAYER_CONSENT:702',
    ]),
]);
checkStatus('CONFIRMED', $intent, $notification, $job, $charge, $allocation, [
    $funds[0], array_replace($funds[1], [
        'OWNER_FUND_TYPE'=>'ENTITY', 'OWNER_FUND_REF'=>'NIF:B12345678',
        'OWNER_BASIS'=>'ASSIGNMENT', 'OWNER_EVIDENCE_REF'=>'VALID_ASSIGNMENT:702',
    ]),
]);
foreach ([
    ['OWNER_PAYER_TYPE'=>'UNKNOWN'],
    ['OWNER_PAYER_REF'=>''],
    ['OWNER_FUND_TYPE'=>'OTHER'],
    ['OWNER_FUND_REF'=>'  '],
    ['OWNER_BASIS'=>'LEGACY'],
    ['OWNER_FUND_TYPE'=>'ENTITY', 'OWNER_BASIS'=>'DIRECT'],
    ['OWNER_FUND_REF'=>'NIF:FOREIGN', 'OWNER_BASIS'=>'DIRECT'],
    ['OWNER_FUND_TYPE'=>'ENTITY', 'OWNER_BASIS'=>'THIRD_PARTY', 'OWNER_EVIDENCE_REF'=>null],
    ['OWNER_FUND_TYPE'=>'ENTITY', 'OWNER_BASIS'=>'ASSIGNMENT', 'OWNER_EVIDENCE_REF'=>'  '],
    ['OWNER_PAYER_REF'=>'NIF:ANOTHER'],
] as $badOwnership) {
    checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation, [
        $funds[0], array_replace($funds[1], $badOwnership),
    ]);
}
// An unset owner field is not evidence of an immutable original receipt.
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation, [
    $funds[0], array_diff_key($funds[1], ['OWNER_BASIS'=>true]),
]);
// Even where invoice-line/enrollment combinations differ, the same movement
// UUID must not be counted a second time as distinct money.
checkStatus('REVIEW', $intent, $notification, $job, $charge, $allocation, [
    $funds[0], array_replace($funds[1], [
        'UUID_MOVEMENT'=>$F,'OWNER_MOVEMENT'=>$F,
    ]),
]);
// Frozen PAY checkout evidence must match the *actual* declared payer, not
// merely two mutually consistent fund-owner rows from a foreign checkout.
// Build the fixture using the production settlement's existing pure contract.
$confirmedSnapshot = json_decode((string) $intent['SNAPSHOT_JSON'], true, 16, JSON_THROW_ON_ERROR);
$confirmedSnapshot['payment'] = ['idpag'=>950, 'amount'=>'80.00'];
$confirmedSnapshot['confirmed_billing'] = ['name'=>'Confirmed fiscal recipient','nif'=>'12345678Z'];
$confirmedSnapshot['declared_payer'] = [
    'source'=>'PAY_CHECKOUT_DECLARED', 'name'=>'Original pack payer',
    'document'=>'12345678Z',
];
$confirmedSnapshot['billing_confirmed_at'] = '2026-10-17T01:00:00Z';
$confirmedSnapshot['confirmed_pack_scope'] = [
    'idpag'=>950, 'pack_id'=>17, 'amount'=>'80.00',
    'inscription_ids'=>[701, 702], 'snapshot_sha256'=>str_repeat('a',64),
];
$confirmedIntent = array_replace($intent, [
    'SNAPSHOT_JSON'=>json_encode($confirmedSnapshot, JSON_THROW_ON_ERROR),
]);
$verified = (new \Prisma\Sif\Service\SharedReceiptCheckoutPayerResolver())
    ->fromFrozenIntent($confirmedIntent, [
        'source_type'=>'PACK', 'idpag'=>950, 'receipt_reference'=>$order,
        'receipt_amount'=>'80.00', 'uuid_operation'=>$E,
    ], [['id_insc'=>701], ['id_insc'=>702]]);
$verifiedFunds = [];
foreach ($funds as $row) {
    $member = (int) $row['ID_INSC_DESTI'];
    $originalOwner = $verified['owners'][$member];
    $verifiedFunds[] = array_replace($row, [
        'OWNER_PAYER_TYPE'=>$verified['payer']['type'],
        'OWNER_PAYER_REF'=>$verified['payer']['ref'],
        'OWNER_FUND_TYPE'=>$originalOwner['type'],
        'OWNER_FUND_REF'=>$originalOwner['ref'],
        'OWNER_BASIS'=>$originalOwner['ownership_basis'],
        'OWNER_EVIDENCE_REF'=>$originalOwner['evidence_ref'],
    ]);
}
checkStatus('CONFIRMED', $confirmedIntent, $notification, $job, $charge,
    $allocation, $verifiedFunds);
// Even when funds and bank evidence are internally consistent, the actual
// invoice recipient must agree with the immutable confirmed fiscal receiver.
$wrongRecipientSnapshot = $confirmedSnapshot;
$wrongRecipientSnapshot['confirmed_billing']['nif'] = 'B12345678';
$wrongRecipientIntent = array_replace($confirmedIntent, [
    'SNAPSHOT_JSON'=>json_encode($wrongRecipientSnapshot, JSON_THROW_ON_ERROR),
]);
checkStatus('REVIEW', $wrongRecipientIntent, $notification, $job, $charge,
    $allocation, $verifiedFunds);
// One installment can be attributable only to a subset of frozen members.
checkStatus('CONFIRMED', $confirmedIntent, $notification, $job, $charge,
    [['TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','UUID_FACTURA'=>$B,'IMPORT_ASSIGNAT'=>'80.00','ESTAT_FACTURA'=>'ISSUED','FISCAL_RECIPIENT_NIF'=>'12345678Z']],
    [array_replace($verifiedFunds[0], ['IMPORT'=>'80.00'])]);
// All lots for one CHARGE can agree on a substituted document hash; the
// frozen declared_payer is the missing authoritative check.
$foreignOwner = $verifiedFunds;
foreach ($foreignOwner as &$row) {
    $row['OWNER_PAYER_REF'] = 'DOC-SHA256:' . str_repeat('b',64);
    $row['OWNER_FUND_REF'] = $row['OWNER_PAYER_REF'];
}
unset($row);
checkStatus('REVIEW', $confirmedIntent, $notification, $job, $charge, $allocation, $foreignOwner);
$foreignEvidence = $verifiedFunds;
foreach ($foreignEvidence as &$row) $row['OWNER_EVIDENCE_REF'] = 'PAYER_CONSENT:UNKNOWN';
unset($row);
checkStatus('REVIEW', $confirmedIntent, $notification, $job, $charge, $allocation, $foreignEvidence);
// Legacy receipts may legitimately have THIRD_PARTY owners, but a new
// frozen PAY checkout creates DIRECT fund ownership for this payer.
$changedOwner = $verifiedFunds;
$changedOwner[1] = array_replace($changedOwner[1], [
    'OWNER_FUND_TYPE'=>'ENTITY','OWNER_FUND_REF'=>'DOC-SHA256:'.str_repeat('c',64),
    'OWNER_BASIS'=>'THIRD_PARTY','OWNER_EVIDENCE_REF'=>'CONSENT:702',
]);
checkStatus('REVIEW', $confirmedIntent, $notification, $job, $charge, $allocation, $changedOwner);
$partial = $confirmedSnapshot;
unset($partial['confirmed_pack_scope']);
checkStatus('REVIEW', array_replace($intent,['SNAPSHOT_JSON'=>json_encode($partial,JSON_THROW_ON_ERROR)]),
    $notification,$job,$charge,$allocation,$verifiedFunds);
foreach ([
    ['confirmed_pack_scope'=>array_replace($confirmedSnapshot['confirmed_pack_scope'],['inscription_ids'=>[702,701]])],
    ['confirmed_pack_scope'=>array_replace($confirmedSnapshot['confirmed_pack_scope'],['pack_id'=>42])],
    ['confirmed_pack_scope'=>array_replace($confirmedSnapshot['confirmed_pack_scope'],['amount'=>'79.99'])],
    ['payment'=>array_replace($confirmedSnapshot['payment'],['amount'=>'79.99'])],
    ['billing_confirmed_at'=>'not-an-instant'],
    ['confirmed_billing'=>null],
    ['declared_payer'=>array_replace($confirmedSnapshot['declared_payer'],['document'=>'invalid'])],
] as $invalidFrozen) {
    $altered = array_replace($confirmedSnapshot, $invalidFrozen);
    checkStatus('REVIEW',array_replace($intent,['SNAPSHOT_JSON'=>json_encode($altered,JSON_THROW_ON_ERROR)]),
        $notification,$job,$charge,$allocation,$verifiedFunds);
}
// Worker fiscal_documents are an additional immutable receipt projection.
// A consistent CHARGE and fund ledger do not justify displaying CONFIRMED
// when a terminal worker JSON silently substitutes another F1 or allocation.
$fullProjection = [
    'ok'=>true, 'uuid_payment'=>$A, 'uuid_factura'=>$B,
    'new_invoice_uuid'=>null,
    'invoice_allocations'=>[
        ['uuid_factura'=>$B,'amount'=>'30.00'],
        ['uuid_factura'=>$C,'amount'=>'50.00'],
    ],
    'fiscal_documents'=>[
        ['uuid_factura'=>$B,'num_visible'=>'F1/1','allocated_amount'=>'30.00',
            'status'=>['invoice'=>'ISSUED','payment'=>'PARTIAL','aeat'=>'PENDING']],
        ['uuid_factura'=>$C,'num_visible'=>'F1/2','allocated_amount'=>'50.00',
            'status'=>['invoice'=>'ISSUED','payment'=>'PAID','aeat'=>'ACCEPTED']],
    ],
    'fiscal_document_count'=>2, 'fiscal_document_scope'=>'MULTIPLE',
];
$withProjection = static fn (array $result): array =>
    array_replace($job, ['RESULT_JSON'=>json_encode($result, JSON_THROW_ON_ERROR)]);
checkStatus('CONFIRMED', $intent, $notification, $withProjection($fullProjection), $charge, $allocation);
// The worker may carry a self-consistent but substituted fiscal number.
// NUM_VISIBLE is immutable in SIF and must be read from the real invoice,
// unlike payment/AEAT states, which can progress after the original commit.
checkStatus('REVIEW', $intent, $notification, $withProjection(
    array_replace($fullProjection, ['fiscal_documents'=>[
        array_replace($fullProjection['fiscal_documents'][0], ['num_visible'=>'F1/FOREIGN']),
        $fullProjection['fiscal_documents'][1],
    ]])
), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, $withProjection($fullProjection), $charge, [
    array_replace($allocation[0], ['FISCAL_NUM_VISIBLE'=>'F1/FOREIGN']), $allocation[1],
]);
checkStatus('REVIEW', $intent, $notification, $withProjection($fullProjection), $charge, [
    array_diff_key($allocation[0], ['FISCAL_NUM_VISIBLE'=>true]), $allocation[1],
]);
checkStatus('CONFIRMED', $intent, $notification, $withProjection(
    array_replace($fullProjection, ['fiscal_documents'=>[
        array_replace($fullProjection['fiscal_documents'][0], ['status'=>[
            'invoice'=>'ISSUED','payment'=>'PAID','aeat'=>'ACCEPTED'
        ]]), $fullProjection['fiscal_documents'][1],
    ]])
), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, $withProjection(
    array_replace($fullProjection,['invoice_allocations'=>[
        ['uuid_factura'=>$B,'amount'=>'30.01'], ['uuid_factura'=>$C,'amount'=>'49.99'],
    ]])
), $charge, $allocation); // Cents still sum to 80, but per-F1 evidence differs.
checkStatus('REVIEW', $intent, $notification, $withProjection(
    array_replace($fullProjection,['fiscal_documents'=>[
        $fullProjection['fiscal_documents'][0],
        array_replace($fullProjection['fiscal_documents'][1],['uuid_factura'=>$A]),
    ]])
), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, $withProjection(
    array_replace($fullProjection,['fiscal_document_count'=>1])
), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, $withProjection(
    array_replace($fullProjection,['new_invoice_uuid'=>$C])
), $charge, $allocation);
checkStatus('CONFIRMED', $intent, $notification,
    $withProjection(array_replace($fullProjection,[
        'new_invoice_uuid'=>$B,
    ])), $charge, $allocation);
// The complete PACK read-only classifier must reject contradictory scalars
// stored in the SAME terminal worker result as its fiscal_documents.
$withTerminal = array_replace($fullProjection, [
    'status'=>'PROCESSED', 'num_visible'=>'F1/1',
]);
checkStatus('CONFIRMED', $intent, $notification, $withProjection($withTerminal),
    $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, $withProjection(
    array_replace($withTerminal, ['status'=>'INCIDENT'])
), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, $withProjection(
    array_replace($withTerminal, ['status'=>'PROCESSING'])
), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, $withProjection(
    array_replace($withTerminal, ['num_visible'=>'F1/2'])
), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, $withProjection(
    array_replace($withTerminal, ['num_visible'=>'F1/FOREIGN'])
), $charge, $allocation);
checkStatus('REVIEW', $intent, $notification, $withProjection(
    array_replace($withTerminal, ['fiscal_status'=>$fullProjection['fiscal_documents'][0]['status']])
), $charge, $allocation);
// A historical result without fiscal_documents retains the existing ledger
// and fund-owner proof rather than being rejected for missing new metadata.
checkStatus('CONFIRMED', $intent, $notification, $job, $charge, $allocation);

echo "UC015 PACK return SIF pure: {$count}/{$count} PASS\n";
