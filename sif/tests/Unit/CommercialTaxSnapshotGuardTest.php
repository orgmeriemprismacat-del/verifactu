<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CommercialTaxSnapshotGuard;
use Prisma\Sif\Tests\Support\Assert;

final class CommercialTaxSnapshotGuardTest
{
    public function testBindsFrozenE1SnapshotAndHash(): void
    {
        $operation = $this->operation([
            'regime' => 'EXEMPT',
            'rate' => '0.00',
            'tax_amount' => '0.00',
            'exemption_reason' => 'E1',
        ]);

        $bound = (new CommercialTaxSnapshotGuard())->bind(
            $operation,
            $this->payload()
        );

        Assert::same('E1', $bound['commercial_tax_snapshot']['exemption_reason']);
        Assert::matchesRegularExpression(
            '/^[a-f0-9]{64}$/',
            $bound['commercial_tax_snapshot_sha256']
        );
    }

    public function testRejectsFrozenExemptSnapshotWithoutReason(): void
    {
        $operation = $this->operation([
            'regime' => 'EXEMPT',
            'rate' => '0.00',
            'tax_amount' => '0.00',
        ]);

        $exception = Assert::throws(
            SifException::class,
            fn () => (new CommercialTaxSnapshotGuard())->bind(
                $operation,
                $this->payload()
            ),
            409
        );

        Assert::same(
            'Frozen EXEMPT commercial tax snapshot requires an AEAT exemption reason',
            $exception->getMessage()
        );
    }

    public function testRejectsInvoiceExemptionDifferentFromFrozenSnapshot(): void
    {
        $payload = $this->payload();
        $payload['totals']['exemption_reason'] = 'E6';
        $payload['lines'][0]['exemption_reason'] = 'E6';

        $exception = Assert::throws(
            SifException::class,
            fn () => (new CommercialTaxSnapshotGuard())->bind(
                $this->operation([
                    'regime' => 'EXEMPT',
                    'rate' => '0.00',
                    'tax_amount' => '0.00',
                    'exemption_reason' => 'E1',
                ]),
                $payload
            ),
            409
        );

        Assert::same(
            'Invoice exemption reason differs from the frozen commercial tax snapshot',
            $exception->getMessage()
        );
    }

    public function testAcceptsLegacyTaxAmountAliasWithoutInventingClassification(): void
    {
        $bound = (new CommercialTaxSnapshotGuard())->bind(
            $this->operation([
                'regime' => 'EXEMPT',
                'tax' => '0.00',
                'exemption_reason' => 'E1',
            ]),
            $this->payload()
        );

        Assert::same('EXEMPT', $bound['commercial_tax_snapshot']['regime']);
        Assert::same('E1', $bound['commercial_tax_snapshot']['exemption_reason']);
    }

    private function operation(array $tax): array
    {
        return [
            'UUID_OPERATION' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'TAX_SNAPSHOT_JSON' => json_encode(
                $tax,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ),
        ];
    }

    private function payload(): array
    {
        return [
            'uuid_operation' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'totals' => [
                'taxable_base' => '120.00',
                'iva_regim' => 'EXEMPT',
                'exemption_reason' => 'E1',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '120.00',
            ],
            'lines' => [[
                'taxable_base' => '120.00',
                'iva_regim' => 'EXEMPT',
                'exemption_reason' => 'E1',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '120.00',
            ]],
        ];
    }
}
