<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Tests\Support\Assert;

require_once dirname(__DIR__, 3) . '/codi-drive/intranet-actual/SifPaymentWorkspace.php';

final class SifPaymentWorkspaceTest
{
    public function testMinimalInvoiceProjectionCannotEnterPaymentWorkspace(): void
    {
        $exception = Assert::throws(
            \RuntimeException::class,
            fn () => \SifPaymentWorkspace::projectInvoiceView([
                'invoice' => [
                    'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                    'num_visible' => 'F-2026-001',
                    'estat_cobrament' => 'PENDING',
                ],
                'lines' => [],
                'relations' => [],
                'payments' => [],
            ]),
            403
        );

        Assert::same(
            'La pantalla de cobraments requereix projecció econòmica FULL del SIF',
            $exception->getMessage()
        );
    }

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


    public function testResolvedRelationsDriveFiscalFamilyVariant(): void
    {
        $workspace = \SifPaymentWorkspace::projectInvoiceView([
            'invoice' => [
                'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                'num_visible' => 'R-2026-001',
                'emesa_abans_cobrament' => 0,
                'estat_cobrament' => 'PENDING',
                'totals' => ['total' => '25.00'],
            ],
            'relations' => [
                ['SOURCE_TYPE' => 'RECTIFICATIVA', 'SOURCE_ID' => 10],
            ],
            'resolved_relations' => [
                ['SOURCE_TYPE' => 'PACK', 'SOURCE_ID' => 55],
            ],
            'payments' => [],
        ]);

        Assert::same('PACK', $workspace['flow_variant']);
        Assert::same(1, count($workspace['resolved_relations']));
    }

    public function testNegativeRectificationTotalIsPreservedButNeverPayable(): void
    {
        $workspace = \SifPaymentWorkspace::projectInvoiceView([
            'invoice' => [
                'uuid_factura' => '22222222-2222-4222-8222-222222222222',
                'num_visible' => 'R-2026-002',
                'emesa_abans_cobrament' => 0,
                'estat_cobrament' => 'REFUNDED',
                'totals' => ['total' => '-40.00'],
            ],
            'relations' => [],
            'payments' => [],
        ]);

        Assert::same('-40.00', $workspace['financial']['total']);
        Assert::same('0.00', $workspace['financial']['outstanding']);
    }


    public function testRectifiedFiscalFamilyBlocksIsolatedCharge(): void
    {
        $context = $this->context('80.00');
        $context['invoice']['is_rectified_original'] = true;

        $decision = \SifPaymentWorkspace::decide($context, [
            'operation' => 'PAY',
            'amount' => '20.00',
            'method' => 'MANUAL',
        ]);

        Assert::same('ROUTE_FISCAL_FAMILY', $decision['action']);
        Assert::same('UC-05', $decision['route']);
        Assert::same(false, $decision['mutation_allowed']);
    }

    public function testCompensationKeepsDedicatedRouteEvenIfAmountExceedsPending(): void
    {
        $decision = \SifPaymentWorkspace::decide(
            $this->context('25.00'),
            [
                'operation' => 'PAY',
                'source_channel' => 'INTRANET',
                'method' => 'COMPENSACIO',
                'amount' => '30.00',
            ]
        );

        Assert::same('APPLY_CREDIT', $decision['action']);
        Assert::same('UC-06', $decision['route']);
        Assert::same(true, $decision['mutation_allowed']);
    }

    public function testClaimKeepsDedicatedRouteEvenIfAmountExceedsPending(): void
    {
        $decision = \SifPaymentWorkspace::decide(
            $this->context('25.00'),
            [
                'operation' => 'PAY',
                'source_channel' => 'INTRANET',
                'method' => 'TRANSFERENCIA',
                'amount' => '30.00',
                'is_claim' => true,
            ]
        );

        Assert::same('ROUTE_CLAIM_PAYMENT', $decision['action']);
        Assert::same('UC-24', $decision['route']);
        Assert::same(false, $decision['mutation_allowed']);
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
                'reference' => 'MANUAL-INSTALLMENT-1',
                'is_installment' => true,
            ],
            'meriem'
        );

        Assert::same(
            'INTRANET|PAGAMENT|COMMAND:aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            $payload['idempotency_key']
        );
        Assert::same('INSTALLMENT_PAYMENT', $payload['allocations'][0]['allocation_type']);
        Assert::same(10, $payload['inscription_id']);
        Assert::same('25.00', $payload['amount']);
        Assert::same('INTRANET', $payload['source_channel']);
        Assert::same(
            'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            $payload['correlation_id']
        );
    }


    public function testCommandIdOverridesUntrustedCorrelationInput(): void
    {
        $payload = \SifPaymentWorkspace::buildPaymentPayload(
            $this->context('100.00'),
            [
                'operation' => 'PAY',
                'command_id' => 'abababab-abab-4aba-8aba-abababababab',
                'amount' => '100.00',
                'movement_date' => '2026-10-01',
                'method' => 'TRANSFERENCIA',
                'bank' => 'CAIXA',
                'reference' => 'TRF-CORRELATION-001',
                'correlation_id' => 'browser-controlled-value',
            ],
            'meriem'
        );

        Assert::same(
            'abababab-abab-4aba-8aba-abababababab',
            $payload['correlation_id']
        );
    }

    public function testInstallmentRejectsNonCanonicalEnrollmentIdentifier(): void
    {
        foreach ([
            '1e3',
            '10.0',
            '0',
            '-1',
            '999999999999999999999999999999999999',
        ] as $invalidId) {
            Assert::throws(
                \InvalidArgumentException::class,
                fn () => \SifPaymentWorkspace::buildPaymentPayload(
                    $this->context('100.00'),
                    [
                        'operation' => 'PAY',
                        'command_id' => 'cdcdcdcd-cdcd-4dcd-8dcd-cdcdcdcdcdcd',
                        'amount' => '25.00',
                        'movement_date' => '2026-10-01',
                        'method' => 'TRANSFERENCIA',
                        'bank' => 'CAIXA',
                        'reference' => 'TRF-STRICT-ID',
                        'is_installment' => true,
                        'inscription_id' => $invalidId,
                    ],
                    'meriem'
                )
            );
        }
    }

    public function testInstallmentWithMultipleEnrollmentsRequiresExplicitSelection(): void
    {
        $context = $this->context('100.00');
        $context['enrollment_ids'] = [10, 20];

        Assert::throws(
            \InvalidArgumentException::class,
            fn () => \SifPaymentWorkspace::buildPaymentPayload(
                $context,
                [
                    'operation' => 'PAY',
                    'command_id' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
                    'amount' => '25.00',
                    'movement_date' => '2026-10-01',
                    'method' => 'MANUAL',
                    'reference' => 'MANUAL-MULTI-MISSING',
                    'is_installment' => true,
                ],
                'meriem'
            )
        );

        $payload = \SifPaymentWorkspace::buildPaymentPayload(
            $context,
            [
                'operation' => 'PAY',
                'command_id' => 'dddddddd-dddd-4ddd-8ddd-dddddddddddd',
                'amount' => '25.00',
                'movement_date' => '2026-10-01',
                'method' => 'MANUAL',
                'reference' => 'MANUAL-MULTI-20',
                'is_installment' => true,
                'inscription_id' => 20,
            ],
            'meriem'
        );

        Assert::same(20, $payload['inscription_id']);
    }

    public function testFullInitialEnrollmentPaymentBuildsDeterministicFundPlan(): void
    {
        $payload = \SifPaymentWorkspace::buildPaymentPayload(
            $this->context('100.00'),
            [
                'operation' => 'PAY',
                'command_id' => '12121212-1212-4121-8121-121212121212',
                'amount' => '100.00',
                'movement_date' => '2026-10-01',
                'method' => 'TRANSFERENCIA',
                'bank' => 'CAIXA',
                'reference' => 'TRF-FULL-ONE',
            ],
            'meriem'
        );

        Assert::same(1, count($payload['enrollment_allocations']));
        Assert::same(
            '11111111-1111-4111-8111-111111111111',
            $payload['enrollment_allocations'][0]['uuid_factura']
        );
        Assert::same(10, $payload['enrollment_allocations'][0]['inscription_id']);
        Assert::same('100.00', $payload['enrollment_allocations'][0]['amount']);
    }

    public function testFullInitialMultiEnrollmentPaymentUsesFiscalLineAmounts(): void
    {
        $context = $this->context('100.00');
        $context['enrollment_ids'] = [10, 20];
        $context['lines'] = [
            [
                'ORDRE' => 1,
                'SOURCE_TYPE' => 'INSCRIPCIO',
                'SOURCE_ID' => 10,
                'TOTAL' => '60.00',
            ],
            [
                'ORDRE' => 2,
                'SOURCE_TYPE' => 'INSCRIPCIO',
                'SOURCE_ID' => 20,
                'TOTAL' => '40.00',
            ],
        ];

        $decision = \SifPaymentWorkspace::decide($context, [
            'operation' => 'PAY',
            'amount' => '100.00',
            'method' => 'TRANSFERENCIA',
        ]);

        Assert::same(true, $decision['mutation_allowed']);
        Assert::same(2, count($decision['enrollment_allocations']));
        Assert::same('60.00', $decision['enrollment_allocations'][0]['amount']);
        Assert::same('40.00', $decision['enrollment_allocations'][1]['amount']);
    }

    public function testPartialEnrollmentPaymentRequiresExplicitInstallment(): void
    {
        $decision = \SifPaymentWorkspace::decide(
            $this->context('100.00'),
            [
                'operation' => 'PAY',
                'amount' => '40.00',
                'method' => 'TRANSFERENCIA',
            ]
        );

        Assert::same('ROUTE_ENROLLMENT_ALLOCATION', $decision['action']);
        Assert::same('UC-23', $decision['route']);
        Assert::same(false, $decision['mutation_allowed']);
    }

    public function testPartialMultiEnrollmentPaymentRequiresExplicitSplit(): void
    {
        $context = $this->context('100.00');
        $context['enrollment_ids'] = [10, 20];
        $context['lines'] = [
            ['ORDRE' => 1, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 10, 'TOTAL' => '60.00'],
            ['ORDRE' => 2, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 20, 'TOTAL' => '40.00'],
        ];

        $decision = \SifPaymentWorkspace::decide($context, [
            'operation' => 'PAY',
            'amount' => '40.00',
            'method' => 'TRANSFERENCIA',
        ]);

        Assert::same('ROUTE_ENROLLMENT_ALLOCATION', $decision['action']);
        Assert::same('UC-105', $decision['route']);
        Assert::same(false, $decision['mutation_allowed']);
    }

    public function testMixedInvoiceLinesDoNotInventEnrollmentSplit(): void
    {
        $context = $this->context('100.00');
        $context['lines'][] = [
            'ORDRE' => 2,
            'SOURCE_TYPE' => 'ADMIN_FEE',
            'SOURCE_ID' => 99,
            'TOTAL' => '5.00',
        ];
        $context['lines'][0]['TOTAL'] = '95.00';

        $decision = \SifPaymentWorkspace::decide($context, [
            'operation' => 'PAY',
            'amount' => '100.00',
            'method' => 'TRANSFERENCIA',
        ]);

        Assert::same('ROUTE_ENROLLMENT_ALLOCATION', $decision['action']);
        Assert::same('UC-105', $decision['route']);
        Assert::same(false, $decision['mutation_allowed']);
    }

    public function testExplicitClaimPaymentIsRoutedToDedicatedUc024WithoutMutation(): void
    {
        $decision = \SifPaymentWorkspace::decide(
            $this->context('100.00'),
            [
                'operation' => 'PAY',
                'amount' => '100.00',
                'method' => 'TRANSFERENCIA',
                'is_claim' => true,
            ]
        );

        Assert::same('ROUTE_CLAIM_PAYMENT', $decision['action']);
        Assert::same('UC-24', $decision['route']);
        Assert::same(false, $decision['mutation_allowed']);
    }

    public function testClaimInvoiceVariantCannotUseGenericUc002Writer(): void
    {
        $context = $this->context('100.00');
        $context['flow_variant'] = 'RECLAMACIO';

        $decision = \SifPaymentWorkspace::decide(
            $context,
            [
                'operation' => 'PAY',
                'amount' => '100.00',
                'method' => 'TRANSFERENCIA',
            ]
        );

        Assert::same('ROUTE_CLAIM_PAYMENT', $decision['action']);
        Assert::same('UC-24', $decision['route']);
        Assert::same(false, $decision['mutation_allowed']);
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

    public function testRejectsNonStringBankAndReferenceMetadata(): void
    {
        foreach ([
            ['bank' => ['CAIXA'], 'reference' => 'TRF-ARRAY-BANK'],
            ['bank' => 'CAIXA', 'reference' => ['TRF-ARRAY-REF']],
        ] as $metadata) {
            Assert::throws(
                \InvalidArgumentException::class,
                fn () => \SifPaymentWorkspace::buildPaymentPayload(
                    $this->context('100.00'),
                    array_merge([
                        'operation' => 'PAY',
                        'command_id' => 'edededed-eded-4ede-8ede-edededededed',
                        'amount' => '100.00',
                        'movement_date' => '2026-10-01',
                        'method' => 'TRANSFERENCIA',
                    ], $metadata),
                    'meriem'
                )
            );
        }
    }

    public function testManualPaymentRequiresStableExternalReference(): void
    {
        $exception = Assert::throws(
            \InvalidArgumentException::class,
            fn () => \SifPaymentWorkspace::buildPaymentPayload(
                $this->context('100.00'),
                [
                    'operation' => 'PAY',
                    'command_id' => 'eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee',
                    'amount' => '100.00',
                    'movement_date' => '2026-10-01',
                    'method' => 'MANUAL',
                ],
                'meriem'
            )
        );

        Assert::same(
            'Cal indicar una referència externa estable per evitar cobraments duplicats',
            $exception->getMessage()
        );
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
                    'amount' => '100.00',
                    'movement_date' => '2099-01-01',
                    'method' => 'MANUAL',
                    'reference' => 'MANUAL-FUTURE-DATE',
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
                'total' => $outstanding,
                'paid' => '0.00',
                'outstanding' => $outstanding,
            ],
            'lines' => [[
                'ORDRE' => 1,
                'SOURCE_TYPE' => 'INSCRIPCIO',
                'SOURCE_ID' => 10,
                'TOTAL' => $outstanding,
            ]],
            'flow_variant' => 'CURS',
            'invoice_before_payment' => false,
            'enrollment_ids' => [10],
        ];
    }
}
