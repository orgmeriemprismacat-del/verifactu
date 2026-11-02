<?php

declare(strict_types=1);

/**
 * Exact canonical PAY checkout, executed as child PHP -n processes.
 *
 * Only negative entry requests are exercised: they must exit before MySQL,
 * private HMAC requests, Redsys merchant form, fiscal writes or email.
 * The test provides synthetic environment strings; it never connects to a
 * DB or network. Do not add a positive bank-charge case here.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$page = realpath(dirname(__DIR__) . '/public/pagina_efectuar_pagament_grup_automatic.php');
if (!is_string($page) || !is_file($page) || !function_exists('proc_open')) {
    fwrite(STDERR, "UC016 checkout boundary not executable offline\n");
    exit(2);
}
$cases = [
    ['reject GET', 'GET', null, true, 405],
    ['reject HEAD', 'HEAD', null, true, 405],
    ['reject missing POST IDPAG', 'POST', null, true, 409],
    ['reject empty IDPAG', 'POST', '', true, 409],
    ['reject zero IDPAG', 'POST', '0', true, 409],
    ['reject leading zero IDPAG', 'POST', '0950', true, 409],
    ['reject whitespace before IDPAG', 'POST', ' 950', true, 409],
    ['reject whitespace after IDPAG', 'POST', '950 ', true, 409],
    ['reject exponent IDPAG', 'POST', '9.5e2', true, 409],
    ['reject decimal IDPAG', 'POST', '950.0', true, 409],
    ['reject negative IDPAG', 'POST', '-950', true, 409],
    ['reject non-ASCII IDPAG', 'POST', '９５０', true, 409],
    ['reject array IDPAG', 'POST', ['950'], true, 409],
    ['reject int IDPAG', 'POST', 950, true, 409],
    ['reject bool IDPAG', 'POST', true, true, 409],
    ['reject huge integer IDPAG', 'POST', ((string) PHP_INT_MAX) . '0', true, 409],
    ['fail closed when merchant key missing', 'POST', '950', false, 503],
    ['reject missing signed callback before opening DB', 'POST', '950', true, 503, ''],
    ['reject wrong-environment callback before opening DB', 'POST', '950', true, 503, 'https://pay.prisma.cat/api/redsys/callback.php'],
    ['reject legacy V1 callback on same PAY host', 'POST', '950', true, 503, 'https://pay-dev.prisma.cat/realitzaPagamentGrupAutomatic.php'],
    ['reject generic callback on same PAY host', 'POST', '950', true, 503, 'https://pay-dev.prisma.cat/realitzaPagamentAutomatic.php'],
    ['reject signed callback with query parameters', 'POST', '950', true, 503, 'https://pay-dev.prisma.cat/api/redsys/callback.php?order=1234'],
    ['reject PAY-TEST without WEB TEST origin', 'POST', '950', true, 503, 'https://pay-test.prisma.cat/api/redsys/callback.php', 'test'],
    ['reject production Redsys gateway in development', 'POST', '950', true, 503, 'https://pay-dev.prisma.cat/api/redsys/callback.php', 'development', 'https://sis.redsys.es/sis/realizarPago'],
];
$passed = 0;
$failed = 0;
foreach ($cases as $case) {
    [$label, $method, $idpag, $merchantKey, $expectedStatus] = $case;
    $callbackUrl = $case[5] ?? 'https://pay-dev.prisma.cat/api/redsys/callback.php';
    $environment = $case[6] ?? 'development';
    $gatewayUrl = $case[7] ?? '';
    $fixture = tempnam(sys_get_temp_dir(), 'uc016-checkout-');
    if (!is_string($fixture)) {
        fwrite(STDERR, "FAIL fixture not created\n");
        exit(2);
    }
    try {
        $source = "<?php\ndeclare(strict_types=1);\n"
            . "putenv('SIF_ENV=" . $environment . "');\n"
            . "putenv('SIF_REDSYS_CALLBACK_URL=" . $callbackUrl . "');\n"
            . "putenv('REDSYS_GATEWAY_URL=" . $gatewayUrl . "');\n"
            . "putenv('SIF_REDSYS_PAYMENT_URL=');\n"
            . "putenv('SIF_REDSYS_EXPECTED_GATEWAY_HOST=');\n"
            . "putenv('SIF_REDSYS_MERCHANT_KEY="
            . ($merchantKey ? 'unit-fixture-key-not-for-use' : '') . "');\n"
            . '$_SERVER[\'REQUEST_METHOD\'] = ' . var_export($method, true) . ";\n"
            . '$_POST = [];' . "\n"
            . ($idpag === null ? '' :
                '$_POST[\'idPag\'] = ' . var_export($idpag, true) . ";\n")
            . "register_shutdown_function(static function (): void {"
            . "fwrite(STDERR, '__HTTP_STATUS__' . http_response_code() . '__' . PHP_EOL);"
            . "});\n"
            . 'require ' . var_export($page, true) . ";\n";
        if (file_put_contents($fixture, $source) !== strlen($source)) {
            throw new RuntimeException('failed to prepare synthetic request');
        }
        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, '-n', $fixture],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            [
                'SIF_ENV' => $environment,
                'SIF_REDSYS_MERCHANT_KEY' => $merchantKey ? 'unit-fixture-key-not-for-use' : '',
                'SIF_REDSYS_CALLBACK_URL' => $callbackUrl,
                'REDSYS_GATEWAY_URL' => $gatewayUrl,
                'SIF_REDSYS_PAYMENT_URL' => '',
                'SIF_REDSYS_EXPECTED_GATEWAY_HOST' => '',
            ]
        );
        if (!is_resource($process)) {
            throw new RuntimeException('subprocess unavailable');
        }
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        preg_match('/__HTTP_STATUS__([0-9]{3})__/', (string) $errors, $match);
        $status = isset($match[1]) ? (int) $match[1] : null;
        $bodyValid = $status === 405
            ? str_contains((string) $output, 'Method not allowed')
            : ($status === 409
                ? str_contains((string) $output, 'Identificador de pagament no autoritzat.')
                : str_contains((string) $output, 'El pagament no està disponible temporalment.'));
        if ($exit !== 0 || $status !== $expectedStatus || !$bodyValid
            || preg_match('/Fatal error|Warning:|Notice:|Parse error:/i', (string) $errors . (string) $output)
            || str_contains((string) $output, '<form')
            || str_contains((string) $output, 'DS_MERCHANT_MERCHANTCODE')) {
            throw new RuntimeException('unsafe or unexpected checkout response (status='
                . var_export($status, true) . ', exit=' . $exit . ')');
        }
        ++$passed;
    } catch (Throwable $error) {
        ++$failed;
        fwrite(STDERR, 'FAIL ' . $label . ': ' . $error->getMessage() . PHP_EOL);
    } finally {
        @unlink($fixture);
    }
}
printf("UC016 actual PAY checkout denied requests: PASS %d / FAIL %d\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
