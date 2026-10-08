<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
use Prisma\Sif\Service\InvoiceBeforePaymentService;
use Prisma\Sif\Service\InvoiceQueryService;
use Prisma\Sif\Service\ResolvedInvoiceVisibilityPolicy;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

require_once dirname(__DIR__, 3) . '/codi-drive/intranet-actual/SifPaymentWorkspace.php';

final class InvoiceBeforePaymentPaymentWorkspaceFlowTest
{
    public function testUc004MultiInscriptionInvoiceIsPaidLaterBySameUuidWithoutSecondFiscalIssue(): void
    {
        $db = TestDatabase::fresh();

        $invoice = (new InvoiceBeforePaymentService(
            new InvoiceBeforePaymentPayloadBuilder(),
            IssueInvoiceTest::serviceFor($db)
        ))->issueBeforePayment(
            Fixtures::invoicePayload([
                'idempotency_key' => 'INTRANET|FACTURA_ABANS_COBRAR|WORKSPACE:E2E',
                'relations' => [
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 901,
                        'relation_type' => 'ORIGIN',
                    ],
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 902,
                        'relation_type' => 'ORIGIN',
                    ],
                ],
                'lines' => [
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 901,
                        'concept' => 'Formació participant 901',
                        'amount' => '60.00',
                        'total' => '60.00',
                    ],
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 902,
                        'concept' => 'Formació participant 902',
                        'amount' => '60.00',
                        'total' => '60.00',
                    ],
                ],
            ])
        );

        Assert::same(true, $invoice['ok']);
        Assert::same(
            'PENDING',
            (string) $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn()
        );

        $query = new InvoiceQueryService(
            $db,
            new InvoiceReadRepository(),
            new ResolvedInvoiceVisibilityPolicy()
        );
        $actor = [
            'actor_id' => 'gestio-test',
            'invoice_scope' => [
                'all' => true,
                'projection' => 'FULL',
            ],
        ];

        $before = $query->view($actor, (string) $invoice['uuid_factura']);
        $workspace = \SifPaymentWorkspace::projectInvoiceView($before);

        Assert::same(true, $workspace['invoice_before_payment']);
        Assert::same([901, 902], $workspace['enrollment_ids']);
        Assert::same('120.00', $workspace['financial']['outstanding']);

        $payload = \SifPaymentWorkspace::buildPaymentPayload(
            $workspace,
            [
                'operation' => 'PAY',
                'command_id' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
                'amount' => '120.00',
                'movement_date' => '2026-10-08',
                'method' => 'TRANSFERENCIA',
                'bank' => 'Banc prova',
                'reference' => 'UC004-E2E-TRANSFER-001',
                'is_installment' => false,
                'is_claim' => false,
            ],
            'gestio-test'
        );

        Assert::same($invoice['uuid_factura'], $payload['allocations'][0]['uuid_factura']);
        Assert::same('INVOICE_PAYMENT', $payload['allocations'][0]['allocation_type']);

        $payment = RegisterPaymentTest::paymentServiceFor($db)->registerPayment($payload);
        Assert::same(true, $payment['ok']);

        $after = $query->view($actor, (string) $invoice['uuid_factura']);
        $afterWorkspace = \SifPaymentWorkspace::projectInvoiceView($after);

        Assert::same($invoice['uuid_factura'], $afterWorkspace['invoice']['uuid_factura']);
        Assert::same('PAID', $afterWorkspace['financial']['status']);
        Assert::same('0.00', $afterWorkspace['financial']['outstanding']);
        Assert::same(1, count($afterWorkspace['payments']));

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT LAST_FISCAL_ORDER FROM fiscal_chain_state WHERE ID = 1')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
    }
}
