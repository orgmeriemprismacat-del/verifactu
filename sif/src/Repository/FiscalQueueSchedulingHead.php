<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\{AeatConfirmedRejectionContinuation, AeatRejectedHeadPolicy, AeatReviewedHeadReceipt};

/**
 * Shared FIFO read model. A certified fiscal correction or a separately proved,
 * narrowly classified terminal rejection may stop blocking. Historical states
 * and incidents are preserved; this helper never claims or modifies a job.
 */
final class FiscalQueueSchedulingHead
{
    public const CONTRACT = 'UC030_UC031_TERMINAL_V1';

    private AeatRejectedHeadPolicy $continuationPolicy;
    private array $continuationContext;
    private AeatConfirmedRejectionContinuation $confirmedRejection;

    public function __construct(?AeatRejectedHeadPolicy $continuationPolicy = null, array $context = [])
    {
        $this->continuationPolicy = $continuationPolicy ?? AeatRejectedHeadPolicy::fromEnvironment();
        // OFF keeps the integrated UC031 path independent of dormant UC030
        // configuration and evidence. Every enabled consumer uses the same
        // context validation, including the worker, claim and read models.
        $this->continuationContext = $this->continuationPolicy->enabled()
            ? AeatRejectedHeadPolicy::context($context) : [];
        $this->confirmedRejection = new AeatConfirmedRejectionContinuation();
    }

    public function next(\PDO $db, bool $forUpdate = false): ?array
    {
        $after = null;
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
            if ($query === false || $query->execute($values) !== true) {
                throw new \RuntimeException('Fiscal queue scheduling head query failed');
            }
            $row = $query->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                return null;
            }
            if (!is_array($row)) {
                throw new \UnexpectedValueException('Invalid fiscal queue scheduling head');
            }
            if (($row['STATUS'] ?? null) !== 'DEAD_LETTER'
                || $this->disposition($db, $row) === 'BLOCKING') {
                return $row;
            }
            // resolved() has validated a positive, bounded queue ID. Continue
            // in FIFO order, never jump directly to the certified successor.
            $after = (int) $row['ID'];
        }
    }

    /** The rejection may remain unresolved as an incident while not blocking. */
    public function terminalCounts(\PDO $db): array
    {
        $query = $db->query("SELECT * FROM fiscal_queue WHERE STATUS = 'DEAD_LETTER' ORDER BY ID");
        if ($query === false) throw new \RuntimeException('Fiscal queue terminal count query failed');
        $total = $resolved = $continuable = 0;
        while (($row = $query->fetch(\PDO::FETCH_ASSOC)) !== false) {
            if (!is_array($row)) {
                throw new \UnexpectedValueException('Invalid fiscal queue terminal row');
            }
            $total++;
            $state = $this->disposition($db, $row);
            if ($state === 'CERTIFIED') $resolved++;
            if ($state === 'CONTINUABLE') $continuable++;
        }
        return [
            'total' => $total,
            'resolved' => $resolved,
            'unresolved' => $total - $resolved, // unresolved incidents are NOT cleared by continuation
            'continuable' => $continuable,
            'blocking' => $total - $resolved - $continuable,
        ];
    }

    /** Certificate families are exclusive. An invalid certificate can never fall back to automatic skipping. */
    private function disposition(\PDO $db, array $queue): string
    {
        $id = $queue['ID'] ?? null;
        if ((!is_int($id) && !is_string($id))
            || filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw new \UnexpectedValueException('Invalid fiscal queue terminal identity');
        }
        $actions = [FiscalQueueTerminalResolutionRepository::ACTION];
        if ($this->continuationPolicy->enabled()) $actions[] = AeatReviewedHeadReceipt::ACTION;
        $query = $db->prepare("SELECT DISTINCT ACTION FROM sif_audit_event
            WHERE RESOURCE_TYPE = 'FISCAL_QUEUE' AND RESOURCE_ID = ? AND ACTION IN ("
            . implode(',', array_fill(0, count($actions), '?')) . ')');
        if ($query === false || $query->execute(array_merge([(string) $id], $actions)) !== true) {
            throw new \RuntimeException('Fiscal queue terminal evidence presence query failed');
        }
        $present = [];
        foreach ($query->fetchAll(\PDO::FETCH_ASSOC) as $event) {
            $action = is_array($event) ? ($event['ACTION'] ?? null) : null;
            if (!is_string($action) || !in_array($action, $actions, true)) {
                throw new \UnexpectedValueException('Invalid fiscal queue terminal evidence action');
            }
            $present[$action] = true;
        }
        if (count($present) > 1) {
            throw SifException::conflict('Queue head has conflicting UC030 and UC031 continuation evidence');
        }
        if (isset($present[FiscalQueueTerminalResolutionRepository::ACTION])) {
            try {
                (new FiscalQueueTerminalResolutionRepository())->assertForQueue($db, $queue);
                return 'CERTIFIED';
            } catch (SifException $error) {
                // Preserve UC031's existing blocked-head behavior for invalid
                // certificate content. Infrastructure failures must escape;
                // never use verified()'s broad catch as a fallback to UC030.
                if (in_array($error->getCode(), [409, 422], true)) return 'BLOCKING';
                throw $error;
            } catch (\JsonException) {
                return 'BLOCKING'; // Malformed stored certificate JSON is not a SQL failure.
            }
        }
        if (isset($present[AeatReviewedHeadReceipt::ACTION])) {
            $receipts = new AeatReviewedHeadReceipt();
            $receipt = $receipts->find($db, (int) $id);
            if ($receipt === null) {
                throw SifException::conflict('UC030 continuation evidence changed during selection');
            }
            $receipts->verify($db, $queue, $receipt, $this->continuationContext);
            return 'CERTIFIED';
        }
        // No UC030/031 certificate exists. This is scheduling-only: the
        // original DEAD_LETTER, REJECTED and open incident remain unchanged.
        return $this->confirmedRejection->allows($db, $queue) ? 'CONTINUABLE' : 'BLOCKING';
    }
}
