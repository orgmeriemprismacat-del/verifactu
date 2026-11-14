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
$run('historic undated row is not assumed to be a fiscal error',
    $base + [], 'MATCHED');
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

echo "{$checks} UC023 readonly fiscal consistency cases PASS\n";
