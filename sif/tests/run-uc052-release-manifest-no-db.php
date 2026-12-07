<?php

declare(strict_types=1);

/**
 * UC-052: run the exact PAY release manifest contract against disposable JSON.
 * No application config, PDO, credentials, live release or network are loaded.
 */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    throw new RuntimeException('PHP CLI with proc_open required');
}
$script = dirname(__DIR__) . '/tests/run-uc052-release-manifest-contract.php';
$source = file_get_contents($script);
if (!is_string($source) || $source === '') {
    throw new RuntimeException('Missing UC-052 release manifest contract');
}
$blob = sha1('blob ' . strlen($source) . "\0" . $source);
$required = [
    'database/migrations/2026_10_12_000010_add_redsys_intent_revocation.sql',
    'scripts/process-redsys-callback-queue.php',
    'scripts/preflight-redsys-callback-queue.php',
    'scripts/verify-redsys-callback-queue-health.php',
    'scripts/inspect-redsys-callback-queue.php',
];
$cases = [
    ['complete', ['sifFiles' => $required], 0, []],
    ...array_map(
        static fn (string $missing): array => [
            'missing ' . $missing,
            ['sifFiles' => array_values(array_diff($required, [$missing]))],
            1,
            [$missing],
        ],
        $required
    ),
    ['empty', ['sifFiles' => []], 1, $required],
    ['non-string path', ['sifFiles' => [...$required, 12]], 1, null],
    ['duplicate path', ['sifFiles' => [...$required, $required[0]]], 1, null],
    ['missing sifFiles', ['kind' => 'PAY'], 1, null],
    ['malformed JSON', '{invalid json', 1, null],
];
$tmp = sys_get_temp_dir() . '/uc052-release-' . bin2hex(random_bytes(12));
if (!mkdir($tmp, 0700)) {
    throw new RuntimeException('Cannot create test fixture');
}
$pass = 0;
$fail = 0;
try {
    echo "UC-052 PAY release contract | PHP ", PHP_VERSION, " | git_blob=", $blob, PHP_EOL;
    foreach ($cases as $index => [$name, $manifest, $expectedExit, $expectedMissing]) {
        $path = $tmp . '/manifest-' . $index . '.json';
        $body = is_string($manifest) ? $manifest : json_encode($manifest, JSON_THROW_ON_ERROR);
        if (file_put_contents($path, $body) !== strlen($body)) {
            throw new RuntimeException('Could not create synthetic manifest');
        }
        $proc = proc_open(
            [PHP_BINARY, '-n', '-d', 'display_errors=stderr', '-d', 'log_errors=0', $script, $path],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $tmp
        );
        if (!is_resource($proc)) {
            throw new RuntimeException('Could not run fixture');
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);
        $data = json_decode($stdout, true);
        $ok = $exit === $expectedExit && $stderr === ''
            && is_array($data)
            && ($data['uc'] ?? null) === 'UC-052'
            && ($data['read_only'] ?? null) === true
            && ($data['ok'] ?? null) === ($expectedExit === 0);
        if ($expectedMissing !== null) {
            $ok = $ok && ($data['missing'] ?? null) === $expectedMissing
                && ($data['required'] ?? null) === $required;
        } else {
            $ok = $ok && ($data['error'] ?? null) === 'UC052_RELEASE_MANIFEST_CONTRACT_UNAVAILABLE';
        }
        $ok ? $pass++ : $fail++;
        echo json_encode(['case' => $name, 'result' => $ok ? 'PASS' : 'FAIL', 'live_release' => false]), PHP_EOL;
        unlink($path);
    }
} finally {
    foreach (glob($tmp . '/manifest-*.json') ?: [] as $file) {
        unlink($file);
    }
    rmdir($tmp);
}
echo "UC-052 PAY manifest: {$pass} PASS / {$fail} FAIL (synthetic).\n";
exit($fail === 0 ? 0 : 1);
