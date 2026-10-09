<?php

require dirname(__DIR__) . '/src/autoload.php';

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$baseDir = dirname(__DIR__);
$config = require $baseDir . '/config/sif.php';
$environment = strtolower(trim((string) ($config['env'] ?? 'local')));
$uuidVersion = strtolower(trim((string) ($argv[1] ?? '')));

$result = [
    'ok' => false,
    'scope' => 'uc-010-preproduction-verification-read-only',
    'production_authorized' => false,
    'environment' => $environment,
    'executed_at' => (new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid')))->format(DATE_ATOM),
    'php_version' => PHP_VERSION,
    'uuid_version' => $uuidVersion,
    'checks' => [],
];

$result['checks']['environment_is_test_or_preproduction'] = in_array(
    $environment,
    ['test', 'preproduction'],
    true
);
$result['checks']['uuid_version_valid'] =
    preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $uuidVersion) === 1;

if (!$result['checks']['environment_is_test_or_preproduction']
    || !$result['checks']['uuid_version_valid']
) {
    $result['failed'] = failedChecks($result['checks']);
    $result['usage'] = 'php sif/scripts/verify-version-governance-preproduction.php UUID_VERSION';
    output($result, 1);
}

$preflight = runJsonCommand(
    [PHP_BINARY, $baseDir . '/scripts/preflight-version-governance.php'],
    $baseDir
);
$result['preflight'] = $preflight['json'];
$result['checks']['preflight_exit_zero'] = $preflight['exit_code'] === 0;
$result['checks']['preflight_ok'] = ($preflight['json']['ok'] ?? false) === true;
$result['checks']['preflight_not_production_authorized'] =
    ($preflight['json']['production_authorized'] ?? null) === false;

$panelE2e = runJsonCommand(
    [PHP_BINARY, $baseDir . '/scripts/e2e-version-panel.php'],
    $baseDir
);
$result['panel_e2e'] = $panelE2e['json'];
$result['checks']['panel_e2e_exit_zero'] = $panelE2e['exit_code'] === 0;
$result['checks']['panel_e2e_ok'] = ($panelE2e['json']['ok'] ?? false) === true;
$result['checks']['panel_e2e_not_production_authorized'] =
    ($panelE2e['json']['production_authorized'] ?? null) === false;

$evidence = runJsonCommand(
    [PHP_BINARY, $baseDir . '/scripts/verify-version-governance-evidence.php', $uuidVersion],
    $baseDir
);
$result['evidence'] = $evidence['json'];
$result['checks']['evidence_exit_zero'] = $evidence['exit_code'] === 0;
$result['checks']['evidence_ok'] = ($evidence['json']['ok'] ?? false) === true;
$result['checks']['evidence_uuid_matches'] =
    strtolower(trim((string) ($evidence['json']['uuid_version'] ?? ''))) === $uuidVersion;
$result['checks']['evidence_environment_matches'] =
    strtolower(trim((string) ($evidence['json']['environment'] ?? ''))) === $environment;
$result['checks']['evidence_not_production_authorized'] =
    ($evidence['json']['production_authorized'] ?? null) === false;

$failed = failedChecks($result['checks']);
$result['ok'] = $failed === [];
if ($failed !== []) {
    $result['failed'] = $failed;
}

output($result, $result['ok'] ? 0 : 1);

function runJsonCommand(array $command, string $cwd): array
{
    $pipes = [];
    $process = proc_open(
        $command,
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes,
        $cwd,
        getenv(),
        ['bypass_shell' => true]
    );

    if (!is_resource($process)) {
        return [
            'exit_code' => 127,
            'json' => [
                'ok' => false,
                'error' => 'Could not start UC-010 verification command',
            ],
        ];
    }

    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    $json = json_decode(trim((string) $stdout), true);
    if (!is_array($json)) {
        $json = [
            'ok' => false,
            'error' => 'UC-010 verification command did not return JSON',
        ];
        if (trim((string) $stderr) !== '') {
            $json['stderr_present'] = true;
        }
    }

    return [
        'exit_code' => $exitCode,
        'json' => sanitizeEvidence($json),
    ];
}

function sanitizeEvidence(array $value): array
{
    $forbidden = [
        'secret',
        'password',
        'signature',
        'merchant_key',
        'certificate_password',
        'backup_reference',
        'storage_key',
        'evidence_json',
    ];

    $walk = static function ($item) use (&$walk, $forbidden) {
        if (!is_array($item)) {
            return $item;
        }

        $clean = [];
        foreach ($item as $key => $child) {
            $normalized = strtolower((string) $key);
            if (in_array($normalized, $forbidden, true)
                || str_contains($normalized, 'secret')
                || str_contains($normalized, 'password')
                || str_contains($normalized, 'signature')
                || str_contains($normalized, 'merchant_key')
                || str_contains($normalized, 'certificate_password')
            ) {
                continue;
            }
            $clean[$key] = $walk($child);
        }

        return $clean;
    };

    return $walk($value);
}

function failedChecks(array $checks): array
{
    return array_keys(array_filter(
        $checks,
        static fn ($ok): bool => $ok !== true
    ));
}

function output(array $result, int $exitCode): never
{
    echo json_encode(
        $result,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ), PHP_EOL;
    exit($exitCode);
}
