<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\FiscalOperationDateReadinessInspector as Inspector;

$checks = 0;
$run = static function (string $title, array $row, string $expected) use (&$checks): void {
    $actual = Inspector::inspectRow($row);
    if ($actual !== $expected) {
        throw new RuntimeException($title . ': expected ' . $expected . ', got ' . $actual);
    }
    ++$checks;
    echo "PASS {$title}\n";
};

$record = static function (?string $day, ?string $aeat): string {
    return json_encode([
        'fiscal_snapshot' => ['invoice' => ['operation_date' => $day]],
        'aeat' => ['record' => array_filter(
            ['FechaOperacion' => $aeat], static fn($v) => $v !== null
        )],
    ], JSON_THROW_ON_ERROR);
};
$base = [
    'DATA_EMISSIO' => '2026-11-13 10:30:00',
    'DATA_OPERACIO' => '2026-11-12 00:00:00',
    'PAYLOAD_JSON' => $record('2026-11-12', '12-11-2026'),
];
$run('frozen fiscal day matches factura and AEAT alta', $base, 'MATCHED');
$run('nullable operation dates remain unclassified',
    array_replace($base, [
        'DATA_OPERACIO' => null,
        'PAYLOAD_JSON' => $record(null, null),
    ]), 'UNDATED');
$run('fiscal Alta already dated but database field empty requires review',
    array_replace($base, ['DATA_OPERACIO' => null]), 'FROZEN_DB_MISMATCH');
$run('different AEAT date cannot pass fiscal consistency',
    array_replace($base, ['PAYLOAD_JSON' => $record('2026-11-12', '13-11-2026')]),
    'FROZEN_AEAT_MISMATCH');
$run('unexpected date in factura without fiscal snapshot is not allowed',
    array_replace($base, ['PAYLOAD_JSON' => $record(null, null)]),
    'UNEXPECTED_OPERATION_DATE');
$run('future operation day requires fiscal review',
    array_replace($base, ['PAYLOAD_JSON' => $record('2026-11-14', '14-11-2026')]),
    'DATE_AFTER_ISSUANCE_OR_ISSUANCE_INVALID');
$run('impossible fiscal date is rejected',
    array_replace($base, ['PAYLOAD_JSON' => $record('2026-02-30', '30-02-2026')]),
    'INVALID_FROZEN_DATE');
$run('corrupted JSON does not pass',
    array_replace($base, ['PAYLOAD_JSON' => '{']),
    'INVALID_RECORD_JSON');
$run('absent fiscal snapshot cannot be called consistent',
    array_replace($base, ['PAYLOAD_JSON' => '{"aeat":{"record":{}}}']),
    'MISSING_IMMUTABLE_SNAPSHOT');


/** Fake PDO guards against any DDL/DML and exercises the actual inspector. */
final class Uc023ReadOnlyFakeStatement extends PDOStatement
{
    public function __construct(private array $rows) {}

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->rows[0] ?? false;
    }
}
final class Uc023ReadOnlyFakeDatabase extends PDO
{
    public array $queries = [];
    public function __construct(private array $responses) {}

    public function query(
        string $query,
        ?int $fetchMode = null,
        mixed ...$fetchModeArgs
    ): PDOStatement|false {
        if (preg_match('/^\s*SELECT\b/i', $query) !== 1) {
            throw new RuntimeException('Inspector attempted a non-SELECT query');
        }
        $this->queries[] = $query;
        $index = count($this->queries) - 1;
        if (!isset($this->responses[$index])) {
            throw new RuntimeException('Unexpected inspector query');
        }
        return new Uc023ReadOnlyFakeStatement($this->responses[$index]);
    }
}

$undated = array_replace($base, [
    'DATA_OPERACIO' => null, 'PAYLOAD_JSON' => $record(null, null),
]);
$bad = array_replace($base, ['DATA_OPERACIO' => null]);
$db = new Uc023ReadOnlyFakeDatabase([
    [$base, $undated, $bad],
    [['n' => 3, 'bad' => 0]],
]);
$report = (new Inspector())->inspect($db);
if (($report['counts']['consistent_dated'] ?? null) !== 1
    || ($report['counts']['undated_unclassified'] ?? null) !== 1
    || ($report['counts']['inconsistent'] ?? null) !== 1
    || ($report['mismatch_codes']['FROZEN_DB_MISMATCH'] ?? null) !== 1
    || ($report['snapshot_consistent'] ?? null) !== false
    || ($report['safe_to_merge_from_this_report_alone'] ?? null) !== false) {
    throw new RuntimeException('Inspector incorrectly certified an inconsistent snapshot');
}
++$checks;
echo "PASS mixed historic/new sample catches fiscal drift\n";

$clean = new Uc023ReadOnlyFakeDatabase([
    [$base, $undated], [['n' => 2, 'bad' => 0]],
]);
$cleanReport = (new Inspector())->inspect($clean);
if (($cleanReport['snapshot_consistent'] ?? null) !== true
    || ($cleanReport['has_dated_sample'] ?? null) !== true
    || ($cleanReport['e2e_verified'] ?? null) !== false
    || ($cleanReport['safe_to_merge_from_this_report_alone'] ?? null) !== false
    || count($clean->queries) !== 2) {
    throw new RuntimeException('Clean snapshot was mistaken for complete E2E validation');
}
++$checks;
echo "PASS consistent snapshot still does not authorize merge\n";

$coverageMismatch = new Uc023ReadOnlyFakeDatabase([
    [$base], [['n' => 1, 'bad' => 1]],
]);
$coverageReport = (new Inspector())->inspect($coverageMismatch);
if (($coverageReport['snapshot_consistent'] ?? null) !== false
    || ($coverageReport['counts']['course_coverage_amount_mismatches'] ?? null) !== 1) {
    throw new RuntimeException('Course fractional coverage mismatch was not detected');
}
++$checks;
echo "PASS mismatched fractional coverage blocks snapshot consistency\n";

$empty = new Uc023ReadOnlyFakeDatabase([
    [], [['n' => 0, 'bad' => null]],
]);
$emptyReport = (new Inspector())->inspect($empty);
if (($emptyReport['has_dated_sample'] ?? null) !== false
    || ($emptyReport['safe_to_merge_from_this_report_alone'] ?? null) !== false) {
    throw new RuntimeException('Empty DEV must not count as validated');
}
++$checks;
echo "PASS empty DEV cannot be considered a tested circuit\n";

echo "{$checks} UC023 readonly fiscal consistency cases PASS\n";
