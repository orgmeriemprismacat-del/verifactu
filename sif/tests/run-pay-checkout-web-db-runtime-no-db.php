<?php
declare(strict_types=1);

// No MySQL, no secrets, no files written, no network. Run only in CLI/CI.
require dirname(__DIR__) . '/src/Http/PayCheckoutWebDatabaseEnvironment.php';
require dirname(__DIR__, 2) . '/web/app/inc/WebDatabaseConfig.php';

use Prisma\Sif\Http\PayCheckoutWebDatabaseEnvironment as Boundary;

function resetPayWebDbEnvironment(): void
{
    foreach (['HOST', 'NAME', 'USER', 'PASSWORD', 'PORT'] as $key) {
        putenv('SIF_PAY_WEB_DB_' . $key);
        putenv('WEB_DB_' . $key);
    }
    putenv('SIF_ENV');
}
function configurePayWebDbAliases(string $environment, string $name, string $host = '127.0.0.1'): void
{
    resetPayWebDbEnvironment();
    putenv('SIF_ENV=' . $environment);
    foreach (['HOST' => $host, 'NAME' => $name, 'USER' => 'synthetic_checkout_user',
        'PASSWORD' => 'synthetic_checkout_password', 'PORT' => '3306'] as $key => $value) {
        putenv('SIF_PAY_WEB_DB_' . $key . '=' . $value);
    }
}
function checkPayWebDb(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL ' . $label);
    }
    $GLOBALS['payWebDbChecks'] = ($GLOBALS['payWebDbChecks'] ?? 0) + 1;
    echo 'PASS ' . $label . "\n";
}
function rejectPayWebDb(string $expected, string $label): void
{
    try {
        Boundary::apply();
    } catch (RuntimeException $error) {
        checkPayWebDb($error->getMessage() === $expected, $label);
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $label);
}

resetPayWebDbEnvironment();
putenv('SIF_ENV=development');
Boundary::apply();
checkPayWebDb(getenv('WEB_DB_NAME') === false, 'missing alias does not invent credentials');
putenv('WEB_DB_HOST=127.0.0.1');
putenv('WEB_DB_NAME=web_dev');
putenv('WEB_DB_USER=synthetic_external_user');
putenv('WEB_DB_PASSWORD=synthetic_external_password');
Boundary::apply();
checkPayWebDb(WebDatabaseConfig::read()['user'] === 'synthetic_external_user',
    'external WEB_DB process configuration still supported');

foreach ([['development', 'web_dev'], ['preproduction', 'web_pre'],
    ['production', 'gestio'], ['production', 'web'], ['test', 'sif_legacy_test']] as [$env, $db]) {
    configurePayWebDbAliases($env, $db);
    Boundary::apply();
    $config = WebDatabaseConfig::read();
    checkPayWebDb($config['name'] === $db && $config['port'] === 3306
        && $config['password'] === 'synthetic_checkout_password', $env . ' / ' . $db);
}

configurePayWebDbAliases('production', 'web');
putenv('SIF_PAY_WEB_DB_PORT');
putenv('WEB_DB_PORT=3307');
rejectPayWebDb('PAY_WEB_DB_RUNTIME_CONFLICT', 'PROD omitted alias port cannot borrow another account port');
putenv('WEB_DB_PORT');
Boundary::apply();
checkPayWebDb(getenv('WEB_DB_PORT')==='3306','PROD complete alias gets standard port');
configurePayWebDbAliases('development', 'web_dev');
putenv('SIF_PAY_WEB_DB_PASSWORD');
rejectPayWebDb('PAY_WEB_DB_RUNTIME_INCOMPLETE', 'partial alias set rejected');
configurePayWebDbAliases('development', 'gestio');
rejectPayWebDb('PAY_WEB_DB_RUNTIME_ENVIRONMENT_MISMATCH', 'DEV cannot read production WEB database');
configurePayWebDbAliases('preproduction', 'web_dev');
rejectPayWebDb('PAY_WEB_DB_RUNTIME_ENVIRONMENT_MISMATCH', 'PRE cannot read DEV WEB database');
configurePayWebDbAliases('test', 'web_dev');
rejectPayWebDb('PAY_WEB_DB_RUNTIME_ENVIRONMENT_MISMATCH', 'TEST cannot read DEV WEB database');
configurePayWebDbAliases('test', 'sif_legacy_test', 'mysql.example');
rejectPayWebDb('PAY_WEB_DB_RUNTIME_ENVIRONMENT_MISMATCH', 'TEST requires loopback host');
configurePayWebDbAliases('development', 'web_dev');
putenv('WEB_DB_NAME=gestio');
rejectPayWebDb('PAY_WEB_DB_RUNTIME_CONFLICT', 'external and private DB name conflict');
configurePayWebDbAliases('development', 'web_dev');
putenv('WEB_DB_PASSWORD=unexpected_password');
rejectPayWebDb('PAY_WEB_DB_RUNTIME_CONFLICT', 'external and private password conflict');
configurePayWebDbAliases('development', 'web_dev');
putenv('SIF_PAY_WEB_DB_PORT=70000');
rejectPayWebDb('PAY_WEB_DB_RUNTIME_INVALID', 'invalid MySQL port');
configurePayWebDbAliases('development', 'web_dev');
putenv("SIF_PAY_WEB_DB_HOST=127.0.0.1\nBAD=1");
rejectPayWebDb('PAY_WEB_DB_RUNTIME_INVALID', 'newline injection blocked');
configurePayWebDbAliases('development', 'web_dev');
putenv('SIF_DB_PASSWORD=synthetic_fiscal_secret');
Boundary::apply();
checkPayWebDb(getenv('SIF_DB_PASSWORD') === 'synthetic_fiscal_secret',
    'fiscal credentials unchanged');
putenv('SIF_DB_PASSWORD');
resetPayWebDbEnvironment();
echo 'PAY private WEB DB environment: ' . $GLOBALS['payWebDbChecks']
    . " checks PASS (no DB access)\n";
