<?php

declare(strict_types=1);

/**
 * Runs the exact CLI from this checkout, without MySQL, HMAC or PAY traffic.
 * Usage: php -n web/tests/uc111_jasom_stage_cli_offline.php
 * Source and signed client are integrated. Without the mysqli extension the
 * explicit DEV/TEST path must still fail before opening WEB.
 */
$script = dirname(__DIR__) . '/app/scripts/process-uc111-jasom-stage.php';
if (!is_file($script) || !function_exists('proc_open')) {
    fwrite(STDERR, "UC111_CLI_TEST_PREREQUISITES_UNAVAILABLE\n");
    exit(2);
}

$pass = 0;
$missingDependency=!is_file(dirname(__DIR__).'/app/inc/SifNoviceEnrollmentStageClient.php');
$dependencyError=$missingDependency?'UC111_STAGE_CLI_DEPENDENCIES_UNAVAILABLE':'UC111_STAGE_CLI_UNAVAILABLE';
$cases = [
    ['no arguments', [], [], 3, 'UC111_STAGE_CLI_DISABLED'],
    ['explicit run but no flags', ['--execute'], [], 3, 'UC111_STAGE_CLI_DISABLED'],
    ['only dispatch flag', ['--execute'], [
        'SIF_ENV'=>'development','UC111_STAGE_OUTBOX_DISPATCH_ENABLED'=>'1'
    ], 3, 'UC111_STAGE_CLI_DISABLED'],
    ['only transport flag', ['--execute'], [
        'SIF_ENV'=>'development','SIF_NOVICE_ENROLLMENT_STAGE_ENABLED'=>'1'
    ], 3, 'UC111_STAGE_CLI_DISABLED'],
    ['production refuses', ['--execute'], [
        'SIF_ENV'=>'production','UC111_STAGE_OUTBOX_DISPATCH_ENABLED'=>'1',
        'SIF_NOVICE_ENROLLMENT_STAGE_ENABLED'=>'1'
    ], 3, 'UC111_STAGE_CLI_DISABLED'],
    ['preproduction refuses', ['--execute'], [
        'SIF_ENV'=>'preproduction','UC111_STAGE_OUTBOX_DISPATCH_ENABLED'=>'1',
        'SIF_NOVICE_ENROLLMENT_STAGE_ENABLED'=>'1'
    ], 3, 'UC111_STAGE_CLI_DISABLED'],
    ['test environment without mysqli runtime', ['--execute'], [
        'SIF_ENV'=>'test','UC111_STAGE_OUTBOX_DISPATCH_ENABLED'=>'1',
        'SIF_NOVICE_ENROLLMENT_STAGE_ENABLED'=>'1'
    ], 3, $dependencyError],
    ['dev environment without mysqli runtime', ['--execute','--limit=1'], [
        'SIF_ENV'=>'development','UC111_STAGE_OUTBOX_DISPATCH_ENABLED'=>'1',
        'SIF_NOVICE_ENROLLMENT_STAGE_ENABLED'=>'1'
    ], 3, $dependencyError],
];

$invalid = [
    ['--run'], ['--preview'], ['--execute','--execute'],
    ['--execute','--limit=0'], ['--execute','--limit=21'],
    ['--execute','--limit=01'], ['--execute','--limit=-1'],
    ['--execute','--limit=2.0'], ['--execute','--limit=1e1'],
    ['--execute','--limit=5','--limit=5'],
    ['--execute','--limit=1','--unknown'], ['--execute','--limit=100000'],
];
foreach ($invalid as $args) {
    $cases[] = ['invalid arguments', $args, [], 2, 'UC111_STAGE_CLI_INVALID_ARGUMENTS'];
}

foreach ($cases as [$name,$args,$overrides,$expectedExit,$expectedError]) {
    $environment = [
        'PATH' => getenv('PATH') ?: '/usr/bin:/bin',
        'HOME' => sys_get_temp_dir(),
        'SIF_ENV' => 'unset',
        'UC111_STAGE_OUTBOX_DISPATCH_ENABLED' => '0',
        'SIF_NOVICE_ENROLLMENT_STAGE_ENABLED' => '0',
        'WEB_DB_HOST' => '',
        'WEB_DB_USER' => '',
        'WEB_DB_PASSWORD' => '',
        'WEB_DB_NAME' => '',
        'SIF_INTERNAL_API_SECRET' => '',
    ] + $overrides;
    foreach ($overrides as $key => $value) {
        $environment[$key] = $value;
    }
    $command = array_merge([PHP_BINARY, '-n', $script], $args);
    $proc = proc_open(
        $command,
        [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']],
        $pipes,
        null,
        $environment
    );
    if (!is_resource($proc)) {
        throw new RuntimeException('UC111_CLI_TEST_PROCESS_UNAVAILABLE');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($proc);

    if ($exitCode !== $expectedExit
        || $stdout !== ''
        || trim((string)$stderr) !== $expectedError) {
        throw new RuntimeException(
            'FAIL '.$name.' exit='.$exitCode.' output='.substr((string)$stdout,0,80)
            .' error='.substr((string)$stderr,0,80)
        );
    }
    $pass++;
}
echo "UC111 staging CLI offline: {$pass} PASS / 0 FAIL; no MySQL or HTTP.\n";
