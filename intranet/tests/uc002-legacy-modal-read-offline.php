<?php

declare(strict_types=1);

/**
 * Non-destructive test of canonical student payment modal reader.
 * No DB/schema/HTTP/session/SMTP. The two production classes are loaded
 * directly and all SIF responses are synthetic trusted-transport fixtures.
 */
require dirname(__DIR__) . '/SifPaymentWorkspace.php';
require dirname(__DIR__) . '/Uc002LegacyPaymentModalReadModel.php';

$invoiceUuid = '11111111-1111-4111-8111-111111111111';
$otherInvoice = '22222222-2222-4222-8222-222222222222';
$search = static fn (array $ids): array => [
    '_http_status' => 200, 'ok' => true,
    'results' => [['uuid_factura' => $invoiceUuid]],
    'count' => 1, 'has_more' => false,
];
$read = static fn (string $uuid): array => [
    '_http_status' => 200, 'ok' => true,
    'invoice' => [
        'uuid_factura' => $uuid, 'num_visible' => 'F-2026-001',
        'estat_factura' => 'ISSUED', 'estat_cobrament' => 'PARTIAL',
        'totals' => ['total' => '100.00'], 'emesa_abans_cobrament' => 0,
    ],
    'relations' => [
        ['SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '12', 'RELATION_TYPE' => 'ORIGIN'],
    ],
    'lines' => [
        ['ID' => 1, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '12', 'TOTAL' => '100.00'],
    ],
    'payments' => [
        [
            'ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'CHARGE',
            'IMPORT_ASSIGNAT' => '25.00', 'UUID_PAYMENT' => '33333333-3333-4333-8333-333333333333',
            'BANK_NAME' => 'PRIVATE-BANK', 'REFERENCIA_BANCARIA' => 'PRIVATE-RECEIPT',
        ],
    ],
];

$passed = 0; $failed = 0;
function checkModal(string $label, callable $fn): void
{
    global $passed, $failed;
    try {
        if ($fn() !== true) throw new RuntimeException('Unexpected result');
        ++$passed;
        echo "PASS {$label}\n";
    } catch (Throwable $error) {
        ++$failed;
        echo "FAIL {$label}: {$error->getMessage()}\n";
    }
}
function rejectsModal(callable $fn): bool
{
    try { $fn(); return false; } catch (RuntimeException|InvalidArgumentException) { return true; }
}

checkModal('one invoice, confirmed cents and no writes', static function () use ($search,$read): bool {
    $r = (new Uc002LegacyPaymentModalReadModel($search,$read))->forEnrollment(12);
    return $r['count'] === 1 && $r['invoices'][0]['financial']['total'] === '100.00'
        && $r['invoices'][0]['financial']['paid'] === '25.00'
        && $r['invoices'][0]['financial']['outstanding'] === '75.00'
        && $r['invoices'][0]['financial']['scope'] === 'INVOICE_NOT_ENROLLMENT'
        && $r['mutation_allowed'] === false && $r['legacy_save_allowed'] === false
        && $r['legacy_send_allowed'] === false && $r['invoice_issuance_allowed'] === false;
});
checkModal('bank and external reference redacted', static function () use ($search,$read): bool {
    $r = (new Uc002LegacyPaymentModalReadModel($search,$read))->forEnrollment('12');
    $serialized = json_encode($r);
    return !str_contains($serialized, 'PRIVATE-BANK') && !str_contains($serialized, 'PRIVATE-RECEIPT');
});
checkModal('multiple issued F1 remain separate', static function () use ($read,$invoiceUuid,$otherInvoice): bool {
    $s = static fn (array $c): array => [
        '_http_status' => 200,'ok' => true,
        'results' => [['uuid_factura'=>$invoiceUuid],['uuid_factura'=>$otherInvoice]],
        'count' => 2,'has_more'=>false
    ];
    $r = (new Uc002LegacyPaymentModalReadModel($s,$read))->forEnrollment(12);
    return $r['count'] === 2 && $r['invoices'][0]['uuid_factura'] !== $r['invoices'][1]['uuid_factura'];
});
checkModal('empty SIF does not authorize new issue', static function (): bool {
    $s = static fn (array $c): array => ['_http_status'=>200,'ok'=>true,'results'=>[],'count'=>0,'has_more'=>false];
    $r = (new Uc002LegacyPaymentModalReadModel($s, static fn (string $x): array => throw new RuntimeException('Must not read')))->forEnrollment(12);
    return $r['resolution'] === 'NO_SIF_INVOICE' && $r['invoice_issuance_allowed'] === false;
});
checkModal('incomplete search fail closed', static fn (): bool =>
    rejectsModal(static fn () => (new Uc002LegacyPaymentModalReadModel(
        static fn (array $c): array => ['_http_status'=>200,'ok'=>true,'results'=>[],'count'=>0,'has_more'=>true],
        static fn (string $u): array => []
    ))->forEnrollment(12))
);
checkModal('duplicate F1 fails closed', static function () use ($read,$invoiceUuid): bool {
    $s = static fn (array $c): array => [
        '_http_status'=>200,'ok'=>true,'results'=>[['uuid_factura'=>$invoiceUuid],['uuid_factura'=>$invoiceUuid]],
        'count'=>2,'has_more'=>false
    ];
    return rejectsModal(static fn () => (new Uc002LegacyPaymentModalReadModel($s,$read))->forEnrollment(12));
});
checkModal('foreign matrícula source rejected', static function () use ($search,$read): bool {
    $wrong = static function(string $uuid) use ($read): array {
        $r = $read($uuid);
        $r['relations'][0]['SOURCE_ID'] = '13';
        return $r;
    };
    return rejectsModal(static fn () => (new Uc002LegacyPaymentModalReadModel($search,$wrong))->forEnrollment(12));
});
checkModal('missing payments SIF rejected', static function () use ($search,$read): bool {
    $wrong = static function(string $uuid) use ($read): array {
        $r = $read($uuid); unset($r['payments']); return $r;
    };
    return rejectsModal(static fn () => (new Uc002LegacyPaymentModalReadModel($search,$wrong))->forEnrollment(12));
});
checkModal('SIF view HTTP failure rejected', static fn (): bool =>
    rejectsModal(static fn () => (new Uc002LegacyPaymentModalReadModel(
        $GLOBALS['search'],
        static fn (string $uuid): array => ['_http_status'=>503,'ok'=>false]
    ))->forEnrollment(12))
);
checkModal('search HTTP failure rejected', static fn (): bool =>
    rejectsModal(static fn () => (new Uc002LegacyPaymentModalReadModel(
        static fn (array $c): array => ['_http_status'=>403,'ok'=>false],
        $GLOBALS['read']
    ))->forEnrollment(12))
);
checkModal('numeric injection and invalid ids rejected', static function () use ($search,$read): bool {
    foreach (['12foo', '0', '-3', '9999999999999999999999999', [], 1.5] as $bad) {
        if (!rejectsModal(static fn () => (new Uc002LegacyPaymentModalReadModel($search,$read))->forEnrollment($bad))) return false;
    }
    return true;
});
checkModal('negative rectification readable but not trusted for money', static function () use ($search,$read): bool {
    $negative = static function(string $uuid) use ($read): array {
        $r = $read($uuid);
        $r['invoice']['totals']['total'] = '-10.00';
        return $r;
    };
    $r = (new Uc002LegacyPaymentModalReadModel($search,$negative))->forEnrollment(12);
    return $r['invoices'][0]['read_integrity'] === false
        && $r['invoices'][0]['financial'] === null
        && $r['invoices'][0]['requires_review'] === true;
});
checkModal('invoice mismatch fails closed', static function () use ($search,$read): bool {
    $wrong = static function(string $uuid) use ($read): array {
        $r = $read($uuid);
        $r['invoice']['uuid_factura'] = '44444444-4444-4444-8444-444444444444';
        return $r;
    };
    return rejectsModal(static fn () => (new Uc002LegacyPaymentModalReadModel($search,$wrong))->forEnrollment(12));
});
checkModal('no silent zero for truncated SIF payment row', static function () use ($search,$read): bool {
    $wrong = static function(string $uuid) use ($read): array {
        $r = $read($uuid);
        unset($r['payments'][0]['ESTAT']);
        return $r;
    };
    $r = (new Uc002LegacyPaymentModalReadModel($search,$wrong))->forEnrollment(12);
    return $r['invoices'][0]['read_integrity'] === false
        && $r['invoices'][0]['financial'] === null;
});

echo "UC002 legacy modal read: {$passed} passed / {$failed} failed\n";
exit($failed === 0 && $passed === 14 ? 0 : 1);
