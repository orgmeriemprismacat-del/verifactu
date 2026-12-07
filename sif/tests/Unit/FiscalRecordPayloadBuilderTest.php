<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRecordPayloadBuilder;
use Prisma\Sif\Tests\Support\Assert;

final class FiscalRecordPayloadBuilderTest
{
    public function testPreservesTextAliasesAndOriginalRecord(): void
    {
        [$invoice, $previous] = $this->source();
        $before = [$invoice, $previous];
        $payload = (new FiscalRecordPayloadBuilder())->subsanation($invoice, $previous, [
            'motiu' => ' error_aeat ', 'tipus_subsanacio' => 'subsanation',
            'resum_correccio' => ' Correcció del text ', 'usuari' => 'operador-test',
            'referencia' => 'UC076-TEXT', 'corrected_fields' => ['DescripcionOperacion' => 'Corregit'],
        ]);
        Assert::same('ERROR_AEAT', $payload['reason']);
        Assert::same('SUBSANACION', $payload['subsanation_kind']);
        Assert::same('RegistroAlta', $payload['aeat_record_type']);
        Assert::same('Correcció del text', $payload['correction_summary']);
        Assert::same('operador-test', $payload['created_by']);
        Assert::same($before, [$invoice, $previous]);
    }

    public function testRejectsNonTextReasonsAndKinds(): void
    {
        [$invoice, $previous] = $this->source();
        foreach (['reason', 'subsanation_kind'] as $field) {
            foreach ([true, 123, 1.5, ['invalid'], new \stdClass()] as $value) {
                $input = $this->input();
                $input[$field] = $value;
                Assert::throws(SifException::class,
                    fn () => (new FiscalRecordPayloadBuilder())->subsanation($invoice, $previous, $input), 422);
            }
        }
    }

    public function testRejectsNonTextTraceAndExplanationFields(): void
    {
        [$invoice, $previous] = $this->source();
        foreach (['reference', 'created_by', 'detail', 'correction_summary'] as $field) {
            foreach ([true, 123, ['invalid'], new \stdClass()] as $value) {
                $input = $this->input();
                $input[$field] = $value;
                Assert::throws(SifException::class,
                    fn () => (new FiscalRecordPayloadBuilder())->subsanation($invoice, $previous, $input), 422);
            }
        }
    }

    public function testNullOptionalTextKeepsItsExistingMeaning(): void
    {
        [$invoice, $previous] = $this->source();
        $payload = (new FiscalRecordPayloadBuilder())->subsanation($invoice, $previous,
            $this->input() + ['reference' => null, 'created_by' => null, 'detail' => null,
                'correction_summary' => null]);
        foreach (['reference', 'created_by', 'detail', 'correction_summary'] as $key) {
            Assert::same(null, $payload[$key]);
        }
    }

    public function testFingerprintIgnoresKeyOrderButDetectsCorrectionChanges(): void
    {
        [$invoice, $previous] = $this->source();
        $builder = new FiscalRecordPayloadBuilder();
        $input = $this->input();
        $first = $builder->subsanation($invoice, $previous, $input);
        Assert::same($first['request_hash'],
            $builder->subsanation($invoice, $previous, array_reverse($input, true))['request_hash']);
        $input['corrected_fields']['DescripcionOperacion'] = 'Un altre contingut';
        Assert::notSame($first['request_hash'],
            $builder->subsanation($invoice, $previous, $input)['request_hash']);
    }

    private function input(): array
    {
        return ['reason' => 'ERROR_AEAT', 'subsanation_kind' => 'SUBSANACION',
            'corrected_fields' => ['DescripcionOperacion' => 'Corregit']];
    }

    private function source(): array
    {
        return [
            ['UUID_FACTURA' => 'invoice-test', 'NUM_VISIBLE' => 'A2026/000001',
                'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_AEAT' => 'ACCEPTED'],
            ['ID' => 1, 'FISCAL_ORDER' => 1, 'TIPUS_REGISTRE' => 'ALTA',
                'HASH_FACT' => str_repeat('a', 64), 'ESTAT_AEAT' => 'ACCEPTED',
                // This unit test exercises text handling, not an official AEAT source.
                'PAYLOAD_JSON' => '{"aeat":{"type":"RegistroAlta"}}'],
        ];
    }
}
