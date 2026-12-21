<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/**
 * Economic receiver for course cancellation (#2177/#2178).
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

    /** CUR010 post-commit economic handoff. The batch owner supplies the
     * exact persisted manifest/approval and continuous all-channel lease;
     * FAC044 itself verifies the existing UC006 committed journal and calls
     * its original reservation/reuse writer. No academic or PAY mutation.
     * The owner retains both sessions and the lease through its commit.
     */
    public function executeCommittedChild(PDO $web,string $eventId,string $edition,int $enrollment,
        string $actor,string $name,\Closure $readHandoff,\Closure $protection,\Closure $receiptApproval,
        \Closure $fenceCurrent,?array $refundConfig=null):?string
    {
        $this->assertTransaction($enrollment);
        if (getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1') throw new \DomainException('FAC044 writes disabled');
        CourseReceiptOwnershipJournal::assertEvidenceConnections($this->db,$web);
        self::originKey($edition,$enrollment,$eventId);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($this->db,[$enrollment]);
        $source=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$enrollment);
        $scope=[$enrollment=>['idpag'=>$source['idpag'],'before_cents'=>$source['payment_cents']]];
        if ($source['state']!=='X' || $fenceCurrent($this->db,$web,$scope)!==true)
            throw new \DomainException('CUR010 committed child or shared fence unavailable');
        $q=$web->prepare('SELECT `ANY`,MES,CURS FROM inscripcions WHERE ID=? FOR UPDATE');
        $q->execute([$enrollment]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || sprintf('%s:%02d:%s',$rows[0]['ANY'],(int)$rows[0]['MES'],$rows[0]['CURS'])!==$edition)
            throw new \DomainException('CUR010 edition differs');
        $handoff=$readHandoff($this->db,$web,$eventId,$edition,$enrollment);
        if (!is_array($handoff)) throw new \DomainException('CUR010 handoff unavailable');
        // An approval/provider response is not authority for the frozen roster.
        // Match it against the durable edition event before touching FAC044.
        $root=(new \Prisma\Sif\Repository\EditionCancellationManifestRepository())
            ->child($this->db,$eventId,$edition,$enrollment,$actor);
        foreach (['manifest','child_key','baixa_request'] as $field)
            if (($handoff[$field]??null)!==$root[$field])
                throw new \DomainException('CUR010 handoff differs from persisted root');
        $request=self::childRequest($handoff,$eventId,$edition,$enrollment,$actor);
        $case=(new \Prisma\Sif\Repository\EnrollmentCancellationCaseRepository(new \Prisma\Sif\Domain\UuidGenerator()))
            ->findByRequestId($this->db,$request,true);
        if (!is_array($case)) throw new \DomainException('CUR010 original cancellation unavailable');
        $decision=json_decode((string)($case['DECISION_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        $result=json_decode((string)($case['RESULT_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        $approved=self::committedApproval($handoff,$case,$decision,$result,$enrollment,$actor);
        if (!EnrollmentCancellationReservation::traceMatches($this->db,$case,$decision,$result))
            throw new \DomainException('CUR010 durable UC006 trace differs');
        $redsys=CourseTermsFundEvidence::verifiedReceiptReader($receiptApproval);
        $ownership=static function(PDO $s,PDO $w,string $lot,array $root,array $row,?array $target)use($redsys,$receiptApproval):array {
            if ($target!==null) return [];
            $bank=AccountingReceiptOwnership::readPrivateCurrent($s,$w,$lot,$root,$row);
            if ($bank===null) return $redsys($s,$w,$lot,$root,$row);
            if ($bank===[]) return [];
            $proof=PendingRefundBankReceiptEvidence::scope($s,$lot,$root,$row,$bank['owner_key'],$bank['evidence_ref']);
            return $receiptApproval($s,$w,$proof)===true
                ?PendingRefundBankReceiptEvidence::read($s,$w,$lot,$root,$row,$proof):[];
        };
        $commercial=new TransitionalEnrollmentCommercialEvidence($web,$protection,$ownership);
        $id=(new PendingRefundCases($this->db))->reserveCourseCancellation($enrollment,$edition,$actor,$name,
            static fn()=>$approved,$commercial,$refundConfig);
        if ($readHandoff($this->db,$web,$eventId,$edition,$enrollment)!==$handoff
            || $fenceCurrent($this->db,$web,$scope)!==true)
            throw new \DomainException('CUR010 handoff or continuous fence changed');
        CourseReceiptOwnershipJournal::assertEvidenceConnections($this->db,$web);
        return $id;
    }

    /** Exact #2193 roster/child identity; do not reconstruct it from WEB. */
    public static function childRequest(array $handoff,string $event,string $edition,int $enrollment,string $actor):string
    {
        $m=$handoff['manifest']??null;$request=$handoff['baixa_request']??null;
        $digest=$m['digest']??null;
        if (!is_array($m)||!is_string($digest)||!is_string($request)
            || !preg_match('/^CANCEL-[a-f0-9]{32}$/D',$request)
            || ($m['event_uuid']??null)!==$event || ($m['edition_id']??null)!==$edition
            || ($m['actor']??null)!==$actor || ($m['reason']??null)!=='CURS ANUL·LAT'
            || ($m['target_state']??null)!=='ANUL·LAT' || !is_array($m['children']??null)
            || !is_string($m['operation_id']??null) || !preg_match('/^[A-Za-z0-9._:-]{1,80}$/D',$m['operation_id']))
            throw new \DomainException('CUR010 invalid owner manifest');
        unset($m['digest']);
        if (!hash_equals($digest,hash('sha256',json_encode($m,JSON_THROW_ON_ERROR))))
            throw new \DomainException('CUR010 manifest digest differs');
        $key='CUR010-'.hash('sha256',$m['operation_id'].':'.$enrollment);
        $matches=0;
        foreach ($m['children'] as $c) if (($c['enrollment_id']??null)===$enrollment) {
            if (($c['original_state']??null)!=='0'||($c['child_key']??null)!==$key)
                throw new \DomainException('CUR010 invalid child');
            $matches++;
        }
        if ($matches!==1 || ($handoff['child_key']??null)!==$key)
            throw new \DomainException('CUR010 child not bound');
        return $request;
    }

    /** No new positive reservation if UC006 already retained/disposed of
     * the money. Reuse an existing hold or a verified zero-money disposition.
     * Partial/closed histories remain subject to FAC044 reuse/UC028 guards. */
    public static function committedApproval(array $handoff,array $case,mixed $decision,mixed $result,
        int $enrollment,string $actor):array
    {
        $a=$handoff['approval']??null;$academic=$result['academic']??null;
        if (!is_array($a)||!is_array($decision)||!is_array($result)||!is_array($academic)
            || ($case['REQUEST_ID']??null)!==($handoff['baixa_request']??null)
            || (string)($case['ENROLLMENT_ID']??'')!==(string)$enrollment || ($case['ACTOR_ID']??null)!==$actor
            || !in_array($case['STATE']??null,['ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED'],true)
            || ($decision['mode']??null)!=='INTRA_2008'
            || !is_string($case['DECISION_HASH']??null)
            || ($handoff['baixa_decision_hash']??null)!==$case['DECISION_HASH']
            || !hash_equals($case['DECISION_HASH'],hash('sha256',json_encode($decision,
                JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR)))
            || ($academic['result']??null)!=='SUCCEEDED'
            || !in_array($academic['legacy_status']??null,['CANCELLED','ALREADY_CANCELLED'],true)
            || !CourseReceiptOwnershipJournal::uuid($academic['uuid_academic_event']??null)
            || ($handoff['uuid_academic_event']??null)!==$academic['uuid_academic_event']
            || ($a['approved']??null)!==true || ($a['enrollment_id']??null)!==$enrollment
            || ($a['edition']??null)!==($handoff['manifest']['edition_id']??null)
            || ($a['cancellation_event']??null)!==($handoff['manifest']['event_uuid']??null)
            || !is_int($a['released_cents']??null) || $a['released_cents']<0
            || !array_key_exists('reservation_id',$result))
            throw new \DomainException('CUR010 committed UC006 approval differs');
        $reservation=$result['reservation_id'];
        if ($reservation!==null) {
            if (!CourseReceiptOwnershipJournal::uuid($reservation)||($case['UUID_CASE']??null)!==$reservation
                || ($a['case_id']??null)!==$reservation || ($a['reuse']['case_id']??null)!==$reservation
                || ($a['reuse']['baixa_event']??null)!==$reservation || $a['released_cents']<=0)
                throw new \DomainException('CUR010 must reuse canonical UC006 case');
        } elseif ($a['released_cents']!==0 || isset($a['reuse']) || ($decision['paid']??null)!==0) {
            throw new \DomainException('CUR010 cannot infer a new financial disposition');
        }
        return $a;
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
