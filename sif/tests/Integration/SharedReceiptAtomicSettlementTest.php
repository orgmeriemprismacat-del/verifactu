<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\GroupInvoiceCommercialStager;
use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

/**
 * Uses ONLY sif_test* with migrations. Synthetic provider owner evidence is
 * injected explicitly; it is not inferred from the GROUP fiscal recipient.
 */
final class SharedReceiptAtomicSettlementTest
{
    public function testThreeFractionsHaveThreeF1AndOneChargeEachWithoutDuplicates(): void
    {
        $db = TestDatabase::fresh();
        [$operation, $billing] = $this->stageGroup($db);
        $owner = $this->testVerifiedOwner();
        $issued = [];
        foreach ([80, 60, 60] as $index => $amount) {
            $dsOrder = 'TESTGROUP' . ($index + 1) . '950';
            $this->signedReceipt($db, $operation, $dsOrder, $amount . '.00', $index);
            $result = IssueInvoiceTest::serviceFor($db)->settleSharedConfirmedReceipt(
                $operation, $dsOrder, $billing, $owner
            );
            Assert::same(false, $result['idempotency_reused']);
            Assert::same(true, $result['ok']);
            Assert::matchesRegularExpression('/^[a-f0-9-]{36}$/', $result['new_invoice_uuid']);
            Assert::same(1, count($result['invoice_allocations']));
            $replayed = IssueInvoiceTest::serviceFor($db)->settleSharedConfirmedReceipt(
                $operation, $dsOrder, $billing, $owner
            );
            Assert::same(true, $replayed['idempotency_reused']);
            Assert::same($result['uuid_payment'], $replayed['uuid_payment']);
            Assert::same($result['new_invoice_uuid'], $replayed['new_invoice_uuid']);
            $issued[] = $result['new_invoice_uuid'];
        }
        Assert::same(3, count(array_unique($issued)));
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(6, (int) $db->query("SELECT COUNT(*) FROM enrollment_fund_movement
            WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'")->fetchColumn());
        Assert::same(6, (int) $db->query('SELECT COUNT(*) FROM shared_receipt_fund_ownership')->fetchColumn());
        Assert::same(6, (int) $db->query('SELECT COUNT(*) FROM operation_line_invoice_link')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT LAST_FISCAL_ORDER FROM fiscal_chain_state')->fetchColumn());
    }

    public function testUnverifiedOwnershipRollsBackInvoiceNumberPaymentAndFunds(): void
    {
        $db = TestDatabase::fresh();
        [$operation, $billing] = $this->stageGroup($db);
        $this->signedReceipt($db, $operation, 'TESTGROUPBAD950', '80.00', 0);
        Assert::throws(SifException::class, static fn () =>
            IssueInvoiceTest::serviceFor($db)->settleSharedConfirmedReceipt(
                $operation, 'TESTGROUPBAD950', $billing,
                static fn (): array => []
            ), 409
        );
        foreach (['factura', 'factura_registres', 'payment_transaction',
                  'payment_allocation', 'enrollment_fund_movement',
                  'operation_line_invoice_link', 'fiscal_queue'] as $table) {
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
        }
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM fiscal_sequence WHERE TIPUS_SERIE = 'A'"
        )->fetchColumn());
    }

    private function stageGroup(\PDO $db): array
    {
        $snapshot = [
            'payment' => ['idpag' => 950],
            'responsible' => [
                'NOM' => 'Responsable', 'COGNOMS' => 'Grup',
                'DNI' => '44444444G', 'CORREU' => 'resp@example.test',
                'ADRECA' => 'Carrer Grup 4',
                'Codi_Postal' => '08004', 'Poblacio' => 'Barcelona',
            ],
            'items' => [],
        ];
        foreach ([751 => 'Anna', 752 => 'Biel'] as $id => $name) {
            $snapshot['items'][] = [
                'inscription' => [
                    'ID' => $id, 'IDPAG' => 950, 'ANY' => 2026, 'MES' => '06',
                    'CURS' => 'COM', 'Grup' => 'A', 'TIPUS_INSC' => 'G',
                    'NOM' => $name, 'COGNOMS' => 'Participant',
                    'DNI' => $id === 751 ? '11111111A' : '22222222B',
                    'CORREU' => strtolower($name) . '@example.test',
                    'A_PAGAR' => $id === 751 ? '120.00' : '80.00',
                    'TOTAL' => $id === 751 ? '120.00' : '80.00',
                    'PAGAMENT' => '0.00',
                ],
                'course' => ['NOM_CURS' => 'Comunicacio assertiva'],
            ];
        }
        $base = (new LegacyGroupInvoicePayloadBuilder())->build($snapshot);
        $db->beginTransaction();
        try {
            $staged = (new GroupInvoiceCommercialStager(new UuidGenerator()))
                ->stageAndEnrich($db, $snapshot, $base, 950);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return [(string) $staged['uuid_operation'], $base['billing']];
    }

    private function signedReceipt(
        \PDO $db,
        string $uuidOperation,
        string $dsOrder,
        string $amount,
        int $index
    ): void {
        (new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(), new UuidGenerator()
        ))->create($db, [
            'ds_order' => $dsOrder, 'idpag' => 950,
            'source_type' => 'GRUP',
            'source_id' => 'IDPAG:950|PAID_BEFORE:' . [0, 8000, 14000][$index],
            'expected_amount' => $amount,
            'currency' => 'EUR', 'terminal' => '1',
            'snapshot' => [
                'operation' => ['uuid' => $uuidOperation],
                'payment' => ['idpag' => 950, 'amount' => $amount],
            ],
        ]);
        (new RedsysNotificationRepository())->recordReceived(
            $db, $dsOrder, 950, $amount, '0000', true,
            ['source' => 'test-signed-receipt'], 'VALIDATED'
        );
    }

    private function testVerifiedOwner(): callable
    {
        // Unit-test-only authenticated origin: production MUST resolve payer
        // and ownership evidence from its separate approved source.
        return static fn (\PDO $db, array $route, array $coverage): array => [
            'payer' => ['type' => 'PERSON', 'ref' => 'verified:test:950'],
            'owners' => [
                751 => ['type' => 'PERSON', 'ref' => 'verified:test:950',
                    'ownership_basis' => 'DIRECT', 'evidence_ref' => null],
                752 => ['type' => 'PERSON', 'ref' => 'verified:test:950',
                    'ownership_basis' => 'DIRECT', 'evidence_ref' => null],
            ],
        ];
    }
}
