<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;

/**
 * #1986 server-owned snapshot adapter for ordinary individual enrollments.
 * No declaration, fiscal recipient or DNI is sufficient ownership evidence.
 * Independent proof sources belong to the relevant authorized producers:
 * payer/mandate, approved commercial obligation and cancellation decision.
 * This adapter neither creates those proofs nor authorizes fiscal effects.
 * Caller must hold both owning transactions and the established CURS/WEB
 * locks before reading a snapshot. No HTTP or runtime construction yet.
 */
final class TransitionalEnrollmentCommercialEvidence
{
    public function __construct(private PDO $web,private \Closure $protectionEvidence,
        private \Closure $ownershipEvidence,
        private ?\Closure $authorizedCourseChange = null,
        private ?array $courseChangeContext = null,
        private ?\Closure $reviewScope = null,
        private bool $allowHistoricalCourseChange = false) {
        if ($reviewScope!==null && ($authorizedCourseChange!==null || $courseChangeContext!==null))
            throw new \LogicException('Read-only evidence cannot carry execution authorization');
    }

    /** Exact callback contract already consumed by #2181 and #2182. */
    public function __invoke(PDO $sif,int $enrollment,array $roots,?int $destination=null):array
    {
        if ($sif===$this->web||!$sif->inTransaction()||!$this->web->inTransaction()
            ||$sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$this->web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$enrollment<=0||($destination!==null&&($destination<=0||$destination===$enrollment))) {
            throw new \LogicException('Locked separate SIF and WEB transactions required');
        }
        $ids=[$enrollment];if ($destination!==null) $ids[]=$destination;
        sort($ids,SORT_NUMERIC);$rows=[];
        foreach ($ids as $id) $rows[$id]=self::lockedIndividual($this->web,$id,$destination===null&&$this->allowHistoricalCourseChange);
        $source=$rows[$enrollment];$target=$destination===null?null:$rows[$destination];
        $protection=($this->protectionEvidence)($sif,$this->web,$source);
        $protected=self::protectedAmount($source,is_array($protection)?$protection:[]);
        // Only a trusted server-side producer may authorize the exception.
        // Never derive this decision from the ownership proof or HTTP payload.
        $decision=$target!==null && $this->authorizedCourseChange!==null
            && $this->courseChangeContext!==null
            ? ($this->authorizedCourseChange)($sif,$this->web,$source,$target) : null;
        $courseChange=self::matchesCourseChangeAuthorization($source,$target,$decision)
            && self::matchesCourseChangeEvent($this->courseChangeContext,$decision);
        $review=$this->reviewScope!==null;
        if ($review && ($target===null || ($this->reviewScope)($sif,$this->web,$source,$target)!==true))
            throw new \DomainException('REVIEW: invalid read-only ownership scope');
        $verified=[];$ownerKeys=[];$reservationOwners=[];
        foreach ($roots as $lot=>$root) {
            if(isset($root['compensation_receipt_uuid'])){
                // Reservation only: re-read durable accounting ownership and
                // the complete monetary DAG rather than accepting a caller key.
                $rows=InvoicePaymentLinkService::rows($sif,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',[$lot]);
                $verifiedRoot=count($rows)===1?TransitionalEnrollmentFundSnapshot::compensationRoot($sif,$rows[0]):null;
                $expected=$root;unset($expected['current_invoice_uuid'],$expected['remaining_cents']);
                $owner=$destination===null&&$verifiedRoot===$expected&&$root['root_enrollment_id']===$enrollment?$root['credit_owner_key']:null;
                $verified[$lot]=$owner!==null;
                if($owner!==null){$ownerKeys[$owner]=true;$reservationOwners[$lot]=$owner;}
                continue;
            }
            $proof=($this->ownershipEvidence)($sif,$this->web,$lot,$root,$source,$target);
            $proof=is_array($proof)?$proof:[];
            $owner=($courseChange || $review)
                ?self::verifiedEconomicOwner($lot,$root,$source,$target,$proof)
                :self::verifiedOwner($lot,$root,$source,$target,$proof);
            $verified[$lot]=$owner!==null;
            if ($owner!==null) {$ownerKeys[$owner]=true;$reservationOwners[$lot]=$owner;}
        }
        if (!$sif->inTransaction()||!$this->web->inTransaction()) {
            throw new \LogicException('Evidence provider must not commit or close transactions');
        }
        // A transfer is between the same economic owner; do not aggregate
        // multiple unrelated owners merely because the enrollment is common.
        if ($destination!==null&&count($ownerKeys)>1) {
            $verified=array_fill_keys(array_keys($roots),false);
        }
        // The original active obligation is still independently proven.
        // Only the owner of the verified replacing event can earmark its
        // paid cents for this exact transfer/reservation within its locks.
        // This is NOT a general release or a balance, and read-only review,
        // unrelated transfers and cancellation retention keep protection.
        $operationProtected=self::operationProtectedAmount($protected,$source,$target,$decision,$this->courseChangeContext);
        $result = ['web_cents'=>$source['payment_cents'],'protected_cents'=>$operationProtected,
            'verified_lots'=>$verified,'verified_destination_enrollment_id'=>$destination];
        $reservationPartition=self::reservationOwnerPartition($roots,$reservationOwners,$destination);
        if ($reservationPartition!==null) $result['reservation_owner_keys']=$reservationPartition;
        // Additive internal attestation, not a new authorization source.
        // Never expose the raw provider decision or ownership proof.
        if ($review) {
            if (($this->reviewScope)($sif,$this->web,$source,$target)!==true
                || !$sif->inTransaction() || !$this->web->inTransaction())
                throw new \DomainException('REVIEW: read-only ownership scope changed');
            $result['ownership_review_only']=true;
        }
        if ($courseChange) {
            $result['course_change_authorization'] = [
                'operation'=>'COURSE_CHANGE',
                'authorization_ref'=>$decision['authorization_ref'],
                'uuid_event'=>$decision['uuid_event'],
                'uuid_operation'=>$decision['uuid_operation'],
                'source_enrollment_id'=>$source['enrollment_id'],
                'source_idpag'=>$source['idpag'],
                'destination_enrollment_id'=>$target['enrollment_id'],
                'destination_idpag'=>$target['idpag'],
            ];
        }
        return $result;
    }

    /** Mixed direct and compensated receipts require a complete owner map,
     * not just the compensation subset. Incomplete proof stays unverified. */
    public static function reservationOwnerPartition(array $roots,array $owners,?int $destination):?array
    {
        if ($destination!==null||array_filter($roots,static fn($r)=>isset($r['compensation_receipt_uuid']))===[]
            ||array_diff_key($roots,$owners)!==[]||array_diff_key($owners,$roots)!==[]) return null;
        foreach ($owners as $owner) if (!CourseReceiptOwnershipJournal::sha($owner)) return null;
        ksort($owners,SORT_STRING);
        return $owners;
    }

    /** Narrow replacement contract used only by the owner after the original
     * event, PAY block, independent obligation and exact stage all passed.
     * Without every typed condition, retain the original protection. */
    public static function operationProtectedAmount(?int $protected,array $source,?array $target,mixed $decision,mixed $expected):?int
    {
        if (!self::matchesCourseChangeAuthorization($source,$target,$decision)
            ||!self::matchesCourseChangeEvent($expected,$decision)||($decision['replace_original_obligation']??null)!==true
            ||($expected['replace_original_obligation']??null)!==true
            ||!in_array($source['state']??null,['0','1'],true)||($target['state']??null)!=='0'
            ||($target['payment_cents']??null)!==0||!is_int($source['price_cents']??null)||$source['price_cents']<=0
            ||$protected!==$source['price_cents']) return $protected;
        return 0;
    }

    /** The expected identities must come from the private operation owner. */
    public static function matchesCourseChangeEvent(mixed $expected, mixed $decision):bool
    {
        if (!is_array($expected)||!is_array($decision)) return false;
        foreach (['uuid_event','uuid_operation'] as $field) {
            if (!self::uuid($expected[$field]??null)
                || ($decision[$field]??null)!==$expected[$field]) return false;
        }
        return $expected['uuid_event']!==$expected['uuid_operation'];
    }

    /** Validate the scope of a decision from the trusted server producer.
     * This is not an authorization producer and must never receive HTTP data.
     */
    public static function matchesCourseChangeAuthorization(array $source, ?array $target, mixed $decision):bool
    {
        if ($target===null || !is_array($decision)
            || ($decision['operation']??null)!=='COURSE_CHANGE'
            || ($decision['authorized']??null)!==true
            || !self::reference($decision['authorization_ref']??null)) return false;
        foreach (['enrollment_id','idpag'] as $field) {
            if (!self::positiveId($source[$field]??null)
                || !self::positiveId($target[$field]??null)
                || ($decision['source_'.$field]??null)!==$source[$field]
                || ($decision['destination_'.$field]??null)!==$target[$field]) return false;
        }
        return $source['enrollment_id']!==$target['enrollment_id']
            && $source['idpag']!==$target['idpag'];
    }

    /** Active obligation must match the independent quote; X/C need an
     * explicit approved retention/release decision, including explicit zero. */
    public static function protectedAmount(array $row,array $proof):?int
    {
        $state=$row['state']??null;$n=$proof['protected_cents']??null;
        if (($proof['enrollment_id']??null)!==($row['enrollment_id']??null)
            ||($proof['idpag']??null)!==($row['idpag']??null)
            ||($proof['state']??null)!==$state||($proof['approved']??null)!==true
            ||!self::reference($proof['evidence_ref']??null)||!self::amount($n)) return null;
        if (in_array($state,['0','1','M'],true)) {
            return ($proof['basis']??null)==='VERIFIED_ACTIVE_OBLIGATION'
                &&$n===($row['price_cents']??null)?$n:null;
        }
        if (in_array($state,['X','C'],true)) {
            return ($proof['basis']??null)==='VERIFIED_RETENTION_DECISION'?$n:null;
        }
        return null;
    }

    /**
     * Independent provider/accounting evidence is matched to the physical
     * root AND its current lot, current enrollment and intended destination.
     * The owner_key is a canonical opaque SHA-256, not a name or DNI.
     * For transfer require the same owner at destination and specific consent
     * for the whole candidate residual lot; partial/unbound proof is REVIEW.
     */
    public static function verifiedOwner(string $lot,array $root,array $source,?array $target,array $proof):?string
    {
        $owner=self::verifiedEconomicOwner($lot,$root,$source,$target,$proof);
        if ($owner===null) return null;
        return $target===null||self::verifiedDestinationConsent($lot,$root,$proof)?$owner:null;
    }

    /** Ownership only: does not authorize an operation or establish consent. */
    public static function verifiedEconomicOwner(string $lot,array $root,array $source,?array $target,array $proof):?string
    {
        if (!self::uuid($lot)||!self::uuid($root['root_movement_uuid']??null)
            ||!self::uuid($root['uuid_payment']??null)||!self::uuid($root['uuid_factura']??null)
            ||!self::positiveId($root['line_id']??null)||!self::positiveId($root['root_enrollment_id']??null)
            ||!self::positiveId($source['enrollment_id']??null)||!self::positiveId($source['idpag']??null)
            ||!self::amount($root['remaining_cents']??null)||$root['remaining_cents']===0
            ||($proof['verified']??null)!==true
            ||!in_array($proof['evidence_source']??null,['PROVIDER_VERIFIED','ACCOUNTING_APPROVED'],true)
            ||!self::reference($proof['evidence_ref']??null)
            ||($proof['remaining_cents']??null)!==$root['remaining_cents']
            ||($proof['lot_uuid']??null)!==$lot
            ||($proof['root_movement_uuid']??null)!==$root['root_movement_uuid']
            ||($proof['uuid_payment']??null)!==$root['uuid_payment']
            ||($proof['uuid_factura']??null)!==$root['uuid_factura']
            ||($proof['line_id']??null)!==$root['line_id']
            ||($proof['root_enrollment_id']??null)!==$root['root_enrollment_id']
            ||($proof['current_enrollment_id']??null)!==$source['enrollment_id']
            ||($proof['current_idpag']??null)!==$source['idpag']) return null;
        $key=$proof['owner_key']??null;
        if (!is_string($key)||preg_match('/^[a-f0-9]{64}$/D',$key)!==1) return null;
        if ($target!==null) {
            if (!self::positiveId($target['enrollment_id']??null)||!self::positiveId($target['idpag']??null)
                ||($proof['destination_enrollment_id']??null)!==$target['enrollment_id']
                ||($proof['destination_idpag']??null)!==$target['idpag']
                ||($proof['destination_owner_key']??null)!==$key) return null;
        } elseif (($proof['destination_enrollment_id']??null)!==null) return null;
        return $key;
    }

    /** Separate consent policy from economic ownership; existing callers retain the current policy. */
    private static function verifiedDestinationConsent(string $lot,array $root,array $proof):bool
    {
        return ($proof['consent_verified']??null)===true
            &&self::reference($proof['consent_ref']??null)
            &&($proof['consent_lot_uuid']??null)===$lot
            &&self::amount($proof['consent_cents']??null)
            &&$proof['consent_cents']>=$root['remaining_cents'];
    }

    /**
     * #2008 only. A server-authorized release of the active obligation in the
     * cancellation transaction. Never used by __invoke, transfers or previews.
     * The caller must separately validate fiscal coverage and receipt ownership.
     * Missing or stale evidence is REVIEW even when the quote is zero.
     */
    public static function cancellationProtection(array $row,array $quote,array $release,array $context):?int
    {
        $price=self::protectedAmount($row,$quote);
        if ($price===null || !in_array($row['state']??null,['0','1','M'],true)
            || !self::positiveId($row['enrollment_id']??null) || !self::positiveId($row['idpag']??null)
            || !self::amount($row['payment_cents']??null) || $row['payment_cents']===0
            || ($release['basis']??null)!=='APPROVED_CANCELLATION_RELEASE'
            || ($release['approved']??null)!==true || !self::reference($release['evidence_ref']??null)
            || $release['evidence_ref']===$quote['evidence_ref']
            || ($release['obligation_ref']??null)!==$quote['evidence_ref']
            || ($release['released_cents']??null)!==$price || ($release['protected_cents']??null)!==0) {
            return null;
        }
        foreach (['enrollment_id','idpag','state','price_cents','payment_cents'] as $key) {
            if (($release[$key]??null)!==$row[$key]) return null;
        }
        foreach (['request_id','actor_id','input_hash','source_hash','snapshot_hash',
            'uuid_original','uuid_rectifying_invoice','classification_event_uuid'] as $key) {
            if (!self::reference($context[$key]??null) || ($release[$key]??null)!==$context[$key]) return null;
        }
        foreach (['input_hash','source_hash','snapshot_hash'] as $key) {
            if (preg_match('/^[a-f0-9]{64}$/D',$context[$key])!==1) return null;
        }
        return $release['protected_cents'];
    }

    /** Keep the ordinary individual marker identical in readers and writers. */
    public static function isIndividualMarker(mixed $value):bool
    {
        return in_array($value,[null,'','I'],true);
    }

    /** Shared WEB scope. This read neither authorizes a debit nor releases a price. */
    public static function lockedIndividual(PDO $web,int $id,bool $allowHistoricalCourseChange=false):array
    {
        if (!$web->inTransaction() || $web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || !self::positiveId($id)) throw new \LogicException('Locked WEB transaction required');
        $q=$web->prepare('SELECT ID,IDPAG,TIPUS_INSC,PAGAMENT,A_PAGAR,`INSC CURS`
            FROM inscripcions WHERE ID=? FOR UPDATE');
        if (!$q||!$q->execute([$id])) throw new \RuntimeException('WEB evidence unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1||(string)$rows[0]['ID']!==(string)$id
            ||!self::isIndividualMarker($rows[0]['TIPUS_INSC'])
            ||!in_array((string)$rows[0]['INSC CURS'],['0','1','M','X','C'],true)) {
            throw new \DomainException('REVIEW: unsupported enrollment type or state');
        }
        $row=$rows[0];$raw=$row['IDPAG'];
        if ((!is_string($raw)&&!is_int($raw))||preg_match('/^[1-9][0-9]{0,9}$/D',(string)$raw)!==1
            ||!self::positiveId((int)$raw)) throw new \DomainException('REVIEW: invalid WEB identity');
        $idpag=(int)$raw;
        $q=$web->prepare('SELECT ID FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2 FOR UPDATE');
        if (!$q||!$q->execute([$idpag])) throw new \RuntimeException('WEB scope unavailable');
        $members=$q->fetchAll(PDO::FETCH_COLUMN);
        if ((count($members)!==1||(string)$members[0]!==(string)$id)
            && !($allowHistoricalCourseChange && count($members)>1 && LegacyCourseChangeIdentity::matches($web,$id,$idpag,true))) {
            throw new \DomainException('REVIEW: shared payment identity');
        }
        return ['enrollment_id'=>$id,'idpag'=>$idpag,'state'=>(string)$row['INSC CURS'],
            'payment_cents'=>self::cents($row['PAGAMENT']),
            'price_cents'=>$row['A_PAGAR']===null?null:self::cents($row['A_PAGAR'])];
    }
    private static function positiveId(mixed $v):bool {return is_int($v)&&$v>0&&$v<=2147483647;}
    private static function amount(mixed $v):bool {return is_int($v)&&$v>=0&&$v<=999999999999;}
    private static function reference(mixed $v):bool {return is_string($v)&&trim($v)!==''&&strlen($v)<=160;}
    private static function uuid(mixed $v):bool
    {return is_string($v)&&preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1;}
    private static function cents(mixed $v):int
    {
        if ((!is_string($v)&&!is_int($v))||preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m)!==1)
            throw new \DomainException('REVIEW: invalid WEB money precision');
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }
}
