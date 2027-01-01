<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Compatibility barrier at the authenticated intent response. Existing
 * non-deferred orders remain supported; a reserved order must NEVER escape
 * through an old response or replay path. This does not authorize creation,
 * retirement or any bank operation. */
final class RedsysDeferredLaunchEgress
{
    public static function assertLegacyResponse(\PDO $db,array $intent):void
    {
        $uuid=$intent['uuid_intent']??null;$order=$intent['ds_order']??null;
        if(!is_string($uuid)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/Di',$uuid)
            ||!ExpiredRedsysRecoveryProof::order($order)||array_key_exists('launch_capability',$intent)){
            throw SifException::conflict('Invalid bank intent delivery identity');
        }
        // Missing additive schema is the only allowed fallback. If it exists,
        // permission/transport/other errors must not be interpreted as absence.
        try{
            $s=$db->prepare('SELECT UUID_INTENT,DS_ORDER,PROTOCOL_VERSION,STATE,EXPOSED_AT,RETIRED_AT FROM redsys_deferred_launch_custody WHERE UUID_INTENT=? OR DS_ORDER=? LIMIT 2');
            if(!$s){if(self::missing($db->errorInfo()))return;throw SifException::unavailable('Bank delivery custody unavailable');}
            if(!$s->execute([$uuid,$order])){if(self::missing($s->errorInfo()))return;throw SifException::unavailable('Bank delivery custody unavailable');}
            $rows=$s->fetchAll(\PDO::FETCH_ASSOC);
            if(!is_array($rows)||!in_array($s->errorCode(),[null,'00000','02000'],true))throw SifException::unavailable('Bank delivery custody unavailable');
        }catch(\PDOException $e){
            if(self::missing($e->errorInfo??[]))return;
            throw SifException::unavailable('Bank delivery custody unavailable');
        }
        if($rows===[])return; // Old, untracked order. UNKNOWN, not non-exposure proof.
        self::assertReleased($uuid,$order,$rows);
    }

    /** Strict monotonic proof at the response boundary. Do not silently mark
     * RESERVED as EXPOSED: the authenticated new protocol must do that first. */
    public static function assertReleased(string $uuid,string $order,array $rows):void
    {
        $r=$rows[0]??null;
        if(count($rows)!==1||!is_array($r)||($r['UUID_INTENT']??null)!==$uuid||($r['DS_ORDER']??null)!==$order
            ||(string)($r['PROTOCOL_VERSION']??'')!==(string)RedsysDeferredLaunchCustody::VERSION||($r['STATE']??null)!=='EXPOSED'
            ||!is_string($r['EXPOSED_AT']??null)||$r['EXPOSED_AT']===''||!array_key_exists('RETIRED_AT',$r)||$r['RETIRED_AT']!==null){
            throw SifException::conflict('Bank intent has not been released for delivery');
        }
    }

    private static function missing(array $info):bool
    {
        return ($info[0]??null)==='42S02'&&(int)($info[1]??0)===1146;
    }
}
