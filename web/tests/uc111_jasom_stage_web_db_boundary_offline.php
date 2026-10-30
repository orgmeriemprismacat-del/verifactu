<?php

declare(strict_types=1);

/** Offline source/selected schema contract, no mysqli, credentials or PAY. */
require dirname(__DIR__) . '/app/inc/Uc111JasomStageWebDbBoundary.php';
$pass = 0;
function expect(bool $ok, string $name): void
{
    global $pass;
    if (!$ok) throw new RuntimeException('FAIL: ' . $name);
    ++$pass;
}
function expectBlocked(callable $fn, string $error): void
{
    global $pass;
    try { $fn(); }
    catch (RuntimeException $ex) {
        if ($ex->getMessage() !== $error || $ex->getCode() !== 503)
            throw new RuntimeException('FAIL: wrong error or code');
        ++$pass;
        return;
    }
    throw new RuntimeException('FAIL: unexpected acceptance');
}
$dev = [
    'host' => 'db-internal', 'name' => 'web_dev', 'user' => 'user',
    'password' => '', 'port' => 3306, 'charset' => 'utf8mb4',
];
expect(Uc111JasomStageWebDbBoundary::expectedSchema('development', $dev) === 'web_dev', 'dev schema');
foreach (['localhost', '127.0.0.1', '::1'] as $host) {
    $test = array_replace($dev, ['host' => $host, 'name' => 'sif_legacy_test']);
    expect(Uc111JasomStageWebDbBoundary::expectedSchema('test', $test) === 'sif_legacy_test', 'isolated local test');
}
$test = array_replace($dev, ['host' => 'localhost', 'name' => 'sif_legacy_test_uc111']);
expect(Uc111JasomStageWebDbBoundary::expectedSchema('test', $test) === 'sif_legacy_test_uc111', 'isolated test suffix');
foreach (['test', 'production', 'preproduction', 'local', '', 'DEVELOPMENT'] as $environment) {
    expectBlocked(static fn() => Uc111JasomStageWebDbBoundary::expectedSchema($environment, $dev), 'UC111_STAGE_WEB_CONFIGURATION_UNAVAILABLE');
}
foreach ([
    ['name' => 'gestio'], ['name' => 'web'], ['name' => 'web_pre'],
    ['name' => 'web_test'], ['name' => 'sif_legacy_test'],
    ['host' => 'p:db-internal'], ['host' => ''], ['host' => 'db-internal '],
    ['user' => ''], ['password' => null], ['port' => 0],
    ['port' => 65536], ['port' => '3306'], ['charset' => 'latin1'],
] as $change) {
    expectBlocked(static fn() => Uc111JasomStageWebDbBoundary::expectedSchema('development', array_replace($dev, $change)), 'UC111_STAGE_WEB_CONFIGURATION_UNAVAILABLE');
}
foreach ([
    ['host' => 'pay-test.prisma.cat'], ['host' => 'db-prod'],
    ['name' => 'gestio'], ['name' => 'web_dev'], ['name' => 'web_pre'],
    ['name' => 'sif_legacy_test_bad-name'], ['name' => 'sif_legacy_test '],
] as $change) {
    expectBlocked(static fn() => Uc111JasomStageWebDbBoundary::expectedSchema('test', array_replace($test, $change)), 'UC111_STAGE_WEB_CONFIGURATION_UNAVAILABLE');
}
Uc111JasomStageWebDbBoundary::assertSelectedSession(['selected_schema' => 'web_dev', 'autocommit_enabled' => 1], 'web_dev');
++$pass;
Uc111JasomStageWebDbBoundary::assertSelectedSession(['selected_schema' => 'sif_legacy_test', 'autocommit_enabled' => '1'], 'sif_legacy_test');
++$pass;
foreach ([
    ['selected_schema' => 'gestio', 'autocommit_enabled' => '1'],
    ['selected_schema' => 'web_pre', 'autocommit_enabled' => 1],
    ['selected_schema' => null, 'autocommit_enabled' => 1],
    ['selected_schema' => 'web_dev', 'autocommit_enabled' => 0],
    ['selected_schema' => 'web_dev', 'autocommit_enabled' => '01'],
    ['selected_schema' => 'web_dev', 'autocommit_enabled' => true],
    ['selected_schema' => 'web_dev'],
] as $session) {
    expectBlocked(static fn() => Uc111JasomStageWebDbBoundary::assertSelectedSession($session, 'web_dev'), 'UC111_STAGE_WEB_SESSION_UNAVAILABLE');
}
echo "UC111 staging selected WEB schema (offline): {$pass} PASS / 0 FAIL; no MySQL or PAY.\n";
