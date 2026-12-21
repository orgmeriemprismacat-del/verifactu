<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/** Read-only discovery for the existing projector journal. No second queue or
 * ACK writer. A candidate is NOT an authorized or validated recovery plan. */
final class TransitionalProjectionRecoveryQueue
{
    public function pendingOperations(PDO $db, int $limit = 50, ?string $after = null): array
    {
        if ($db->inTransaction() || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || $limit < 1 || $limit > 100 || ($after !== null && !self::operation($after))) {
            throw new \LogicException('Invalid projection recovery discovery scope');
        }
        // Scan only PREPAREs without an exact causal ACK. The full journal
        // decoder and recover() remain the authority (including all siblings).
        // A bad or duplicate ACK is not repaired here; it remains REVIEW.
        $sql = "SELECT DISTINCT p.CORRELATION_ID FROM sif_audit_event p
            WHERE p.RESOURCE_TYPE='TRANSITIONAL_FUND_PROJECTION'
              AND p.ACTION='FUND_PROJECTION_PREPARED' AND p.RESULT='PENDING'
              AND NOT EXISTS (SELECT 1 FROM sif_audit_event a
                WHERE a.RESOURCE_TYPE=p.RESOURCE_TYPE
                  AND a.CORRELATION_ID=p.CORRELATION_ID AND a.RESOURCE_ID=p.RESOURCE_ID
                  AND a.ACTION='FUND_PROJECTION_ACK' AND a.RESULT='APPLIED'
                  AND a.CAUSATION_ID=p.UUID_EVENT AND a.AFTER_HASH=p.AFTER_HASH)";
        $args = [];
        if ($after !== null) {
            $sql .= ' AND p.CORRELATION_ID>?';
            $args[] = $after;
        }
        $sql .= ' ORDER BY p.CORRELATION_ID LIMIT '.($limit+1);
        $q = $db->prepare($sql);
        if (!$q instanceof \PDOStatement || !$q->execute($args)) {
            throw new \RuntimeException('Projection recovery discovery unavailable');
        }
        $operations = $q->fetchAll(PDO::FETCH_COLUMN);
        if (!is_array($operations) || count($operations)>$limit+1) {
            throw new \DomainException('REVIEW: invalid projection candidate page');
        }
        $previous=$after;
        foreach ($operations as $operation) {
            if (!self::operation($operation) || ($previous!==null && strcmp($previous,$operation)>=0)) {
                throw new \DomainException('REVIEW: malformed projection operation identity');
            }
            $previous=$operation;
        }
        $more=count($operations)>$limit;
        if ($more) array_pop($operations);
        return ['operations'=>$operations,'next_cursor'=>$more?$operations[count($operations)-1]:null];
    }

    public static function operation(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D',$value)===1;
    }
}
