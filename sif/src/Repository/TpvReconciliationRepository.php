<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\UuidGenerator;

final class TpvReconciliationRepository
{
    public function __construct(private UuidGenerator $uuidGenerator)
    {
    }

    public function findRunByIdempotencyKey(
        \PDO $db,
        string $idempotencyKey,
        bool $forUpdate = false
    ): ?array {
        $sql = 'SELECT * FROM reconciliation_run WHERE IDEMPOTENCY_KEY = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$idempotencyKey]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    public function createRun(
        \PDO $db,
        string $inputHash,
        string $idempotencyKey,
        string $actorId,
        string $correlationId
    ): array {
        $uuid = $this->uuidGenerator->generate();

        $db->prepare(
            "INSERT INTO reconciliation_run (
                UUID_RUN, RECONCILIATION_TYPE, SOURCE_SYSTEM, INPUT_HASH,
                IDEMPOTENCY_KEY, STATUS, STARTED_BY, CORRELATION_ID, STARTED_AT
             ) VALUES (?, 'TPV_FILE', 'REDSYS', ?, ?, 'RUNNING', ?, ?, NOW(6))"
        )->execute([
            $uuid,
            $inputHash,
            $idempotencyKey,
            $actorId,
            $correlationId,
        ]);

        return [
            'uuid_run' => $uuid,
            'status' => 'RUNNING',
        ];
    }

    public function finishRun(\PDO $db, string $uuidRun, array $summary): void
    {
        $json = json_encode(
            $summary,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );

        $db->prepare(
            "UPDATE reconciliation_run
             SET STATUS = 'COMPLETED', FINISHED_AT = NOW(6), SUMMARY_JSON = ?
             WHERE UUID_RUN = ?"
        )->execute([$json, $uuidRun]);
    }

    public function findRedsysNotificationByOrder(
        \PDO $db,
        string $dsOrder
    ): ?array {
        $stmt = $db->prepare(
            'SELECT ID, DS_ORDER, IDPAG, IMPORT, RESPONSE_CODE, STATUS,
                    SIGNATURE_VALID, SIGNATURE_VERSION, PAYLOAD_HASH, CREATED_AT, UPDATED_AT
             FROM redsys_notifications
             WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?
             LIMIT 1'
        );
        $stmt->execute([$dsOrder, $dsOrder]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /**
     * Signed ingress evidence is NOT a confirmed payment. May be an old V1
     * order or a contradicting Redsys notification. Never join it directly
     * into invoice settlement, only expose it for authorized file review.
     */
    public function findSignedEvidenceByOrder(\PDO $db, string $dsOrder): array
    {
        $stmt = $db->prepare(
            'SELECT PAYLOAD_HASH, IMPORT, RESPONSE_CODE, SIGNATURE_VERSION, STATUS
             FROM redsys_signed_callback_evidence
             WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?
             ORDER BY ID ASC LIMIT 51'
        );
        $stmt->execute([$dsOrder, $dsOrder]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        return is_array($rows) ? $rows : [];
    }

    public function findPaymentsByOrder(\PDO $db, string $dsOrder): array
    {
        $stmt = $db->prepare(
            'SELECT UUID_PAYMENT, TIPUS_MOVIMENT, METODE, SOURCE_CHANNEL,
                    IMPORT, DATA_MOVIMENT, DS_ORDER, IDPAG, ESTAT
             FROM payment_transaction
             WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?
             ORDER BY ID ASC'
        );
        $stmt->execute([$dsOrder, $dsOrder]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return is_array($rows) ? $rows : [];
    }

    public function findAllocationsForPayment(
        \PDO $db,
        string $uuidPayment
    ): array {
        $stmt = $db->prepare(
            'SELECT pa.UUID_FACTURA, pa.IMPORT_ASSIGNAT, pa.TIPUS_ASSIGNACIO,
                    f.NUM_VISIBLE, f.EMESA_ABANS_COBRAMENT, f.ESTAT_COBRAMENT
             FROM payment_allocation pa
             JOIN factura f ON f.UUID_FACTURA = pa.UUID_FACTURA
             WHERE pa.UUID_PAYMENT = ?
             ORDER BY pa.ID ASC'
        );
        $stmt->execute([$uuidPayment]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return is_array($rows) ? $rows : [];
    }

    public function appendItem(
        \PDO $db,
        string $uuidRun,
        array $item
    ): string {
        $uuid = $this->uuidGenerator->generate();
        $differenceJson = isset($item['difference'])
            ? json_encode(
                $item['difference'],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            )
            : null;

        $db->prepare(
            'INSERT INTO reconciliation_item (
                UUID_ITEM, UUID_RUN, ITEM_TYPE, SOURCE_REFERENCE,
                UUID_FACTURA, UUID_PAYMENT, RESULT, DIFFERENCE_CODE,
                DIFFERENCE_JSON, RESOLUTION_STATUS, RESOLUTION_ACTION
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $uuid,
            $uuidRun,
            (string) ($item['item_type'] ?? 'TPV_MOVEMENT'),
            $item['source_reference'] ?? null,
            $item['uuid_factura'] ?? null,
            $item['uuid_payment'] ?? null,
            (string) $item['result'],
            $item['difference_code'] ?? null,
            $differenceJson,
            (string) ($item['resolution_status'] ?? 'PENDING'),
            $item['resolution_action'] ?? null,
        ]);

        return $uuid;
    }

    public function findItems(\PDO $db, string $uuidRun): array
    {
        $stmt = $db->prepare(
            'SELECT UUID_ITEM, ITEM_TYPE, SOURCE_REFERENCE, UUID_FACTURA,
                    UUID_PAYMENT, RESULT, DIFFERENCE_CODE, DIFFERENCE_JSON,
                    RESOLUTION_STATUS, RESOLUTION_ACTION, CREATED_AT
             FROM reconciliation_item
             WHERE UUID_RUN = ?
             ORDER BY ID ASC'
        );
        $stmt->execute([$uuidRun]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        return is_array($rows) ? $rows : [];
    }
}
