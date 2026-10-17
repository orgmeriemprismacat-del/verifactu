<?php
declare(strict_types=1);

/**
 * UC-020d: deterministic offline-only regression runner.
 * No DB, HTTP, SMTP, Redsys, migrations, hosting or environment flags.
 * Child processes isolate test globals and class declarations.
 */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    fwrite(STDERR, "NO EXECUTAT: CLI with proc_open is required.\n");
    exit(2);
}

$expected = [
    'uc020d_atomic_coupon_fingerprint_test.php' => 24,
    'uc020d_timestamp_zone_model_test.php' => 4,
    'uc020d_base_tariff_proof_test.php' => 19,
    'uc020d_promotion_input_pure_test.php' => 11,
    'uc020d_canonical_coupon_code_test.php' => 19,
    'uc020d_single_coupon_acum_pure_test.php' => 16,
    'uc020d_personal_acum_preview_pure_test.php' => 16,
    'uc020d_snapshot_provenance_pure_test.php' => 18,
    'uc020d_mysql_isolation_policy_test.php' => 14,
    'uc020d_meeting_claim_guard_pure_test.php' => 19,
    'uc020d_meeting_canonical_scope_pure_test.php' => 30,
    'uc020d_course_binding_pure_test.php' => 20,
    'uc020d_unique_promotion_note_pure_test.php' => 21,
    'uc020d_promotion_mail_description_pure_test.php' => 28,
    'uc020d_promotion_email_template_pure_test.php' => 18,
    'uc020d_pricing_rollback_pure_test.php' => 10,
    'uc020d_zero_net_checkout_gate_pure_test.php' => 22,
    'uc020d_course_engine_preflight_pure_test.php' => 19,
    'uc020d_snapshot_readiness_pure_test.php' => 29,
    'uc020d_meeting_madrid_clock_pure_test.php' => 12,
    'uc020d_meeting_endpoint_offline_mock_test.php' => 101,
];

$selected = $expected;
if ($argc === 2 && str_starts_with($argv[1], '--only=')) {
    $names = explode(',', substr($argv[1], strlen('--only=')));
    if (!$names || count($names) !== count(array_unique($names))) {
        fwrite(STDERR, "REFUSED: duplicate or missing test selector.\n");
        exit(2);
    }
    $selected = [];
    foreach ($names as $name) {
        if (!array_key_exists($name, $expected)) {
            fwrite(STDERR, "REFUSED: unknown offline test.\n");
            exit(2);
        }
        $selected[$name] = $expected[$name];
    }
} elseif ($argc !== 1) {
    fwrite(STDERR, "REFUSED: unsupported arguments.\n");
    exit(2);
}

$total = 0;
foreach ($selected as $filename => $count) {
    $file = __DIR__ . DIRECTORY_SEPARATOR . $filename;
    if (!is_file($file)) {
        fwrite(STDERR, "NO EXECUTAT: required pure test missing: {$filename}\n");
        exit(2);
    }
    // Array commands do not invoke a shell. -n prevents loading private
    // system PHP configuration or enabled DB extensions for these tests.
    $pipes = [];
    $process = proc_open(
        [PHP_BINARY, '-n', $file],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        __DIR__,
        ['SIF_ENV' => 'test']
    );
    if (!is_resource($process)) {
        fwrite(STDERR, "NO EXECUTAT: PHP test process could not start.\n");
        exit(2);
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    if ($exitCode !== 0 || !is_string($stdout)
        || preg_match('/\\b' . $count . ' PASS\\b/', $stdout) !== 1) {
        fwrite(STDERR, "FAIL: {$filename}, exit={$exitCode}; "
            . substr((string) $stderr, 0, 500) . "\n");
        exit(1);
    }
    echo "{$filename}: {$count} PASS\n";
    $total += $count;
}
echo "UC020d offline pure: {$total} PASS, 0 FAIL; MySQL/HTTP/E2E NO EXECUTAT\n";
