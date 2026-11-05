<?php
declare(strict_types=1);

require dirname(__DIR__) . '/AdministrativeGestioConnection.php';

$passed = 0;
function adminConfigCheck(bool $condition, string $label): void
{
    global $passed;
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    ++$passed;
}
function adminConfigReject(callable $action, string $label): void
{
    try {
        $action();
    } catch (RuntimeException|InvalidArgumentException $error) {
        adminConfigCheck($error->getCode() === 503, $label . ' status');
        adminConfigCheck(!str_contains($error->getMessage(), 'synthetic-password'), $label . ' no secret');
        return;
    }
    throw new RuntimeException('FAIL expected rejection: ' . $label);
}

$valid = [
    'SIF_ENV' => 'development', 'GESTIO_ADMIN_DB_HOST' => 'localhost',
    'GESTIO_ADMIN_DB_NAME' => 'gestio_dev', 'GESTIO_ADMIN_DB_USER' => 'synthetic-admin',
    'GESTIO_ADMIN_DB_PASSWORD' => 'synthetic-password',
];
$settings = AdministrativeGestioConnection::configuration($valid);
adminConfigCheck($settings['database'] === 'gestio_dev' && $settings['port'] === 3306
    && $settings['socket'] === null, 'explicit development destination');
$local = array_replace($valid, ['SIF_ENV' => 'test', 'GESTIO_ADMIN_DB_NAME' => 'migration_lab_admin_fixture',
    'GESTIO_ADMIN_DB_PASSWORD' => '', 'GESTIO_ADMIN_DB_SOCKET' => '/tmp/private-mysql.sock']);
adminConfigCheck(AdministrativeGestioConnection::configuration($local)['socket'] === '/tmp/private-mysql.sock',
    'local test socket only with fresh lab schema');
foreach ([
    ['SIF_ENV' => 'production'], ['SIF_ENV' => 'preproduction'], ['SIF_ENV' => ''],
    ['GESTIO_ADMIN_DB_NAME' => 'web_dev'], ['GESTIO_ADMIN_DB_NAME' => 'gestio'],
    ['GESTIO_ADMIN_DB_NAME' => 'intra_dev'], ['GESTIO_ADMIN_DB_NAME' => 'sif_dev'],
    ['GESTIO_ADMIN_DB_USER' => ''], ['GESTIO_ADMIN_DB_PASSWORD' => ''],
    ['GESTIO_ADMIN_DB_HOST' => ''], ['GESTIO_ADMIN_DB_HOST' => "bad\0host"],
    ['GESTIO_ADMIN_DB_PORT' => '0'], ['GESTIO_ADMIN_DB_PORT' => '65536'],
    ['GESTIO_ADMIN_DB_PORT' => '3306;dbname=gestio'],
    ['GESTIO_ADMIN_DB_SOCKET' => '/tmp/socket'], ['WEB_DB_USER' => 'SYNTHETIC-ADMIN'],
    ['SIF_LEGACY_DB_USER' => 'synthetic-admin'], ['SIF_DB_USER' => 'synthetic-admin'],
    ['SIF_LEGACY_HISTORY_DB_USER' => 'synthetic-admin'],
] as $i => $changes) {
    adminConfigReject(static fn () => AdministrativeGestioConnection::configuration(array_replace($valid, $changes)),
        'invalid development configuration ' . $i);
}
foreach ([
    ['GESTIO_ADMIN_DB_NAME' => 'gestio_dev'], ['GESTIO_ADMIN_DB_NAME' => 'sif_test_admin'],
    ['GESTIO_ADMIN_DB_HOST' => 'remote.invalid'], ['GESTIO_ADMIN_DB_SOCKET' => 'relative.sock'],
] as $i => $changes) {
    adminConfigReject(static fn () => AdministrativeGestioConnection::configuration(array_replace($local, $changes)),
        'invalid test boundary ' . $i);
}
foreach (['buscarObsGeneral', 'insertObsGeneral', 'updHideObsGeneral'] as $operation) {
    adminConfigCheck(str_contains(AdministrativeGestioConnection::operationSql($operation), 'aobservacions'),
        'scoped observation operation ' . $operation);
}
foreach (['obtInscTrob', 'updMailTrob'] as $operation) {
    adminConfigCheck(str_contains(AdministrativeGestioConnection::operationSql($operation), 'mailing_trobades'),
        'scoped mailing operation ' . $operation);
}
foreach (['insertFactura', 'SELECT * FROM factures', 'reserveIdPag', 'unknown'] as $operation) {
    adminConfigReject(static fn () => AdministrativeGestioConnection::operationSql($operation), 'operation allowlist');
}
adminConfigCheck(!method_exists(AdministrativeGestioConnection::class, 'prepare'), 'no arbitrary SQL gateway');
$connector = new AdministrativeGestioConnection();
adminConfigReject(static fn () => $connector->prepareOperation('buscarObsGeneral'), 'disconnected statement');
$connector->closeStmt(); $connector->desconectarBD(); $connector->desconectarBD();
adminConfigCheck(true, 'empty/repeated cleanup is safe');

echo 'RESULT ' . $passed . " PASS / 0 FAIL\n";
