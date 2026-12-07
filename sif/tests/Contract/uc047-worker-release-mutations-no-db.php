<?php

declare(strict_types=1);

// Safely execute only the UC-047 read-only release contract on synthetic worker
// files. The real Redsys queue worker is NEVER included or executed.
$contract = __DIR__ . '/uc047-worker-release-composition-no-db.php';
$synthetic = <<<'WORKER'
<?php
$legacyDb = ConnectionFactory::makeLegacy($config);
$summaryWriterDb = null;
if (getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1') {
    $summaryWriterDb = Uc047LegacyWebWriterConnection::open($config, $legacyDb);
}
$processor = new RedsysLegacySyncingProcessor(
    $dispatcher,
    $legacyDb,
    new LegacySyncService(new LegacySyncRepository()),
    new CourseLegacyPaymentSyncService(),
    new CoursePaymentNotificationService(new NotificationOutboxRepository()),
    $summaryWriterDb
);
WORKER;
$gate = <<<'WORKER'
if (getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1') {
    $summaryWriterDb = Uc047LegacyWebWriterConnection::open($config, $legacyDb);
}
WORKER;
$cases = [
    'valid gated writer' => [$synthetic, true],
    'truthy flag is not explicit opt-in' => [str_replace("getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1'", "getenv('SIF_UC047_WEB_WRITE_ENABLED')", $synthetic), false],
    'zero flag is not explicit opt-in' => [str_replace("getenv('SIF_UC047_WEB_WRITE_ENABLED') === '1'", "getenv('SIF_UC047_WEB_WRITE_ENABLED') === '0'", $synthetic), false],
    'ungated writer open' => [str_replace($gate, '$summaryWriterDb = Uc047LegacyWebWriterConnection::open($config, $legacyDb);', $synthetic), false],
    'commented-out writer open' => [str_replace($gate, '// ' . str_replace("\n", ' ', $gate), $synthetic), false],
    'missing null initialization' => [str_replace("$" . "summaryWriterDb = null;\n", '', $synthetic), false],
    'reader reused as writer' => [str_replace("    $" . "summaryWriterDb\n);", "    $" . "legacyDb\n);", $synthetic), false],
    'fiscal PDO reused as writer' => [str_replace("    $" . "summaryWriterDb\n);", "    $" . "db\n);", $synthetic), false],
    'unrelated writer variable' => [str_replace("    $" . "summaryWriterDb\n);", "    $" . "otherWriter\n);", $synthetic), false],
    'commented-out second constructor ignored' => [$synthetic . "\n// new RedsysLegacySyncingProcessor(1,2,3,4,5,6);\n", true],
    'two live constructors rejected' => [$synthetic . "\nnew RedsysLegacySyncingProcessor(1,2,3,4,5,6);\n", false],
];

$root = sys_get_temp_dir() . '/uc047-gate-' . bin2hex(random_bytes(8));
$testDir = $root . '/sif/tests/Contract';
$workerDir = $root . '/sif/scripts';
if (!is_dir($workerDir) && !mkdir($workerDir, 0700, true)) {
    throw new RuntimeException('Cannot prepare test fixture');
}
if (!mkdir($testDir, 0700, true) || !copy($contract, $testDir . '/uc047-worker-release-composition-no-db.php')) {
    throw new RuntimeException('Cannot prepare release contract fixture');
}
$fixture = $workerDir . '/process-redsys-callback-queue.php';
$contractCopy = $testDir . '/uc047-worker-release-composition-no-db.php';
$passed = 0;
$failed = 0;
try {
    foreach ($cases as $name => [$source, $shouldPass]) {
        if (file_put_contents($fixture, $source) === false) {
            throw new RuntimeException('Cannot write synthetic worker fixture');
        }
        $process = proc_open([PHP_BINARY, $contractCopy], [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
        ], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot run PHP contract');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($process);
        $ok = $shouldPass
            ? ($exit === 0 && substr_count($stdout, '[PASS]') === 5 && !str_contains($stdout, '[FAIL]'))
            : ($exit !== 0 && str_contains($stdout . $stderr, '[FAIL]'));
        echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . "\n";
        if ($ok) $passed++; else $failed++;
    }
} finally {
    @unlink($fixture);
    @unlink($contractCopy);
    @rmdir($workerDir);
    @rmdir($testDir);
    @rmdir($root . '/sif/tests');
    @rmdir($root . '/sif');
    @rmdir($root);
}
echo "UC047 worker release mutations: {$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 ? 0 : 1);
