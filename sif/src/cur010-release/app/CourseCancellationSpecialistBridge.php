<?php
declare(strict_types=1);
require_once __DIR__.'/CourseCancellationCommercialOwner.php';

use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\GiftRedemptionEvidenceReader;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\CourseCancellationOperationSummary;
use Prisma\Sif\Service\CourseCancellationSpecialistLease;
use Prisma\Sif\Service\CourseCancellationSpecialistFac044;

/**
 * Private native owner contract. A provider must read its own durable
 * approvals, economic and academic journals, and native PAY fence.
 * Do not implement this interface with HTTP input, inferred WEB payment,
 * an unverified execution response, or a generic UC006 fallback.
 * The provider owns its transactions, grants and external side effects.
 */
interface CourseCancellationSpecialistPort
{
    public function owner():string;
    public function read(PDO $sif,PDO $web,array $binding,Closure $assertFence):array;
    public function step(PDO $sif,PDO $web,array $binding,string $phase,string $proofHash,Closure $assertFence):void;
}

/** The same native authority provides the durable economic approval under
 * the supplied transactions. FAC044 independently reconciles the receipts,
 * writes the disjoint holds and persists the original child ACK. */
interface CourseCancellationSpecialistReservationPort extends CourseCancellationSpecialistPort
{
    public function readReservationApproval(PDO $sif,PDO $web,array $binding,array $native,Closure $assertFence):array;
}

/** Binds native specialist work to the original persisted CUR010 child. */
final class CourseCancellationSpecialistBridge
{
    public const OWNERS=['PACK','GRUP','USOC','REGAL'];
    public const PHASES=['ECONOMIC_READY','ACADEMIC_READY','FAC044_READY'];
    private array $owners=[];
    public function __construct(array $owners=[])
    {
        foreach ($owners as $port) {
            if (!$port instanceof CourseCancellationSpecialistPort || !in_array($port->owner(),self::OWNERS,true)
                || isset($this->owners[$port->owner()])) throw new DomainException('CUR010 invalid or duplicate specialist provider');
            $this->owners[$port->owner()]=$port;
        }
    }

    /** Refuse a new mixed cancellation before a durable root is allocated
     * when a required provider is not installed. Existing roots remain
     * recoverable using the original identity; no automatic migration. */
    public static function missingOwners(array $manifest,?self $registry):array
    {
        $missing=[];
        foreach ($manifest['children'] as $child) {
            $owner=$child['commercial_owner']??null;
            if ($owner==='ORDINARY') continue;
            if (!is_string($owner) || !in_array($owner,self::OWNERS,true)) {
                $missing['REVIEW']=true;continue;
            }
            if ($registry===null || !isset($registry->owners[$owner])
                || !$registry->owners[$owner] instanceof CourseCancellationSpecialistReservationPort) $missing[$owner]=true;
        }
        $result=array_keys($missing);sort($result,SORT_STRING);
        return $result;
    }

    /** Freeze owner with the original child; never auto-adopt an older root. */
    public static function binding(array $m,array $child):array
    {
        $id=$child['enrollment_id'];$owner=$child['commercial_owner']??null;
        $requests=Roots::childRequests($m);
        if (!isset($requests[$id]) || !in_array($owner,self::OWNERS,true)
            || !in_array($child,$m['children'],true)) throw new DomainException('CUR010 specialist scope unavailable');
        return ['operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],
            'edition_id'=>$m['edition_id'],'actor'=>$m['actor'],'enrollment_id'=>$id,'child_key'=>$child['child_key'],
            'baixa_request'=>$requests[$id],'owner'=>$owner];
    }

    private static function ref(mixed $v):bool
    {return is_string($v) && preg_match('/^[A-Za-z0-9._:|-]{1,120}$/D',$v)===1;}
    private static function hash(mixed $v):bool
    {return is_string($v) && preg_match('/^[a-f0-9]{64}$/D',$v)===1;}

    /** A phase is only reported by the registered native owner after its
     * independent evidence read. Unknown history never becomes READY. */
    public static function validateNative(array $binding,array $native):array
    {
        if (($native['binding']??null)!==$binding || !in_array($native['phase']??null,
            [...self::PHASES,'REVIEW','ACKNOWLEDGED'],true)) throw new DomainException('CUR010 specialist response identity differs');
        $phase=$native['phase'];
        if ($phase==='REVIEW') return ['phase'=>'REVIEW'];
        if (($native['pay_verified']??null)!==true || !self::ref($native['approval_ref']??null)
            || !self::hash($native['decision_hash']??null) || !self::hash($native['proof_hash']??null))
            throw new DomainException('CUR010 specialist owner approval or PAY evidence missing');
        if ($phase!=='ECONOMIC_READY' && !self::ref($native['economic_ref']??null))
            throw new DomainException('CUR010 specialist economic receipt missing');
        if (in_array($phase,['FAC044_READY','ACKNOWLEDGED'],true)
            && (!self::ref($native['uuid_academic_event']??null) || ($native['individual_notice_excluded']??null)!==true))
            throw new DomainException('CUR010 specialist academic receipt missing');
        return $native;
    }

    private function guard(Closure $fence):void
    {if (getenv('SIF_ENV')!=='development' || $fence()!==true) throw new DomainException('CUR010 specialist lease unavailable');}

    private static function webRow(PDO $web,array $b):array
    {
        [$y,$m,$c]=explode(':',$b['edition_id'],3);
        $q=$web->prepare("SELECT i.ID,i.IDPAG,i.TIPUS_INSC,i.TIPUS_DESC,i.USOC_PAYMENT_MODEL,i.GENERAT,i.CORREU,i.OBSERVACIONS,
            i.`INSC CURS` AS state,i.PERENNE,i.QUI_BAIXA,i.MOTIU_BAIXA,
            (SELECT COUNT(*) FROM inscripcions o WHERE o.IDPAG=i.IDPAG) AS members,
            (SELECT COUNT(*) FROM regal g WHERE g.USAT=i.ID) AS gifts
            FROM inscripcions i WHERE i.ID=? AND i.`ANY`=? AND i.MES=? AND i.CURS=?"
            .($web->inTransaction()?' FOR SHARE':''));
        $q->execute([$b['enrollment_id'],$y,$m,$c]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || (int)$rows[0]['ID']!==$b['enrollment_id'] || !in_array($rows[0]['state'],['0','X'],true)
            || CourseCancellationCommercialOwner::specialist($rows[0])!==$b['owner']
            || in_array((string)$rows[0]['GENERAT'],['1','2'],true))
            throw new DomainException('CUR010 specialist original WEB enrollment changed');
        return $rows[0];
    }

    /** Existing canonical child ACK, not a provider-selected case or
     * status. Keep a specialist under review if there is no native ACK.
     * This method never creates a ledger entry or normalizes a missing ACK. */
    private static function ack(PDO $sif,array $m,array $b):?array
    {
        if ($sif->inTransaction() || !$sif->beginTransaction()) throw new DomainException('CUR010 specialist read transaction unavailable');
        try {
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($sif,$b['enrollment_id']);
            $repo=new Roots();
            $root=$repo->child($sif,$m['event_uuid'],$m['edition_id'],$b['enrollment_id'],$m['actor']);
            if ($root!==['manifest'=>$m,'child_key'=>$b['child_key'],'baixa_request'=>$b['baixa_request']])
                throw new DomainException('CUR010 specialist root differs');
            return $repo->childAck($sif,$root);
        } finally {
            if ($sif->inTransaction() && !$sif->rollBack()) throw new DomainException('CUR010 specialist lookup rollback uncertain');
        }
    }

    /** Pure terminal adaptation, shared with the existing edition/notice
     * coordinators. Input ACK must originate from the repository above. */
    public static function completed(array $b,array $child,array $native,array $ack,array $row):array
    {
        $n=self::validateNative($b,$native);$p=$ack['proof']??null;$academic=$n['academic']??null;
        $set=isset($p['specialist_cases'])?Roots::specialistCases($b['owner'],$p['specialist_cases']):null;
        if ($set!==null && (($p['specialist_owner']??null)!==$b['owner'] || $set['case_id']!==$p['case_id']
            || $set['released_cents']!==$p['released_cents'] || $set['reservation']!==$p['reservation']))
            throw new DomainException('CUR010 specialist case set differs');
        if (($child['enrollment_id']??null)!==$b['enrollment_id'] || ($child['child_key']??null)!==$b['child_key']
            || ($child['commercial_owner']??null)!==$b['owner'] || $n['phase']!=='ACKNOWLEDGED' || !is_array($p) || !self::ref($ack['uuid']??null)
            || ($p['event_uuid']??null)!==$b['event_uuid'] || ($p['manifest_digest']??null)!==$b['manifest_digest']
            || ($p['enrollment_id']??null)!==$b['enrollment_id'] || ($p['child_key']??null)!==$b['child_key']
            || ($p['baixa_request']??null)!==$b['baixa_request'] || ($p['baixa_decision_hash']??null)!==$n['decision_hash']
            || ($p['uuid_academic_event']??null)!==$n['uuid_academic_event']
            || ($n['fac044_evidence_ref']??null)!==$ack['uuid'] || !array_key_exists('case_id',$p)
            || ($n['case_id']??null)!==$p['case_id'] || !is_int($p['released_cents']??null) || $p['released_cents']<0
            || ($n['released_cents']??null)!==$p['released_cents'] || ($p['case_id']===null && $p['released_cents']!==0)
            || ($p['case_id']!==null && (!is_string($p['case_id']) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$p['case_id'])))
            || ($p['reservation']??null)!==($set['reservation']??($p['case_id']===null?'NO_CASE_VERIFIED':($p['released_cents']===0?'FISCAL_ONLY':'RESERVED')))
            || ($row['state']??null)!=='X' || ($row['PERENNE']??null)!=='X' || ($row['QUI_BAIXA']??null)!==$b['actor']
            || ($row['MOTIU_BAIXA']??null)!=='CURS ANUL·LAT' || !is_array($academic)
            || !in_array($academic['legacy_status']??null,['CANCELLED','ALREADY_CANCELLED'],true)
            || !in_array($academic['moodle_status']??null,['REVOKED','NOT_ENROLLED','NOT_APPLICABLE'],true)
            || ($academic['recipient_hash']??null)!==hash('sha256',strtolower(trim((string)($row['CORREU']??''))))
            || !in_array($n['recipient_money_scope']??null,['SELF_VERIFIED','THIRD_PARTY_REVIEW'],true)
            || ($n['recipient_money_scope']==='SELF_VERIFIED' && (!self::ref($n['recipient_payment_evidence_ref']??null)
                || !is_int($n['paid_cents']??null) || $n['paid_cents']<0 || !is_string($n['payment_method_label']??null)
                || ($n['paid_cents']>0 && trim($n['payment_method_label'])==='')))
            || ($n['recipient_money_scope']==='THIRD_PARTY_REVIEW' && (!array_key_exists('paid_cents',$n)
                || $n['paid_cents']!==null || ($n['payment_method_label']??null)!==''))
            || ($n['economic_snapshot_confirmed']??null)!==true)
            throw new DomainException('CUR010 specialist terminal evidence differs');
        return $child+($set===null?[]:['reservation_cases'=>$set['cases']])+['specialist_owner'=>$b['owner'],'pay'=>'VERIFIED','handoff'=>'VERIFIED','academic'=>'COMMITTED',
            'reservation'=>$p['reservation'],'reservation_case_id'=>$p['case_id'],'initial_reserved_cents'=>$p['released_cents'],
            'terminal_evidence'=>['individual_notice_excluded'=>true,'baixa_request'=>$b['baixa_request'],
                'baixa_decision_hash'=>$n['decision_hash'],'uuid_academic_event'=>$n['uuid_academic_event'],'fac044_evidence_ref'=>$ack['uuid']],
            'notice_evidence'=>['operation_id'=>$b['operation_id'],'event_uuid'=>$b['event_uuid'],'enrollment_id'=>$b['enrollment_id'],
                'child_key'=>$b['child_key'],'economic_snapshot_confirmed'=>true,'individual_notice_excluded'=>true,
                'paid_cents'=>$n['paid_cents'],'payment_method_label'=>$n['payment_method_label'],
                'recipient_money_scope'=>$n['recipient_money_scope'],
                'academic'=>array_intersect_key($academic,array_flip(['legacy_status','moodle_status','recipient_hash']))]];
    }

    public function facts(PDO $sif,PDO $web,array $m,array $child,Closure $fence):array
    {
        $this->guard($fence);$b=self::binding($m,$child);$port=$this->owners[$b['owner']]??null;
        $review=$child+['specialist'=>$b['owner'],'pay'=>'UNKNOWN','handoff'=>'UNKNOWN','academic'=>'UNKNOWN','reservation'=>'UNKNOWN'];
        if (!$port instanceof CourseCancellationSpecialistReservationPort) return $review;
        $row=self::webRow($web,$b);
        $n=self::validateNative($b,$port->read($sif,$web,$b,$fence));
        $this->guard($fence);
        $ack=self::ack($sif,$m,$b);
        if (in_array($n['phase'],['FAC044_READY','ACKNOWLEDGED'],true)) {
            if ($row['state']!=='X' || ($row['PERENNE']??null)!=='X' || ($row['QUI_BAIXA']??null)!==$b['actor']
                || ($row['MOTIU_BAIXA']??null)!=='CURS ANUL·LAT')
                throw new DomainException('CUR010 specialist academic WEB closure differs');
            // Each provider must persist the actual native academic event
            // under the original child correlation, not an arbitrary UUID.
            $q=$sif->prepare("SELECT UUID_EVENT FROM academic_economic_state_event WHERE UUID_EVENT=? AND ENROLLMENT_KEY=?
                AND ACTION='CANCELLATION_APPLIED' AND RESULT='SUCCEEDED' AND ACADEMIC_STATE_AFTER='CANCELLED'
                AND ACCESS_STATE_AFTER IN ('REVOKED','NOT_APPLICABLE') AND ECONOMIC_STATE_SNAPSHOT='CANCELLATION_RESOLVED'
                AND ACTOR_TYPE='INTERNAL_USER' AND ACTOR_ID=? AND CORRELATION_ID=?");
            $q->execute([$n['uuid_academic_event'],(string)$b['enrollment_id'],$b['actor'],'CANCELLATION|'.$b['baixa_request']]);
            if ($q->fetchAll(PDO::FETCH_COLUMN)!==[$n['uuid_academic_event']]
                || (new NotificationOutboxRepository(new UuidGenerator()))->findByIdempotencyKey(
                    $sif,'NOTIFY|ENROLLMENT_CANCELLATION|'.$b['baixa_request'])!==null)
                throw new DomainException('CUR010 specialist original academic or notice journal differs');
        }
        // Native FAC044 commits the child ACK itself. A provider whose
        // economic/academic journals remain FAC044_READY can recover it,
        // but only from the actual canonical receipt, never its response.
        if ($n['phase']==='FAC044_READY' && isset($ack['proof']['specialist_cases'])) {
            $p=$ack['proof'];$n['phase']='ACKNOWLEDGED';$n['fac044_evidence_ref']=$ack['uuid'];
            $n['case_id']=$p['case_id'];$n['released_cents']=$p['released_cents'];
        }
        if ($n['phase']==='ACKNOWLEDGED') {
            if ($ack===null) return $review;
            $facts=self::completed($b,$child,$n,$ack,$row);
            if ($b['owner']==='REGAL' && isset($ack['proof']['specialist_cases'])) {
                $q=$web->prepare('SELECT g.ID,g.USAT,LOWER(SHA2(TRIM(g.CODI),256)) AS code_hash FROM regal g
                    WHERE g.USAT=? ORDER BY g.ID LIMIT 2');
                $q->execute([$b['enrollment_id']]);$g=$q->fetchAll(PDO::FETCH_ASSOC);
                if (count($g)!==1 || (int)$g[0]['ID']!==$ack['proof']['gift_id']
                    || hash('sha256',json_encode($g[0],JSON_THROW_ON_ERROR))!==$ack['proof']['gift_binding_hash']
                    || (new GiftRedemptionEvidenceReader())->read($web,$sif,$b['enrollment_id'],$ack['proof']['gift_id'])!==GiftRedemptionEvidenceReader::VERIFIED)
                    throw new DomainException('CUR010 original REGAL right changed');
            }

            if (isset($facts['reservation_cases'])) {
                $facts['case_decisions']=[];
                foreach ($facts['reservation_cases'] as $role=>$case) {
                    if ($case['case_id']===null) continue;
                    $q=$sif->prepare('SELECT c.display_json,c.origin_key,c.state FROM pending_refund_case c
                        JOIN pending_refund_access a ON a.case_id=c.case_id WHERE c.case_id=? AND a.actor_id=?');
                    $q->execute([$case['case_id'],$b['actor']]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
                    $d=count($rows)===1?json_decode($rows[0]['display_json'],true,16,JSON_THROW_ON_ERROR):null;
                    if (($d['enrollment_ids']??null)!==[$b['enrollment_id']] || ($d['cancelled_edition']??null)!==$b['edition_id']
                        || $rows[0]['origin_key']!==hash('sha256',CourseCancellationSpecialistFac044::originKey($b,$role),true))
                        throw new DomainException('CUR010 specialist partition unavailable');
                    $facts['case_decisions'][$role]=in_array($case['kind'],['ENTITLEMENT_REVIEW','FISCAL_REVIEW'],true)
                        ?($rows[0]['state']===$case['kind'])
                        :CourseCancellationOperationSummary::decisionPending($sif,$b['actor'],$b['enrollment_id'],$case['case_id']);
                }
            } elseif ($facts['reservation_case_id']!==null) {
                // Check the actual FAC044 case and its visibility, not a
                // provider's case ID. The original ACK fixes the initial
                // amount even if later independent decisions consume it.
                $q=$sif->prepare('SELECT c.display_json FROM pending_refund_case c JOIN pending_refund_access a ON a.case_id=c.case_id
                    WHERE c.case_id=? AND a.actor_id=?');
                $q->execute([$facts['reservation_case_id'],$b['actor']]);$cases=$q->fetchAll(PDO::FETCH_COLUMN);
                $display=count($cases)===1?json_decode((string)$cases[0],true,32,JSON_THROW_ON_ERROR):null;
                if (($display['enrollment_ids']??null)!==[$b['enrollment_id']])
                    throw new DomainException('CUR010 specialist FAC044 case scope differs');
            }
            if (!isset($facts['reservation_cases']) && $facts['reservation']==='RESERVED') $facts['decision_pending']=CourseCancellationOperationSummary::decisionPending(
                $sif,$b['actor'],$b['enrollment_id'],$facts['reservation_case_id']);
            if (self::webRow($web,$b)!==$row) throw new DomainException('CUR010 specialist WEB changed during readback');
            $this->guard($fence);return $facts;
        }
        // Once ACK exists, anything other than verified readback is review.
        // Never start academic/economic effects during finalizer reads.
        if ($ack!==null || $web->inTransaction() || $n['phase']==='REVIEW') return $review;
        if (($n['phase']==='FAC044_READY' || ($n['phase']==='ACADEMIC_READY' && ($n['academic_web_committed']??false)===true))!==($row['state']==='X')) return $review;
        if (self::webRow($web,$b)!==$row) throw new DomainException('CUR010 specialist WEB changed during readback');
        $this->guard($fence);
        return $review+['specialist_phase'=>$n['phase'],'specialist_proof_hash'=>$n['proof_hash']];
    }

    public function step(PDO $sif,PDO $web,array $m,array $child,array $action,Closure $fence):void
    {
        $this->guard($fence);$b=self::binding($m,$child);
        if ($sif->inTransaction() || $web->inTransaction()) throw new DomainException('CUR010 specialist execution transaction unavailable');
        CourseCancellationSpecialistLease::run($sif,$web,$b,$fence,function(Closure $wholeFence,array $scope)use($sif,$web,$m,$child,$action,$b):void {
            $facts=$this->facts($sif,$web,$m,$child,$wholeFence);
            if (($action['owner']??null)!==$b['owner'] || ($action['enrollment_id']??null)!==$b['enrollment_id']
                || ($action['phase']??null)!==($facts['specialist_phase']??null)
                || ($action['proof_hash']??null)!==($facts['specialist_proof_hash']??null)
                || !in_array($action['phase']??null,self::PHASES,true))
                throw new DomainException('CUR010 specialist phase changed');
            $port=$this->owners[$b['owner']];
            if ($action['phase']==='FAC044_READY') {
                if (!$port instanceof CourseCancellationSpecialistReservationPort)
                    throw new DomainException('CUR010 specialist FAC044 approval owner unavailable');
                $native=self::validateNative($b,$port->read($sif,$web,$b,$wholeFence));
                if ($native['phase']!=='FAC044_READY' || $native['proof_hash']!==$action['proof_hash'])
                    throw new DomainException('CUR010 specialist approval changed');
                CourseCancellationSpecialistFac044::execute($sif,$web,$b,$scope,$native,$port->readReservationApproval(...),$wholeFence);
            } else {
                if (!$port instanceof CourseCancellationSpecialistReservationPort)
                    throw new DomainException('CUR010 specialist reservation owner unavailable');
                $port->step($sif,$web,$b,$action['phase'],$action['proof_hash'],$wholeFence);
            }
            $this->guard($wholeFence);
            if ($sif->inTransaction() || $web->inTransaction()) throw new DomainException('CUR010 specialist owner left transaction open');
            // Coordinator reads the canonical outcome again. No effect response
            // is ever converted to terminal or repeated after unknown outcome.
        });
    }
}

