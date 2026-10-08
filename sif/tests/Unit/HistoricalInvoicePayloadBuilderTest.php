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
        Assert::same('PAID', $payload['payment_status']);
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
            'factura_relacionada' => 700,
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

    public function testRejectsInvalidHistoricalDocumentStatus(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'document' => [
                    'type' => 'PDF',
                    'path' => '/historic/factures/A2024-000123.pdf',
                    'hash' => str_repeat('a', 64),
                    'status' => 'BROKEN',
                ],
            ]));
        }, 422);
    }

    public function testSingleIssuerModeRequiresAndMatchesConfiguredIssuer(): void
    {
        $builder = new HistoricalInvoicePayloadBuilder('G12345678', true);

        Assert::throws(SifException::class, function () use ($builder): void {
            $builder->build($this->input());
        }, 422);

        $error = Assert::throws(SifException::class, function () use ($builder): void {
            $builder->build($this->input([
                'issuer' => [
                    'nif' => 'B87654321',
                    'name' => 'Altre emissor',
                ],
            ]));
        }, 409);
        Assert::stringContainsString('single issuer', $error->getMessage());

        $payload = $builder->build($this->input([
            'issuer' => [
                'nif' => 'G12345678',
                'name' => 'Associacio Prisma',
            ],
        ]));
        Assert::same('G12345678', $payload['issuer']['nif']);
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
            'factura_relacionada' => 700,
        ]));
        Assert::same('R', $payload['series']);
        Assert::same('R3', $payload['type']);
    }

    public function testRejectsAmountsThatCannotBePersistedExactlyAtSchemaScale(): void
    {
        Assert::throws(
            SifException::class,
            fn (): array => (new HistoricalInvoicePayloadBuilder())->build(
                $this->input([
                    'lines' => [[
                        'concept' => 'Factura historica',
                        'quantity' => '1.001',
                        'unit_price' => '100.00',
                        'base' => '100.00',
                        'total' => '100.00',
                    ]],
                ])
            ),
            422
        );

        Assert::throws(
            SifException::class,
            fn (): array => (new HistoricalInvoicePayloadBuilder())->build(
                $this->input([
                    'totals' => [
                        'import_base' => '10000000000.00',
                    ],
                ])
            ),
            422
        );

        Assert::throws(
            SifException::class,
            fn (): array => (new HistoricalInvoicePayloadBuilder())->build(
                $this->input([
                    'totals' => [
                        'iva_pct' => '1000.00',
                    ],
                ])
            ),
            422
        );
    }

    public function testRejectsInternallyInconsistentHistoricalLineArithmetic(): void
    {
        $cases = [
            [
                'lines' => [[
                    'concept' => 'Factura historica',
                    'quantity' => '2.00',
                    'unit_price' => '50.00',
                    'base' => '99.99',
                    'import_base' => '99.99',
                    'taxable_base' => '99.99',
                    'total' => '99.99',
                ]],
                'totals' => [
                    'import_base' => '99.99',
                    'taxable_base' => '99.99',
                    'total' => '99.99',
                ],
            ],
            [
                'lines' => [[
                    'concept' => 'Factura historica',
                    'quantity' => '1.00',
                    'unit_price' => '100.00',
                    'base' => '100.00',
                    'import_base' => '100.00',
                    'discount_amount' => '10.00',
                    'taxable_base' => '95.00',
                    'total' => '95.00',
                ]],
                'totals' => [
                    'import_base' => '100.00',
                    'discount' => '10.00',
                    'taxable_base' => '95.00',
                    'total' => '95.00',
                ],
            ],
            [
                'lines' => [[
                    'concept' => 'Factura historica',
                    'quantity' => '1.00',
                    'unit_price' => '100.00',
                    'base' => '100.00',
                    'import_base' => '100.00',
                    'taxable_base' => '100.00',
                    'iva_regim' => 'GENERAL',
                    'iva_pct' => '21.00',
                    'iva_import' => '21.00',
                    'total' => '120.00',
                ]],
                'totals' => [
                    'import_base' => '100.00',
                    'taxable_base' => '100.00',
                    'iva_regim' => 'GENERAL',
                    'iva_pct' => '21.00',
                    'iva_import' => '21.00',
                    'total' => '120.00',
                ],
            ],
        ];

        foreach ($cases as $overrides) {
            Assert::throws(
                SifException::class,
                fn (): array => (new HistoricalInvoicePayloadBuilder())
                    ->build($this->input($overrides)),
                422
            );
        }
    }

    public function testNormalizesHistoricalDecimalsBeforePersistence(): void
    {
        $payload = (new HistoricalInvoicePayloadBuilder())->build(
            $this->input([
                'totals' => [
                    'import_base' => 100,
                    'discount' => 0,
                    'taxable_base' => 100,
                    'iva_pct' => 0,
                    'iva_import' => 0,
                    'total' => 100,
                ],
                'lines' => [[
                    'concept' => 'Factura historica',
                    'quantity' => 1,
                    'unit_price' => 100,
                    'base' => 100,
                    'import_base' => 100,
                    'discount_amount' => 0,
                    'taxable_base' => 100,
                    'iva_pct' => 0,
                    'iva_import' => 0,
                    'total' => 100,
                ]],
            ])
        );

        Assert::same('100.00', $payload['totals']['import_base']);
        Assert::same('0.00', $payload['totals']['iva_import']);
        Assert::same('1.00', $payload['lines'][0]['quantity']);
        Assert::same('100.00', $payload['lines'][0]['unit_price']);
        Assert::same('100.00', $payload['lines'][0]['taxable_base']);
    }

    public function testRectifyingHistoricalInvoiceRequiresAndReconcilesLegacyLineage(): void
    {
        $error = Assert::throws(
            SifException::class,
            fn (): array => (new HistoricalInvoicePayloadBuilder())->build(
                $this->input([
                    'num_visible' => 'R2024/000123',
                    'type' => 'R1',
                ])
            ),
            422
        );
        Assert::stringContainsString('related invoice lineage', $error->getMessage());

        Assert::throws(
            SifException::class,
            fn (): array => (new HistoricalInvoicePayloadBuilder())->build(
                $this->input([
                    'num_visible' => 'R2024/000123',
                    'type' => 'R1',
                    'factura_relacionada' => 700,
                    'relations' => [[
                        'source_type' => 'HISTORIC_WEB_FACTURES',
                        'source_id' => 9123,
                        'relation_type' => 'HISTORIC_LINK',
                        'factura_relacionada' => 701,
                    ]],
                ])
            ),
            422
        );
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

    public function testRejectsContradictoryCriticalAliases(): void
    {
        foreach ([
            ['num_factura' => 'A2024/000124'],
            ['data_emissio' => '2024-03-16 10:00:00'],
            ['estat_cobrament' => 'PENDING'],
            ['E_FACT' => 1, 'legacy_e_fact' => 0],
        ] as $overrides) {
            Assert::throws(
                SifException::class,
                fn (): array => (new HistoricalInvoicePayloadBuilder())
                    ->build($this->input($overrides)),
                422
            );
        }

        Assert::throws(
            SifException::class,
            fn (): array => (new HistoricalInvoicePayloadBuilder())
                ->build($this->input([
                    'issuer' => [
                        'nif' => 'G12345678',
                        'name' => 'Associacio Prisma',
                    ],
                    'emissor_nif' => 'B87654321',
                ])),
            422
        );
    }

    public function testCanonicalizesEquivalentVisibleNumberAliases(): void
    {
        $payload = (new HistoricalInvoicePayloadBuilder())->build($this->input([
            'num_visible' => 'a2024/000123',
            'num_factura' => 'A2024/000123',
        ]));

        Assert::same('A2024/000123', $payload['num_visible']);
        Assert::same('A', $payload['series']);
        Assert::same(123, $payload['num_seq']);
        Assert::same('HISTORIC|FACT:A2024/000123', $payload['idempotency_key']);
    }

    public function testRequiresExactlyOneConcreteLegacyInvoiceOrigin(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'legacy_id' => '',
            ]));
        }, 422);

        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'relations' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 8123,
                    'relation_type' => 'ORIGIN',
                ]],
            ]));
        }, 422);

        Assert::throws(SifException::class, function (): void {
            (new HistoricalInvoicePayloadBuilder())->build($this->input([
                'relations' => [
                    [
                        'source_type' => 'HISTORIC_WEB_FACTURES',
                        'source_id' => 9123,
                        'relation_type' => 'HISTORIC_LINK',
                    ],
                    [
                        'source_type' => 'HISTORIC_WEB_FACTURES',
                        'source_id' => 9124,
                        'relation_type' => 'HISTORIC_LINK',
                    ],
                ],
            ]));
        }, 422);
    }

    public function testRejectsLegacyIdThatContradictsExplicitLegacyRelation(): void
    {
        $error = Assert::throws(
            SifException::class,
            fn (): array => (new HistoricalInvoicePayloadBuilder())->build(
                $this->input([
                    'legacy_id' => 9123,
                    'relations' => [[
                        'source_type' => 'HISTORIC_WEB_FACTURES',
                        'source_id' => 9124,
                        'relation_type' => 'HISTORIC_LINK',
                    ]],
                ])
            ),
            422
        );

        Assert::stringContainsString('legacy source aliases', $error->getMessage());
    }

    public function testCanonicalizesRelationTypesAndDsOrder(): void
    {
        $payload = (new HistoricalInvoicePayloadBuilder())->build(
            $this->input([
                'relations' => [[
                    'source_type' => ' historic_web_factures ',
                    'source_id' => 9123,
                    'relation_type' => ' historic_link ',
                    'ds_order' => ' ORDER-UC011-123 ',
                ]],
            ])
        );

        Assert::same('HISTORIC_WEB_FACTURES', $payload['relations'][0]['source_type']);
        Assert::same('HISTORIC_LINK', $payload['relations'][0]['relation_type']);
        Assert::same('ORDER-UC011-123', $payload['relations'][0]['ds_order']);
    }

    public function testRejectsRelationDsOrderBeyondSchemaLimit(): void
    {
        Assert::throws(
            SifException::class,
            fn (): array => (new HistoricalInvoicePayloadBuilder())->build(
                $this->input([
                    'relations' => [[
                        'source_type' => 'HISTORIC_WEB_FACTURES',
                        'source_id' => 9123,
                        'relation_type' => 'HISTORIC_LINK',
                        'ds_order' => str_repeat('D', 41),
                    ]],
                ])
            ),
            422
        );
    }

    public function testPersistsCanonicalValidatedBillingAndLineValues(): void
    {
        $payload = (new HistoricalInvoicePayloadBuilder())->build(
            $this->input([
                'billing' => [
                    'name' => '  Client Historic  ',
                    'nif' => '  12345678z  ',
                    'address' => '  Carrer Historic 1  ',
                    'city' => '  Barcelona  ',
                ],
                'lines' => [[
                    'concept' => '  Factura historica  ',
                    'quantity' => '1.00',
                    'unit_price' => '100.00',
                    'base' => '100.00',
                    'total' => '100.00',
                    'source_type' => ' historic_web_factures ',
                    'source_id' => '9123',
                    'discount_origin' => ' promo ',
                    'discount_mode' => ' fixed ',
                    'discount_code' => ' CODE-1 ',
                ]],
            ])
        );

        Assert::same('Client Historic', $payload['billing']['name']);
        Assert::same('12345678Z', $payload['billing']['nif']);
        Assert::same('Carrer Historic 1', $payload['billing']['address']);
        Assert::same('Barcelona', $payload['billing']['city']);
        Assert::same('Factura historica', $payload['lines'][0]['concept']);
        Assert::same('HISTORIC_WEB_FACTURES', $payload['lines'][0]['source_type']);
        Assert::same(9123, $payload['lines'][0]['source_id']);
        Assert::same('promo', $payload['lines'][0]['discount_origin']);
        Assert::same('fixed', $payload['lines'][0]['discount_mode']);
        Assert::same('CODE-1', $payload['lines'][0]['discount_code']);
    }

    public function testRejectsFractionalRelationVisibilityInsteadOfTruncatingIt(): void
    {
        Assert::throws(
            SifException::class,
            fn (): array => (new HistoricalInvoicePayloadBuilder())->build(
                $this->input([
                    'relations' => [[
                        'source_type' => 'HISTORIC_WEB_FACTURES',
                        'source_id' => 9123,
                        'relation_type' => 'HISTORIC_LINK',
                        'visible_alumne' => 1.5,
                    ]],
                ])
            ),
            422
        );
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

    private function input(array $overrides = []): array
    {
        return array_replace_recursive([
            'num_visible' => 'A2024/000123',
            'issue_date' => '2024-03-15 10:00:00',
            'payment_status' => 'PAID',
            'legacy_id' => 9123,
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
