<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualInstallmentPaymentPayloadBuilder;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Tests\Support\Assert;

final class WorkspaceInstallmentPayloadTest
{
    public function testWorkspaceIdentityAndHashArePreservedAcrossDedicatedRouting(): void
    {
        foreach (['MANUAL', 'TRANSFERENCIA'] as $method) {
            $payload = self::payload();
            $payload['method'] = $method;
            $result = (new ManualInstallmentPaymentPayloadBuilder())->forWorkspacePayment(self::invoice(), $payload);
            Assert::same($payload, $result);
            Assert::same((new PayloadIdempotencyValidator())->calculateHash($payload), (new PayloadIdempotencyValidator())->calculateHash($result));
            Assert::same(false, array_key_exists('provider_ref', $result));
        }
    }

    public function testWorkspaceCannotDowngradeAllocationOrAddEconomicInstructions(): void
    {
        $cases = [];
        foreach (['INVOICE_PAYMENT', 'installment_payment', null] as $type) {
            $p = self::payload(); $p['allocations'][0]['allocation_type'] = $type; $cases[] = $p;
        }
        foreach (['enrollment_allocations' => [], 'derive_enrollment_order' => true, 'provider_ref' => 'hidden', 'ds_order' => 'order'] as $key => $value) {
            $p = self::payload(); $p[$key] = $value; $cases[] = $p;
        }
        $p = self::payload(); $p['allocations'][0]['uuid_factura'] = 'other'; $cases[] = $p;
        $p = self::payload(); $p['allocations'][0]['amount'] = '41.00'; $cases[] = $p;
        $p = self::payload(); $p['allocations'][] = $p['allocations'][0]; $cases[] = $p;
        foreach ($cases as $p) {
            Assert::throws(SifException::class, fn () => (new ManualInstallmentPaymentPayloadBuilder())->forWorkspacePayment(self::invoice(), $p), 422);
        }
    }

    public function testWorkspaceRequiresExactCommandEnrollmentMoneyAndManualChannel(): void
    {
        foreach ([
            ['idempotency_key', 'MANUAL|FRACCIO|EVENT:other'], ['idempotency_key', 'INTRANET|PAGAMENT|COMMAND:not-uuid'],
            ['inscription_id', '7.8'], ['inscription_id', true], ['inscription_id', '1e2'],
            ['amount', true], ['amount', '40.001'], ['movement_type', 'REFUND'],
            ['source_channel', 'REDSYS'], ['method', 'REDSYS'], ['created_by', ''],
            ['reference', ''], ['bank', ''],
        ] as [$key, $value]) {
            $p = self::payload(); $p[$key] = $value;
            Assert::throws(SifException::class, fn () => (new ManualInstallmentPaymentPayloadBuilder())->forWorkspacePayment(self::invoice(), $p), 422);
        }
    }

    public static function invoice(): string { return '11111111-1111-4111-8111-111111111111'; }

    public static function payload(): array
    {
        return [
            'idempotency_key' => 'INTRANET|PAGAMENT|COMMAND:22222222-2222-4222-8222-222222222222',
            'movement_type' => 'CHARGE', 'method' => 'TRANSFERENCIA', 'source_channel' => 'INTRANET',
            'amount' => '40.00', 'movement_date' => '2026-06-12 00:00:00', 'created_by' => 'adam', 'flow_variant' => 'CURS',
            'allocations' => [['uuid_factura' => self::invoice(), 'amount' => '40.00', 'allocation_type' => 'INSTALLMENT_PAYMENT']],
            'inscription_id' => 77, 'reference' => 'BANK-001', 'bank' => 'CAIXA',
        ];
    }
}
