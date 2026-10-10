<?php

declare(strict_types=1);

/**
 * Read-only by default: lint + source/test inventory.
 * --run-tests explicitly executes the destructive runner on an isolated sif_test* MySQL DB.
 * This tool NEVER authorizes deployment or turns on production/cutover flags.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}
if (count($argv) > 2 || !in_array($argv[1] ?? '', ['', '--run-tests'], true)) {
    fwrite(STDERR, "Usage: php sif/scripts/validate-consolidated-main.php [--run-tests]\n");
    exit(2);
}
$runTests = ($argv[1] ?? '') === '--run-tests';
$sifRoot = dirname(__DIR__);
$repoRoot = dirname($sifRoot);
$gitRevision = 'unavailable';
$gitDirty = null;
$git = static function (array $args) use ($repoRoot): ?string {
    $process = @proc_open(array_merge(['git', '-C', $repoRoot], $args),
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $repoRoot);
    if (!is_resource($process)) {
        return null;
    }
    fclose($pipes[0]);
    $out = trim((string) stream_get_contents($pipes[1]));
    stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return proc_close($process) === 0 ? $out : null;
};
$sha = $git(['rev-parse', 'HEAD']);
if ($sha !== null && preg_match('/^[a-f0-9]{40}$/D', $sha)) {
    $gitRevision = $sha;
    $gitStatus = $git(['status', '--porcelain']);
    $gitDirty = $gitStatus === null ? null : $gitStatus !== '';
}
$report = [
    'scope' => 'SIF integrated UC-014, UC-015, UC-016, UC-017, UC-019',
    'timestamp_utc' => gmdate('c'),
    'php' => PHP_VERSION,
    'commit' => $gitRevision,
    'working_tree_dirty' => $gitDirty,
    'mode' => $runTests ? 'isolated_mysql_suite' : 'static_only',
    'production_authorized' => false,
    'deployment_performed' => false,
    'cutover_performed' => false,
    'checks' => [],
    'syntax' => ['checked' => 0, 'failed' => []],
    'suite' => ['status' => 'NOT_EXECUTED'],
];
$read = static function (string $path) use ($repoRoot): string {
    $content = @file_get_contents($repoRoot . '/' . $path);
    return is_string($content) ? $content : '';
};
$invoice = $read('sif/src/Service/InvoiceService.php');
$coverage = strpos($invoice, '$this->assertCommercialCoverageAvailable($db, $payload)');
$sequence = strpos($invoice, '$this->sequences->next(');
$report['checks']['commercial_before_sequence'] =
    $coverage !== false && $sequence !== false && $coverage < $sequence;
$report['checks']['legacy_mapper_not_called'] = !str_contains($invoice, '->sealAndMap(');
$report['checks']['cross_year_replay_present'] =
    str_contains($invoice, 'withOriginalInvoiceFiscalYear');

$circuits = [
    'UC014_CURSO' => [
        'src/Service/CoursePaymentCommercialStager.php',
        'tests/Integration/RedsysCoursePaymentIntentServiceTest.php',
        'tests/Integration/RedsysInvoicePayloadBuilderTest.php',
    ],
    'UC015_PACK' => [
        'src/Service/PackPaymentCommercialStager.php',
        'tests/Integration/RedsysPackPaymentIntentServiceTest.php',
        'tests/Integration/RedsysPackEvidenceVerifierTest.php',
        'tests/Integration/RedsysPackWorkerEndToEndTest.php',
    ],
    'UC016_GRUP' => [
        'src/Service/GroupInvoiceCommercialStager.php',
        'tests/Integration/RedsysGroupPaymentIntentServiceTest.php',
        'tests/Integration/RedsysGroupWorkerEndToEndTest.php',
        'tests/Integration/LegacyGroupPaymentProjectionTest.php',
    ],
    'UC017_REGAL' => [
        'src/Service/GiftPurchaseCommercialStager.php',
        'tests/Integration/RedsysGiftPaymentIntentServiceTest.php',
        'tests/Integration/RedsysGiftWorkerEndToEndTest.php',
    ],
    'UC019_USOC' => [
        'src/Service/UsocCommercialStager.php',
        'tests/Integration/RedsysUsocInvoiceServiceTest.php',
        'tests/Integration/UsocEndToEndFlowTest.php',
        'tests/Integration/UsocEntityInvoiceServiceTest.php',
    ],
];
foreach ($circuits as $uc => $paths) {
    foreach ($paths as $relative) {
        $path = $sifRoot . '/' . $relative;
        $present = is_file($path);
        if ($present && str_contains($relative, '/Integration/')) {
            $present = str_contains((string) file_get_contents($path), 'public function test');
        }
        $report['checks'][$uc . ':' . $relative] = $present;
    }
}

$pre = $read('sif/config/environments/preproduction.runtime-secrets.example.ini');
$prod = $read('sif/config/environments/production.runtime-secrets.example.ini');
$report['checks']['group_cutover_disabled_by_default'] =
    str_contains($pre, 'SIF_REDSYS_GROUP_CUTOVER_ENABLED="0"')
    && str_contains($pre, 'SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED="0"')
    && str_contains($prod, 'SIF_REDSYS_GROUP_CUTOVER_ENABLED="0"')
    && str_contains($prod, 'SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED="0"');
$report['checks']['group_endpoint_gated'] =
    str_contains($read('sif/public/api/redsys/group-intent.php'),
        'Redsys group cutover is not enabled');
$report['checks']['gift_expiry_bounded'] =
    str_contains($read('sif/src/Service/RedsysGiftPaymentIntentService.php'),
        '$expiry > $latest');
$report['checks']['usoc_intent_amount_checked'] =
    str_contains($read('sif/src/Service/RedsysUsocInvoiceService.php'),
        'Redsys USOC intent amount/currency does not match student invoice');
$report['checks']['pack_per_line_amount_checked'] =
    str_contains($read('sif/src/Service/RedsysPackEvidenceVerifier.php'), 'MISMATCH_COUNT');

$phpFiles = [];
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($sifRoot, FilesystemIterator::SKIP_DOTS)
);
foreach ($iterator as $file) {
    $path = $file->getPathname();
    if ($file->isFile() && str_ends_with($path, '.php')
        && !str_contains(str_replace('\\', '/', $path), '/sif/var/')) {
        $phpFiles[] = $path;
    }
}
// These are reference checkouts, NOT staged web/pay production sources.
// Missing inputs must not make the validation silently cover fewer sources.
$legacyCheckoutFiles = [];
foreach (['web-actual', 'pay-prisma-cat-canvis-verifactu'] as $surface) {
    foreach (['pagina_efectuar_pagament_grup_automatic.php',
              'realitzaPagamentGrupAutomatic.php'] as $basename) {
        $legacyCheckoutFiles[] = $repoRoot . '/codi-drive/' . $surface . '/' . $basename;
    }
}
$report['checks']['legacy_checkout_sources_present'] =
    count(array_filter($legacyCheckoutFiles, 'is_file')) === count($legacyCheckoutFiles);
$phpFiles = array_merge($phpFiles, $legacyCheckoutFiles);
sort($phpFiles);

// Capture an immutable evidence baseline BEFORE running lint or the suite.
// In addition to executable PHP, migrations and sample configs can change
// the meaning of a test run even when the PHP sources stay unchanged.
$trackedFiles = array_values(array_unique(array_merge(
    $phpFiles,
    glob($sifRoot . '/database/migrations/*.sql') ?: [],
    glob($sifRoot . '/config/environments/*.example.ini') ?: [],
    [$sifRoot . '/scripts/local-test.ps1']
)));
sort($trackedFiles);
$hashSources = static function (array $paths) use ($repoRoot): array {
    $result = [];
    foreach ($paths as $file) {
        $relative = str_replace('\\', '/', substr($file, strlen($repoRoot) + 1));
        $result[$relative] = is_file($file) && is_readable($file)
            ? hash_file('sha256', $file) : 'MISSING_OR_UNREADABLE';
    }
    return $result;
};
$report['source_hashes_sha256'] = $hashSources($trackedFiles);
$report['checks']['tracked_sources_readable'] = !in_array(
    'MISSING_OR_UNREADABLE', $report['source_hashes_sha256'], true
);

foreach ($phpFiles as $path) {
    $process = proc_open([PHP_BINARY, '-l', $path],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $repoRoot);
    if (!is_resource($process)) {
        $report['syntax']['failed'][] = ['file' => $path, 'error' => 'PHP lint not started'];
        continue;
    }
    fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        $report['syntax']['failed'][] = [
            'file' => substr($path, strlen($repoRoot) + 1),
            'error' => trim($err ?: $out),
        ];
    }
}
$report['syntax']['checked'] = count($phpFiles);
$staticOk = $phpFiles !== [] && $report['syntax']['failed'] === []
    && !in_array(false, $report['checks'], true);

if ($runTests) {
    try {
        if (!$staticOk) {
            throw new RuntimeException('Static validation failed; MySQL suite not started.');
        }
        foreach (['pdo_mysql', 'openssl', 'mbstring'] as $extension) {
            if (!extension_loaded($extension)) {
                throw new RuntimeException('Missing PHP extension: ' . $extension);
            }
        }
        require_once $sifRoot . '/tests/bootstrap.php';
        $config = require $sifRoot . '/config/sif.php';
        \Prisma\Sif\Tests\Support\TestDatabase::assertSafeTestConfig($config);
        $db = \Prisma\Sif\Tests\Support\TestDatabase::connect();
        unset($db);
        $process = proc_open([PHP_BINARY, $sifRoot . '/tests/run-tests.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $repoRoot);
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start isolated MySQL test runner.');
        }
        fclose($pipes[0]);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        preg_match_all('/^\[PASS\] /m', $out, $passed);
        preg_match_all('/^\[FAIL\] /m', $out, $failed);
        $ucCoverage = [];
        foreach ($circuits as $uc => $paths) {
            $ucCoverage[$uc] = true;
            foreach ($paths as $path) {
                if (!str_ends_with($path, 'Test.php')) {
                    continue;
                }
                $ucCoverage[$uc] = $ucCoverage[$uc]
                    && str_contains($out, basename($path, '.php') . '::');
            }
        }
        $report['suite'] = [
            'status' => $exitCode === 0 && !in_array(false, $ucCoverage, true)
                ? 'PASSED' : 'FAILED_OR_INCOMPLETE',
            'exit_code' => $exitCode,
            'passed' => count($passed[0]),
            'failed' => count($failed[0]),
            'uc_coverage' => $ucCoverage,
            'output' => $out . $err,
        ];
    } catch (Throwable $exception) {
        $report['suite'] = ['status' => 'BLOCKED', 'reason' => $exception->getMessage()];
    }
}
// Do not endorse a test run if PHP, migrations, or runtime samples changed
// after the manifest was captured, even if the test subprocess returned 0.
$afterHashes = $hashSources($trackedFiles);
$changedSources = [];
foreach ($afterHashes as $file => $afterHash) {
    if ($afterHash !== $report['source_hashes_sha256'][$file]) {
        $changedSources[] = $file;
    }
}
$report['source_hashes_changed_during_validation'] = $changedSources;

// A PHP file added during the suite would not be in the initial lint list.
// Treat the source inventory as a snapshot and reject unreviewed additions.
$postPhpFiles = [];
$postIterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($sifRoot, FilesystemIterator::SKIP_DOTS)
);
foreach ($postIterator as $entry) {
    $candidate = $entry->getPathname();
    if ($entry->isFile() && str_ends_with($candidate, '.php')
        && !str_contains(str_replace('\\', '/', $candidate), '/sif/var/')) {
        $postPhpFiles[] = $candidate;
    }
}
$postPhpFiles = array_merge($postPhpFiles, $legacyCheckoutFiles);
sort($postPhpFiles);
$report['php_sources_added_during_validation'] = array_values(
    array_map(
        static fn (string $file): string => str_replace(
            '\\', '/', substr($file, strlen($repoRoot) + 1)
        ),
        array_diff($postPhpFiles, $phpFiles)
    )
);
$report['php_sources_removed_during_validation'] = array_values(
    array_map(
        static fn (string $file): string => str_replace(
            '\\', '/', substr($file, strlen($repoRoot) + 1)
        ),
        array_diff($phpFiles, $postPhpFiles)
    )
);
$report['checks']['php_source_inventory_unchanged'] = $postPhpFiles === $phpFiles;
$postTrackedFiles = array_values(array_unique(array_merge(
    $postPhpFiles,
    glob($sifRoot . '/database/migrations/*.sql') ?: [],
    glob($sifRoot . '/config/environments/*.example.ini') ?: [],
    [$sifRoot . '/scripts/local-test.ps1']
)));
sort($postTrackedFiles);
$report['checks']['tracked_source_inventory_unchanged'] =
    $postTrackedFiles === $trackedFiles;
$report['checks']['sources_unchanged_during_validation'] = $changedSources === [];
$report['checks']['git_commit_unchanged_during_validation'] =
    $gitRevision === 'unavailable' || $git(['rev-parse', 'HEAD']) === $gitRevision;
$staticOk = $staticOk
    && $report['checks']['sources_unchanged_during_validation']
    && $report['checks']['php_source_inventory_unchanged']
    && $report['checks']['tracked_source_inventory_unchanged']
    && $report['checks']['git_commit_unchanged_during_validation'];
if (!$staticOk && ($report['suite']['status'] ?? '') === 'PASSED') {
    $report['suite']['status'] = 'INVALIDATED_SOURCE_CHANGE';
}

$report['status'] = !$staticOk ? 'STATIC_FAIL'
    : (!$runTests ? 'STATIC_ONLY'
        : ($report['suite']['status'] === 'PASSED'
            ? 'MYSQL_SUITE_PASSED_PREPRODUCTION_PENDING' : 'MYSQL_SUITE_NOT_PASSED'));
$evidenceDir = $sifRoot . '/var/evidence'; // ignored by .gitignore
if (!is_dir($evidenceDir) && !mkdir($evidenceDir, 0700, true) && !is_dir($evidenceDir)) {
    fwrite(STDERR, "Could not create private evidence directory.\n");
    exit(1);
}
$path = $evidenceDir . '/consolidated-' . gmdate('Ymd-His')
    . '-' . bin2hex(random_bytes(4)) . '.json';
$reportJson = json_encode(
    $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
);
if (file_put_contents($path, $reportJson, LOCK_EX) !== strlen($reportJson)) {
    fwrite(STDERR, "Failed to write the complete local validation evidence.\n");
    exit(1);
}
@chmod($path, 0600);
echo 'Commit: ' . $gitRevision . ($gitDirty ? ' (dirty worktree)' : '') . PHP_EOL;
echo 'Static checks: ' . count(array_filter($report['checks'], static fn ($v): bool => !$v))
    . ' failed; PHP lint: ' . count($report['syntax']['failed'])
    . ' failed / ' . $report['syntax']['checked'] . ' files' . PHP_EOL;
echo 'MySQL tests: ' . $report['suite']['status'] . PHP_EOL;
echo 'Status: ' . $report['status'] . PHP_EOL;
echo 'Local evidence: ' . $path . PHP_EOL;
echo "Production authorization: NO\n";
exit(in_array($report['status'],
    ['STATIC_ONLY', 'MYSQL_SUITE_PASSED_PREPRODUCTION_PENDING'], true) ? 0 : 1);
