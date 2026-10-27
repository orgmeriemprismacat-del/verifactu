<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-111: a *read-only business* probe after an uncertain WEB -> PAY stage.
 * Never inserts, replays, validates a degree, issues money or infers identity.
 * An absent record DOES NOT authorize automatic resubmission.
 */
final class NovicePromotionStageRecoveryReader
{
    public static function enrollmentId(mixed $value): int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value) && preg_match('/^[1-9][0-9]*$/D', $value) === 1) {
            $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($number !== false) {
                return $number;
            }
        }
        throw SifException::validation('Invalid JASOM recovery enrollment ID.');
    }

    /**
     * @return array{found:bool,ack_eligible:bool,manual_review:bool,operation?:array{uuid_operation:string,uuid_validation:string,status:string,idempotency_reused:bool}}
     */
    public function lookup(\PDO $db, int $enrollmentId): array
    {
        $enrollmentId = self::enrollmentId($enrollmentId);
        if ($db->inTransaction()) {
            throw new \LogicException('Recovery lookup must not acquire or inherit a business transaction.');
        }
        $key = 'NOVICE|JASOM|INSCRIPCIO:' . $enrollmentId;
        $stmt = $db->prepare(
            "SELECT o.UUID_OPERATION,o.IDEMPOTENCY_KEY,o.OPERATION_TYPE,o.SOURCE_CHANNEL,
                    o.SOURCE_TYPE,o.SOURCE_ID,o.PRODUCT_TYPE,o.PRODUCT_CODE,
                    o.CLASSIFICATION,o.STATUS AS OP_STATUS,
                    v.UUID_VALIDATION,v.DISCOUNT_TYPE,v.SUBJECT_PARTY_KEY,v.STATUS AS VALID_STATUS,
                    p.PARTY_KEY,p.PARTY_ROLE
             FROM commercial_operation o
             LEFT JOIN discount_validation v ON v.UUID_OPERATION=o.UUID_OPERATION
               AND v.DISCOUNT_TYPE='NOVICE_TEACHER'
             LEFT JOIN commercial_operation_party p ON p.UUID_OPERATION=o.UUID_OPERATION
               AND p.PARTY_ROLE='PARTICIPANT'
             WHERE o.IDEMPOTENCY_KEY=? LIMIT 2"
        );
        if ($stmt === false || !$stmt->execute([$key])) {
            throw SifException::unavailable('Staging recovery lookup failed.');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if ($rows === []) {
            // An operation with this origin but another idempotency key is
            // a conflict, not proof PAY never processed the source.
            $probe = $db->prepare(
                "SELECT UUID_OPERATION FROM commercial_operation
                 WHERE SOURCE_TYPE='CURS' AND SOURCE_ID=?
                   AND PRODUCT_TYPE='CURS' AND PRODUCT_CODE='JASOM'
                 LIMIT 2"
            );
            if ($probe === false || !$probe->execute([(string) $enrollmentId])) {
                throw SifException::unavailable('Staging origin recovery lookup failed.');
            }
            if ($probe->fetchAll(\PDO::FETCH_ASSOC) !== []) {
                throw SifException::conflict('JASOM operation has an incompatible idempotency key.');
            }
            return ['found' => false, 'ack_eligible' => false, 'manual_review' => true];
        }
        if (count($rows) !== 1) {
            throw SifException::conflict('JASOM staging recovery is ambiguous.');
        }
        $row = $rows[0];
        if (($row['IDEMPOTENCY_KEY'] ?? null) !== $key
            || ($row['OPERATION_TYPE'] ?? null) !== 'ENROLLMENT'
            || ($row['SOURCE_CHANNEL'] ?? null) !== 'WEB'
            || ($row['SOURCE_TYPE'] ?? null) !== 'CURS'
            || ($row['SOURCE_ID'] ?? null) !== (string) $enrollmentId
            || ($row['PRODUCT_TYPE'] ?? null) !== 'CURS'
            || ($row['PRODUCT_CODE'] ?? null) !== 'JASOM'
            || ($row['CLASSIFICATION'] ?? null) !== 'PENDING_VALIDATION'
            || ($row['DISCOUNT_TYPE'] ?? null) !== 'NOVICE_TEACHER'
            || ($row['PARTY_ROLE'] ?? null) !== 'PARTICIPANT'
            || !is_string($row['PARTY_KEY'] ?? null)
            || !is_string($row['SUBJECT_PARTY_KEY'] ?? null)
            || $row['PARTY_KEY'] === ''
            || !hash_equals($row['PARTY_KEY'], $row['SUBJECT_PARTY_KEY'])
            || !self::uuidV4($row['UUID_OPERATION'] ?? null)
            || !self::uuidV4($row['UUID_VALIDATION'] ?? null)) {
            throw SifException::conflict('JASOM staged origin or participant is inconsistent.');
        }
        // A secretary may already have validated or rejected the document;
        // such a record must never be presented as a new pending stage ACK.
        if (($row['OP_STATUS'] ?? null) !== 'PENDING_VALIDATION'
            || ($row['VALID_STATUS'] ?? null) !== 'PENDING') {
            return ['found' => true, 'ack_eligible' => false, 'manual_review' => true];
        }
        return [
            'found' => true,
            'ack_eligible' => true,
            'manual_review' => false,
            'operation' => [
                'uuid_operation' => $row['UUID_OPERATION'],
                'uuid_validation' => $row['UUID_VALIDATION'],
                'status' => 'PENDING_VALIDATION',
                'idempotency_reused' => true,
            ],
        ];
    }

    private static function uuidV4(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $value) === 1;
    }
}
