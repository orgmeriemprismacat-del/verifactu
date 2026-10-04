<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\OfficialAeatInvoicePayloadPolicy;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class OfficialAeatInvoicePayloadPolicyTest
{
    public function testDerivedExemptPayloadPassesRealAeatXsdInPreproduction(): void
    {
        $db = TestDatabase::fresh();
        $previous = getenv('SIF_ENV');

        try {
            putenv('SIF_ENV=preproduction');

            $payload = Fixtures::invoicePayload([
                'idempotency_key' => 'TEST|OFFICIAL-AEAT|EXEMPT-E1',
                'source_channel' => 'INTRANET',
                'totals' => [
                    'import_base' => '75.00',
                    'discount' => '0.00',
                    'taxable_base' => '75.00',
                    'iva_regim' => 'EXEMPT',
                    'exemption_reason' => 'E1',
                    'iva_pct' => '0.00',
                    'iva_import' => '0.00',
                    'total' => '75.00',
                ],
                'lines' => [[
                    'concept' => 'Canvi de curs USOC',
                    'detail' => 'Alumne',
                    'quantity' => '1.00',
                    'unit_price' => '75.00',
                    'base' => '75.00',
                    'import_base' => '75.00',
                    'discount_amount' => '0.00',
                    'taxable_base' => '75.00',
                    'iva_regim' => 'EXEMPT',
                    'exemption_reason' => 'E1',
                    'iva_pct' => '0.00',
                    'iva_import' => '0.00',
                    'total' => '75.00',
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 777,
                ]],
            ]);

            $policy = new OfficialAeatInvoicePayloadPolicy(
                'G17881988',
                'Associacio PrisMa',
                true,
                [
                    'system_name' => 'SIF PrisMa',
                    'system_id' => 'PRISMA-SIF',
                    'system_version' => '1.0.0',
                    'installation_id' => 'PREPROD-TEST',
                ],
                true
            );
            $prepared = $policy->prepare($payload);

            Assert::same(
                'E1',
                $prepared['aeat_fields']['Desglose']['DetalleDesglose'][0]['OperacionExenta']
            );
            Assert::same(
                '75.00',
                $prepared['aeat_fields']['Desglose']['DetalleDesglose'][0]['BaseImponibleOimporteNoSujeto']
            );
            Assert::same(
                'G17881988',
                $prepared['aeat_header']['ObligadoEmision']['NIF']
            );

            $result = IssueInvoiceTest::serviceFor($db)->issueInvoice($prepared);

            Assert::same(true, $result['ok']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(
                1,
                (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn()
            );
            Assert::same(
                1,
                (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn()
            );
        } finally {
            if ($previous === false) {
                putenv('SIF_ENV');
            } else {
                putenv('SIF_ENV=' . $previous);
            }
        }
    }

    public function testDoesNotDeriveMissingOfficialFieldsUnlessExplicitlyEnabled(): void
    {
        $policy = new OfficialAeatInvoicePayloadPolicy(
            'G17881988',
            'Associacio PrisMa',
            true,
            [
                'system_name' => 'SIF PrisMa',
                'system_id' => 'PRISMA-SIF',
                'system_version' => '1.0.0',
                'installation_id' => 'PREPROD-TEST',
            ],
            false
        );

        Assert::throws(SifException::class, static function () use ($policy): void {
            $policy->prepare(Fixtures::invoicePayload());
        }, 422);
    }

    public function testRejectsNonExemptAutomaticDerivation(): void
    {
        $policy = new OfficialAeatInvoicePayloadPolicy(
            'G17881988',
            'Associacio PrisMa',
            true,
            [
                'system_name' => 'SIF PrisMa',
                'system_id' => 'PRISMA-SIF',
                'system_version' => '1.0.0',
                'installation_id' => 'PREPROD-TEST',
            ],
            true
        );

        Assert::throws(SifException::class, static function () use ($policy): void {
            $policy->prepare(Fixtures::invoicePayload());
        }, 422);
    }
}
