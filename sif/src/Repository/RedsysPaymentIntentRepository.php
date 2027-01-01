<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class RedsysPaymentIntentRepository
{
    public function findByDsOrder(\PDO $db, string $dsOrder, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM redsys_payment_intent WHERE DS_ORDER = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        return $this->one($db, $sql, [$dsOrder]);
    }

    public function findByUuid(\PDO $db, string $uuidIntent, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM redsys_payment_intent WHERE UUID_INTENT = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        return $this->one($db, $sql, [$uuidIntent]);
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
        bool $forUpdate = false, bool $checkout = false
    ): array {
        return $this->findUnnotified($db, $sourceType, $sourceId, $idpag, $excludeVerifiedRetired, $forUpdate, $checkout);
    }

    /** Shared recovery must inspect all receipt states for this IDPAG. */
    public function findUnnotifiedByIdpag(
        \PDO $db, string $sourceType, int $idpag,
        bool $excludeVerifiedRetired = false, bool $forUpdate = false, bool $checkout = false
    ): array {
        if ($idpag <= 0) throw new \InvalidArgumentException('Positive shared IDPAG required');
        return $this->findUnnotified($db, $sourceType, null, $idpag, $excludeVerifiedRetired, $forUpdate, $checkout);
    }

    private function findUnnotified(
        \PDO $db, string $sourceType, ?string $sourceId, ?int $idpag,
        bool $excludeVerifiedRetired, bool $forUpdate, bool $checkout
    ): array {
        $where = 'i.SOURCE_TYPE = ?';
        $params = [$sourceType];
        if ($sourceId !== null) { $where .= ' AND i.SOURCE_ID = ?'; $params[] = $sourceId; }
        if ($idpag !== null) { $where .= ' AND i.IDPAG = ?'; $params[] = $idpag; }
        if ($checkout) $where .= " AND i.STATUS <> 'SUPERSEDED'";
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
            if ($stmt === false || $stmt->execute($params) !== true) {
                throw SifException::unavailable('Redsys pending intent lookup unavailable');
            }
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!is_array($rows)) {
                throw SifException::unavailable('Redsys pending intent lookup unavailable');
            }
            return $rows;
        } catch (\PDOException $error) {
            // Missing additive retirement schema preserves the original block.
            // Never swallow a connection, permission or unrelated SQL failure.
            if ($excludeVerifiedRetired && (string) ($error->errorInfo[0] ?? '') === '42S02'
                && (int) ($error->errorInfo[1] ?? 0) === 1146) {
                return $this->findUnnotified($db, $sourceType, $sourceId, $idpag, false, $forUpdate, $checkout);
            }
            throw SifException::unavailable('Redsys pending intent lookup unavailable');
        }
    }

    /** A validated receipt from ANY balance state must be settled first.
     * Call under the same commercial transaction that serializes checkout.
     */
    public function hasUnsettledValidatedByIdpag(\PDO $db, string $sourceType, int $idpag): bool
    {
        if (!$db->inTransaction() || $idpag <= 0 || !in_array($sourceType, ['PACK', 'GRUP'], true)) {
            throw SifException::conflict('Shared receipt lookup requires a locked payment obligation');
        }
        $stmt = $this->required($db,
            "SELECT 1 FROM redsys_payment_intent i
             JOIN redsys_notifications n ON n.DS_ORDER = i.DS_ORDER
             LEFT JOIN payment_transaction p ON p.DS_ORDER = i.DS_ORDER
             WHERE i.SOURCE_TYPE = ? AND i.IDPAG = ? AND n.STATUS = 'VALIDATED'
               AND (p.UUID_PAYMENT IS NULL OR NOT (p.ESTAT <=> 'CONFIRMED')
                    OR NOT (p.TIPUS_MOVIMENT <=> 'CHARGE') OR NOT (p.METODE <=> 'REDSYS')
                    OR NOT (p.IDPAG <=> i.IDPAG) OR NOT (p.IMPORT <=> i.EXPECTED_AMOUNT))
             LIMIT 1 FOR UPDATE", [$sourceType, $idpag]);
        try {
            $value = $stmt->fetchColumn();
            if ($value === false && !in_array($stmt->errorCode(), ['00000', '02000'], true)) {
                throw SifException::unavailable('Shared validated receipt lookup unavailable');
            }
            return $value !== false;
        } catch (\PDOException $error) {
            throw SifException::unavailable('Shared validated receipt lookup unavailable');
        }
    }

    public function hasValidatedNotificationForSource(
        \PDO $db,
        string $sourceType,
        string $sourceId
    ): bool {
        $stmt = $this->required(
            $db,
            "SELECT 1
             FROM redsys_payment_intent i
             INNER JOIN redsys_notifications n ON n.DS_ORDER = i.DS_ORDER
             WHERE i.SOURCE_TYPE = ?
               AND i.SOURCE_ID = ?
               AND n.STATUS = 'VALIDATED'
             LIMIT 1",
            [$sourceType, $sourceId]
        );
        try {
            $value = $stmt->fetchColumn();
            if ($value === false) {
                if (!in_array($stmt->errorCode(), ['00000', '02000'], true)) {
                    throw SifException::unavailable('Redsys validated notification lookup unavailable');
                }
                return false;
            }
            return true;
        } catch (\PDOException $error) {
            throw SifException::unavailable('Redsys validated notification lookup unavailable');
        }
    }

    public function markReviewByDsOrder(\PDO $db, string $dsOrder): void
    {
        $stmt = $this->required(
            $db, "UPDATE redsys_payment_intent SET STATUS = 'REVIEW' WHERE DS_ORDER = ? AND STATUS <> 'SUPERSEDED'", [$dsOrder]
        );
        try {
            $affected = $stmt->rowCount();
            if ($affected < 0) {
                throw SifException::unavailable('Redsys intent review update unavailable');
            }
            if ($affected > 1) {
                throw new \RuntimeException('Multiple Redsys intents updated for one DS_ORDER');
            }
        } catch (\PDOException $error) {
            throw SifException::unavailable('Redsys intent review update unavailable');
        }
    }

    public function insert(\PDO $db, array $intent): array
    {
        $snapshot=json_decode((string)($intent['snapshot_json']??''),true);
        \Prisma\Sif\Service\SensitiveDiscountPaymentFence::beforeIntent($db,
            ['source_type'=>$intent['source_type']??null,'source_id'=>$intent['source_id']??null,
                'idpag'=>$intent['idpag']??null,'snapshot'=>is_array($snapshot)?$snapshot:[]]);
        // Preserve PDOException for duplicate-key winner recovery in the
        // owning RedsysPaymentIntentService; false in silent mode still 503.
        $stmt = $db->prepare(
            'INSERT INTO redsys_payment_intent (
                UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, SOURCE_ID,
                EXPECTED_AMOUNT, CURRENCY, TERMINAL, SNAPSHOT_JSON,
                STATUS, CREATED_BY, EXPIRES_AT
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        if ($stmt === false || $stmt->execute([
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
        ]) !== true) {
            throw SifException::unavailable('Redsys intent insert unavailable');
        }

        return [
            'uuid_intent' => $intent['uuid_intent'],
            'ds_order' => $intent['ds_order'],
            'status' => $intent['status'],
            'idempotency_reused' => false,
        ];
    }

    private function one(\PDO $db, string $sql, array $params): ?array
    {
        $stmt = $this->required($db, $sql, $params);
        try {
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                if (!in_array($stmt->errorCode(), ['00000', '02000'], true)) {
                    throw SifException::unavailable('Redsys intent lookup unavailable');
                }
                return null;
            }
            if (!is_array($row)) {
                throw SifException::unavailable('Redsys intent lookup unavailable');
            }
            return $row;
        } catch (\PDOException $error) {
            throw SifException::unavailable('Redsys intent lookup unavailable');
        }
    }

    private function required(\PDO $db, string $sql, array $params): \PDOStatement
    {
        try {
            $stmt = $db->prepare($sql);
            if ($stmt === false || $stmt->execute($params) !== true) {
                throw SifException::unavailable('Redsys intent persistence unavailable');
            }
            return $stmt;
        } catch (\PDOException $error) {
            throw SifException::unavailable('Redsys intent persistence unavailable');
        }
    }
}

