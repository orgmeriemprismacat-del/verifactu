<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;

final class DiscountValidationRepository
{
    public function findByIdempotencyKey(\PDO $db, string $idempotencyKey, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM discount_validation WHERE IDEMPOTENCY_KEY = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        return $this->fetchOne($db, $sql, [$idempotencyKey]);
    }

    public function findByUuid(\PDO $db, string $uuidValidation, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM discount_validation WHERE UUID_VALIDATION = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        return $this->fetchOne($db, $sql, [$uuidValidation]);
    }

    public function insert(\PDO $db, array $validation): array
    {
        $sql = 'INSERT INTO discount_validation (
                UUID_VALIDATION, UUID_OPERATION, DISCOUNT_TYPE, SUBJECT_PARTY_KEY,
                STATUS, RULE_VERSION, RULE_SNAPSHOT_JSON, EVIDENCE_STORAGE_REF,
                EVIDENCE_HASH, REQUESTED_AT, VALIDATED_AT, VALIDATED_BY,
                REJECTION_REASON, RESULT_DISCOUNT_AMOUNT, FUTURE_ENTITLEMENT_REF,
                IDEMPOTENCY_KEY
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
        $this->executeRequired($db, $sql, [
            $validation['uuid_validation'],
            $validation['uuid_operation'],
            $validation['discount_type'],
            $validation['subject_party_key'],
            $validation['status'],
            $validation['rule_version'],
            $validation['rule_snapshot_json'],
            $validation['evidence_storage_ref'],
            $validation['evidence_hash'],
            $validation['requested_at'],
            $validation['validated_at'],
            $validation['validated_by'],
            $validation['rejection_reason'],
            $validation['result_discount_amount'],
            $validation['future_entitlement_ref'],
            $validation['idempotency_key'],
        ]);

        return [
            'uuid_validation' => $validation['uuid_validation'],
            'uuid_operation' => $validation['uuid_operation'],
            'status' => $validation['status'],
            'idempotency_reused' => false,
        ];
    }

    /**
     * A failed statement is not an absent discount validation: returning null
     * here may cause a second validation to be staged under the same key.
     */
    private function fetchOne(\PDO $db, string $sql, array $params): ?array
    {
        try {
            $stmt = $db->prepare($sql);
            if ($stmt === false || $stmt->execute($params) !== true) {
                throw SifException::unavailable('Discount validation lookup unavailable');
            }
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                $sqlState = $stmt->errorCode();
                if (!in_array($sqlState, ['00000', '02000'], true)) {
                    throw SifException::unavailable('Discount validation lookup unavailable');
                }
                return null;
            }
            if (!is_array($row)) {
                throw SifException::unavailable('Discount validation lookup unavailable');
            }
            return $row;
        } catch (\PDOException $e) {
            throw SifException::unavailable('Discount validation lookup unavailable');
        }
    }

    private function executeRequired(\PDO $db, string $sql, array $params): void
    {
        try {
            $stmt = $db->prepare($sql);
            if ($stmt === false || $stmt->execute($params) !== true) {
                throw SifException::unavailable('Discount validation insert unavailable');
            }
        } catch (\PDOException $e) {
            throw SifException::unavailable('Discount validation insert unavailable');
        }
    }
}
