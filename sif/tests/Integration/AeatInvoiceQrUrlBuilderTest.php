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

    public function testRejectsUnsafeBaseUrl(): void
    {
        Assert::throws(\RuntimeException::class, static function (): void {
            new AeatInvoiceQrUrlBuilder('http://example.test/ValidarQR');
        });
    }

    public function testPreservesExactDecimalsAndCanonicalZero(): void
    {
        $builder = new AeatInvoiceQrUrlBuilder('https://example.test/ValidarQR');
        foreach ([
            ['999999999999.99', '999999999999.99'],
            ['-999999999999.99', '-999999999999.99'],
            ['000001.20', '1.2'], ['-0.00', '0'], ['0.01', '0.01'],
            ['100', '100'], [100, '100'], ['-12.30', '-12.3'],
        ] as [$input, $expected]) {
            Assert::same($expected, $builder->build('89890001K', 'F1', '2024-02-29', $input)['parameters']['importe']);
        }
    }

    public function testRejectsSubcentsScientificNotationAndInexactTypes(): void
    {
        $builder = new AeatInvoiceQrUrlBuilder('https://example.test/ValidarQR');
        foreach (['1.001', '-0.001', '1.000', '1e2', '1E-2', '1,20', 'NaN', 'INF', '', '1.', '.25', '+1', "1\n2", '1000000000000', 1.25, INF, NAN] as $input) {
            Assert::throws(SifException::class, static function () use ($builder, $input): void {
                $builder->build('89890001K', 'F1', '2024-02-29', $input);
            }, 422);
        }
    }

    public function testAcceptsStrictCalendarDatesAndDateTimeObjects(): void
    {
        $builder = new AeatInvoiceQrUrlBuilder('https://example.test/ValidarQR');
        foreach (['2024-02-29', '2024-02-29 23:59:59', new \DateTimeImmutable('2024-02-29')] as $input) {
            Assert::same('29-02-2024', $builder->build('89890001K', 'F1', $input, '1')['parameters']['fecha']);
        }
    }

    public function testRejectsImpossibleDatesAndTimesInsteadOfNormalizing(): void
    {
        $builder = new AeatInvoiceQrUrlBuilder('https://example.test/ValidarQR');
        foreach (['2023-02-29', '1900-02-29', '2024-02-30', '2024-04-31', '2024-13-01', '2024-00-01', '2024-01-00', '0000-01-01', '2024-2-01', '2024-01-01 24:00:00', '2024-01-01 12:60:00', '2024-01-01 12:00:60', '2024-01-01junk', 'tomorrow', '', "2024-01-01\0"] as $input) {
            Assert::throws(SifException::class, static function () use ($builder, $input): void {
                $builder->build('89890001K', 'F1', $input, '1');
            }, 422);
        }
    }
}
