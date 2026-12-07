<?php

declare(strict_types=1);

/**
 * Execute every independent UC-020b fakePDO/pure PHP runner in fresh processes.
 * No HTTP endpoints, MySQL, SMTP, AEAT, Redsys or migrations.
 * Child stderr uses a private temporary file, removed after collection.
 * Missing runners are failures, never silent skips. Works for local checkout/CI.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }

$root = dirname(__DIR__, 2);
$files = [
    'sif/tests/run-uc020b-economic-effects-offline.php',
    'sif/tests/run-uc020b-commit-acknowledgement-offline.php',
    'sif/tests/run-uc020b-sensitive-invoice-projection-pure.php',
    'sif/tests/run-uc020b-case-registration-fakepdo.php',
    'sif/tests/run-uc020b-approved-amount-fakepdo.php',
    'sif/tests/run-uc020b-denial-offer-pure.php',
    'sif/tests/run-uc020b-projection-preflight-fakepdo.php',
    'sif/tests/run-uc020b-projection-payload-pure.php',
    'sif/tests/run-uc020b-projection-journal-fakepdo.php',
    'sif/tests/run-uc020b-projection-reconfirmation-fakepdo.php',
    'sif/tests/run-uc020b-projection-recovery-pure.php',
    'sif/tests/run-uc020b-web-projection-writer-fakepdo.php',
    'sif/tests/run-uc020b-projection-finalizer-fakepdo.php',
    'sif/tests/run-uc020b-public-line-pure.php',
    'sif/tests/run-uc020b-web-receipt-verifier-fakepdo.php',
    'sif/tests/run-uc020b-projection-coordinator-pure.php',
    'sif/tests/run-uc020b-authorized-projection-adapter-pure.php',
    'sif/tests/run-uc020b-projection-entry-boundary-fakepdo.php',
    'sif/tests/run-uc020b-factory-flow-fakepdo.php',
    'sif/tests/run-uc020b-canonical-backend-fakepdo.php',
    'sif/tests/run-uc020b-legacy-inspector-pure.php',
    'sif/tests/run-uc020b-documentary-ap-decision-pure.php',
    'sif/tests/run-uc020b-projection-route-config-offline.php',
    'sif/tests/run-uc020b-postdone-notification-pure.php',
    'sif/tests/run-uc020b-neutral-notification-plan-pure.php',
    'sif/tests/run-uc020b-neutral-notification-outbox-fakepdo.php',
    'intranet/tests/uc020b-secretaria-evidence-gate-pure.php',
    'intranet/tests/uc020b-secretaria-page-static.php',
    'sif/tests/run-uc020b-case-intake-authority-fakepdo.php',
    'sif/tests/run-uc020b-pending-web-enrollment-fakepdo.php',
    'sif/tests/run-uc020b-intake-surface-static.php',
    'intranet/tests/uc020b-signed-case-intake-pure.php',
    'web/tests/uc020b_sensitive_admission_pure.php',
    'web/tests/uc020b_pending_enrollment_writer_fakepdo.php',
    'web/tests/uc020b_pending_selection_pure.php',
    'web/tests/uc020b_pending_stage_recovery_fakepdo.php',
    'web/tests/uc020b_pending_stage_recovery_cli_offline.php',
    'web/tests/uc020b_schema_readiness_fakepdo.php',
    'web/tests/uc020b_schema_readiness_cli_offline.php',
    'sif/tests/run-uc020b-web-commercial-stager-fakepdo.php',
    'sif/tests/run-uc020b-pending-receipt-integrity-pure.php',
    'web/tests/uc020b_web_stage_hmac_pure.php',
    'web/tests/uc020b_web_stage_curl_failclosed_pure.php',
    'web/tests/uc020b_pending_ui_static.php',
    'intranet/tests/uc020b-projection-transport-pure.php',
    'intranet/tests/uc020b-projection-curl-pure.php',
];

if (($argv[1] ?? '') === '--list' && count($argv) === 2) {
    echo implode(PHP_EOL, $files), PHP_EOL;
    exit(0);
}
if (count($argv) > 2 || (isset($argv[1]) && !str_starts_with($argv[1], '--only='))) {
    fwrite(STDERR, 'Usage: php run-uc020b-offline-suite.php [--list|--only=basename,basename]' . PHP_EOL);
    exit(2);
}
if (isset($argv[1])) {
    $requested = explode(',', substr($argv[1], strlen('--only=')));
    if ($requested === [] || in_array('', $requested, true) || count(array_unique($requested)) !== count($requested)) {
        fwrite(STDERR, 'UC020b duplicate or empty test selection.' . PHP_EOL);
        exit(2);
    }
    $selected = [];
    foreach ($requested as $name) {
        $matches = array_values(array_filter($files, static fn (string $file): bool => basename($file) === $name));
        if (count($matches) !== 1) {
            fwrite(STDERR, 'UC020b unknown test name; execution refused.' . PHP_EOL);
            exit(2);
        }
        $selected[] = $matches[0];
    }
    $files = $selected;
}

$success = 0;
$failure = 0;
foreach ($files as $relative) {
    $absolute = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
    if (!is_file($absolute) || !is_readable($absolute)) {
        ++$failure;
        fwrite(STDERR, '[FAIL] Missing UC020b runner: ' . $relative . PHP_EOL);
        continue;
    }
    // The cURL mock must not load the native extension or contact a server.
    $command = [PHP_BINARY];
    if (in_array($relative, [
        'web/tests/uc020b_web_stage_curl_failclosed_pure.php',
        'intranet/tests/uc020b-projection-curl-pure.php',
    ], true)) {
        $command[] = '-n';
        $command[] = '-d';
        $command[] = 'disable_functions=curl_init,curl_setopt_array,curl_exec,curl_getinfo,curl_close';
    }
    $command[] = $absolute;
    // Two sequential blocking pipe reads can deadlock on a failing child
    // with large stderr. Use the same safe capture as the UC-020 runner.
    $errorLog = tempnam(sys_get_temp_dir(), 'uc020b-offline-');
    if ($errorLog === false) {
        ++$failure;
        fwrite(STDERR, '[FAIL] Could not capture UC020b runner: ' . $relative . PHP_EOL);
        continue;
    }
    @chmod($errorLog, 0600);
    $process = proc_open($command, [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $errorLog, 'w'],
    ], $pipes, $root);
    if (!is_resource($process)) {
        @unlink($errorLog);
        ++$failure;
        fwrite(STDERR, '[FAIL] Could not start UC020b runner: ' . $relative . PHP_EOL);
        continue;
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $exit = proc_close($process);
    $stderr = file_get_contents($errorLog, false, null, 0, 1600);
    @unlink($errorLog);
    if ($exit !== 0) {
        ++$failure;
        fwrite(STDERR, '[FAIL] ' . $relative . ' exit=' . (string)$exit . PHP_EOL);
        if (is_string($stderr) && $stderr !== '') fwrite(STDERR, $stderr);
        if (is_string($stdout) && $stdout !== '') fwrite(STDERR, substr($stdout, -1600));
        continue;
    }
    ++$success;
    $lines = preg_split('/\R/', trim((string)$stdout));
    $last = is_array($lines) && $lines !== [] ? (string)end($lines) : '';
    echo '[PASS] ', $relative, ': ', substr($last, -240), PHP_EOL;
}

echo 'UC020b offline suite: ', $success, ' runners PASS / ', $failure, ' FAIL', PHP_EOL;
exit($failure === 0 && $success > 0 ? 0 : 1);
