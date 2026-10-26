<?php

declare(strict_types=1);

// Actual entrypoints, isolated environment, invalid configuration only.
// Every case must fail before SQL/transport. No database or remote credentials.
$root = dirname(__DIR__, 2);
$tmp = sys_get_temp_dir() . '/uc077-cli-' . bin2hex(random_bytes(8));
mkdir($tmp, 0700);
$secret = 'UC077_SYNTHETIC_SECRET_MUST_NOT_LEAK';
$badIni = $tmp . '/' . $secret . '.ini';
file_put_contents($badIni, 'SIF_DB_PASSWORD = "unterminated');
$cases = [
    ['worker unknown flag', 'run-aeat-worker.php', ['--send-test', '--send-prodution'], 'missing', 'arguments invalid'],
    ['worker duplicate target', 'run-aeat-worker.php', ['--send-test', '--send-test'], 'missing', 'arguments invalid'],
    ['worker duplicate recovery', 'run-aeat-worker.php', ['--send-test', '--recover-stale', '--recover-stale'], 'missing', 'arguments invalid'],
    ['worker absent target', 'run-aeat-worker.php', [], 'missing', 'Choose exactly one'],
    ['worker conflicting targets', 'run-aeat-worker.php', ['--send-test', '--send-production'], 'missing', 'Choose exactly one'],
    ['worker invalid private INI', 'run-aeat-worker.php', ['--send-test'], 'bad', 'configuration invalid'],
    ['publisher unknown flag', 'publish-aeat-alerts.php', ['--publsh'], 'bad', 'publisher blocked'],
    ['publisher duplicate flag', 'publish-aeat-alerts.php', ['--publish', '--publish'], 'bad', 'publisher blocked'],
    ['publisher duplicate limit', 'publish-aeat-alerts.php', ['--limit=1', '--limit=2'], 'bad', 'publisher blocked'],
    ['publisher conflicting modes', 'publish-aeat-alerts.php', ['--publish', '--dry-run'], 'bad', 'publisher blocked'],
    ['publisher excessive limit', 'publish-aeat-alerts.php', ['--limit=101'], 'bad', 'publisher blocked'],
    ['publisher zero limit', 'publish-aeat-alerts.php', ['--limit=0'], 'bad', 'publisher blocked'],
    ['publisher invalid private INI', 'publish-aeat-alerts.php', [], 'bad', 'publisher blocked'],
    ['publisher invalid retry configuration', 'publish-aeat-alerts.php', ['--dry-run'], 'missing', 'publisher blocked'],
];
$passed = 0; $failed = 0;
try {
    foreach ($cases as [$name, $script, $args, $ini, $expected]) {
        $env = getenv();
        foreach (array_keys($env) as $key) {
            if (str_starts_with($key, 'SIF_')) { unset($env[$key]); }
        }
        $env['SIF_ENV'] = 'test';
        $env['SIF_RUNTIME_SECRETS_FILE'] = $ini === 'bad' ? $badIni : $tmp . '/missing.ini';
        $env['SIF_AEAT_CERT_PASSWORD'] = $secret;
        $env['SIF_AEAT_MAX_ATTEMPTS'] = '0'; // fail if config reached; never SQL
        $process = proc_open([PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'log_errors=0', $root . '/sif/scripts/' . $script, ...$args],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $env);
        if (!is_resource($process)) { throw new RuntimeException('Cannot start CLI fixture'); }
        fclose($pipes[0]); $stdout = stream_get_contents($pipes[1]); $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]); $code = proc_close($process);
        $ok = $code === 1 && $stdout === '' && str_contains($stderr, $expected)
            && !str_contains($stderr, $secret) && !str_contains($stderr, $tmp)
            && !str_contains($stderr, 'Warning') && !str_contains($stderr, 'Stack trace');
        if ($script === 'publish-aeat-alerts.php') {
            $decoded = json_decode($stderr, true);
            $ok = $ok && is_array($decoded) && ($decoded['ok'] ?? null) === false;
        }
        if ($ok) { ++$passed; echo "[PASS] {$name}\n"; }
        else { ++$failed; fwrite(STDERR, "[FAIL] {$name}: unexpected exit/output boundary\n"); }
    }
} finally { unlink($badIni); rmdir($tmp); }
echo "UC077 CLI boundaries: {$passed} passed, {$failed} failed; no SQL/HTTP\n";
exit($failed ? 1 : 0);
