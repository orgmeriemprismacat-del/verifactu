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
$allocation = $read('sif/src/Service/PaymentEnrollmentFundAllocationService.php');
$legacy = $read('sif/src/Service/CourseLegacyPaymentSyncService.php');
$controller = $read('intranet/ajax/alumnes/efectuarPagament.php');
$notes = $read('intranet/ajax/alumnes/uc002ObservacionsPagament.php');
$oldGet = $read('intranet/ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php');
$oldSend = $read('intranet/ajax/alumnes/guardarEnviarDadesPagament_ConsultaInformacio.php');
$cases = [
    'UC002 feature must be opt-in and default OFF' =>
        str_contains($register, "getenv('SIF_UC002_ORDINARY_CORE_ENABLED') === '1'"),
    'UC002 feature cannot be enabled in production' =>
        str_contains($register, "['development', 'test', 'preproduction']"),
    'Only original manual INTRANET CHARGE selects this pilot' =>
        str_contains($register, "($payload['source_channel'] ?? null) === 'INTRANET'")
        && str_contains($register, "($payload['movement_type'] ?? null) === 'CHARGE'"),
    'Unqualified derive-order requests fail before gateway' =>
        strpos($register, "UC002 ordered registration is not activated")
        < strpos($register, 'new PaymentActionGateway('),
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
        && str_contains($allocation, "if ($uc002Ordinary && (\$paymentResult['idempotency_reused'] ?? false) === true)"),
    'Legacy course query only runs inside UC002 pilot' =>
        str_contains($legacy, "getenv('SIF_UC002_ORDINARY_CORE_ENABLED') === '1'")
        && str_contains($legacy, "['development', 'test', 'preproduction']"),
    'Intranet money controller still predispatch 503' =>
        strpos($controller, 'http_response_code(503);') !== false
        && strpos($controller, 'http_response_code(503);') < strpos($controller, 'return;'),
    'Notes controller still predispatch 503' =>
        strpos($notes, 'http_response_code(503);') !== false
        && strpos($notes, 'http_response_code(503);') < strpos($notes, 'return;'),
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
