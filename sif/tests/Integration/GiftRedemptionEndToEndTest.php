<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CommercialEntitlementRepository;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Service\GiftEnrollmentStager;
use Prisma\Sif\Service\GiftEntitlementIssuerService;
use Prisma\Sif\Service\GiftRedemptionOrchestrator;
use Prisma\Sif\Service\GiftRedemptionService;
use Prisma\Sif\Service\GiftRedemptionTrustedContextResolver;
use Prisma\Sif\Service\LegacyGiftUsageReconciler;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\GiftDestinationCatalogFixture;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class GiftRedemptionEndToEndTest
{
    public function testPaidGiftToRedeemedEnrollmentIsTraceableAndReplaySafe(): void
    {
        $db = TestDatabase::fresh();
        $this->createLegacyTables($db);
        GiftDestinationCatalogFixture::create($db, 'COURSE-E2E', 2026, '09');

        $giftCode = 'GIFT-E2E-SECRET-001';
        $gift = [
            'ID' => 177,
            'CODI' => $giftCode,
            'IMPORT' => '120.00',
            'FACT_REL' => 987,
            'USAT' => null,
            'CCURS' => 'COURSE-E2E',
            'NOM_CURS' => 'Curs E2E regal',
        ];
        $this->insertLegacyGift($db, $gift);

        $purchaseEvidence = $this->createPaidGiftEvidence($db, $gift);

        $entitlements = new CommercialEntitlementRepository(new UuidGenerator());
        $issued = (new GiftEntitlementIssuerService(
            new UuidGenerator(),
            $entitlements
        ))->issue(
            $db,
            $gift,
            [
                'uuid_factura' => $purchaseEvidence['uuid_factura'],
                'uuid_payment' => $purchaseEvidence['uuid_payment'],
            ],
            'ORDER-GIFT-E2E-177',
            'REDSYS',
            'gift-e2e-test'
        );

        Assert::same('UNCLAIMED', $issued['holder_state']);
        Assert::same('ACTIVE', $issued['status']);

        $this->insertLegacyEnrollment(
            $db,
            501,
            2026,
            '09',
            'COURSE-E2E',
            '12.345.678-z',
            'Persona',
            'Regal E2E',
            987,
            $giftCode,
            9001
        );

        $chargesBefore = (int) $db->query(
            "SELECT COUNT(*) FROM payment_transaction
             WHERE TIPUS_MOVIMENT='CHARGE'"
        )->fetchColumn();

        $orchestrator = new GiftRedemptionOrchestrator(
            new GiftRedemptionTrustedContextResolver($entitlements),
            new GiftEnrollmentStager(new UuidGenerator(), $entitlements),
            new GiftRedemptionService(
                $entitlements,
                new EnrollmentFundMovementRepository(new UuidGenerator())
            ),
            new LegacyGiftUsageReconciler()
        );

        $first = $orchestrator->execute(
            $db,
            $db,
            501,
            $giftCode,
            'WEB',
            'UC018-E2E-FIRST',
            'gift-e2e-actor'
        );

        $second = $orchestrator->execute(
            $db,
            $db,
            501,
            $giftCode,
            'WEB',
            'UC018-E2E-REPLAY',
            'gift-e2e-actor'
        );

        Assert::same('CONSUMED', $first['redemption']['status']);
        // The stager reserves with the same stable redemption key. The
        // redemption step therefore legitimately reuses that reservation even
        // on the first end-to-end execution; persisted event/movement counts
        // below prove that the actual consumption happens exactly once.
        Assert::same(true, $first['redemption']['idempotency_reused']);
        Assert::same('RECONCILED', $first['legacy_reconciliation']['status']);
        Assert::same(false, $first['legacy_reconciliation']['idempotency_reused']);

        Assert::same('CONSUMED', $second['redemption']['status']);
        Assert::same(true, $second['redemption']['idempotency_reused']);
        Assert::same('RECONCILED', $second['legacy_reconciliation']['status']);
        Assert::same(true, $second['legacy_reconciliation']['idempotency_reused']);

        Assert::same(
            $first['stage']['uuid_operation'],
            $second['stage']['uuid_operation']
        );
        Assert::same(
            $first['redemption']['fund_movement_uuid'],
            $second['redemption']['fund_movement_uuid']
        );

        $canonicalHolder = 'person:id:' . hash('sha256', '12345678Z');
        $entitlement = $db->query(
            "SELECT HOLDER_PARTY_KEY, STATUS, CONSUMED_UUID_OPERATION
             FROM commercial_entitlement
             WHERE ENTITLEMENT_TYPE='GIFT'"
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same($canonicalHolder, (string) $entitlement['HOLDER_PARTY_KEY']);
        Assert::same('CONSUMED', (string) $entitlement['STATUS']);
        Assert::same(
            (string) $first['stage']['uuid_operation'],
            (string) $entitlement['CONSUMED_UUID_OPERATION']
        );

        Assert::same(
            501,
            (int) $db->query(
                "SELECT USAT FROM regal WHERE ID=177"
            )->fetchColumn()
        );

        $destination = $db->prepare(
            "SELECT SOURCE_TYPE, SOURCE_ID, STATUS, CLASSIFICATION,
                    CLASSIFICATION_REASON, GROSS_AMOUNT,
                    DISCOUNT_AMOUNT, NET_AMOUNT
             FROM commercial_operation
             WHERE UUID_OPERATION = ?"
        );
        $destination->execute([(string) $first['stage']['uuid_operation']]);
        $destinationRow = $destination->fetch(\PDO::FETCH_ASSOC);

        Assert::same('INSCRIPCIO', (string) $destinationRow['SOURCE_TYPE']);
        Assert::same('501', (string) $destinationRow['SOURCE_ID']);
        Assert::same('COMPLETED', (string) $destinationRow['STATUS']);
        Assert::same('NON_BILLABLE', (string) $destinationRow['CLASSIFICATION']);
        Assert::same(
            'GIFT_REDEMPTION',
            (string) $destinationRow['CLASSIFICATION_REASON']
        );
        Assert::same('120.00', (string) $destinationRow['GROSS_AMOUNT']);
        Assert::same('120.00', (string) $destinationRow['DISCOUNT_AMOUNT']);
        Assert::same('0.00', (string) $destinationRow['NET_AMOUNT']);

        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM enrollment_fund_movement
                 WHERE MOVEMENT_TYPE='COMPENSATION_ALLOCATION'"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM commercial_entitlement_event
                 WHERE ACTION='CLAIM'"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM commercial_entitlement_event
                 WHERE ACTION='RESERVE'"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM commercial_entitlement_event
                 WHERE ACTION='CONSUME'"
            )->fetchColumn()
        );
        Assert::same(
            $chargesBefore,
            (int) $db->query(
                "SELECT COUNT(*) FROM payment_transaction
                 WHERE TIPUS_MOVIMENT='CHARGE'"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM commercial_operation
                 WHERE OPERATION_TYPE='GIFT_PURCHASE'
                   AND SOURCE_TYPE='REGAL'
                   AND SOURCE_ID='177'"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM commercial_operation
                 WHERE OPERATION_TYPE='ENROLLMENT'
                   AND SOURCE_TYPE='INSCRIPCIO'
                   AND SOURCE_ID='501'"
            )->fetchColumn()
        );

        // Historical internal mail correction after an actual consumed gift.
        $outbox = new \Prisma\Sif\Repository\NotificationOutboxRepository(new UuidGenerator());
        $bundle = new \Prisma\Sif\Service\GiftRedemptionNotificationBundleService($outbox);
        $recovery = new \Prisma\Sif\Service\GiftHistoricalNotificationRecoveryService(
            $outbox, new \Prisma\Sif\Repository\SifAuditEventRepository()
        );
        $firstMail = $bundle->enqueue($db, $db, 501, $first);
        $ids = array_column($firstMail['notifications'], 'uuid_notification', 'message_code');
        $code = 'GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY';
        $oldUuid = $ids[$code];
        $oldHash = hash('sha256', 'inscripcions@prisma.cat');
        $currentHash = hash('sha256', 'inscripcions@formacio.prisma.cat');
        // Fixture simulates a pre-policy row, not a production hash update.
        $setOld = $db->prepare('UPDATE notification_outbox SET RECIPIENT_HASH = ? WHERE UUID_NOTIFICATION = ?');
        $setOld->execute([$oldHash, $oldUuid]);
        $auditCount = (int) $db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn();
        $evidence = hash('sha256', 'synthetic-reviewed-evidence');
        Assert::throws(\Prisma\Sif\Exception\SifException::class, function () use ($recovery, $db, $oldUuid, $evidence): void {
            $recovery->recover($db, $db, $oldUuid, 'qa-reviewer', $evidence, 'production', true);
        }, 422);
        // Ambiguous legacy USAT link must fail even when the expected gift exists.
        $db->exec("INSERT INTO regal (ID, CODI, IMPORT, FACT_REL, USAT)
            VALUES (178, 'GIFT-DUPLICATE-FIXTURE', 120.00, 987, 501)");
        Assert::throws(\Prisma\Sif\Exception\SifException::class, function () use ($recovery, $db, $oldUuid, $evidence): void {
            $recovery->recover($db, $db, $oldUuid, 'qa-reviewer', $evidence, 'test', true);
        }, 409);
        $db->exec('DELETE FROM regal WHERE ID = 178');
        Assert::same(6, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());

        $preview = $recovery->recover($db, $db, $oldUuid, 'qa-reviewer', $evidence, 'test');
        Assert::same('ELIGIBLE_FOR_REVIEWED_RECOVERY', $preview['status']);
        Assert::same(false, $preview['applied']);
        Assert::same(6, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
        Assert::same($auditCount, (int) $db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn());

        $corrected = $recovery->recover($db, $db, $oldUuid, 'qa-reviewer', $evidence, 'test', true);
        Assert::same(true, $corrected['applied']);
        Assert::same('PENDING', $corrected['status']);
        Assert::same(false, $corrected['uuid_notification'] === $oldUuid);
        $replacementUuid = $corrected['uuid_notification'];
        $again = $recovery->recover($db, $db, $oldUuid, 'qa-reviewer', $evidence, 'test', true);
        Assert::same(false, $again['applied']);
        Assert::same($replacementUuid, $again['uuid_notification']);
        Assert::same($auditCount + 1, (int) $db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn());

        $original = $db->prepare('SELECT STATUS, RECIPIENT_HASH, CANCEL_REASON FROM notification_outbox WHERE UUID_NOTIFICATION = ?');
        $original->execute([$oldUuid]);
        $row = $original->fetch(\PDO::FETCH_ASSOC);
        Assert::same('CANCELLED', $row['STATUS']);
        Assert::same($oldHash, $row['RECIPIENT_HASH']);
        Assert::same(\Prisma\Sif\Service\GiftHistoricalNotificationRecoveryService::CANCEL_REASON, $row['CANCEL_REASON']);

        $replayed = $bundle->enqueue($db, $db, 501, $second);
        $newIds = array_column($replayed['notifications'], 'uuid_notification', 'message_code');
        $ids[$code] = $replacementUuid;
        Assert::same($ids, $newIds);
        Assert::same(true, $replayed['idempotency_reused']);
        Assert::same(7, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());

        $delivery = new \Prisma\Sif\Service\NotificationOutboxDeliveryService(new UuidGenerator());
        Assert::same(false, $delivery->claim($db, $oldUuid, 'SMTP', $oldHash, $code)['should_send']);
        Assert::same(false, $delivery->claim($db, $replacementUuid)['should_send']);
        $claim = $delivery->claim($db, $replacementUuid, 'SMTP', $currentHash, $code);
        Assert::same(true, $claim['should_send']);
        $delivery->complete($db, $replacementUuid, $claim['uuid_delivery_attempt'], true);
        Assert::same(false, $delivery->claim($db, $replacementUuid, 'SMTP', $currentHash, $code)['should_send']);

        // Ambiguous pre-policy SMTP claim must not be superseded.
        $other = 'GIFT_REDEEM_SECRETARY_CONFIRMATION';
        Assert::same(true, $delivery->claim($db, $ids[$other], 'SMTP', $currentHash, $other)['should_send']);
        // Fixture simulates a historical in-flight attempt after current claim.
        $setOld->execute([$oldHash, $ids[$other]]);
        Assert::throws(\Prisma\Sif\Exception\SifException::class, function () use ($recovery, $db, $ids, $other, $evidence): void {
            $recovery->recover($db, $db, $ids[$other], 'qa-reviewer', $evidence, 'test', true);
        }, 409);
        Assert::same(7, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
        Assert::same($auditCount + 1, (int) $db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn());
        Assert::same($chargesBefore, (int) $db->query("SELECT COUNT(*) FROM payment_transaction WHERE TIPUS_MOVIMENT='CHARGE'")->fetchColumn());
        Assert::same(501, (int) $db->query('SELECT USAT FROM regal WHERE ID=177')->fetchColumn());

        // A forged successor without the corresponding audit event is never
        // claimable, even with the current address and a cancelled original.
        $orphanCode = 'GIFT_REDEEM_RESGUARD_SECONDARY';
        $orphanOriginal = $ids[$orphanCode];
        $fixture = $db->prepare("UPDATE notification_outbox SET RECIPIENT_HASH = ?,
            STATUS = 'CANCELLED', CANCELLED_AT = CURRENT_TIMESTAMP(6), CANCEL_REASON = ?
            WHERE UUID_NOTIFICATION = ?");
        $fixture->execute([
            hash('sha256', 'resguard.secretaria@prisma.cat'),
            \Prisma\Sif\Service\GiftHistoricalNotificationRecoveryService::CANCEL_REASON,
            $orphanOriginal
        ]);
        $lookup = $db->prepare('SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION = ?');
        $lookup->execute([$orphanOriginal]);
        $old = $lookup->fetch(\PDO::FETCH_ASSOC);
        $newResguardHash = hash('sha256', 'resguard.secretaria@formacio.prisma.cat');
        $orphan = $outbox->enqueue($db, [
            'idempotency_key' => $old['IDEMPOTENCY_KEY'] . '|RCPT2',
            'template_code' => $orphanCode,
            'template_version' => '1',
            'recipient_type' => 'EMAIL',
            'recipient_hash' => $newResguardHash,
            'payload' => json_decode($old['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR),
            'correlation_id' => $old['CORRELATION_ID'],
        ]);
        $attemptCount = (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn();
        Assert::throws(\Prisma\Sif\Exception\SifException::class, function () use ($delivery, $db, $orphan, $newResguardHash, $orphanCode): void {
            $delivery->claim($db, $orphan['uuid_notification'], 'SMTP', $newResguardHash, $orphanCode);
        }, 409);
        Assert::same($attemptCount, (int) $db->query('SELECT COUNT(*) FROM notification_delivery_attempt')->fetchColumn());
        Assert::same($auditCount + 1, (int) $db->query('SELECT COUNT(*) FROM sif_audit_event')->fetchColumn());
    }

    private function createLegacyTables(\PDO $db): void
    {
        $db->exec(
            'CREATE TEMPORARY TABLE regal (
                ID INT PRIMARY KEY,
                CODI VARCHAR(200) NOT NULL,
                IMPORT DECIMAL(12,2) NOT NULL,
                FACT_REL INT NULL,
                USAT INT NULL,
                CCURS VARCHAR(80) NULL,
                NOM_CURS VARCHAR(255) NULL
            )'
        );

        $db->exec(
            'CREATE TEMPORARY TABLE inscripcions (
                ID INT PRIMARY KEY,
                ANY INT NOT NULL,
                MES VARCHAR(12) NOT NULL,
                CURS VARCHAR(80) NOT NULL,
                DNI VARCHAR(30) NOT NULL,
                TIPUS_DOCUMENT VARCHAR(24) NULL,
                PAIS_EMISSOR_DOCUMENT CHAR(2) NULL,
                NOM VARCHAR(100) NOT NULL,
                COGNOMS VARCHAR(160) NOT NULL,
                A_PAGAR DECIMAL(12,2) NOT NULL,
                FACTURA_RELACIONADA INT NULL,
                pag_observacions VARCHAR(255) NULL,
                IDPAG INT NOT NULL,
                TIPUS_INSC VARCHAR(1) NOT NULL DEFAULT "I",
                OBSERVACIONS VARCHAR(255) NULL,
                CORREU VARCHAR(255) NOT NULL DEFAULT \'student@example.test\'
            )'
        );
    }

    private function insertLegacyGift(\PDO $db, array $gift): void
    {
        $statement = $db->prepare(
            'INSERT INTO regal
             (ID, CODI, IMPORT, FACT_REL, USAT, CCURS, NOM_CURS)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $gift['ID'],
            $gift['CODI'],
            $gift['IMPORT'],
            $gift['FACT_REL'],
            $gift['USAT'],
            $gift['CCURS'],
            $gift['NOM_CURS'],
        ]);
    }

    private function insertLegacyEnrollment(
        \PDO $db,
        int $id,
        int $year,
        string $month,
        string $course,
        string $dni,
        string $name,
        string $surnames,
        int $factRel,
        string $giftCode,
        int $idpag
    ): void {
        $statement = $db->prepare(
            'INSERT INTO inscripcions
             (ID, ANY, MES, CURS, DNI, NOM, COGNOMS, A_PAGAR,
              FACTURA_RELACIONADA, pag_observacions, IDPAG, OBSERVACIONS)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $statement->execute([
            $id,
            $year,
            $month,
            $course,
            $dni,
            $name,
            $surnames,
            '0.00',
            $factRel,
            $giftCode,
            $idpag,
            'CURS REGAL',
        ]);
    }

    private function createPaidGiftEvidence(\PDO $db, array $gift): array
    {
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'UC017|E2E|GIFT|INVOICE',
                'source_channel' => 'REDSYS',
                'emesa_abans_cobrament' => 1,
                'totals' => [
                    'import_base' => '120.00',
                    'taxable_base' => '120.00',
                    'total' => '120.00',
                ],
                'lines' => [[
                    'concept' => 'Curs regal E2E',
                    'detail' => 'Compra regal E2E',
                    'quantity' => '1.00',
                    'unit_price' => '120.00',
                    'base' => '120.00',
                    'import_base' => '120.00',
                    'discount_amount' => '0.00',
                    'taxable_base' => '120.00',
                    'iva_regim' => 'EXEMPT',
                    'iva_pct' => '0.00',
                    'iva_import' => '0.00',
                    'total' => '120.00',
                    'source_type' => 'REGAL',
                    'source_id' => (int) $gift['ID'],
                ]],
                'relations' => [[
                    'source_type' => 'REGAL',
                    'source_id' => (int) $gift['ID'],
                    'factura_relacionada' => (int) $gift['FACT_REL'],
                    'ds_order' => 'ORDER-GIFT-E2E-177',
                    'visible_alumne' => 0,
                ]],
            ])
        );

        $payment = RegisterPaymentTest::paymentServiceFor($db)->registerPayment([
            'idempotency_key' => 'UC017|E2E|GIFT|PAYMENT',
            'movement_type' => 'CHARGE',
            'method' => 'REDSYS',
            'source_channel' => 'WEB',
            'amount' => '120.00',
            'movement_date' => '2026-09-01 10:00:00',
            'reference' => 'ORDER-GIFT-E2E-177',
            'allocations' => [[
                'uuid_factura' => $invoice['uuid_factura'],
                'amount' => '120.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ]);

        return [
            'uuid_factura' => (string) $invoice['uuid_factura'],
            'uuid_payment' => (string) $payment['uuid_payment'],
        ];
    }
}
