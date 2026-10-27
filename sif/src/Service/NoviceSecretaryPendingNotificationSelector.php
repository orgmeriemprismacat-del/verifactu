<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Select ONE already committed novice secretary notice for manual delivery.
 *
 * A missing row is IDLE; SQL failure or malformed persisted identifiers are
 * errors requiring operator review. Never claim, update, email or retry here.
 */
final class NoviceSecretaryPendingNotificationSelector
{
    public static function next(\PDO $db): string
    {
        try {
            $stmt = $db->query(
            "SELECT UUID_NOTIFICATION FROM notification_outbox
             WHERE STATUS = 'PENDING'
               AND TEMPLATE_CODE IN (
                 'NOVICE_DECISION_VALIDATED_ALUMNE',
                 'NOVICE_DECISION_REJECTED_ALUMNE',
                 'NOVICE_DECISION_VALIDATED_SECRETARIA',
                 'NOVICE_DECISION_REJECTED_SECRETARIA'
               )
               AND (NEXT_ATTEMPT_AT IS NULL OR NEXT_ATTEMPT_AT <= CURRENT_TIMESTAMP(6))
             ORDER BY CREATED_AT, ID LIMIT 1"
        );
            if (!$stmt instanceof \PDOStatement) {
                throw new \RuntimeException('UC111_SECRETARY_OUTBOX_SELECT_UNAVAILABLE', 503);
            }
            $value = $stmt->fetchColumn();
            // With PDO::ERRMODE_SILENT, false can mean either EOF or a
            // failed fetch. Never report IDLE without a clean SQLSTATE.
            if ($stmt->errorCode() !== '00000') {
                throw new \RuntimeException('UC111_SECRETARY_OUTBOX_SELECT_UNAVAILABLE', 503);
            }
            return self::normalizeSelectedId($value);
        } catch (\Throwable $ignored) {
            // PDO may throw on query() or fetchColumn(), and exception text
            // must never expose SQL details to the operator/CLI output.
            throw new \RuntimeException('UC111_SECRETARY_OUTBOX_SELECT_UNAVAILABLE', 503);
        }
    }

    /** A PDO false means no row. Everything else must be one full UUID. */
    public static function normalizeSelectedId(mixed $raw): string
    {
        if ($raw === false) {
            return '';
        }
        if (!is_string($raw)
            || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/Di', $raw) !== 1) {
            throw new \RuntimeException('UC111_SECRETARY_OUTBOX_SELECT_UNAVAILABLE', 503);
        }
        return strtolower($raw);
    }
}
