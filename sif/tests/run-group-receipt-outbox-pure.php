<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\GroupPaymentNotificationService;

$paymentUuid = '11111111-1111-4111-8111-111111111111';
$invoiceA = '22222222-2222-4222-8222-222222222222';
$invoiceB = '33333333-3333-4333-8333-333333333333';
$order = '2026GRP880';
$snapshot = [
    'payment' => ['idpag' => 880, 'amount' => '80.00'],
    'responsible' => ['CORREU' => 'responsable@example.test'],
    'items' => [
        ['inscription' => ['ID' => 50]],
        ['inscription' => ['ID' => 80]],
    ],
    'confirmed_group_scope' => [
        'idpag' => 880, 'amount' => '80.00', 'inscription_ids' => [50, 80],
    ],
];
$settled = [
    'uuid_payment' => $paymentUuid,
    'idempotency_reused' => false,
    'invoice_allocations' => [
        ['uuid_factura' => $invoiceB, 'amount' => '20.00'],
        ['uuid_factura' => $invoiceA, 'amount' => '60.00'],
    ],
];
$payment = [
    'UUID_PAYMENT' => $paymentUuid, 'DS_ORDER' => $order, 'IDPAG' => 880,
    'ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT' => '80.00',
];
$invoices = [
    $invoiceA => ['UUID_FACTURA' => $invoiceA, 'NUM_VISIBLE' => 'A26/100', 'ESTAT_FACTURA' => 'ISSUED'],
    $invoiceB => ['UUID_FACTURA' => $invoiceB, 'NUM_VISIBLE' => 'A26/101', 'ESTAT_FACTURA' => 'ISSUED'],
];
$tests = 0;
$build = static fn (array $s, array $r, array $p, array $f): array =>
    GroupPaymentNotificationService::buildMessage($order, $s, $r, $p, $f);
$mustFail = static function (callable $operation) use (&$tests): void {
    try {
        $operation();
    } catch (Throwable) {
        ++$tests;
        return;
    }
    throw new RuntimeException('An invalid GRUP notice unexpectedly passed');
};

$notice = $build($snapshot, $settled, $payment, $invoices);
if ($notice['template_code'] !== 'GROUP_RECEIPT_CONFIRMED'
    || $notice['recipient_type'] !== 'RESPONSABLE_GRUP'
    || $notice['recipient_hash'] !== hash('sha256', 'responsable@example.test')
    || $notice['uuid_factura'] !== null
    || $notice['uuid_payment'] !== $paymentUuid
    || $notice['payload']['receipt_amount'] !== '80.00'
    || $notice['payload']['inscription_ids'] !== [50, 80]
    || $notice['payload']['invoice_allocations'][0]['amount'] !== '60.00'
    || $notice['payload']['invoice_allocations'][1]['amount'] !== '20.00'
    || ($notice['payload']['confirmation_scope'] ?? '') !== 'RECEIPT_ONLY') {
    throw new RuntimeException('Incorrect GRUP receipt-only outbox contract');
}
++$tests;
if ($build($snapshot, $settled, $payment, $invoices) !== $notice) {
    throw new RuntimeException('GRUP outbox replay produced a different notice');
}
++$tests;

$changed = $snapshot;
$changed['responsible']['CORREU'] = 'invalid-email';
$mustFail(static fn () => $build($changed, $settled, $payment, $invoices));
$changed = $snapshot;
$changed['confirmed_group_scope']['inscription_ids'] = [50];
$mustFail(static fn () => $build($changed, $settled, $payment, $invoices));
$changed = $payment;
$changed['TIPUS_MOVIMENT'] = 'REFUND';
$mustFail(static fn () => $build($snapshot, $settled, $changed, $invoices));
$changed = $payment;
$changed['IDPAG'] = 881;
$mustFail(static fn () => $build($snapshot, $settled, $changed, $invoices));
$changed = $payment;
$changed['IMPORT'] = '80.01';
$mustFail(static fn () => $build($snapshot, $settled, $changed, $invoices));
$changed = $settled;
$changed['invoice_allocations'][] = ['uuid_factura' => $invoiceA, 'amount' => '0.01'];
$mustFail(static fn () => $build($snapshot, $changed, $payment, $invoices));
$changed = $settled;
$changed['invoice_allocations'][0]['amount'] = '20.001';
$mustFail(static fn () => $build($snapshot, $changed, $payment, $invoices));
$changed = $invoices;
$changed[$invoiceA]['ESTAT_FACTURA'] = 'RECTIFIED';
$mustFail(static fn () => $build($snapshot, $settled, $payment, $changed));
$replay = $settled;
$replay['idempotency_reused'] = true;
$build($snapshot, $replay, $payment, $changed);
++$tests;


$rejectValidation = static function (callable $operation) use (&$tests): void {
    try {
        $operation();
    } catch (\Prisma\Sif\Exception\SifException $error) {
        if ($error->getCode() !== 422) {
            throw new RuntimeException('Expected a fiscal validation error 422');
        }
        ++$tests;
        return;
    }
    throw new RuntimeException('Invalid GRUP amount unexpectedly passed');
};
foreach (['999999999999999999999999.99', '10000000000.00', '80.000',
    '1e2', '-10.00', '000080.00'] as $badAmount) {
    $badAllocations = $settled;
    $badAllocations['invoice_allocations'][0]['amount'] = $badAmount;
    $rejectValidation(static fn () => $build($snapshot, $badAllocations, $payment, $invoices));
    $badPayment = $payment;
    $badPayment['IMPORT'] = $badAmount;
    $rejectValidation(static fn () => $build($snapshot, $settled, $badPayment, $invoices));
}
// Each individual amount is in range, but the sum exceeds the fiscal parser.
$largeAllocations = $settled;
$largeAllocations['invoice_allocations'][0]['amount'] = '9999999999.99';
$largeAllocations['invoice_allocations'][1]['amount'] = '0.01';
$rejectValidation(static fn () => $build($snapshot, $largeAllocations, $payment, $invoices));
$badPaymentUuid = $settled;
$badPaymentUuid['uuid_payment'] = 'qqqqqqqq-1111-4111-8111-111111111111';
$mustFail(static fn () => $build($snapshot, $badPaymentUuid, $payment, $invoices));

// A receipt notice must be about the same literal IDPAG as the frozen
// confirmation, not an alias created by a PHP cast.
$canonicalSnapshot = $snapshot;
$canonicalSnapshot['payment']['idpag'] = '880';
$canonicalPayment = $payment;
$canonicalPayment['IDPAG'] = '880';
if ($build($canonicalSnapshot, $settled, $canonicalPayment, $invoices) !== $notice) {
    throw new RuntimeException('Canonical integer-string IDPAG changed the receipt');
}
++$tests;
foreach (['0880', ' 880 ', '880.0', '8.8e2', '-880', '9223372036854775808',
          880.0, true, false, null, []] as $badIdpag) {
    $invalidSnapshot = $snapshot;
    $invalidSnapshot['payment']['idpag'] = $badIdpag;
    $rejectValidation(static fn () => $build($invalidSnapshot, $settled, $payment, $invoices));
    $invalidPayment = $payment;
    $invalidPayment['IDPAG'] = $badIdpag;
    $rejectValidation(static fn () => $build($snapshot, $settled, $invalidPayment, $invoices));
}

echo "GRUP_RECEIPT_OUTBOX_PURE_PASS: {$tests}\n";
