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

    public function testNormalizesCorrectedBillingOnlyForSubstitution(): void
    {
        $correction = \SifRectificationInput::normalizeCorrection([
            'amount' => '-40.00',
            'reason' => 'CANVI_RECEPTOR',
            'mode' => 'SUBSTITUCIO',
            'billing' => [
                'nom_rao' => 'Empresa Corregida, SL',
                'nif_cif' => 'B12345678',
                'adreca' => 'Carrer Exemple 10',
                'postal_code' => '08001',
                'poblacio' => 'Barcelona',
                'provincia' => 'Barcelona',
                'pais' => 'es',
                'correu' => 'facturacio@example.test',
            ],
        ]);

        Assert::same('Empresa Corregida, SL', $correction['billing']['name']);
        Assert::same('B12345678', $correction['billing']['nif']);
        Assert::same('Carrer Exemple 10', $correction['billing']['address']);
        Assert::same('08001', $correction['billing']['cp']);
        Assert::same('Barcelona', $correction['billing']['city']);
        Assert::same('Barcelona', $correction['billing']['province']);
        Assert::same('ES', $correction['billing']['country']);
        Assert::same('facturacio@example.test', $correction['billing']['email']);
    }

    public function testRejectsInvalidCorrectedBillingNifBeforeProxy(): void
    {
        Assert::throws(
            \RuntimeException::class,
            static fn () => \SifRectificationInput::normalizeCorrection([
                'amount' => '-40.00',
                'reason' => 'CANVI_RECEPTOR',
                'mode' => 'SUBSTITUCIO',
                'billing' => [
                    'name' => 'Empresa Corregida, SL',
                    'nif' => 'INVALID-NIF',
                ],
            ]),
            422
        );
    }

    public function testRejectsCorrectedBillingNameBeyondAeatLimit(): void
    {
        Assert::throws(
            \RuntimeException::class,
            static fn () => \SifRectificationInput::normalizeCorrection([
                'amount' => '-40.00',
                'reason' => 'CANVI_RECEPTOR',
                'mode' => 'SUBSTITUCIO',
                'billing' => [
                    'name' => str_repeat('A', 121),
                    'nif' => 'B12345678',
                ],
            ]),
            422
        );
    }

    public function testRejectsCorrectedBillingInDifferencesMode(): void
    {
        Assert::throws(
            \RuntimeException::class,
            static fn () => \SifRectificationInput::normalizeCorrection([
                'amount' => '-40.00',
                'reason' => 'CANVI_RECEPTOR',
                'mode' => 'DIFERENCIES',
                'billing' => [
                    'name' => 'Empresa Corregida, SL',
                    'nif' => 'B12345678',
                ],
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
