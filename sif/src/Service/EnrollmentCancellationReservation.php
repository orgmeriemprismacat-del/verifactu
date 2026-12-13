<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;

/**
 * #2008 internal producer. Only the transaction owner may call this after
 * approving the decision and resolving the fiscal effect. Never pass an HTTP
 * payload, a WEB draft or an unverified list of lots as the approval.
 */
final class EnrollmentCancellationReservation
{
    public function __construct(private PDO $db, private EnrollmentCancellationCaseRepository $cases) {}

    /** Join the SIF transaction. The caller must persist the returned id with
     * the decision and roll back the whole transaction on any exception.
     * $parts is the approved movement UUID => cents allocation, never FIFO.
     */
    public function reserveApproved(
        string $request, string $actor, string $actorName, array $approved,
        array $display, array $parts, array $grants, callable $commercialEvidence
    ): ?string {
        if (getenv('SIF_ENV') !== 'development' || !$this->db->inTransaction()
            || !is_callable([PendingRefundCases::class, 'cancellationDecision'])
            || !method_exists(PendingRefundCases::class, 'reserveCancellation')) {
            throw new \LogicException('DEV transaction and pending refund service required');
        }
        $lockedCase = $this->cases->findByRequestId($this->db, $request, true);
        $id = (int)($lockedCase['ENROLLMENT_ID'] ?? 0);
        $uuid = $lockedCase['UUID_CASE'] ?? '';
        if ($id < 1 || $actor === '' || ($lockedCase['ACTOR_ID'] ?? null) !== $actor
            || !is_string($uuid) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $uuid)
            || ($lockedCase['REQUEST_ID'] ?? null) !== $request || !preg_match('/^CANCEL-[a-f0-9]{32}$/D', $request)
            || ($approved['request_id'] ?? null) !== $request || ($approved['enrollment_id'] ?? null) !== $id
            || ($lockedCase['STATE'] ?? null) !== 'DECISION_REQUIRED'
            || empty($lockedCase['SNAPSHOT_HASH']) || ($approved['snapshot_hash'] ?? null) !== $lockedCase['SNAPSHOT_HASH']) {
            throw new \DomainException('Cancellation approval does not match the locked case');
        }
        foreach (['paid','refund','hold','keep'] as $field) {
            if (!is_int($approved[$field] ?? null) || $approved[$field] < 0) {
                throw new \DomainException('Invalid cancellation amounts');
            }
        }
        $choice = $approved['choice'] ?? '';
        $paid = $approved['paid'];
        $refund = $approved['refund'];
        $review = PendingRefundCases::cancellationDecision($choice, $paid, $refund);
        if (($paid === 0 && $choice !== 'NO_PAYMENT')
            || $approved['hold'] !== ($review ? $paid : 0)
            || $approved['keep'] !== ($review ? 0 : $paid - $refund)) {
            throw new \DomainException('Cancellation remainder mismatch');
        }
        $lots = [];
        ksort($parts, SORT_STRING);
        foreach ($parts as $lot => $cents) {
            $lots[$lot] = ['enrollment_id' => $id, 'cents' => $cents];
        }
        // Keep the origin stable across retries. The queue checks the original
        // payload and locks the authoritative #2182 snapshot on first insert.
        $display['reference'] = $request;
        unset($display['notes']);
        ksort($display, SORT_STRING);
        return (new PendingRefundCases($this->db))->reserveCancellation(
            $uuid, $id, $choice, $paid, $refund, $uuid, $actor, $actorName,
            $display, $lots, $grants, $commercialEvidence
        );
    }
}
