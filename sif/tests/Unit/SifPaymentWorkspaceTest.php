<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3) . '/codi-drive/intranet-actual/SifPaymentWorkspace.php';

final class SifPaymentWorkspaceTest
{
    public function testProjectsInvoiceBeforePaymentAndKeepsFinancialChronology(): void
    {
        $workspace = \SifPaymentWorkspace::projectInvoiceView([
            'invoice' => [
                'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                'num_visible' => 'F-2026-001',
                'emesa_abans_cobrament' => 1,
                'estat_cobrament' => 'PARTIAL',
                'totals' => ['total' => '100.00'],
            ],
            'relations' => [
                ['SOURCE_TYPE' => 'PACK', 'SOURCE_ID' => 10],
            ],
            'payments' => [
                [
                    'TIPUS_MOVIMENT' => 'CHARGE',
                    'IMPORT_ASSIGNAT' => '40.00',
                    'DATA_MOVIMENT' => '2026-09-01 10:00:00',
                ],
                [
                    'TIPUS_MOVIMENT' => 'REFUND',
                    'IMPORT_ASSIGNAT' => '10.00',
                    'DATA_MOVIMENT' => '2026-09-03 10:00:00',
                ],
                [
                    'TIPUS_MOVIMENT' => 'COMPENSATION',
                    'IMPORT_ASSIGNAT' => '20.00',
                    'DATA_MOVIMENT' => '2026-09-04 10:00:00',
                ],
            ],
        ]);

        Assert::same(true, $workspace['invoice_before_payment']);
        Assert::same('PACK', $workspace['flow_variant']);
        Assert::same('50.00', $workspace['financial']['paid']);
        Assert::same('50.00', $workspace['financial']['outstanding']);
        Assert::same(3, count($workspace['payments']));
    }

    public function testOverpaymentIsRoutedToUc104WithoutMutation(): void
    {
        $decision = \SifPaymentWorkspace::decide(
            $this->context('25.00'),
            [
                'operation' => 'PAY',
                'source_channel' => 'INTRANET',
                'method' => 'TRANSFERENCIA',
                'amount' => '30.00',
            ]
        );

        Assert::same('ROUTE_UC104', $decision['action']);
        Assert::same('UC-104', $decision['route']);
        Assert::same(false, $decision['mutation_allowed']);
        Assert::same('5.00', $decision['excess']);
    }

    public function testTpvMustReconcileBeforeAnyMovement(): void
    {
        $decision = \SifPaymentWorkspace::decide(
            $this->context('100.00'),
            [
                'operation' => 'PAY',
                'source_channel' => 'REDSYS',
                'method' => 'REDSYS',
                'amount' => '50.00',
            ]
        );

        Assert::same('RECONCILIATION_REQUIRED', $decision['action']);
        Assert::same(false, $decision['mutation_allowed']);
        Assert::same('UC-25', $decision['route']);
    }

    public function testReallocationKeepsExistingPaymentOnUc105Route(): void
    {
        $decision = \SifPaymentWorkspace::decide(
            $this->context('100.00'),
            [
                'operation' => 'SPLIT',
                'source_channel' => 'INTRANET',
                'method' => 'MANUAL',
                'amount' => '50.00',
            ]
        );

        Assert::same('ROUTE_UC105', $decision['action']);
        Assert::same(false, $decision['mutation_allowed']);
        Assert::same('UC-105', $decision['route']);
    }

    public function testInstallmentBuildsDedicatedAllocationAndCommandIdempotency(): void
    {
        $payload = \SifPaymentWorkspace::buildPaymentPayload(
            $this->context('100.00'),
            [
                'operation' => 'PAY',
                'command_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                'amount' => '25.00',
                'movement_date' => '2026-10-01',
                'method' => 'MANUAL',
                'is_installment' => true,
            ],
            'meriem'
        );

        Assert::same(
            'INTRANET|PAGAMENT|COMMAND:aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            $payload['idempotency_key']
        );
        Assert::same('INSTALLMENT_PAYMENT', $payload['allocations'][0]['allocation_type']);
        Assert::same('25.00', $payload['amount']);
        Assert::same('INTRANET', $payload['source_channel']);
    }

    public function testCompensationUsesSpecificCreditRoute(): void
    {
        $decision = \SifPaymentWorkspace::decide(
            $this->context('100.00'),
            [
                'operation' => 'PAY',
                'source_channel' => 'INTRANET',
                'method' => 'COMPENSACIO',
                'amount' => '40.00',
            ]
        );

        Assert::same('APPLY_CREDIT', $decision['action']);
        Assert::same(true, $decision['mutation_allowed']);
        Assert::same('UC-06', $decision['route']);
    }

    public function testFutureMovementDateIsRejected(): void
    {
        Assert::throws(
            \InvalidArgumentException::class,
            fn () => \SifPaymentWorkspace::buildPaymentPayload(
                $this->context('100.00'),
                [
                    'operation' => 'PAY',
                    'command_id' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
                    'amount' => '25.00',
                    'movement_date' => '2099-01-01',
                    'method' => 'MANUAL',
                ],
                'meriem'
            )
        );
    }

    private function context(string $outstanding): array
    {
        return [
            'invoice' => [
                'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                'num_visible' => 'F-2026-001',
            ],
            'financial' => [
                'outstanding' => $outstanding,
            ],
            'flow_variant' => 'CURS',
            'invoice_before_payment' => false,
        ];
    }
}
