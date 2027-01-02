<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/**
 * #2007 private composition of existing PAY source revocation and receipt
 * evidence. No new lock table, cancellation, OTP revocation or money writer.
 * The owner must acquire the common CURS/FLOW/WEB locks in canonical order
 * and keep the destination inaccessible to all channels through ACK.
 */
final class TransitionalCourseChangePaymentGate
{
    /** Use the independent receipt ownership contract from #2179.
     * Do not substitute payer profile, DNI, OTP or the preview for ownership.
     * The protection provider belongs to the independently approved obligation
     * owner. No generic release; only the exact independently bound
     * replacing course event may earmark the verified obligation inside
     * its own atomic transfer/reservation, as a private operation scope.
     */
    public static function commercialEvidence(PDO $web,array $providers,?\Closure $authorizedCourseChange=null, ?array $courseChangeContext=null, ?\Closure $reviewScope=null):TransitionalEnrollmentCommercialEvidence
    {
        if (getenv('SIF_ENV')!=='development'
            || !is_callable([CourseTermsFundEvidence::class,'ownershipProvider'])
            || !class_exists(TransitionalEnrollmentCommercialEvidence::class)
            || !($providers['protection']??null) instanceof \Closure
            || array_key_exists('ownership',$providers)
            || !($providers['ownership_receipt_approval']??null) instanceof \Closure
            || array_key_exists('ownership_receipt',$providers)
            || (array_key_exists('ownership_accounting_receipt_approval',$providers)
                && !($providers['ownership_accounting_receipt_approval'] instanceof \Closure))) {
            throw new \LogicException('Independent canonical #2179 evidence required');
        }
        // Course changes do not require additional payer consent. Never
        // manufacture consent evidence or bypass receipt ownership checks.
        unset($providers['destination_consent_service'],$providers['destination_consent']);
        // Existing callers remain receipt-only until they supply a trusted,
        // operation-scoped authorization from the course-change orchestrator.
        if (($courseChangeContext!==null) !== ($authorizedCourseChange!==null)
            || ($reviewScope!==null && $authorizedCourseChange!==null))
            throw new \LogicException('Incompatible course change evidence scope');
        // Keep the shared typed adapter and its protection/event checks.
        // UC071 alone may rebind a canonical physical receipt to the exact
        // inherited lot returned by the snapshot. Other owners, including
        // FAC044 and legacy consent-bound compositions, remain unchanged.
        CourseReceiptOwnershipJournal::assertEvidenceWebConnection($web);
        $wrap=static function(?\Closure $producer):?\Closure {
            if ($producer===null) return null;
            return static function(PDO $sif,PDO $legacy,array $source,array $target)use($producer):mixed {
                CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$legacy);
                try {return $producer($sif,$legacy,$source,$target);}
                finally {CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$legacy);}
            };
        };
        $protection=$providers['protection'];
        return new TransitionalEnrollmentCommercialEvidence($web,
            static function(PDO $sif,PDO $legacy,array $source)use($protection):array {
                CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$legacy);
                try {$result=$protection($sif,$legacy,$source);}
                finally {CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$legacy);}
                return is_array($result)?$result:[];
            },
            TransitionalCourseChangeReceiptEvidence::ownership($providers['ownership_receipt_approval'],
                $authorizedCourseChange!==null||$reviewScope!==null,$providers['ownership_accounting_receipt_approval']??null),
            $wrap($authorizedCourseChange),$courseChangeContext,$wrap($reviewScope));
    }

    /** Recheck existing persisted original link block and unsettled orders
     * under the caller's locks. Invalidation alone is not reconciliation:
     * even a CANCELLED order with no verified retirement may still be paid.
     * Destination has never had a checkout in the new-effect path.
     * The all-channel reader must independently establish late callback,
     * OTP/session, manual/bank and destination staging exclusion.
     */
    public static function assertLocked(PDO $sif,PDO $web,array $approval,
        \Closure $allChannelProof,bool $newEffect):void
    {
        self::locked($sif,$web);
        $origin=$approval['origin']??null;$destination=$approval['destination']??null;
        $event=$approval['event']??null;$actor=$approval['actor']??null;
        if (!is_int($origin)||!is_int($destination)||$origin<=0||$destination<=0||$origin===$destination
            ||!is_string($event)||!is_string($actor)||trim($actor)==='')
            throw new \DomainException('REVIEW: invalid PAY scope');
        $ids=[$origin,$destination];sort($ids,SORT_NUMERIC);
        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,$ids);
        $baseline=$approval['baseline'];
        $o=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$origin);
        $d=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$destination);
        if ($o['idpag']!==$baseline[$origin]['idpag']||$d['idpag']!==$baseline[$destination]['idpag']
            ||$o['idpag']===$d['idpag'])
            throw new \DomainException('REVIEW: PAY identity changed');
        $q=$sif->prepare("SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,REASON_CODE,ACTOR_ID
            FROM payment_link_source_block
            WHERE SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND (SOURCE_ID=? OR IDPAG=?)
            LIMIT 3 FOR UPDATE");
        if (!$q->execute([(string)$origin,$o['idpag']])) throw new \RuntimeException('PAY source block unavailable');
        self::assertOriginalBlock($q->fetchAll(PDO::FETCH_ASSOC),$origin,$o['idpag'],$actor);
        $repo=new RedsysPaymentIntentRepository();
        foreach ([$o,$d] as $row) {
            RedsysUnallocatedReceiptOwner::assertNoUnallocatedCourseCapture($sif,$row['enrollment_id'],$row['idpag']);
            foreach (['CURS','USOC_ALUMNE'] as $type) {
                if ($repo->findUnnotifiedBySource($sif,$type,(string)$row['enrollment_id'],true,null,true)!==[]
                    || $repo->findUnnotifiedByIdpag($sif,$type,$row['idpag'],true,true)!==[])
                    throw new \DomainException('REVIEW: unresolved or unretired Redsys order');
            }
        }
        if ($newEffect) {
            $q=$sif->prepare("SELECT UUID_INTENT FROM redsys_payment_intent
                WHERE (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?) OR IDPAG=?
                LIMIT 1 FOR UPDATE");
            if (!$q->execute([(string)$destination,$d['idpag']])) throw new \RuntimeException('Destination checkout lookup unavailable');
            if ($q->fetchColumn()!==false) throw new \DomainException('REVIEW: destination already used for checkout');
        }
        $scope=self::scope($approval,$newEffect);
        $proof=$allChannelProof($sif,$web,$scope);
        self::locked($sif,$web);
        $q=$web->prepare('SELECT paid_stage FROM intra_course_change_2007 WHERE source_id=? AND target_id=? FOR UPDATE');
        if (!$q->execute([$origin,$destination])) throw new \RuntimeException('Original staging evidence unavailable');
        $rows=$q->fetchAll(PDO::FETCH_COLUMN);
        if (count($rows)!==1) throw new \DomainException('REVIEW: original staging evidence missing');
        $stage=json_decode((string)$rows[0],true,16,JSON_THROW_ON_ERROR);
        if (!is_array($stage)||($stage['schema']??null)!=='UC071_STAGE_PROOF_V1'
            ||($stage['destination_idpag']??null)!==$scope['destination_idpag']
            ||($approval['academic']['stage_sha256']??null)!==TransitionalCourseChangeEventBinding::digest($stage))
            throw new \DomainException('REVIEW: original staging evidence differs');
        self::assertChannelProof($scope,$proof,$stage['evidence_ref']??'');
    }

    public static function assertOriginalBlock(array $rows,int $origin,int $idpag,string $actor):void
    {
        if (count($rows)!==1 || ($rows[0]['SOURCE_TYPE']??null)!=='CURS'
            || (string)($rows[0]['SOURCE_ID']??'')!==(string)$origin
            || (string)($rows[0]['IDPAG']??'')!==(string)$idpag
            || ($rows[0]['REASON_CODE']??null)!=='COURSE_CHANGE'
            || ($rows[0]['ACTOR_ID']??null)!==$actor)
            throw new \DomainException('REVIEW: missing or foreign original PAY revocation');
    }

    public static function scope(array $approval,bool $newEffect):array
    {
        $origin=$approval['origin'];$destination=$approval['destination'];
        return ['event'=>$approval['event'],'actor'=>$approval['actor'],
            'origin'=>$origin,'destination'=>$destination,
            'origin_idpag'=>$approval['baseline'][$origin]['idpag'],
            'destination_idpag'=>$approval['baseline'][$destination]['idpag'],
            'approval_sha256'=>TransitionalCourseChangeEventBinding::digest($approval),
            'new_effect'=>$newEffect];
    }

    public static function assertChannelProof(array $scope,mixed $proof,?string $originalLease=null):void
    {
        if (!is_array($proof)||($proof['scope']??null)!==$scope
            || !is_string($proof['evidence_ref']??null)||trim($proof['evidence_ref'])===''
            ||strlen($proof['evidence_ref'])>160
            ||($originalLease!==null&&!hash_equals($originalLease,$proof['evidence_ref'])))
            throw new \DomainException('REVIEW: independent all-channel evidence missing or changed');
        foreach (['destination_staged','destination_checkout_blocked','origin_sessions_safe',
            'destination_sessions_safe','bank_outcomes_reconciled','manual_and_bank_writers_excluded',
            'late_callback_writers_excluded'] as $field) {
            if (($proof[$field]??null)!==true) throw new \DomainException('REVIEW: incomplete PAY/channel fence');
        }
    }

    private static function locked(PDO $sif,PDO $web):void
    {
        if (getenv('SIF_ENV')!=='development'||$sif===$web||!$sif->inTransaction()||!$web->inTransaction()
            ||$sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||$web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)
            throw new \LogicException('Owning DEV SIF and WEB transactions required');
    }
}
