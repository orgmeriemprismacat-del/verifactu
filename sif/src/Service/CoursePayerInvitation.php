<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;

/** Recheck CURS eligibility before delivering a legacy or versioned invitation. */
final class CoursePayerInvitation
{
    public static function enabled(): bool
    {
        return CoursePayerV2::enabled() && getenv('SIF_PAYER_V2_INVITATION_DEV')==='1'
            && getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')==='1'
            && getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')==='1'
            && class_exists(CoursePaymentContinuationLink::class);
    }

    public static function eligible(array $row,array $job,array $profile, bool $defaulter = false): bool
    {
        return self::eligibleForState($row,$job,$profile,false,$defaulter);
    }

    /** M is payable in the existing CURS checkout, but never expand the
     * ordinary Payer V2 send/rotate workflow to M. Only the bound FINAL reader
     * uses this additional, non-mutating invitation consultation. */
    private static function eligibleForState(array $row,array $job,array $profile,bool $final,bool $defaulter=false,bool $consultation=false): bool
    {
        // Preserve the ordinary issuer's short circuit: a denied profile
        // must never attempt to parse or consult its economic balance.
        if ((($profile['rotate']??null)!==false && (!class_exists(CoursePayerEvents::class)||!CoursePayerEvents::canRotate()))
            || ($consultation ? ($profile['rotate']??null)!==true : ($profile['send']??null)!==true)) return false;
        if ($final && ($row['active']??null)==='M') {
            $balance=(int)$row['ID']===(int)$job['enrollment_id'] && (int)$row['IDPAG']===(int)$job['idpag']
                && $row['TIPUS_INSC']==='I' && (int)$job['pending_cents']>0
                && TransitionalCourseTerms::cents((string)$row['A_PAGAR'])-TransitionalCourseTerms::cents((string)$row['PAGAMENT'])===(int)$job['pending_cents'];
        } elseif ($defaulter) {
            $balance=self::defaulterBalance($row,$job);
        } else {
            $balance=CoursePayerV2::currentBalance($row,$job);
        }
        if (!$balance) return false;
        $type=(string)($row['TIPUS_DESC']??'');
        $state=(string)($row['VALID_DESC']??'');
        // USOC and its rejected-discount handoff have their own route.
        return $type!=='4' && !(in_array($type,['0','1'],true)&&$state==='2')
            && (!in_array($type,['5','6','7','8'],true)||$state==='1');
    }

    /** Do not relax payer-change eligibility: only a DEFAULTER notice can
     * request this read-only invitation for an outstanding M enrollment. */
    private static function defaulterBalance(array $row,array $job): bool
    {
        if ((string)($row['active']??'')!=='M' || ($row['TIPUS_INSC']??null)!=='I'
            || (int)($row['ID']??0)!==(int)($job['enrollment_id']??0)
            || (int)($row['IDPAG']??0)!==(int)($job['idpag']??0)) return false;
        try {
            [,,$pending]=DebtClaimDefaulterSource::money($row);
            return \Prisma\Sif\Domain\StrictMoneyCents::parse($pending)===(int)($job['pending_cents']??0);
        } catch (\Throwable) { return false; }
    }

    /** Caller holds the OTP, CURS and WEB locks and has checked the actual recipient. */
    public static function issue(PDO $db,PDO $web,array $job,array $profile,array $providers, bool $defaulter = false): ?string
    {
        // Ordinary unrotated DEFAULTER contacts do not need Payer V2
        // change/rotation activation when the real canonical checkout is
        // already authorized. Retain every OTP/revocation/cutover gate.
        $ordinaryDefaulter=$defaulter && ($profile['rotate']??null)===false
            && ($job['authorization_uuid']??null)===null && getenv('SIF_ENV')==='development';
        if (!self::enabled() && $ordinaryDefaulter) {
            try { HistoricalPaymentAccess::assertCanonicalGates('CURS',true); }
            catch (\RuntimeException) { return null; }
        } elseif (!self::enabled()) return null;
        if ($db===$web||$db->inTransaction()||!$web->inTransaction()) return null;
        $row=self::readEligible($db,$web,$job,$profile,false,$defaulter);
        if ($row===null||!$db->beginTransaction()) return null;
        try {
            return self::proveAndResolve($db,$web,$row,$job,$profile,$providers);
        } finally {
            if ($db->inTransaction()) $db->rollBack();
        }
    }

    /** Secretary READ_LINK only; the caller proves the exact committed ROTATE
     * event and delivery state. No mail dispatch or legacy link fallback. */
    public static function consult(PDO $db,PDO $web,array $job,array $profile,array $providers): ?string
    {
        if (!self::enabled()||$db===$web||$db->inTransaction()||!$web->inTransaction()
            ||($profile['rotate']??null)!==true) return null;
        $row=self::readEligible($db,$web,$job,$profile,false,false,true);
        if ($row===null||!$db->beginTransaction()) return null;
        try {
            return self::proveAndResolve($db,$web,$row,$job,$profile,$providers);
        } finally {
            if ($db->inTransaction()) $db->rollBack();
        }
    }

    /** FINAL already owns FLOW, CURS, OTP and WEB locks. Reuse this issuer
     * without mutating payer authorization, starting a second transaction
     * or reviving any revoked link. The caller verifies the exact FINAL
     * journal/actor, recipient and same debt before/after the academic ACK. */
    public static function issueFinalLocked(PDO $db,PDO $web,array $job,string $recipientHash,array $providers): ?string
    {
        if (!self::enabled()||$db===$web||!$db->inTransaction()||!$web->inTransaction()
            || !CourseTermsFundEvidence::supported($providers)
            || !preg_match('/^[a-f0-9]{64}$/D',$recipientHash)) return null;
        $id=(int)$job['enrollment_id'];$order=(int)$job['idpag'];
        foreach (['prisma:payment-otp:'.$id,'sif:uc014:course:'.$id] as $lock) {
            $q=$db->prepare('SELECT IS_USED_LOCK(?) = CONNECTION_ID()');
            if (!$q||!$q->execute([$lock])||(int)$q->fetchColumn()!==1) return null;
        }
        // OTP owns the recipient and current generation/revocation rules.
        $rotated=(new PaymentAccessOtpService($db,$web,[]))->noticeInvitation($id,$order,$recipientHash);
        $profile=['send'=>true,'rotate'=>$rotated!==null];
        $row=self::readEligible($db,$web,$job,$profile,true);
        if ($row===null) return null;
        $url=self::proveAndResolve($db,$web,$row,$job,$profile,$providers);
        if (!is_string($url)||!preg_match('~^https://pay-dev[.]prisma[.]cat/pagament/#(?:(?:ci2|cp2)[.]'.$order.'[.][a-f0-9]{64}|(?:ci3|cp3)[.][A-Za-z0-9_-]{39,380})$~D',$url)
            || ($rotated!==null&&!hash_equals($rotated,$url))) return null;
        return $url;
    }

    private static function readEligible(PDO $db,PDO $web,array $job,array $profile,bool $final,bool $defaulter=false,bool $consultation=false): ?array
    {
        $id=(int)$job['enrollment_id'];
        $order=(int)$job['idpag'];
        $q=$web->prepare('SELECT i.*,i.`INSC CURS` AS active FROM inscripcions i WHERE IDPAG=? LIMIT 2 FOR UPDATE');
        if (!$q||!$q->execute([$order])) return null;
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1||!self::eligibleForState($rows[0],$job,$profile,$final,$defaulter,$consultation)) return null;
        $row=$rows[0];
        $q=$web->prepare('SELECT VALIDAT FROM recent_titulat WHERE ID_INSC=? LIMIT 2 FOR UPDATE');
        if (!$q||!$q->execute([$id])) return null;
        $novice=$q->fetchAll(PDO::FETCH_COLUMN);
        if (count($novice)>1||($novice!==[]&&!in_array((string)$novice[0],['1','2'],true))) return null;
        NoviceSecretaryPaymentReadiness::assertReady($db,$web,$id);
        return $row;
    }

    private static function proveAndResolve(PDO $db,PDO $web,array $row,array $job,array $profile,array $providers): ?string
    {
        $id=(int)$job['enrollment_id'];
        $order=(int)$job['idpag'];
        (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
        SensitiveDiscountPaymentFence::assertOpen($db,$id);
        $proof=(new DiscountEvidenceCheckoutProvenanceGuard())->verify($db,$web,$row);
        if (in_array((string)$row['TIPUS_DESC'],['5','6','7','8'],true)
            && !in_array($proof['provenance']??null,['UC020B_VERIFIED','UC116_VERIFIED'],true)) return null;
        $funds=CourseTermsFundEvidence::read($db,$web,$row,$providers,[]);
        CourseTermsSharedChecks::verify($db,$row,$funds,['price'=>(string)$row['A_PAGAR']]);
        if (!$web->inTransaction()||!$db->inTransaction()) return null;
        if ($profile['rotate']) return CoursePayerEvents::url($db,$order,$job['authorization_uuid']);
        if (CoursePayerEvents::latest($db,$order,'LINK')) return null;
        return (new CoursePaymentContinuationLink())->bookmarkableInvitationUrl($web,$order,'development');
    }
}
