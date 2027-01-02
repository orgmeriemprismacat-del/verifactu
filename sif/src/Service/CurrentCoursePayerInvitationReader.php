<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/** Consult a committed native CURS invitation. No rotation, mail or legacy fallback. */
final class CurrentCoursePayerInvitationReader
{
    private static function query(PDO $db,string $sql,array $args): \PDOStatement
    {
        $stmt=$db->prepare($sql);
        if (!$stmt||!$stmt->execute($args)) throw SifException::unavailable('Invitation lookup unavailable');
        return $stmt;
    }

    /** A saved-without-mail rotation is distinct from a pending or failed send.
     * QA isolation and the existing sent transport requirement stay intact. */
    public static function deliveryAllowsRead(array $job,array $profile,array $caps):bool
    {
        if (($caps['qa']??null)!==false||($caps['consult_rotated']??null)!==true) return false;
        if (($profile['send']??null)===false) {
            return ($job['mail_state']??null)==='NONE' && array_key_exists('mail_json',$job) && $job['mail_json']===null;
        }
        if (($profile['send']??null)!==true||($job['mail_state']??null)!=='SENT'
            ||($caps['send_rotated']??null)!==true||!is_string($job['mail_json']??null)) return false;
        $mail=json_decode($job['mail_json'],true,8,JSON_THROW_ON_ERROR);
        return is_array($mail)&&!array_key_exists('qa_sha256',$mail);
    }

    public static function read(PDO $db,PDO $web,array $command): array
    {
        if (count($command)!==5||($command['action']??null)!=='READ_LINK'
            ||!is_int($command['id_insc']??null)||$command['id_insc']<=0||$command['id_insc']>2147483647
            ||!is_int($command['idpag']??null)||$command['idpag']<=0||$command['idpag']>2147483647
            ||!is_string($command['scope_dni']??null)||!preg_match('/^[a-f0-9]{64}$/D',$command['scope_dni'])
            ||!is_string($command['expected']??null)
            ||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$command['expected'])) {
            throw SifException::validation('Invalid invitation scope');
        }
        $caps=CoursePayerV2::capabilities();
        if (!CoursePayerV2::ready()||!CoursePayerInvitation::enabled()||!CoursePayerEvents::canRotate()
            ||($caps['consult_rotated']??false)!==true||($caps['qa']??true)!==false
            ||$db===$web||$db->inTransaction()||$web->inTransaction()
            ||!$db->getAttribute(PDO::ATTR_AUTOCOMMIT)||!$web->getAttribute(PDO::ATTR_AUTOCOMMIT)) {
            throw SifException::unavailable('Invitation consultation unavailable');
        }
        // Read-only independent terms composition. Do not duplicate or reach
        // inside Payer V2's private writer/provider configuration.
        $providers=(static fn()=>require dirname(__DIR__,2).'/config/course-terms.php')();
        if (!is_array($providers)||!CourseTermsFundEvidence::supported($providers)) {
            throw SifException::unavailable('Invitation evidence unavailable');
        }
        $id=$command['id_insc'];
        $order=$command['idpag'];
        $uuid=$command['expected'];
        $lock='prisma:payment-otp:'.$id;
        $course='sif:uc014:course:'.$id;
        $owned=false;
        if ((int)self::query($db,'SELECT GET_LOCK(?,3)',[$lock])->fetchColumn()!==1) {
            throw SifException::conflict('Invitation scope busy');
        }
        try {
            $owned=(int)self::query($db,'SELECT GET_LOCK(?,3)',[$course])->fetchColumn()===1;
            if (!$owned||!$web->beginTransaction()) throw SifException::conflict('Payment scope busy');
            $rows=self::query($web,'SELECT ID,IDPAG,DNI,TIPUS_INSC,`INSC CURS` AS active,A_PAGAR,PAGAMENT
                FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR UPDATE',[$order])->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)!==1||(int)$rows[0]['ID']!==$id
                ||!hash_equals($command['scope_dni'],hash('sha256',(string)$rows[0]['DNI']))) {
                throw SifException::conflict('Enrollment scope changed');
            }
            $event=CoursePayerEvents::current($db,$order);
            if (!$event||(int)$event['enrollment_id']!==$id||$event['authorization_uuid']!==$uuid) {
                throw SifException::conflict('Invitation changed');
            }
            $jobs=self::query($db,'SELECT * FROM course_payer_v2 WHERE request_key=?
                AND enrollment_id=? AND idpag=? AND authorization_uuid=? LIMIT 2',
                [$event['request_key'],$id,$order,$uuid])->fetchAll(PDO::FETCH_ASSOC);
            if (count($jobs)!==1) throw SifException::conflict('Invitation not evidenced');
            $job=$jobs[0];
            if (!in_array($job['directory_state'],['NONE','DONE'],true)
                ||!CoursePayerV2::currentBalance($rows[0],$job)) {
                throw SifException::conflict('Invitation no longer eligible');
            }
            $profile=json_decode((string)$job['profile_json'],true,8,JSON_THROW_ON_ERROR);
            if (!is_array($profile)||!self::deliveryAllowsRead($job,$profile,$caps)
                ||($profile['rotate']??null)!==true
                ||!is_string($profile['email']??null)||!filter_var($profile['email'],FILTER_VALIDATE_EMAIL)) {
                throw SifException::conflict('Invitation not authorized for consultation');
            }
            $hashes=self::query($db,"SELECT EMAIL_SHA256 FROM payment_access_contact
                WHERE SOURCE_TYPE='CURS' AND STATUS='ACTIVE' AND ID_INSC=? AND IDPAG=? AND UUID_AUTHORIZATION=?",
                [$id,$order,$uuid])->fetchAll(PDO::FETCH_COLUMN);
            if ($hashes!==[hash('sha256',strtolower($profile['email']))]) {
                throw SifException::conflict('Payer changed');
            }
            (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($db,$id,$order);
            unset($job['profile_json'],$job['mail_json'],$profile['_assignment_digest']);
            // Reuse the canonical readiness, fund, discount and checkout evidence
            // from the independent existing terms composition;
            // profile.rotate=true ensures its legacy branch is never eligible.
            $url=CoursePayerInvitation::consult($db,$web,$job,$profile,$providers);
            if (!$web->inTransaction()||$db->inTransaction()||!is_string($url)
                ||!preg_match('~^https://pay-dev[.]prisma[.]cat/pagament/#(?:cp2[.]'.$order.'[.][a-f0-9]{64}|cp3[.][A-Za-z0-9_-]{39,380})$~D',$url)) {
                throw SifException::conflict('Versioned invitation not available');
            }
            return ['id_insc'=>$id,'idpag'=>$order,'url'=>$url];
        } finally {
            try {
                try { if ($db->inTransaction()) $db->rollBack(); }
                finally { if ($web->inTransaction()) $web->rollBack(); }
            } finally {
                try { if ($owned) self::query($db,'SELECT RELEASE_LOCK(?)',[$course]); }
                finally { self::query($db,'SELECT RELEASE_LOCK(?)',[$lock]); }
            }
        }
    }
}
