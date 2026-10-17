<?php
declare(strict_types=1);

// Exact-cents validation for UC-020c manual receipts. No DB or invoices.
require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/src/Service/TemporalCourseManualAmountGuard.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\TemporalCourseManualAmountGuard;

$checked = 0;
$allow = static function (array $snapshot, array $input, string $normalized, string $label) use (&$checked): void {
    TemporalCourseManualAmountGuard::assertExact($snapshot, $input, $normalized);
    ++$checked;
};
$reject = static function (array $snapshot, array $input, string $normalized, string $label) use (&$checked): void {
    try {
        TemporalCourseManualAmountGuard::assertExact($snapshot, $input, $normalized);
    } catch (SifException $e) {
        if ($e->getCode() !== 409
            || !str_contains($e->getMessage(), 'requires exact cents')) {
            throw new LogicException("Unexpected UC020c manual amount failure: {$label}");
        }
        ++$checked;
        return;
    }
    throw new LogicException("UC020c permitted rounded amount: {$label}");
};
$frozen = ['inscription' => ['TIPUS_DESC' => 20],
    'discount' => ['origin' => 'PROMOCIO_TEMPORAL', 'base' => '100.00', 'amount' => '20.00']];
foreach (['80', '80.0', '80.00', 80] as $value) {
    $allow($frozen, ['amount' => $value], '80.00', 'exact amount equivalent');
}
$allow($frozen, ['import' => '80.25'], '80.25', 'exact fraction');
$allow($frozen, ['pagament' => '0.01'], '0.01', 'single cent');
foreach (['80.001', '80.000', '8e1', '080.00', '-80.00',
    '0', '00.00', '80.00xyz', '80,00', 80.0, 80.001, 80.00000000000001, true] as $bad) {
    $reject($frozen, ['amount' => $bad], '80.00', 'noncanonical payment');
}
$reject($frozen, ['amount' => '79.99'], '80.00', 'mismatch between original and normalized');
$reject($frozen, ['amount' => '80.01'], '80.00', 'amount changed by normalizer');
$reject($frozen, [], '80.00', 'missing source field');
$reject($frozen, ['amount' => '80.00'], '80.001', 'invalid normalized money');
$reject(['inscription' => ['TIPUS_DESC' => 15]],
    ['amount' => '80.001'], '80.00', 'type 15 cannot silently round');
$reject(['inscription' => ['TIPUS_DESC' => 0],
    'discount' => ['origin' => 'PROMOCIO_TEMPORAL']],
    ['amount' => '80.001'], '80.00', 'origin protects even when type is wrong');
$allow(['inscription' => ['TIPUS_DESC' => 4]],
    ['amount' => '80.001'], '80.00', 'non-temporal historical amount path unchanged');
echo "UC-020c strict manual temporal amount: {$checked} PASS (no DB)\n";
