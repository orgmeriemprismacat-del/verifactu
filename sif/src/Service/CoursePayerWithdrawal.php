<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/** Revocation of payment access only, never RELEASE of administrative debt. */
final class CoursePayerWithdrawal
{
    public static function enabled():bool
    {
        return CoursePayerV2::enabled() && CoursePayerEvents::enabled()
            && getenv('SIF_PAYER_V2_WRITE_DEV')==='1';
    }

    private static function query(PDO $db,string $sql,array $args):\PDOStatement
    {
        $s=$db->prepare($sql);
        if (!$s||!$s->execute($args)) throw SifException::unavailable('Payer withdrawal unavailable');
        return $s;
    }

    public static function available(PDO $db):bool
    {
        return (int)self::query($db,"SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema=DATABASE() AND table_name='course_payer_withdrawal'",[])->fetchColumn()===1;
    }

    public static function validate(array $c):void
    {
        if (count($c)!==7 || ($c['action']??null)!=='WITHDRAW_ACCESS'
            || !is_int($c['id_insc']??null)||$c['id_insc']<=0
            || !is_int($c['order']??null)||$c['order']<=0
            || !is_string($c['expected']??null)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$c['expected'])
            || !is_string($c['scope_dni']??null)||!preg_match('/^[a-f0-9]{64}$/D',$c['scope_dni'])
            || !is_string($c['request']??null)||!preg_match('/^[a-f0-9]{32}$/D',$c['request'])
            || !is_string($c['reason']??null)||trim($c['reason'])!==$c['reason']||$c['reason']===''
            || strlen($c['reason'])>255||preg_match('/[[:cntrl:]<>]/u',$c['reason'])!==0)
            throw SifException::validation('Invalid payer withdrawal');
    }

    private static function digest(array $c,string $actor):string
    {
        // Canonical key order: independent of JSON object serialization.
        return hash('sha256',json_encode([$actor,$c['action'],$c['id_insc'],$c['order'],
            $c['expected'],$c['scope_dni'],$c['request'],$c['reason']],JSON_THROW_ON_ERROR));
    }

    public static function hasReceipt(PDO $db,array $c,string $actor):bool
    {
        self::validate($c);
        $old=self::query($db,'SELECT digest FROM course_payer_withdrawal WHERE request_key=?',[$c['request']])->fetchColumn();
        if ($old===false) return false;
        if (!is_string($old)||!hash_equals($old,self::digest($c,$actor))) throw SifException::conflict('Request changed');
        return true;
    }

    public static function history(PDO $db,int $id,int $order):array
    {
        return self::query($db,'SELECT request_key,authorization_uuid,actor,reason,created_at
            FROM course_payer_withdrawal WHERE enrollment_id=? AND idpag=?
            ORDER BY created_at DESC,request_key DESC LIMIT 20',[$id,$order])->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Must be called under the OTP and CURS locks, in both transactions. */
    public static function prepare(PDO $db,PDO $web,array $c,string $actor):bool
    {
        self::validate($c);
        if (!self::enabled()||!$db->inTransaction()||!$web->inTransaction())
            throw SifException::unavailable('Payer withdrawal disabled');
        (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,$c['id_insc']);
        if (self::hasReceipt($db,$c,$actor)) return false;
        $rows=self::query($web,'SELECT ID,IDPAG,DNI,TIPUS_INSC,`INSC CURS` AS active
            FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR UPDATE',[$c['order']])->fetchAll(PDO::FETCH_ASSOC);
        $r=$rows[0]??[];
        if (count($rows)!==1||(int)$r['ID']!==$c['id_insc']||$r['TIPUS_INSC']!=='I'
            ||(string)$r['active']!=='1'||hash('sha256',$r['DNI'])!==$c['scope_dni'])
            throw SifException::conflict('Enrollment changed');
        $contacts=self::query($db,"SELECT UUID_AUTHORIZATION,IDPAG FROM payment_access_contact
            WHERE SOURCE_TYPE='CURS' AND ID_INSC=? AND STATUS='ACTIVE' FOR UPDATE",
            [$c['id_insc']])->fetchAll(PDO::FETCH_ASSOC);
        self::assertContact($c,$contacts);
        return true;
    }

    public static function assertContact(array $c,array $contacts):void
    {
        if (count($contacts)!==1||$contacts[0]['UUID_AUTHORIZATION']!==$c['expected']
            ||(int)$contacts[0]['IDPAG']!==$c['order']) throw SifException::conflict('Payer changed');
    }

    /** Caller has already checked exact contact under the locks; joins the
     * contact and challenge transaction. An existing versioned link is revoked,
     * but no debt event, profile, receipt ownership or fiscal row is modified. */
    public static function record(PDO $db,array $c,string $actor):void
    {
        self::validate($c);
        if (!self::enabled()||!$db->inTransaction()||trim($actor)==='')
            throw SifException::conflict('Missing withdrawal transaction');
        CoursePayerEvents::revoke($db,$c['id_insc'],$c['order'],$actor,$c['reason'],$c['request']);
        if (self::query($db,'INSERT INTO course_payer_withdrawal
            (request_key,authorization_uuid,enrollment_id,idpag,actor,reason,digest) VALUES (?,?,?,?,?,?,?)',
            [$c['request'],$c['expected'],$c['id_insc'],$c['order'],$actor,$c['reason'],self::digest($c,$actor)])->rowCount()!==1)
            throw SifException::unavailable('Withdrawal receipt unavailable');
    }
}
