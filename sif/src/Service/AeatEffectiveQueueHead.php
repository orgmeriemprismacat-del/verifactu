<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** One FIFO selection for the serial worker and transactional queue claim. */
final class AeatEffectiveQueueHead
{
    public function select(\PDO $db, array $context, bool $forUpdate): ?array
    {
        $after = 0;
        $receipts = new AeatReviewedHeadReceipt();
        while (true) {
            $stmt = $db->prepare('SELECT *, (NEXT_RETRY_AT IS NULL OR NEXT_RETRY_AT <= NOW()) AS IS_DUE
                FROM fiscal_queue WHERE STATUS <> \'SENT\' AND ID > ? ORDER BY ID LIMIT 1'
                . ($forUpdate ? ' FOR UPDATE' : ''));
            if ($stmt === false || $stmt->execute([$after]) !== true) {
                throw new \RuntimeException('Effective AEAT queue head query failed');
            }
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($row)) return null;
            $row['DUE'] = $row['IS_DUE'];
            if (($row['STATUS'] ?? null) !== 'DEAD_LETTER') return $row;
            $receipt = $receipts->find($db, (int) $row['ID']);
            if ($receipt === null) return $row;
            // Malformed/changed receipts fail closed. No broad catch may turn a
            // database fault or an invalid proof into permission to advance.
            $receipts->verify($db, $row, $receipt, $context);
            $after = (int) $row['ID'];
        }
    }
}
