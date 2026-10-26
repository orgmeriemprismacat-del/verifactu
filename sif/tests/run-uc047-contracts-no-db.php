<?php

declare(strict_types=1);

/**
 * Reproducible UC-047 no-DB core contracts. Each child has isolated globals
 * and fakes. Never starts the Redsys worker or makes a DB connection.
 */
$scripts = [
    'Contract/uc047-worker-release-mutations-no-db.php',
    'Contract/uc047-worker-writer-preflight-no-db.php',
    'Contract/uc047-pack-cutover-legacy-summary-no-db.php',
    'Contract/uc047-journal-checkpoint-postconditions-no-db.php',
    'Contract/uc047-journal-header-identity-no-db.php',
    'Contract/uc047-journal-error-code-no-db.php',
    'Contract/uc047-legacy-marker-per-state-no-db.php',
    'Contract/uc047-journal-illegal-transition-no-db.php',
    'Contract/uc047-journal-begin-item-no-db.php',
    'Contract/uc047-revision-postconditions-no-db.php',
    'Contract/uc047-projection-key-provenance-no-db.php',
    'Contract/uc047-web-orphan-history-no-db.php',
    'run-uc047-strict-reader-no-db.php',
    'run-uc047-web-reader-no-db.php',
    'Contract/uc047-web-writer-credentials-no-db.php',
];
$total = 0;
$failures = 0;
foreach ($scripts as $script) {
    $path = __DIR__ . '/' . $script;
    if (!is_file($path)) {
        fwrite(STDERR, "[FAIL] Missing UC-047 contract {$script}\n");
        $failures++;
        continue;
    }
    $proc = proc_open([PHP_BINARY, $path],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($proc)) {
        fwrite(STDERR, "[FAIL] Cannot run UC-047 contract {$script}\n");
        $failures++;
        continue;
    }
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($proc);
    if ($exit !== 0 || $err !== '' || !preg_match('/:\s*(\d+)\s+PASS\s*\/?\s*(\d+)\s+FAIL/', $out, $matches)
        || (int) ($matches[2] ?? 1) !== 0) {
        fwrite(STDERR, "[FAIL] {$script} (exit {$exit})\n{$out}{$err}");
        $failures++;
        continue;
    }
    $count = (int) $matches[1];
    $total += $count;
    echo "[PASS] {$script}: {$count} assertions\n";
}
echo "UC-047 core contract runner: {$total} PASS / {$failures} FAIL\n";
exit($failures === 0 ? 0 : 1);
