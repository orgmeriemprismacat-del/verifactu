<?php

declare(strict_types=1);

// Isolated processes avoid fixture class collisions; no MySQL, HTTP or SMTP tests.
$failed = 0;
foreach (['Contract/uc047-cli-projection-contract.php',
    'Contract/uc047-web-writer-credentials-no-db.php', 'run-uc047-focused-no-db.php',
    'run-uc047-versioned-no-db.php', 'run-uc047-web-reader-no-db.php',
    'Contract/uc047-web-orphan-history-no-db.php',
    'Contract/uc047-projection-key-provenance-no-db.php',
    'Contract/uc047-journal-checkpoint-postconditions-no-db.php',
    'Contract/uc047-journal-header-identity-no-db.php',
    'Contract/uc047-journal-error-code-no-db.php',
    'Contract/uc047-legacy-marker-per-state-no-db.php',
    'Contract/uc047-journal-illegal-transition-no-db.php',
    'Contract/uc047-journal-begin-item-no-db.php',
    'Contract/uc047-revision-postconditions-no-db.php',
    'Contract/uc047-worker-writer-preflight-no-db.php',
    'Contract/uc047-pack-cutover-legacy-summary-no-db.php',
    'Contract/uc047-worker-release-mutations-no-db.php', 'run-uc047-strict-reader-no-db.php'] as $script) {
    $process = proc_open([PHP_BINARY, __DIR__ . '/' . $script],
        [0 => ['pipe', 'r'], 1 => STDOUT, 2 => STDERR], $pipes);
    if (!is_resource($process)) { fwrite(STDERR, "Cannot execute {$script}\n"); exit(1); }
    fclose($pipes[0]);
    if (proc_close($process) !== 0) $failed++;
}
echo 'UC-047 offline runners: ' . ($failed === 0 ? 'PASS' : 'FAIL') . PHP_EOL;
exit($failed === 0 ? 0 : 1);
