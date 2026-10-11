<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\CourseInstallmentFiscalControl;
use Prisma\Sif\Service\RedsysCourseInstallmentPaymentService;

$pass = 0;
$fail = 0;
$check = static function (string $label, callable $fn) use (&$pass, &$fail): void {
    try {
        $fn();
        ++$pass;
        echo "PASS {$label}\n";
    } catch (Throwable $error) {
        ++$fail;
        echo "FAIL {$label}: {$error->getMessage()}\n";
    }
};
$expect = static function (bool $condition): void {
    if (!$condition) {
        throw new RuntimeException('Unexpected fiscal installment contract');
    }
};
$reject = static function (callable $fn): void {
    try {
        $fn();
    } catch (\Prisma\Sif\Exception\SifException $error) {
        return;
    }
    throw new RuntimeException('Invalid payment was accepted');
};

$control = new CourseInstallmentFiscalControl();
$check('first installment requires fiscal classification without issued invoice', static function () use ($control, $expect): void {
    $decision = $control->decide('150.00', '0.00', '60.00');
    $expect($decision['fiscal_action'] === 'CLASSIFY_ADVANCE_OR_UPFRONT_INVOICE'
        && $decision['pending_after'] === '90.00'
        && $decision['payment_status_after'] === 'PARTIALLY_PAID'
        && $decision['issue_new_invoice'] === false);
});
$check('second installment is only a collection on full already issued invoice', static function () use ($control, $expect): void {
    $decision = $control->decide('150.00', '60.00', '90.00', 'invoice-1', '150.00');
    $expect($decision['fiscal_action'] === 'REGISTER_PAYMENT_ON_EXISTING_INVOICE'
        && $decision['pending_after'] === '0.00'
        && $decision['payment_status_after'] === 'PAID'
        && $decision['issue_new_invoice'] === false);
});
$check('previous collection without SIF invoice requires reconciliation', static function () use ($control, $expect): void {
    $decision = $control->decide('150.00', '60.00', '40.00');
    $expect($decision['fiscal_action'] === 'RECONCILE_EXISTING_ADVANCES');
});
$check('invoice with wrong fiscal total is rejected', static function () use ($control, $reject): void {
    $reject(static fn () => $control->decide('150.00', '0.00', '60.00', 'invoice-1', '60.00'));
});
$check('overpayment and zero movement are rejected', static function () use ($control, $reject): void {
    $reject(static fn () => $control->decide('150.00', '90.00', '60.01'));
    $reject(static fn () => $control->decide('150.00', '0.00', '0.00'));
});
$check('fractional extra decimals are not silently rounded', static function () use ($control, $reject): void {
    $reject(static fn () => $control->decide('150.00', '0.00', '10.001'));
});

$intent = [
    'DS_ORDER' => '720000000001',
    'SOURCE_TYPE' => 'CURS',
    'SOURCE_ID' => '801',
    'IDPAG' => 777,
    'EXPECTED_AMOUNT' => '60.00',
    'CURRENCY' => 'EUR',
];
$notification = [
    'DS_ORDER' => '720000000001',
    'IDPAG' => 777,
    'STATUS' => 'VALIDATED',
    'SIGNATURE_VALID' => 1,
    'IMPORT' => '60.00',
    'CREATED_AT' => '2026-10-11 10:00:00',
];
$check('signed receipt maps to one charge and the issued invoice', static function () use ($intent, $notification, $expect): void {
    $payload = RedsysCourseInstallmentPaymentService::buildConfirmedPaymentPayload(
        $intent, $notification, 'invoice-1', 801
    );
    $expect($payload['movement_type'] === 'CHARGE'
        && $payload['amount'] === '60.00'
        && $payload['idempotency_key'] === 'PAYMENT|REDSYS|ORDER:720000000001'
        && $payload['allocations'][0]['amount'] === '60.00'
        && $payload['allocations'][0]['allocation_type'] === 'INSTALLMENT_PAYMENT'
        && $payload['allocations'][0]['uuid_factura'] === 'invoice-1');
});
$check('same order deterministically produces same payment idempotency key', static function () use ($intent, $notification, $expect): void {
    $first = RedsysCourseInstallmentPaymentService::buildConfirmedPaymentPayload($intent, $notification, 'invoice-1', 801);
    $second = RedsysCourseInstallmentPaymentService::buildConfirmedPaymentPayload($intent, $notification, 'invoice-1', 801);
    $expect($first === $second);
});
$check('unsigned callback is rejected', static function () use ($intent, $notification, $reject): void {
    $bad = $notification;
    $bad['SIGNATURE_VALID'] = 0;
    $reject(static fn () => RedsysCourseInstallmentPaymentService::buildConfirmedPaymentPayload($intent, $bad, 'invoice-1', 801));
});
$check('mismatched amount or enrollment is rejected', static function () use ($intent, $notification, $reject): void {
    $bad = $notification;
    $bad['IMPORT'] = '40.00';
    $reject(static fn () => RedsysCourseInstallmentPaymentService::buildConfirmedPaymentPayload($intent, $bad, 'invoice-1', 801));
    $reject(static fn () => RedsysCourseInstallmentPaymentService::buildConfirmedPaymentPayload($intent, $notification, 'invoice-1', 802));
});
$check('mismatched IDPAG or DS_ORDER is rejected', static function () use ($intent, $notification, $reject): void {
    $bad = $notification;
    $bad['IDPAG'] = 900;
    $reject(static fn () => RedsysCourseInstallmentPaymentService::buildConfirmedPaymentPayload($intent, $bad, 'invoice-1', 801));
    $bad = $notification;
    $bad['DS_ORDER'] = '720000000002';
    $reject(static fn () => RedsysCourseInstallmentPaymentService::buildConfirmedPaymentPayload($intent, $bad, 'invoice-1', 801));
});
echo "\nUC-023: {$pass} PASS / {$fail} FAIL\n";
exit($fail > 0 ? 1 : 0);

