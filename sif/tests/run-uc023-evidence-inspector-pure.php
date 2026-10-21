<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Service/Uc023InstallmentEvidenceInspector.php';

use Prisma\Sif\Service\Uc023InstallmentEvidenceInspector;

$uuidPayment = '11111111-1111-4111-8111-111111111111';
$uuidInvoice = '22222222-2222-4222-8222-222222222222';
$payment = ['UUID_PAYMENT' => $uuidPayment, 'IMPORT' => '40.00', 'TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED', 'METODE' => 'TRANSFERENCIA', 'SOURCE_CHANNEL' => 'INTRANET'];
$allocations = [['UUID_FACTURA' => $uuidInvoice, 'IMPORT_ASSIGNAT' => '40.00', 'TIPUS_ASSIGNACIO' => 'INSTALLMENT_PAYMENT', 'ESTAT_FACTURA' => 'ISSUED', 'TIPUS_FACTURA' => 'F1', 'TIPUS_SERIE' => 'A', 'RECTIFICATION_LINK_COUNT' => 0]];
$funds = [['UUID_PAYMENT' => $uuidPayment, 'UUID_FACTURA' => $uuidInvoice, 'ID_FACTURA_LINIA' => 51, 'ID_INSC_DESTI' => 10,
    'IMPORT' => '40.00', 'CURRENCY' => 'EUR', 'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION',
    'LINE_UUID_FACTURA' => $uuidInvoice, 'LINE_TOTAL' => '45.00', 'REVERSAL_COUNT' => 0, 'LINE_SOURCE_TYPE' => 'INSCRIPCIO', 'LINE_SOURCE_ID' => 10, 'HAS_LINE_ENROLLMENT_LINK' => 0]];
$checker = new Uc023InstallmentEvidenceInspector();
$pass = 0;
$fail = 0;
$case = static function (string $label, array $p, array $a, array $f, string $status, ?string $expectedFailed = null) use ($checker, &$pass, &$fail): void {
    try {
        $r = $checker->inspect($p, $a, $f);
        if ($r['status'] !== $status || $r['ok'] !== ($status === 'CONSISTENT')
            || ($expectedFailed !== null && !in_array($expectedFailed, $r['failed'], true))) {
            throw new RuntimeException('Unexpected evidence assessment: ' . json_encode($r));
        }
        ++$pass;
        echo "PASS {$label}\n";
    } catch (Throwable $e) {
        ++$fail;
        fwrite(STDERR, "FAIL {$label}: {$e->getMessage()}\n");
    }
};
$case('one confirmed installment and owned external fund lot', $payment, $allocations, $funds, 'CONSISTENT');
$case('missing legacy fund lot requires review not backfill', $payment, $allocations, [], 'REVIEW_REQUIRED', 'single_external_fund_lot');
$case('duplicate fund lot cannot double attribute same payment', $payment, $allocations, [$funds[0], $funds[0]], 'REVIEW_REQUIRED', 'single_external_fund_lot');
$a = $allocations; $a[0]['TIPUS_ASSIGNACIO'] = 'INVOICE_PAYMENT';
$case('generic invoice allocation cannot impersonate installment', $payment, $a, $funds, 'REVIEW_REQUIRED', 'single_installment_invoice_allocation');
$a = $allocations; $a[0]['IMPORT_ASSIGNAT'] = '39.99';
$case('invoice allocation amount mismatch', $payment, $a, $funds, 'REVIEW_REQUIRED', 'allocation_equals_charge');
$p = $payment; $p['ESTAT'] = 'PENDING';
$case('unconfirmed charge rejected', $p, $allocations, $funds, 'REVIEW_REQUIRED', 'confirmed_charge');
$p = $payment; $p['IMPORT'] = '40.001';
$case('fractional cent cannot round', $p, $allocations, $funds, 'REVIEW_REQUIRED', 'positive_exact_payment_eur');
$f = $funds; $f[0]['UUID_FACTURA'] = '33333333-3333-4333-8333-333333333333';
$case('lot must belong to allocated invoice', $payment, $allocations, $f, 'REVIEW_REQUIRED', 'fund_payment_invoice_identity');
$f = $funds; $f[0]['LINE_SOURCE_ID'] = 11;
$case('foreign enrollment invoice line is not owned', $payment, $allocations, $f, 'REVIEW_REQUIRED', 'fund_owned_by_enrollment_line');
$f = $funds; $f[0]['LINE_SOURCE_TYPE'] = null; $f[0]['LINE_SOURCE_ID'] = null; $f[0]['HAS_LINE_ENROLLMENT_LINK'] = 1;
$case('explicit line fact_rels ownership is accepted', $payment, $allocations, $f, 'CONSISTENT');
$f = $funds; $f[0]['CURRENCY'] = 'USD';
$case('non-EUR fund lot requires review', $payment, $allocations, $f, 'REVIEW_REQUIRED', 'fund_currency_eur');
$f = $funds; $f[0]['IMPORT'] = '20.00';
$case('incomplete fund amount requires review', $payment, $allocations, $f, 'REVIEW_REQUIRED', 'fund_amount_equals_allocation');
$a = $allocations; $a[0]['RECTIFICATION_LINK_COUNT'] = 1;
$case('rectified fiscal family requires review', $payment, $a, $funds, 'REVIEW_REQUIRED', 'issued_nonrectified_invoice');
$a = $allocations; $a[0]['ESTAT_FACTURA'] = 'DRAFT';
$case('unissued fiscal record requires review', $payment, $a, $funds, 'REVIEW_REQUIRED', 'issued_nonrectified_invoice');
$a = [$allocations[0], $allocations[0]];
$case('multiple invoice allocations not accepted in dedicated direct route', $payment, $a, $funds, 'REVIEW_REQUIRED', 'single_installment_invoice_allocation');
$p = $payment; $p['UUID_PAYMENT'] = '44444444-4444-4444-8444-444444444444';
$case('foreign payment lot cannot pass', $p, $allocations, $funds, 'REVIEW_REQUIRED', 'fund_payment_invoice_identity');
$f = $funds; $f[0]['HAS_LINE_ENROLLMENT_LINK'] = 1; $f[0]['LINE_SOURCE_ID'] = 11;
$case('explicit link permits indirect line attribution', $payment, $allocations, $f, 'CONSISTENT');
$f = $funds; $f[0]['ID_INSC_DESTI'] = '10x';
$case('malformed inscription id cannot pass', $payment, $allocations, $f, 'REVIEW_REQUIRED', 'fund_owned_by_enrollment_line');
$a = $allocations; $a[0]['IMPORT_ASSIGNAT'] = '40.000';
$case('allocation amount with extra precision rejected', $payment, $a, $funds, 'REVIEW_REQUIRED', 'allocation_equals_charge');
$p = $payment; $p['UUID_PAYMENT'] = ''; $f = $funds; $f[0]['UUID_PAYMENT'] = '';
$case('blank payment UUID cannot validate fund identity', $p, $allocations, $f, 'REVIEW_REQUIRED', 'fund_payment_invoice_identity');
$f = $funds; $f[0]['REVERSAL_COUNT'] = 1;
$case('reversed historical lot cannot certify live attribution', $payment, $allocations, $f, 'REVIEW_REQUIRED', 'fund_not_reversed');
$f = $funds; $f[0]['LINE_TOTAL'] = '30.00';
$case('fund allocation cannot exceed invoice line gross', $payment, $allocations, $f, 'REVIEW_REQUIRED', 'fund_within_invoice_line');
$p = $payment; $p['METODE'] = 'REDSYS';
$case('Redsys charge is not manual evidence', $p, $allocations, $funds, 'REVIEW_REQUIRED', 'manual_intranet_origin');
$p = $payment; $p['SOURCE_CHANNEL'] = 'WEB';
$case('non-INTRANET charge needs another verifier', $p, $allocations, $funds, 'REVIEW_REQUIRED', 'manual_intranet_origin');
$a = $allocations; $a[0]['TIPUS_FACTURA'] = 'R1';
$case('rectifying invoice cannot pass ordinary F1 evidence', $payment, $a, $funds, 'REVIEW_REQUIRED', 'ordinary_f1_invoice_family');
$a = $allocations; $a[0]['TIPUS_SERIE'] = 'R';
$case('rectification series cannot masquerade as A', $payment, $a, $funds, 'REVIEW_REQUIRED', 'ordinary_f1_invoice_family');
$eventCase = static function (string $label, array $paymentRow, array $events, bool $expected) use ($checker, &$pass, &$fail): void {
    try {
        if ($checker->hasMatchingTerminalEvent($paymentRow, $events) !== $expected) {
            throw new RuntimeException('Terminal audit event did not match the payment');
        }
        ++$pass;
        echo "PASS {$label}\n";
    } catch (Throwable $error) {
        ++$fail;
        fwrite(STDERR, "FAIL {$label}: {$error->getMessage()}\n");
    }
};
$success = ['UUID_PAYMENT' => $uuidPayment, 'IS_TERMINAL' => 1, 'RESULT' => 'SUCCEEDED'];
$reused = ['UUID_PAYMENT' => $uuidPayment, 'IS_TERMINAL' => 1, 'RESULT' => 'REUSED'];
$eventCase('same payment succeeded terminal is certified', $payment, [$success], true);
$eventCase('same payment reused terminal is certified', $payment, [$reused], true);
$eventCase('foreign payment terminal cannot certify same correlation', $payment,
    [['UUID_PAYMENT' => $uuidInvoice, 'IS_TERMINAL' => 1, 'RESULT' => 'SUCCEEDED']], false);
$eventCase('non-terminal success cannot certify payment', $payment,
    [['UUID_PAYMENT' => $uuidPayment, 'IS_TERMINAL' => 0, 'RESULT' => 'SUCCEEDED']], false);
$eventCase('failed terminal is not success', $payment,
    [['UUID_PAYMENT' => $uuidPayment, 'IS_TERMINAL' => 1, 'RESULT' => 'FAILED']], false);
$eventCase('requested event without UUID is not terminal evidence', $payment,
    [['UUID_PAYMENT' => null, 'IS_TERMINAL' => 0, 'RESULT' => 'REQUESTED']], false);
$p = $payment; $p['UUID_PAYMENT'] = '';
$eventCase('empty selected payment UUID cannot certify terminal event', $p, [$success], false);
$bSeries = $allocations; $bSeries[0]['TIPUS_SERIE'] = 'B';
foreach ([
    'configured B series is accepted for ordinary F1' => ['B', true],
    'wrong invoice series is rejected for configured A' => ['A', false],
] as $label => [$configured, $expected]) {
    try {
        $actual = $checker->inspect($payment, $bSeries, $funds, $configured);
        if ($actual['ok'] !== $expected) {
            throw new RuntimeException('Configured invoice series validation failed');
        }
        ++$pass;
        echo "PASS {$label}\n";
    } catch (Throwable $error) {
        ++$fail;
        fwrite(STDERR, "FAIL {$label}: {$error->getMessage()}\n");
    }
}
$integrity = $checker->inspect($payment, $allocations, $funds);
$operation = [
    'OPERATION_TYPE' => 'REGISTER_INSTALLMENT_PAYMENT', 'SOURCE_TYPE' => 'INSCRIPCIO',
    'SOURCE_ID' => '10', 'UUID_PAYMENT' => $uuidPayment,
    'UUID_FACTURA' => $uuidInvoice, 'STATUS' => 'RECORDED',
    'FISCAL_IMPACT' => 'NONE', 'ECONOMIC_IMPACT' => 'PAYMENT',
];
$audit = [
    'ACTION' => 'CREATE', 'RESULT' => 'SUCCEEDED', 'RESOURCE_TYPE' => 'PAYMENT',
    'RESOURCE_ID' => $uuidPayment,
];
$linkedCase = static function (string $label, string $method, array $evidence, array $events, bool $expected) use ($checker, &$pass, &$fail): void {
    try {
        if ($checker->{$method}(...array_merge([$evidence['payment']], $evidence['args'], [$events])) !== $expected) {
            throw new RuntimeException('Correlated evidence must match this exact payment and fiscal link');
        }
        ++$pass;
        echo "PASS {$label}\n";
    } catch (Throwable $error) {
        ++$fail;
        fwrite(STDERR, "FAIL {$label}: {$error->getMessage()}\n");
    }
};
$operationalCase = static function (string $label, array $events, bool $expected) use ($linkedCase, $payment, $integrity): void {
    $linkedCase($label, 'hasMatchingOperationalEvent', ['payment' => $payment, 'args' => [$integrity]], $events, $expected);
};
$auditCase = static function (string $label, array $events, bool $expected) use ($linkedCase, $payment): void {
    $linkedCase($label, 'hasMatchingSifAuditEvent', ['payment' => $payment, 'args' => []], $events, $expected);
};
$operationalCase('matching operational event certifies same payment/invoice/enrollment', [$operation], true);
$replayedOperation = $operation;
$replayedOperation['STATUS'] = 'REUSED';
$replayedOperation['ECONOMIC_IMPACT'] = 'NONE';
$operationalCase('reused operational event is accepted for same payment', [$replayedOperation], true);
$wrong = $operation; $wrong['UUID_PAYMENT'] = $uuidInvoice;
$operationalCase('same correlation with another payment fails operational link', [$wrong], false);
$wrong = $operation; $wrong['UUID_FACTURA'] = $uuidPayment;
$operationalCase('operational event for other invoice is not evidence', [$wrong], false);
$wrong = $operation; $wrong['SOURCE_ID'] = '11';
$operationalCase('operational event for other enrollment is not evidence', [$wrong], false);
$wrong = $operation; $wrong['OPERATION_TYPE'] = 'CANCEL_PAYMENT';
$operationalCase('other operation cannot certify installment', [$wrong], false);
$operationalCase('coherent replay on same UUID remains valid', [$operation, $replayedOperation], true);
$foreign = $operation; $foreign['UUID_FACTURA'] = $uuidPayment;
$operationalCase('conflicting invoice on same payment requires review', [$operation, $foreign], false);
$foreign = $operation; $foreign['SOURCE_ID'] = '11';
$operationalCase('conflicting enrollment on same payment requires review', [$operation, $foreign], false);
$foreign = $operation; $foreign['STATUS'] = 'REVIEW_REQUIRED';
$operationalCase('conflicting settlement state on same payment requires review', [$operation, $foreign], false);
$foreign = $operation; $foreign['UUID_PAYMENT'] = $uuidInvoice;
$operationalCase('different payment event does not invalidate own receipt', [$operation, $foreign], true);
$bad = $operation; $bad['FISCAL_IMPACT'] = 'INVOICE';
$operationalCase('fiscal issuance effect cannot masquerade as a payment-only operation', [$bad], false);
$bad = $operation; $bad['ECONOMIC_IMPACT'] = 'NONE';
$operationalCase('new confirmed payment without money impact is not an audited CHARGE', [$bad], false);
$bad = $replayedOperation; $bad['ECONOMIC_IMPACT'] = 'PAYMENT';
$operationalCase('replayed payment cannot claim a second money impact', [$bad], false);
$bad = $operation; unset($bad['FISCAL_IMPACT']);
$operationalCase('missing fiscal impact declaration requires review', [$bad], false);
$bad = $operation; unset($bad['ECONOMIC_IMPACT']);
$operationalCase('missing economic impact declaration requires review', [$bad], false);
$bad = $operation; $bad['ECONOMIC_IMPACT'] = 'CREDIT';
$operationalCase('unknown economic impact is not a payment confirmation', [$bad], false);
$bad = $operation; $bad['ECONOMIC_IMPACT'] = 'NONE';
$operationalCase('one good event cannot hide money impact mismatch', [$operation, $bad], false);
$bad = $operation; $bad['UUID_PAYMENT'] = $uuidInvoice; $bad['FISCAL_IMPACT'] = 'INVOICE';
$operationalCase('another payment fiscal operation cannot invalidate own trace', [$operation, $bad], true);
$auditCase('matching succeeded PAYMENT audit confirms same UUID', [$audit], true);
$reusedAudit = $audit; $reusedAudit['ACTION'] = 'IDEMPOTENCY_REUSE'; $reusedAudit['RESULT'] = 'REUSED';
$auditCase('matching reused PAYMENT audit confirms same UUID', [$reusedAudit], true);
$wrong = $audit; $wrong['RESOURCE_ID'] = $uuidInvoice;
$auditCase('same correlation with other UUID fails SIF audit link', [$wrong], false);
$wrong = $audit; $wrong['RESOURCE_TYPE'] = 'INVOICE';
$auditCase('invoice audit does not certify installment payment', [$wrong], false);
$wrong = $audit; $wrong['RESULT'] = 'FAILED';
$auditCase('failed PAYMENT audit cannot certify success', [$wrong], false);
echo "UC023 evidence inspector: {$pass} PASS, {$fail} FAIL\n";
exit($fail === 0 && $pass === 59 ? 0 : 1);
