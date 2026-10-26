<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Tests\Support\Assert;

final class InvoicePayloadValidatorTest
{
    public function testValidInvoicePayloadPasses(): void
    {
        $payload = $this->validPayload();

        Assert::same($payload, (new InvoicePayloadValidator())->validate($payload));
    }

    /**
     * DEC-AEAT-F3-2026-10-04. F3 is outside the declared PrisMa
     * functional scope; this exercises the central validator only.
     */
    public function testRejectsF3ForAllEntryChannelsAndSeries(): void
    {
        foreach (['INTRANET', 'ECOMMERCE', 'REDSYS'] as $channel) {
            foreach (['A', 'R'] as $series) {
                $payload = $this->validPayload();
                $payload['idempotency_key'] = "F3-REJECT|{$channel}|{$series}";
                $payload['source_channel'] = $channel;
                $payload['series'] = $series;
                $payload['type'] = 'F3';

                $exception = Assert::throws(
                    SifException::class,
                    static fn () => (new InvoicePayloadValidator())->validate($payload),
                    422
                );
                Assert::same(
                    'F3/R2/R5 are intentionally outside the declared SIF PrisMa 1.0.0 functional scope',
                    $exception->getMessage()
                );
            }
        }
    }

    public function testMissingRequiredInvoiceFieldThrowsValidationError(): void
    {
        $payload = $this->validPayload();
        unset($payload['idempotency_key']);

        $exception = Assert::throws(SifException::class, static fn () => (new InvoicePayloadValidator())->validate($payload), 422);

        Assert::same('Missing invoice field idempotency_key', $exception->getMessage());
    }

    public function testInvalidInvoiceSeriesThrowsValidationError(): void
    {
        $payload = $this->validPayload();
        $payload['series'] = 'B';

        $exception = Assert::throws(SifException::class, static fn () => (new InvoicePayloadValidator())->validate($payload), 422);

        Assert::same('Invalid invoice series', $exception->getMessage());
    }

    public function testRejectsRectificationTypeInOrdinarySeries(): void
    {
        $payload = $this->validPayload();
        $payload['type'] = 'R1';

        Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );
    }

    public function testRejectsOrdinaryTypeInRectificationSeries(): void
    {
        $payload = $this->validPayload();
        $payload['series'] = 'R';

        Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );
    }

    public function testAcceptsRectificationTypeInRectificationSeries(): void
    {
        $payload = $this->validPayload();
        $payload['series'] = 'R';
        $payload['type'] = 'R1';

        Assert::same($payload, (new InvoicePayloadValidator())->validate($payload));
    }

    public function testRejectsOutOfScopeRectificationTypesInEveryChannel(): void
    {
        foreach (['R2', 'R5'] as $type) {
            foreach (['INTRANET', 'ECOMMERCE', 'REDSYS'] as $channel) {
                $payload = $this->validPayload();
                $payload['series'] = 'R';
                $payload['type'] = $type;
                $payload['source_channel'] = $channel;

                Assert::throws(
                    SifException::class,
                    static fn () => (new InvoicePayloadValidator())->validate($payload),
                    422
                );
            }
        }
    }

    public function testPermitsInScopeR1R3R4AtThePayloadBoundaryOnly(): void
    {
        // Legal grounds and the source invoice must still be checked separately.
        foreach (['R1', 'R3', 'R4'] as $type) {
            $payload = $this->validPayload();
            $payload['series'] = 'R';
            $payload['type'] = $type;

            Assert::same($payload, (new InvoicePayloadValidator())->validate($payload));
        }
    }

    public function testRejectsMissingVatQuotaNeededByFinalPdf(): void
    {
        $payload = $this->validPayload();
        unset($payload['totals']['iva_import']);
        $error = Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );
        Assert::stringContainsString('iva_import', $error->getMessage());
    }

    public function testRejectsMissingVatClassificationNeededByFinalPdf(): void
    {
        $payload = $this->validPayload();
        $payload['totals']['iva_regim'] = '  ';
        $error = Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );
        Assert::stringContainsString('totals.iva_regim', $error->getMessage());
    }

    public function testInvoiceRequiresAtLeastOneLine(): void
    {
        $payload = $this->validPayload();
        $payload['lines'] = [];

        $exception = Assert::throws(SifException::class, static fn () => (new InvoicePayloadValidator())->validate($payload), 422);

        Assert::same('Invoice requires at least one line', $exception->getMessage());
    }


    public function testNormalizesIdempotencyKeyAndSourceChannel(): void
    {
        $payload = $this->validPayload();
        $payload['idempotency_key'] = '  INTRANET|UC001|NORMALIZE  ';
        $payload['source_channel'] = ' intranet ';

        $validated = (new InvoicePayloadValidator())->validate($payload);

        Assert::same('INTRANET|UC001|NORMALIZE', $validated['idempotency_key']);
        Assert::same('INTRANET', $validated['source_channel']);
    }

    public function testRejectsBlankIdempotencyKey(): void
    {
        $payload = $this->validPayload();
        $payload['idempotency_key'] = '   ';

        Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );
    }

    public function testRejectsIdempotencyKeyLongerThanDatabaseColumn(): void
    {
        $payload = $this->validPayload();
        $payload['idempotency_key'] = str_repeat('K', 101);

        Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );
    }

    public function testRejectsHeaderTotalThatDoesNotMatchLines(): void
    {
        $payload = $this->validPayload();
        $payload['totals']['total'] = '121.00';

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );

        Assert::same('Invoice total does not match line totals', $exception->getMessage());
    }

    public function testRejectsHeaderDiscountThatDoesNotMatchLines(): void
    {
        $payload = $this->validPayload();
        $payload['totals']['discount'] = '1.00';

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );

        Assert::same('Invoice discount does not match line totals', $exception->getMessage());
    }

    public function testRejectsHeaderTaxableBaseThatDoesNotMatchLines(): void
    {
        $payload = $this->validPayload();
        $payload['totals']['taxable_base'] = '119.00';

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );

        Assert::same('Invoice taxable_base does not match line totals', $exception->getMessage());
    }


    public function testRejectsBlankSourceChannel(): void
    {
        $payload = $this->validPayload();
        $payload['source_channel'] = '   ';

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );

        Assert::same('Invalid invoice source channel', $exception->getMessage());
    }

    public function testRejectsHeaderImportBaseThatDoesNotMatchLines(): void
    {
        $payload = $this->validPayload();
        $payload['totals']['import_base'] = '119.00';

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );

        Assert::same('Invoice import_base does not match line totals', $exception->getMessage());
    }

    public function testRejectsHeaderVatThatDoesNotMatchLines(): void
    {
        $payload = $this->validPayload();
        $payload['totals']['iva_regim'] = 'GENERAL';
        unset($payload['totals']['exemption_reason']);
        $payload['totals']['iva_import'] = '1.00';

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );

        Assert::same('Invoice iva_import does not match line totals', $exception->getMessage());
    }


    public function testRejectsWhitespaceBillingIdentity(): void
    {
        $payload = $this->validPayload();
        $payload['billing']['nif'] = '   ';

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );

        Assert::same('Missing billing field nif', $exception->getMessage());
    }

    public function testNormalizesBillingIdentityAndLineConcept(): void
    {
        $payload = $this->validPayload();
        $payload['billing']['name'] = '  Client Exemple  ';
        $payload['billing']['nif'] = '  12345678Z  ';
        $payload['lines'][0]['concept'] = '  Curs individual  ';

        $validated = (new InvoicePayloadValidator())->validate($payload);

        Assert::same('Client Exemple', $validated['billing']['name']);
        Assert::same('12345678Z', $validated['billing']['nif']);
        Assert::same('Curs individual', $validated['lines'][0]['concept']);
    }

    public function testRejectsBlankLineConcept(): void
    {
        $payload = $this->validPayload();
        $payload['lines'][0]['concept'] = '   ';

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );

        Assert::same('Invalid invoice line concept 0', $exception->getMessage());
    }

    public function testRejectsInvalidCommercialOperationLineUuid(): void
    {
        $payload = $this->validPayload();
        $payload['lines'][0]['uuid_operation_line'] = 'not-a-uuid';

        Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );
    }

    public function testRejectsCommercialOperationLineWithoutOperationUuid(): void
    {
        $payload = $this->validPayload();
        $payload['lines'][0]['uuid_operation_line'] = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );

        Assert::same(
            'Commercial operation line requires commercial operation UUID',
            $exception->getMessage()
        );
    }

    public function testRejectsInvalidCommercialOperationUuid(): void
    {
        $payload = $this->validPayload();
        $payload['uuid_operation'] = 'not-a-uuid';

        $exception = Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );

        Assert::same('Invalid commercial operation UUID', $exception->getMessage());
    }

    public function testNormalizesCommercialOperationUuid(): void
    {
        $payload = $this->validPayload();
        $payload['uuid_operation'] = 'AAAAAAAA-AAAA-4AAA-8AAA-AAAAAAAAAAAA';

        $validated = (new InvoicePayloadValidator())->validate($payload);

        Assert::same('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', $validated['uuid_operation']);
    }

    public function testRejectsOversizedOrNonCanonicalTraceMetadata(): void
    {
        foreach ([
            ['request_id', str_repeat('R', 121)],
            ['correlation_id', ' CORR '],
            ['actor_role', str_repeat('A', 81)],
            ['actor_type', 'human'],
        ] as [$field, $value]) {
            $payload = $this->validPayload();
            $payload[$field] = $value;

            Assert::throws(
                SifException::class,
                static fn () => (new InvoicePayloadValidator())->validate($payload),
                422
            );
        }
    }

    public function testAcceptsCanonicalTraceMetadata(): void
    {
        $payload = $this->validPayload();
        $payload['request_id'] = '11111111-1111-4111-8111-111111111111';
        $payload['correlation_id'] = 'UC001-TRACE-OK';
        $payload['actor_role'] = 'FACTURACIO';
        $payload['actor_type'] = 'SYSTEM';

        Assert::same($payload, (new InvoicePayloadValidator())->validate($payload));
    }

    public function testRejectsMissingExemptionAtHeaderAndLine(): void
    {
        foreach (['totals', 'line'] as $scope) {
            $payload = $this->validPayload();
            if ($scope === 'totals') unset($payload['totals']['exemption_reason']);
            else unset($payload['lines'][0]['exemption_reason']);
            Assert::throws(SifException::class, fn () => (new InvoicePayloadValidator())->validate($payload), 422);
        }
    }

    public function testRejectsExemptNonZeroVatWithoutRounding(): void
    {
        foreach (['iva_pct', 'iva_import'] as $field) {
            foreach (['totals', 'line'] as $scope) {
                foreach (['0.000000001', '-0.000000001', '0e0', [], null] as $value) {
                    $payload = $this->validPayload();
                    if ($scope === 'totals') $payload['totals'][$field] = $value;
                    else $payload['lines'][0][$field] = $value;
                    Assert::throws(SifException::class, fn () => (new InvoicePayloadValidator())->validate($payload), 422);
                }
            }
        }
    }

    public function testExemptionCodeValidationDoesNotInferEligibility(): void
    {
        foreach (['E1', 'E2', 'E3', 'E4', 'E5', 'E6', 'E7', 'E8'] as $code) {
            $payload = $this->validPayload();
            $payload['totals']['exemption_reason'] = $code;
            $payload['lines'][0]['exemption_reason'] = $code;
            Assert::same($payload, (new InvoicePayloadValidator())->validate($payload));
        }
        foreach (['E9', [], '  '] as $code) {
            $payload = $this->validPayload();
            $payload['lines'][0]['exemption_reason'] = $code;
            Assert::throws(SifException::class, fn () => (new InvoicePayloadValidator())->validate($payload), 422);
        }
        $payload = $this->validPayload();
        unset($payload['lines'][0]['iva_regim']);
        Assert::throws(SifException::class, fn () => (new InvoicePayloadValidator())->validate($payload), 422);
        $payload = $this->validPayload();
        $payload['lines'][0]['iva_regim'] = 'GENERAL';
        Assert::throws(SifException::class, fn () => (new InvoicePayloadValidator())->validate($payload), 422);
    }

    public function testRejectsSubcentTotalsIncludingOptionalDiscount(): void
    {
        foreach (['import_base', 'taxable_base', 'iva_import', 'total', 'discount'] as $field) {
            $payload = $this->validPayload();
            $payload['totals'][$field] = '120.000';

            $exception = Assert::throws(
                SifException::class,
                static fn () => (new InvoicePayloadValidator())->validate($payload),
                422
            );
            Assert::same('Invalid invoice monetary value', $exception->getMessage());
        }
    }

    public function testRejectsSubcentLineAmountsIncludingFieldsOutsideReconciliation(): void
    {
        foreach (['unit_price', 'base', 'total', 'import_base',
                  'discount_amount', 'taxable_base', 'iva_import'] as $field) {
            $payload = $this->validPayload();
            $payload['lines'][0][$field] = '120.001';

            $exception = Assert::throws(
                SifException::class,
                static fn () => (new InvoicePayloadValidator())->validate($payload),
                422
            );
            Assert::same('Invalid invoice monetary value', $exception->getMessage());
        }
    }

    public function testRejectsSubcentFloatsScientificNotationAndNonCanonicalMoney(): void
    {
        foreach ([120.004, '120.004', '1.2e2', '120,00', '99999999999.00'] as $value) {
            $payload = $this->validPayload();
            $payload['totals']['total'] = $value;

            Assert::throws(
                SifException::class,
                static fn () => (new InvoicePayloadValidator())->validate($payload),
                422
            );
        }
    }

    public function testRejectsEvenWholeValuedFloatMoneyAtTheFiscalBoundary(): void
    {
        $payload = $this->validPayload();
        $payload['totals']['total'] = 120.0;
        Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );

        $payload = $this->validPayload();
        $payload['lines'][0]['unit_price'] = 120.0;
        Assert::throws(
            SifException::class,
            static fn () => (new InvoicePayloadValidator())->validate($payload),
            422
        );
    }

    public function testAcceptsExactIntegerAndOneDecimalMoneyWithoutRewritingIt(): void
    {
        $payload = $this->validPayload();
        $payload['totals']['import_base'] = 120;
        $payload['totals']['taxable_base'] = '120.0';
        $payload['totals']['total'] = '120';
        $payload['lines'][0]['unit_price'] = '120';
        $payload['lines'][0]['base'] = 120;
        $payload['lines'][0]['total'] = '120.0';
        $payload['lines'][0]['quantity'] = '1.125';
        $payload['lines'][0]['iva_pct'] = '0.000';

        Assert::same($payload, (new InvoicePayloadValidator())->validate($payload));
    }

    private function validPayload(): array
    {
        return [
            'idempotency_key' => 'REDSYS|CURS|IDPAG:123|ORDER:999999',
            'series' => 'A',
            'type' => 'F1',
            'source_channel' => 'REDSYS',
            'billing' => [
                'name' => 'Client Exemple',
                'nif' => '12345678Z',
                'address' => 'Carrer Sintetic 1',
                'cp' => '08001',
                'city' => 'Barcelona',
                'province' => 'Barcelona',
                'country' => 'ES',
            ],
            'totals' => [
                'import_base' => '120.00',
                'discount' => '0.00',
                'taxable_base' => '120.00',
                'iva_regim' => 'EXEMPT',
                'exemption_reason' => 'E1',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '120.00',
            ],
            'lines' => [[
                'concept' => 'Curs individual',
                'quantity' => '1.00',
                'unit_price' => '120.00',
                'base' => '120.00',
                'iva_regim' => 'EXEMPT',
                'exemption_reason' => 'E1',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '120.00',
                'source_type' => 'INSCRIPCIO',
                'source_id' => 10,
            ]],
        ];
    }
}
