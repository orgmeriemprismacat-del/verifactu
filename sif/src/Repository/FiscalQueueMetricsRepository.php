<?php

namespace Prisma\Sif\Repository;

final class FiscalQueueMetricsRepository
{
    public function snapshot(\PDO $db, int $staleLockSeconds = 900): array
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
        $headRow = $db->query(
            "SELECT ID, STATUS, ATTEMPTS, NEXT_RETRY_AT, LOCKED_AT
             FROM fiscal_queue
             WHERE STATUS <> 'SENT'
             ORDER BY ID LIMIT 1"
        )->fetch(\PDO::FETCH_ASSOC);
        if ($headRow !== false && !is_array($headRow)) {
            throw new \UnexpectedValueException('Invalid AEAT fiscal queue head.');
        }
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
                    || ($value !== null && (!is_string($value) || $value === ''))) {
                    throw new \UnexpectedValueException('Invalid AEAT fiscal queue timestamp.');
                }
            }
            $head = [
                'queue_id' => $id,
                'status' => $status,
                'attempts' => $attempts,
                'next_retry_at' => $headRow['NEXT_RETRY_AT'],
                'locked_at' => $headRow['LOCKED_AT'],
            ];
        }

        return [
            'counts' => $counts,
            'due' => $due,
            'stale_locks' => $this->nonNegativeInteger($stale->fetchColumn()),
            'oldest_actionable_at' => $this->oldestActionableAt($db),
            'head' => $head,
            'flow_control_hold' => $this->hasFlowControlHold($db),
        ];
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

    private function hasFlowControlHold(\PDO $db): bool
    {
        // The serial worker uses this sentinel after an attempt begins, until
        // its real AEAT deadline is durably recorded. Never auto-clear it.
        $next = $db->query(
            'SELECT NEXT_SEND_AT FROM aeat_worker_state WHERE ID = 1'
        )->fetchColumn();

        return $next === '9999-12-31 23:59:59';
    }

    private function oldestActionableAt(\PDO $db): ?string
    {
        $value = $db->query(
            "SELECT MIN(COALESCE(NEXT_RETRY_AT, CREATED_AT))
             FROM fiscal_queue
             WHERE STATUS IN ('PENDING', 'RETRY')"
        )->fetchColumn();

        return $value === false || $value === null ? null : (string) $value;
    }
}
