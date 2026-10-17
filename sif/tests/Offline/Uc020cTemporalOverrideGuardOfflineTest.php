<?php
declare(strict_types=1);

// Pure unit proof of the exact production guard: no SQL, bank, SMTP or AEAT.
require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/src/Service/TemporalCourseDiscountOverrideGuard.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\TemporalCourseDiscountOverrideGuard;

$checked = 0;
$allow = static function (array $snapshot, ?array $override, string $label) use (&$checked): void {
    TemporalCourseDiscountOverrideGuard::assertAllowed($snapshot, $override);
    ++$checked;
};
$reject = static function (array $snapshot, ?array $override, string $label) use (&$checked): void {
    try {
        TemporalCourseDiscountOverrideGuard::assertAllowed($snapshot, $override);
    } catch (SifException $e) {
        if ($e->getCode() !== 409 || !str_contains($e->getMessage(), 'cannot be overridden')) {
            throw new LogicException("UC020c unexpected error for {$label}");
        }
        ++$checked;
        return;
    }
    throw new LogicException("UC020c allowed override: {$label}");
};
$offer = ['origin' => 'PROMOCIO_TEMPORAL', 'base' => '100.00', 'amount' => '20.00'];
$claim = ['origin' => 'CODI_PROMO', 'base' => '100.00', 'amount' => '0.00'];

foreach ([11, 15, 20, 99] as $type) {
    $frozen = ['inscription' => ['TIPUS_DESC' => $type], 'discount' => $offer];
    $allow($frozen, null, "type {$type} can use its original WEB snapshot");
    $reject($frozen, $claim, "type {$type} cannot replace with a code");
    $reject($frozen, $offer, "type {$type} cannot replace even with same content");
}
$reject(['inscription' => ['TIPUS_DESC' => 20]], [], 'missing discount is still protected');
$reject(['inscription' => ['TIPUS_DESC' => 0], 'discount' => $offer],
    $claim, 'frozen temporal origin cannot be masked by incorrect type');
$reject(['discount' => $offer], [], 'frozen origin works even without inscription block');
foreach ([0, 1, 2, 4, 10, 100] as $otherType) {
    $allow(['inscription' => ['TIPUS_DESC' => $otherType]], $claim,
        "other discount {$otherType} remains on the pre-existing explicit path");
}
$allow(['inscription' => ['TIPUS_DESC' => 0]], null, 'regular course without override');
echo "UC-020c manual/Redsys temporal override guard: {$checked} PASS (no DB)\n";
