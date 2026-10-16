<?php

namespace Prisma\Sif\Repository;

final class RedsysPaymentIntentRepository
{
    public function findByDsOrder(\PDO $db, string $dsOrder, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM redsys_payment_intent WHERE DS_ORDER = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$dsOrder]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function findByUuid(\PDO $db, string $uuidIntent, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM redsys_payment_intent WHERE UUID_INTENT = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$uuidIntent]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * Returns every still-unnotified intent for one commercial source.
     *
     * The caller must serialize creation when this is used as an idempotency
     * guard; otherwise two concurrent requests could both observe zero rows.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findUnnotifiedBySource(
        \PDO $db,
        string $sourceType,
        string $sourceId,
        bool $excludeVerifiedRetired = false,
        ?int $idpag = null,
        bool $forUpdate = false
    ): array {
        return $this->findUnnotified($db, $sourceType, $sourceId, $idpag, $excludeVerifiedRetired, $forUpdate);
    }

    /** Shared recovery must inspect all receipt states for this IDPAG. */
    public function findUnnotifiedByIdpag(
        \PDO $db, string $sourceType, int $idpag,
        bool $excludeVerifiedRetired = false, bool $forUpdate = false
    ): array {
        if ($idpag <= 0) throw new \InvalidArgumentException('Positive shared IDPAG required');
        return $this->findUnnotified($db, $sourceType, null, $idpag, $excludeVerifiedRetired, $forUpdate);
    }

    private function findUnnotified(
        \PDO $db, string $sourceType, ?string $sourceId, ?int $idpag,
        bool $excludeVerifiedRetired, bool $forUpdate
    ): array {
        $where = 'i.SOURCE_TYPE = ?';
        $params = [$sourceType];
        if ($sourceId !== null) { $where .= ' AND i.SOURCE_ID = ?'; $params[] = $sourceId; }
        if ($idpag !== null) { $where .= ' AND i.IDPAG = ?'; $params[] = $idpag; }
        $retired = $excludeVerifiedRetired ? " AND NOT EXISTS (
            SELECT 1 FROM redsys_verified_intent_retirement r
            WHERE r.UUID_INTENT = i.UUID_INTENT
              AND BINARY r.DS_ORDER = BINARY i.DS_ORDER
              AND r.IDPAG = i.IDPAG AND r.SOURCE_TYPE = i.SOURCE_TYPE
              AND r.SOURCE_ID = i.SOURCE_ID
              AND r.SNAPSHOT_SHA256 = SHA2(i.SNAPSHOT_JSON, 256)
              AND i.STATUS = 'CANCELLED'
        )" : '';
        try {
            $stmt = $db->prepare("SELECT i.* FROM redsys_payment_intent i
                LEFT JOIN redsys_notifications n ON n.DS_ORDER = i.DS_ORDER
                WHERE {$where} AND n.ID IS NULL{$retired}
                ORDER BY i.DS_ORDER LIMIT 2" . ($forUpdate ? ' FOR UPDATE' : ''));
            $stmt->execute($params);
            return $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        } catch (\PDOException $error) {
            // Missing additive retirement schema preserves the original block.
            // Never swallow a connection, permission or unrelated SQL failure.
            if (!$excludeVerifiedRetired || (string) ($error->errorInfo[0] ?? '') !== '42S02'
                || (int) ($error->errorInfo[1] ?? 0) !== 1146) throw $error;
            return $this->findUnnotified($db, $sourceType, $sourceId, $idpag, false, $forUpdate);
        }
    }

    public function hasValidatedNotificationForSource(
        \PDO $db,
        string $sourceType,
        string $sourceId
    ): bool {
        $stmt = $db->prepare(
            "SELECT 1
             FROM redsys_payment_intent i
             INNER JOIN redsys_notifications n ON n.DS_ORDER = i.DS_ORDER
             WHERE i.SOURCE_TYPE = ?
               AND i.SOURCE_ID = ?
               AND n.STATUS = 'VALIDATED'
             LIMIT 1"
        );
        $stmt->execute([$sourceType, $sourceId]);

        return $stmt->fetchColumn() !== false;
    }

    public function markReviewByDsOrder(\PDO $db, string $dsOrder): void
    {
        $stmt = $db->prepare("UPDATE redsys_payment_intent SET STATUS = 'REVIEW' WHERE DS_ORDER = ?");
        $stmt->execute([$dsOrder]);
        if ($stmt->rowCount() > 1) {
            throw new \RuntimeException('Multiple Redsys intents updated for one DS_ORDER');
        }
    }

    public function insert(\PDO $db, array $intent): array
    {
        $db->prepare(
            'INSERT INTO redsys_payment_intent (
                UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, SOURCE_ID,
                EXPECTED_AMOUNT, CURRENCY, TERMINAL, SNAPSHOT_JSON,
                STATUS, CREATED_BY, EXPIRES_AT
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $intent['uuid_intent'],
            $intent['ds_order'],
            $intent['idpag'],
            $intent['source_type'],
            $intent['source_id'],
            $intent['expected_amount'],
            $intent['currency'],
            $intent['terminal'],
            $intent['snapshot_json'],
            $intent['status'],
            $intent['created_by'],
            $intent['expires_at'],
        ]);

        return [
            'uuid_intent' => $intent['uuid_intent'],
            'ds_order' => $intent['ds_order'],
            'status' => $intent['status'],
            'idempotency_reused' => false,
        ];
    }
}
