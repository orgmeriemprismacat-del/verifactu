<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/Domain/DecimalAmount.php';
require dirname(__DIR__) . '/src/Service/RedsysGroupPaymentStatusPolicy.php';

use Prisma\Sif\Service\RedsysGroupPaymentStatusPolicy;

$intent = [
    'DS_ORDER' => '2026G001', 'IDPAG' => 950,
    'UUID_INTENT' => '11111111-1111-4111-8111-111111111111',
    'SOURCE_TYPE' => 'GRUP', 'SOURCE_ID' => 'IDPAG:950|PAID_BEFORE:0',
    'EXPECTED_AMOUNT' => '30.00', 'CURRENCY' => 'EUR',
    'STATUS' => 'PENDING', 'EXPIRES_AT' => null,
];
$notification = [
    'ID' => 15, 'DS_ORDER' => '2026G001', 'IDPAG' => 950,
    'SIGNATURE_VALID' => 1, 'STATUS' => 'VALIDATED',
    'IMPORT' => '30.00', 'CURRENCY_CODE' => '978',
];
$job = [
    'UUID_INTENT' => $intent['UUID_INTENT'], 'NOTIFICATION_ID' => 15,
    'STATUS' => 'PROCESSED', 'UUID_PAYMENT' => '22222222-2222-4222-8222-222222222222',
    'UUID_FACTURA' => '33333333-3333-4333-8333-333333333333',
    'RESULT_JSON' => '{"ok":true}',
];
$payment = [
    'UUID_PAYMENT' => $job['UUID_PAYMENT'], 'DS_ORDER' => '2026G001',
    'IDPAG' => 950, 'IMPORT' => '30.00', 'TIPUS_MOVIMENT' => 'CHARGE',
    'ESTAT' => 'CONFIRMED',
];
$allocations = [
    ['UUID_FACTURA' => $job['UUID_FACTURA'], 'IMPORT_ASSIGNAT' => '10.00', 'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT', 'ESTAT_FACTURA' => 'ISSUED'],
    ['UUID_FACTURA' => '44444444-4444-4444-8444-444444444444',
     'IMPORT_ASSIGNAT' => '20.00', 'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT', 'ESTAT_FACTURA' => 'RECTIFIED'],
];

$cases = [
    ['confirmed mixed two invoices', 'CONFIRMED', static function (&$i, &$n, &$j, &$p, &$a): void {}],
    ['101 allocations without artificial group cap', 'CONFIRMED',
        static function (&$i, &$n, &$j, &$p, &$a): void {
            $a = array_fill(0, 100, [
                'UUID_FACTURA' => $j['UUID_FACTURA'], 'IMPORT_ASSIGNAT' => '0.01',
                'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT', 'ESTAT_FACTURA' => 'ISSUED',
            ]);
            $a[] = [
                'UUID_FACTURA' => '44444444-4444-4444-8444-444444444444',
                'IMPORT_ASSIGNAT' => '29.00', 'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT', 'ESTAT_FACTURA' => 'ISSUED',
            ];
        }],
    ['no notification', 'PENDING', static function (&$i, &$n, &$j, &$p, &$a): void { $n = null; }],
    ['historical no-expiry pending', 'PENDING', static function (&$i, &$n, &$j, &$p, &$a): void { $n = null; $i['EXPIRES_AT'] = ''; }],
    ['expired without notification', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $n = null; $i['EXPIRES_AT'] = '2000-01-01 00:00:00'; }],
    ['invalid calendar date', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $n = null; $i['EXPIRES_AT'] = '2099-02-31 00:00:00'; }],
    ['cancelled no callback', 'CANCELLED', static function (&$i, &$n, &$j, &$p, &$a): void { $n = null; $i['STATUS'] = 'CANCELLED'; }],
    ['late callback after cancellation', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $i['STATUS'] = 'CANCELLED'; }],
    ['intent in review', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $i['STATUS'] = 'REVIEW'; }],
    ['signed bank decline', 'REJECTED', static function (&$i, &$n, &$j, &$p, &$a): void { $n['STATUS'] = 'ERROR'; }],
    ['unsigned decline not trusted', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $n['STATUS'] = 'ERROR'; $n['SIGNATURE_VALID'] = 0; }],
    ['unsigned validated callback', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $n['SIGNATURE_VALID'] = 0; }],
    ['callback pending validation', 'PENDING', static function (&$i, &$n, &$j, &$p, &$a): void { $n['STATUS'] = 'RECEIVED'; }],
    ['notification in review', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $n['STATUS'] = 'REVIEW'; }],
    ['validated not queued', 'PROCESSING', static function (&$i, &$n, &$j, &$p, &$a): void { $j = null; }],
    ['queued job', 'PROCESSING', static function (&$i, &$n, &$j, &$p, &$a): void { $j['STATUS'] = 'QUEUED'; }],
    ['retry job', 'PROCESSING', static function (&$i, &$n, &$j, &$p, &$a): void { $j['STATUS'] = 'RETRY'; }],
    ['incident job', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $j['STATUS'] = 'INCIDENT'; }],
    ['wrong notification order', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $n['DS_ORDER'] = '2026G002'; }],
    ['wrong notification IDPAG', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $n['IDPAG'] = 951; }],
    ['wrong notification amount', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $n['IMPORT'] = '29.99'; }],
    ['wrong currency', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $n['CURRENCY_CODE'] = '840'; }],
    ['wrong job intent', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $j['UUID_INTENT'] = '55555555-5555-4555-8555-555555555555'; }],
    ['wrong job notification', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $j['NOTIFICATION_ID'] = 19; }],
    ['processed without positive result', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $j['RESULT_JSON'] = '{"ok":false}'; }],
    ['processed without payment uuid', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $j['UUID_PAYMENT'] = ''; }],
    ['no canonical charge', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $p = null; }],
    ['not a CHARGE', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $p['TIPUS_MOVIMENT'] = 'REFUND'; }],
    ['failed CHARGE', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $p['ESTAT'] = 'FAILED'; }],
    ['wrong payment order', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $p['DS_ORDER'] = '2026G002'; }],
    ['wrong payment IDPAG', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $p['IDPAG'] = 951; }],
    ['wrong payment UUID', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $p['UUID_PAYMENT'] = '77777777-7777-4777-8777-777777777777'; }],
    ['wrong payment amount', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $p['IMPORT'] = '31.00'; }],
    ['float payment amount rejected', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $p['IMPORT'] = 30.0; }],
    ['missing allocations', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $a = []; }],
    ['missing invoice in allocations', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $a[0]['UUID_FACTURA'] = '66666666-6666-4666-8666-666666666666'; }],
    ['partial allocation', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $a[1]['IMPORT_ASSIGNAT'] = '19.99'; }],
    ['over-allocation', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $a[1]['IMPORT_ASSIGNAT'] = '20.01'; }],
    ['subcent allocation', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $a[1]['IMPORT_ASSIGNAT'] = '20.001'; }],
    ['zero allocation', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $a[1]['IMPORT_ASSIGNAT'] = '0.00'; }],
    ['invalid invoice state', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $a[1]['ESTAT_FACTURA'] = 'DRAFT'; }],
    ['foreign payment allocation type', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $a[1]['TIPUS_ASSIGNACIO'] = 'CREDIT'; }],
    ['missing allocation type', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { unset($a[1]['TIPUS_ASSIGNACIO']); }],
    ['wrong source ID', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $i['SOURCE_ID'] = 'IDPAG:951|PAID_BEFORE:0'; }],
    ['unparsable source', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $i['SOURCE_ID'] = 'IDPAG:950'; }],
    ['unrelated source type', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $i['SOURCE_TYPE'] = 'CURS'; }],
    ['invalid old intent', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $i['UUID_INTENT'] = 'bad'; }],
    ['scientific receipt amount', 'REVIEW', static function (&$i, &$n, &$j, &$p, &$a): void { $i['EXPECTED_AMOUNT'] = '3e1'; }],
];

$ok = 0; $fail = 0;
foreach ($cases as [$label, $expected, $mutate]) {
    $i = $intent; $n = $notification; $j = $job; $p = $payment; $a = $allocations;
    $mutate($i, $n, $j, $p, $a);
    try {
        $result = RedsysGroupPaymentStatusPolicy::project($i, $n, $j, $p, $a,
            new DateTimeImmutable('2026-10-16 11:00:00', new DateTimeZone('UTC')));
        if ($result['status'] !== $expected || $result['document_status'] !== 'NOT_CHECKED'
            || ($expected === 'CONFIRMED' && ($result['invoice_count'] !== 2
                || !is_string($result['uuid_payment'] ?? null)))
            || ($expected !== 'CONFIRMED' && ($result['uuid_payment'] !== null
                || $result['invoice_count'] !== null))) {
            $fail++;
            fwrite(STDERR, "FAIL {$label}: " . json_encode($result) . "\n");
        } else $ok++;
    } catch (Throwable $error) {
        $fail++;
        fwrite(STDERR, "FAIL {$label}: {$error->getMessage()}\n");
    }
}
printf("UC-016 GRUP return-status policy: PASS %d / FAIL %d\n", $ok, $fail);
exit($fail === 0 ? 0 : 1);
