<?php

declare(strict_types=1);

// UC-088: existing pure contracts only. No DB, invoice, CHARGE, Redsys or AEAT writes.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\SharedReceiptDistributionCoordinator;

$count = 0;
$check = static function (bool $ok, string $case) use (&$count): void {
    if (!$ok) {
        throw new RuntimeException('UC-088 FAIL: ' . $case);
    }
    ++$count;
};
$reject = static function (callable $action, int $code, string $case) use ($check): void {
    try {
        $action();
    } catch (SifException $error) {
        $check($error->getCode() === $code, $case . ' code');
        return;
    }
    throw new RuntimeException('UC-088 FAIL: accepted ' . $case);
};

$uuid1 = '11111111-1111-4111-8111-111111111111';
$uuid2 = '22222222-2222-4222-8222-222222222222';
$routing = new ConfirmedReceiptInvoiceRoutingPolicy();
$first = $routing->plan('90.00', '0.00', '50.00', [], 71, 'receipt-1');
$check($first['new_invoice_amount'] === '50.00' && $first['invoice_allocations'] === [], 'first uncovered fraction');
$second = $routing->plan('90.00', '50.00', '40.00', [
    ['uuid_factura' => $uuid1, 'issue_order' => 1, 'covered_amount' => '50.00', 'allocated_before' => '50.00'],
], 71, 'receipt-2');
$check($second['new_invoice_amount'] === '40.00' && $second['invoice_allocations'] === [], 'second uncovered fraction without duplicating previous coverage');
$prior = $routing->plan('90.00', '0.00', '50.00', [
    ['uuid_factura' => $uuid1, 'issue_order' => 1, 'covered_amount' => '90.00', 'allocated_before' => '0.00'],
], 71, 'receipt-3', 'PREINVOICE_REQUIRED');
$check($prior['new_invoice_amount'] === null && $prior['invoice_allocations'] === [
    ['uuid_factura' => $uuid1, 'amount' => '50.00'],
], 'pre-invoiced receipt allocates without new invoice');
$twoInvoices = $routing->plan('50.00', '0.00', '50.00', [
    ['uuid_factura' => $uuid1, 'issue_order' => 1, 'covered_amount' => '20.00', 'allocated_before' => '0.00'],
    ['uuid_factura' => $uuid2, 'issue_order' => 2, 'covered_amount' => '30.00', 'allocated_before' => '0.00'],
], 71, 'receipt-4');
$check($twoInvoices['new_invoice_amount'] === null
    && $twoInvoices['invoice_allocations'] === [
        ['uuid_factura' => $uuid1, 'amount' => '20.00'],
        ['uuid_factura' => $uuid2, 'amount' => '30.00'],
    ], 'one receipt routes to two existing fiscal documents (pure plan, not a CHARGE)');
$mixed = $routing->plan('80.00', '0.00', '50.00', [
    ['uuid_factura' => $uuid1, 'issue_order' => 1,
        'covered_amount' => '30.00', 'allocated_before' => '0.00'],
], 71, 'receipt-mixed');
$check($mixed['invoice_allocations'] === [
    ['uuid_factura' => $uuid1, 'amount' => '30.00'],
] && $mixed['new_invoice_amount'] === '20.00'
    && $mixed['fiscal_action'] === 'ALLOCATE_AND_ISSUE_UNBILLED_REMAINDER',
    'mixed receipt uses prior F1 and exactly one proposed new F1');
$check($mixed['pending_payment_after'] === '30.00'
    && $mixed['unbilled_contract_after'] === '30.00',
    'mixed receipt preserves pending economic and fiscal balance');
$replayMixed = $routing->plan('80.00', '0.00', '50.00', [
    ['uuid_factura' => $uuid1, 'issue_order' => 1,
        'covered_amount' => '30.00', 'allocated_before' => '0.00'],
], 71, 'receipt-mixed');
$check($replayMixed === $mixed && is_string($mixed['invoice_idempotency_key']),
    'mixed replay returns the same immutable fiscal plan/key');

$reject(fn () => $routing->plan('90.00', '0.00', '50.00', [], 71, 'r', 'PREINVOICE_REQUIRED'), 409, 'missing mandatory preinvoice');
$reject(fn () => $routing->plan('90.00', '10.00', '50.00', [], 71, 'r'), 409, 'unreconciled past payment');
$reject(fn () => $routing->plan('90.00', '0.00', '1e1', [], 71, 'r'), 422, 'scientific receipt amount');

$shared = new SharedReceiptDistributionCoordinator();
$participants = [
    ['id_insc' => 101, 'recipient_key' => 'NIF:A11111111'],
    ['id_insc' => 102, 'recipient_key' => 'NIF:A11111111'],
];
$singleReceiver = $shared->route('PACK', 71, 'receipt-5', '90.00', '0.00', '90.00', $participants, []);
$check($singleReceiver['fiscal_recipient_key'] === 'NIF:A11111111'
    && $singleReceiver['new_invoice_amount'] === '90.00', 'one fiscal recipient may have several concept lines');
$participants[1]['recipient_key'] = 'NIF:B22222222';
$reject(fn () => $shared->route('PACK', 71, 'receipt-6', '90.00', '0.00', '90.00', $participants, []), 409,
    'multi-recipient issuance needs separate reviewed connector');

$payload = [
    'idempotency_key' => 'UC088|MULTICONCEPT|REGRESSION',
    'series' => 'A', 'type' => 'F1', 'source_channel' => 'INTRANET',
    // Full F1 fiscal recipient: main's canonical invoice boundary requires
    // postal fields and ES province BEFORE line/header reconciliation.
    'billing' => [
        'name' => 'Receptor de prova', 'nif' => 'A11111111',
        'address' => 'Carrer de Prova 1', 'cp' => '08001',
        'city' => 'Barcelona', 'province' => 'Barcelona', 'country' => 'ES',
    ],
    'totals' => [
        'import_base' => '90.00', 'discount' => '10.00', 'taxable_base' => '80.00',
        'iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1',
        'iva_pct' => '0.00', 'iva_import' => '0.00', 'total' => '80.00',
    ],
    'lines' => [
        ['concept' => 'Curs 1', 'quantity' => '1.00', 'unit_price' => '50.00',
            'base' => '50.00', 'import_base' => '50.00', 'discount_amount' => '0.00',
            'taxable_base' => '50.00', 'iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1',
            'iva_pct' => '0.00', 'iva_import' => '0.00', 'total' => '50.00'],
        ['concept' => 'Curs 2', 'quantity' => '1.00', 'unit_price' => '40.00',
            'base' => '40.00', 'import_base' => '40.00', 'discount_amount' => '10.00',
            'taxable_base' => '30.00', 'iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1',
            'iva_pct' => '0.00', 'iva_import' => '0.00', 'total' => '30.00'],
    ],
];
$validator = new InvoicePayloadValidator();
$validated = $validator->validate($payload);
$check(count($validated['lines']) === 2 && $validated['totals']['total'] === '80.00', 'two exact monetary lines accepted');
$changed = $payload;
$changed['totals']['total'] = '80.01';
$reject(fn () => $validator->validate($changed), 422, 'header differs from sum of lines');
$changed = $payload;
$changed['lines'][1]['total'] = '30.001';
$reject(fn () => $validator->validate($changed), 422, 'line has subcent');
$changed = $payload;
$changed['lines'][1]['total'] = 30.0;
$reject(fn () => $validator->validate($changed), 422, 'line monetary value was converted to float');
$changed = $payload;
$changed['lines'][0]['exemption_reason'] = '';
$reject(fn () => $validator->validate($changed), 422, 'EXEMPT without reason');

$changed = $payload;
unset($changed['billing']['province']);
$reject(fn () => $validator->validate($changed), 422,
    'full ES F1 recipient without mandatory province');
$changed = $payload;
$changed['billing']['address'] = '';
$reject(fn () => $validator->validate($changed), 422,
    'full F1 recipient without real postal address');

fwrite(STDOUT, sprintf("UC-088 pure contracts: %d PASS, 0 FAIL\n", $count));
