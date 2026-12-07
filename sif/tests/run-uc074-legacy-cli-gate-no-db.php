<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRecordLegacyCliWriteGate;

$dsn = 'mysql:host=127.0.0.1;dbname=sif_test;charset=utf8mb4';
$cases = [
    ['test isolated with explicit opt-in', 'test', '1', $dsn, true],
    ['test suffixed isolation', 'test', '1', 'mysql:host=localhost;dbname=sif_test_uc074', true],
    ['local even opted-in', 'local', '1', $dsn, false],
    ['development even opted-in', 'development', '1', $dsn, false],
    ['preproduction even opted-in', 'preproduction', '1', $dsn, false],
    ['production even opted-in', 'production', '1', $dsn, false],
    ['test without opt-in', 'test', false, $dsn, false],
    ['test with zero', 'test', '0', $dsn, false],
    ['test with yes', 'test', 'yes', $dsn, false],
    ['test with true', 'test', 'true', $dsn, false],
    ['test with extra spaces', 'test', ' 1 ', $dsn, false],
    ['missing env', '', '1', $dsn, false],
    ['remote MySQL rejected', 'test', '1', 'mysql:host=remote.example;dbname=sif_test', false],
    ['production database rejected', 'test', '1', 'mysql:host=localhost;dbname=factures', false],
    ['local non-test db rejected', 'test', '1', 'mysql:host=localhost;dbname=sif_dev', false],
    ['SQLite rejected', 'test', '1', 'sqlite::memory:', false],
    ['duplicate DSN host rejected', 'test', '1', 'mysql:host=localhost;host=remote.example;dbname=sif_test', false],
    ['socket override rejected', 'test', '1', 'mysql:host=localhost;dbname=sif_test;unix_socket=/tmp/mysql.sock', false],
];

$pass = 0;
$fail = 0;
$guard = new FiscalRecordLegacyCliWriteGate();
foreach ($cases as [$name, $env, $optIn, $dbDsn, $allow]) {
    $accepted = false;
    try {
        $guard->assertAllowed($env, $optIn, $dbDsn);
        $accepted = true;
    } catch (SifException $e) {
        if ($e->getCode() !== 403) {
            throw $e;
        }
    }
    if ($accepted === $allow) {
        echo "[PASS] {$name}\n";
        ++$pass;
    } else {
        echo "[FAIL] {$name}\n";
        ++$fail;
    }
}
echo "UC-074 legacy CLI: {$pass} PASS / {$fail} FAIL\n";
exit($fail === 0 && $pass === count($cases) ? 0 : 1);
