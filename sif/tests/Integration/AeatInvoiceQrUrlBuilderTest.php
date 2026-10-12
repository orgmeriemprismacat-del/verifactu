<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Tests\Support\Assert;

final class AeatInvoiceQrUrlBuilderTest
{
    public function testBuildsOfficialVerifactuQrParametersWithRfc3986Encoding(): void
    {
        $builder = new AeatInvoiceQrUrlBuilder(
            'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR',
            '0.5.0'
        );

        $result = $builder->build(
            '89890001K',
            '12345678&G33',
            '2024-01-01',
            '241.40'
        );

        Assert::same(
            'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'
                . '?nif=89890001K'
                . '&numserie=12345678%26G33'
                . '&fecha=01-01-2024'
                . '&importe=241.4',
            $result['url']
        );
        Assert::same('M', $result['error_correction']);
        Assert::same(30, $result['size_mm_min']);
        Assert::same(40, $result['size_mm_max']);
        Assert::same('QR tributario:', $result['label']);
        Assert::same('VERI*FACTU', $result['verifactu_legend']);
        Assert::same('0.5.0', $result['spec_version']);
    }

    public function testEncodesUtf8InvoiceNumberAndRejectsControlsOrOversizedValues(): void
    {
        $builder = new AeatInvoiceQrUrlBuilder(
            'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'
        );

        $utf8 = $builder->build(
            '89890001K',
            'Factura número à',
            '2026-10-02',
            '120.00'
        );
        Assert::stringContainsString(
            'numserie=Factura%20n%C3%BAmero%20%C3%A0',
            $utf8['url']
        );

        Assert::throws(SifException::class, function () use ($builder): void {
            $builder->build(
                '89890001K',
                "Factura\ncontrol",
                '2026-10-02',
                '120.00'
            );
        }, 422);

        Assert::throws(SifException::class, function () use ($builder): void {
            $builder->build(
                '89890001K',
                str_repeat('A', 61),
                '2026-10-02',
                '120.00'
            );
        }, 422);
    }

    public function testPreservesExactPlainDecimalValuesWithoutFloatConversion(): void
    {
        $builder = new AeatInvoiceQrUrlBuilder(
            'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'
        );

        foreach ([
            '241.40' => '241.4',
            '0.01' => '0.01',
            '0.00' => '0',
            '-0.00' => '0',
            '-12.50' => '-12.5',
            '999999999999.99' => '999999999999.99',
            '000000000001.00' => '1',
        ] as $value => $expected) {
            $qr = $builder->build('89890001K', 'F-2026-1', '2026-10-12', $value);
            Assert::same($expected, $qr['parameters']['importe']);
        }

        Assert::same(
            '12',
            $builder->build('89890001K', 'F-2026-1', '2026-10-12', 12)['parameters']['importe']
        );
    }

    public function testRejectsInexactOrMalformedMonetaryInputs(): void
    {
        $builder = new AeatInvoiceQrUrlBuilder(
            'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'
        );

        foreach ([
            '1.001', '1.230', '0.000', '2.999',
            '1e2', '1E+2', '1e-2',
            '1,23', '.50', '1.', '+1.00',
            ' 1.00', '1.00 ', '', '-',
            '1000000000000', 'NaN', 'INF',
            1.25, 1.0, 1.0e20,
        ] as $value) {
            Assert::throws(SifException::class, static function () use ($builder, $value): void {
                $builder->build('89890001K', 'F-2026-1', '2026-10-12', $value);
            }, 422);
        }
    }

    public function testRejectsImpossibleOrNormalisedIssueDates(): void
    {
        $builder = new AeatInvoiceQrUrlBuilder(
            'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'
        );

        foreach ([
            '2026-02-30', '2025-02-29', '2026-04-31',
            '2026-00-12', '2026-13-12', '0000-01-01',
            '2026-10-12 24:00:00', '2026-10-12 23:60:00',
            '2026-10-12 23:59:60', '2026-10-12 12:00',
            '2026-10-12T12:00:00', ' 2026-10-12',
            '2026-10-12 ', '2026-10-12 extra', '',
        ] as $value) {
            Assert::throws(SifException::class, static function () use ($builder, $value): void {
                $builder->build('89890001K', 'F-2026-1', $value, '1.00');
            }, 422);
        }

        Assert::same(
            '29-02-2024',
            $builder->build('89890001K', 'F-2024-1', '2024-02-29', '1.00')['parameters']['fecha']
        );
        Assert::same(
            '12-10-2026',
            $builder->build('89890001K', 'F-2026-1', '2026-10-12 23:59:59', '1.00')['parameters']['fecha']
        );
        Assert::same(
            '12-10-2026',
            $builder->build(
                '89890001K',
                'F-2026-1',
                new \DateTimeImmutable('2026-10-12T11:00:00+02:00'),
                '1.00'
            )['parameters']['fecha']
        );
    }

    public function testRejectsUnsafeBaseUrl(): void
    {
        Assert::throws(\RuntimeException::class, static function (): void {
            new AeatInvoiceQrUrlBuilder('http://example.test/ValidarQR');
        });
    }
}
