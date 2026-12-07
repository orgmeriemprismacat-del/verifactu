<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InternalInvoiceIssuePayloadPolicy;
use Prisma\Sif\Tests\Support\Assert;

final class InternalInvoiceIssuePayloadPolicyTest
{
    public function testUsesAuthenticatedActorWithoutCreatingNativeAeatFields(): void
    {
        $prepared = (new InternalInvoiceIssuePayloadPolicy(
            'G12345678',
            'Associacio PrisMa',
            true,
            [
                'system_name' => 'SIF PrisMa',
                'system_id' => 'PM',
                'system_version' => '1.0.0',
                'installation_id' => 'PAY-PRISMA-01',
            ]
        ))->prepare([
            'idempotency_key' => 'INTRANET|POLICY|CENTRAL-MAPPER',
            'source_channel' => 'INTRANET',
            'created_by' => 'spoofed-user',
        ], [
            'actor_id' => 'adam',
            'roles' => ['FACTURACIO'],
            'invoice_issue_role' => 'FACTURACIO',
        ]);

        Assert::same('adam', $prepared['created_by']);
        Assert::same('FACTURACIO', $prepared['actor_role']);
        Assert::same('SYSTEM', $prepared['actor_type']);
        Assert::same(false, array_key_exists('aeat_fields', $prepared));
        Assert::same(false, array_key_exists('aeat_header', $prepared));
        Assert::same(false, array_key_exists('aeat', $prepared));
    }

    public function testPropagatesAuthenticatedRequestContextWithoutChangingBusinessFields(): void
    {
        $prepared = (new InternalInvoiceIssuePayloadPolicy())->prepare([
            'idempotency_key' => 'INTRANET|TRACE|POLICY',
            'source_channel' => 'INTRANET',
            'correlation_id' => 'BUSINESS-CORRELATION-1',
        ], [
            'actor_id' => 'gestio-test',
            'roles' => ['ALTRES', 'FACTURACIO'],
            'invoice_issue_role' => 'FACTURACIO',
            'request_id' => '11111111-1111-4111-8111-111111111111',
        ]);

        Assert::same('gestio-test', $prepared['created_by']);
        Assert::same('11111111-1111-4111-8111-111111111111', $prepared['request_id']);
        Assert::same('BUSINESS-CORRELATION-1', $prepared['correlation_id']);
        Assert::same('FACTURACIO', $prepared['actor_role']);
        Assert::same('SYSTEM', $prepared['actor_type']);
    }

    public function testRejectsCallerSuppliedNativeAeatStructures(): void
    {
        foreach (['aeat_fields', 'aeat_header', 'aeat'] as $field) {
            Assert::throws(SifException::class, function () use ($field): void {
                (new InternalInvoiceIssuePayloadPolicy())->prepare([
                    'idempotency_key' => 'INTRANET|AEAT|INJECTION|' . $field,
                    'source_channel' => 'INTRANET',
                    $field => [],
                ], ['actor_id' => 'adam']);
            }, 422);
        }
    }

    public function testRejectsRedsysInvoiceThroughGenericInternalEndpoint(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new InternalInvoiceIssuePayloadPolicy())->prepare([
                'source_channel' => 'REDSYS',
            ], ['actor_id' => 'adam']);
        }, 422);
    }

    public function testRejectsRedsysPaymentThroughGenericInternalEndpoint(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new InternalInvoiceIssuePayloadPolicy())->prepare([
                'source_channel' => 'INTRANET',
                'payment' => ['method' => 'REDSYS', 'source_channel' => 'REDSYS'],
            ], ['actor_id' => 'adam']);
        }, 422);
    }

    public function testRejectsInvoiceBeforePaymentBypass(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new InternalInvoiceIssuePayloadPolicy())->prepare([
                'source_channel' => 'INTRANET',
                'emesa_abans_cobrament' => 1,
            ], ['actor_id' => 'adam']);
        }, 422);
    }

    public function testRejectsRectificationsBeforeTheGenericIssuerCanBeCalled(): void
    {
        foreach (['R1', 'R3', 'R4'] as $type) {
            foreach ([null, 'A', 'R'] as $series) {
                $payload = [
                    'idempotency_key' => 'UC001|RECTIFICATION|' . $type . '|' . ($series ?? 'ABSENT'),
                    'source_channel' => 'INTRANET',
                    'type' => $type,
                    // Supplying approval-like fields must not bypass the
                    // dedicated endpoint's authenticated approval lookup.
                    'classification_event_uuid' => '11111111-1111-4111-8111-111111111111',
                    'confirmation_token' => 'not-an-approval',
                ];
                if ($series !== null) {
                    $payload['series'] = $series;
                }
                $issuerCalled = false;
                $error = Assert::throws(SifException::class, function () use ($payload, &$issuerCalled): void {
                    (new InternalInvoiceIssuePayloadPolicy())->prepare($payload, ['actor_id' => 'synthetic-auditor']);
                    $issuerCalled = true;
                }, 422);
                Assert::same(false, $issuerCalled);
                Assert::stringContainsString('dedicated UC-005 endpoint', $error->getMessage());
            }
        }
    }

    public function testRejectsReservedRectificationSeriesWithoutAValidType(): void
    {
        foreach ([null, 'F1', 'F2', 'UNKNOWN'] as $type) {
            $payload = ['source_channel' => 'INTRANET', 'series' => 'R'];
            if ($type !== null) {
                $payload['type'] = $type;
            }
            Assert::throws(SifException::class, function () use ($payload): void {
                (new InternalInvoiceIssuePayloadPolicy())->prepare($payload, ['actor_id' => 'synthetic-auditor']);
            }, 422);
        }
    }

    public function testPreservesOrdinaryBusinessFieldsWithoutAuthorizingFiscalEligibility(): void
    {
        // F2 remains subject to its existing downstream validation/decision.
        // This boundary fix must not decide its functional eligibility.
        foreach (['F1', 'F2'] as $type) {
            $payload = [
                'idempotency_key' => 'UC001|ORDINARY|' . $type,
                'source_channel' => 'INTRANET',
                'series' => 'A',
                'type' => $type,
                'totals' => ['total' => '0.29'],
                'payment' => ['method' => 'TRANSFER', 'amount' => '0.29', 'movement_date' => '2026-10-14 10:00:00'],
                'relations' => [['source_type' => 'INSCRIPCIO', 'source_id' => 42]],
            ];
            $prepared = (new InternalInvoiceIssuePayloadPolicy())->prepare($payload, [
                'actor_id' => 'synthetic-auditor',
                'invoice_issue_role' => 'FACTURACIO',
                'request_id' => '22222222-2222-4222-8222-222222222222',
            ]);
            foreach ($payload as $key => $value) {
                Assert::same($value, $prepared[$key]);
            }
            Assert::same('synthetic-auditor', $prepared['created_by']);
            Assert::same('FACTURACIO', $prepared['actor_role']);
            Assert::same('22222222-2222-4222-8222-222222222222', $prepared['request_id']);
        }
    }

    public function testRectificationRoutingDoesNotReplaceActorAuthentication(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new InternalInvoiceIssuePayloadPolicy())->prepare(['series' => 'R', 'type' => 'R1'], []);
        }, 403);
    }

    public function testExcludedRectificationTypesAreNotReopened(): void
    {
        foreach (['R2', 'R5'] as $type) {
            Assert::throws(SifException::class, function () use ($type): void {
                (new InternalInvoiceIssuePayloadPolicy())->prepare([
                    'source_channel' => 'INTRANET', 'type' => $type,
                ], ['actor_id' => 'synthetic-auditor']);
            }, 422);
        }
    }
}
