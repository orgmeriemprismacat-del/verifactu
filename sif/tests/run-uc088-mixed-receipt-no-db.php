<?php

declare(strict_types=1);

// UC-088: a single confirmed receipt may cover an issued F1 and ONE new F1.
// Pure routing only. Does not issue an invoice or record a real CHARGE.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ConfirmedReceiptInvoiceRoutingPolicy;

$passed = 0;
$check = static function (bool $ok, string $name) use (&$passed): void {
    if (!$ok) {
        throw new RuntimeException('UC-088 mixed receipt FAIL: ' . $name);
    }
    ++$passed;
};
$policy = new ConfirmedReceiptInvoiceRoutingPolicy();
$invoice = '11111111-1111-4111-8111-111111111111';
$existing = [[
    'uuid_factura' => $invoice,
    'issue_order' => 1,
    'covered_amount' => '30.00',
    'allocated_before' => '0.00',
]];
$plan = $policy->plan('80.00', '0.00', '50.00', $existing, 71, 'receipt-mixed');
$check($plan['invoice_allocations'] === [
    ['uuid_factura' => $invoice, 'amount' => '30.00'],
], 'only 30 EUR allocated to existing F1');
$check($plan['new_invoice_amount'] === '20.00', 'one uncovered fiscal remainder');
$check($plan['fiscal_action'] === 'ALLOCATE_AND_ISSUE_UNBILLED_REMAINDER', 'mixed action selected');
$check($plan['pending_payment_after'] === '30.00', 'unpaid balance retained');
$check($plan['unbilled_contract_after'] === '30.00', 'unbilled balance retained');
$replay = $policy->plan('80.00', '0.00', '50.00', $existing, 71, 'receipt-mixed');
$check($plan === $replay && is_string($plan['invoice_idempotency_key']),
    'replayed receipt keeps same exact partition and invoice key');
try {
    $policy->plan('80.00', '0.00', '50.00', $existing, 71, 'receipt-mixed', 'PREINVOICE_REQUIRED');
    throw new RuntimeException('UC-088 mixed receipt FAIL: missing mandatory prior F1 accepted');
} catch (SifException $error) {
    $check($error->getCode() === 409, 'preinvoice required must refuse uncovered receipt');
}
try {
    $policy->plan('80.00', '0.00', '50.001', $existing, 71, 'receipt-mixed');
    throw new RuntimeException('UC-088 mixed receipt FAIL: subcent accepted');
} catch (SifException $error) {
    $check($error->getCode() === 422, 'subcent receipt must be rejected');
}
echo "UC-088 mixed receipt: {$passed} PASS, 0 FAIL (pure, no DB)\n";
