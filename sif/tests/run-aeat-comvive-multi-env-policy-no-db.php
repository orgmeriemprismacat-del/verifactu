<?php

declare(strict_types=1);

// No DB, SOAP, certificates, network, INI or mail. Pure dispatch policy cases.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Aeat\SoapTransport;
use Prisma\Sif\Service\AeatComviveEnvironmentPolicy;

$cases = 0;
$test = static function (string $name, callable $fn, bool $allowed) use (&$cases): void {
    $actual = true;
    try {
        $fn();
    } catch (\UnexpectedValueException) {
        $actual = false;
    }
    if ($actual !== $allowed) {
        throw new \RuntimeException('AEAT Comvive policy fixture failed: ' . $name);
    }
    $cases++;
    echo '[PASS] ' . $name . PHP_EOL;
};

$flags = [
    'development' => 'SIF_POSTPAYMENT_AEAT_TEST_DEV_ENABLED',
    'test' => 'SIF_POSTPAYMENT_AEAT_TEST_TEST_ENABLED',
    'preproduction' => 'SIF_POSTPAYMENT_AEAT_TEST_PRE_ENABLED',
    'production' => 'SIF_POSTPAYMENT_AEAT_PRODUCTION_CRON_ENABLED',
];
$dbNames = [
    'development' => 'sif_dev',
    'test' => 'sif_test',
    'preproduction' => 'sif_pre',
    'production' => 'factures',
];

$fixture = static function (string $env, bool $enabled = true) use ($flags, $dbNames): array {
    $prod = $env === 'production';
    $dsn = 'mysql:host=private-host;dbname=' . $dbNames[$env] . ';charset=utf8mb4';
    $config = [
        'env' => $env,
        'db' => ['dsn' => $dsn, 'user' => 'private-user', 'password' => 'private-secret'],
        'aeat' => [
            'mode' => $prod ? 'production' : 'test',
            'endpoint' => $prod ? SoapTransport::PRODUCTION_ENDPOINT : SoapTransport::TEST_ENDPOINT,
            'production_enabled' => $prod,
        ],
    ];
    $runtime = [
        'SIF_ENV' => $env,
        'SIF_DB_DSN' => $dsn,
        'SIF_DB_USER' => 'private-user',
        'SIF_DB_PASSWORD' => 'private-secret',
        'SIF_AEAT_PRODUCTION_ENABLED' => $prod ? '1' : '0',
    ];
    if ($enabled) $runtime[$flags[$env]] = '1';
    return [$config, $runtime];
};

foreach (array_keys($flags) as $env) {
    [$config, $runtime] = $fixture($env);
    $test($env . ' armed correct target', static function () use ($config, $runtime, $env): void {
        $p = AeatComviveEnvironmentPolicy::resolve($config, $runtime);
        if ($p['enabled'] !== true || $p['environment'] !== $env
            || $p['mode'] !== ($env === 'production' ? 'production' : 'test')
            || $p['target'] !== ($env === 'production' ? '--send-production' : '--send-test')
            || $p['delegation'] !== ($env === 'development' ? 'DEV_WRAPPER' : 'CANONICAL')) {
            throw new \RuntimeException('AEAT policy did not select exact mode for ' . $env);
        }
    }, true);
    [$config, $runtime] = $fixture($env, false);
    $test($env . ' disabled by default', static function () use ($config, $runtime): void {
        if (AeatComviveEnvironmentPolicy::resolve($config, $runtime)['enabled'] !== false) {
            throw new \RuntimeException('Disabled Comvive policy unexpectedly armed');
        }
    }, true);
    [$config, $runtime] = $fixture($env);
    $runtime[$flags[$env]] = 'true'; // textual truth is NOT explicit approval.
    $test($env . ' rejects textual truth', static function () use ($config, $runtime): void {
        if (AeatComviveEnvironmentPolicy::resolve($config, $runtime)['enabled'] !== false) {
            throw new \RuntimeException('Weak Comvive policy flag interpretation');
        }
    }, true);
    [$config, $runtime] = $fixture($env);
    $runtime['SIF_ENV'] = $env === 'development' ? 'test' : 'development';
    $test($env . ' rejects environment spoofing',
        static fn () => AeatComviveEnvironmentPolicy::resolve($config, $runtime), false);
    [$config, $runtime] = $fixture($env);
    $config['aeat']['mode'] = $env === 'production' ? 'test' : 'production';
    $test($env . ' rejects incorrect AEAT mode',
        static fn () => AeatComviveEnvironmentPolicy::resolve($config, $runtime), false);
    [$config, $runtime] = $fixture($env);
    $config['aeat']['endpoint'] = $env === 'production'
        ? SoapTransport::TEST_ENDPOINT : SoapTransport::PRODUCTION_ENDPOINT;
    $test($env . ' rejects mismatched AEAT endpoint',
        static fn () => AeatComviveEnvironmentPolicy::resolve($config, $runtime), false);
}

foreach (['test', 'preproduction', 'production'] as $env) {
    foreach (['SIF_DB_DSN', 'SIF_DB_USER', 'SIF_DB_PASSWORD'] as $key) {
        [$config, $runtime] = $fixture($env);
        unset($runtime[$key]);
        $test($env . ' missing ' . $key . ' blocks before send',
            static fn () => AeatComviveEnvironmentPolicy::resolve($config, $runtime), false);
    }
    [$config, $runtime] = $fixture($env);
    $config['db']['dsn'] = 'mysql:host=private;dbname=wrong;charset=utf8mb4';
    $runtime['SIF_DB_DSN'] = $config['db']['dsn'];
    $test($env . ' rejects foreign DB',
        static fn () => AeatComviveEnvironmentPolicy::resolve($config, $runtime), false);
    [$config, $runtime] = $fixture($env);
    $config['db']['dsn'] .= ';dbname=' . $dbNames[$env];
    $runtime['SIF_DB_DSN'] = $config['db']['dsn'];
    $test($env . ' rejects duplicate dbname',
        static fn () => AeatComviveEnvironmentPolicy::resolve($config, $runtime), false);
}

[$config, $runtime] = $fixture('production');
$runtime['SIF_AEAT_PRODUCTION_ENABLED'] = '0';
$test('production refuses cron-only release',
    static fn () => AeatComviveEnvironmentPolicy::resolve($config, $runtime), false);
[$config, $runtime] = $fixture('production');
$config['aeat']['production_enabled'] = false;
$test('production refuses disabled fiscal production mode',
    static fn () => AeatComviveEnvironmentPolicy::resolve($config, $runtime), false);
[$config, $runtime] = $fixture('production');
unset($runtime[$flags['production']]);
$runtime[$flags['development']] = '1'; // copy from DEV must not arm PROD.
$test('production cannot inherit DEV enabled flag', static function () use ($config, $runtime): void {
    if (AeatComviveEnvironmentPolicy::resolve($config, $runtime)['enabled'] !== false) {
        throw new \RuntimeException('Production accepted a copied DEV flag');
    }
}, true);
[$config, $runtime] = $fixture('test');
unset($runtime[$flags['test']]);
$runtime[$flags['development']] = '1';
$test('TEST cannot inherit DEV enabled flag', static function () use ($config, $runtime): void {
    if (AeatComviveEnvironmentPolicy::resolve($config, $runtime)['enabled'] !== false) {
        throw new \RuntimeException('TEST accepted DEV flag');
    }
}, true);

echo 'AEAT Comvive four-environment policy: ' . $cases . " PASS; NO DB or SOAP\n";
