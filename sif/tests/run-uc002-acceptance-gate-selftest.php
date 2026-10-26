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
$frontendSuites = [];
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
        $frontendSuites = $result['frontend_suites'] ?? [];
        $mandatoryComposedFrontend = [
            'uc002-consulta-alumne-minimal-bridge.test.cjs',
            'uc002-existing-search-shortcut.test.cjs',
            'uc002-legacy-modal-guard.test.cjs',
            'uc002-legacy-modal-ui.test.cjs',
            'uc002-composed-release-fences.test.cjs',
            'uc002-note-editor-composition.test.cjs',
        ];
        foreach ($mandatoryComposedFrontend as $suiteName) {
            if (!in_array($suiteName, $frontendSuites, true)) {
                throw new RuntimeException('Missing merged Consulta alumne or modal contract test: ' . $suiteName);
            }
        }
        if (count(array_unique($suiteNames)) !== count($suiteNames)
            || count(array_unique($frontendSuites)) !== count($frontendSuites)) {
            throw new RuntimeException('Duplicated suite in UC002 acceptance catalogue');
        }
        if (count($suiteNames) !== 13 || count($frontendSuites) !== 11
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
    if (!mkdir($root.'/sif') || !mkdir($root.'/sif/tests')
        || !mkdir($root.'/intranet') || !mkdir($root.'/intranet/tests')) {
        throw new RuntimeException('Cannot initialize synthetic checkout layout');
    }
    $stage = $root.'/sif/tests';
    $frontendRoot = $root.'/intranet/tests';
    if (!copy($runner, $stage.'/run-uc002-acceptance-gate.php')) {
        throw new RuntimeException('Cannot stage acceptance script');
    }
    foreach ($suiteNames as $name) {
        if (!preg_match('/^run-[a-z0-9-]+\.php$/D', $name)) {
            throw new RuntimeException('Unexpected suite file name');
        }
        file_put_contents($stage.'/'.$name, "<?php echo 'synthetic suite PASS';\n");
    }
    foreach ($frontendSuites as $name) {
        if (!preg_match('/^uc002-[a-z0-9-]+\.test\.cjs$/D', $name)) {
            throw new RuntimeException('Unsafe synthetic frontend suite name');
        }
        file_put_contents($frontendRoot.'/'.$name, "console.log('synthetic JS PASS');\n");
    }
    $invoke = static function () use ($stage): array {
        $pipes = [];
        $proc = proc_open([PHP_BINARY, $stage.'/run-uc002-acceptance-gate.php', '--offline'],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, $stage,
            ['SIF_ENV'=>'local','UC002_ALLOW_DESTRUCTIVE_MYSQL_TESTS'=>'0',
             'PATH'=>(string) getenv('PATH')]);
        if (!is_resource($proc)) throw new RuntimeException('Synthetic aggregate did not start');
        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        return [proc_close($proc), json_decode($stdout, true, 128, JSON_THROW_ON_ERROR), $stderr];
    };
    [$code, $response] = $invoke();
    if ($code !== 0 || ($response['status'] ?? null) !== 'OFFLINE_PASS_MYSQL_PENDING'
        || ($response['suites_executed'] ?? null) !== 24
        || ($response['deploy_allowed'] ?? null) !== false
        || ($response['mysql_tested'] ?? null) !== false) {
        throw new RuntimeException('All synthetic offline suites must not imply release GO');
    }
    $passed++;
    // A failed 5th suite must halt further dispatch, not count a partial
    // suite run as success or execute the destructive MySQL suite.
    file_put_contents($stage.'/'.$suiteNames[4], "<?php exit(7);\n");
    [$code, $response] = $invoke();
    if ($code !== 1 || ($response['status'] ?? null) !== 'NO_GO_TEST_FAILURE'
        || ($response['suites_executed'] ?? null) !== 5
        || ($response['results'][4]['exit_code'] ?? null) !== 7
        || ($response['deploy_allowed'] ?? null) !== false) {
        throw new RuntimeException('Failed synthetic suite did not fail the aggregate');
    }
    $passed++;
    // A broken frontend suite must also prevent the MySQL phase.
    file_put_contents($stage.'/'.$suiteNames[4], "<?php echo 'synthetic PHP PASS';\n");
    file_put_contents($frontendRoot.'/'.$frontendSuites[1], "process.exit(9);\n");
    [$code,$response] = $invoke();
    if ($code !== 1 || ($response['status'] ?? null) !== 'NO_GO_TEST_FAILURE'
        || ($response['suites_executed'] ?? null) !== 15
        || ($response['results'][14]['exit_code'] ?? null) !== 9
        || ($response['mysql_tested'] ?? null) !== false) {
        throw new RuntimeException('Failed frontend test did not block acceptance');
    }
    $passed++;
} finally {
    foreach ($frontendSuites as $name) {
        if (isset($frontendRoot) && is_file($frontendRoot.'/'.$name)) unlink($frontendRoot.'/'.$name);
    }
    foreach ($suiteNames as $name) {
        if (isset($stage) && is_file($stage.'/'.$name)) unlink($stage.'/'.$name);
    }
    if (isset($stage) && is_file($stage.'/run-uc002-acceptance-gate.php')) {
        unlink($stage.'/run-uc002-acceptance-gate.php');
    }
    if (isset($stage) && is_dir($stage)) rmdir($stage);
    if (is_dir($root.'/sif')) rmdir($root.'/sif');
    if (isset($frontendRoot) && is_dir($frontendRoot)) rmdir($frontendRoot);
    if (is_dir($root.'/intranet')) rmdir($root.'/intranet');
    rmdir($root);
}
echo "UC002 acceptance gate self-test: $passed/".(count($cases)+3)." PASS\n";
