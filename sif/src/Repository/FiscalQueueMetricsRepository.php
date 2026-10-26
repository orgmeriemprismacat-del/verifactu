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
        foreach ($rows as $row) {
            $counts[(string) $row['STATUS']] = (int) $row['TOTAL'];
        }

        $due = (int) $db->query(
            "SELECT COUNT(*) FROM fiscal_queue
             WHERE STATUS IN ('PENDING', 'RETRY')
               AND (NEXT_RETRY_AT IS NULL OR NEXT_RETRY_AT <= NOW())"
        )->fetchColumn();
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
        $head = $headRow === false ? null : [
            'queue_id' => (int) $headRow['ID'],
            'status' => (string) $headRow['STATUS'],
            'attempts' => (int) $headRow['ATTEMPTS'],
            'next_retry_at' => $headRow['NEXT_RETRY_AT'] === null ? null : (string) $headRow['NEXT_RETRY_AT'],
            'locked_at' => $headRow['LOCKED_AT'] === null ? null : (string) $headRow['LOCKED_AT'],
        ];

        return [
            'counts' => $counts,
            'due' => $due,
            'stale_locks' => (int) $stale->fetchColumn(),
            'oldest_actionable_at' => $this->oldestActionableAt($db),
            'head' => $head,
            'flow_control_hold' => $this->hasFlowControlHold($db),
        ];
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
