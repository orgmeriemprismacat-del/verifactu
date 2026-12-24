<?php

declare(strict_types=1);

// Static, offline release fence for the staged UC-002 shared core.
// This is NOT PHP functional acceptance, database, HTTP or a cutover approval.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
$root = dirname(__DIR__, 2);
$read = static function (string $path) use ($root): string {
    $full = $root . '/' . $path;
    if (!is_file($full) || is_link($full)) {
        throw new RuntimeException('Missing or unsafe UC002 source: ' . $path);
    }
    $content = file_get_contents($full);
    if (!is_string($content)) {
        throw new RuntimeException('Cannot inspect UC002 source: ' . $path);
    }
    return $content;
};
$register = $read('sif/public/api/payments/register.php');
$pilot = $read('sif/src/Service/Uc002OrdinaryPilotPolicy.php');
$allocation = $read('sif/src/Service/PaymentEnrollmentFundAllocationService.php');
$legacy = $read('sif/src/Service/CourseLegacyPaymentSyncService.php');
$controller = $read('intranet/app/ajax/alumnes/efectuarPagament.php');
$notes = $read('intranet/app/ajax/alumnes/uc002ObservacionsPagament.php');
$oldGet = $read('intranet/app/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php');
$oldSend = $read('intranet/app/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php');
// Missing substrings produce strpos() === false and must never satisfy an
// apparent before/after ordering: a static release fence must fail closed.
$orderedDeniedAt = strpos($register, 'UC002 ordered registration is not activated');
$paymentGatewayAt = strpos($register, 'new PaymentActionGateway(');
$orderedGuardAt = strpos($register, "if (array_key_exists('derive_enrollment_order', \$payload) && !\$uc002Pilot)");
$paymentMutationAt = strpos($register, '$service->registerPaymentInTransaction(');
$payment503At = strpos($controller, 'http_response_code(503);');
$paymentReturnAt = strpos($controller, 'return;');
$notes503At = strpos($notes, 'http_response_code(503);');
$notesReturnAt = strpos($notes, 'return;');
$firstInvoiceActionAt = strpos($controller, "if (\$action === 'ISSUE_AND_PAY') {");
$uc023PathAt = strpos($controller, '$uc023GuardPath = $root . \'/Uc023FirstFractionIssueGuard.php\';');
$uc023LoadAt = strpos($controller, 'require_once $uc023GuardPath;');
$uc023AssertAt = strpos($controller, 'Uc023FirstFractionIssueGuard::assertGenericIssueAllowed(');
$ordinaryInvoicePathAt = strpos($controller, '$uuidFactura = strtolower(');
$cases = [
    'UC002 policy must be bound at signed endpoint' =>
        str_contains($register, 'Uc002OrdinaryPilotPolicy::enabled($config, $payload)'),
    'UC002 feature must be opt-in and default OFF' =>
        str_contains($pilot, "getenv('SIF_UC002_ORDINARY_CORE_ENABLED') === '1'"),
    'UC002 feature cannot be enabled in production' =>
        str_contains($pilot, "['development', 'test', 'preproduction']"),
    'Only original UC002 command namespace selects this pilot' =>
        str_contains($pilot, 'INTRANET\\|PAGAMENT\\|COMMAND:'),
    'Only original manual INTRANET CHARGE selects this pilot' =>
        str_contains($pilot, "'source_channel'] ?? null) === 'INTRANET'")
        && str_contains($pilot, "'movement_type'] ?? null) === 'CHARGE'"),
    // UC-086 starts the ledger before validating. The activation veto must
    // still run before any payment mutation, now inside that audited boundary.
    'Unqualified derive-order requests are audited and fail before payment mutation' =>
        $orderedGuardAt !== false && $orderedDeniedAt !== false
        && $paymentGatewayAt !== false && $paymentMutationAt !== false
        && $paymentGatewayAt < $orderedGuardAt && $orderedGuardAt < $orderedDeniedAt
        && $orderedDeniedAt < $paymentMutationAt,
    'Fiscal scope guard is inside pilot branch' =>
        preg_match('/if \(\$uc002Pilot\)\s*\{[^}]*Uc002ManualInvoiceScopeGuard/s', $register) === 1,
    'Generic installment replay-only guard remains pilot-scoped' =>
        str_contains($register, 'if ($hasInstallment && $uc002Pilot)'),
    'Postcommit WEB projection only in pilot' =>
        preg_match('/if \(\$uc002Pilot\)\s*\{\s*\$result\[.web_projection.\]/s', $register) === 1,
    'Existing allocator callers preserve default false' =>
        str_contains($allocation, 'bool $uc002Ordinary = false')
        && str_contains($allocation, ': $this->movements->findInvoiceLineForInscription('),
    'Net discount and replay guards are scoped to UC002 pilot' =>
        str_contains($allocation, 'if ($uc002Ordinary) {')
        && str_contains($allocation, 'if ($uc002Ordinary &&'),
    'Legacy course query only runs inside UC002 pilot' =>
        str_contains($legacy, "getenv('SIF_UC002_ORDINARY_CORE_ENABLED') === '1'")
        && str_contains($legacy, "['development', 'test', 'preproduction']"),
    'Intranet money controller still predispatch 503' =>
        $payment503At !== false && $paymentReturnAt !== false
        && $payment503At < $paymentReturnAt,
    'Notes controller still predispatch 503' =>
        $notes503At !== false && $notesReturnAt !== false
        && $notes503At < $notesReturnAt,
    'UC023 guard is lazy and never a global UC002 dependency' =>
        !str_contains($controller, "require_once \$root . '/Uc023FirstFractionIssueGuard.php';")
        && $firstInvoiceActionAt !== false && $uc023PathAt !== false
        && $uc023LoadAt !== false && $uc023AssertAt !== false
        && $ordinaryInvoicePathAt !== false
        && $firstInvoiceActionAt < $uc023PathAt
        && $uc023PathAt < $uc023LoadAt
        && $uc023LoadAt < $uc023AssertAt
        && $uc023AssertAt < $ordinaryInvoicePathAt,
    'Missing UC023 cannot dispatch payment or invoice' =>
        str_contains($controller, 'if (!is_file($uc023GuardPath) || is_link($uc023GuardPath))')
        && str_contains($controller, "class_exists('Uc023FirstFractionIssueGuard', false)")
        && str_contains($controller, "L\\'emissió de la primera factura manual encara no està disponible")
        && $uc023LoadAt !== false && $uc023AssertAt !== false,
    'Legacy economic GET writers remain 410' =>
        str_contains($oldGet, 'http_response_code(410);')
        && str_contains($oldSend, 'http_response_code(410);'),
];
$passed = 0;
foreach ($cases as $name => $condition) {
    if (!$condition) {
        fwrite(STDERR, 'FAIL ' . $name . "\n");
        exit(1);
    }
    echo 'PASS ' . $name . "\n";
    ++$passed;
}
echo "UC002 shared core static fence: {$passed}/" . count($cases) . " checks PASS (NO DB/HTTP)\n";
