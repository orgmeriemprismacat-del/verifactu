<?php

declare(strict_types=1);

/**
 * UC-074: test-only legacy capability must inspect the actual PDO database,
 * not just the DSN supplied when the capability was constructed.
 * Uses a PDO stub: no network, MySQL or database mutation.
 */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRecordLegacyTestAuthorization;

class Uc074LegacyDatabaseNameStatement extends \PDOStatement
{
    public function __construct(private string $database)
    {
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->database;
    }
}

class Uc074LegacyDatabaseNamePdo extends \PDO
{
    public function __construct(private string $database)
    {
    }

    public function query(
        string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs
    ): \PDOStatement|false {
        if ($query !== 'SELECT DATABASE()') {
            throw new \RuntimeException('Unexpected PDO query in pure test');
        }
        return new Uc074LegacyDatabaseNameStatement($this->database);
    }
}

$oldEnvironment = getenv('SIF_ENV');
$pass = 0;
$fail = 0;
try {
    putenv('SIF_ENV=test');
    $capability = FiscalRecordLegacyTestAuthorization::forIsolatedTest(
        'test', 'mysql:host=127.0.0.1;dbname=sif_test_uc074'
    );
    foreach ([
        ['valid test database', 'sif_test_uc074', true],
        ['valid base test database', 'sif_test', true],
        ['production invoice database denied', 'factures', false],
        ['dev invoice database denied', 'sif_dev', false],
        ['noncanonical test database denied', 'sif_test-fake', false],
        ['missing database denied', '', false],
    ] as [$name, $actualDb, $expected]) {
        $ok = false;
        try {
            $capability->assertConnection(new Uc074LegacyDatabaseNamePdo($actualDb));
            $ok = true;
        } catch (SifException $e) {
            if ($e->getCode() !== 403) {
                throw $e;
            }
        }
        if ($ok === $expected) {
            echo "[PASS] {$name}\n";
            ++$pass;
        } else {
            echo "[FAIL] {$name}\n";
            ++$fail;
        }
    }

    putenv('SIF_ENV=production');
    try {
        $capability->assertConnection(new Uc074LegacyDatabaseNamePdo('sif_test'));
        echo "[FAIL] runtime switched from test to production\n";
        ++$fail;
    } catch (SifException $e) {
        if ($e->getCode() !== 403) {
            throw $e;
        }
        echo "[PASS] runtime switched from test to production denied\n";
        ++$pass;
    }
} finally {
    if ($oldEnvironment === false) {
        putenv('SIF_ENV');
    } else {
        putenv('SIF_ENV=' . $oldEnvironment);
    }
}
echo "UC-074 live PDO test-capability gate: {$pass} PASS / {$fail} FAIL\n";
exit($pass === 7 && $fail === 0 ? 0 : 1);
