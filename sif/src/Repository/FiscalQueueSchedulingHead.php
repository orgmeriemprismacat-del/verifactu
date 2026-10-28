<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

/**
 * Shared FIFO read model. A known terminal rejection may stop blocking only
 * after its exact approved correction is durably certified. Historical states
 * and incidents are preserved; this helper never claims or modifies a job.
 */
final class FiscalQueueSchedulingHead
{
    public function next(\PDO $db, bool $forUpdate = false): ?array
    {
        $after = null;
        $certificates = new FiscalQueueTerminalResolutionRepository();
        while (true) {
            $sql = "SELECT *, (NEXT_RETRY_AT IS NULL OR NEXT_RETRY_AT <= NOW()) AS IS_DUE
                FROM fiscal_queue WHERE STATUS <> 'SENT'";
            $values = [];
            if ($after !== null) {
                $sql .= ' AND ID > ?';
                $values[] = $after;
            }
            $sql .= ' ORDER BY ID LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
            $query = $db->prepare($sql);
            $query->execute($values);
            $row = $query->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                return null;
            }
            if (!is_array($row)) {
                throw new \UnexpectedValueException('Invalid fiscal queue scheduling head');
            }
            if (($row['STATUS'] ?? null) !== 'DEAD_LETTER'
                || $certificates->verified($db, $row) === null) {
                return $row;
            }
            // verified() has validated a positive, bounded queue ID.
            $after = (int) $row['ID'];
        }
    }

    /** Counts retain historical DEAD_LETTER; only verified links are non-blocking. */
    public function terminalCounts(\PDO $db): array
    {
        $query = $db->query("SELECT * FROM fiscal_queue WHERE STATUS = 'DEAD_LETTER' ORDER BY ID");
        $certificates = new FiscalQueueTerminalResolutionRepository();
        $total = $resolved = 0;
        while (($row = $query->fetch(\PDO::FETCH_ASSOC)) !== false) {
            if (!is_array($row)) {
                throw new \UnexpectedValueException('Invalid fiscal queue terminal row');
            }
            $total++;
            if ($certificates->verified($db, $row) !== null) {
                $resolved++;
            }
        }
        return ['total' => $total, 'resolved' => $resolved, 'unresolved' => $total - $resolved];
    }
}
