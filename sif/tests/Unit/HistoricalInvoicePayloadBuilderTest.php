<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilder;
use Prisma\Sif\Tests\Support\Assert;

final class HistoricalInvoicePayloadBuilderTest
{
    public function testBuildsHistoricalInvoicePayloadFromVisibleNumber(): void
    {
        $payload = (new HistoricalInvoicePayloadBuilder())->build($this->input([
            'num_visible' => 'A2024/000123',
            'legacy_id' => 9123,
            'factura_relacionada' => 700,
        ]));

        Assert::same('HISTORIC|FACT:A2024/000123', $payload['idempotency_key']);
        Assert::same('A', $payload['series']);
        Assert::same(2024, $payload['year']);
        Assert::same(123, $payload['num_seq']);
        Assert::same('A2024/000123', $payload['num_visible']);
        Assert::same('MIGRACIO', $payload['source_channel']);
        Assert::same('HISTORIC_WEB_FACTURES', $payload['source_type']);
        Assert::same('HISTORICAL', $payload['invoice_status']);
        Assert::same('NO_VERIFACTU', $payload['aeat_status']);
        Assert::same('UNKNOWN', $payload['payment_status']);
        Assert::same('HISTORIC_WEB_FACTURES', $payload['relations'][0]['source_type']);
        Assert::same(9123, $payload['relations'][0]['source_id']);
        Assert::same('HISTORIC_LINK', $payload['relations'][0]['relation_type']);
        Assert::same(700, $payload['relations'][0]['factura_relacionada']);
    }

    public function testPreservesExplicitIdempotencyAndDocumentMetadata(): void
    {
        $payload = (new HistoricalInvoicePayloadBuilder())->build($this->input([
            'num_visible' => 'R2023/000004',
            'issue_date' => '2023-03-15 10:00:00',
            'idempotency_key' => 'HISTORIC|LEGACY-ID:4',
            'type' => 'R1',
            'document' => [
                'type' => 'PDF',
                'path' => '/historic/factures/R2023-000004.pdf',
                'hash' => str_repeat('a', 64),
            ],
        ]));

        Assert::same('HISTORIC|LEGACY-ID:4', $payload['idempotency_key']);
        Assert::same('R', $payload['series']);
        Assert::same(2023, $payload['year']);
        Assert::same(4, $payload['num_seq']);
        Assert::same('PDF', $payload['document']['type']);
        Assert::same(str_repeat('a', 64), $payload['document']['hash']);
    }

    public function testRequiresExplicitRectifyingTypeAndRejectsSeriesTypeMismatch(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'num_visible' => 'R2024/000123',
            ]));
        }, 422);

        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'num_visible' => 'R2024/000123',
                'type' => 'F1',
            ]));
        }, 422);

        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'num_visible' => 'A2024/000123',
                'type' => 'R1',
            ]));
        }, 422);

        $payload = (new HistoricalInvoicePayloadBuilder())->build($this->input([
            'num_visible' => 'R2024/000123',
            'type' => 'R3',
        ]));
        Assert::same('R', $payload['series']);
        Assert::same('R3', $payload['type']);
    }

    public function testRejectsHeaderTotalsThatDoNotMatchLines(): void
    {
        $error = Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'totals' => [
                    'total' => '99.99',
                ],
            ]));
        }, 422);

        Assert::stringContainsString('does not match line totals', $error->getMessage());
    }

    public function testRejectsHistoricalInvoiceWithoutVisibleNumber(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'num_visible' => '',
            ]));
        }, 422);
    }

    public function testRequiresOriginalIssueDate(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'issue_date' => '',
            ]));
        }, 422);
    }

    public function testRejectsIssueDateYearThatDoesNotMatchInvoiceNumber(): void
    {
        $error = Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'num_visible' => 'A2024/000123',
                'issue_date' => '2023-12-31 23:59:59',
            ]));
        }, 422);

        Assert::stringContainsString('issue date year', $error->getMessage());
    }

    public function testRejectsPersistenceKeysThatExceedSchemaLimits(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'idempotency_key' => str_repeat('X', 101),
            ]));
        }, 422);

        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'created_by' => str_repeat('U', 81),
            ]));
        }, 422);

        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'num_visible' => 'A2024/' . str_repeat('9', 25),
            ]));
        }, 422);
    }

    public function testRejectsZeroOrFractionalHistoricalSequenceValues(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'num_visible' => 'A2024/0000',
            ]));
        }, 422);

        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'num_seq' => 123.9,
            ]));
        }, 422);

        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'legacy_id' => -10,
            ]));
        }, 422);
    }

    public function testRejectsUnsupportedPaymentStatusAndOversizedBillingIdentity(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'payment_status' => 'WHATEVER',
            ]));
        }, 422);

        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'billing' => [
                    'nif' => str_repeat('9', 21),
                ],
            ]));
        }, 422);
    }

    public function testHistoricalInvoiceCannotDeclarePaidOrRefundedWithoutMovement(): void
    {
        foreach (['PAID', 'PENDING', 'PARTIAL', 'OVERPAID',
            'PARTIALLY_REFUNDED', 'REFUNDED'] as $status) {
            $error = Assert::throws(SifException::class, function () use ($status): void {
                (new HistoricalInvoicePayloadBuilder())->build($this->input([
                    'payment_status' => $status,
                    'payment_date' => '2024-03-16 12:00:00',
                ]));
            }, 422);
            Assert::stringContainsString('payment reconciliation', $error->getMessage());
        }

        // A historical payment date is source metadata, not bank evidence.
        $payload = (new HistoricalInvoicePayloadBuilder())->build($this->input([
            'payment_status' => 'UNKNOWN',
            'payment_date' => '2024-03-16 12:00:00',
        ]));
        Assert::same('UNKNOWN', $payload['payment_status']);
        Assert::same('2024-03-16 12:00:00', $payload['payment_date']);
    }

    public function testRejectsVisibleNumberComponentMismatch(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'num_visible' => 'A2024/000123',
                'series' => 'R',
            ]));
        }, 422);
    }

    public function testForcesHistoricalStatusAndDefaultsVisibilityToPrivate(): void
    {
        $payload = (new HistoricalInvoicePayloadBuilder())->build($this->input([
            'invoice_status' => 'ISSUED',
        ]));

        Assert::same('HISTORICAL', $payload['invoice_status']);
        Assert::same(0, $payload['relations'][0]['visible_alumne']);
    }

    public function testValidatesBillingLineAndDateBeforePersistence(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'billing' => ['name' => ''],
            ]));
        }, 422);

        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'lines' => [[
                    'concept' => 'Factura historica',
                    'quantity' => 'not-a-number',
                    'unit_price' => '100.00',
                    'base' => '100.00',
                    'total' => '100.00',
                ]],
            ]));
        }, 422);

        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'issue_date' => '2024-99-99',
            ]));
        }, 422);
    }

    public function testNormalizesIssuerAndHistoricalFiscalFields(): void
    {
        $payload = (new HistoricalInvoicePayloadBuilder())->build($this->input([
            'emissor_nif' => 'B12345678',
            'emissor_nom' => 'Emissor Historic SL',
            'descripcio_operacio' => 'Formació històrica',
            'totals' => [
                'import_base' => '100.00',
                'discount' => '0.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'GENERAL',
                'iva_pct' => '21.00',
                'iva_import' => '21.00',
                'recarrec_equivalencia_pct' => '5.20',
                'recarrec_equivalencia_import' => '5.20',
                'total' => '126.20',
            ],
            'lines' => [[
                'concept' => 'Factura historica',
                'detail' => 'Servei migrat',
                'quantity' => '1.00',
                'unit_price' => '100.00',
                'base' => '100.00',
                'import_base' => '100.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'GENERAL',
                'iva_pct' => '21.00',
                'iva_import' => '21.00',
                'recarrec_equivalencia_pct' => '5.20',
                'recarrec_equivalencia_import' => '5.20',
                'total' => '126.20',
            ]],
        ]));

        Assert::same('B12345678', $payload['issuer']['nif']);
        Assert::same('Emissor Historic SL', $payload['issuer']['name']);
        Assert::same('Formació històrica', $payload['operation_description']);
        Assert::same('5.20', $payload['totals']['rec_equivalence_pct']);
        Assert::same('5.20', $payload['lines'][0]['rec_equivalence_import']);
        Assert::same(0, $payload['totals']['inversion_subjecte_passiu']);
    }

    public function testCanonicalizesExplicitHistoricalOriginRelationWithoutChangingOtherSources(): void
    {
        $payload = (new HistoricalInvoicePayloadBuilder())->build($this->input([
            'legacy_id' => 9123,
            'relations' => [
                [
                    'source_type' => ' historic_web_factures ',
                    'source_id' => 9123,
                    'relation_type' => ' historic_link ',
                ],
                [
                    'source_type' => 'inscripcio',
                    'source_id' => 811,
                    'relation_type' => 'origin',
                ],
            ],
        ]));

        Assert::same('HISTORIC_WEB_FACTURES', $payload['relations'][0]['source_type']);
        Assert::same('HISTORIC_LINK', $payload['relations'][0]['relation_type']);
        Assert::same('inscripcio', $payload['relations'][1]['source_type']);
        Assert::same('origin', $payload['relations'][1]['relation_type']);
    }

    public function testEquivalentHistoricalLineAndRelationOriginTokensBuildIdenticalMaterial(): void
    {
        $builder = new HistoricalInvoicePayloadBuilder();
        $canonical = $builder->build($this->input([
            'legacy_id' => 9123,
            'lines' => [['source_type' => 'HISTORIC_WEB_FACTURES']],
            'relations' => [[
                'source_type' => 'HISTORIC_WEB_FACTURES',
                'source_id' => 9123,
                'relation_type' => 'HISTORIC_LINK',
            ]],
        ]));
        $variant = $builder->build($this->input([
            'legacy_id' => 9123,
            'lines' => [['source_type' => ' historic_web_factures ']],
            'relations' => [[
                'source_type' => ' historic_web_factures ',
                'source_id' => 9123,
                'relation_type' => ' historic_link ',
            ]],
        ]));
        Assert::same($canonical['lines'], $variant['lines']);
        Assert::same($canonical['relations'], $variant['relations']);
        Assert::same('HISTORIC_WEB_FACTURES', $variant['lines'][0]['source_type']);

        $other = $builder->build($this->input([
            'lines' => [['source_type' => 'inscripcio']],
        ]));
        Assert::same('inscripcio', $other['lines'][0]['source_type']);
    }

    public function testRejectsInvalidExplicitRelation(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'relations' => [['source_type' => '', 'visible_alumne' => 2]],
            ]));
        }, 422);
    }

    public function testValidatesHistoricalExemptionReason(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'totals' => [
                    'iva_regim' => 'GENERAL',
                    'exemption_reason' => 'E1',
                ],
            ]));
        }, 422);

        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'totals' => [
                    'iva_regim' => 'EXEMPT',
                    'exemption_reason' => 'INVALID',
                ],
            ]));
        }, 422);
    }

    public function testElectronicInvoiceDoesNotImplicitlyMeanBeforePayment(): void
    {
        $builder = new HistoricalInvoicePayloadBuilder();

        $missing = Assert::throws(SifException::class, function () use ($builder): void {
            $builder->build($this->input(['E_FACT' => 1]));
        }, 422);
        Assert::stringContainsString('explicit emesa_abans_cobrament', $missing->getMessage());

        $electronicOnly = $builder->build($this->input([
            'E_FACT' => 1,
            'emesa_abans_cobrament' => 0,
        ]));
        Assert::same(1, $electronicOnly['legacy_e_fact']);
        Assert::same(0, $electronicOnly['emesa_abans_cobrament']);

        $beforePaymentOnly = $builder->build($this->input([
            'E_FACT' => 0,
            'emesa_abans_cobrament' => 1,
        ]));
        Assert::same(0, $beforePaymentOnly['legacy_e_fact']);
        Assert::same(1, $beforePaymentOnly['emesa_abans_cobrament']);
    }

    public function testRejectsAmbiguousOrInvalidHistoricalBeforePaymentFlag(): void
    {
        $builder = new HistoricalInvoicePayloadBuilder();
        foreach ([null, '', 'maybe', 2] as $value) {
            $error = Assert::throws(SifException::class, function () use ($builder, $value): void {
                $builder->build($this->input([
                    'E_FACT' => 1,
                    'emesa_abans_cobrament' => $value,
                ]));
            }, 422);
            Assert::stringContainsString('before-payment', strtolower($error->getMessage()));
        }
    }

    public function testRejectsThirdDecimalHistoricalLineAmountsBeforeSilentRounding(): void
    {
        foreach (['10.001', '10.004'] as $overprecise) {
            foreach (['base', 'import_base', 'taxable_base', 'total', 'unit_price', 'quantity'] as $field) {
                $input = $this->input();
                $input['totals']['import_base'] = '10.00';
                $input['totals']['taxable_base'] = '10.00';
                $input['totals']['total'] = '10.00';
                foreach (['base', 'import_base', 'taxable_base', 'total', 'unit_price'] as $moneyField) {
                    $input['lines'][0][$moneyField] = '10.00';
                }
                $input['lines'][0]['quantity'] = '1.00';
                $input['lines'][0][$field] = $overprecise;
                Assert::throws(SifException::class, function () use ($input): void {
                    (new HistoricalInvoicePayloadBuilder())->build($input);
                }, 422);
            }
        }
    }

    public function testRejectsFractionalOverflowAndNonDecimalNotationAtFiscalBoundary(): void
    {
        foreach (['0.001', '10.000', '1e1', '10000000000.00'] as $invalid) {
            $input = $this->input();
            $input['totals']['total'] = $invalid;
            Assert::throws(SifException::class, function () use ($input): void {
                (new HistoricalInvoicePayloadBuilder())->build($input);
            }, 422);
        }
        foreach (['iva_pct', 'rec_equivalence_pct'] as $field) {
            foreach (['1.001', '1000.00'] as $invalid) {
                $input = $this->input();
                $input['totals'][$field] = $invalid;
                Assert::throws(SifException::class, function () use ($input): void {
                    (new HistoricalInvoicePayloadBuilder())->build($input);
                }, 422);
            }
        }
        $input = $this->input();
        $input['lines'][0]['discount_pct'] = '10.001';
        Assert::throws(SifException::class, function () use ($input): void {
            (new HistoricalInvoicePayloadBuilder())->build($input);
        }, 422);
    }

    public function testValidHistoricalDecimalAliasesPreserveMaterialAmounts(): void
    {
        $input = $this->input();
        $input['totals']['total'] = '100.0';
        $input['lines'][0]['total'] = '100';
        $input['lines'][0]['quantity'] = '1';
        $input['totals']['iva_pct'] = '0';
        $result = (new HistoricalInvoicePayloadBuilder())->build($input);
        Assert::same('100.0', $result['totals']['total']);
        Assert::same('100', $result['lines'][0]['total']);
    }

    private function input(array $overrides = []): array
    {
        return array_replace_recursive([
            'num_visible' => 'A2024/000123',
            'issue_date' => '2024-03-15 10:00:00',
            'payment_status' => 'UNKNOWN',
            'billing' => [
                'name' => 'Client Historic',
                'nif' => '12345678Z',
                'address' => 'Carrer Historic 1',
                'cp' => '08001',
                'city' => 'Barcelona',
                'province' => 'Barcelona',
                'country' => 'ES',
                'email' => 'historic@example.test',
            ],
            'totals' => [
                'import_base' => '100.00',
                'discount' => '0.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '100.00',
            ],
            'lines' => [[
                'concept' => 'Factura historica',
                'detail' => 'Servei migrat',
                'quantity' => '1.00',
                'unit_price' => '100.00',
                'base' => '100.00',
                'import_base' => '100.00',
                'discount_amount' => '0.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '100.00',
                'source_type' => 'HISTORIC_WEB_FACTURES',
                'source_id' => 9123,
            ]],
        ], $overrides);
    }
}
