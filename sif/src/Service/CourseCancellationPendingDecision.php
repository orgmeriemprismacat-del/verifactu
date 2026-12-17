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
     * An inventory is not proof of net fiscal coverage. Both sessions are
     * owned and locked by the server; independent proof readers are required.
     */
    public function inspect(PDO $web,int $enrollment,\Closure $protection,\Closure $receiptApproval): array
    {
        $this->assertTransaction($enrollment);
        $queue = new PendingRefundCases($this->db);
        // Same canonical receipt-only evidence used by reservation; no
        // preview-supplied owner or fabricated consent for a destination.
        $commercialEvidence=$queue->receiptCommercialEvidence($web,$protection,$receiptApproval);
        $reader = new TransitionalEnrollmentFundSnapshot();
        // Keep the shared enrollment lock order; inspect fiscal documents before
        // attempting attribution so unpaid invoices are never silently discarded.
        $held = $queue->reservations($enrollment);
        $invoices = $reader->inspectInvoiceReceipts($this->db, $enrollment);
        try {
            $source = $reader->read($this->db, $enrollment, $commercialEvidence);
            $availability = PendingRefundCases::availabilityForLots($source, $held);
        } catch (\DomainException | \Prisma\Sif\Exception\SifException $e) {
            if (!$this->db->inTransaction() || !$web->inTransaction()) {
                throw new \LogicException('Cancellation evidence transaction lost',0,$e);
            }
            $availability = ['status'=>'REVIEW', 'reason'=>'UNVERIFIED_FUNDS',
                'available_cents'=>0, 'available_by_lot'=>[]];
        }
        if (!$this->db->inTransaction() || !$web->inTransaction()) {
            throw new \LogicException('Cancellation evidence transaction lost');
        }
        return ['enrollment_id'=>$enrollment, 'availability'=>$availability,
            'existing_reserved_by_lot'=>$held, 'invoice_diagnostics'=>$invoices,
            'fiscal_review_required'=>$invoices !== []];
    }

    /**
     * Reuse the FAC044 owner (#2181), including zero-money fiscal cases.
     * readApproved must load the persisted authorization/manifest under the
     * existing enrollment lock. No browser balance or invented approval.
     * The event is correlation only: the origin is edition + enrollment.
     * FAC044 composes the receipt-only #2179 reader, without transfer consent.
     * Optional refundConfig is trusted server configuration, never the
     * manifest or HTTP input; needed only for verified partial-case reuse.
     */
    public function reserve(PDO $web,string $eventId,string $edition,int $enrollment,string $actor,
        string $name,callable $readApproved,\Closure $protection,\Closure $receiptApproval,?array $refundConfig=null):?string
    {
        $this->assertTransaction($enrollment);
        self::originKey($edition,$enrollment,$eventId);
        return (new PendingRefundCases($this->db))->reserveCourseCancellationWithReceiptEvidence(
            $web,$enrollment,$edition,$actor,$name,
            function(PDO $db,int $id,string $key) use($eventId,$edition,$enrollment,$readApproved):array {
                if ($db!==$this->db || !$db->inTransaction() || $id!==$enrollment || $key!==$edition)
                    throw new \DomainException('Cancellation approval scope differs');
                $approved=$readApproved($db,$id,$key);
                if (!is_array($approved) || ($approved['approved']??null)!==true
                    || ($approved['cancellation_event']??null)!==$eventId
                    || ($approved['enrollment_id']??null)!==$id || ($approved['edition']??null)!==$key)
                    throw new \DomainException('Missing persisted cancellation approval');
                // FAC044 validates the released cents, exact lots, grants,
                // reason/date/fiscal status and existing reservations itself.
                return $approved;
            },$protection,$receiptApproval,$refundConfig);
    }

    /** Same origin identity as FAC044 and #2182. Reopening and cancelling
     * again does not create a second case for an existing enrollment. */
    public static function originKey(string $edition,int $enrollment,string $eventId):string
    {
        if (trim($edition)==='' || strlen($edition)>160 || $enrollment<=0
            || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$eventId))
            throw new \DomainException('Invalid cancellation event identity');
        return 'ANUL_CURS:'.hash('sha256',json_encode([$edition,$enrollment],JSON_THROW_ON_ERROR));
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
