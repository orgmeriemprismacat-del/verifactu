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

    public static function auditSource(array $case,array $decision): array
    {
        return ['request_id'=>$case['REQUEST_ID'],'snapshot_hash'=>$case['SNAPSHOT_HASH'],
            'source_hash'=>$decision['source_hash'],'paid_cents'=>$decision['paid']];
    }

    public static function auditSnapshot(array $decision,array $result): array
    {
        $snapshot=[
            'mode'=>$decision['mode'],'choice'=>$decision['economic_action'],
            'refund_requested_cents'=>$decision['refund'],'kept_cents'=>$decision['keep'],
            'held_cents'=>$decision['hold'],'refund_confirmed'=>$result['refund_confirmed'],
            'reservation_id'=>$result['reservation_id'],'input_hash'=>$decision['input_hash'],
            'release_hash'=>$decision['release_hash'],'authority_hash'=>$decision['authority_hash'],
            'parts_hash'=>$decision['parts_hash'],'classification_event_uuid'=>$decision['classification_event_uuid'],
            'uuid_rectifying_invoice'=>$decision['uuid_rectifying_invoice'],
        ];
        // Additive trace for reconciled multi-invoice cases. Keep single-root
        // hashes unchanged and ensure each approved document is in the event.
        if (isset($decision['historical_receipts'])) $snapshot['historical_receipts']=$decision['historical_receipts'];
        if (isset($decision['accredited_by'])) $snapshot['accredited_by']=$decision['accredited_by'];
        if (isset($decision['fiscal_coverage'])) $snapshot['fiscal_coverage']=$decision['fiscal_coverage'];
        if (isset($decision['rectification_amounts'])) $snapshot['rectification_amounts']=$decision['rectification_amounts'];
        if (($decision['economic_action']??null)==='NO_PAYMENT' || ($decision['obligation_disposition']??null)==='RETAINED') {
            $snapshot['obligation_disposition']=$decision['obligation_disposition'];
            $snapshot['price_cents']=$decision['price_cents'];
            if (isset($decision['protected_cents'])) $snapshot['protected_cents']=$decision['protected_cents'];
        }
        return $snapshot;
    }

    /** Verify the committed pair before replay or academic handoff. */
    public static function traceMatches(PDO $db,array $case,array $decision,array $result): bool
    {
        if (!$db->inTransaction() || empty($result['uuid_operational_event']) || empty($result['uuid_cancellation'])
            || !array_key_exists('reservation_id',$result) || ($result['refund_confirmed']??null)!==false
            || ($decision['fiscal_coverage']??null)!==($result['fiscal']['coverage']??null)
            || ($decision['rectification_amounts']??null)!==($result['fiscal']['rectification_amounts']??null)) return false;
        $q=$db->prepare("SELECT o.BEFORE_HASH,o.BEFORE_SNAPSHOT_JSON,o.AFTER_HASH,o.AFTER_SNAPSHOT_JSON,c.UUID_CANCELLATION
            FROM operational_event o JOIN enrollment_cancellation_event c
              ON c.UUID_OPERATIONAL_EVENT=o.UUID_OPERATIONAL_EVENT
            WHERE o.UUID_OPERATIONAL_EVENT=? AND o.OPERATION_TYPE='ENROLLMENT_CANCELLATION'
              AND o.SOURCE_TYPE='INSCRIPCIO' AND o.SOURCE_ID=? AND o.ACTOR_ID=? AND o.CORRELATION_ID=?
              AND o.UUID_FACTURA=? AND o.UUID_PAYMENT IS NULL AND o.STATUS='COMPLETED'
              AND o.FISCAL_IMPACT=c.FISCAL_DECISION AND o.ECONOMIC_IMPACT=c.ECONOMIC_DECISION
              AND c.ENROLLMENT_ID=? AND c.ECONOMIC_DECISION=? AND c.FISCAL_DECISION=?
              AND (c.UUID_RECTIFYING_INVOICE=? OR (c.UUID_RECTIFYING_INVOICE IS NULL AND ? IS NULL)) AND c.UUID_REFUND_PAYMENT IS NULL AND c.UUID_CREDIT IS NULL
              AND c.RETURN_AMOUNT=0 AND c.CREDIT_AMOUNT=0 LIMIT 2 FOR UPDATE");
        $q->execute([$result['uuid_operational_event'],$case['ENROLLMENT_ID'],$case['ACTOR_ID'],
            'CANCELLATION|'.$case['REQUEST_ID'],$decision['uuid_original'],$case['ENROLLMENT_ID'],
            $decision['economic_action'],$decision['fiscal_action'],$decision['uuid_rectifying_invoice'],$decision['uuid_rectifying_invoice']]);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || $rows[0]['UUID_CANCELLATION']!==$result['uuid_cancellation']) return false;
        foreach (['BEFORE'=>self::auditSource($case,$decision),'AFTER'=>self::auditSnapshot($decision,$result)] as $stage=>$expected) {
            $stored=json_decode($rows[0][$stage.'_SNAPSHOT_JSON'],true,16,JSON_THROW_ON_ERROR);
            if (!is_array($stored) || count($expected)!==count($stored)) return false;
            foreach ($expected as $key=>$value) {
                if (!array_key_exists($key,$stored) || $stored[$key]!==$value) return false;
            }
            $hash=hash('sha256',json_encode($expected,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
            if (!hash_equals($hash,(string)$rows[0][$stage.'_HASH'])) return false;
        }
        return true;
    }

    public const ACADEMIC_PENDING='FAC044_WITHDRAWAL_ACADEMIC_PENDING';

    /**
     * FAC044 may inspect a native UC006 reserve before the WEB/Moodle ACK,
     * but must not change its initial state or consume its lots until then.
     * The UC006 academic handoff still checks that entire live reserve.
     * Caller owns the existing FLOW and FAC044 row locks. Only the exact
     * native BAIXA origin is subject to this gate, not specialist producers.
     * Existing completed debits and their recovery must not call this gate.
     */
    public static function assertAcademicReady(PDO $db,array $reservation,array $enrollments):void
    {
        if (!$db->inTransaction()) throw new \LogicException('Reservation verification requires a transaction');
        $uuid=$reservation['case_id']??null;
        $key=$reservation['origin_key']??null;
        if (!is_string($uuid)||!is_string($key)) return;
        $native=null;
        foreach ($enrollments as $id) {
            if ($id>0&&hash_equals(hash('sha256','BAIXA:'.$id.':'.$uuid,true),$key)) {
                $native=(int)$id;
                break;
            }
        }
        if ($native===null) return;
        $conflict=static function (): never {
            throw \Prisma\Sif\Exception\SifException::conflict(self::ACADEMIC_PENDING);
        };
        $q=$db->prepare('SELECT * FROM enrollment_cancellation_case WHERE UUID_CASE=? FOR UPDATE');
        $q->execute([$uuid]);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        $case=$rows[0]??[];
        if (count($rows)!==1 || count($enrollments)!==1
            || (int)($case['ENROLLMENT_ID']??0)!==$native
            || ($case['UUID_CASE']??null)!==$uuid
            || !preg_match('/^CANCEL-[a-f0-9]{32}$/D',(string)($case['REQUEST_ID']??''))
            || !in_array($case['STATE']??null,['ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED'],true)) $conflict();
        $decision=json_decode((string)($case['DECISION_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        $result=json_decode((string)($case['RESULT_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        $academic=$result['academic']??[];
        if (!is_array($decision) || !is_array($result)
            || ($decision['mode']??null)!=='INTRA_2008'
            || ($result['reservation_id']??null)!==$uuid
            || ($academic['result']??null)!=='SUCCEEDED'
            || !in_array($academic['legacy_status']??null,['CANCELLED','ALREADY_CANCELLED'],true)
            || !in_array($academic['moodle_status']??null,['REVOKED','NOT_ENROLLED','NOT_APPLICABLE'],true)
            || !CourseReceiptOwnershipJournal::uuid($academic['uuid_academic_event']??null)
            || !self::traceMatches($db,$case,$decision,$result)) $conflict();
    }

    /** A canonical UC005 difference names the original fiscal document, not
     * an enrollment. It grants no ownership. Keep legacy enrollment lines
     * strictly exclusive; accept only the single exact original-linked line
     * for the otherwise unattributed rectifying document. */
    public static function exclusiveLineShape(array $rows,int $id,?string $originalId=null):bool
    {
        if(!array_is_list($rows)||$rows===[]||$id<=0)return false;
        if($originalId!==null){
            return preg_match('/^[1-9][0-9]*$/D',$originalId)===1&&count($rows)===1
                &&($rows[0]['SOURCE_TYPE']??null)==='RECTIFICATIVA'
                &&(string)($rows[0]['SOURCE_ID']??'')===$originalId;
        }
        foreach($rows as $line)
            if(($line['SOURCE_TYPE']??null)!=='INSCRIPCIO'||(string)($line['SOURCE_ID']??'')!==(string)$id)return false;
        return true;
    }

    /** Must be called under the existing cancellation transaction and only
     * after checking the exact original/rectification relation, zero net paid
     * and amount. The caller separately validates UC074/UC005. */
    public static function exclusiveFiscalLines(PDO $db,int $id,string $document,?string $linkedOriginal=null):bool
    {
        if(!$db->inTransaction()||$id<=0||$document===''||$document===$linkedOriginal)return false;
        $q=$db->prepare('SELECT SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE UUID_FACTURA=? FOR UPDATE');
        $q->execute([$document]);$lines=$q->fetchAll(PDO::FETCH_ASSOC);
        if($linkedOriginal===null)return self::exclusiveLineShape($lines,$id);
        $q=$db->prepare('SELECT ID,TIPUS_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE');
        $q->execute([$linkedOriginal]);$roots=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($roots)!==1||($roots[0]['TIPUS_FACTURA']??null)!=='F1'
            ||!self::exclusiveLineShape($lines,$id,(string)($roots[0]['ID']??'')))return false;
        $q=$db->prepare('SELECT UUID_FACTURA_RECTIFICADA,UUID_FACTURA_RECTIFICATIVA,MODE_RECTIFICACIO FROM factura_rectificacio
            WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=? OR UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=? FOR UPDATE');
        $q->execute([$linkedOriginal,$document,$document,$linkedOriginal]);$links=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($links)!==1||$links[0]['UUID_FACTURA_RECTIFICADA']!==$linkedOriginal
            ||$links[0]['UUID_FACTURA_RECTIFICATIVA']!==$document||$links[0]['MODE_RECTIFICACIO']!=='DIFERENCIES')return false;
        // A linked correction is exclusively fiscal; no receipt or money
        // movement can be attributed through the original invoice identifier.
        $q=$db->prepare('SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE');
        $q->execute([$document]);return $q->fetchColumn()===false;
    }

    /** A manual UC005 correction already executed on a single paid original
     * may include a discount on that original. This is only an attribution
     * proof for subsequent UC006 reservation, not eligibility to emit. */
    public static function discountedOriginalShape(array $invoice,array $lines,array $aeat,int $id):bool
    {
        if($id<=0||count($lines)<2||!array_is_list($lines)
            ||FiscalCorrectionClassifier::ordinaryDirectReconciledTotal($invoice,$lines,$aeat)===null)return false;
        $direct=array_filter($lines,static fn(array $line):bool=>
            ($line['SOURCE_TYPE']??null)==='INSCRIPCIO'&&(string)($line['SOURCE_ID']??'')===(string)$id
            &&\Prisma\Sif\Domain\DecimalAmount::cents($line['TOTAL'])>0);
        return count($direct)===1;
    }

    /** Called only for a paid, exclusive original with an already resolved
     * UC074/UC005 fiscal cause. Re-read all lines and immutable record under
     * the owner's transaction; reject mixed, historical or uncertain scope. */
    public static function discountedOriginalFiscalLines(PDO $db,int $id,string $original,string $rectifying,string $event):bool
    {
        if(!$db->inTransaction()||$id<=0||$original===''||$rectifying===''||$event===''||$original===$rectifying)return false;
        $read=new \Prisma\Sif\Repository\InvoiceReadRepository();
        $execution=$read->findRectificationExecutionByDecisionEvent($db,$event);
        if(($execution['RESOURCE_ID']??null)!==$rectifying)return false;
        $q=$db->prepare('SELECT * FROM factura WHERE UUID_FACTURA=? FOR UPDATE');
        $q->execute([$original]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1)return false;
        $q=$db->prepare('SELECT SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 32 FOR UPDATE');
        $q->execute([$original]);$lines=$q->fetchAll(PDO::FETCH_ASSOC);
        $record=(new \Prisma\Sif\Repository\ManualPaymentInvoiceRepository())->findLatestFiscalRecordByUuid($db,$original,true);
        if(($record['TIPUS_REGISTRE']??null)!=='ALTA')return false;
        try{
            (new FiscalCorrectionSourceGuard())->assertUsable($rows[0],$record);
            $payload=json_decode((string)($record['PAYLOAD_JSON']??''),true,512,JSON_THROW_ON_ERROR);
        }catch(\Prisma\Sif\Exception\SifException|\JsonException){return false;}
        if(!is_array($payload['aeat']??null))return false;
        return self::discountedOriginalShape($rows[0],$lines,$payload['aeat'],$id);
    }

    /** A zero net is not proof of no payment: reject any allocation history,
     * fund-ledger movement, mixed source or unreconciled fiscal family.
     * This is a read-only cancellation check, not a debt calculation. */
    public static function unpaidScope(PDO $db,array $live,int $id,array $fiscal,mixed $price): bool
    {
        if (!$db->inTransaction() || !is_int($price) || $price<0
            || ($live['enrollment_id']??null)!==$id
            || ($live['invoice_count']??null)!==1
            || ($live['invoice_before_payment_detected']??null)!==true
            || ($live['fund_source']??null)!=='SIF_PAYMENT_ALLOCATION_FALLBACK'
            || ($live['fund_attribution_review_required']??null)!==false
            || ($live['net_paid_allocated']??null)!=='0.00' || ($live['available_funds']??null)!=='0.00') return false;
        $root=$live['fiscal_roots'][0]??[];
        $original=$fiscal['uuid_original']??null;
        $rectifying=$fiscal['uuid_rectifying_invoice']??null;
        $action=$fiscal['fiscal_action']??null;
        $grouped=($root['enrollment_attribution']??null)==='GROUPED_UC004_MEMBER';
        if($grouped&&($action!=='RECTIFICATION_COMPLETED'||($root['member_fiscal_net']??null)!=='0.00'))return false;
        if (!is_string($original) || $original==='' || ($root['uuid_factura']??null)!==$original
            || ($root['fiscal_role']??null)!=='ROOT'
            || (!$grouped&&($root['enrollment_attribution']??null)!=='EXCLUSIVE_OR_SINGLE_ENROLLMENT')
            || ($root['net_paid']??null)!=='0.00' || !empty($root['rectifies'])
            || !preg_match('/^([0-9]{1,10})\.([0-9]{2})$/D',$root['total']??'',$m)) return false;
        $total=(int)$m[1]*100+(int)$m[2];
        if ($total<=0 || $total>$price) return false;
        $docs=$live['invoices']??[];
        if ($action==='NO_FISCAL_EFFECT') {
            if ($rectifying!==null || ($live['related_invoice_count']??null)!==1
                || count($docs)!==1 || $docs[0]!==$root || !empty($root['rectifications'])) return false;
        } elseif ($action==='RECTIFICATION_COMPLETED') {
            if (!is_string($rectifying) || $rectifying==='' || $rectifying===$original
                || ($live['related_invoice_count']??null)!==count($docs)
                || (!$grouped&&(count($docs)!==2||count($root['rectifications']??[])!==1))) return false;
            $links=array_column($root['rectifications']??[],null,'UUID_FACTURA_RECTIFICATIVA');
            $link=$links[$rectifying]??[];
            if (($link['UUID_FACTURA_RECTIFICADA']??null)!==$original
                || ($link['UUID_FACTURA_RECTIFICATIVA']??null)!==$rectifying
                || !in_array($link['MODE_RECTIFICACIO']??null,$grouped?['DIFERENCIES','SUBSTITUCIO']:['DIFERENCIES'],true)) return false;
            $indexed=array_column($docs,null,'uuid_factura');
            $r=$indexed[$rectifying]??[];
            if (($indexed[$original]??null)!==$root || ($r['fiscal_role']??null)!=='RECTIFICATIVE'
                || (!$grouped&&($r['total']??null)!=='-'.$root['total'])
                || !in_array($r['enrollment_attribution']??null,$grouped?['GROUPED_UC004_MEMBER']:['EXCLUSIVE_OR_SINGLE_ENROLLMENT','REVIEW_REQUIRED'],true)
                || ($r['net_paid']??null)!=='0.00' || !empty($r['rectifications'])
                || ($r['rectifies']??null)!==[$link]) return false;
        } else return false;
        if($grouped){
            $effect=GroupedUc004Coverage::cancellationEffect($db,$original,$id,$rectifying);
            if($effect['net']!=='0.00'||$effect['reduction']!==$total||count($docs)!==1+count($effect['effects'])
                ||array_diff_key($effect['effects'],$links)||array_diff_key($links,$effect['effects']))return false;
            foreach($effect['effects'] as $rUuid=>$reduction){
                $doc=$indexed[$rUuid]??[];
                if(($doc['total']??null)!=='-'.GroupedUc004Coverage::money($reduction)
                    ||($doc['net_paid']??null)!=='0.00'||($doc['fiscal_role']??null)!=='RECTIFICATIVE'
                    ||($doc['rectifies']??null)!==[$links[$rUuid]]||!empty($doc['rectifications']))return false;
            }
            $q=$db->prepare('SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1 FOR UPDATE');
            $q->execute([$id,$id]);
            return $q->fetchColumn()===false;
        }
        foreach ($docs as $doc) {
            $uuid=$doc['uuid_factura'];
            $linkedOriginal=$uuid===$rectifying&&($doc['enrollment_attribution']??null)==='REVIEW_REQUIRED'?$original:null;
            if(!self::exclusiveFiscalLines($db,$id,$uuid,$linkedOriginal))return false;
            $q=$db->prepare('SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE');
            $q->execute([$uuid]);
            if ($q->fetchColumn()!==false) return false;
        }
        return true;
    }

    /** Read-only recheck before WEB applies an approved decision. */
    public static function current(PDO $db, array $case, array $live): bool
    {
        if (!TransitionalBusinessRuntime::individualCancellation() || getenv('SIF_CANCELLATION_2008_PAID')!=='1'
            || !class_exists(PendingRefundCases::class) || !class_exists(TransitionalEnrollmentFundSnapshot::class)) return false;
        $decision=json_decode($case['DECISION_JSON'],true,16,JSON_THROW_ON_ERROR);
        $result=json_decode($case['RESULT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $id=(int)$case['ENROLLMENT_ID'];
        $uuid=$case['UUID_CASE'];
        if (($decision['mode']??null)!=='INTRA_2008' || ($live['enrollment_id']??null)!==$id
            || ($result['refund_confirmed']??null)!==false || !array_key_exists('reservation_id',$result)
            || !hash_equals($case['SNAPSHOT_HASH'],hash('sha256',json_encode($live,JSON_UNESCAPED_UNICODE
                |JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR)))) return false;
        if (!$db->inTransaction()) throw new \LogicException('Reservation status requires transaction');
        if (!self::traceMatches($db,$case,$decision,$result)) return false;
        $held=(new PendingRefundCases($db))->reservations($id);
        $q=$db->prepare('SELECT c.case_id,c.origin_key,c.state,c.authorized_cents,c.confirmed_cents,c.reserved_cents,
            l.enrollment_id,l.lot_uuid,l.reserved_cents AS lot_cents
            FROM pending_refund_case c LEFT JOIN pending_refund_lot l ON c.case_id=l.case_id
            WHERE c.origin_key=? OR c.case_id=? ORDER BY l.lot_uuid FOR UPDATE');
        $q->execute([hash('sha256','BAIXA:'.$id.':'.$uuid,true),$uuid]);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if ($decision['economic_action']==='NO_PAYMENT') {
            return $held===[] && $rows===[] && $result['reservation_id']===null
                && ($decision['obligation_disposition']??null)==='UNCHANGED'
                && ($decision['paid']??null)===0 && ($decision['refund']??null)===0
                && ($decision['keep']??null)===0 && ($decision['hold']??null)===0
                && self::unpaidScope($db,$live,$id,$decision,$decision['price_cents']??null);
        }
        if ($decision['economic_action']==='KEEP') return $held===[] && $rows===[] && $result['reservation_id']===null;
        $parts=[];
        $amount=$decision['refund']+$decision['hold'];
        foreach ($rows as $row) {
            if (!hash_equals(hash('sha256','BAIXA:'.$id.':'.$uuid,true),$row['origin_key'])
                || $row['case_id']!==$uuid || (int)$row['enrollment_id']!==$id
                || $row['state']!==($decision['hold']?'DECISION_REQUIRED':'AUTHORIZED')
                || (int)$row['confirmed_cents']!==0 || (int)$row['authorized_cents']!==$decision['refund']
                || (int)$row['reserved_cents']!==$amount || isset($parts[$row['lot_uuid']])) return false;
            $parts[$row['lot_uuid']]=(int)$row['lot_cents'];
        }
        ksort($parts,SORT_STRING);
        return $result['reservation_id']===$uuid && $parts!==[] && $parts===$held && array_sum($parts)===$amount
            && hash_equals($decision['parts_hash'],hash('sha256',json_encode($parts,JSON_THROW_ON_ERROR)));
    }

    /** Join the SIF transaction. The caller must persist the returned id with
     * the decision and roll back the whole transaction on any exception.
     * $parts is the approved movement UUID => cents allocation, never FIFO.
     */
    public function reserveApproved(
        string $request, string $actor, string $actorName, array $approved,
        array $display, array $parts, array $grants, callable $commercialEvidence, int $protectedCents=0,?array $receiptScope=null
    ): ?string {
        if (!TransitionalBusinessRuntime::individualCancellation() || !$this->db->inTransaction()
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
        if ($protectedCents<0 || ($paid===0 && $protectedCents!==0)
            || $approved['keep']<min($paid,$protectedCents)
            || ($paid === 0 && $choice !== 'NO_PAYMENT')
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
        $queue = new PendingRefundCases($this->db);
        if ($paid > 0 && !class_exists(TransitionalEnrollmentFundSnapshot::class)) {
            throw new \LogicException('Missing #2182 locked fund reader');
        }
        $reservation = $queue->reserveCancellation(
            $uuid, $id, $choice, $paid, $refund, $uuid, $actor, $actorName,
            $display, $lots, $grants, $commercialEvidence,$receiptScope
        );
        if ($paid > 0) {
            // Validate the whole split under the same lock, including KEEP (no
            // queue insert) and replay. A valid refund lot alone proves nothing
            // about the remaining funds. The transaction owner rolls back on conflict.
            $reader = new TransitionalEnrollmentFundSnapshot();
            $view = $queue->lockedAvailability($id, static fn(PDO $db, int $enrollment): array =>
                $reader->read($db, $enrollment, $commercialEvidence),$receiptScope);
            if ($view['status'] !== 'CALCULATED' || $view['held_cents'] !== $paid
                || $view['protected_cents'] !== min($paid,$protectedCents)
                || $view['reserved_cents'] !== $refund + $approved['hold']
                || $view['available_cents'] !== $approved['keep']-min($paid,$protectedCents)
                || $reservation !== ($review === null ? null : $uuid)) {
                throw new \DomainException('Cancellation funds require reconciliation');
            }
        }
        return $reservation;
    }
}
