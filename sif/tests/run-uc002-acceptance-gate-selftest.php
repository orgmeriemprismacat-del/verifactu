<?php
declare(strict_types=1);

/**
 * No-DB, no-data-mutation test of the UC002 acceptance runner's own controls.
 * Each child has local-only SIF_ENV and no destructive approval.
 */
if (PHP_SAPI !== 'cli') exit(2);
$runner = __DIR__ . '/run-uc002-acceptance-gate.php';
$cases = [
    ['--list', 0, 'offline_suites'],
    ['--mysql-test', 3, 'MYSQL_TEST_UNAUTHORIZED_OR_UNAVAILABLE'],
    ['--invalid', 2, 'Usage:'],
];
$passed = 0;
foreach ($cases as [$option, $expectedCode, $expectedText]) {
    $pipes = [];
    $env = [
        'SIF_ENV' => 'local',
        'UC002_ALLOW_DESTRUCTIVE_MYSQL_TESTS' => '0',
        'SIF_DB_DSN' => 'mysql:host=127.0.0.1;dbname=sif_test_uc002_fixture',
    ];
    $process = proc_open([PHP_BINARY, $runner, $option],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, __DIR__, $env);
    if (!is_resource($process)) throw new RuntimeException('Test child did not start');
    fclose($pipes[0]);
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    $code = proc_close($process);
    if ($code !== $expectedCode || !str_contains($stdout.$stderr, $expectedText)) {
        throw new RuntimeException('Fail-closed runner contract not met: '.$option);
    }
    if ($option === '--list') {
        $result = json_decode($stdout, true, 128, JSON_THROW_ON_ERROR);
        if (count($result['offline_suites'] ?? []) !== 12
            || ($result['deploy_allowed'] ?? null) !== false
            || ($result['production_authorized'] ?? null) !== false
            || ($result['mysql_test_is_destructive'] ?? null) !== true) {
            throw new RuntimeException('Suite catalogue or no-GO markers invalid');
        }
    }
    $passed++;
}
echo "UC002 acceptance gate self-test: $passed/".count($cases)." PASS\n";
