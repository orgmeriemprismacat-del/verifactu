<?php

declare(strict_types=1);

require __DIR__ . '/../src/Service/Uc023EvidenceDatabaseTargetGate.php';

use Prisma\Sif\Service\Uc023EvidenceDatabaseTargetGate;

$gate = new Uc023EvidenceDatabaseTargetGate();
$cases = [
    ['development', 'mysql:host=127.0.0.1;dbname=sif_dev;charset=utf8mb4', true],
    ['dev', 'mysql:dbname=sif_dev;host=localhost', true],
    ['preproduction', 'mysql:host=127.0.0.1;dbname=sif_pre', true],
    ['pre', 'mysql:dbname=sif_pre', true],
    ['production', 'mysql:host=127.0.0.1;dbname=factures', true],
    ['PROD', 'mysql:dbname=factures', true],
    ['test', 'mysql:dbname=sif_test', true],
    ['testing', 'mysql:dbname=sif_test_uc023', true],
    ['local', 'mysql:dbname=sif_test_tmp_2', true],
    ['migration', 'mysql:dbname=sif_dev', true],
    ['migration', 'mysql:dbname=sif_test_backup', true],
    ['production', 'mysql:dbname=sif_dev', false],
    ['preproduction', 'mysql:dbname=factures', false],
    ['development', 'mysql:dbname=factures', false],
    ['dev', 'mysql:dbname=sif_pre', false],
    ['test', 'mysql:dbname=factures', false],
    ['local', 'mysql:dbname=factures', false],
    ['migration', 'mysql:dbname=factures', false],
    ['migration', 'mysql:dbname=sif_migration', false],
    ['staging', 'mysql:dbname=sif_test', false],
    ['', 'mysql:dbname=sif_test', false],
    ['production', 'mysql:host=127.0.0.1', false],
    ['production', 'mysql:dbname=factures;dbname=sif_test', false],
    ['test', 'mysql:dbname=sif_test;dbname=factures', false],
    ['production', 'pgsql:dbname=factures', false],
    ['production', 'mysql:dbname=factures_other', false],
    ['test', 'mysql:dbname=sif_test-unsafe', false],
    ['test', 'mysql:dbname=sif_test_', false],
    ['test', 'mysql:dbname=sif_testing', false],
    ['PRODUCTION ', 'mysql:dbname=factures;host=localhost', true],
    ['PRODUCTION', 'mysql:dbname=FACTURES;host=localhost', false],
    ['PRODUCTION', 'MySQL:dbname=factures;host=localhost', false],
];
$passes = 0;
$failures = 0;
foreach ($cases as $i => [$env, $dsn, $expected]) {
    try {
        $actualSchema = $gate->assertMatchesEnvironment(['env' => $env, 'db' => ['dsn' => $dsn]]);
        $actual = true;
        if (!is_string($actualSchema) || $actualSchema === '') {
            throw new RuntimeException('Missing schema name');
        }
    } catch (RuntimeException $error) {
        $actual = false;
    }
    if ($expected === $actual) {
        $passes++;
        echo "PASS #{$i}\n";
    } else {
        $failures++;
        fwrite(STDERR, "FAIL #{$i}: environment={$env}, dsn={$dsn}\n");
    }
}
// No real PDO connection: prove the postconnect schema guard with synthetic
// SELECT DATABASE() responses, including false and case mismatches.
final class Uc023FakeSchemaStatement extends PDOStatement
{
    public function __construct(private mixed $schema) {}
    public function fetchColumn(int $column = 0): mixed { return $this->schema; }
}
final class Uc023FakeSchemaPdo extends PDO
{
    public function __construct(private mixed $schema) {}
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($query !== 'SELECT DATABASE()') {
            throw new RuntimeException('Unexpected PDO query in read-only schema check');
        }
        return $this->schema === false ? false : new Uc023FakeSchemaStatement($this->schema);
    }
}
$physicalCases = [
    ['sif_dev', 'sif_dev', true],
    ['sif_pre', 'sif_dev', false],
    ['FACTURES', 'factures', false],
    [null, 'factures', false],
    [false, 'sif_test', false],
];
foreach ($physicalCases as $i => [$actual, $expected, $allowed]) {
    try {
        $gate->assertConnectedSchema(new Uc023FakeSchemaPdo($actual), $expected);
        $success = true;
    } catch (RuntimeException $error) {
        $success = false;
    }
    if ($success === $allowed) {
        ++$passes;
        echo "PASS physical #{$i}\n";
    } else {
        ++$failures;
        fwrite(STDERR, "FAIL physical #{$i}: actual schema disagrees\n");
    }
}
$expectedCount = count($cases) + count($physicalCases);
echo "UC023 database target gate: {$passes} PASS, {$failures} FAIL\n";
exit($failures === 0 && $passes === $expectedCount ? 0 : 1);
