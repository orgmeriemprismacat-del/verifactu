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
        if (self::enabled() || PaymentAccessOtpService::courseProductionEnabled()) return true;
        if (getenv('SIF_ENV')!=='development') return false;
        return (int)self::query($db,"SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema=DATABASE() AND table_name='course_payer_event'",[])->fetchColumn()===1;
    }

    public static function latest(PDO $db,int $order,string $kind): ?array
    {
        if (!self::enabled() && !self::enforce($db)) return null;
        return self::query($db,'SELECT * FROM course_payer_event WHERE idpag=? AND kind=? ORDER BY seq DESC LIMIT 1',
            [$order,$kind])->fetch(PDO::FETCH_ASSOC)?:null;
    }

    public static function summary(PDO $db,int $id,int $order): array
    {
        if (!self::enabled() && !self::enforce($db)) return [];
        $out=['history'=>[],'debt'=>null,'link'=>null,'link_authorization_uuid'=>null,'debt_pending_cents'=>null];
        foreach (['DEBT','LINK'] as $kind) {
            $r=self::latest($db,$order,$kind);
            if (!$r) continue;
            if ((int)$r['enrollment_id']!==$id) throw SifException::conflict('Payer scope changed');
            if ($kind==='LINK') {
                $out['link']=$r['operation'];
                $out['link_authorization_uuid']=$r['authorization_uuid'];
            }
            elseif ($r['operation']!=='RELEASE') {
                $out['debt']=self::entity($r);
                $out['debt_pending_cents']=(int)$r['pending_cents'];
            }
        }
        $rows=self::query($db,'SELECT seq,kind,operation,created_at,actor,reason,pending_cents,request_key,entity_json
            FROM course_payer_event WHERE enrollment_id=? AND idpag=? ORDER BY seq DESC LIMIT 20',[$id,$order])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $r['entity']=$r['kind']==='DEBT'?self::entity($r):null;
            unset($r['entity_json']);
            $out['history'][]=$r;
        }
        return $out;
    }

    private static function entity(array $row):array
    {
        $entity=json_decode($row['entity_json'],true,5,JSON_THROW_ON_ERROR);
        if (!is_array($entity)||!is_string($entity['company']??null)||trim($entity['company'])===''
            ||!is_string($entity['nif']??null)||trim($entity['nif'])===''
            ||!is_string($entity['entity']??null)) throw SifException::conflict('Invalid debt journal');
        return array_intersect_key($entity,array_flip(['entity','company','nif']));
    }

    private static function append(PDO $db,array $cmd,string $actor,string $uuid,string $kind,string $op,?array $entity,?string $ref):void
    {
        if (!self::enabled()||!$db->inTransaction()||trim($actor)===''||trim($uuid)===''
            ||!is_string($cmd['reason']??null)||trim($cmd['reason'])===''||strlen($cmd['reason'])>255
            ||!is_int($cmd['pending']??null)||$cmd['pending']<=0
            ||!is_int($cmd['id_insc']??null)||$cmd['id_insc']<=0
            ||!is_int($cmd['order']??null)||$cmd['order']<=0
            ||!is_string($cmd['request']??null)||!preg_match('/^[a-f0-9]{32}$/D',$cmd['request']))
            throw SifException::conflict('Invalid payer operation');
        self::query($db,'INSERT INTO course_payer_event
            (enrollment_id,idpag,kind,operation,authorization_uuid,request_key,actor,reason,pending_cents,entity_json,evidence_ref)
            VALUES (?,?,?,?,?,?,?,?,?,?,?)',[$cmd['id_insc'],$cmd['order'],$kind,$op,$uuid,$cmd['request'],$actor,
            $cmd['reason'],$cmd['pending'],$entity===null?null:json_encode($entity,JSON_THROW_ON_ERROR),$ref]);
    }

    public static function debt(PDO $db,array $cmd,string $actor,string $uuid,?\Closure $mandate=null):string
    {
        if (!self::enabled()||!$db->inTransaction()||!is_bool($cmd['profile']['debt']??null)
            ||!is_bool($cmd['profile']['release']??false)) throw SifException::conflict('Invalid payer operation');
        $old=self::latest($db,$cmd['order'],'DEBT');
        $active=$old && $old['operation']!=='RELEASE';
        $release=($cmd['profile']['release']??false)===true;
        if (($old && (int)$old['enrollment_id']!==$cmd['id_insc']) || ($release && !$active)
            || $release===$cmd['profile']['debt']) throw SifException::conflict('Review responsibility');
        $op=$release?'RELEASE':($active?'REPLACE':'ASSIGN');
        if ($active && $cmd['pending']>(int)$old['pending_cents']) throw SifException::conflict('Review changed debt');
        $entity=$release?self::entity($old):
            array_intersect_key($cmd['profile'],array_flip(['entity','company','nif']));
        $cmd['profile']=$entity+['debt'=>true];
        $scope=CoursePayerAssignment::scope($cmd,$actor,$uuid)+['operation'=>$op,'previous'=>(int)($old['seq']??0)];
        // Administrative assignment of the unpaid remainder, not ownership of
        // earlier receipts. The contact must have been authorized by the same
        // Secretariat actor within the managed payment-access transaction.
        $contacts=self::query($db,"SELECT UUID_AUTHORIZATION,IDPAG,AUTHORIZED_BY FROM payment_access_contact
            WHERE SOURCE_TYPE='CURS' AND ID_INSC=? AND STATUS='ACTIVE'",
            [$cmd['id_insc']])->fetchAll(PDO::FETCH_ASSOC);
        if (count($contacts)!==1 || $contacts[0]['UUID_AUTHORIZATION']!==$uuid
            || (int)$contacts[0]['IDPAG']!==$cmd['order'] || $contacts[0]['AUTHORIZED_BY']!==$actor) throw SifException::conflict('Payer authorization changed');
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
    public static function revoke(PDO $db,int $id,int $order,string $actor,string $reason,?string $request=null):void
    {
        $r=self::latest($db,$order,'LINK');
        if (!$r) return;
        if ((int)$r['enrollment_id']!==$id) throw SifException::conflict('Payer scope changed');
        if ($r['operation']==='REVOKE') return;
        self::append($db,['id_insc'=>$id,'order'=>$order,'request'=>$request??bin2hex(random_bytes(16)),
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

    /** cp2 stays the authenticated journal capability. New public URLs wrap
     * it in an opaque envelope without changing the existing event or secret. */
    public static function unwrapInvitation(string $token): string
    {
        if (!str_starts_with($token,'cp3.')) return $token;
        CoursePaymentContinuationLink::loadPrivateCodec('inc/PermanentPaymentInvitation.php');
        $inner=\PermanentPaymentInvitation::open(substr($token,4),(string)getenv('SIF_PAYER_LINK_SECRET'),'CURS_PAYER');
        if (!preg_match('/^cp2[.][1-9][0-9]*[.][a-f0-9]{64}$/D',$inner))
            throw SifException::forbidden('Inactive payer link');
        return $inner;
    }

    public static function sameInvitationUrl(string $current,string $other): bool
    {
        $prefix='https://pay-dev.prisma.cat/pagament/#';
        if (!str_starts_with($current,$prefix)||!str_starts_with($other,$prefix)) return false;
        return hash_equals(self::unwrapInvitation(substr($current,strlen($prefix))),self::unwrapInvitation(substr($other,strlen($prefix))));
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
        CoursePaymentContinuationLink::loadPrivateCodec('inc/PermanentPaymentInvitation.php');
        return 'https://pay-dev.prisma.cat/pagament/#cp3.'.\PermanentPaymentInvitation::seal(self::token($r),(string)getenv('SIF_PAYER_LINK_SECRET'),'CURS_PAYER');
    }

    public static function admit(PDO $db,int $order,string $token):?string
    {
        return self::admitVersion($db,$order,$token)['authorization_uuid']??null;
    }

    /** Return the exact journal event whose token was authenticated. */
    public static function admitVersion(PDO $db,int $order,string $token):?array
    {
        $token=self::unwrapInvitation($token);
        $r=self::current($db,$order);
        if (!$r && !str_starts_with($token,'cp2.')) return null;
        if (!$r || !hash_equals(self::token($r),$token)) throw SifException::forbidden('Superseded invitation');
        return $r;
    }
}
