<?php
declare(strict_types=1);

/**
 * Read-only DEV preflight regression: no DB, Redsys request or SMTP is sent.
 * Exercise the real CLI preflight in a child PHP process with an isolated
 * runtime INI containing no credentials and no physical database target.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
$script = dirname(__DIR__) . '/scripts/preflight-uc014-dev.php';
$vendor = dirname(__DIR__) . '/vendor/phpmailer/src';
$ini = tempnam(sys_get_temp_dir(), 'uc014-dev-runtime-');
if ($ini === false) {
    throw new RuntimeException('Could not create isolated DEV config fixture');
}
$cases = [
    ['private SIF gateway', 'https://sis-t.redsys.es:25443/sis/realizarPago', null, true],
    ['process gateway', null, 'https://sis-t.redsys.es:25443/sis/realizarPago', true],
    ['matching gateway names', 'https://sis-t.redsys.es:25443/sis/realizarPago',
        'https://sis-t.redsys.es:25443/sis/realizarPago', true],
    ['contradictory LIVE process gateway', 'https://sis-t.redsys.es:25443/sis/realizarPago',
        'https://sis.redsys.es/sis/realizarPago', false],
    ['private LIVE gateway', 'https://sis.redsys.es/sis/realizarPago', null, false],
    ['no configured gateway', null, null, false],
];
try {
    foreach ($cases as [$label, $sifGateway, $processGateway, $expected]) {
        $iniBody = 'SIF_ENV="development"' . PHP_EOL
            . 'SIF_REDSYS_EXPECTED_GATEWAY_HOST="sis-t.redsys.es"' . PHP_EOL;
        if ($sifGateway !== null) {
            $iniBody .= 'SIF_REDSYS_PAYMENT_URL="' . $sifGateway . '"' . PHP_EOL;
        }
        if (file_put_contents($ini, $iniBody) === false) {
            throw new RuntimeException('Could not write fixture');
        }
        // Passing ONLY these variables prevents accidental use of any local
        // operator's database or SMTP configuration.
        $env = [
            'SIF_RUNTIME_SECRETS_FILE' => $ini,
            'SIF_ENV' => 'development',
        ];
        if ($processGateway !== null) $env['REDSYS_GATEWAY_URL'] = $processGateway;
        $proc = proc_open([PHP_BINARY, $script], [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
        ], $pipes, dirname(__DIR__), $env);
        if (!is_resource($proc)) {
            throw new RuntimeException('Could not run isolated preflight');
        }
        fclose($pipes[0]);
        $json = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);
        $result = json_decode((string) $json, true);
        if ($exit !== 0 || !is_array($result) || !is_array($result['checks'] ?? null)) {
            throw new RuntimeException('Preflight returned non-JSON: ' . $label . ' ' . substr((string)$stderr, 0, 100));
        }
        $checks = $result['checks'];
        if (($checks['redsys_sandbox_only'] ?? null) !== $expected
            || ($checks['gateway_expected_host'] ?? null) !== true
            || ($checks['environment_is_dev'] ?? null) !== true) {
            throw new RuntimeException('Redsys gateway preflight mismatch: ' . $label);
        }
        foreach ([
            'Exception.php' => 'sif_course_mailer_exception_php_present',
            'PHPMailer.php' => 'sif_course_mailer_phpmailer_php_present',
            'SMTP.php' => 'sif_course_mailer_smtp_php_present',
        ] as $file => $key) {
            if (($checks[$key] ?? null) !== is_file($vendor . '/' . $file)) {
                throw new RuntimeException('PHPMailer FTP file check mismatch: ' . $key);
            }
        }
        $allPresent = is_file($vendor . '/Exception.php')
            && is_file($vendor . '/PHPMailer.php')
            && is_file($vendor . '/SMTP.php');
        if (($checks['sif_course_mailer_ftp_dependencies_present'] ?? null) !== $allPresent) {
            throw new RuntimeException('Aggregate PHPMailer gate mismatch');
        }
    }
    // HTTP diagnostic loads private runtime BEFORE its DEV/token guards.
    // Exercise its GET-only form with a synthetic token. It exits without
    // executing any DB inspection, worker, SMTP or external Redsys request.
    $diagnostic = dirname(__DIR__) . '/public/api/dev-course-preflight.php';
    $httpCases = [
        ['private DEV token', 'development', 'pay-dev.prisma.cat', true],
        ['wrong environment', 'preproduction', 'pay-dev.prisma.cat', false],
        ['wrong host', 'development', 'pay-pre.prisma.cat', false],
    ];
    foreach ($httpCases as [$label, $envName, $httpHost, $expectedForm]) {
        $iniBody = 'SIF_ENV="' . $envName . '"' . PHP_EOL
            . 'SIF_DEV_PREFLIGHT_TOKEN="' . str_repeat('X', 40) . '"' . PHP_EOL;
        if (file_put_contents($ini, $iniBody) === false) {
            throw new RuntimeException('Could not write HTTP fixture');
        }
        $code = '$_SERVER["HTTP_HOST"] = ' . var_export($httpHost, true) . ';'
            . '$_SERVER["REQUEST_METHOD"] = "GET";'
            . 'require ' . var_export($diagnostic, true) . ';';
        $proc = proc_open([PHP_BINARY, '-r', $code], [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
        ], $pipes, dirname(__DIR__), ['SIF_RUNTIME_SECRETS_FILE' => $ini]);
        if (!is_resource($proc)) {
            throw new RuntimeException('Could not run isolated HTTP diagnostic: ' . $label);
        }
        fclose($pipes[0]);
        $output = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($proc) !== 0) {
            throw new RuntimeException('HTTP diagnostic process failed: ' . $label . ' ' . substr($stderr, 0, 100));
        }
        $formFound = str_contains($output, 'Comprovació DEV');
        if ($formFound !== $expectedForm
            || ($expectedForm === false && !str_contains($output, 'Not found'))
            || str_contains($output, str_repeat('X', 40))) {
            throw new RuntimeException('HTTP diagnostic runtime/guard mismatch: ' . $label);
        }
    }

    echo 'UC-014 PAY-DEV preflight: ' . count($cases)
        . ' gateway/PHPMailer + ' . count($httpCases)
        . ' HTTP runtime/guard isolated cases PASS (no DB/SMTP/network)' . PHP_EOL;
} finally {
    @unlink($ini);
}
