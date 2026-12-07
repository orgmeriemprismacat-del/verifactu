<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/** Bounded queue scan: one obsolete source cannot starve every later recipient. */
final class DiscountEvidenceNoticeQueue
{
    public function nextReady(\PDO $db,\Closure $verify,?\Closure $quarantine=null):array
    {
        $s=$db->prepare("SELECT UUID_NOTIFICATION FROM notification_outbox WHERE STATUS='PENDING'
            AND TEMPLATE_CODE IN ('UC116_REVIEW_COMPLETED_ALUMNE','COURSE_PRICE_UPDATED_ALUMNE','COURSE_PRICE_UPDATED_SECRETARIA')
            AND (NEXT_ATTEMPT_AT IS NULL OR NEXT_ATTEMPT_AT<=CURRENT_TIMESTAMP(6))
            ORDER BY CREATED_AT,ID LIMIT 25");
        if($s===false||$s->execute()!==true)throw SifException::unavailable('Documentary notice queue unavailable.');
        $rows=$s->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($rows)||!in_array($s->errorCode(),['00000','02000',null,''],true))
            throw SifException::unavailable('Documentary notice queue unavailable.');
        $blocked=0;
        foreach($rows as $row){
            $uuid=$row['UUID_NOTIFICATION']??null;
            if(!is_string($uuid)||!preg_match('/^[a-f0-9-]{36}$/D',$uuid))
                throw SifException::conflict('Documentary queue identity invalid.');
            try{return ['status'=>'READY','uuid'=>$uuid,'verified'=>$verify($uuid),'blocked'=>$blocked];}
            catch(SifException $e){
                if(!in_array($e->getCode(),[409,422],true))throw $e;
                ++$blocked;
                // Only a fully gated --send caller supplies this explicit
                // disposition. Dry-run never claims, retries or changes rows.
                if($quarantine!==null)$quarantine($uuid);
            }
        }
        return ['status'=>$blocked?'REVIEW_REQUIRED':'IDLE','blocked'=>$blocked];
    }
}
