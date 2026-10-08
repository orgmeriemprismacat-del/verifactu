<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilderFactory;
use Prisma\Sif\Tests\Support\Assert;

final class HistoricalInvoicePayloadBuilderFactoryTest
{
    public function testFactoryBuildsStrictSingleIssuerBuilder(): void
    {
        $builder = HistoricalInvoicePayloadBuilderFactory::fromConfig([
            'historical_invoice_migration' => [
                'issuer_mode' => 'single',
                'issuer_nif' => 'G12345678',
            ],
        ]);

        Assert::throws(SifException::class, fn (): array => $builder->build(
            $this->input('B87654321')
        ), 409);

        $payload = $builder->build($this->input('G12345678'));
        Assert::same('G12345678', $payload['issuer']['nif']);
    }

    public function testFactoryRejectsUnsupportedOrMissingIssuerConfiguration(): void
    {
        Assert::throws(
            \RuntimeException::class,
            fn () => HistoricalInvoicePayloadBuilderFactory::fromConfig([
                'historical_invoice_migration' => [
                    'issuer_mode' => 'multi',
                    'issuer_nif' => 'G12345678',
                ],
            ])
        );

        Assert::throws(
            \RuntimeException::class,
            fn () => HistoricalInvoicePayloadBuilderFactory::fromConfig([
                'historical_invoice_migration' => [
                    'issuer_mode' => 'single',
                    'issuer_nif' => '',
                ],
            ])
        );
    }

    private function input(string $issuerNif): array
    {
        return [
            'num_visible' => 'A2024/000123',
            'issue_date' => '2024-03-15 10:00:00',
            'legacy_id' => 9123,
            'issuer' => [
                'nif' => $issuerNif,
                'name' => 'Emissor',
            ],
            'billing' => [
                'name' => 'Client Historic',
                'nif' => '12345678Z',
            ],
            'totals' => [
                'import_base' => '100.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '100.00',
            ],
            'lines' => [[
                'concept' => 'Factura historica',
                'quantity' => '1.00',
                'unit_price' => '100.00',
                'base' => '100.00',
                'import_base' => '100.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '100.00',
            ]],
        ];
    }
}
