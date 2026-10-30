<?php

declare(strict_types=1);

// UC-011 read-model subset: exact-blob owner tests in subprocesses.
// Offline synthetic tests only. Never connects to SIF, replays a payment,
// applies SQL, changes the migration ledger or activates fiscal recording.
if (PHP_SAPI !== 'cli') {
    exit(2);
}
$root = dirname(__DIR__);
$files = [
    'src/autoload.php' => '90a706911186688d3f4e81cdcd3ef137dddadbd8',
    'src/Service/HistoricalStudentEconomicReconstructor.php' => '485925c91f23a1950329cb011671edbc3479b1f8',
    'src/Service/HistoricalStudentHistorySourcePreflight.php' => '9e4a0b9cd2cb136bdca6784432dc10acf4565112',
    'src/Service/HistoricalStudentPrivateAtomicPublisher.php' => 'e54f0f20f60943f54a7be8461fae0f904aefffa3',
    'src/Service/HistoricalStudentPrivateBatchPairPublisher.php' => '9ee246b45c9692d484b02efa7879f087195d0b6c',
    'scripts/rebuild-uc011-student-economic-history.php' => '062c3de00f2bd2ba1e5f7a490e490d5e8ed4f0e1',
    'tests/run-uc011-student-economic-history-no-db.php' => '140518c95af15a090caa83fdda2178c8acb5edb2',
    'tests/run-uc011-student-economic-technical-match-no-db.php' => '89b7aa47628461b391836f102f8fce143199f5fb',
    'tests/run-uc011-student-economic-batch-no-db.php' => '39a83e61a8696e93be797c400933b407787a1731',
    'tests/run-uc011-student-source-preflight-no-db.php' => '7baf52c0d854fdbfd648fff1af19e9464acdce23',
    'tests/run-uc011-private-atomic-publisher-no-db.php' => '76f00149815015acd2d3dce0798acd41c277870e',
    'tests/run-uc011-private-batch-pair-no-db.php' => 'd9795bc55a6d507f9b10fdfaa60ad1af5afa7f34',
    'tests/run-uc011-cross-batch-source-binding-no-db.php' => 'bd0c574f5ca018c81551b73fd624faab63bcc4b5',
];
foreach ($files as $file => $expectedBlob) {
    $path = $root . '/' . $file;
    if (!is_file($path) || is_link($path) || !is_readable($path)) {
        fwrite(STDERR, 'UC011_OWNER_FILE_UNAVAILABLE: ' . $file . PHP_EOL);
        exit(2);
    }
    $bytes = file_get_contents($path);
    if (!is_string($bytes) || !hash_equals($expectedBlob,
        sha1('blob ' . strlen($bytes) . "\0" . $bytes))) {
        fwrite(STDERR, 'UC011_OWNER_FILE_SHA_MISMATCH: ' . $file . PHP_EOL);
        exit(2);
    }
}

$suites = [
    'run-uc011-student-source-preflight-no-db.php' => ['UC011_STUDENT_SOURCE_PREFLIGHT', 22],
    'run-uc011-private-atomic-publisher-no-db.php' => ['UC011_PRIVATE_ATOMIC_PUBLISHER', 8],
    'run-uc011-student-economic-history-no-db.php' => ['UC011_STUDENT_ECONOMIC_HISTORY', null],
    'run-uc011-student-economic-technical-match-no-db.php' => ['UC011_STUDENT_ECONOMIC_TECHNICAL_MATCH', null],
    'run-uc011-private-batch-pair-no-db.php' => ['UC011_PRIVATE_BATCH_PAIR', 44],
    'run-uc011-cross-batch-source-binding-no-db.php' => ['UC011_CROSS_BATCH_SOURCE_BINDING', 3],
    'run-uc011-student-economic-batch-no-db.php' => ['UC011_STUDENT_ECONOMIC_BATCH', null],
];
$results = [];
$passTotal = 0;
$hasFailures = false;
foreach ($suites as $file => [$contract, $count]) {
    $command = [PHP_BINARY, $root . '/tests/' . $file];
    $process = proc_open($command,
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes,
        $root, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        $results[] = ['test' => $file, 'error' => 'COULD_NOT_START'];
        $hasFailures = true;
        continue;
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $exit = proc_close($process);
    $lines = explode("\n", trim((string) $output));
    $tail = json_decode(end($lines) ?: '', true);
    $valid = $exit === 0 && is_array($tail)
        && ($tail['suite'] ?? null) === $contract
        && ($tail['mysql'] ?? null) === 'NOT_EXECUTED'
        && ($tail['failed'] ?? null) === 0
        && is_int($tail['passed'] ?? null)
        && $tail['passed'] > 0
        && ($count === null || $tail['passed'] === $count)
        && !str_contains((string) $output, 'FAIL ');
    $result = ['test' => $file, 'passed' => $tail['passed'] ?? null,
        'failed' => $tail['failed'] ?? null, 'exit_code' => $exit, 'qualified' => $valid,
        'synthetic_log_sha256' => hash('sha256', (string) $output)];
    if (!$valid) {
        $result['last_output_lines'] = array_slice($lines, -6);
        $hasFailures = true;
    } else {
        $passTotal += $tail['passed'];
    }
    $results[] = $result;
    echo ($valid ? '[PASS] ' : '[FAIL] ') . $file . PHP_EOL;
}
echo json_encode(['suite' => 'UC011_C26_OWNER_READMODEL_SUBSET',
    'suites' => $results, 'passed_total' => $passTotal,
    'failed_suites' => count(array_filter($results,
        static fn (array $row): bool => ($row['qualified'] ?? false) !== true)),
    'mysql' => 'NOT_EXECUTED', 'real_data' => false,
    'database_writes' => false, 'fiscal_authorization' => false],
    JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
exit($hasFailures ? 1 : 0);
