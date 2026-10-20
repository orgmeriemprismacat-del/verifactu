<?php

declare(strict_types=1);

// A malformed or incomplete SIF view must never authorize an intranet write.
// Pure offline test of canonical workspace code; no DB, HTTP or money mutation.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require dirname(__DIR__) . '/SifPaymentWorkspace.php';

$passed = 0;
$failed = 0;
function snapshotCheck(string $label, callable $test): void
{
    global $passed, $failed;
    try {
        $test();
        ++$passed;
        echo "PASS {$label}\n";
    } catch (Throwable $error) {
        ++$failed;
        echo "FAIL {$label}: {$error->getMessage()}\n";
    }
}
function snapshotSame(mixed $a, mixed $b): void
{
    if ($a !== $b) {
        throw new RuntimeException('expected ' . var_export($a, true)
            . ', got ' . var_export($b, true));
    }
}
function snapshotFixture(): array
{
    return [
        'invoice' => [
            'uuid_factura' => '11111111-1111-4111-8111-111111111111',
            'totals' => ['total' => '100.00'],
            'estat_cobrament' => 'PENDING',
            'emesa_abans_cobrament' => 1,
        ],
        'lines' => [[
            'ID'=>1, 'ORDRE'=>1, 'SOURCE_TYPE'=>'INSCRIPCIO',
            'SOURCE_ID'=>10, 'TOTAL'=>'100.00',
        ]],
        'relations' => [[
            'SOURCE_TYPE'=>'INSCRIPCIO', 'SOURCE_ID'=>10,
            'RELATION_TYPE'=>'ORIGIN', 'ID_FACTURA_LINIA'=>1,
        ]],
        'payments' => [],
    ];
}
function snapshotForm(): array
{
    return [
        'command_id'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        'amount'=>'20.00', 'method'=>'MANUAL',
        'reference'=>'TEST-RECEIPT-20261016',
        'movement_date'=>date('Y-m-d'),
        'is_claim'=>false, 'is_installment'=>false,
    ];
}
function snapshotReview(array $view): void
{
    $context = SifPaymentWorkspace::projectInvoiceView($view);
    $decision = SifPaymentWorkspace::decide($context, snapshotForm());
    snapshotSame(false, $context['read_integrity']);
    snapshotSame('REVIEW_SIF_SNAPSHOT', $decision['action']);
    snapshotSame(false, $decision['mutation_allowed']);
    try {
        SifPaymentWorkspace::buildPaymentPayload($context, snapshotForm(), 'staff-1');
    } catch (LogicException $error) {
        return;
    }
    throw new RuntimeException('Unsafe registerPayment() payload was built');
}

snapshotCheck('complete SIF view preserves ordinary one-enrollment decision', function (): void {
    $ctx = SifPaymentWorkspace::projectInvoiceView(snapshotFixture());
    snapshotSame(true, $ctx['read_integrity']);
    $decision = SifPaymentWorkspace::decide($ctx, snapshotForm());
    snapshotSame('REGISTER_PAYMENT', $decision['action']);
    snapshotSame(10, $decision['enrollment_allocations'][0]['inscription_id']);
});
$brokenViews = [
    'missing payments' => function (array &$v): void { unset($v['payments']); },
    'null payments' => function (array &$v): void { $v['payments'] = null; },
    'scalar payments' => function (array &$v): void { $v['payments'] = 'failed-read'; },
    'missing lines' => function (array &$v): void { unset($v['lines']); },
    'null lines' => function (array &$v): void { $v['lines'] = null; },
    'missing relations' => function (array &$v): void { unset($v['relations']); },
    'malformed relations' => function (array &$v): void { $v['relations'] = 'not-a-list'; },
    'malformed resolved relations' => function (array &$v): void { $v['resolved_relations'] = 'not-a-list'; },
    // A JSON object or sparse array is not a list of SIF rows; it cannot
    // authorize a new payment merely because PHP foreach() accepts it.
    'associative payment collection' => function (array &$v): void {
        $v['payments'] = ['receipt_1' => [
            'ESTAT'=>'CONFIRMED', 'TIPUS_MOVIMENT'=>'CHARGE', 'IMPORT_ASSIGNAT'=>'20.00',
        ]];
    },
    'sparse payment collection' => function (array &$v): void {
        $v['payments'] = [1 => [
            'ESTAT'=>'PENDING', 'TIPUS_MOVIMENT'=>'CHARGE', 'IMPORT_ASSIGNAT'=>'20.00',
        ]];
    },
    'associative invoice lines' => function (array &$v): void {
        $v['lines'] = ['line_1' => $v['lines'][0]];
    },
    'sparse direct relations' => function (array &$v): void {
        $v['relations'] = [2 => $v['relations'][0]];
    },
    'associative resolved relations' => function (array &$v): void {
        $v['resolved_relations'] = ['origin' => $v['relations'][0]];
    },
    'missing invoice total' => function (array &$v): void { unset($v['invoice']['totals']['total']); },
    'missing totals structure' => function (array &$v): void { unset($v['invoice']['totals']); },
    'payment row is not an array' => function (array &$v): void { $v['payments'] = [null]; },
    'payment status is missing' => function (array &$v): void {
        $v['payments'] = [['TIPUS_MOVIMENT'=>'CHARGE','IMPORT_ASSIGNAT'=>'20.00']];
    },
    'payment status is empty' => function (array &$v): void {
        $v['payments'] = [['ESTAT'=>'','TIPUS_MOVIMENT'=>'CHARGE','IMPORT_ASSIGNAT'=>'20.00']];
    },
    'unknown nonconfirmed payment state' => function (array &$v): void {
        $v['payments'] = [['ESTAT'=>'UNKNOWN','TIPUS_MOVIMENT'=>'CHARGE','IMPORT_ASSIGNAT'=>'20.00']];
    },
    'near-confirmed payment state' => function (array &$v): void {
        $v['payments'] = [['ESTAT'=>'CONFIRMEDX','TIPUS_MOVIMENT'=>'CHARGE','IMPORT_ASSIGNAT'=>'20.00']];
    },
    'pending payment missing type' => function (array &$v): void {
        $v['payments'] = [['ESTAT'=>'PENDING','IMPORT_ASSIGNAT'=>'20.00']];
    },
    'pending payment missing amount' => function (array &$v): void {
        $v['payments'] = [['ESTAT'=>'PENDING','TIPUS_MOVIMENT'=>'CHARGE']];
    },
    'pending payment invalid amount' => function (array &$v): void {
        $v['payments'] = [['ESTAT'=>'PENDING','TIPUS_MOVIMENT'=>'CHARGE','IMPORT_ASSIGNAT'=>'invalid']];
    },
    'pending payment unknown movement type' => function (array &$v): void {
        $v['payments'] = [['ESTAT'=>'PENDING','TIPUS_MOVIMENT'=>'UNKNOWN','IMPORT_ASSIGNAT'=>'20.00']];
    },
    'confirmed charge missing allocation' => function (array &$v): void {
        $v['payments'] = [['ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE']];
    },
    'confirmed zero allocation' => function (array &$v): void {
        $v['payments'] = [['ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE','IMPORT_ASSIGNAT'=>'0.00']];
    },
    'unknown confirmed movement type' => function (array &$v): void {
        $v['payments'] = [['ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'UNKNOWN','IMPORT_ASSIGNAT'=>'20.00']];
    },
    'negative net cash after refund without charge' => function (array &$v): void {
        $v['payments'] = [['ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'REFUND','IMPORT_ASSIGNAT'=>'20.00']];
    },
];
foreach ($brokenViews as $name => $change) {
    snapshotCheck('fail-closed '. $name, function () use ($change): void {
        $view = snapshotFixture();
        $change($view);
        snapshotReview($view);
    });
}
snapshotCheck('incomplete payment rows remain in chronological read view', function (): void {
    $view = snapshotFixture();
    $view['payments'] = [[
        'ESTAT'=>'PENDING', 'TIPUS_MOVIMENT'=>'CHARGE', 'IMPORT_ASSIGNAT'=>'20.00',
    ], ['TIPUS_MOVIMENT'=>'CHARGE', 'IMPORT_ASSIGNAT'=>'30.00']];
    $ctx = SifPaymentWorkspace::projectInvoiceView($view);
    snapshotSame($view['payments'], $ctx['payments']);
    snapshotSame('0.00', $ctx['financial']['paid']);
    snapshotSame(false, $ctx['read_integrity']);
});
snapshotCheck('well-formed pending movement remains visible but does not reduce outstanding', function (): void {
    $view = snapshotFixture();
    $view['payments'] = [[
        'ESTAT'=>'PENDING', 'TIPUS_MOVIMENT'=>'CHARGE', 'IMPORT_ASSIGNAT'=>'20.00',
    ]];
    $ctx = SifPaymentWorkspace::projectInvoiceView($view);
    snapshotSame(true, $ctx['read_integrity']);
    snapshotSame('100.00', $ctx['financial']['outstanding']);
    snapshotSame(1, count($ctx['payments']));
});
snapshotCheck('overpaid historical invoice does not allow creating another payment', function (): void {
    $v = snapshotFixture();
    $v['payments'] = [[
        'UUID_PAYMENT'=>'44444444-4444-4444-8444-444444444444',
        'ESTAT'=>'CONFIRMED', 'TIPUS_MOVIMENT'=>'CHARGE',
        'REFERENCIA_BANCARIA'=>'OTHER-PAYMENT', 'IMPORT_ASSIGNAT'=>'101.00',
    ]];
    $ctx = SifPaymentWorkspace::projectInvoiceView($v);
    snapshotSame(true, $ctx['read_integrity']);
    $d = SifPaymentWorkspace::decide($ctx, snapshotForm());
    snapshotSame('ROUTE_UC104', $d['action']);
    snapshotSame(false, $d['mutation_allowed']);
});
foreach ([
    ['PACK', 'CLAIM'], ['GRUP', 'RECLAMACIO'],
    ['EMPRESA', 'CLAIM'], ['RECLAMACIO', 'PACK'],
] as [$first, $second]) {
    snapshotCheck('claim wins mixed origin '. $first . ' / ' . $second, function () use ($first, $second): void {
        $v = snapshotFixture();
        $v['relations'] = [
            ['SOURCE_TYPE' => $first, 'SOURCE_ID'=>1, 'RELATION_TYPE'=>'ORIGIN'],
            ['SOURCE_TYPE' => $second, 'SOURCE_ID'=>2, 'RELATION_TYPE'=>'ORIGIN'],
        ];
        $ctx = SifPaymentWorkspace::projectInvoiceView($v);
        snapshotSame('RECLAMACIO', $ctx['flow_variant']);
        $d = SifPaymentWorkspace::decide($ctx, snapshotForm());
        snapshotSame('ROUTE_CLAIM_PAYMENT', $d['action']);
        snapshotSame(false, $d['mutation_allowed']);
    });
}
snapshotCheck('claim cannot be encoded for ordinary registerPayment even if another type is present', function (): void {
    $v=snapshotFixture();
    $v['relations'][]=['SOURCE_TYPE'=>'CLAIM','SOURCE_ID'=>42,'RELATION_TYPE'=>'ORIGIN'];
    $ctx=SifPaymentWorkspace::projectInvoiceView($v);
    $d=SifPaymentWorkspace::decide($ctx,snapshotForm());
    snapshotSame('ROUTE_CLAIM_PAYMENT',$d['action']);
    try { SifPaymentWorkspace::buildPaymentPayload($ctx,snapshotForm(),'staff-1'); }
    catch (LogicException $e) { return; }
    throw new RuntimeException('Claim entered ordinary payment API');
});

snapshotCheck('direct claim survives missing resolved origin graph', function (): void {
    $v = snapshotFixture();
    $v['relations'][]=['SOURCE_TYPE'=>'RECLAMACIO','SOURCE_ID'=>7,'RELATION_TYPE'=>'ORIGIN'];
    $v['resolved_relations']=[];
    $ctx=SifPaymentWorkspace::projectInvoiceView($v);
    snapshotSame('RECLAMACIO',$ctx['flow_variant']);
    $d=SifPaymentWorkspace::decide($ctx,snapshotForm());
    snapshotSame('ROUTE_CLAIM_PAYMENT',$d['action']);
    snapshotSame(false,$d['mutation_allowed']);
});
snapshotCheck('resolved ancestor claim overrides direct PACK', function (): void {
    $v = snapshotFixture();
    $v['relations'][]=['SOURCE_TYPE'=>'PACK','SOURCE_ID'=>7,'RELATION_TYPE'=>'ORIGIN'];
    $v['resolved_relations']=[['SOURCE_TYPE'=>'CLAIM','SOURCE_ID'=>8,'RELATION_TYPE'=>'ORIGIN']];
    $ctx=SifPaymentWorkspace::projectInvoiceView($v);
    snapshotSame('RECLAMACIO',$ctx['flow_variant']);
    snapshotSame('ROUTE_CLAIM_PAYMENT',SifPaymentWorkspace::decide($ctx,snapshotForm())['action']);
});

printf("UC002 SIF read-integrity gate: %d passed, %d failed\n", $passed, $failed);
exit($failed === 0 && $passed > 0 ? 0 : 1);
