<?php

declare(strict_types=1);

/**
 * Prove a fresh autocommit InnoDB read on the SAME dedicated WEB session.
 * Current Performance Schema settings plus zero ACTIVE events are insufficient:
 * a transaction begun with instrumentation disabled may have no current event.
 * Never COMMIT/ROLLBACK, enable instrumentation, or change session options here.
 * Missing permissions, missing queue, lost instrumentation or stale evidence
 * fail closed. This guard does not establish person/price authority.
 */
final class Uc111JasomStageSessionGuard
{
    public static function assertOutsideTransaction(mysqli $db): void
    {
        try {
            $before = self::observe($db);
            // A bounded read of the existing InnoDB outbox starts and finishes
            // a transaction only in a clean autocommit session. It cannot end
            // an existing explicit transaction, including an uninstrumented one.
            $probe = $db->query('SELECT 1 FROM web_sif_integration_outbox LIMIT 1');
            if (!is_object($probe) || !method_exists($probe, 'free')) {
                throw new RuntimeException('Untrusted WEB probe');
            }
            $probe->free();
            $after = self::observe($db);
            if ($after['thread_id'] !== $before['thread_id']
                || $after['event_id'] <= $before['event_id']
                || $after['state'] !== 'COMMITTED' || $after['autocommit'] !== 'YES') {
                throw new RuntimeException('No fresh completed autocommit transaction');
            }
        } catch (Throwable $ignored) {
            // No database host/user/schema/SQL or driver text in logs/output.
            throw new RuntimeException('UC111_STAGE_WEB_SESSION_UNTRUSTED', 503);
        }
    }

    /** @return array{thread_id:int,event_id:int,state:?string,autocommit:?string} */
    private static function observe(mysqli $db): array
    {
        $result = $db->query(
            "SELECT @@session.autocommit AS autocommit_enabled, " .
            "(SELECT COUNT(*) FROM performance_schema.setup_instruments " .
            "WHERE NAME='transaction' AND ENABLED='YES') AS instrument_ok, " .
            "(SELECT COUNT(*) FROM performance_schema.setup_consumers " .
            "WHERE NAME IN ('global_instrumentation','thread_instrumentation'," .
            "'events_transactions_current') AND ENABLED='YES') AS consumers_ok, " .
            "t.THREAD_ID AS thread_id,t.INSTRUMENTED AS thread_instrumented," .
            "e.EVENT_ID AS transaction_event_id,e.STATE AS transaction_state," .
            "e.AUTOCOMMIT AS transaction_autocommit " .
            "FROM performance_schema.threads t " .
            "LEFT JOIN performance_schema.events_transactions_current e ON e.THREAD_ID=t.THREAD_ID " .
            "WHERE t.PROCESSLIST_ID=CONNECTION_ID()"
        );
        if (!is_object($result) || !method_exists($result, 'fetch_assoc')
            || !method_exists($result, 'free')) {
            throw new RuntimeException('Untrusted WEB observation');
        }
        try {
            $row = $result->fetch_assoc();
            $next = $result->fetch_assoc();
        } finally {
            $result->free();
        }
        if (!is_array($row) || $next !== null
            || !in_array($row['autocommit_enabled'] ?? null, [1, '1'], true)
            || !in_array($row['instrument_ok'] ?? null, [1, '1'], true)
            || !in_array($row['consumers_ok'] ?? null, [3, '3'], true)
            || ($row['thread_instrumented'] ?? null) !== 'YES') {
            throw new RuntimeException('Uninstrumented WEB session');
        }
        $thread = self::positiveId($row['thread_id'] ?? null);
        // All three NULLs are expected on a fresh connection, but they are
        // only a baseline. The probe must produce newer, completed evidence.
        foreach (['transaction_event_id','transaction_state','transaction_autocommit'] as $key) {
            if (!array_key_exists($key, $row)) throw new RuntimeException('Missing WEB event');
        }
        $event = $row['transaction_event_id'];
        $state = $row['transaction_state'];
        $autocommit = $row['transaction_autocommit'];
        if ($event === null) {
            if ($state !== null || $autocommit !== null) throw new RuntimeException('Invalid WEB event');
            $event = 0;
        } else {
            $event = self::positiveId($event);
            if (!in_array($state, ['COMMITTED', 'ROLLED BACK'], true)
                || !in_array($autocommit, ['YES', 'NO'], true)) {
                throw new RuntimeException('Active or invalid WEB transaction');
            }
        }
        return ['thread_id'=>$thread, 'event_id'=>$event, 'state'=>$state, 'autocommit'=>$autocommit];
    }

    private static function positiveId(mixed $raw): int
    {
        if (is_int($raw) && $raw > 0) return $raw;
        if (is_string($raw) && preg_match('/^[1-9][0-9]*$/D', $raw) === 1) {
            $number = filter_var($raw, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if ($number !== false && (string)$number === $raw) return $number;
        }
        throw new RuntimeException('Invalid WEB event identifier');
    }
}
