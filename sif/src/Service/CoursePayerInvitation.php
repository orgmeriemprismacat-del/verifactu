<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;

/** Recheck CURS eligibility before delivering a legacy or versioned invitation. */
final class CoursePayerInvitation
{
    public static function enabled(): bool
    {
        if (!CoursePayerV2::enabled() || getenv('SIF_PAYER_V2_INVITATION_DEV')!=='1'
            || getenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED')!=='1'
            || getenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED')!=='1'
            || !class_exists(CoursePaymentContinuationLink::class)) return false;
        try { PaymentAccessOtpService::assertEnabled(); }
        catch (\RuntimeException) { return false; }
        return true;
    }

    public static function eligible(array $row,array $job,array $profile): bool
    {
        if ((($profile['rotate']??null)!==false && (!class_exists(CoursePayerEvents::class)||!CoursePayerEvents::canRotate())) || ($profile['send']??null)!==true
            || !CoursePayerV2::currentBalance($row,$job)) return false;
        $type=(string)($row['TIPUS_DESC']??'');
        $state=(string)($row['VALID_DESC']??'');
        // USOC and its rejected-discount handoff have their own route.
        return $type!=='4' && !(in_array($type,['0','1'],true)&&$state==='2')
            && (!in_array($type,['5','6','7','8'],true)||$state==='1');
    }

    /** Caller holds the OTP, CURS and WEB locks and has checked the actual recipient. */
    public static function issue(PDO $db,PDO $web,array $job,array $profile,array $providers): ?string
    {
        if (!self::enabled()||$db===$web||$db->inTransaction()||!$web->inTransaction()) return null;
        $id=(int)$job['enrollment_id'];
        $order=(int)$job['idpag'];
        $q=$web->prepare('SELECT i.*,i.`INSC CURS` AS active FROM inscripcions i WHERE IDPAG=? LIMIT 2 FOR UPDATE');
        if (!$q||!$q->execute([$order])) return null;
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1||!self::eligible($rows[0],$job,$profile)) return null;
        $row=$rows[0];
        $q=$web->prepare('SELECT VALIDAT FROM recent_titulat WHERE ID_INSC=? LIMIT 2 FOR UPDATE');
        if (!$q||!$q->execute([$id])) return null;
        $novice=$q->fetchAll(PDO::FETCH_COLUMN);
        if (count($novice)>1||($novice!==[]&&!in_array((string)$novice[0],['1','2'],true))) return null;
        NoviceSecretaryPaymentReadiness::assertReady($db,$web,$id);
        if (!$db->beginTransaction()) return null;
        try {
            (new \Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository())->lockInscription($db,$id);
            SensitiveDiscountPaymentFence::assertOpen($db,$id);
            $proof=(new DiscountEvidenceCheckoutProvenanceGuard())->verify($db,$web,$row);
            if (in_array((string)$row['TIPUS_DESC'],['5','6','7','8'],true)
                && !in_array($proof['provenance']??null,['UC020B_VERIFIED','UC116_VERIFIED'],true)) return null;
            $funds=CourseTermsFundEvidence::read($db,$web,$row,$providers,[]);
            CourseTermsSharedChecks::verify($db,$row,$funds,['price'=>(string)$row['A_PAGAR']]);
            if (!$web->inTransaction()||!$db->inTransaction()) return null;
            $email=strtolower(trim((string)($profile['email']??'')));
            if (!filter_var($email,FILTER_VALIDATE_EMAIL)) return null;
            $versioned=(new PaymentAccessOtpService($db,$web,[]))->noticeInvitation($id,$order,hash('sha256',$email));
            if ($profile['rotate']) return $versioned;
            if ($versioned!==null || CoursePayerEvents::latest($db,$order,'LINK')) return null;
            return (new CoursePaymentContinuationLink())->bookmarkableInvitationUrl($web,$order,'development');
        } finally {
            if ($db->inTransaction()) $db->rollBack();
        }
    }
}
