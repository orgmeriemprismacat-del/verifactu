<?php
declare(strict_types=1);

/**
 * UC-002 development acceptance runner. No implicit payment/release cutover.
 *
 * --offline: all pure/PDO-fake projection and receipt regressions.
 * --mysql-test: ONLY an explicitly approved, destructive sif_test* database.
 *
 * This runner never changes HTTP 503/410, release flags or the PAY manifest.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }

const UC002_OFFLINE_SUITES = [
    ['run-uc002-acceptance-gate-selftest.php'],
    ['run-uc002-postcommit-ack-guard-offline.php'],
    ['run-uc002-postcommit-receipt-source-offline.php'],
    ['run-uc002-ordinary-invoice-charge-scope-offline.php'],
    ['run-uc002-payment-date-postcondition-offline.php'],
    ['run-uc002-manual-replay-identity-offline.php'],
    ['run-uc002-manual-receipt-alias-consistency-offline.php'],
    ['run-uc002-web-projection-offline.php'],
    ['run-uc002-web-projection-cli-offline.php'],
    ['run-uc002-pay-manifest-candidate-offline.php'],
    ['run-uc002-pay-manifest-cli-offline.php'],
    ['run-uc002-release-contract-no-db.php', '--self-test'],
    ['run-uc002-composed-release-preflight-no-db.php'],
];

const UC002_FRONTEND_SUITES = [
    'uc002-ambiguous-payment-ui.test.cjs',
    'uc002-confirmed-browser-ack.test.cjs',
    'uc002-inflight-reopen.test.cjs',
    'uc002-invoice-journal-reload.test.cjs',
    'uc002-note-editor-modal-offline.test.cjs',
    // Include the Consulta alumne minimum merged through #1231 and both
    // composed UI/release fences. These are versioned tests, not an HTTP GO.
    'uc002-consulta-alumne-minimal-bridge.test.cjs',
    'uc002-existing-search-shortcut.test.cjs',
    'uc002-legacy-modal-guard.test.cjs',
    'uc002-legacy-modal-ui.test.cjs',
    'uc002-composed-release-fences.test.cjs',
    'uc002-note-editor-composition.test.cjs',
];

function uc002CanRunMysql(): bool
{
    if (getenv('SIF_ENV') !== 'test'
        || getenv('UC002_ALLOW_DESTRUCTIVE_MYSQL_TESTS') !== '1'
        || !extension_loaded('pdo_mysql')
        || !extension_loaded('mbstring')
        || !extension_loaded('openssl')) return false;
    $dsn = getenv('SIF_DB_DSN');
    if (!is_string($dsn) || !str_starts_with($dsn, 'mysql:')) return false;
    $values = [];
    foreach (explode(';', substr($dsn, 6)) as $part) {
        if (!str_contains($part, '=')) continue;
        [$k, $v] = array_map('trim', explode('=', $part, 2));
        $values[strtolower($k)] = $v;
    }
    return in_array(strtolower($values['host'] ?? ''), ['localhost', '127.0.0.1'], true)
        && preg_match('/^sif_test(?:_[a-z0-9_]+)?$/D', $values['dbname'] ?? '') === 1;
}

function uc002RunSuite(array $argv, string $root): array
{
    $file = $argv[0] ?? null;
    if (!is_string($file) || !preg_match('/^run-[a-z0-9-]+\.php$/D', $file)
        || !is_file($root . '/' . $file) || is_link($root . '/' . $file)) {
        return ['suite' => $file, 'exit_code' => 2, 'result' => 'MISSING_OR_UNSAFE_SUITE'];
    }
    $command = array_merge([PHP_BINARY, $root . '/' . $file], array_slice($argv, 1));
    $pipes = [];
    $proc = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    if (!is_resource($proc)) {
        return ['suite' => $file, 'exit_code' => 2, 'result' => 'COULD_NOT_START'];
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($proc);
    return [
        'suite' => $file,
        'exit_code' => $status,
        'result' => $status === 0 ? 'PASS' : 'FAIL',
        'last_output' => substr(trim((string) $stdout), -1200),
        'stderr' => substr(trim((string) $stderr), -1200),
    ];
}

function uc002RunFrontendSuite(string $name, string $root): array
{
    if (preg_match('/^uc002-[a-z0-9-]+\.test\.cjs$/D', $name) !== 1
        || !is_file($root . '/' . $name) || is_link($root . '/' . $name)) {
        return ['suite' => $name, 'exit_code' => 2, 'result' => 'MISSING_OR_UNSAFE_SUITE'];
    }
    $pipes = [];
    // CLI argument vector: never shell interpolation or JS from user input.
    $proc = proc_open(['node', $root . '/' . $name],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, $root);
    if (!is_resource($proc)) {
        return ['suite' => $name, 'exit_code' => 2, 'result' => 'NODE_UNAVAILABLE'];
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $status = proc_close($proc);
    return [
        'suite' => $name,
        'exit_code' => $status,
        'result' => $status === 0 ? 'PASS' : 'FAIL',
        'last_output' => substr(trim((string) $stdout), -1200),
        'stderr' => substr(trim((string) $stderr), -1200),
    ];
}

$mode = $argv[1] ?? '--offline';
if (count($argv) > 2 || !in_array($mode, ['--offline', '--mysql-test', '--list'], true)) {
    fwrite(STDERR, "Usage: php run-uc002-acceptance-gate.php [--offline|--mysql-test|--list]\n");
    exit(2);
}
$env = getenv('SIF_ENV');
if ($env !== false && !in_array($env, ['local', 'test'], true)) {
    fwrite(STDERR, "UC002 tests must never run in DEV/PRE/PROD runtime environments\n");
    exit(3);
}
if ($mode === '--mysql-test' && !uc002CanRunMysql()) {
    echo json_encode([
        'status' => 'MYSQL_TEST_UNAUTHORIZED_OR_UNAVAILABLE',
        'reason' => 'Requires SIF_ENV=test, local sif_test* SIF_DB_DSN, pdo_mysql and explicit destructive-test approval',
        'production_authorized' => false,
        'deploy_allowed' => false,
    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
    exit(3);
}
if ($mode === '--list') {
    echo json_encode([
        'offline_suites' => UC002_OFFLINE_SUITES,
        'frontend_suites' => UC002_FRONTEND_SUITES,
        'mysql_suite' => ['run-uc002-reconciled-receipts-mysql.php'],
        'mysql_test_is_destructive' => true,
        'production_authorized' => false,
        'deploy_allowed' => false,
    ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
    exit(0);
}
$results = [];
$root = __DIR__;
foreach (UC002_OFFLINE_SUITES as $suite) {
    $result = uc002RunSuite($suite, $root);
    $results[] = $result;
    // Fail closed, do not misclassify a partial suite as acceptance.
    if ($result['exit_code'] !== 0) break;
}
$phpPassed = count($results) === count(UC002_OFFLINE_SUITES)
    && array_reduce($results, static fn(bool $ok, array $r): bool =>
        $ok && $r['exit_code'] === 0, true);
if ($phpPassed) {
    $frontendRoot = dirname(__DIR__, 2) . '/intranet/tests';
    foreach (UC002_FRONTEND_SUITES as $suite) {
        $result = uc002RunFrontendSuite($suite, $frontendRoot);
        $results[] = $result;
        if ($result['exit_code'] !== 0) break;
    }
}
$offlinePassed = count($results) === count(UC002_OFFLINE_SUITES) + count(UC002_FRONTEND_SUITES)
    && array_reduce($results, static fn(bool $ok, array $r): bool =>
        $ok && $r['exit_code'] === 0, true);
if ($offlinePassed && $mode === '--mysql-test') {
    // The called runner uses TestDatabase::fresh(): it can migrate/TRUNCATE
    // only the explicitly named LOCAL sif_test* database.
    $results[] = uc002RunSuite(['run-uc002-reconciled-receipts-mysql.php'], $root);
}
$passed = $offlinePassed && ($mode !== '--mysql-test'
    || (count($results) === count(UC002_OFFLINE_SUITES) + count(UC002_FRONTEND_SUITES) + 1
        && $results[array_key_last($results)]['exit_code'] === 0));
echo json_encode([
    'uc' => 'UC-002',
    'mode' => $mode,
    'status' => !$passed ? 'NO_GO_TEST_FAILURE'
        : ($mode === '--offline' ? 'OFFLINE_PASS_MYSQL_PENDING' : 'MYSQL_FIXTURES_PASS_HTTP_PENDING'),
    'suites_expected' => count(UC002_OFFLINE_SUITES) + count(UC002_FRONTEND_SUITES)
        + (int) ($mode === '--mysql-test'),
    'suites_executed' => count($results),
    'results' => $results,
    'mysql_tested' => $mode === '--mysql-test' && $passed,
    'http_tested' => false,
    'production_authorized' => false,
    'deploy_allowed' => false,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
exit($passed ? 0 : 1);
