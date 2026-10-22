<?php
declare(strict_types=1);

// Native CLI regression: never opens a DB or uses real credentials.
$script = dirname(__DIR__) . '/scripts/uc081-notification-origin-preflight.php';
$source = file_get_contents($script);
if (!is_string($source)) throw new RuntimeException('Preflight source unavailable');
$passed = 0;
$check = static function (bool $valid, string $label) use (&$passed): void {
    if (!$valid) throw new RuntimeException($label);
    ++$passed;
};
$check(str_contains($source, "if (PHP_SAPI !== 'cli')"), 'CLI-only entrypoint');
$check(str_contains($source, 'if ($environment !== ' + "'development'" + ')'), 'Exact development environment gate');
$check(str_contains($source, "require_once dirname(__DIR__) . '/ConnexioIntranet.php'"), 'Canonical read-only connection');
$check(str_contains($source, '$connection->prepare('), 'SELECT-only reader API');
$check(str_contains($source, 'SELECT ID_EVENT_ORIGEN, UUID_INCIDENCIA_SIF'), 'Minimal projected columns');
$check(str_contains($source, 'CATEGORIA IN (?, ?)'), 'Both categories as bound parameters');
$check(str_contains($source, 'LIMIT 1001'), 'Hard bounded query');
$check(str_contains($source, 'SifIncidentNotificationOriginGuard::inspect('), 'Pure origin classifier shared with sync');
$check(!preg_match('/\b(?:INSERT\s+INTO|UPDATE\s+|DELETE\s+FROM|REPLACE\s+INTO|GET_LOCK|RELEASE_LOCK|FOR\s+UPDATE)\b/i', $source),
    'No write or advisory-lock SQL in CLI diagnostic');

foreach (['', 'production', 'preproduction', 'test', 'dev', 'development'] as $environment) {
    // Explicitly replace, never inherit real connector/DB credentials.
    $env = [
        'SIF_ENV' => $environment,
        'SIF_LEGACY_INTRANET_DB_DSN' => 'not-a-mysql-dsn',
        'SIF_LEGACY_INTRANET_DB_USER' => 'synthetic',
        'SIF_LEGACY_INTRANET_DB_PASSWORD' => 'PRIVATE_SENTINEL_NOT_FOR_OUTPUT',
        'INTRA_NOTIFICACIONS_SYNC_ENABLED' => '0',
    ];
    $process = proc_open([PHP_BINARY, '-n', $script],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
    if (!is_resource($process)) throw new RuntimeException('Cannot run CLI preflight');
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $exitCode = proc_close($process);
    $result = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
    $check($exitCode === 2, 'CLI preflight never approves unconfigured environment');
    $check(($result['ok'] ?? true) === false, 'Unconfigured query is not reported as successful');
    $check(($result['read_only'] ?? null) === true
        && ($result['activation_authorized'] ?? null) === false
        && ($result['production_authorized'] ?? null) === false, 'Output cannot authorize activation');
    $check(($result['status'] ?? '') === ($environment === 'development'
        ? 'QUERY_FAILED' : 'ENVIRONMENT_BLOCKED'), 'Safe environment-specific denial');
    $check(!str_contains($stdout . $stderr, 'PRIVATE_SENTINEL_NOT_FOR_OUTPUT')
        && !str_contains($stdout . $stderr, 'not-a-mysql-dsn')
        && !str_contains($stdout . $stderr, '/mnt/')
        && $stderr === '', 'No credentials, DSN, local path or warning leaked');
}

echo "PASS {$passed} UC-081 notification-origin CLI offline assertions; no database access\n";
