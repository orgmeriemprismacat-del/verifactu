<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/**
 * Unwired producer for course cancellation (#2177/#2178).
 * Only trusted, durable, server-side manifests from the bulk academic workflow.
 * No financial movement, invoice mutation, PAY call or academic write here.
 * Requires the shared #2181/#2182 services and their transaction/lock contracts.
 */
final class CourseCancellationPendingDecision
{
    public function __construct(private PDO $db) {}

    /**
     * Independent fiscal inspection even when no money is available.
     * An inventory is not proof of net fiscal coverage.
     */
    public function inspect(int $enrollment, callable $commercialEvidence): array
    {
        $this->assertTransaction($enrollment);
        $queue = new PendingRefundCases($this->db);
        $reader = new TransitionalEnrollmentFundSnapshot();
        // Keep the shared enrollment lock order; inspect fiscal documents before
        // attempting attribution so unpaid invoices are never silently discarded.
        $held = $queue->reservations($enrollment);
        $invoices = $reader->inspectInvoiceReceipts($this->db, $enrollment);
        try {
            $source = $reader->read($this->db, $enrollment, $commercialEvidence);
            $availability = PendingRefundCases::availabilityForLots($source, $held);
        } catch (\DomainException | \Prisma\Sif\Exception\SifException) {
            $availability = ['status'=>'REVIEW', 'reason'=>'UNVERIFIED_FUNDS',
                'available_cents'=>0, 'available_by_lot'=>[]];
        }
        return ['enrollment_id'=>$enrollment, 'availability'=>$availability,
            'existing_reserved_by_lot'=>$held, 'invoice_diagnostics'=>$invoices,
            'fiscal_review_required'=>$invoices !== []];
    }

    /**
     * Reserve a previously persisted, canonical manifest. The same manifest
     * (including actor, reason, display and exact lots) must be replayed after
     * uncertainty, NOT rebuilt from the post-reservation available balance.
     * Existing individual-case reservations are not claimed or reassigned.
     */
    public function reserve(
        string $eventId, int $enrollment, string $caseId, string $actor,
        string $name, array $display, array $parts, array $grants,
        callable $commercialEvidence
    ): string {
        $this->assertTransaction($enrollment);
        if (!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $eventId)
            || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $caseId)
            || trim((string)($display['session_label'] ?? '')) === ''
            || trim((string)($display['reason'] ?? '')) === ''
            || $parts === []) {
            throw new \DomainException('Missing durable cancellation identity, edition, reason or receipt lots');
        }
        $display['origin'] = 'Anul·lació de curs';
        unset($display['kept_at_origin_cents'], $display['destination_enrollment_id']);
        ksort($display, SORT_STRING);
        ksort($parts, SORT_STRING);
        $lots = [];
        foreach ($parts as $lot => $cents) {
            if (!is_int($cents) || $cents <= 0) {
                throw new \DomainException('Invalid verified receipt amount');
            }
            $lots[$lot] = ['enrollment_id'=>$enrollment, 'cents'=>$cents];
        }
        // Direct shared API: reserveCancellation() is individual-only and
        // hardcodes Baixa. true => DECISION_REQUIRED, zero authorized.
        // reserveDirect revalidates the exact lots under the shared lock and
        // returns the same case for an identical origin and input hash.
        return (new PendingRefundCases($this->db))->reserveDirect(
            $caseId, self::originKey($eventId, $enrollment), $actor, $name,
            $display, $lots, $grants, true, $commercialEvidence
        );
    }

    public static function originKey(string $eventId, int $enrollment): string
    {
        if ($enrollment <= 0 || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $eventId)) {
            throw new \DomainException('Invalid cancellation event identity');
        }
        return 'COURSE_CANCELLATION:'.$eventId.':'.$enrollment;
    }

    private function assertTransaction(int $enrollment): void
    {
        if (getenv('SIF_ENV') !== 'development' || !$this->db->inTransaction()
            || $this->db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
            || $enrollment <= 0 || !class_exists(PendingRefundCases::class)
            || !class_exists(TransitionalEnrollmentFundSnapshot::class)) {
            throw new \LogicException('DEV and shared locked services required');
        }
    }
}
