<?php

declare(strict_types=1);

/**
 * Offline UC-111 read endpoint gate regression.
 * Only exercises early 404/405 boundaries; never opens sessions, DB or SIF.
 * php intranet/tests/run-uc111-summary-boundary-offline.php
 */
$endpoint = dirname(__DIR__) . '/ajax/alumnes/mostrarPromocioDocentNovell.php';
if (!is_file($endpoint) || !function_exists('proc_open')) {
    fwrite(STDERR, "[FAIL] Endpoint or subprocess support unavailable\n");
    exit(1);
}

$checks = [
    ['disabled GET', '0', 'GET', 404, 'NOVICE_PROMOTION_UI_DISABLED'],
    ['disabled POST', '0', 'POST', 404, 'NOVICE_PROMOTION_UI_DISABLED'],
    ['invalid flag POST', 'not-enabled', 'POST', 404, 'NOVICE_PROMOTION_UI_DISABLED'],
    ['enabled GET', '1', 'GET', 405, 'METHOD_NOT_ALLOWED'],
    ['enabled PUT', '1', 'PUT', 405, 'METHOD_NOT_ALLOWED'],
    ['enabled DELETE', 'true', 'DELETE', 405, 'METHOD_NOT_ALLOWED'],
];

$passed = 0;
$failed = 0;
foreach ($checks as [$name, $flag, $method, $expectedStatus, $expectedError]) {
    $script = '$_SERVER["REQUEST_METHOD"] = ' . var_export($method, true)
        . '; ob_start(); require ' . var_export($endpoint, true)
        . '; $body = ob_get_clean(); echo json_encode(["http_status" => http_response_code(), "body" => json_decode($body, true)]);';
    $environment = array_merge($_ENV, ['SIF_NOVICE_PROMOTION_UI_ENABLED' => $flag]);
    $process = proc_open(
        [PHP_BINARY, '-d', 'display_errors=0', '-r', $script],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        null,
        $environment
    );
    if (!is_resource($process)) {
        fwrite(STDERR, "[FAIL] {$name}: PHP subprocess unavailable\n");
        $failed++;
        continue;
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    $payload = json_decode((string) $output, true);
    $ok = $exitCode === 0 && $error === ''
        && is_array($payload)
        && ($payload['http_status'] ?? null) === $expectedStatus
        && ($payload['body']['ok'] ?? null) === false
        && ($payload['body']['error'] ?? null) === $expectedError
        && !str_contains((string) $output, 'UUID_')
        && !str_contains((string) $output, 'NIF_CIF');
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    $ok ? $passed++ : $failed++;
}

$source = file_get_contents($endpoint);
$static = is_string($source)
    && str_contains($source, "LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/')")
    && str_contains($source, 'LegacyInvoiceMutationAuthorization::assertSameOrigin()')
    && str_contains($source, 'SifInternalNoviceSummaryClient')
    && str_contains($source, 'hash_equals($expectedCsrf, $receivedCsrf)')
    && !str_contains($source, 'LegacyNovicePromotionContext::open')
    && !str_contains($source, 'ConnectionFactory::make(');
echo ($static ? '[PASS] ' : '[FAIL] ') . 'static contract and canonical dependencies' . PHP_EOL;
$static ? $passed++ : $failed++;

echo "UC-111 intranet read boundary: {$passed} PASS / {$failed} FAIL; no SQL/HTTP/SMTP.\n";
exit($failed === 0 ? 0 : 1);
