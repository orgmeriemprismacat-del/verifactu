<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/** Administrative responsibility for unpaid CURS amounts only. No movement or fiscal writes. */
final class CoursePayerEvents
{
    public static function enabled(): bool
    {
        return getenv('SIF_ENV')==='development' && getenv('SIF_PAYER_EVENTS_DEV')==='1';
    }

    private static function query(PDO $db,string $sql,array $args): \PDOStatement
    {
        $s=$db->prepare($sql);
        if (!$s||!$s->execute($args)) throw SifException::unavailable('Payer journal unavailable');
        return $s;
    }

    /** Disabling new writes must not resurrect a revoked legacy invitation. */
    public static function enforce(PDO $db):bool
    {
        if (self::enabled()) return true;
        if (getenv('SIF_ENV')!=='development') return false;
        return (int)self::query($db,"SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema=DATABASE() AND table_name='course_payer_event'",[])->fetchColumn()===1;
    }

    public static function latest(PDO $db,int $order,string $kind): ?array
    {
        if (!self::enabled() && ($kind!=='LINK'||!self::enforce($db))) return null;
        return self::query($db,'SELECT * FROM course_payer_event WHERE idpag=? AND kind=? ORDER BY seq DESC LIMIT 1',
            [$order,$kind])->fetch(PDO::FETCH_ASSOC)?:null;
    }

    public static function summary(PDO $db,int $id,int $order): array
    {
        if (!self::enabled()) return [];
        $out=['history'=>[],'debt'=>null,'link'=>null];
        foreach (['DEBT','LINK'] as $kind) {
            $r=self::latest($db,$order,$kind);
            if (!$r) continue;
            if ((int)$r['enrollment_id']!==$id) throw SifException::conflict('Payer scope changed');
            if ($kind==='LINK') $out['link']=$r['operation'];
            elseif ($r['operation']!=='RELEASE') $out['debt']=json_decode($r['entity_json'],true,5,JSON_THROW_ON_ERROR);
        }
        $out['history']=self::query($db,'SELECT operation,created_at,actor,reason,pending_cents FROM course_payer_event
            WHERE enrollment_id=? AND idpag=? ORDER BY seq DESC LIMIT 20',[$id,$order])->fetchAll(PDO::FETCH_ASSOC);
        return $out;
    }

    private static function append(PDO $db,array $cmd,string $actor,string $uuid,string $kind,string $op,?array $entity,?string $ref):void
    {
        if (!self::enabled()||!$db->inTransaction()||trim($actor)===''||trim($cmd['reason'])===''||$cmd['pending']<=0)
            throw SifException::conflict('Invalid payer operation');
        self::query($db,'INSERT INTO course_payer_event
            (enrollment_id,idpag,kind,operation,authorization_uuid,request_key,actor,reason,pending_cents,entity_json,evidence_ref)
            VALUES (?,?,?,?,?,?,?,?,?,?,?)',[$cmd['id_insc'],$cmd['order'],$kind,$op,$uuid,$cmd['request'],$actor,
            $cmd['reason'],$cmd['pending'],$entity===null?null:json_encode($entity,JSON_THROW_ON_ERROR),$ref]);
    }

    public static function debt(PDO $db,array $cmd,string $actor,string $uuid,?\Closure $mandate=null):string
    {
        if (!self::enabled()||!$db->inTransaction()) throw SifException::conflict('Invalid payer operation');
        $old=self::latest($db,$cmd['order'],'DEBT');
        $active=$old && $old['operation']!=='RELEASE';
        $release=($cmd['profile']['release']??false)===true;
        if (($old && (int)$old['enrollment_id']!==$cmd['id_insc']) || ($release && !$active)
            || $release===$cmd['profile']['debt']) throw SifException::conflict('Review responsibility');
        $op=$release?'RELEASE':($active?'REPLACE':'ASSIGN');
        if ($active && $cmd['pending']>(int)$old['pending_cents']) throw SifException::conflict('Review changed debt');
        $entity=$release?json_decode($old['entity_json'],true,5,JSON_THROW_ON_ERROR):
            array_intersect_key($cmd['profile'],array_flip(['entity','company','nif']));
        $cmd['profile']=$entity+['debt'=>true];
        $scope=CoursePayerAssignment::scope($cmd,$actor,$uuid)+['operation'=>$op,'previous'=>(int)($old['seq']??0)];
        // Administrative assignment of the unpaid remainder, not ownership of
        // earlier receipts. The contact must have been authorized by the same
        // Secretariat actor within the managed payment-access transaction.
        $contacts=self::query($db,"SELECT UUID_AUTHORIZATION FROM payment_access_contact
            WHERE SOURCE_TYPE='CURS' AND ID_INSC=? AND IDPAG=? AND STATUS='ACTIVE' AND AUTHORIZED_BY=?",
            [$cmd['id_insc'],$cmd['order'],$actor])->fetchAll(PDO::FETCH_COLUMN);
        if ($contacts!==[$uuid]) throw SifException::conflict('Payer authorization changed');
        $ref=null;
        if ($mandate!==null) {
            // Preserve explicit private compositions; a second mandate is no
            // longer required for the native administrative path.
            $proof=$mandate($db,$scope,$entity);
            if (!is_array($proof)||($proof['authorized']??null)!==true||!is_string($proof['evidence_ref']??null)
                ||trim($proof['evidence_ref'])===''||strlen($proof['evidence_ref'])>160) throw SifException::conflict('Mandate required');
            foreach ($scope as $field=>$value) if (($proof[$field]??null)!==$value) throw SifException::conflict('Mandate scope mismatch');
            $ref=$proof['evidence_ref'];
        }
        self::append($db,$cmd,$actor,$uuid,'DEBT',$op,$entity,$ref);
        // No fabricated evidence_ref: actor, authorization UUID, request and
        // reason already identify the administrative event.
        return hash('sha256',json_encode([$scope,$ref],JSON_THROW_ON_ERROR));
    }

    public static function rotate(PDO $db,array $cmd,string $actor,string $uuid):void
    {
        if (!self::canRotate()) throw SifException::unavailable('Rotation disabled');
        self::append($db,$cmd,$actor,$uuid,'LINK','ROTATE',null,null);
    }

    /** The existing OTP administration can revoke or replace the contact independently. */
    public static function revoke(PDO $db,int $id,int $order,string $actor,string $reason):void
    {
        $r=self::latest($db,$order,'LINK');
        if (!$r || $r['operation']==='REVOKE') return;
        if ((int)$r['enrollment_id']!==$id) throw SifException::conflict('Payer scope changed');
        self::append($db,['id_insc'=>$id,'order'=>$order,'request'=>bin2hex(random_bytes(16)),
            'reason'=>$reason,'pending'=>(int)$r['pending_cents']],$actor,$r['authorization_uuid'],'LINK','REVOKE',null,null);
    }

    public static function canRotate():bool
    {
        return self::enabled() && CoursePayerV2::enabled() && getenv('SIF_PAYER_ROTATE_DEV')==='1'
            && strlen(trim((string)getenv('SIF_PAYER_LINK_SECRET')))>=32;
    }

    private static function token(array $r):string
    {
        $secret=(string)getenv('SIF_PAYER_LINK_SECRET');
        if (strlen(trim($secret))<32) throw SifException::unavailable('Missing invitation key');
        $scope=implode('|',['CURS-PAYER-2',$r['enrollment_id'],$r['idpag'],$r['seq'],$r['authorization_uuid']]);
        return 'cp2.'.$r['idpag'].'.'.hash_hmac('sha256',$scope,$secret);
    }

    /** Active contact required even after a legacy REVOKE or SET. */
    public static function current(PDO $db,int $order):?array
    {
        $r=self::latest($db,$order,'LINK');
        if (!$r) return null;
        $ids=self::query($db,"SELECT UUID_AUTHORIZATION FROM payment_access_contact
            WHERE SOURCE_TYPE='CURS' AND ID_INSC=? AND IDPAG=? AND STATUS='ACTIVE'",
            [$r['enrollment_id'],$order])->fetchAll(PDO::FETCH_COLUMN);
        if ($r['operation']!=='ROTATE'||$ids!==[$r['authorization_uuid']]||!CoursePayerV2::enabled())
            throw SifException::forbidden('Inactive payer link');
        return $r;
    }

    public static function url(PDO $db,int $order,string $uuid):string
    {
        $r=self::current($db,$order);
        if (!$r||$uuid!==$r['authorization_uuid']) throw SifException::conflict('Stale invitation');
        return 'https://pay-dev.prisma.cat/pagament/#'.self::token($r);
    }

    public static function admit(PDO $db,int $order,string $token):?string
    {
        return self::admitVersion($db,$order,$token)['authorization_uuid']??null;
    }

    /** Return the exact journal event whose token was authenticated. */
    public static function admitVersion(PDO $db,int $order,string $token):?array
    {
        $r=self::current($db,$order);
        if (!$r && !str_starts_with($token,'cp2.')) return null;
        if (!$r || !hash_equals(self::token($r),$token)) throw SifException::forbidden('Superseded invitation');
        return $r;
    }
}
