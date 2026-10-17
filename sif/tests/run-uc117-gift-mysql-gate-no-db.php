<?php

declare(strict_types=1);
/**
 * Tests all DENIAL branches of the UC-117 MySQL integration runner.
 * Never supplies a valid connection configuration; no DB or network calls.
 */
if (PHP_SAPI !== 'cli') exit(2);
$script = __DIR__ . '/run-uc117-gift-integration-mysql.php';
$checks = [
    ['no explicit argument', [], 'test', '1',
        'mysql:host=127.0.0.1;dbname=sif_test;charset=utf8mb4',
        'UC117_MYSQL_TEST_REQUIRES_EXPLICIT_CLI_FLAG'],
    ['unknown argument', ['--wrong'], 'test', '1',
        'mysql:host=127.0.0.1;dbname=sif_test;charset=utf8mb4',
        'UC117_MYSQL_TEST_REQUIRES_EXPLICIT_CLI_FLAG'],
    ['extra argument', ['--mysql-test','--other'], 'test', '1',
        'mysql:host=127.0.0.1;dbname=sif_test;charset=utf8mb4',
        'UC117_MYSQL_TEST_REQUIRES_EXPLICIT_CLI_FLAG'],
    ['production forbidden', ['--mysql-test'], 'production', '1',
        'mysql:host=127.0.0.1;dbname=factures;charset=utf8mb4',
        'UC117_MYSQL_TEST_REQUIRES_EXPLICIT_SIF_TEST_ENVIRONMENT'],
    ['development forbidden', ['--mysql-test'], 'development', '1',
        'mysql:host=127.0.0.1;dbname=sif_dev;charset=utf8mb4',
        'UC117_MYSQL_TEST_REQUIRES_EXPLICIT_SIF_TEST_ENVIRONMENT'],
    ['no positive opt-in forbidden', ['--mysql-test'], 'test', '0',
        'mysql:host=127.0.0.1;dbname=sif_test;charset=utf8mb4',
        'UC117_MYSQL_TEST_REQUIRES_EXPLICIT_SIF_TEST_ENVIRONMENT'],
    ['production schema while test flagged forbidden', ['--mysql-test'], 'test', '1',
        'mysql:host=127.0.0.1;dbname=factures;charset=utf8mb4',
        'UC117_MYSQL_TEST_REQUIRES_ISOLATED_SIF_TEST_DSN'],
    ['missing DSN forbidden', ['--mysql-test'], 'test', '1', '',
        'UC117_MYSQL_TEST_REQUIRES_ISOLATED_SIF_TEST_DSN'],
];
$passed = 0;
foreach ($checks as [$label,$args,$envName,$optIn,$dsn,$expected]) {
    $env = array_merge($_ENV, [
        'SIF_ENV'=>$envName, 'SIF_UC117_MYSQL_TESTS'=>$optIn,
        'SIF_DB_DSN'=>$dsn,
    ]);
    $pipes=[];
    $proc=proc_open(array_merge([PHP_BINARY,'-n',$script],$args),
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],
        $pipes,__DIR__,$env);
    if (!is_resource($proc)) throw new RuntimeException('Cannot execute denial case '.$label);
    fclose($pipes[0]);
    $stdout=stream_get_contents($pipes[1]);fclose($pipes[1]);
    $stderr=stream_get_contents($pipes[2]);fclose($pipes[2]);
    $exit=proc_close($proc);
    if ($exit!==2 || $stdout!=='' || !str_contains($stderr,$expected)) {
        throw new RuntimeException('Incorrect MySQL safety gate: '.$label);
    }
    $passed++;
    echo "PASS $label\n";
}
$contract = file_get_contents($script);
foreach ([
    'same global advisory lock as other suites' => "sif_tests:' . \$actualSchema",
    'schema read from live connection before test' => "SELECT DATABASE()",
    'lock acquired before fixture tests' => "SELECT GET_LOCK(?, 0)",
    'lock released before exit' => "SELECT RELEASE_LOCK(?)",
    'requires opt-in variable' => "SIF_UC117_MYSQL_TESTS",
    'explicit test database name required' => "dbname=sif_test",
] as $label=>$fragment) {
    if (!is_string($contract) || !str_contains($contract, $fragment)) {
        throw new RuntimeException('FAIL MySQL runner safety contract: '.$label);
    }
    $passed++;
    echo "PASS $label\n";
}
echo "UC117 GIFT MySQL runner safety: $passed/".(count($checks)+6)." PASS (8 denials + 6 static, no DB).\n";
