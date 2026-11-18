<?php

declare(strict_types=1);

/**
 * UC-058 development-only OFFLINE implementation gate.
 * Only fixed, source-only or fake-PDO test scripts are invoked.
 * No live MySQL, HTTP, Redsys, SMTP, DDL, FTP or fiscal writer.
 * A PASS does not mean the joint UC is validated at DEV/TEST.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1
    || in_array(strtolower(trim((string) getenv('SIF_ENV'))), ['production', 'preproduction'], true)) {
    fwrite(STDERR, "UC-058 offline implementation gate is CLI-only and not for PRE/PROD\n");
    exit(2);
}
$files = [
    'Contract/uc058-active-template-coverage-no-db.php',
    'run-uc058-contracts-no-db.php',
    'Contract/uc058-manual-postclaim-json-pure.php',
    'run-uc058-supplemental-postclaim-json-no-db.php',
    'run-uc058-notification-uuid-scope-no-db.php',
    'run-uc058-private-read-silent-pdo-no-db.php',
    // CURS original TPV: signed outcome, seven distinct notices, WEB params
    // SMTP, isolated scoped worker and synthetic no-write PDO contracts.
    'run-uc058-legacy-web-params-smtp-no-db.php',
    'run-uc058-course-legacy-notice-policy-no-db.php',
    'run-uc058-course-legacy-notice-planner-no-db.php',
    'run-uc058-course-legacy-notice-composer-no-db.php',
    'run-uc058-denied-payment-policy-no-db.php',
    'run-uc058-denied-worker-contract-no-db.php',
    'run-uc058-denied-pre-send-recovery-no-db.php',
    'run-uc058-denied-original-mail-no-db.php',
    'run-uc058-denied-retry-link-no-db.php',
    'run-uc058-key-encriptar-repository-audit-no-db.php',
    'run-uc014-signed-denial-retry-offline.php',
    'run-uc058-course-legacy-inspector-signed-denial-no-db.php',
    'run-uc058-course-legacy-smtp-gate-no-db.php',
    'run-uc058-course-legacy-preflight-static-no-db.php',
    'run-uc058-postpayment-aeat-diagnostic-no-db.php',
    'run-uc058-aeat-mail-clock-diagnostic-contract-no-db.php',
    'run-uc058-aeat-accepted-with-errors-mail-no-db.php',
    'run-uc058-original-payment-resguard-no-db.php',
    'run-uc058-positive-pack-group-original-mail-no-db.php',
    'run-uc058-original-corporate-signature-no-db.php',
    'run-uc058-original-mail-details-no-db.php',
    'run-uc058-original-course-full-template-no-db.php',
    'run-uc058-campus-fractions-original-no-db.php',
    'run-uc058-outbox-pdo-guards-no-db.php',
    'run-uc058-uc111-journal-membership-no-db.php',
    'run-uc058-outbox-enqueue-idempotency-no-db.php',
    'run-uc058-cli-operator-safety-no-db.php',
    'run-uc058-operator-transaction-fences-no-db.php',
    'run-uc058-manual-postclaim-state-no-db.php',
    'run-uc058-manual-notice-begin-no-db.php',
    'run-uc058-postcommit-summary-guard-no-db.php',
    'run-uc058-postcommit-exception-boundary-no-db.php',
    'Contract/uc002-023-047-058-code-wiring-pure.php',
    'run-uc002-ordinary-postcommit-notice-no-db.php',
    'run-uc023-family-postcommit-recovery-no-db.php',
    'run-uc002-manual-notice-offline.php',
    'run-uc047-contracts-no-db.php',
    'run-uc047-offline.php',
];
$results = [];
foreach ($files as $script) {
    $file = __DIR__ . '/' . $script;
    if (!is_file($file) || is_link($file) || !is_readable($file)) {
        $results[] = ['test' => $script, 'status' => 'MISSING_OR_UNREADABLE'];
        continue;
    }
    $proc = proc_open(
        [PHP_BINARY, $file],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__, 2)
    );
    if (!is_resource($proc)) {
        $results[] = ['test' => $script, 'status' => 'CANNOT_START'];
        continue;
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($proc);
    // Avoid publishing test internals or SQL if a test fails.
    $results[] = [
        'test' => $script,
        'status' => $exit === 0 && $errors === '' ? 'PASS' : 'FAIL',
        'exit_code' => $exit,
        'stdout_bytes' => is_string($output) ? strlen($output) : 0,
        'stderr_bytes' => is_string($errors) ? strlen($errors) : 0,
    ];
}
$passed = count(array_filter($results, static fn (array $item): bool =>
    ($item['status'] ?? null) === 'PASS'
));
echo json_encode([
    'uc' => 'UC-058',
    'status' => $passed === count($files) ? 'OFFLINE_PASS_ENVIRONMENT_PENDING' : 'NO_GO_OFFLINE',
    'pass' => $passed,
    'fail_or_missing' => count($files) - $passed,
    'tests' => $results,
    'mysql_tested' => false,
    'http_tested' => false,
    'smtp_tested' => false,
    'deployment_approved' => false,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), PHP_EOL;
exit($passed === count($files) ? 0 : 1);
