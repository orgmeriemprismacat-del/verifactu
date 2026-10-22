<?php

declare(strict_types=1);

/**
 * UC-111: no WEB transaction may remain active across a WEB -> PAY staging
 * request. A configured environment/flag does not prove COMMIT.
 *
 * This guard examines the SAME mysqli session later passed to the source
 * inspector, CAS claim and dispatcher. Unlike @@autocommit by itself,
 * @@in_transaction also detects an explicit START TRANSACTION.
 *
 * It does not create a connection, commit, roll back, send HTTP, or make a
 * decision about identity/fiscal authority. A closed connection or an
 * unavailable/inconsistent result fails closed.
 */
final class Uc111JasomStageSessionGuard
{
    public static function assertOutsideTransaction(mysqli $db): void
    {
        try {
            $result = $db->query(
                'SELECT @@in_transaction AS tx_active, @@autocommit AS autocommit_enabled'
            );
            if ($result === false || !is_object($result)
                || !method_exists($result, 'fetch_assoc')
                || !method_exists($result, 'free')) {
                throw new RuntimeException('UC111_STAGE_WEB_SESSION_UNTRUSTED');
            }

            try {
                $row = $result->fetch_assoc();
                $next = $result->fetch_assoc();
            } finally {
                $result->free();
            }

            if (!is_array($row) || $next !== null
                || !self::isExactZero($row['tx_active'] ?? null)
                || !self::isExactOne($row['autocommit_enabled'] ?? null)) {
                throw new RuntimeException('UC111_STAGE_WEB_SESSION_UNTRUSTED');
            }
        } catch (Throwable $error) {
            // Never leak database host, user, schema or SQL driver text.
            throw new RuntimeException('UC111_STAGE_WEB_SESSION_UNTRUSTED', 503);
        }
    }

    private static function isExactZero(mixed $value): bool
    {
        return $value === 0 || $value === '0';
    }

    private static function isExactOne(mixed $value): bool
    {
        return $value === 1 || $value === '1';
    }
}
