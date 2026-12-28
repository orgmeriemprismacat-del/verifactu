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
        $commercialEvidence=$queue->receiptCommercialEvidence($web,$protection,$receiptApproval,null,true);
        $reader = new TransitionalEnrollmentFundSnapshot();
        // Keep the shared enrollment lock order; inspect fiscal documents before
        // attempting attribution so unpaid invoices are never silently discarded.
        $held = $queue->reservations($enrollment);
        $invoices = $reader->inspectInvoiceReceipts($this->db, $enrollment);
        try {
            $source = $reader->read($this->db, $enrollment, $commercialEvidence);
            $source=Fac044OriginalTpvReturn::scoped($this->db,$enrollment,$source);
            $availability = PendingRefundCases::availabilityForLots($source, $held,$source['original_tpv_scope']??null);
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
        $source=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$enrollment,true);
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
        self::childRequest($handoff,$eventId,$edition,$enrollment,$actor);
        $committed=$this->readCommittedChild($eventId,$edition,$enrollment,$actor);
        foreach (['baixa_request','baixa_decision_hash','uuid_academic_event'] as $field)
            if (($handoff[$field]??null)!==$committed[$field])
                throw new \DomainException('CUR010 provider differs from committed UC006');
        $approved=self::committedApproval($handoff,$committed['case'],$committed['decision'],
            $committed['result'],$enrollment,$actor);
        $redsys=CourseTermsFundEvidence::verifiedReceiptReader($receiptApproval);
        $ownership=static function(PDO $s,PDO $w,string $lot,array $root,array $row,?array $target)use($redsys,$receiptApproval):array {
            if ($target!==null) return [];
            try{
                $bank=AccountingReceiptOwnership::readPrivateCurrent($s,$w,$lot,$root,$row);
                if ($bank===null) return $redsys($s,$w,$lot,$root,$row);
            }catch(\Prisma\Sif\Exception\SifException $e){
                if($e->getCode()===503)return [];
                throw $e;
            }
            if ($bank===[]) return [];
            $proof=PendingRefundBankReceiptEvidence::scope($s,$lot,$root,$row,$bank['owner_key'],$bank['evidence_ref']);
            return $receiptApproval($s,$w,$proof)===true
                ?PendingRefundBankReceiptEvidence::read($s,$w,$lot,$root,$row,$proof):[];
        };
        $commercial=new TransitionalEnrollmentCommercialEvidence($web,$protection,$ownership,allowHistoricalCourseChange:true);
        if(self::nativeDirectHandoff($committed,$approved)) {
            // readCommittedChild already verified the UC006 monetary/fiscal
            // trace. The receiver re-reads the exact original charge and lots.
            $fiscal=Fac044NativeDisposition::fiscal($this->db,$approved['display']['original_tpv_scope']);
            if($fiscal['net_cents']!==0||$fiscal['rectification']!==$committed['decision']['uuid_rectifying_invoice'])
                throw new \DomainException('CUR010 native fiscal disposition changed');
            $commercial=static function(PDO $db,int $id,array $roots)use($source,$approved):array {
                if($id!==$source['enrollment_id']||$source['payment_cents']!==$approved['released_cents'])
                    throw new \DomainException('CUR010 native reservation baseline changed');
                return ['web_cents'=>$source['payment_cents'],'protected_cents'=>0,'verified_lots'=>[]];
            };
        }
        elseif(self::historicalFullHold($committed,$approved)){
            // The original UC006 authority hash binds this exact economic
            // owner. Re-read all original evidence rather than requiring a
            // second independently provisioned approval of the same hold.
            $commercial=self::historicalCommercial($this->db,$web,$source,$committed,$approved);
        }
        if (self::unpaidFiscalDecision($committed['decision'],$committed['result'])) {
            self::assertUnpaidFiscalCurrent($this->db,$web,$source,$committed);
        } elseif (!isset($committed['decision']['mode'])) {
            // The ordinary zero-payment UC006 path has no V5 reservation.
            // Recheck actual current funds and fiscal documents under the
            // same lease; a late receipt or invoice must enter REVIEW.
            $reader=new TransitionalEnrollmentFundSnapshot();
            if ($source['payment_cents']!==0 || $reader->inspectInvoiceReceipts($this->db,$enrollment)!==[])
                throw new \DomainException('CUR010 ordinary zero child has fiscal/payment evidence');
            $live=$reader->read($this->db,$enrollment,$commercial);
            if (($live['ledger_cents']??null)!==0 || ($live['web_cents']??null)!==0
                || ($live['receipts_verified']??null)!==true || ($live['eligible_lots']??null)!==[])
                throw new \DomainException('CUR010 ordinary zero child has unverified funds');
        }
        $id=(new PendingRefundCases($this->db))->reserveCourseCancellation($enrollment,$edition,$actor,$name,
            static fn()=>$approved,$commercial,$refundConfig);
        if (TransitionalCourseChangeEventBinding::digest($readHandoff($this->db,$web,$eventId,$edition,$enrollment))!==TransitionalCourseChangeEventBinding::digest($handoff)
            || $fenceCurrent($this->db,$web,$scope)!==true)
            throw new \DomainException('CUR010 handoff or continuous fence changed');
        CourseReceiptOwnershipJournal::assertEvidenceConnections($this->db,$web);
        // Same transaction as the original FAC044 reconciliation; a lost
        // reply is recoverable without making a second financial decision.
        (new \Prisma\Sif\Repository\EditionCancellationManifestRepository())
            ->recordChildAck($this->db,$root,$committed,$id,$approved['released_cents']);
        return $id;
    }

    public static function unpaidFiscalDecision(array $d,array $r):bool
    {
        return ($d['mode']??null)==='INTRA_2008'&&($d['economic_action']??null)==='NO_PAYMENT'
            &&($d['fiscal_action']??null)==='RECTIFICATION_COMPLETED'
            &&($d['paid']??null)===0&&($d['keep']??null)===0&&($d['refund']??null)===0&&($d['hold']??null)===0
            &&($d['obligation_disposition']??null)==='UNCHANGED'&&is_int($d['price_cents']??null)&&$d['price_cents']>0
            &&CourseReceiptOwnershipJournal::uuid($d['uuid_original']??null)
            &&CourseReceiptOwnershipJournal::uuid($d['uuid_rectifying_invoice']??null)&&$d['uuid_original']!==$d['uuid_rectifying_invoice']
            &&CourseReceiptOwnershipJournal::uuid($d['classification_event_uuid']??null)
            &&array_key_exists('reservation_id',$r)&&$r['reservation_id']===null&&($r['refund_confirmed']??null)===false;
    }

    /** Independent FAC044 readback of UC006's zero-money fiscal resolution.
     * A late receipt, new document, hold, or changed price requires review. */
    public static function assertUnpaidFiscalCurrent(PDO $db,PDO $web,array $source,array $committed):void
    {
        $d=$committed['decision'];$r=$committed['result'];$id=$source['enrollment_id'];
        if (!$db->inTransaction()||!$web->inTransaction()||!self::unpaidFiscalDecision($d,$r)||$source['state']!=='X'
            ||$source['payment_cents']!==0||$source['price_cents']!==$d['price_cents']
            ||(new PendingRefundCases($db))->reservations($id)!==[])
            throw new \DomainException('CUR010 unpaid fiscal disposition changed');
        $prior=$web->prepare('SELECT `DATA PAG` FROM inscripcions WHERE ID=? FOR UPDATE');
        $prior->execute([$id]);$dates=$prior->fetchAll(PDO::FETCH_COLUMN);
        if (count($dates)!==1||!in_array((string)$dates[0],['','0000-00-00','0000-00-00 00:00:00'],true))
            throw new \DomainException('CUR010 unpaid fiscal payment date changed');
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$id]);
        $live=(new EnrollmentCancellationSnapshotService($db,new \Prisma\Sif\Repository\InvoiceReadRepository(),
            new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator())))->resolve($id);
        if (($live['fiscal_roots'][0]['enrollment_attribution']??null)!=='EXCLUSIVE_OR_SINGLE_ENROLLMENT'
            || !EnrollmentCancellationReservation::unpaidScope($db,$live,$id,$d,$d['price_cents']))
            throw new \DomainException('CUR010 unpaid fiscal documents or funds changed');
        $rect=array_column($live['invoices'],null,'uuid_factura')[$d['uuid_rectifying_invoice']]??[];
        if (($rect['estat_factura']??null)!=='ISSUED') throw new \DomainException('CUR010 rectifying invoice no longer issued');
        EnrollmentCancellationApprovalProducer::checkFiscal($db,$d);
    }

    /** A possible historical full hold is not itself an approval. The
     * independent evidence and original authority hash are rechecked below. */
    public static function historicalFullHold(array $committed,array $approval):bool
    {
        $d=$committed['decision']??[];$r=$approval['reuse']??[];
        return ($d['historical_receipts']??null)===true&&!isset($approval['display']['original_tpv_scope'])
            &&($d['mode']??null)==='INTRA_2008'&&($d['economic_action']??null)==='REVIEW'
            &&($d['fiscal_action']??null)==='RECTIFICATION_COMPLETED'
            &&is_int($d['paid']??null)&&$d['paid']>0
            &&($d['hold']??null)===$d['paid']&&($d['keep']??null)===0&&($d['refund']??null)===0
            &&($d['protected_cents']??0)===0&&($approval['released_cents']??null)===$d['paid']
            &&isset($r['original_reservation'])&&!isset($r['settlements'])&&!isset($r['retention'])&&!isset($r['split_version'])
            &&CourseReceiptOwnershipJournal::uuid($d['uuid_original']??null)
            &&CourseReceiptOwnershipJournal::uuid($d['uuid_rectifying_invoice']??null);
    }

    private static function historicalCommercial(PDO $db,PDO $web,array $source,array $committed,array $approval):\Closure
    {
        $d=$committed['decision'];$id=$source['enrollment_id'];$case=$committed['case'];
        if($source['state']!=='X'||$source['payment_cents']!==$d['paid']||!is_int($source['price_cents'])
            ||!self::historicalFullHold($committed,$approval))
            throw new \DomainException('CUR010_HISTORICAL_RECEIPT_REVIEW');
        $live=(new EnrollmentCancellationSnapshotService($db,new \Prisma\Sif\Repository\InvoiceReadRepository(),
            new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator())))->resolve($id);
        if(!hash_equals($case['SNAPSHOT_HASH'],hash('sha256',json_encode($live,JSON_UNESCAPED_UNICODE
            |JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR))))
            throw new \DomainException('CUR010_HISTORICAL_SNAPSHOT_CHANGED');
        EnrollmentCancellationApprovalProducer::checkFiscal($db,$d);
        $root=$live['fiscal_roots'][0]??[];
        $rect=array_column($live['invoices'],null,'uuid_factura')[$d['uuid_rectifying_invoice']]??[];
        if(($live['invoice_count']??null)!==1||($root['uuid_factura']??null)!==$d['uuid_original']
            ||($root['enrollment_attribution']??null)!=='EXCLUSIVE_OR_SINGLE_ENROLLMENT'
            ||($rect['estat_factura']??null)!=='ISSUED'||($rect['total']??null)!=='-'.$root['total'])
            throw new \DomainException('CUR010_HISTORICAL_FISCAL_REVIEW');
        $raw=(new TransitionalEnrollmentFundSnapshot())->read($db,$id,static fn()=>[
            'web_cents'=>$source['payment_cents'],'protected_cents'=>0,'verified_lots'=>[]]);
        $proof=Cur010HistoricalReceiptEvidence::plan($db,$web,$source,$raw,$d['uuid_original']);
        $q=$db->prepare('SELECT actor_id,can_manage,can_decide FROM pending_refund_access WHERE case_id=? ORDER BY actor_id FOR UPDATE');
        $q->execute([$approval['case_id']]);$grants=[];
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $g)$grants[]=['actor_id'=>$g['actor_id'],'manage'=>(bool)$g['can_manage'],'decide'=>(bool)$g['can_decide']];
        usort($grants,static fn(array $a,array $b):int=>strcmp($a['actor_id'],$b['actor_id']));
        $hash=hash('sha256',json_encode([$proof['owner_key'],$source['idpag'],$source['price_cents'],'0',$grants],
            JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR));
        if(!hash_equals($d['authority_hash'],$hash))throw new \DomainException('CUR010_HISTORICAL_OWNER_CHANGED');
        return static function(PDO $s,int $enrollment,array $roots,?int $destination=null)use($db,$web,$source,$id,$proof,$d):array{
            if($s!==$db||$enrollment!==$id||$destination!==null||!$roots)
                throw new \DomainException('CUR010_HISTORICAL_RECEIPT_REVIEW');
            $verified=[];
            foreach($roots as $lot=>$root){
                $receipt=Cur010HistoricalReceiptEvidence::ownership($s,$web,$lot,$root,$source);
                if(Cur010HistoricalReceiptEvidence::currentInvoice($lot,$root,$id,true)!==$d['uuid_original']
                    ||TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,null,$receipt)!==$proof['owner_key'])
                    throw new \DomainException('CUR010_HISTORICAL_OWNER_CHANGED');
                $verified[$lot]=true;
            }
            return ['web_cents'=>$source['payment_cents'],'protected_cents'=>0,'verified_lots'=>$verified];
        };
    }

    /** Exact ordinary full-release reservation already committed by UC006.
     * No ownership attestation is created and no second reserve is allowed. */
    public static function nativeDirectHandoff(array $committed,array $approval):bool
    {
        $d=$committed['decision']??[];$r=$approval['reuse']??[];$scope=$approval['display']['original_tpv_scope']??null;
        return Fac044NativeDisposition::receiptScope($scope,$approval['enrollment_id']??0)
            &&($d['economic_action']??null)==='REVIEW'&&($d['fiscal_action']??null)==='RECTIFICATION_COMPLETED'
            &&($d['keep']??null)===0&&($d['refund']??null)===0&&($d['hold']??null)===($d['paid']??null)
            &&($d['protected_cents']??0)===0&&($approval['released_cents']??null)===$d['paid']
            &&isset($r['original_reservation'])&&!isset($r['settlements'])&&!isset($r['retention'])&&!isset($r['split_version'])
            &&($scope['enrollment_id']??null)===($approval['enrollment_id']??null)
            &&($scope['uuid_factura']??null)===($d['uuid_original']??null);
    }

    /** Restore the exact serialization used by the existing UC006 paid
     * executor. MySQL JSON normalizes object keys (not list ordering).
     * Reject unknown extensions instead of hashing a different decision. */
    public static function restoreDecision(array $stored,string $hash):array
    {
        $required=['release_hash','authority_hash','mode','administrative_reason','economic_action',
            'paid','refund','keep','hold','skip','tutor_hash','input_hash','source_hash','parts_hash',
            'fiscal_action','classification_event_uuid','uuid_original','uuid_rectifying_invoice'];
        $optional=['historical_receipts','accredited_by','fiscal_coverage','rectification_amounts',
            'obligation_disposition','price_cents','protected_cents'];
        $out=[];
        foreach ($required as $key) {
            if (!array_key_exists($key,$stored)) throw new \DomainException('CUR010 incomplete UC006 decision');
            $out[$key]=$stored[$key];
        }
        foreach ($optional as $key) if (array_key_exists($key,$stored)) $out[$key]=$stored[$key];
        if (count($out)!==count($stored) || !preg_match('/^[a-f0-9]{64}$/D',$hash)
            || !hash_equals($hash,hash('sha256',json_encode($out,
                JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR))))
            throw new \DomainException('CUR010 UC006 decision hash differs');
        return $out;
    }

    /** Read actual root and committed case, not provider-supplied academic
     * identifiers. The original owner must already hold the shared lease and
     * FLOW. No independent cancellation, fiscal approval, or reserve here. */
    public function readCommittedChild(string $event,string $edition,int $enrollment,string $actor):array
    {
        $this->assertTransaction($enrollment);
        (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())->lockInscription($this->db,$enrollment);
        $root=(new \Prisma\Sif\Repository\EditionCancellationManifestRepository())
            ->child($this->db,$event,$edition,$enrollment,$actor);
        $request=self::childRequest($root,$event,$edition,$enrollment,$actor);
        $case=(new \Prisma\Sif\Repository\EnrollmentCancellationCaseRepository(new \Prisma\Sif\Domain\UuidGenerator()))
            ->findByRequestId($this->db,$request,true);
        if (!is_array($case) || ($case['REQUEST_ID']??null)!==$request
            || (string)($case['ENROLLMENT_ID']??'')!==(string)$enrollment || ($case['ACTOR_ID']??null)!==$actor
            || !in_array($case['STATE']??null,['ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED'],true))
            throw new \DomainException('CUR010 committed UC006 case unavailable');
        $stored=json_decode((string)($case['DECISION_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        $result=json_decode((string)($case['RESULT_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        if (!is_array($stored) || !is_array($result))
            throw new \DomainException('CUR010 case evidence unavailable');
        $academic=$result['academic']??[];
        if (array_key_exists('mode',$stored)) {
            $decision=self::restoreDecision($stored,(string)($case['DECISION_HASH']??''));
            if ($decision['mode']!=='INTRA_2008' || $decision['skip']!==true || $decision['tutor_hash']!==null
                || !EnrollmentCancellationReservation::traceMatches($this->db,$case,$decision,$result))
                throw new \DomainException('CUR010 durable UC006 transitional trace differs');
        } else {
            // Ordinary #2211 zero/no-invoice cancellation is deliberately
            // not an INTRA_2008 V5 case. Reuse its canonical validator and
            // original operational event; never synthesize reservation_id.
            $snapshot=json_decode((string)($case['SNAPSHOT_JSON']??''),true,64,JSON_THROW_ON_ERROR);
            if (!is_array($snapshot)) throw new \DomainException('CUR010 ordinary snapshot missing');
            $decision=(new EnrollmentCancellationDecisionValidator())->validate($snapshot,$stored);
            if (!self::ordinaryZeroMatches($case,$snapshot,$stored,$decision,$result,$enrollment)
                || !$this->ordinaryZeroTraceMatches($case,$decision,$result))
                throw new \DomainException('CUR010 durable ordinary zero UC006 trace differs');
        }
        if (($decision['administrative_reason']??null)!==$root['manifest']['reason']
            || ($academic['result']??null)!=='SUCCEEDED'
            || !in_array($academic['legacy_status']??null,['CANCELLED','ALREADY_CANCELLED'],true)
            || !in_array($academic['moodle_status']??null,['REVOKED','NOT_ENROLLED','NOT_APPLICABLE'],true)
            || !CourseReceiptOwnershipJournal::uuid($academic['uuid_academic_event']??null))
            throw new \DomainException('CUR010 durable UC006 academic trace differs');
        $q=$this->db->prepare('SELECT * FROM academic_economic_state_event WHERE UUID_EVENT=? FOR UPDATE');
        $q->execute([$academic['uuid_academic_event']]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || !self::academicEventMatches($rows[0],$case,$academic))
            throw new \DomainException('CUR010 original academic event differs');
        $student=(new \Prisma\Sif\Repository\NotificationOutboxRepository(new \Prisma\Sif\Domain\UuidGenerator()))
            ->findByIdempotencyKey($this->db,'NOTIFY|ENROLLMENT_CANCELLATION|'.$request);
        if ($student!==null) throw new \DomainException('CUR010 individual student notification already exists');
        return $root+['baixa_decision_hash'=>$case['DECISION_HASH'],'uuid_academic_event'=>$academic['uuid_academic_event'],
            'case'=>$case,'decision'=>$decision,'result'=>$result,
            'individual_notice_excluded'=>($result['communication']['status']??null)==='SUPPRESSED'];
    }

    public static function ordinaryZeroMatches(array $case,array $snapshot,array $stored,array $decision,array $result,int $enrollment):bool
    {
        if (array_key_exists('mode',$stored) || !self::sameJson($stored,$decision)
            || ($case['STATE']??null)!=='COMPLETED'
            || !is_string($case['DECISION_HASH']??null) || !hash_equals($case['DECISION_HASH'],hash('sha256',json_encode($decision,
                JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR)))
            || ($snapshot['enrollment_id']??null)!==$enrollment || ($snapshot['invoice_count']??null)!==0
            || ($snapshot['related_invoice_count']??null)!==0 || ($snapshot['fiscal_status']??null)!=='NO_ISSUED_INVOICE'
            || ($snapshot['fund_source']??null)!=='SIF_PAYMENT_ALLOCATION_FALLBACK'
            || ($snapshot['fund_attribution_review_required']??null)!==false
            || ($snapshot['invoice_before_payment_detected']??null)!==false
            || ($snapshot['available_funds']??null)!=='0.00' || ($snapshot['net_paid_allocated']??null)!=='0.00'
            || ($decision['economic_action']??null)!=='NO_RETURN' || ($decision['fiscal_action']??null)!=='NO_FISCAL_EFFECT'
            || ($decision['requires_review']??null)!==false || ($decision['refund_confirmed']??null)!==false
            || ($decision['classification_event_uuid']??null)!==null || ($decision['uuid_rectifying_invoice']??null)!==null
            || ($result['economic']??null)!==[] || !array_key_exists('fund_reconciliation',$result)
            || $result['fund_reconciliation']!==null || ($result['remaining_enrollment_funds']??null)!=='0.00'
            || ($result['can_apply_academic']??null)!==true
            || ($result['fiscal']['status']??null)!=='RESOLVED' || ($result['fiscal']['action']??null)!=='NO_FISCAL_EFFECT'
            || ($result['communication']['status']??null)!=='SUPPRESSED'
            || !CourseReceiptOwnershipJournal::uuid($result['uuid_operational_event']??null)
            || array_key_exists('reservation_id',$result)) return false;
        foreach (['return_amount','credit_amount','compensation_amount','non_return_amount'] as $key)
            if (($decision[$key]??null)!=='0.00') return false;
        return true;
    }

    private function ordinaryZeroTraceMatches(array $case,array $decision,array $result):bool
    {
        $q=$this->db->prepare("SELECT o.AFTER_HASH,o.AFTER_SNAPSHOT_JSON,c.CANCELLATION_REASON
            FROM operational_event o JOIN enrollment_cancellation_event c
              ON c.UUID_OPERATIONAL_EVENT=o.UUID_OPERATIONAL_EVENT
            WHERE o.UUID_OPERATIONAL_EVENT=? AND o.OPERATION_TYPE='ENROLLMENT_CANCELLATION'
              AND o.SOURCE_TYPE='INSCRIPCIO' AND o.SOURCE_ID=? AND o.ACTOR_ID=? AND o.CORRELATION_ID=?
              AND o.UUID_FACTURA IS NULL AND o.UUID_PAYMENT IS NULL AND o.STATUS='COMPLETED'
              AND o.FISCAL_IMPACT='NO_FISCAL_EFFECT' AND o.ECONOMIC_IMPACT='NO_RETURN'
              AND c.ENROLLMENT_ID=? AND c.ECONOMIC_DECISION='NO_RETURN' AND c.FISCAL_DECISION='NO_FISCAL_EFFECT'
              AND c.UUID_RECTIFYING_INVOICE IS NULL AND c.UUID_REFUND_PAYMENT IS NULL AND c.UUID_CREDIT IS NULL
              AND c.RETURN_AMOUNT=0 AND c.CREDIT_AMOUNT=0 LIMIT 2 FOR UPDATE");
        $q->execute([$result['uuid_operational_event'],$case['ENROLLMENT_ID'],$case['ACTOR_ID'],
            'CANCELLATION|'.$case['REQUEST_ID'],$case['ENROLLMENT_ID']]);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || $rows[0]['CANCELLATION_REASON']!==$decision['administrative_reason']) return false;
        $after=json_decode((string)$rows[0]['AFTER_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        // Same immutable decision/result, ignoring later appended academic
        // and communication ACKs and MySQL object key ordering.
        $original=['economic'=>[],'fund_reconciliation'=>null,'remaining_enrollment_funds'=>'0.00',
            'fiscal'=>['status'=>'RESOLVED','action'=>'NO_FISCAL_EFFECT','classification_event_uuid'=>$decision['classification_event_uuid'],
                'uuid_rectifying_invoice'=>$decision['uuid_rectifying_invoice']],'can_apply_academic'=>true];
        $expected=['decision'=>$decision,'result'=>$original];
        return is_array($after) && self::sameJson($after,$expected)
            && hash_equals((string)$rows[0]['AFTER_HASH'],hash('sha256',json_encode($expected,
                JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)));
    }

    private static function sameJson(mixed $a,mixed $b):bool
    {
        if (!is_array($a) || !is_array($b)) return $a===$b;
        if (array_is_list($a)!==array_is_list($b) || count($a)!==count($b)) return false;
        foreach ($a as $k=>$v) if (!array_key_exists($k,$b)||!self::sameJson($v,$b[$k])) return false;
        return true;
    }

    public static function academicEventMatches(array $row,array $case,array $academic):bool
    {
        $meta=json_decode((string)($row['METADATA_JSON']??''),true);
        return is_array($meta) && ($row['UUID_EVENT']??null)===($academic['uuid_academic_event']??null)
            && (string)($row['ENROLLMENT_KEY']??'')===(string)$case['ENROLLMENT_ID']
            && ($row['ACTION']??null)==='CANCELLATION_APPLIED' && ($row['RESULT']??null)==='SUCCEEDED'
            && ($row['ACADEMIC_STATE_AFTER']??null)==='CANCELLED'
            && ($row['ACCESS_STATE_AFTER']??null)===($academic['access_state_after']??null)
            && in_array($row['ACCESS_STATE_AFTER']??null,['REVOKED','NOT_APPLICABLE'],true)
            && ($row['ECONOMIC_STATE_SNAPSHOT']??null)==='CANCELLATION_RESOLVED'
            && ($row['RULE_VERSION']??null)==='UC095-CANCELLATION-V1'
            && ($row['ACTOR_TYPE']??null)==='INTERNAL_USER'
            && ($row['ACTOR_ID']??null)===$case['ACTOR_ID']
            && ($row['CORRELATION_ID']??null)==='CANCELLATION|'.$case['REQUEST_ID']
            && ($row['REASON_CODE']??null)===$case['REASON_CODE']
            && ($meta['legacy_status']??null)===($academic['legacy_status']??null)
            && ($meta['moodle_status']??null)===($academic['moodle_status']??null);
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
            || (array_key_exists('mode',$decision) && $decision['mode']!=='INTRA_2008')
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
            || (isset($decision['mode']) && !array_key_exists('reservation_id',$result)))
            throw new \DomainException('CUR010 committed UC006 approval differs');
        if (!array_key_exists('mode',$decision)) {
            if (($case['STATE']??null)!=='COMPLETED' || ($decision['economic_action']??null)!=='NO_RETURN'
                || ($decision['fiscal_action']??null)!=='NO_FISCAL_EFFECT'
                || ($result['communication']['status']??null)!=='SUPPRESSED'
                || $a['released_cents']!==0 || isset($a['reuse']) || ($a['lots']??null)!==[]
                || ($a['fiscal_status']??null)!=='NOT_REQUIRED' || !empty($a['display']['invoices']))
                throw new \DomainException('CUR010 ordinary child can only verify absence of case');
            return $a;
        }
        $reservation=$result['reservation_id'];
        if ($reservation!==null) {
            if (!CourseReceiptOwnershipJournal::uuid($reservation)||($case['UUID_CASE']??null)!==$reservation
                || ($a['case_id']??null)!==$reservation || ($a['reuse']['case_id']??null)!==$reservation
                || ($a['reuse']['baixa_event']??null)!==$reservation || $a['released_cents']<=0)
                throw new \DomainException('CUR010 must reuse canonical UC006 case');
            if (array_key_exists('original_reservation',$a['reuse'])
                && $a['reuse']['original_reservation']!==['request_id'=>$case['REQUEST_ID'],'decision_hash'=>$case['DECISION_HASH']])
                throw new \DomainException('CUR010 original reservation approval differs');
        } elseif ($a['released_cents']!==0 || isset($a['reuse']) || ($decision['paid']??null)!==0) {
            throw new \DomainException('CUR010 cannot infer a new financial disposition');
        } elseif (self::unpaidFiscalDecision($decision,$result)
            && (($a['lots']??null)!==[]||($a['grants']??null)!==[]||($a['fiscal_status']??null)!=='NOT_REQUIRED'
                ||!empty($a['display']['invoices']))) {
            throw new \DomainException('CUR010 rectified unpaid child cannot create a refund or fiscal-review case');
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
