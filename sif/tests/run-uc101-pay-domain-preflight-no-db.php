<?php

declare(strict_types=1);

// UC-101: read-only config-boundary tests. No MySQL, HTTP, or real secrets.
$preflight = dirname(__DIR__) . '/scripts/preflight-pay-domain.php';
if (!is_file($preflight)) {
    throw new RuntimeException('PAY preflight entrypoint missing');
}

$assertions = 0;
$verify = static function (bool $condition, string $label) use (&$assertions): void {
    ++$assertions;
    if (!$condition) {
        throw new RuntimeException('UC101 FAIL: ' . $label);
    }
};

$run = static function (array $override) use ($preflight, $verify): array {
    $fakeConfig = sys_get_temp_dir() . '/uc101-no-secrets-' . getmypid() . '.ini';
    $verify(!is_file($fakeConfig), 'isolated absent secrets file');
    $environment = array_merge([
        'PATH' => (string) getenv('PATH'),
        'SIF_RUNTIME_SECRETS_FILE' => $fakeConfig,
        'SIF_PAY_WEB_ROOT' => '',
        'SIF_ENV' => 'development',
        'SIF_REDSYS_EXPECTED_PAY_HOST' => 'pay-dev.prisma.cat',
        'SIF_REDSYS_RETURN_BASE_URL' => 'https://pay-dev.prisma.cat',
        'SIF_REDSYS_CALLBACK_URL' => 'https://pay-dev.prisma.cat/api/redsys/callback.php',
    ], $override);
    $process = proc_open([PHP_BINARY, $preflight], [
        ['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w'],
    ], $pipes, null, $environment);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot launch isolated PAY preflight');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    $verify($stderr === '', 'preflight has no PHP or secret errors');
    $verify($exit === 1, 'incomplete runtime must fail closed');
    $output = json_decode((string) $stdout, true);
    $verify(is_array($output) && ($output['ok'] ?? null) === false, 'valid JSON NO-GO');
    $verify(($output['scope'] ?? null) === 'local_files_and_configuration_only', 'no environment evidence claimed');
    $verify(($output['production_authorized'] ?? null) === false, 'no production approval');
    $verify(($output['checks']['private_runtime'] ?? null) === false, 'incomplete private runtime denied');
    return $output['checks'] ?? [];
};

$hosts = [
    'development' => 'pay-dev.prisma.cat',
    'test' => 'pay-test.prisma.cat',
    'preproduction' => 'pay-pre.prisma.cat',
    'production' => 'pay.prisma.cat',
];
$fields = [
    'pay_host_matches_environment',
    'redsys_return_origin_matches_environment',
    'redsys_callback_origin_matches_environment',
];

foreach ($hosts as $environment => $host) {
    $checks = $run([
        'SIF_ENV' => $environment,
        'SIF_REDSYS_EXPECTED_PAY_HOST' => $host,
        'SIF_REDSYS_RETURN_BASE_URL' => 'https://' . $host,
        'SIF_REDSYS_CALLBACK_URL' => 'https://' . $host . '/api/redsys/callback.php',
    ]);
    foreach ($fields as $field) {
        $verify(($checks[$field] ?? null) === true, $environment . ': ' . $field);
    }
}

$negative = [
    ['SIF_ENV' => 'development', 'SIF_REDSYS_EXPECTED_PAY_HOST' => 'pay.prisma.cat'],
    ['SIF_REDSYS_EXPECTED_PAY_HOST' => 'pay-dev.prisma.cat.attacker.invalid'],
    ['SIF_REDSYS_EXPECTED_PAY_HOST' => 'pay-dev.prisma.cat:443'],
    ['SIF_REDSYS_RETURN_BASE_URL' => 'https://pay.prisma.cat'],
    ['SIF_REDSYS_RETURN_BASE_URL' => 'https://pay-dev.prisma.cat/'],
    ['SIF_REDSYS_CALLBACK_URL' => 'https://pay-dev.prisma.cat/api/redsys/callback.php?x=1'],
    ['SIF_REDSYS_CALLBACK_URL' => 'http://pay-dev.prisma.cat/api/redsys/callback.php'],
    ['SIF_REDSYS_CALLBACK_URL' => 'https://pay-pre.prisma.cat/api/redsys/callback.php'],
    ['SIF_ENV' => 'local'],
    ['SIF_ENV' => ''],
];
foreach ($negative as $index => $override) {
    $checks = $run($override);
    $verify(in_array(false, array_map(static fn (string $field): bool => $checks[$field] ?? false, $fields), true),
        'negative mismatch ' . $index . ' must fail a host gate');
}

$checks = $run(['SIF_REDSYS_EXPECTED_PAY_HOST' => 'PAY-DEV.PRISMA.CAT']);
$verify(($checks['pay_host_matches_environment'] ?? false) === true, 'DNS hostname case insensitive');
$checks = $run([
    'SIF_REDSYS_EXPECTED_PAY_HOST' => '',
    'SIF_REDSYS_RETURN_BASE_URL' => '',
    'SIF_REDSYS_CALLBACK_URL' => '',
]);
foreach ($fields as $field) {
    $verify(($checks[$field] ?? true) === false, 'absent config fails: ' . $field);
}

echo "UC101 preflight: {$assertions} PASS, 0 FAIL (no DB/HTTP)\n";
