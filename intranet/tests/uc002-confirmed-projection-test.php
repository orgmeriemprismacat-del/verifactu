<?php

declare(strict_types=1);

// Offline regression of the canonical UC-002 projection, not a payment writer.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$source = dirname(__DIR__) . '/SifPaymentWorkspace.php';
if ($argc > 1) {
    if ($argc !== 3 || $argv[1] !== '--source-root') {
        fwrite(STDERR, "Usage: php {$argv[0]} [--source-root /path/to/repository]\n");
        exit(2);
    }
    $root = realpath($argv[2]);
    if ($root === false) {
        fwrite(STDERR, "Source root does not exist\n");
        exit(2);
    }
    $source = $root . '/intranet/SifPaymentWorkspace.php';
}
if (!is_file($source)) {
    fwrite(STDERR, "Canonical workspace source is missing\n");
    exit(2);
}
require $source;

$passed = 0;
$failed = 0;
function check(string $name, callable $test): void
{
    global $passed, $failed;
    try {
        $test();
        ++$passed;
        echo "PASS {$name}\n";
    } catch (Throwable $e) {
        ++$failed;
        echo "FAIL {$name}: {$e->getMessage()}\n";
    }
}
function same(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
}
function movement(string $type, string $amount, mixed $state = 'CONFIRMED'): array
{
    return ['TIPUS_MOVIMENT' => $type, 'IMPORT_ASSIGNAT' => $amount, 'ESTAT' => $state];
}
function view(array $payments = [], string $total = '100.00'): array
{
    return [
        'ok' => true,
        'invoice' => [
            'uuid_factura' => '11111111-1111-4111-8111-111111111111',
            'emesa_abans_cobrament' => 1,
            'estat_cobrament' => 'PARTIAL',
            'totals' => ['total' => $total],
        ],
        'payments' => $payments,
        'lines' => [['ID' => 1001, 'ORDRE' => 1, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 10, 'TOTAL' => $total]],
        'relations' => [['SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 10, 'RELATION_TYPE' => 'ORIGIN']],
        'documents' => [['TIPUS' => 'PDF', 'ESTAT' => 'PENDING']],
        'document_jobs' => [['STATUS' => 'PENDING']],
    ];
}

$bytes = file_get_contents($source);
echo 'PHP ' . PHP_VERSION . '; source_git_blob='
    . sha1('blob ' . strlen($bytes) . "\0" . $bytes) . "\n";

check('confirmed charge reduces outstanding', function (): void {
    $p = SifPaymentWorkspace::projectInvoiceView(view([movement('CHARGE', '40.00')]));
    same('40.00', $p['financial']['paid']);
    same('60.00', $p['financial']['outstanding']);
});
check('confirmed refund and compensation preserve net semantics', function (): void {
    $p = SifPaymentWorkspace::projectInvoiceView(view([
        movement('CHARGE', '40.00'), movement('REFUND', '10.00'), movement('COMPENSATION', '20.00'),
    ]));
    same('50.00', $p['financial']['paid']);
    same('50.00', $p['financial']['outstanding']);
    same(3, count($p['payments']));
});
foreach (['PENDING', 'FAILED', 'CANCELLED', 'REJECTED', 'UNKNOWN', '', null, false, [], 1] as $state) {
    check('unconfirmed charge excluded: ' . json_encode($state), function () use ($state): void {
        $p = SifPaymentWorkspace::projectInvoiceView(view([movement('CHARGE', '100.00', $state)]));
        same('0.00', $p['financial']['paid']);
        same('100.00', $p['financial']['outstanding']);
        same(1, count($p['payments']));
    });
}
check('missing status is not implicit confirmation', function (): void {
    $row = movement('CHARGE', '100.00');
    unset($row['ESTAT']);
    $p = SifPaymentWorkspace::projectInvoiceView(view([$row]));
    same('0.00', $p['financial']['paid']);
});
check('pending refund does not reopen settled invoice', function (): void {
    $p = SifPaymentWorkspace::projectInvoiceView(view([
        movement('CHARGE', '100.00'), movement('REFUND', '60.00', 'PENDING'),
    ]));
    same('100.00', $p['financial']['paid']);
    same('0.00', $p['financial']['outstanding']);
});
check('failed compensation does not settle invoice', function (): void {
    $p = SifPaymentWorkspace::projectInvoiceView(view([
        movement('CHARGE', '20.00'), movement('COMPENSATION', '80.00', 'FAILED'),
    ]));
    same('20.00', $p['financial']['paid']);
    same('80.00', $p['financial']['outstanding']);
});
check('full chronology and document lifecycle are preserved', function (): void {
    $v = view([movement('CHARGE', '40.00'), movement('REFUND', '10.00', 'PENDING')]);
    $p = SifPaymentWorkspace::projectInvoiceView($v);
    same($v['payments'], $p['payments']);
    same($v['documents'], $p['documents']);
    same($v['document_jobs'], $p['document_jobs']);
    same(true, $p['invoice_before_payment']);
    same([10], $p['enrollment_ids']);
    same($v['invoice']['estat_cobrament'], $p['financial']['status']);
});
check('pending charge no longer misroutes legitimate receipt to excess', function (): void {
    $p = SifPaymentWorkspace::projectInvoiceView(view([movement('CHARGE', '100.00', 'PENDING')]));
    $decision = SifPaymentWorkspace::decide($p, ['amount' => '50.00', 'method' => 'MANUAL']);
    same('REGISTER_PAYMENT', $decision['action']);
    same(true, $decision['mutation_allowed']);
});
check('confirmed settlement still routes excess away from generic writer', function (): void {
    $p = SifPaymentWorkspace::projectInvoiceView(view([movement('CHARGE', '100.00')]));
    $decision = SifPaymentWorkspace::decide($p, ['amount' => '1.00', 'method' => 'MANUAL']);
    same('ROUTE_UC104', $decision['action']);
    same(false, $decision['mutation_allowed']);
});
check('refresh is pure and stable without mutating source snapshot', function (): void {
    $v = view([movement('CHARGE', '40.00'), movement('REFUND', '10.00', 'PENDING')]);
    $before = serialize($v);
    $first = SifPaymentWorkspace::projectInvoiceView($v);
    for ($i = 0; $i < 10; ++$i) {
        same($first, SifPaymentWorkspace::projectInvoiceView($v));
    }
    same($before, serialize($v));
});
check('negative rectification total is preserved and not payable', function (): void {
    $p = SifPaymentWorkspace::projectInvoiceView(view([], '-40.00'));
    same('-40.00', $p['financial']['total']);
    same('0.00', $p['financial']['outstanding']);
});
check('rectified family guard is not bypassed', function (): void {
    $p = SifPaymentWorkspace::projectInvoiceView(view());
    $p['invoice']['is_rectified_original'] = true;
    $decision = SifPaymentWorkspace::decide($p, ['amount' => '1.00', 'method' => 'MANUAL']);
    same('ROUTE_FISCAL_FAMILY', $decision['action']);
    same(false, $decision['mutation_allowed']);
});
check('Redsys remains reconciliation-only', function (): void {
    $p = SifPaymentWorkspace::projectInvoiceView(view());
    same('RECONCILIATION_REQUIRED', SifPaymentWorkspace::decide($p, ['method' => 'REDSYS'])['action']);
});
check('reallocation remains outside UC002 writer', function (): void {
    $p = SifPaymentWorkspace::projectInvoiceView(view());
    same('ROUTE_UC105', SifPaymentWorkspace::decide($p, ['operation' => 'SPLIT'])['action']);
});
check('separate allocations of same payment are each counted', function (): void {
    $a = movement('CHARGE', '20.00') + ['UUID_PAYMENT' => 'same-receipt'];
    $b = movement('CHARGE', '30.00') + ['UUID_PAYMENT' => 'same-receipt'];
    $p = SifPaymentWorkspace::projectInvoiceView(view([$a, $b]));
    same('50.00', $p['financial']['paid']);
});
check('exact status normalization accepts database confirmation only', function (): void {
    $p = SifPaymentWorkspace::projectInvoiceView(view([movement('CHARGE', '40.00', ' confirmed ')]));
    same('40.00', $p['financial']['paid']);
});
check('malformed history row and unrelated movement stay economically inert', function (): void {
    $p = SifPaymentWorkspace::projectInvoiceView(view([null, 'bad-row', movement('UNKNOWN', '100.00')]));
    same('0.00', $p['financial']['paid']);
    same(3, count($p['payments']));
});

// Exact cents contract: never round, truncate, or silently treat corrupted money as zero.
function rejectedMoney(callable $action): void
{
    try {
        $action();
    } catch (InvalidArgumentException $e) {
        return;
    }
    throw new RuntimeException('Malformed monetary input was accepted');
}
foreach (['0.29' => '0.29', '0.58' => '0.58', '1.13' => '1.13',
         '19.99' => '19.99', '9999999999.99' => '9999999999.99'] as $raw => $expected) {
    check('exact ledger amount ' . $raw, function () use ($raw, $expected): void {
        $p = SifPaymentWorkspace::projectInvoiceView(view([movement('CHARGE', $raw)], '9999999999.99'));
        same($expected, $p['financial']['paid']);
    });
}
check('exact one-cent balance after multiple receipts', function (): void {
    $p = SifPaymentWorkspace::projectInvoiceView(view([
        movement('CHARGE', '0.01'), movement('CHARGE', '0.01'), movement('CHARGE', '0.01'),
    ], '0.05'));
    same('0.03', $p['financial']['paid']);
    same('0.02', $p['financial']['outstanding']);
});
check('exact oversized but valid 10-digit invoice money', function (): void {
    $p = SifPaymentWorkspace::projectInvoiceView(view([movement('CHARGE', '9999999999.98')], '9999999999.99'));
    same('0.01', $p['financial']['outstanding']);
});
check('negative rectification retains exact sign and cents', function (): void {
    $p = SifPaymentWorkspace::projectInvoiceView(view([], '-0.29'));
    same('-0.29', $p['financial']['total']);
    same('0.00', $p['financial']['outstanding']);
});
check('manual amount preserves decimal comma compatibility', function (): void {
    $p = SifPaymentWorkspace::projectInvoiceView(view());
    $d = SifPaymentWorkspace::decide($p, ['amount' => '0,29', 'method' => 'MANUAL']);
    same('0.29', $d['amount']);
});
check('integer manual amount is canonical decimal string', function (): void {
    $d = SifPaymentWorkspace::decide(SifPaymentWorkspace::projectInvoiceView(view()), [
        'amount' => 5, 'method' => 'MANUAL',
    ]);
    same('5.00', $d['amount']);
});
foreach (['0.001', '1.000', '1.005', '1e2', '1E+2', '12.3.4', 'NAN', 'INF',
          '10000000000.00', '-1.00', '1,000.00'] as $raw) {
    check('manual amount rejects ' . $raw, function () use ($raw): void {
        rejectedMoney(fn () => SifPaymentWorkspace::decide(
            SifPaymentWorkspace::projectInvoiceView(view()),
            ['amount' => $raw, 'method' => 'MANUAL']
        ));
    });
}
check('PHP float is rejected at adapter boundary', function (): void {
    rejectedMoney(fn () => SifPaymentWorkspace::decide(
        SifPaymentWorkspace::projectInvoiceView(view()),
        ['amount' => 0.29, 'method' => 'MANUAL']
    ));
});
foreach (['1.005', '12.000', '1e2', 'bad', '10000000000.00'] as $raw) {
    check('corrupt confirmed ledger amount rejects ' . $raw, function () use ($raw): void {
        rejectedMoney(fn () => SifPaymentWorkspace::projectInvoiceView(
            view([movement('CHARGE', $raw)])
        ));
    });
}
check('invalid fiscal total must not silently become zero', function (): void {
    rejectedMoney(fn () => SifPaymentWorkspace::projectInvoiceView(view([], 'garbled')));
});
check('float fiscal total from query projection is rejected', function (): void {
    $v = view();
    $v['invoice']['totals']['total'] = 100.00;
    rejectedMoney(fn () => SifPaymentWorkspace::projectInvoiceView($v));
});
check('float confirmed allocation from query projection is rejected', function (): void {
    $v = view();
    $v['payments'][0] = movement('CHARGE', '10.00');
    $v['payments'][0]['IMPORT_ASSIGNAT'] = 10.01;
    rejectedMoney(fn () => SifPaymentWorkspace::projectInvoiceView($v));
});
check('pending corrupt ledger value stays on timeline and remains inert', function (): void {
    $r = movement('CHARGE', 'invalid', 'PENDING');
    $p = SifPaymentWorkspace::projectInvoiceView(view([$r]));
    same('0.00', $p['financial']['paid']);
    same([$r], $p['payments']);
});

check('explicit claim cannot reach UC002 generic writer', function (): void {
    $context = SifPaymentWorkspace::projectInvoiceView(view());
    $decision = SifPaymentWorkspace::decide($context, [
        'amount' => '10.00', 'method' => 'MANUAL', 'is_claim' => true,
    ]);
    same('ROUTE_CLAIM_PAYMENT', $decision['action']);
    same('UC-24', $decision['route']);
    same(false, $decision['mutation_allowed']);
});
check('inferred claim fiscal origin also blocks generic mutation', function (): void {
    $context = SifPaymentWorkspace::projectInvoiceView(view());
    $context['flow_variant'] = 'RECLAMACIO';
    $decision = SifPaymentWorkspace::decide($context, [
        'amount' => '10.00', 'method' => 'MANUAL',
    ]);
    same('ROUTE_CLAIM_PAYMENT', $decision['action']);
    same(false, $decision['mutation_allowed']);
});
check('claim payload cannot be constructed for generic registerPayment', function (): void {
    $context = SifPaymentWorkspace::projectInvoiceView(view());
    try {
        SifPaymentWorkspace::buildPaymentPayload($context, [
            'amount' => '10.00', 'method' => 'MANUAL', 'is_claim' => true,
        ], 'operator');
    } catch (LogicException $e) {
        return;
    }
    throw new RuntimeException('Generic CLAIM_PAYMENT payload was constructed');
});

echo "UC002 canonical projection: {$passed} passed, {$failed} failed\n";
exit($failed > 0 || $passed === 0 ? 1 : 0);
