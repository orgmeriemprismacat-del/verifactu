<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3)
    . '/codi-drive/intranet-actual/SifRectificationInput.php';

final class SifRectificationInputTest
{
    public function testNormalizesExactDecimalWithoutFloatRounding(): void
    {
        $correction = \SifRectificationInput::normalizeCorrection([
            'amount' => '-40.5',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
        ]);

        Assert::same('-40.50', $correction['amount']);
    }

    public function testRejectsAmountWithMoreThanTwoDecimals(): void
    {
        Assert::throws(
            \RuntimeException::class,
            static fn () => \SifRectificationInput::normalizeCorrection([
                'amount' => '-40.005',
                'reason' => 'DEVOLUCIO_PARCIAL',
                'mode' => 'DIFERENCIES',
            ]),
            422
        );
    }

    public function testRejectsFiscalValueWithMoreThanTwoDecimals(): void
    {
        Assert::throws(
            \RuntimeException::class,
            static fn () => \SifRectificationInput::normalizeCorrection([
                'amount' => '-60.50',
                'reason' => 'AJUST_IMPORT',
                'mode' => 'DIFERENCIES',
                'fiscal' => [
                    'import_base' => '-50.001',
                    'taxable_base' => '-50.00',
                    'iva_regim' => 'GENERAL',
                    'iva_pct' => '21.00',
                    'iva_import' => '-10.50',
                    'total' => '-60.50',
                ],
            ]),
            422
        );
    }
}
