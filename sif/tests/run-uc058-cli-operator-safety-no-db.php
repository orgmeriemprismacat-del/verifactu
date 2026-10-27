<?php

declare(strict_types=1);

/**
 * UC-058: contradictory SMTP/dry-run scopes and operator recovery commands
 * must fail BEFORE loading secrets, opening PDO or sending mail.
 *
 * Runs the real CLI only with INVALID arguments (exit 2). It never invokes
 * a valid delivery, retry or reconciliation action. No DB/SMTP/HTTP.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1
    || in_array(strtolower(trim((string) getenv('SIF_ENV'))), ['production', 'preproduction'], true)) {
    fwrite(STDERR, "UC-058 CLI scope test is development-only\n");
    exit(2);
}

$runner = dirname(__DIR__) . '/scripts/run-payment-notifications.php';
$source = file_get_contents($runner);
if (!is_string($source)) {
    throw new RuntimeException('UC-058 CLI runner source unavailable');
}
token_get_all($source, TOKEN_PARSE);
$validationAt = strpos($source, 'Invalid notification runner scope.');
$secretsAt = strpos($source, "require dirname(__DIR__) . '/config/load-runtime-secrets.php';");
if ($validationAt === false || $secretsAt === false || $validationAt >= $secretsAt) {
    throw new RuntimeException('Invalid scope is not checked before private secrets are loaded');
}

$uuid = 'b7ba29c2-aae7-43e3-ae59-073912575b15';
$cases = [
    'send-then-dry' => ['--send-real', '--dry-run', '--uuid=' . $uuid],
    'dry-then-send' => ['--dry-run', '--send-real', '--uuid=' . $uuid],
    'dry-requeue' => ['--dry-run', '--requeue-pre-send=' . $uuid,
        '--operator=qa-test', '--reason=RECIPIENT_RECHECK'],
    'dry-reconcile' => ['--dry-run', '--reconcile-accepted=' . $uuid,
        '--attempt=' . $uuid, '--provider-ref=qa-test', '--evidence-ref=qa-test',
        '--operator=qa-test'],
    'invalid-send-uuid' => ['--uuid=not-a-uuid', '--send-real'],
    'invalid-attempt-uuid' => ['--reconcile-accepted=' . $uuid,
        '--attempt=not-a-uuid', '--provider-ref=qa-test', '--evidence-ref=qa-test',
        '--operator=qa-test'],
    'invalid-retry-uuid' => ['--requeue-pre-send=not-a-uuid',
        '--operator=qa-test', '--reason=RECIPIENT_RECHECK'],
    'mixed-recovery-actions' => ['--requeue-pre-send=' . $uuid,
        '--reconcile-accepted=' . $uuid, '--operator=qa-test', '--reason=RECIPIENT_RECHECK'],
];
$passed = 1;
foreach ($cases as $name => $args) {
    $command = array_merge([PHP_BINARY, $runner], $args);
    $process = proc_open(
        $command,
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname(__DIR__, 2),
        // A PHP file is not a valid runtime INI. If scope validation
        // accidentally moves after secrets loading, these probes fail.
        ['SIF_ENV' => 'local', 'SIF_RUNTIME_SECRETS_FILE' => __FILE__]
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start UC-058 CLI scope probe: ' . $name);
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 2 || $stdout !== ''
        || !is_string($stderr)
        || trim($stderr) !== 'Invalid notification runner scope.') {
        throw new RuntimeException('Unsafe CLI scope outcome: ' . $name);
    }
    ++$passed;
}

// An explicit UUID that cannot be sent must not be reported as exit 0.
// Static guard confirms classification without touching the outbox.
$blockAt = strpos($source, '$blocked = array_filter($results');
$exitAt = strpos($source, 'exit($blocked ? 1 : 0);', $blockAt === false ? 0 : $blockAt);
if ($blockAt === false || $exitAt === false || $exitAt <= $blockAt) {
    throw new RuntimeException('UC-058 operator review status classifier missing');
}
$block = substr($source, $blockAt, $exitAt - $blockAt);
foreach ([
    'REVIEW_REQUIRED', 'FAILED_PRE_SEND', 'AMBIGUOUS_REVIEW',
    'ACCEPTED_UNRECORDED_REVIEW', 'UNSUPPORTED_TEMPLATE_REVIEW',
    'NOT_FOUND', 'SENDING', 'FAILED', 'CANCELLED',
] as $status) {
    if (!str_contains($block, "'" . $status . "'")) {
        throw new RuntimeException('UC-058 status fails open: ' . $status);
    }
    ++$passed;
}

echo "UC-058 CLI/operator fail-closed: {$passed} PASS / 0 FAIL (no DB/SMTP)\n";
