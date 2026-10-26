<?php

declare(strict_types=1);

// Private test runner, never a hosting endpoint or an activation gate.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$usage = 'Usage: php sif/tests/run-pay-domain-tests.php [--mysql] [--only=ClassNameTest] [--list] [--json]';
$options = ['mysql' => false, 'list' => false, 'json' => false, 'only' => null];
$seen = [];
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--help' && count($argv) === 2) {
        echo $usage . "\n--mysql: DESTRUCTIVE tests; isolated disposable sif_test* only.\n"
            . "--list: inventory only; does not load bootstrap or connect to MySQL.\n"
            . "--only: one exact allowlisted class; a subset never certifies the full profile.\n";
        exit(0);
    }
    $key = match (true) {
        $argument === '--mysql' => 'mysql',
        $argument === '--list' => 'list',
        $argument === '--json' => 'json',
        str_starts_with($argument, '--only=') => 'only',
        default => '',
    };
    if ($key === '' || isset($seen[$key])) {
        fwrite(STDERR, "Invalid or duplicate argument.\n" . $usage . "\n");
        exit(2);
    }
    $seen[$key] = true;
    $options[$key] = $key === 'only' ? substr($argument, 7) : true;
}

// Existing reviewed profiles; no arbitrary file paths or glob-based execution.
$files = [
    'Unit/CourseBillingConfirmationPolicyTest.php',
    'Unit/GroupBillingConfirmationPolicyTest.php',
    'Unit/PackBillingConfirmationPolicyTest.php',
    'Unit/PackMoneyExactnessTest.php',
    'Unit/GiftBillingConfirmationPolicyTest.php',
    'Unit/GiftSourceBoundaryTest.php',
    'Unit/PayWebRouterTest.php', 'Unit/PrismaPayUrlsTest.php',
    'Unit/PayCheckoutIncludeAuditTest.php',
    'Unit/PayCheckoutRemoteScriptAuditTest.php',
    'Unit/PayPackEditionSummaryTest.php',
    'Unit/TastetConfirmationTokenTest.php',
    'Unit/RedsysSignatureValidatorTest.php',
    'Integration/RedsysCourseCutoverBoundaryTest.php',
    'Integration/RedsysCourseReturnBoundaryTest.php',
    'Integration/PublicWebMutationAuthorizationTest.php',
];
if ($options['mysql']) {
    $files = array_merge($files, [
        'Integration/RedsysCallbackTest.php',
        'Integration/RedsysCallbackWorkerTest.php',
        'Integration/RedsysIngressRecoveryTest.php',
        'Integration/RedsysSignedCallbackEvidenceTest.php',
        'Integration/RedsysCourseEndToEndSimulatedTest.php',
        'Integration/RedsysPackInvoiceServiceTest.php',
        'Integration/RedsysGroupInvoiceServiceTest.php',
        'Integration/RedsysGiftInvoiceServiceTest.php',
        'Integration/RedsysPaymentIntentTest.php',
    ]);
}
if ($options['only'] !== null) {
    $files = array_values(array_filter($files,
        static fn (string $file): bool => basename($file, '.php') === $options['only']));
    if (count($files) !== 1) {
        fwrite(STDERR, "--only must name exactly one class in the selected profile.\n");
        exit(2);
    }
}

$report = [
    'format' => 'prisma.pay-domain-test-report/1',
    'started_at_utc' => gmdate('c'),
    'php' => PHP_VERSION,
    'mode' => $options['mysql'] ? 'isolated_mysql_simulated' : 'offline',
    'selection' => $options['only'] === null ? 'full_profile' : 'subset',
    'selected_files' => $files,
    'status' => 'NOT_EXECUTED',
    'passed' => 0,
    'failed' => 0,
    'files_completed' => 0,
    'results' => [],
    'environment_validation' => [
        'hosting' => 'NOT_EXECUTED', 'smtp_real' => 'NOT_EXECUTED',
        'mysql_hosting' => 'NOT_EXECUTED', 'redsys_sandbox' => 'NOT_EXECUTED',
    ],
    'code_completeness' => 'NOT_ASSESSED',
    'production_authorized' => false,
    'deployment_performed' => false,
    'readyToActivate' => false,
];
if ($options['list']) {
    $report['status'] = 'INVENTORY_ONLY';
    echo $options['json'] ? json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
        : "INVENTORY_ONLY (no tests executed)\n" . implode("\n", $files) . "\n";
    exit(0);
}

// Reject missing entry points BEFORE bootstrap, locks or any MySQL test setup.
$required = array_merge(['bootstrap.php'], $files);
$report['entrypoint_hashes_before_sha256'] = [];
foreach ($required as $file) {
    $report['entrypoint_hashes_before_sha256'][$file] = is_file(__DIR__ . '/' . $file)
        && is_readable(__DIR__ . '/' . $file) ? hash_file('sha256', __DIR__ . '/' . $file) : null;
}
$bufferLevel = ob_get_level();
ob_start();
$finished = false;
$emit = static function (int $exitCode) use (&$report, &$finished, $options, $bufferLevel): never {
    $captured = '';
    while (ob_get_level() > $bufferLevel) {
        $captured = (string) ob_get_clean() . $captured;
    }
    // Test output and exception messages may contain input data; never put them in JSON.
    $report['captured_output_bytes'] = strlen($captured);
    $report['captured_output_sha256'] = hash('sha256', $captured);
    $report['finished_at_utc'] = gmdate('c');
    $finished = true;
    if ($options['json']) {
        echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    } else {
        foreach ($report['results'] as $result) {
            if ($result['status'] !== 'PASS') {
                echo '[' . $result['status'] . '] ' . $result['test'] . ': ' . $result['reason'] . "\n";
            }
        }
        echo $report['passed'] . ' passed, ' . $report['failed'] . " failed\n"
            . $report['status'] . ' (' . $report['mode'] . ', ' . $report['selection'] . ")\n"
            . "Hosting/SMTP/Redsys sandbox not validated; activation not authorized.\n";
    }
    exit($exitCode);
};
// Even exit(0) inside a loaded test must not masquerade as a successful suite.
register_shutdown_function(static function () use (&$finished, &$report, $emit): void {
    if (!$finished) {
        $report['status'] = 'INCOMPLETE_ABORT';
        $emit(2);
    }
});
if (in_array(null, $report['entrypoint_hashes_before_sha256'], true)) {
    $report['status'] = 'NOT_RUN_MISSING_SOURCE';
    $emit(2);
}

try {
    require __DIR__ . '/bootstrap.php';
    if ($options['mysql']) {
        // Retain the existing TestDatabase safety checks and exclusive suite lock.
        $testLock = \Prisma\Sif\Tests\Support\TestDatabase::connect();
        $lock = $testLock->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute(['sif_tests:' . $testLock->query('SELECT DATABASE()')->fetchColumn()]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new \RuntimeException('Another suite is using this test database');
        }
    }
    foreach ($files as $file) {
        require_once __DIR__ . '/' . $file;
        $class = 'Prisma\\Sif\\Tests\\' . str_replace('/', '\\', substr($file, 0, -4));
        $instance = new $class();
        $methods = array_values(array_filter(get_class_methods($instance),
            static fn (string $method): bool => str_starts_with($method, 'test')));
        if ($methods === []) {
            $report['results'][] = ['test' => $class, 'status' => 'BLOCKED', 'reason' => 'NO_TEST_METHODS'];
            continue;
        }
        foreach ($methods as $method) {
            try {
                $instance->$method();
                ++$report['passed'];
                $report['results'][] = ['test' => $class . '::' . $method, 'status' => 'PASS'];
            } catch (\Throwable $exception) {
                ++$report['failed'];
                $report['results'][] = ['test' => $class . '::' . $method, 'status' => 'FAIL',
                    'reason' => $exception::class];
            }
        }
        ++$report['files_completed'];
    }
} catch (\Throwable $exception) {
    $report['results'][] = ['test' => 'bootstrap_or_class_loading', 'status' => 'BLOCKED',
        'reason' => $exception::class];
    $report['status'] = 'BLOCKED_SETUP_OR_LOADING';
    $emit(2);
}

$report['changed_entrypoints'] = [];
foreach ($report['entrypoint_hashes_before_sha256'] as $file => $before) {
    $after = is_file(__DIR__ . '/' . $file) ? @hash_file('sha256', __DIR__ . '/' . $file) : false;
    if ($after !== $before) {
        $report['changed_entrypoints'][] = $file;
    }
}
// Observation, not an immutable manifest of all transitive runtime dependencies.
$report['loaded_php_hashes_at_finish_sha256'] = [];
$repoRoot = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR;
foreach (get_included_files() as $path) {
    if (str_starts_with($path, $repoRoot) && is_file($path)) {
        $report['loaded_php_hashes_at_finish_sha256'][str_replace('\\', '/', substr($path, strlen($repoRoot)))]
            = hash_file('sha256', $path);
    }
}
if ($report['changed_entrypoints'] !== []) {
    $report['status'] = 'INVALIDATED_SOURCE_CHANGE';
    $emit(2);
}
if ($report['files_completed'] !== count($files) || $report['passed'] + $report['failed'] === 0) {
    $report['status'] = 'INCOMPLETE';
    $emit(2);
}
$report['status'] = $report['failed'] > 0 ? 'FAILED'
    : ($options['mysql'] ? 'PASSED_MYSQL_SIMULATED' : 'PASSED_OFFLINE');
$emit($report['failed'] > 0 ? 1 : 0);
