<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocFinancingTermsStateHasher;

$hasher = new UsocFinancingTermsStateHasher();
$passes = 0;
$baseline = [
    'ID' => '42', 'IDPAG' => '201', 'ANY' => '2026',
    'MES' => '10', 'CURS' => 'EX', 'TIPUS_DESC' => '4',
    'VALID_DESC' => '1', 'A_PAGAR' => '10.00',
];
$equal = static function (mixed $expected, mixed $actual, string $label) use (&$passes): void {
    if ($expected !== $actual) {
        throw new RuntimeException("{$label}: expected " . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
    ++$passes;
};
$reject = static function (array $record, string $label) use ($hasher, &$passes): void {
    try {
        $hasher->hash($record);
    } catch (SifException $exception) {
        if ($exception->getCode() !== 422) {
            throw new RuntimeException("{$label}: unexpected error code " . $exception->getCode());
        }
        ++$passes;
        return;
    }
    throw new RuntimeException("{$label}: invalid identity was hashed");
};
$replace = static fn (string $field, mixed $value): array => array_replace($baseline, [$field => $value]);

// Stable canonical JSON and hash for historic valid ID/amount snapshots.
$canonical = [
    'ID' => 42, 'IDPAG' => 201, 'ANY' => 2026,
    'MES' => '10', 'CURS' => 'EX', 'TIPUS_DESC' => 4,
    'VALID_DESC' => 1, 'A_PAGAR' => '10.00',
];
$equal(hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)),
    $hasher->hash($baseline), 'historic canonical hash unchanged');
$equal($hasher->hash($baseline), $hasher->hash(array_replace($baseline, [
    'ID' => 42, 'IDPAG' => '000201', 'ANY' => 2026,
    'TIPUS_DESC' => 4, 'VALID_DESC' => 1,
])), 'same SQL integer represented as int/zero-padded string');
$equal($hasher->hash($baseline), $hasher->hash($replace('A_PAGAR', '010.0')),
    'equivalent exact monetary snapshot');

foreach (['ID', 'IDPAG', 'ANY', 'TIPUS_DESC', 'VALID_DESC'] as $field) {
    $max = $replace($field, (string) PHP_INT_MAX);
    $overflow = $replace($field, '99999999999999999999999999999999');
    $equal(false, $hasher->hash($max) === $hasher->hash($baseline), "{$field} maximum differs from baseline");
    $reject($overflow, "{$field} overflow cannot collide with PHP_INT_MAX");
    $reject($replace($field, '1e2'), "{$field} exponent rejected");
    $reject($replace($field, '12.0'), "{$field} decimal rejected");
    $reject($replace($field, '-1'), "{$field} negative rejected");
    $reject($replace($field, 1.0), "{$field} float rejected");
}
foreach (['ID', 'IDPAG', 'ANY'] as $field) {
    $reject($replace($field, 0), "{$field} zero rejected");
}
$equal(false, $hasher->hash($replace('TIPUS_DESC', 0)) === $hasher->hash($baseline),
    'zero legacy discount classification is an admissible distinct state');
$equal(false, $hasher->hash($replace('VALID_DESC', 0)) === $hasher->hash($baseline),
    'zero pending-validation state is admissible and distinct');
$equal(false, $hasher->hash($replace('ID', 41)) === $hasher->hash($baseline), 'different enrollment');
$equal(false, $hasher->hash($replace('IDPAG', 202)) === $hasher->hash($baseline), 'different payment ID');
$equal($hasher->hash($replace('A_PAGAR', '00012.30')),
    $hasher->hash($replace('A_PAGAR', '12.3')), 'canonical decimal amounts');
$equal($hasher->hash($replace('A_PAGAR', '0.00')),
    $hasher->hash($replace('A_PAGAR', '-0.00')), 'negative zero normalized');
$equal(false, $hasher->hash($replace('A_PAGAR', '9999999999.98'))
    === $hasher->hash($replace('A_PAGAR', '9999999999.99')), 'distinct cents are distinct hashes');
foreach (['0.001', '1e3', '10000000000.00', 'nan', '2,20', ''] as $bad) {
    $reject($replace('A_PAGAR', $bad), 'invalid decimal ' . $bad);
}
$missing = $baseline;
unset($missing['IDPAG']);
$reject($missing, 'missing IDPAG');

echo "UC019 financing terms exact identity: {$passes} PASS / 0 FAIL\n";
