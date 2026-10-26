<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\LegacyPackSnapshotRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\LegacyPackInvoicePayloadBuilder;
use Prisma\Sif\Service\PackEnrollmentFundAllocationService;
use Prisma\Sif\Service\PackPaymentNotificationService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysPackEvidenceVerifier;
use Prisma\Sif\Service\RedsysPackInvoiceService;
use Prisma\Sif\Service\RedsysPackPaymentIntentService;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysPackEvidenceVerifierTest
{
    public function testVerifiesCompletePackEvidenceWithoutExposingPersonalData(): void
    {
        [$db, $legacy, $result] = $this->completeEvidence();

        $evidence = (new RedsysPackEvidenceVerifier())->verify(
            $db,
            $legacy,
            '9100EVID001'
        );

        Assert::same(true, $evidence['ok']);
        Assert::same([], $evidence['failed']);
        Assert::same('210.00', $evidence['amount']);
        Assert::same('22222222-2222-4222-8222-222222222222', $evidence['uuid_job']);
        Assert::same('VALIDATED', $evidence['notification_status']);
        Assert::same('PROCESSED', $evidence['queue_status']);
        Assert::same('PENDING', $evidence['outbox_status']);
        Assert::same([501, 502], $evidence['inscription_ids']);
        Assert::same($result['uuid_factura'], $evidence['uuid_factura']);
        Assert::same($result['uuid_payment'], $evidence['uuid_payment']);
        Assert::same(true, trim((string) $evidence['uuid_notification']) !== '');
        Assert::same(true, trim((string) $evidence['uuid_operation']) !== '');
        Assert::same(2, $evidence['commercial_line_count']);
        Assert::same(true, $evidence['checks']['commercial_operation_linked']);
        Assert::same(true, $evidence['checks']['commercial_lines_complete']);
        Assert::same(true, $evidence['checks']['commercial_line_amount_matches_invoice']);
        Assert::same(true, $evidence['checks']['payment_identity_matches']);
        Assert::same(true, $evidence['checks']['relation_idpags_match']);

        $encoded = json_encode($evidence);
        Assert::same(false, str_contains((string) $encoded, 'maria@example.test'));
        Assert::same(false, str_contains((string) $encoded, '12345678Z'));
    }

    public function testFailsClosedWhenCommercialLineEvidenceIsMissing(): void
    {
        [$db, $legacy] = $this->completeEvidence();

        $db->exec('DELETE FROM operation_line_invoice_link');

        $evidence = (new RedsysPackEvidenceVerifier())->verify(
            $db,
            $legacy,
            '9100EVID001'
        );

        Assert::same(false, $evidence['ok']);
        Assert::same(
            true,
            in_array('commercial_lines_complete', $evidence['failed'], true)
        );
        Assert::same(
            true,
            in_array('commercial_line_amount_matches_invoice', $evidence['failed'], true)
        );
    }

    public function testRejectsCompensatingCommercialLineAmountErrors(): void
    {
        [$db, $legacy] = $this->completeEvidence();

        $lines = $db->query(
            'SELECT UUID_LINE FROM operation_line_invoice_link ORDER BY UUID_LINE'
        )->fetchAll(\PDO::FETCH_COLUMN);
        Assert::same(2, count($lines));

        $increase = $db->prepare(
            'UPDATE operation_line_invoice_link
             SET LINKED_AMOUNT = LINKED_AMOUNT + 1.00 WHERE UUID_LINE = ?'
        );
        $decrease = $db->prepare(
            'UPDATE operation_line_invoice_link
             SET LINKED_AMOUNT = LINKED_AMOUNT - 1.00 WHERE UUID_LINE = ?'
        );
        $increase->execute([$lines[0]]);
        $decrease->execute([$lines[1]]);

        // Aggregate total remains correct, but neither commercial line
        // matches its actual fiscal line. Global-only checks were insufficient.
        Assert::same(
            '210.00',
            number_format(
                (float) $db->query(
                    'SELECT SUM(LINKED_AMOUNT) FROM operation_line_invoice_link'
                )->fetchColumn(),
                2,
                '.',
                ''
            )
        );

        $evidence = (new RedsysPackEvidenceVerifier())->verify(
            $db,
            $legacy,
            '9100EVID001'
        );
        Assert::same(false, $evidence['ok']);
        Assert::same(
            false,
            $evidence['checks']['commercial_line_amount_matches_invoice']
        );
        Assert::same(
            true,
            in_array('commercial_line_amount_matches_invoice', $evidence['failed'], true)
        );
    }

    public function testFailsClosedWhenPaymentIdpagDiffersFromIntent(): void
    {
        [$db, $legacy] = $this->completeEvidence();

        $stmt = $db->prepare(
            'UPDATE payment_transaction SET IDPAG = ? WHERE DS_ORDER = ?'
        );
        $stmt->execute([911, '9100EVID001']);
        Assert::same(1, $stmt->rowCount());

        $evidence = (new RedsysPackEvidenceVerifier())->verify(
            $db,
            $legacy,
            '9100EVID001'
        );

        Assert::same(false, $evidence['ok']);
        Assert::same(false, $evidence['checks']['payment_identity_matches']);
        Assert::same(true, in_array('payment_identity_matches', $evidence['failed'], true));
    }

    public function testFailsClosedWhenPackRelationIdpagDiffersFromIntent(): void
    {
        [$db, $legacy] = $this->completeEvidence();

        $stmt = $db->prepare(
            "UPDATE fact_rels SET IDPAG = ?
             WHERE SOURCE_TYPE = 'PACK' AND DS_ORDER = ?"
        );
        $stmt->execute([911, '9100EVID001']);
        Assert::same(1, $stmt->rowCount());

        $evidence = (new RedsysPackEvidenceVerifier())->verify(
            $db,
            $legacy,
            '9100EVID001'
        );

        Assert::same(false, $evidence['ok']);
        Assert::same(false, $evidence['checks']['relation_idpags_match']);
        Assert::same(true, in_array('relation_idpags_match', $evidence['failed'], true));
    }

    public function testFailsClosedWhenPackOutboxEvidenceIsMissing(): void
    {
        [$db, $legacy] = $this->completeEvidence();

        $db->exec('DELETE FROM notification_outbox');

        $evidence = (new RedsysPackEvidenceVerifier())->verify(
            $db,
            $legacy,
            '9100EVID001'
        );

        Assert::same(false, $evidence['ok']);
        Assert::same(true, in_array('single_notification_outbox', $evidence['failed'], true));
    }

    private function completeEvidence(): array
    {
        $db = TestDatabase::fresh();
        $notifications = new RedsysNotificationRepository();

        $snapshot = [
            'pack' => [
                'ID_PACK' => 77,
                'TITOL' => 'Benestar docent',
                'CODI' => 'BDOC',
            ],
            'billing' => [
                'name' => 'Maria Exemple',
                'nif' => '12345678Z',
                'email' => 'maria@example.test',
                'address' => 'Carrer Exemple 1',
                'cp' => '08001',
                'city' => 'Barcelona',
                'province' => 'Barcelona',
                'country' => 'ES',
            ],
            'payment' => [
                'idpag' => 910,
                'amount' => '210.00',
            ],
            'items' => [
                [
                    'ordinal' => 1,
                    'inscription' => $this->inscription(501, '06', 'ABC', '120.00', '0.00', '0.00'),
                    'course' => ['NOM_CURS' => 'Gestio emocional'],
                ],
                [
                    'ordinal' => 2,
                    'inscription' => $this->inscription(502, '07', 'DEF', '120.00', '30.00', '25.00'),
                    'course' => ['NOM_CURS' => 'Mindfulness a l aula'],
                ],
            ],
        ];

        $genericIntents = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $intent = (new RedsysPackPaymentIntentService($genericIntents))->create($db, [
            'ds_order' => '9100EVID001',
            'idpag' => 910,
            'source_type' => 'PACK',
            'source_id' => '77',
            'expected_amount' => '210.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'created_by' => 'uc015-evidence-test',
            'snapshot' => $snapshot,
        ]);
        $storedSnapshot = json_decode(
            (string) $db->query(
                "SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER='9100EVID001'"
            )->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $notification = $notifications->recordReceived(
            $db,
            '9100EVID001',
            910,
            '210.00',
            '0000',
            true,
            [
                'source' => 'uc015-evidence-test',
                'currency_code' => '978',
                'terminal' => '1',
                'signature_version' => 'HMAC_SHA256_V1',
                'payload_hash' => str_repeat('a', 64),
            ],
            'VALIDATED'
        );

        $service = new RedsysPackInvoiceService(
            $notifications,
            new LegacyPackSnapshotRepository(),
            new LegacyPackInvoicePayloadBuilder(),
            new RedsysInvoicePayloadBuilder($notifications),
            IssueInvoiceTest::serviceFor($db),
            new PackPaymentNotificationService(
                new NotificationOutboxRepository(new UuidGenerator())
            ),
            new PackEnrollmentFundAllocationService(
                new EnrollmentFundMovementRepository(new UuidGenerator())
            )
        );

        $result = $service->issueFromIntentSnapshot(
            $db,
            '9100EVID001',
            $storedSnapshot
        );

        $queueResult = $result;
        $queueResult['legacy_sync_executed'] = true;
        $queueJson = json_encode(
            $queueResult,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        if ($queueJson === false) {
            Assert::fail('Could not encode callback result');
        }

        $db->prepare(
            "INSERT INTO redsys_callback_queue (
                UUID_JOB, NOTIFICATION_ID, UUID_INTENT, STATUS, ATTEMPTS,
                RESULT_JSON, UUID_FACTURA, UUID_PAYMENT, PROCESSED_AT
             ) VALUES (?, ?, ?, 'PROCESSED', 1, ?, ?, ?, NOW())"
        )->execute([
            '22222222-2222-4222-8222-222222222222',
            (int) $notification['notification_id'],
            (string) $intent['uuid_intent'],
            $queueJson,
            $result['uuid_factura'],
            $result['uuid_payment'],
        ]);

        $legacy = new RedsysPackEvidenceLegacyPdo([
            [
                'ID' => 501,
                'A_PAGAR' => '120.00',
                'PAGAMENT' => '120.00',
                'DATA_PAG' => '2026-10-01 10:00:00',
                'OBSERVACIONS' => 'SIF ' . $result['uuid_factura'],
            ],
            [
                'ID' => 502,
                'A_PAGAR' => '90.00',
                'PAGAMENT' => '90.00',
                'DATA_PAG' => '2026-10-01 10:00:00',
                'OBSERVACIONS' => 'SIF ' . $result['uuid_factura'],
            ],
        ]);

        return [$db, $legacy, $result];
    }

    private function inscription(
        int $id,
        string $month,
        string $course,
        string $base,
        string $discount,
        string $pct
    ): array {
        $total = number_format((float) $base - (float) $discount, 2, '.', '');

        return [
            'ID' => $id,
            'IDPAG' => 910,
            'ANY' => 2026,
            'MES' => $month,
            'CURS' => $course,
            'TIPUS_INSC' => 'P',
            'NOM' => 'Maria',
            'COGNOMS' => 'Exemple',
            'DNI' => '12345678Z',
            'CORREU' => 'maria@example.test',
            'ADRECA' => 'Carrer Exemple 1',
            'Codi_Postal' => '08001',
            'Poblacio' => 'Barcelona',
            'Provincia' => 'Barcelona',
            'A_PAGAR' => $total,
            'IMPORT_BASE' => $base,
            'DESC_IMPORT' => $discount,
            'DESC_PCT' => $pct,
            'TOTAL' => $total,
        ];
    }
}

final class RedsysPackEvidenceLegacyPdo extends \PDO
{
    public function __construct(private array $rows)
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new RedsysPackEvidenceLegacyStatement($this->rows);
    }
}

final class RedsysPackEvidenceLegacyStatement extends \PDOStatement
{
    public function __construct(private array $rows)
    {
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}
