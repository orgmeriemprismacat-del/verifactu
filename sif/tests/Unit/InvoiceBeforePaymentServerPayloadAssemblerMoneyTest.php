<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceBeforePaymentServerPayloadAssembler;
use Prisma\Sif\Tests\Support\Assert;

final class InvoiceBeforePaymentServerPayloadAssemblerMoneyTest
{
    public function testAcceptsExactStringsAndIntegers(): void
    {
        foreach ([120, '120', '120.0', '120.00'] as $value) {
            $result = $this->build([['A_PAGAR' => $value]]);
            Assert::same('120.00', $result['totals']['total']);
            foreach (['unit_price', 'base', 'import_base', 'taxable_base', 'total'] as $field) {
                Assert::same('120.00', $result['lines'][0][$field]);
            }
        }
    }

    public function testRejectsSubcentsBeforeTheyBecomeUnpaid(): void
    {
        foreach (['0.004', '-0.004', '0.000'] as $value) {
            $this->rejects(['PAGAMENT' => $value], 422);
        }
    }

    public function testRejectsSubcentsBeforeTheyBecomeInvoiceAmounts(): void
    {
        foreach (['100.005', '100.004', '100.000', '0.001'] as $value) {
            $this->rejects(['A_PAGAR' => $value], 422);
        }
    }

    public function testRejectsFloatsForBothMonetaryInputs(): void
    {
        foreach ([100.0, 0.29, 0.0, -0.0, INF, -INF, NAN] as $value) {
            foreach (['A_PAGAR', 'PAGAMENT'] as $field) {
                $this->rejects([$field => $value], 422);
            }
        }
    }

    public function testRejectsScientificAndMalformedAmounts(): void
    {
        foreach (['1e2', '0e0', '100,00', '1 000.00', '1_000', '', 'no-money', '+1.00'] as $value) {
            foreach (['A_PAGAR', 'PAGAMENT'] as $field) {
                $this->rejects([$field => $value], 422);
            }
        }
    }

    public function testRejectsNonScalarCoercion(): void
    {
        $stringable = new class implements \Stringable {
            public function __toString(): string { return '0.00'; }
        };
        foreach ([true, false, [], $stringable] as $value) {
            foreach (['A_PAGAR', 'PAGAMENT'] as $field) {
                $this->rejects([$field => $value], 422);
            }
        }
    }

    public function testPreservesLegacyNullPaymentConvention(): void
    {
        foreach ([null, 0, '0', '0.0', '0.00'] as $value) {
            Assert::same('100.00', $this->build([['PAGAMENT' => $value]])['totals']['total']);
        }
        $this->rejects(['A_PAGAR' => null], 422);
    }

    public function testDoesNotConfuseAlreadyPaidWithInvalidInput(): void
    {
        foreach (['0.01', '100.00', '-0.01'] as $value) {
            $this->rejects(['PAGAMENT' => $value], 409);
        }
        foreach ([0, '0.00', '-0.01'] as $value) {
            $this->rejects(['A_PAGAR' => $value], 422);
        }
    }

    public function testAddsIntegerCentsWithoutBinaryRounding(): void
    {
        $values = ['0.29', '0.58', '1.13', '19.99'];
        $result = $this->build(array_map(static fn (string $v): array => ['A_PAGAR' => $v], $values));
        Assert::same('21.99', $result['totals']['total']);
        Assert::same($values, array_column($result['lines'], 'total'));
    }

    public function testUsesSharedParserRangeForLinesAndAggregate(): void
    {
        Assert::same('9999999999.99', $this->build([['A_PAGAR' => '9999999999.99']])['totals']['total']);
        $this->rejects(['A_PAGAR' => '10000000000.00'], 422);
        Assert::throws(SifException::class, fn () => $this->build([
            ['A_PAGAR' => '9999999999.99'], ['A_PAGAR' => '0.01'],
        ]), 422);
    }

    public function testRejectsInvalidSecondParticipant(): void
    {
        Assert::throws(SifException::class, fn () => $this->build([
            ['A_PAGAR' => '50.00'], ['A_PAGAR' => '50.001'],
        ]), 422);
        Assert::throws(SifException::class, fn () => $this->build([
            [], ['PAGAMENT' => '0.004'],
        ]), 422);
    }

    public function testPreservesIdentityRelationsAndFiscalClassification(): void
    {
        $result = $this->build([['ID' => 12, 'IDPAG' => 71], ['ID' => 11, 'IDPAG' => 72]]);
        $identity = json_encode(['entity_id' => 7, 'inscription_ids' => [11, 12]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        Assert::same('INTRANET|FACTURA_ABANS_COBRAR|SEL:' . substr(hash('sha256', $identity), 0, 40), $result['idempotency_key']);
        Assert::same([12, 11], array_column($result['relations'], 'source_id'));
        Assert::same([71, 72], array_column($result['relations'], 'idpag'));
        Assert::same(['INSCRIPCIO', 'INSCRIPCIO'], array_column($result['relations'], 'source_type'));
        Assert::same(['ORIGIN', 'ORIGIN'], array_column($result['relations'], 'relation_type'));
        Assert::same([11, 12], $result['uc004_context']['inscription_ids']);
        Assert::same('INTRANET', $result['source_channel']);
        Assert::same('test-actor', $result['created_by']);
        Assert::same('F1', $result['type']);
        Assert::same('A', $result['series']);
        Assert::same('EXEMPT', $result['totals']['iva_regim']);
        Assert::same('E1', $result['totals']['exemption_reason']);
        Assert::same(false, array_key_exists('payment', $result));
        Assert::same($result, $this->build([['ID' => 12, 'IDPAG' => 71], ['ID' => 11, 'IDPAG' => 72]]));
    }

    public function testKeepsExistingEligibilityGuards(): void
    {
        $this->rejects(['FACTURA_RELACIONADA' => 123], 409);
        $this->rejects(['INSC_CURS' => 'BAIXA'], 409);
        Assert::throws(SifException::class, fn () => $this->build([[], ['CURS' => 'OTHER']]), 422);
        Assert::throws(SifException::class, fn () => $this->build([]), 422);
    }

    private function rejects(array $overrides, int $code): void
    {
        Assert::throws(SifException::class, fn () => $this->build([$overrides]), $code);
    }

    private function build(array $overrides): array
    {
        $rows = [];
        foreach ($overrides as $index => $override) {
            $rows[] = array_replace([
                'ID' => 11 + $index, 'INSC_CURS' => '0', 'FACTURA_RELACIONADA' => null,
                'PAGAMENT' => '0.00', 'A_PAGAR' => '100.00', 'ANY' => 2026, 'MES' => '10',
                'CURS' => 'TEST', 'NOM_CURS' => 'Curs sintètic', 'HORES' => '30',
                'NOM' => 'Participant', 'COGNOMS' => 'Test',
            ], $override);
        }
        return (new InvoiceBeforePaymentServerPayloadAssembler())->buildInput(
            $rows,
            ['entity_id' => 7, 'name' => 'Entitat de prova', 'nif' => 'TEST-ONLY'],
            ['fiscal_year' => 2026, 'created_by' => 'test-actor']
        );
    }
}
