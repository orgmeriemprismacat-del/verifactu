<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\DiscountSectionIntranetAcl;
use Prisma\Sif\Service\DiscountEvidenceCaseAccess;
use Prisma\Sif\Service\DiscountEvidenceEnrollmentLookup;
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD']??'')!=='POST'){
    header('Allow: POST');JsonResponse::send(['ok'=>false,'error'=>'Method not allowed'],405);return;
}
try {
    $raw=file_get_contents('php://input',false,null,0,4097);
    if(!is_string($raw)||strlen($raw)>4096)throw SifException::validation('UC116 queue request too large.');
    $config=require dirname(__DIR__,3).'/config/sif.php';
    $db=ConnectionFactory::make($config);
    $api=$config['internal_api']??[];
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($api['key_id']??''),(string)($api['secret']??''),(int)($api['max_clock_skew_seconds']??300)))
        ->authenticate($_SERVER,$raw,'POST','/api/discount-evidence/queue.php');
    try{$body=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}
    catch(JsonException){throw SifException::validation('Invalid UC116 queue JSON.');}
    if(is_array($body)&&($body['action']??null)==='lookup') {
        $keys=array_keys($body);sort($keys);
        if($keys!==['action','id_insc']||!is_int($body['id_insc'])
            ||$body['id_insc']<1||$body['id_insc']>2147483647)
            throw SifException::validation('Invalid UC116 enrollment lookup.');
        $authorization=DiscountSectionIntranetAcl::authorize($config,$actor,'uc116-queue','lookup');
        $access=new DiscountEvidenceCaseAccess($db,$authorization->evidenceRolesByAction(),$authorization);
        $lookup=(new DiscountEvidenceEnrollmentLookup($db,$access))->find(
            $actor['actor_id'],$actor['roles'],$body['id_insc']
        );
        JsonResponse::send(['ok'=>true,'result'=>$lookup]);
        return;
    }
    $after=$body['after']??null;
    if(!is_array($body)||($body['action']??null)!=='list'
        ||($after!==null&&(!is_string($after)
            ||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$after)!==1))) {
        throw SifException::validation('Invalid UC116 queue cursor.');
    }
    // SIF has just verified the signed staff actor against current intra_dev
    // usuaris/apartats READ. WEB pending documentary cases no longer need a
    // second manual per-case grant. Verified UC116_DOC cases also use ACL.
    DiscountSectionIntranetAcl::authorize($config, $actor, 'uc116-queue', 'list');
    $sql="SELECT v.UUID_VALIDATION,o.PRODUCT_CODE,o.PRODUCT_EDITION "
        ."FROM discount_validation v JOIN commercial_operation o ON o.UUID_OPERATION=v.UUID_OPERATION "
        ."WHERE v.STATUS='PENDING' AND (("
        ."o.SOURCE_CHANNEL='WEB' AND o.SOURCE_TYPE='INSCRIPCIO' "
        ."AND v.DISCOUNT_TYPE IN ('5','6','7','8') "
        ."AND JSON_UNQUOTE(JSON_EXTRACT(v.RULE_SNAPSHOT_JSON,'$.kind'))='SENSITIVE_DOCUMENTARY_PENDING' "
        ."AND JSON_UNQUOTE(JSON_EXTRACT(o.PRICE_SNAPSHOT_JSON,'$.schema')) "
        ."IN ('UC020B_WEB_PENDING_V1','UC020B_LEGACY_PENDING_V1')) "
        ."OR (o.SOURCE_CHANNEL='WEB' AND o.SOURCE_TYPE='UC116_DOC' "
        ."AND o.OPERATION_TYPE='DOCUMENTARY_VALIDATION' AND o.CLASSIFICATION='NON_BILLABLE' "
        ."AND v.DISCOUNT_TYPE IN ('5','6','7','8') "
        ."AND JSON_UNQUOTE(JSON_EXTRACT(o.PRICE_SNAPSHOT_JSON,'$.document_only'))='true' "
        ."AND JSON_UNQUOTE(JSON_EXTRACT(v.RULE_SNAPSHOT_JSON,'$.document_only'))='true')) ";
    $params=[];
    if($after!==null){$sql.='AND v.UUID_VALIDATION>? ';$params[]=$after;}
    $sql.='ORDER BY v.UUID_VALIDATION LIMIT 31';
    $stmt=$db->prepare($sql);$stmt->execute($params);
    $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
    if(!is_array($rows))throw SifException::unavailable('UC116 queue unavailable.');
    $more=count($rows)>30;
    $entries=array_slice($rows,0,30);
    JsonResponse::send(['ok'=>true,'result'=>[
        'entries'=>array_map(static fn(array $x):array=>[
            'uuid_validation'=>(string)$x['UUID_VALIDATION'],
            'course_code'=>(string)$x['PRODUCT_CODE'],
            'edition'=>(string)$x['PRODUCT_EDITION'],
        ],$entries),
        'has_more'=>$more,
        'next_after'=>$entries===[]?null:(string)$entries[count($entries)-1]['UUID_VALIDATION'],
    ]]);
} catch(Throwable $error){
    $status=(int)$error->getCode();
    JsonResponse::send(['ok'=>false,'error'=>'UC116_QUEUE_UNAVAILABLE'],
        in_array($status,[401,403,405,409,422,503],true)?$status:503);
}
