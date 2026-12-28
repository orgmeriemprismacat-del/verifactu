<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use DomainException;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;

/**
 * Read-only #2008 handoff to the existing independent economic authorities.
 * This is a candidate dossier, not an attestation, a grant, a fiscal
 * classification, a quote, a reservation or a signing service.
 */
final class EnrollmentCancellationApprovalContext
{
    public function __construct(private EnrollmentCancellationCaseRepository $cases,
        private EnrollmentCancellationSnapshotService $snapshots) {}

    public function prepare(PDO $sif,PDO $web,string $request,string $actor,int $id,\Closure $authority,?\Closure $compose=null):array
    {
        if (PHP_SAPI!=='cli' || getenv('SIF_ENV')!=='development'
            || getenv('SIF_CANCELLATION_2008_PAID')!=='1'
            || getenv('SIF_CANCELLATION_2008_SIGNED_APPROVAL')!=='1'
            || $id<=0 || $id>2147483647 || !preg_match('/^CANCEL-[a-f0-9]{32}$/D',$request)
            || $actor==='' || $sif===$web || $sif->inTransaction() || $web->inTransaction())
            throw new \LogicException('Private DEV evidence context required');
        foreach ([$sif,$web] as $db) {
            if ($db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
                || !in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true))
                throw new \LogicException('Dedicated nonpersistent exception-mode sessions required');
        }
        $sessions=PendingRefundRegistration::devSessionIdentity($sif,$web);
        $lock='intra-cancel-2008:'.$id;
        $q=$web->prepare('SELECT GET_LOCK(?,2)');
        $q->execute([$lock]);
        if ((int)$q->fetchColumn()!==1) throw new DomainException('Cancellation context lock unavailable');
        try {
            if (!$web->beginTransaction() || !$sif->beginTransaction())
                throw new \RuntimeException('Cancellation context transaction unavailable');
            $checkpoint=static function() use($sif,$web,$sessions,$lock):void {
                if (!$sif->inTransaction() || !$web->inTransaction())
                    throw new \LogicException('Cancellation context transaction lost');
                PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$sessions);
                $q=$web->prepare('SELECT IS_USED_LOCK(?) = CONNECTION_ID()');
                $q->execute([$lock]);
                if ((int)$q->fetchColumn()!==1) throw new \LogicException('Cancellation context lock lost');
            };
            $checkpoint();
            $this->cases->lockTransitionalScope($sif,$id,$request);
            $case=$this->cases->findByRequestId($sif,$request,true);
            if (!$case || (int)$case['ENROLLMENT_ID']!==$id || $case['REQUEST_ID']!==$request
                || $case['ACTOR_ID']!==$actor || $case['STATE']!=='DECISION_REQUIRED'
                || $authority($actor)!==true)
                throw new DomainException('Cancellation evidence context not eligible');
            $checkpoint();
            $draft=EnrollmentCancellationWebApproval::lockedIntent($web,$request,$id,$actor);
            EnrollmentCancellationWebApproval::assertCourseCancellation($sif,$draft,$request,$id,$actor);
            $source=$draft['source'];
            $snapshot=$this->snapshots->resolve($id);
            $snapshotHash=hash('sha256',json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES
                |JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR));
            if (!hash_equals((string)$case['SNAPSHOT_HASH'],$snapshotHash)
                || !EnrollmentCancellationPreviewService::sameSnapshot(
                    json_decode((string)$case['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR),$snapshot))
                throw new DomainException('Cancellation snapshot changed: preview again');
            if ($source['price_cents']===null || $source['payment_cents']>$source['price_cents']
                || ($snapshot['fund_attribution_review_required']??null)!==false
                || ($snapshot['net_paid_allocated']??null)!==self::money($source['payment_cents'])
                || ($snapshot['available_funds']??null)!==self::money($source['payment_cents'])
                || (new PendingRefundCases($sif))->reservations($id)!==[])
                throw new DomainException('Cancellation monetary context requires reconciliation');
            $candidates=[];$missing=[];$receiptScope=null;
            if ($source['payment_cents']>0) {
                if ($snapshot['fund_source']!=='ENROLLMENT_FUND_LEDGER')
                    throw new DomainException('Cancellation ledger provenance missing');
                // First try the direct receipt contract without asking for a personal
                // certificate. This is a read-only packet; protection is signed later.
                $reader=new TransitionalEnrollmentFundSnapshot();
                $direct=$reader->read($sif,$id,static fn()=>['web_cents'=>$source['payment_cents'],'protected_cents'=>null,'verified_lots'=>[]]);
                $receiptScope=Fac044OriginalTpvReturn::candidateForSnapshot($sif,$id,$direct);
                if($receiptScope!==null){
                    $funds=$direct;
                    $charge=Fac044OriginalTpvReturn::lockedReceipt($sif,$receiptScope['uuid_payment']);
                    foreach($receiptScope['lots'] as $lot)$candidates[$lot]=[
                        'uuid_payment'=>$receiptScope['uuid_payment'],'confirmed_charge_cents'=>$receiptScope['confirmed_charge_cents'],
                        'remaining_cents'=>$funds['eligible_lots'][$lot],
                        'receipt_reference'=>$receiptScope['ds_order']??$charge['REFERENCIA_BANCARIA']];
                }else{
                // Use the canonical receipt/UC090 owner reader. Capture only
                // the scope that it would ask an independent authority to
                // attest; explicitly refuse approval in this read-only call.
                $funds=(new TransitionalEnrollmentFundSnapshot())->read($sif,$id,
                    static function(PDO $db,int $enrollment,array $roots,?int $destination) use(
                        $sif,$web,$source,$id,$checkpoint,&$candidates,&$missing):array {
                        if ($db!==$sif || $enrollment!==$id || $destination!==null
                            || !$roots || count($roots)>200) throw new DomainException('Invalid cancellation lot scope');
                        $reader=CourseTermsFundEvidence::verifiedReceiptReader(
                            static function(PDO $db,PDO $legacy,array $scope) use(
                                $sif,$web,$checkpoint,&$candidates):bool {
                                $checkpoint();
                                if ($db!==$sif || $legacy!==$web)
                                    throw new \LogicException('Cancellation receipt session changed');
                                $lot=$scope['lot_uuid'];
                                // This capture is not an ownership proof.
                                unset($scope['verified']);
                                $candidates[$lot]=$scope;
                                return false;
                            });
                        foreach ($roots as $lot=>$root) {
                            $checkpoint();
                            $result=$reader($db,$web,$lot,$root,$source);
                            if ($result!==[]) throw new \LogicException('Read-only receipt reader unexpectedly approved');
                            if (!isset($candidates[$lot])) $missing[]=$lot;
                        }
                        return ['web_cents'=>$source['payment_cents'],'protected_cents'=>null,'verified_lots'=>[]];
                    });
                }
                if (($funds['ledger_cents']??null)!==$source['payment_cents']
                    || ($funds['receipts_verified']??null)!==true || ($funds['owner_verified']??null)!==false
                    || array_sum($funds['eligible_lots']??[])!==$source['payment_cents'])
                    throw new DomainException('Cancellation receipt structure differs');
            } elseif (($snapshot['fund_source']??null)!=='SIF_PAYMENT_ALLOCATION_FALLBACK') {
                // A zero residual is not proof that there was no receipt.
                throw new DomainException('Zero payment has ledger history');
            }
            $checkpoint();
            $packet=self::packet($request,$actor,$id,$draft,$snapshot,$snapshotHash,$candidates,$missing,$receiptScope);
            if ($compose===null) return $packet;
            $result=$compose($sif,$web,$packet,$draft,$snapshot);
            $checkpoint();
            if (!is_array($result)) throw new DomainException('Invalid cancellation approval handoff');
            return $result;
        } finally {
            $cleanup=null;
            foreach ([$sif,$web] as $db) {
                try {if ($db->inTransaction() && !$db->rollBack()) throw new \RuntimeException('Rollback failed');}
                catch (\Throwable $e) {$cleanup??=$e;}
            }
            try {
                $q=$web->prepare('SELECT RELEASE_LOCK(?)');
                $q->execute([$lock]);
                if ((int)$q->fetchColumn()!==1) throw new \RuntimeException('Cancellation context lock release failed');
            } catch (\Throwable $e) {$cleanup??=$e;}
            if ($cleanup!==null) throw new \RuntimeException('Cancellation context ownership uncertain; discard sessions',0,$cleanup);
        }
    }

    private static function money(int $cents):string
    {
        return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
    }

    /** Filter the private handoff: no names, addresses, notes or mail body,
     * no selected parts, grants, taxable decision or signature emitted. */
    public static function packet(string $request,string $actor,int $id,array $draft,array $snapshot,string $hash,
        array $candidates,array $missing,?array $receiptScope=null):array
    {
        $source=$draft['source'];
        $intent=$draft['intent'];
        $context=['request_id'=>$request,'actor_id'=>$actor,'input_hash'=>$draft['input_hash'],
            'source_hash'=>$draft['source_hash'],'snapshot_hash'=>$hash]+array_intersect_key($source,
                array_flip(['enrollment_id','idpag','state','price_cents','payment_cents']));
        $decision=array_intersect_key($intent,array_flip(['choice','paid','refund','keep','hold','reason','skip']));
        $decision+=['tutor_hash'=>$intent['notices']['tutor_hash'],'request_id'=>$request,'enrollment_id'=>$id,
            'input_hash'=>$context['input_hash'],'source_hash'=>$context['source_hash'],'snapshot_hash'=>$hash];
        $documents=[];
        foreach ($snapshot['invoices']??[] as $doc) {
            $entry=array_intersect_key($doc,array_flip(['uuid_factura','fiscal_role','total','net_paid','enrollment_attribution']));
            foreach (['rectifications','rectifies'] as $field) {
                $entry[$field]=array_map(static fn(array $relation):array=>array_intersect_key($relation,
                    array_flip(['UUID_FACTURA_RECTIFICADA','UUID_FACTURA_RECTIFICATIVA','MODE_RECTIFICACIO'])),
                    $doc[$field]??[]);
            }
            $documents[]=$entry;
        }
        ksort($candidates,SORT_STRING);sort($missing,SORT_STRING);
        // Keep only the anchors expected by the existing receipt approval
        // contract. Never project a callback's additional fields.
        $fields=array_flip(['evidence_source','evidence_ref','owner_key','lot_uuid','root_movement_uuid',
            'uuid_payment','uuid_factura','line_id','root_enrollment_id','current_enrollment_id','current_idpag',
            'remaining_cents','confirmed_charge_cents','original_lot_cents','original_idpag','receipt_reference',
            'uuid_operation','certificate_fingerprint','coverage_fingerprint','managed_approval']);
        foreach ($candidates as &$candidate) {
            $candidate=array_intersect_key($candidate,$fields);
            if (isset($candidate['managed_approval'])) $candidate['managed_approval']=array_intersect_key(
                $candidate['managed_approval'],array_flip(['proof_reference_hash','proof_hash','valid_until']));
        }
        unset($candidate);
        return ['schema'=>'CANCELLATION_APPROVAL_CONTEXT/1','status'=>'INDEPENDENT_APPROVAL_REQUIRED',
            'context'=>$context,'draft_decision'=>$decision,'documents'=>$documents,
            'candidate_receipt_scopes'=>$candidates,'unresolved_lots'=>$missing,
            'requires_no_funds_attestation'=>$source['payment_cents']===0]
            +($receiptScope===null?[]:['direct_receipt_scope'=>$receiptScope]);
    }
}

