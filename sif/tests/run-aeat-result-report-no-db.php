<?php

declare(strict_types=1);

/**
 * AEAT TEST Comvive result classification: subprocess fixture, no database,
 * no AEAT requests, no fiscal records and no real private configuration.
 *
 * Run: php sif/tests/run-aeat-result-report-no-db.php
 */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    fwrite(STDERR, "AEAT_RESULT_TEST_CLI_REQUIRED\n");
    exit(1);
}

$recorder = __DIR__ . '/../src/Service/PostPaymentCronResultRecorder.php';
$cases = [
    'rejected' => [
        'out' => [
            'ok' => true, 'processed' => true, 'attempts' => 1, 'queue_id' => 4,
            'aeat_status' => 'REJECTED', 'queue_status' => 'DEAD_LETTER',
            'requires_review' => true, 'schema_policy' => 'AEAT_OPERATIONAL_TEST',
            'error_message' => 'PRIVATE_NIF_MUST_NOT_APPEAR',
        ],
        'expected' => 'AEAT_REJECTED', 'accepted' => false, 'review' => true,
    ],
    'accepted' => [
        'out' => [
            'ok' => true, 'processed' => true, 'attempts' => 1, 'queue_id' => 3,
            'aeat_status' => 'ACCEPTED', 'queue_status' => 'SENT',
            'requires_review' => false,
        ],
        'expected' => 'AEAT_ACCEPTED', 'accepted' => true, 'review' => false,
    ],
    'accepted_with_errors' => [
        'out' => [
            'ok' => true, 'processed' => true, 'attempts' => 1, 'queue_id' => 7,
            'aeat_status' => 'ACCEPTED_WITH_ERRORS', 'queue_status' => 'SENT',
            'requires_review' => true,
        ],
        'expected' => 'AEAT_ACCEPTED_WITH_ERRORS', 'accepted' => true, 'review' => true,
    ],
];
$passed = 0;
foreach ($cases as $case => $spec) {
    $root = sys_get_temp_dir() . '/aeat-recorder-test-' . bin2hex(random_bytes(8));
    try {
        if (!mkdir($root . '/private', 0700, true)
            || !mkdir($root . '/src/Service', 0700, true)) {
            throw new RuntimeException('Fixture root could not be created');
        }
        if (!copy($recorder, $root . '/src/Service/PostPaymentCronResultRecorder.php')) {
            throw new RuntimeException('Fixture recorder copy failed');
        }
        file_put_contents($root . '/input.json', json_encode($spec['out'], JSON_THROW_ON_ERROR));
        file_put_contents($root . '/runner.php', <<<'CODE'
<?php
declare(strict_types=1);
require __DIR__ . '/src/Service/PostPaymentCronResultRecorder.php';
Prisma\Sif\Service\PostPaymentCronResultRecorder::arm(__DIR__, 'AEAT_TEST');
echo file_get_contents(__DIR__ . '/input.json'), "\n";
exit(0);
CODE
        );
        $process = proc_open(
            [PHP_BINARY, $root . '/runner.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $root
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to run recorder fixture');
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        $report = json_decode((string) file_get_contents(
            $root . '/private/logs/postpayment-aeat-test-last.json'
        ), true, 512, JSON_THROW_ON_ERROR);
        $result = $report['worker_result'] ?? [];
        if ($exit !== 0 || $stderr !== ''
            || ($report['status'] ?? null) !== 'SUCCEEDED'
            || ($result['status'] ?? null) !== $spec['expected']
            || ($result['aeat_status'] ?? null) !== $spec['out']['aeat_status']
            || ($result['aeat_accepted'] ?? null) !== $spec['accepted']
            || ($result['requires_review'] ?? null) !== $spec['review']
            || ($result['queue_status'] ?? null) !== $spec['out']['queue_status']
            || ($result['queue_id'] ?? null) !== $spec['out']['queue_id']
            || str_contains((string) json_encode($report), 'PRIVATE_NIF_MUST_NOT_APPEAR')
            || !str_contains((string) $stdout, 'SUCCEEDED')
        ) {
            throw new RuntimeException('AEAT private result classification failed: ' . $case);
        }
        ++$passed;
    } finally {
        if (is_dir($root)) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($files as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($root);
        }
    }
}
echo "AEAT private result report: {$passed} PASS / 0 FAIL; NO DB / NO NETWORK\n";
