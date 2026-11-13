<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/Service/Uc069DevHttpGate.php';

use Prisma\Sif\Service\Uc069DevHttpGate;

$base = ['HTTP_HOST' => 'pay-dev.prisma.cat', 'HTTPS' => 'on',
    'REQUEST_METHOD' => 'POST', 'CONTENT_TYPE' => 'application/json'];
$dev = 'mysql:host=127.0.0.1;dbname=sif_dev;charset=utf8mb4';
$cases = [
    [$base, 'development', $dev, '1', true],
    [$base, 'development', $dev, '0', false],
    [$base, 'preproduction', $dev, '1', false],
    [$base, 'production', $dev, '1', false],
    [$base, 'development', 'mysql:host=localhost;dbname=factures', '1', false],
    [$base, 'development', 'mysql:host=localhost;dbname=sif_pre', '1', false],
    [$base, 'development', 'mysql:host=localhost;dbname=sif_dev;dbname=factures', '1', false],
    [$base, 'development', 'mysql:host=localhost;dbname=sif_dev;DBNAME=other', '1', false],
    [$base, 'development', 'pgsql:dbname=sif_dev', '1', false],
    [array_replace($base, ['HTTP_HOST' => 'pay-pre.prisma.cat']), 'development', $dev, '1', false],
    [array_replace($base, ['HTTP_HOST' => 'pay-dev.prisma.cat.attacker.com']), 'development', $dev, '1', false],
    [array_replace($base, ['HTTPS' => 'off']), 'development', $dev, '1', false],
    [array_replace($base, ['REQUEST_METHOD' => 'GET']), 'development', $dev, '1', false],
    [array_replace($base, ['CONTENT_TYPE' => 'text/plain']), 'development', $dev, '1', false],
    [array_replace($base, ['CONTENT_TYPE' => 'application/json; charset=utf-8']), 'development', $dev, '1', true],
];
foreach ($cases as $i => [$server, $environment, $dsn, $flag, $expected]) {
    if (Uc069DevHttpGate::permits($server, $environment, $dsn, $flag) !== $expected) {
        throw new RuntimeException('UC069 DEV HTTP preflight case ' . ($i + 1) . ' failed');
    }
}
echo 'UC069 DEV HTTP preflight: ' . count($cases) . '/' . count($cases) . " PASS\n";
