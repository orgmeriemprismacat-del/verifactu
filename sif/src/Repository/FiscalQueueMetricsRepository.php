<?php

namespace Prisma\Sif\Repository;

final class FiscalQueueMetricsRepository
{
    public function snapshot(\PDO $db, int $staleLockSeconds = 900, bool $aeatEnabled = true): array
    {
        if ($staleLockSeconds < 60) {
            throw new \InvalidArgumentException('Stale lock threshold must be at least 60 seconds.');
        }

        $counts = [
            'PENDING' => 0,
            'PROCESSING' => 0,
            'RETRY' => 0,
            'REVIEW' => 0,
            'SENT' => 0,
            'DEAD_LETTER' => 0,
        ];
        $rows = $db->query('SELECT STATUS, COUNT(*) AS TOTAL FROM fiscal_queue GROUP BY STATUS')
            ->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            throw new \UnexpectedValueException('Invalid AEAT queue counter rows.');
        }
        $seen = [];
        foreach ($rows as $row) {
            $status = is_array($row) ? ($row['STATUS'] ?? null) : null;
            if (!is_string($status)
                || !array_key_exists($status, $counts)
                || isset($seen[$status])
                || !array_key_exists('TOTAL', $row)) {
                throw new \UnexpectedValueException('Invalid AEAT queue counter row.');
            }
            $counts[$status] = $this->nonNegativeInteger($row['TOTAL']);
            $seen[$status] = true;
        }

        $due = $this->nonNegativeInteger($db->query(
            "SELECT COUNT(*) FROM fiscal_queue
             WHERE STATUS IN ('PENDING', 'RETRY')
               AND (NEXT_RETRY_AT IS NULL OR NEXT_RETRY_AT <= NOW())"
        )->fetchColumn());
        // LOCKED_AT is written with MySQL NOW(). Use the same database
        // session clock for age checks; the PHP host timezone may differ.
        $stale = $db->prepare(
            "SELECT COUNT(*) FROM fiscal_queue
             WHERE STATUS = 'PROCESSING'
               AND LOCKED_AT IS NOT NULL
               AND LOCKED_AT < DATE_SUB(NOW(), INTERVAL ? SECOND)"
        );
        $stale->execute([$staleLockSeconds]);

        // Match SerialWorker/claimNext ordering. Counts and due totals alone can
        // hide a blocked fiscal chain head. This SELECT never claims or changes it.
        $scheduler = new FiscalQueueSchedulingHead();
        $terminal = $scheduler->terminalCounts($db);
        // A concurrent terminal transition may fall between the aggregate and
        // certificate reads. Do not advertise READY from an incoherent snapshot.
        if ($terminal['total'] !== $counts['DEAD_LETTER']) {
            throw new \UnexpectedValueException('AEAT terminal counters changed during snapshot.');
        }
        $headRow = $scheduler->next($db);
        $head = null;
        if (is_array($headRow)) {
            $id = $this->nonNegativeInteger($headRow['ID'] ?? null);
            $attempts = $this->nonNegativeInteger($headRow['ATTEMPTS'] ?? null);
            $status = $headRow['STATUS'] ?? null;
            if ($id < 1 || !is_string($status)
                || !in_array($status, ['PENDING', 'PROCESSING', 'RETRY', 'REVIEW', 'DEAD_LETTER'], true)) {
                throw new \UnexpectedValueException('Invalid AEAT fiscal queue head.');
            }
            foreach (['NEXT_RETRY_AT', 'LOCKED_AT'] as $column) {
                $value = $headRow[$column] ?? null;
                if (!array_key_exists($column, $headRow)
                    || ($value !== null && !$this->validMysqlDateTime($value))) {
                    throw new \UnexpectedValueException('Invalid AEAT fiscal queue timestamp.');
                }
            }
            // SerialWorker sets LOCKED_AT=NOW() while claiming a job and
            // clears it only when leaving PROCESSING. A PROCESSING head with
            // no lock timestamp or zero attempts is inconsistent, not READY.
            if ($status === 'PROCESSING'
                && ($headRow['LOCKED_AT'] === null || $attempts < 1)) {
                throw new \UnexpectedValueException('Invalid AEAT processing head lock.');
            }
            $head = [
                'queue_id' => $id,
                'status' => $status,
                'attempts' => $attempts,
                'next_retry_at' => $headRow['NEXT_RETRY_AT'],
                'locked_at' => $headRow['LOCKED_AT'],
            ];
        }

        $summary = [
            'counts' => $counts,
            'resolved_terminal' => $terminal['resolved'],
            // Historical fiscal obligations remain unresolved until correction.
            // A verified terminal rejection can be nonblocking for delivery
            // without being marked RESOLVED or hidden from the intranet.
            'unresolved_dead_letter' => $terminal['unresolved'],
            'due' => $due,
            'stale_locks' => $this->nonNegativeInteger($stale->fetchColumn()),
            'oldest_actionable_at' => $this->oldestActionableAt($db),
            'head' => $head,
            'flow_control_hold' => $this->hasFlowControlHold($db),
        ];
        if (array_key_exists('continued', $terminal)
            && array_key_exists('blocked', $terminal)) {
            $summary['continued_terminal'] = $terminal['continued'];
            $summary['blocked_terminal'] = $terminal['blocked'];
        }
        if (!$aeatEnabled) {
            // A RETRY or a PENDING row with prior claim/ledger evidence is not
            // ordinary paused backlog, even if its retry deadline is in the future.
            $summary['previously_attempted_pending'] = $this->nonNegativeInteger($db->query(
                "SELECT COUNT(*) FROM fiscal_queue q
                 WHERE q.STATUS IN ('PENDING', 'RETRY')
                   AND (q.STATUS = 'RETRY' OR q.ATTEMPTS > 0 OR EXISTS (
                       SELECT 1 FROM aeat_submission_attempt a WHERE a.FISCAL_QUEUE_ID = q.ID
                   ))"
            )->fetchColumn());
            // Only the latest attempt can require reconciliation. A historical
            // uncertain attempt superseded by a later attempt remains in the ledger.
            $summary['unreconciled_attempts'] = $this->nonNegativeInteger($db->query(
                "SELECT COUNT(*) FROM aeat_submission_attempt a
                 WHERE a.STATUS IN ('STARTED', 'UNCERTAIN')
                   AND NOT EXISTS (
                       SELECT 1 FROM aeat_submission_attempt newer
                       WHERE newer.FISCAL_QUEUE_ID = a.FISCAL_QUEUE_ID
                         AND newer.ATTEMPT_NO > a.ATTEMPT_NO
                   )"
            )->fetchColumn());
        }
        return $summary;
    }


    /**
     * MySQL COUNT(*)/BIGINT values may be returned as integers or decimal
     * strings. Never silently cast malformed/overflowed values to 0/MAX_INT,
     * since that could make a read-only AEAT preflight appear ready.
     */
    private function nonNegativeInteger(mixed $raw): int
    {
        if (is_int($raw)) {
            if ($raw >= 0) {
                return $raw;
            }
            throw new \UnexpectedValueException('Invalid AEAT queue integer.');
        }
        if (!is_string($raw) || $raw === '' || !ctype_digit($raw)) {
            throw new \UnexpectedValueException('Invalid AEAT queue integer.');
        }
        $digits = ltrim($raw, '0');
        if ($digits === '') {
            return 0;
        }
        $limit = (string) PHP_INT_MAX;
        if (strlen($digits) > strlen($limit)
            || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
            throw new \UnexpectedValueException('AEAT queue integer overflow.');
        }

        return (int) $digits;
    }

    /**
     * MySQL DATETIME without timezone, with optional microseconds. A zero date,
     * malformed calendar date or invalid time may defeat scheduling predicates
     * or conceal a persistent AEAT HOLD. Treat it as an operational read error.
     * Accept the durable 9999-12-31 sentinel; no date conversion/timezone math.
     */
    private function validMysqlDateTime(mixed $value): bool
    {
        if (!is_string($value) || preg_match(
            '/\A([0-9]{4})-([0-9]{2})-([0-9]{2}) ([0-9]{2}):([0-9]{2}):([0-9]{2})(?:\.[0-9]{1,6})?\z/D',
            $value,
            $matches
        ) !== 1) {
            return false;
        }

        return (int) $matches[1] >= 1000
            && checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])
            && (int) $matches[4] < 24
            && (int) $matches[5] < 60
            && (int) $matches[6] < 60;
    }

    private function hasFlowControlHold(\PDO $db): bool
    {
        // The serial worker uses this sentinel after an attempt begins, until
        // its real AEAT deadline is durably recorded. Never auto-clear it.
        $next = $db->query(
            'SELECT NEXT_SEND_AT FROM aeat_worker_state WHERE ID = 1'
        )->fetchColumn();

        if ($next === false || $next === null) {
            return false; // no worker row yet, or no configured wait
        }
        if (!$this->validMysqlDateTime($next)) {
            throw new \UnexpectedValueException('Invalid AEAT flow-control timestamp.');
        }

        return $next === '9999-12-31 23:59:59';
    }

    private function oldestActionableAt(\PDO $db): ?string
    {
        $value = $db->query(
            "SELECT MIN(COALESCE(NEXT_RETRY_AT, CREATED_AT))
             FROM fiscal_queue
             WHERE STATUS IN ('PENDING', 'RETRY')"
        )->fetchColumn();

        if ($value === false || $value === null) {
            return null;
        }
        if (!$this->validMysqlDateTime($value)) {
            throw new \UnexpectedValueException('Invalid AEAT oldest actionable timestamp.');
        }

        return $value;
    }
}
