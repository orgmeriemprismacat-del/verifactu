<?php

declare(strict_types=1);

/**
 * UC-111: no WEB transaction may remain active across a WEB -> PAY staging
 * request. A configured environment/flag does not prove COMMIT.
 *
 * This guard examines the SAME mysqli session later passed to the source
 * inspector, CAS claim and dispatcher. Unlike @@autocommit by itself,
 * MySQL 8 Performance Schema tracks ACTIVE START TRANSACTION events (when
 * transaction instrumentation and consumers are explicitly enabled).
 * A missing/uninstrumented thread fails closed, including read-only sessions.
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
                "SELECT @@session.autocommit AS autocommit_enabled, " .
                "(SELECT COUNT(*) FROM performance_schema.setup_instruments " .
                "WHERE NAME='transaction' AND ENABLED='YES') AS instrument_ok, " .
                "(SELECT COUNT(*) FROM performance_schema.setup_consumers " .
                "WHERE NAME IN ('global_instrumentation','thread_instrumentation'," .
                "'events_transactions_current') AND ENABLED='YES') AS consumers_ok, " .
                "(SELECT COUNT(*) FROM performance_schema.threads " .
                "WHERE PROCESSLIST_ID=CONNECTION_ID() AND INSTRUMENTED='YES') AS thread_ok, " .
                "(SELECT COUNT(*) FROM performance_schema.events_transactions_current e " .
                "JOIN performance_schema.threads t ON t.THREAD_ID=e.THREAD_ID " .
                "WHERE t.PROCESSLIST_ID=CONNECTION_ID() AND e.STATE='ACTIVE') " .
                "AS active_transactions"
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
                || !self::isExactOne($row['autocommit_enabled'] ?? null)
                || !self::isExactOne($row['instrument_ok'] ?? null)
                || !self::isExactThree($row['consumers_ok'] ?? null)
                || !self::isExactOne($row['thread_ok'] ?? null)
                || !self::isExactZero($row['active_transactions'] ?? null)) {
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

    private static function isExactThree(mixed $value): bool
    {
        return $value === 3 || $value === '3';
    }
}
