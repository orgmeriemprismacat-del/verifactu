<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Service/Uc023InstallmentEvidenceInspector.php';

use Prisma\Sif\Service\Uc023InstallmentEvidenceInspector;

// Pure synthetic trace fixtures, independent of MySQL, HTTP, HMAC or AEAT.
// This only certifies audit correlation logic; it never records payments.
$checker = new Uc023InstallmentEvidenceInspector();
$uuid = '11111111-1111-4111-8111-111111111111';
$other = '22222222-2222-4222-8222-222222222222';
$payment = ['UUID_PAYMENT' => $uuid];
$requestId = '33333333-3333-4333-8333-333333333333';
$correlation = 'operation-abc';
$requested = [
    'REQUEST_ID' => $requestId, 'CORRELATION_ID' => $correlation,
    'ACTION' => 'CREATE_REQUEST', 'RESULT' => 'REQUESTED',
    'IS_TERMINAL' => 0, 'UUID_PAYMENT' => null,
];
$terminal = [
    'REQUEST_ID' => $requestId, 'CORRELATION_ID' => $correlation,
    'ACTION' => 'CREATE', 'RESULT' => 'SUCCEEDED',
    'IS_TERMINAL' => 1, 'UUID_PAYMENT' => $uuid,
];
$auditRequested = [
    'REQUEST_ID' => $requestId, 'CORRELATION_ID' => $correlation,
    'ACTION' => 'CREATE_REQUEST', 'RESULT' => 'REQUESTED',
    'RESOURCE_TYPE' => 'PAYMENT', 'RESOURCE_ID' => null,
];
$auditTerminal = [
    'REQUEST_ID' => $requestId, 'CORRELATION_ID' => $correlation,
    'ACTION' => 'CREATE', 'RESULT' => 'SUCCEEDED',
    'RESOURCE_TYPE' => 'PAYMENT', 'RESOURCE_ID' => $uuid,
];
$passed = 0;
$failed = 0;
$check = static function (string $name, array $paymentEvents, array $auditEvents, bool $expected)
    use ($checker, $payment, &$passed, &$failed): void {
    try {
        $actual = $checker->hasMatchingPairedAuditTrail($payment, $paymentEvents, $auditEvents);
        if ($actual !== $expected) {
            throw new RuntimeException('Expected ' . var_export($expected, true) . ' got ' . var_export($actual, true));
        }
        ++$passed;
        echo "PASS {$name}\n";
    } catch (Throwable $error) {
        ++$failed;
        fwrite(STDERR, "FAIL {$name}: {$error->getMessage()}\n");
    }
};
$check('complete action and SIF audit pair', [$requested, $terminal], [$auditRequested, $auditTerminal], true);
$reused = array_replace($terminal, ['ACTION' => 'IDEMPOTENCY_REUSE', 'RESULT' => 'REUSED']);
$auditReused = array_replace($auditTerminal, ['ACTION' => 'IDEMPOTENCY_REUSE', 'RESULT' => 'REUSED']);
$check('replay pair with same request', [$requested, $reused], [$auditRequested, $auditReused], true);
$check('terminal from different request', [$requested, array_replace($terminal, ['REQUEST_ID' => $other])],
    [$auditRequested, $auditTerminal], false);
$check('SIF audit terminal from different request', [$requested, $terminal],
    [$auditRequested, array_replace($auditTerminal, ['REQUEST_ID' => $other])], false);
$check('SIF audit requested from different request', [$requested, $terminal],
    [array_replace($auditRequested, ['REQUEST_ID' => $other]), $auditTerminal], false);
$check('request with different correlation', [array_replace($requested, ['CORRELATION_ID' => 'other-operation']), $terminal],
    [$auditRequested, $auditTerminal], false);
$check('terminal for different payment', [$requested, array_replace($terminal, ['UUID_PAYMENT' => $other])],
    [$auditRequested, $auditTerminal], false);
$check('SIF terminal for different payment', [$requested, $terminal],
    [$auditRequested, array_replace($auditTerminal, ['RESOURCE_ID' => $other])], false);
$check('request claimed for another payment', [array_replace($requested, ['UUID_PAYMENT' => $other]), $terminal],
    [$auditRequested, $auditTerminal], false);
$check('SIF request claimed for another payment', [$requested, $terminal],
    [array_replace($auditRequested, ['RESOURCE_ID' => $other]), $auditTerminal], false);
$check('terminal REQUESTED cannot certify', [array_replace($requested, ['IS_TERMINAL' => 1]), $terminal],
    [$auditRequested, $auditTerminal], false);
$check('failed terminal cannot certify', [$requested, array_replace($terminal, ['RESULT' => 'FAILED'])],
    [$auditRequested, $auditTerminal], false);
$check('mixed action/result cannot certify', [$requested, array_replace($terminal, ['RESULT' => 'REUSED'])],
    [$auditRequested, $auditTerminal], false);
$check('invoice audit cannot certify payment', [$requested, $terminal],
    [$auditRequested, array_replace($auditTerminal, ['RESOURCE_TYPE' => 'INVOICE'])], false);
$check('missing SIF requested event', [$requested, $terminal], [$auditTerminal], false);
$check('missing action requested event', [$terminal], [$auditRequested, $auditTerminal], false);
$check('duplicate action terminal with other UUID', [$requested, $terminal,
    array_replace($terminal, ['UUID_PAYMENT' => $other])], [$auditRequested, $auditTerminal], false);
$check('duplicate SIF terminal with other UUID', [$requested, $terminal],
    [$auditRequested, $auditTerminal, array_replace($auditTerminal, ['RESOURCE_ID' => $other])], false);
$check('duplicate action requested', [$requested, $requested, $terminal], [$auditRequested, $auditTerminal], false);
$check('duplicate SIF requested', [$requested, $terminal], [$auditRequested, $auditRequested, $auditTerminal], false);
$malformed = $requested;
unset($malformed['REQUEST_ID']);
$check('request without identifier', [$malformed, $terminal], [$auditRequested, $auditTerminal], false);
$malformed = $auditTerminal;
unset($malformed['CORRELATION_ID']);
$check('SIF terminal without correlation', [$requested, $terminal], [$auditRequested, $malformed], false);
$check('extra unrelated request preserves a valid pair',
    [$requested, $terminal, array_replace($requested, ['REQUEST_ID' => $other])],
    [$auditRequested, $auditTerminal], true);
$check('unresolved receipt without terminal', [$requested], [$auditRequested, $auditTerminal], false);
$check('extra failed action terminal for same request blocks success',
    [$requested, $terminal, array_replace($terminal, ['ACTION' => 'MARK_ERROR', 'RESULT' => 'FAILED'])],
    [$auditRequested, $auditTerminal], false);
$check('extra failed SIF audit terminal for same request blocks success',
    [$requested, $terminal],
    [$auditRequested, $auditTerminal, array_replace($auditTerminal, ['ACTION' => 'MARK_ERROR', 'RESULT' => 'FAILED'])], false);
$check('foreign requested action with same request key is ambiguous',
    [$requested, array_replace($requested, ['UUID_PAYMENT' => $other]), $terminal],
    [$auditRequested, $auditTerminal], false);
$check('foreign SIF request with same request key is ambiguous',
    [$requested, $terminal],
    [$auditRequested, array_replace($auditRequested, ['RESOURCE_ID' => $other]), $auditTerminal], false);
$check('paired failed terminals cannot be accepted as success',
    [$requested, array_replace($terminal, ['ACTION' => 'MARK_ERROR', 'RESULT' => 'FAILED'])],
    [$auditRequested, array_replace($auditTerminal, ['ACTION' => 'MARK_ERROR', 'RESULT' => 'FAILED'])], false);

$orphanAction = array_replace($terminal, ['REQUEST_ID' => $other]);
$orphanAudit = array_replace($auditTerminal, ['REQUEST_ID' => $other]);
$check('orphan success action from second request cannot hide behind good pair',
    [$requested, $terminal, $orphanAction], [$auditRequested, $auditTerminal], false);
$check('orphan SIF success from second request cannot hide behind good pair',
    [$requested, $terminal], [$auditRequested, $auditTerminal, $orphanAudit], false);
$check('malformed selected action terminal request is not ignored',
    [$requested, $terminal, array_replace($orphanAction, ['REQUEST_ID' => null])],
    [$auditRequested, $auditTerminal], false);
$check('malformed selected SIF terminal request is not ignored',
    [$requested, $terminal],
    [$auditRequested, $auditTerminal, array_replace($orphanAudit, ['REQUEST_ID' => null])], false);
$requested2 = array_replace($requested, ['REQUEST_ID' => $other]);
$terminal2 = array_replace($terminal, ['REQUEST_ID' => $other, 'ACTION' => 'IDEMPOTENCY_REUSE', 'RESULT' => 'REUSED']);
$auditRequested2 = array_replace($auditRequested, ['REQUEST_ID' => $other]);
$auditTerminal2 = array_replace($auditTerminal, ['REQUEST_ID' => $other, 'ACTION' => 'IDEMPOTENCY_REUSE', 'RESULT' => 'REUSED']);
$check('two complete requests in one correlation can legitimately certify same charge',
    [$requested, $terminal, $requested2, $terminal2],
    [$auditRequested, $auditTerminal, $auditRequested2, $auditTerminal2], true);
$check('second selected request with missing action REQUESTED cannot certify',
    [$requested, $terminal, $terminal2],
    [$auditRequested, $auditTerminal, $auditRequested2, $auditTerminal2], false);
$check('second selected request with wrong SIF terminal type cannot certify',
    [$requested, $terminal, $requested2, $terminal2],
    [$auditRequested, $auditTerminal, $auditRequested2,
        array_replace($auditTerminal2, ['ACTION' => 'CREATE', 'RESULT' => 'SUCCEEDED'])], false);
$check('unrelated complete payment request does not invalidate selected charge',
    [$requested, $terminal,
        array_replace($requested2, ['UUID_PAYMENT' => $other]),
        array_replace($terminal2, ['UUID_PAYMENT' => $other])],
    [$auditRequested, $auditTerminal,
        array_replace($auditRequested2, ['RESOURCE_ID' => $other]),
        array_replace($auditTerminal2, ['RESOURCE_ID' => $other])], true);
$check('failed action terminal on same payment from second request must be reviewed',
    [$requested, $terminal, array_replace($orphanAction, ['ACTION' => 'MARK_ERROR', 'RESULT' => 'FAILED'])],
    [$auditRequested, $auditTerminal], false);
$check('failure without any payment identity does not invalidate unrelated valid charge',
    [$requested, $terminal, array_replace($orphanAction, ['ACTION' => 'MARK_ERROR',
        'RESULT' => 'FAILED', 'UUID_PAYMENT' => null])],
    [$auditRequested, $auditTerminal], true);
$check('empty trace cannot certify receipt', [], [], false);
echo "UC-023 paired action/SIF audit: {$passed} PASS, {$failed} FAIL\n";
exit($failed === 0 && $passed === 40 ? 0 : 1);
