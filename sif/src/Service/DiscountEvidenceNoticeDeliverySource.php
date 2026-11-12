<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Exception\SifException;

/** Revalidate the same WEB & SIF case at message handoff time; no fiscal effects. */
final class DiscountEvidenceNoticeDeliverySource
{
    /** @return array{email:string,notification:array,plan:array} */
    public function load(\PDO $sif,\PDO $web,string $uuid):array
    {
        if(!preg_match('/^[0-9a-f-]{36}$/D',$uuid))throw SifException::validation('Invalid UC116 notification ID.');
        try{
            $q=$sif->prepare('SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION=?');
            if($q===false||$q->execute([$uuid])!==true)throw SifException::unavailable('Documentary notice lookup unavailable.');
            $notice=$q->fetch(\PDO::FETCH_ASSOC);
            if(!in_array($q->errorCode(),['00000','02000'],true))throw SifException::unavailable('Documentary notice lookup unavailable.');
        }catch(\PDOException){throw SifException::unavailable('Documentary notice lookup unavailable.');}
        if(is_array($notice)&&($notice['UUID_NOTIFICATION']??null)!==$uuid)throw SifException::conflict('Documentary notice identity changed.');
        if(is_array($notice)&&in_array($notice['TEMPLATE_CODE']??null,['COURSE_PRICE_UPDATED_ALUMNE','COURSE_PRICE_UPDATED_SECRETARIA'],true)){
            return (new SensitiveDiscountNoticeDeliverySource())->load($sif,$web,$notice);
        }
        if(!is_array($notice)||!in_array($notice['STATUS']??null,['PENDING','SENDING'],true)
            ||($notice['UUID_FACTURA']??null)!==null||($notice['UUID_PAYMENT']??null)!==null
            ||($notice['TEMPLATE_CODE']??null)!=='UC116_REVIEW_COMPLETED_ALUMNE'
            ||($notice['TEMPLATE_VERSION']??null)!=='v1'||($notice['RECIPIENT_TYPE']??null)!=='ALUMNE'){
            throw SifException::conflict('UC116 notification is not sendable.');
        }
        $payload=json_decode((string)($notice['PAYLOAD_JSON']??''),true);
        $id=$payload['id_insc']??null;$idpag=$payload['idpag']??null;$request=$payload['review_request_id']??null;
        if(!is_array($payload)||!is_int($id)||$id<=0||!is_int($idpag)||$idpag<=0
            ||!is_string($request)||!preg_match('/^[A-Za-z0-9._:-]{8,120}$/D',$request)){
            throw SifException::conflict('UC116 notification has no valid source.');
        }
        $q=$sif->prepare('SELECT w.REQUEST_ID,w.STATUS AS WORK_STATUS,v.STATUS AS DECISION_STATUS, '
            .'o.SOURCE_TYPE,o.SOURCE_ID,o.CLASSIFICATION,o.UUID_INTENT,o.UUID_FACTURA, '
            .'JSON_UNQUOTE(JSON_EXTRACT(v.RULE_SNAPSHOT_JSON,\'$.idpag\')) AS IDPAG '
            .'FROM discount_evidence_work w JOIN discount_validation v ON v.UUID_VALIDATION=w.UUID_VALIDATION '
            .'JOIN commercial_operation o ON o.UUID_OPERATION=v.UUID_OPERATION '
            ."WHERE w.REQUEST_ID=? AND w.WORK_KIND='REVIEW'");
        $q->execute([$request]);$reviews=$q->fetchAll(\PDO::FETCH_ASSOC);
        if(count($reviews)!==1||!ctype_digit((string)($reviews[0]['SOURCE_ID']??'')))throw SifException::conflict('UC116 review no longer matches notice.');
        $s=$reviews[0];$s['IDPAG']=(int)$s['IDPAG'];
        $q=$web->prepare('SELECT ID,IDPAG,CORREU,TIPUS_DESC,VALID_DESC,`INSC CURS`,PAGAMENT FROM inscripcions WHERE IDPAG=? LIMIT 2');
        $q->execute([$idpag]);$enrollments=$q->fetchAll(\PDO::FETCH_ASSOC);
        $q=$web->prepare('SELECT ID_INSC,IDPAG,REQUEST_ID,ORIGINAL_TYPE,STATE FROM discount_documentary_projection WHERE ID_INSC=? LIMIT 2');
        $q->execute([$id]);$projections=$q->fetchAll(\PDO::FETCH_ASSOC);
        if(count($enrollments)!==1||count($projections)!==1)throw SifException::conflict('UC116 notice commercial source unavailable.');
        $plan=(new DiscountEvidenceNoticePlan())->build($s,$enrollments[0],$projections[0]);
        foreach(['IDEMPOTENCY_KEY'=>'idempotency_key','TEMPLATE_CODE'=>'template_code',
                 'TEMPLATE_VERSION'=>'template_version','RECIPIENT_TYPE'=>'recipient_type',
                 'RECIPIENT_HASH'=>'recipient_hash','CORRELATION_ID'=>'correlation_id'] as $field=>$key){
            if((string)($notice[$field]??'')!==(string)$plan[$key])throw SifException::conflict('UC116 delivery marker mismatch.');
        }
        if(count($payload)!==count($plan['payload']))throw SifException::conflict('UC116 notice payload fields changed.');
        foreach($plan['payload'] as $key=>$value){
            if(!array_key_exists($key,$payload)||$payload[$key]!==$value){
                throw SifException::conflict('UC116 notification payload has changed.');
            }
        }
        $email=strtolower(trim((string)$enrollments[0]['CORREU']));
        if(!hash_equals($plan['recipient_hash'],hash('sha256',$email)))throw SifException::conflict('UC116 notice recipient changed.');
        return ['email'=>$email,'notification'=>$notice,'plan'=>$plan,'review_result'=>['decision'=>$s['DECISION_STATUS'],'reason'=>$s['DECISION_STATUS']==='REJECTED'?'NOT_CONFIRMED':null,'discount_type'=>(int)$projections[0]['ORIGINAL_TYPE'],'projection_status'=>$s['WORK_STATUS']]];
    }
}
