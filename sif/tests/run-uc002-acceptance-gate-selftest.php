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
$suiteNames = [];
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
        $suiteNames = array_map(static fn(array $suite): string => $suite[0], $result['offline_suites'] ?? []);
        if (count($suiteNames) !== 12
            || ($result['deploy_allowed'] ?? null) !== false
            || ($result['production_authorized'] ?? null) !== false
            || ($result['mysql_test_is_destructive'] ?? null) !== true) {
            throw new RuntimeException('Suite catalogue or no-GO markers invalid');
        }
    }
    $passed++;
}

// Exercise the real runner's subprocess aggregation in an isolated fixture.
// These child scripts are SYNTHETIC; this never claims to run the actual
// payment or projection suites and never loads a database connection.
$root = sys_get_temp_dir().'/uc002-acceptance-gate-'.bin2hex(random_bytes(8));
if (!mkdir($root, 0700)) throw new RuntimeException('Cannot create isolated fixture');
try {
    if (!copy($runner, $root.'/run-uc002-acceptance-gate.php')) {
        throw new RuntimeException('Cannot stage acceptance script');
    }
    foreach ($suiteNames as $name) {
        if (!preg_match('/^run-[a-z0-9-]+\.php$/D', $name)) {
            throw new RuntimeException('Unexpected suite file name');
        }
        file_put_contents($root.'/'.$name, "<?php echo 'synthetic suite PASS';\n");
    }
    $invoke = static function () use ($root): array {
        $pipes = [];
        $proc = proc_open([PHP_BINARY, $root.'/run-uc002-acceptance-gate.php', '--offline'],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, $root,
            ['SIF_ENV'=>'local','UC002_ALLOW_DESTRUCTIVE_MYSQL_TESTS'=>'0']);
        if (!is_resource($proc)) throw new RuntimeException('Synthetic aggregate did not start');
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        return [proc_close($proc), json_decode($stdout, true, 128, JSON_THROW_ON_ERROR), $stderr];
    };
    [$code, $response] = $invoke();
    if ($code !== 0 || ($response['status'] ?? null) !== 'OFFLINE_PASS_MYSQL_PENDING'
        || ($response['suites_executed'] ?? null) !== 12
        || ($response['deploy_allowed'] ?? null) !== false
        || ($response['mysql_tested'] ?? null) !== false) {
        throw new RuntimeException('All synthetic offline suites must not imply release GO');
    }
    $passed++;
    // A failed 5th suite must halt further dispatch, not count a partial
    // suite run as success or execute the destructive MySQL suite.
    file_put_contents($root.'/'.$suiteNames[4], "<?php exit(7);\n");
    [$code, $response] = $invoke();
    if ($code !== 1 || ($response['status'] ?? null) !== 'NO_GO_TEST_FAILURE'
        || ($response['suites_executed'] ?? null) !== 5
        || ($response['results'][4]['exit_code'] ?? null) !== 7
        || ($response['deploy_allowed'] ?? null) !== false) {
        throw new RuntimeException('Failed synthetic suite did not fail the aggregate');
    }
    $passed++;
} finally {
    foreach ($suiteNames as $name) {
        if (is_file($root.'/'.$name)) unlink($root.'/'.$name);
    }
    if (is_file($root.'/run-uc002-acceptance-gate.php')) {
        unlink($root.'/run-uc002-acceptance-gate.php');
    }
    rmdir($root);
}
echo "UC002 acceptance gate self-test: $passed/".(count($cases)+2)." PASS\n";
