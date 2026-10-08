<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysGroupEvidenceVerifier;
use Prisma\Sif\Service\RedsysGroupInvoiceService;
use Prisma\Sif\Service\RedsysGroupPaymentIntentService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysGroupEvidenceVerifierTest
{
    public function testVerifiesCompleteGroupCommercialAndLegacyEvidence(): void
    {
        [$db, $legacy, $result] = $this->completeEvidence();

        $evidence = (new RedsysGroupEvidenceVerifier())->verify(
            $db,
            $legacy,
            '9500EVID001'
        );

        Assert::same(true, $evidence['ok']);
        Assert::same([], $evidence['failed']);
        Assert::same('200.00', $evidence['amount']);
        Assert::same([751, 752], $evidence['inscription_ids']);
        Assert::same(2, $evidence['participant_count']);
        Assert::same(2, $evidence['commercial_line_count']);
        Assert::same($result['uuid_factura'], $evidence['uuid_factura']);
        Assert::same($result['uuid_payment'], $evidence['uuid_payment']);
        Assert::same(true, $evidence['checks']['commercial_operation_linked']);
        Assert::same(true, $evidence['checks']['commercial_parties_complete']);
        Assert::same(true, $evidence['checks']['commercial_lines_complete']);
        Assert::same(true, $evidence['checks']['legacy_inscriptions_paid']);
        Assert::same(true, $evidence['checks']['legacy_morosity_state_closed']);

        $encoded = (string) json_encode($evidence);
        Assert::same(false, str_contains($encoded, 'resp@example.test'));
        Assert::same(false, str_contains($encoded, '44444444G'));
        Assert::same(false, str_contains($encoded, '11111111A'));
    }

    public function testFailsClosedWhenCommercialLinksAreMissing(): void
    {
        [$db, $legacy] = $this->completeEvidence();
        $db->exec('DELETE FROM operation_line_invoice_link');

        $evidence = (new RedsysGroupEvidenceVerifier())->verify(
            $db,
            $legacy,
            '9500EVID001'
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

    public function testFailsClosedWhenLegacyStillLooksUnpaid(): void
    {
        [$db] = $this->completeEvidence();
        $legacy = new RedsysGroupEvidenceLegacyPdo([
            $this->legacyRow(751, '120.00', '0.00', '', 'M', 'no marker'),
            $this->legacyRow(752, '80.00', '0.00', '', '1', 'no marker'),
        ]);

        $evidence = (new RedsysGroupEvidenceVerifier())->verify(
            $db,
            $legacy,
            '9500EVID001'
        );

        Assert::same(false, $evidence['ok']);
        Assert::same(
            true,
            in_array('legacy_inscriptions_paid', $evidence['failed'], true)
        );
        Assert::same(
            true,
            in_array('legacy_invoice_marker_present', $evidence['failed'], true)
        );
        Assert::same(
            true,
            in_array('legacy_morosity_state_closed', $evidence['failed'], true)
        );
    }

    private function completeEvidence(): array
    {
        $db = TestDatabase::fresh();
        $notifications = new RedsysNotificationRepository();
        $generic = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $intent = (new RedsysGroupPaymentIntentService($generic))->create($db, [
            'ds_order' => '9500EVID001',
            'idpag' => 950,
            'source_type' => 'GRUP',
            'source_id' => '950',
            'expected_amount' => '200.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'created_by' => 'uc016-evidence-test',
            'snapshot' => $this->snapshot(),
        ]);
        $storedSnapshot = json_decode(
            (string) $db->query(
                "SELECT SNAPSHOT_JSON
                 FROM redsys_payment_intent
                 WHERE DS_ORDER='9500EVID001'"
            )->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        $notification = $notifications->recordReceived(
            $db,
            '9500EVID001',
            950,
            '200.00',
            '0000',
            true,
            [
                'source' => 'uc016-evidence-test',
                'currency_code' => '978',
                'terminal' => '1',
                'signature_version' => 'HMAC_SHA256_V1',
                'payload_hash' => str_repeat('d', 64),
            ],
            'VALIDATED'
        );

        $service = new RedsysGroupInvoiceService(
            $notifications,
            new LegacyGroupSnapshotRepository(),
            new LegacyGroupInvoicePayloadBuilder(),
            new RedsysInvoicePayloadBuilder($notifications),
            IssueInvoiceTest::serviceFor($db)
        );
        $result = $service->issueFromIntentSnapshot(
            $db,
            '9500EVID001',
            $storedSnapshot
        );

        $queueResult = $result;
        $queueResult['legacy_sync_executed'] = true;
        $queueJson = json_encode(
            $queueResult,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        if ($queueJson === false) {
            Assert::fail('Could not encode GRUP callback result');
        }

        $db->prepare(
            "INSERT INTO redsys_callback_queue (
                UUID_JOB, NOTIFICATION_ID, UUID_INTENT, STATUS, ATTEMPTS,
                RESULT_JSON, UUID_FACTURA, UUID_PAYMENT, PROCESSED_AT
             ) VALUES (?, ?, ?, 'PROCESSED', 1, ?, ?, ?, NOW())"
        )->execute([
            '33333333-3333-4333-8333-333333333333',
            (int) $notification['notification_id'],
            (string) $intent['uuid_intent'],
            $queueJson,
            $result['uuid_factura'],
            $result['uuid_payment'],
        ]);

        $legacy = new RedsysGroupEvidenceLegacyPdo([
            $this->legacyRow(
                751,
                '120.00',
                '120.00',
                '2026-10-08 12:00:00',
                '1',
                'SIF ' . $result['uuid_factura']
            ),
            $this->legacyRow(
                752,
                '80.00',
                '80.00',
                '2026-10-08 12:00:00',
                '1',
                'SIF ' . $result['uuid_factura']
            ),
        ]);

        return [$db, $legacy, $result];
    }

    private function snapshot(): array
    {
        return [
            'responsible' => [
                'NOM' => 'Responsable',
                'COGNOMS' => 'Grup',
                'DNI' => '44444444G',
                'CORREU' => 'resp@example.test',
                'ADRECA' => 'Carrer Grup 4',
                'Codi_Postal' => '08004',
                'Poblacio' => 'Barcelona',
            ],
            'billing' => [
                'name' => 'Responsable Grup',
                'nif' => '44444444G',
                'email' => 'resp@example.test',
                'address' => 'Carrer Grup 4',
                'cp' => '08004',
                'city' => 'Barcelona',
                'country' => 'ES',
            ],
            'payment' => [
                'idpag' => 950,
                'amount' => '200.00',
                'paid_before' => '0.00',
            ],
            'items' => [
                $this->item(1, 751, 'Anna', '11111111A', '120.00'),
                $this->item(2, 752, 'Biel', '22222222B', '80.00'),
            ],
        ];
    }

    private function item(
        int $ordinal,
        int $id,
        string $name,
        string $dni,
        string $amount
    ): array {
        return [
            'ordinal' => $ordinal,
            'inscription' => [
                'ID' => $id,
                'IDPAG' => 950,
                'ANY' => 2026,
                'MES' => '06',
                'CURS' => 'COM',
                'Grup' => 'A',
                'TIPUS_INSC' => 'G',
                'NOM' => $name,
                'COGNOMS' => 'Participant',
                'DNI' => $dni,
                'CORREU' => strtolower($name) . '@example.test',
                'FACTURA_RELACIONADA' => null,
                'A_PAGAR' => $amount,
                'TOTAL' => $amount,
                'IMPORT_BASE' => $amount,
                'DESC_IMPORT' => '0.00',
                'PAGAMENT' => '0.00',
            ],
            'course' => [
                'NOM_CURS' => 'Comunicacio assertiva',
            ],
        ];
    }

    private function legacyRow(
        int $id,
        string $total,
        string $paid,
        string $date,
        string $state,
        string $observations
    ): array {
        return [
            'ID' => $id,
            'A_PAGAR' => $total,
            'PAGAMENT' => $paid,
            'DATA_PAG' => $date,
            'INSC_CURS' => $state,
            'OBSERVACIONS' => $observations,
        ];
    }
}

final class RedsysGroupEvidenceLegacyPdo extends \PDO
{
    public function __construct(private array $rows)
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new RedsysGroupEvidenceLegacyStatement($this->rows);
    }
}

final class RedsysGroupEvidenceLegacyStatement extends \PDOStatement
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
