<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Reconstruct the existing UC020b outbox plan from committed SIF/WEB records at handoff. */
final class SensitiveDiscountNoticeDeliverySource
{
    public const TEMPLATE_CODE='COURSE_PRICE_UPDATED_ALUMNE';
    public const TEMPLATE_VERSION='v2';

    public function load(\PDO $sif,\PDO $web,array $notice):array
    {
        if($sif->inTransaction()||$web->inTransaction())throw SifException::conflict('UC020b notice source owns its read transactions.');
        if(!in_array($notice['TEMPLATE_CODE']??null,[self::TEMPLATE_CODE,'COURSE_PRICE_UPDATED_SECRETARIA'],true)
            ||($notice['TEMPLATE_VERSION']??null)!==self::TEMPLATE_VERSION
            ||!in_array($notice['STATUS']??null,['PENDING','SENDING'],true)
            ||!in_array($notice['RECIPIENT_TYPE']??null,['ALUMNE','SECRETARIA'],true)
            ||($notice['UUID_FACTURA']??null)!==null||($notice['UUID_PAYMENT']??null)!==null){
            throw SifException::conflict('UC020b notice is not an approved sendable template.');
        }
        try{$payload=json_decode((string)($notice['PAYLOAD_JSON']??''),true,32,JSON_THROW_ON_ERROR);}
        catch(\JsonException){$payload=null;}
        $id=$payload['inscription_id']??null;
        if(!is_array($payload)||!is_int($id)||$id<1||$id>2147483647
            ||($payload['authorization_kind']??null)!=='ADMINISTRATIVE_REVIEW'
            ||($payload['price_reconfirmed']??null)!==false){
            throw SifException::conflict('UC020b notice has no administrative review binding.');
        }
        if($sif->beginTransaction()!==true)throw SifException::unavailable('UC020b notice source transaction unavailable.');
        try{
            $enrollment=$this->one($web,'SELECT * FROM inscripcions WHERE ID=? LIMIT 2',[$id]);
            $verified=(new SensitiveDiscountCheckoutProvenanceReader())->verifyIfPresent($sif,$web,$enrollment);
            if(($verified['provenance']??null)!=='UC020B_VERIFIED'){
                throw SifException::conflict('UC020b notice has no completed original documentary lineage.');
            }
            $operation=$this->one($sif,
                "SELECT o.* FROM commercial_operation o WHERE o.SOURCE_TYPE='INSCRIPCIO' AND o.SOURCE_ID=? "
                ."AND EXISTS (SELECT 1 FROM discount_validation v WHERE v.UUID_OPERATION=o.UUID_OPERATION "
                ."AND v.DISCOUNT_TYPE IN ('5','6','7','8')) LIMIT 2 FOR UPDATE",[(string)$id]);
            $case=$this->one($sif,'SELECT * FROM discount_validation WHERE UUID_OPERATION=? LIMIT 2 FOR UPDATE',[$operation['UUID_OPERATION']]);
            $uuid=$case['UUID_VALIDATION'];
            $review=$this->one($sif,"SELECT * FROM discount_evidence_work WHERE UUID_VALIDATION=? AND WORK_KIND='REVIEW' LIMIT 2 FOR UPDATE",[$uuid]);
            $projection=$this->one($sif,"SELECT * FROM discount_evidence_work WHERE UUID_VALIDATION=? AND WORK_KIND='PRICE_PROJECTION' LIMIT 2 FOR UPDATE",[$uuid]);
            $signed=SensitiveDiscountProjectionPayload::decodeVerified($projection['PAYLOAD_JSON']??null,$projection['PAYLOAD_HASH']??null,SensitiveDiscountProjectionPayload::DONE);
            if(($signed['schema']??null)!==SensitiveDiscountProjectionPayload::REVIEW_SCHEMA){
                throw SifException::conflict('UC020b notice requires the administrative review schema.');
            }
            $receipt=(new SensitiveDiscountWebReceiptVerifier((string)$projection['REQUEST_ID']))->verify($web,$case,$operation,$signed);
            $plan=(new SensitiveDiscountNeutralNotificationPlan(self::TEMPLATE_CODE,self::TEMPLATE_VERSION))
                ->build($case,$operation,$review,$projection,$receipt,(string)($enrollment['CORREU']??''),(string)$notice['RECIPIENT_TYPE']);
            foreach(['IDEMPOTENCY_KEY'=>'idempotency_key','TEMPLATE_CODE'=>'template_code',
                'TEMPLATE_VERSION'=>'template_version','RECIPIENT_TYPE'=>'recipient_type',
                'RECIPIENT_HASH'=>'recipient_hash','CORRELATION_ID'=>'correlation_id'] as $field=>$key){
                if(($notice[$field]??null)!==$plan[$key])throw SifException::conflict('UC020b notice marker or recipient changed.');
            }
            if(count($payload)!==count($plan['payload']))throw SifException::conflict('UC020b notice payload shape changed.');
            foreach($plan['payload'] as $key=>$value){
                if(!array_key_exists($key,$payload)||$payload[$key]!==$value)throw SifException::conflict('UC020b notice no longer matches its committed source.');
            }
            return ['email'=>$notice['RECIPIENT_TYPE']==='SECRETARIA'?SensitiveDiscountNeutralNotificationPlan::SECRETARY_EMAIL:strtolower(trim((string)$enrollment['CORREU'])),'notification'=>$notice,'plan'=>$plan,
                'review_result'=>['decision'=>$case['STATUS'],'reason'=>$case['REJECTION_REASON']??null,'discount_type'=>(int)$case['DISCOUNT_TYPE'],'net'=>$receipt['net']]];
        }finally{if($sif->inTransaction())$sif->rollBack();}
    }

    private function one(\PDO $db,string $sql,array $params):array
    {
        try{
            $stmt=$db->prepare($sql);
            if($stmt===false||$stmt->execute($params)!==true)throw SifException::unavailable('UC020b notice source lookup unavailable.');
            $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
            if(!is_array($rows)||!in_array($stmt->errorCode(),['00000','02000'],true))throw SifException::unavailable('UC020b notice source lookup unavailable.');
            if(count($rows)!==1)throw SifException::conflict('UC020b notice source missing or ambiguous.');
            return $rows[0];
        }catch(\PDOException){throw SifException::unavailable('UC020b notice source lookup unavailable.');}
    }
}
