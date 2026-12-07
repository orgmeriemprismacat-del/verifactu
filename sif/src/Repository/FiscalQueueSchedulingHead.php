<?php
declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\{AeatRejectedHeadPolicy, AeatReviewedHeadReceipt,
    AeatDefinitiveRejectionContinuationProof};

/**
 * Shared FIFO read model. A definitive, evidence-anchored AEAT rejection
 * may be bypassed for DELIVERY scheduling only when explicitly enabled.
 * The original DEAD_LETTER, fiscal record and unresolved incident are NEVER
 * changed. Unknown, duplicate or inconsistent results remain blocking.
 */
final class FiscalQueueSchedulingHead
{
    public const CONTRACT = 'UC030_UC031_TERMINAL_V1';

    private AeatRejectedHeadPolicy $continuationPolicy;
    private array $continuationContext;
    private bool $continueVerifiedRejections;

    public function __construct(?AeatRejectedHeadPolicy $continuationPolicy = null, array $context = [])
    {
        $this->continuationPolicy = $continuationPolicy ?? AeatRejectedHeadPolicy::fromEnvironment();
        // OFF keeps the integrated UC031 path independent of dormant UC030
        // configuration and evidence. Every enabled consumer uses the same
        // context validation, including the worker, claim and read models.
        $this->continuationContext = $this->continuationPolicy->enabled()
            ? AeatRejectedHeadPolicy::context($context) : [];
        // Explicit feature gate; OFF by default, independent of UC030/UC031.
        // The same policy is read by the serial worker, claim and preflight.
        $mode = getenv('SIF_AEAT_MODE') ?: getenv('SIF_AEAT_TRANSPORT_MODE');
        $this->continueVerifiedRejections =
            getenv('SIF_AEAT_VERIFIED_REJECTION_CONTINUE_ENABLED') === '1'
            && in_array(getenv('SIF_ENV'), ['development', 'test', 'preproduction', 'production'], true)
            && in_array($mode, ['test', 'production'], true);
    }

    public function next(\PDO $db, bool $forUpdate = false, ?int $startAfter = null): ?array
    {
        if ($startAfter !== null && $startAfter < 1) {
            throw new \InvalidArgumentException('Invalid AEAT FIFO cursor.');
        }
        $after = $startAfter;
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
                || $this->disposition($db, $row) === 'BLOCKED') {
                return $row;
            }
            // Only the DELIVERY head advances. The rejected row remains
            // DEAD_LETTER and the unresolved incident remains untouched.
            // No invoice/record/attempt is rewritten or resent here.
            $after = (int) $row['ID'];
        }
    }

    /** Counts retain historical DEAD_LETTER; only verified links are non-blocking. */
    public function terminalCounts(\PDO $db): array
    {
        $query = $db->query("SELECT * FROM fiscal_queue WHERE STATUS = 'DEAD_LETTER' ORDER BY ID");
        if ($query === false) throw new \RuntimeException('Fiscal queue terminal count query failed');
        $total = $resolved = $continued = $blocked = 0;
        while (($row = $query->fetch(\PDO::FETCH_ASSOC)) !== false) {
            if (!is_array($row)) {
                throw new \UnexpectedValueException('Invalid fiscal queue terminal row');
            }
            $total++;
            $state = $this->disposition($db, $row);
            if ($state === 'RESOLVED') {
                $resolved++;
            } elseif ($state === 'CONTINUED_REJECTED') {
                $continued++;
            } else {
                $blocked++;
            }
        }
        // "unresolved" retains its historical meaning: a continued rejection
        // still needs fiscal correction in the intranet. Only "blocked" is
        // relevant to AEAT delivery availability.
        $result = [
            'total' => $total, 'resolved' => $resolved,
            'unresolved' => $total - $resolved,
        ];
        // Preserve the exact historic contract with this feature OFF.
        if ($this->continueVerifiedRejections) {
            $result['continued'] = $continued;
            $result['blocked'] = $blocked;
        }
        return $result;
    }

    /**
     * The two human/approved certificates remain distinct and outrank any
     * automatic continuation. A broken certificate is NEVER bypassed.
     * @return 'RESOLVED'|'CONTINUED_REJECTED'|'BLOCKED'
     */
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
                return 'RESOLVED';
            } catch (SifException $error) {
                // Preserve UC031's existing blocked-head behavior for invalid
                // certificate content. Infrastructure failures must escape;
                // never use verified()'s broad catch as a fallback to UC030.
                if (in_array($error->getCode(), [409, 422], true)) return 'BLOCKED';
                throw $error;
            } catch (\JsonException) {
                return 'BLOCKED'; // Malformed stored certificate JSON is not a SQL failure.
            }
        }
        if (isset($present[AeatReviewedHeadReceipt::ACTION])) {
            $receipts = new AeatReviewedHeadReceipt();
            $receipt = $receipts->find($db, (int) $id);
            if ($receipt === null) {
                throw SifException::conflict('UC030 continuation evidence changed during selection');
            }
            $receipts->verify($db, $queue, $receipt, $this->continuationContext);
            return 'RESOLVED';
        }
        if (!$this->continueVerifiedRejections) {
            return 'BLOCKED';
        }
        try {
            (new AeatDefinitiveRejectionContinuationProof())->assertContinuable($db, $queue);
            return 'CONTINUED_REJECTED';
        } catch (SifException $error) {
            // A malformed/uncertain/duplicate rejection remains the head.
            // Infrastructure failures must escape, never be swallowed as a
            // business decision or an implicit permission to continue.
            if (in_array($error->getCode(), [409, 422], true)) {
                return 'BLOCKED';
            }
            throw $error;
        } catch (\JsonException) {
            return 'BLOCKED';
        }
    }
}
