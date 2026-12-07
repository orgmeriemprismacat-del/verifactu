<?php
declare(strict_types=1);
require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\DiscountEvidenceGrantAdminService;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\Uc020bUploadGrantRevoker;
use Prisma\Sif\Service\SensitiveDiscountProjectionCaseAuthority;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok'=>false,'error'=>'METHOD_NOT_ALLOWED'],405);
    return;
}
try {
    // Load the private SIF runtime before reading DEV-only activation flags.
    // config/sif.php later uses require_once, so secrets are not reloaded.
    require_once dirname(__DIR__, 3) . '/config/load-runtime-secrets.php';
    // Owner-only administrative API; never grants without a specific POST.
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || getenv('SIF_UC020B_GRANT_ADMIN_WEB_DEV_ENABLED') !== '1'
        || getenv('SIF_UC116_GRANT_ADMIN_ENABLED') !== '1') {
        throw SifException::unavailable('UC020b owner grant administration disabled.');
    }
    $admin=(string)(getenv('SIF_UC116_GRANT_ADMIN_ACTOR') ?: '');
    $adminRole=(string)(getenv('SIF_UC020B_GRANT_ADMIN_ROLE') ?: '');
    if (preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$admin)!==1
        || preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,63}$/D',$adminRole)!==1) {
        throw SifException::unavailable('UC020b grant administrator not configured.');
    }
    $raw=file_get_contents('php://input',false,null,0,4097);
    if(!is_string($raw)||$raw===''||strlen($raw)>4096){
        throw SifException::validation('UC020b owner grant request too large.');
    }
    $config=require dirname(__DIR__,3).'/config/sif.php';
    $db=ConnectionFactory::make($config);
    if($db->query('SELECT DATABASE()')->fetchColumn()!==(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')){
        throw SifException::unavailable('UC020b owner grants require sif_dev.');
    }
    // Administration has a *different* HMAC key from WEB checkout/staging.
    // A WEB app holding the ordinary SIF key must never impersonate an owner.
    $adminKey=(string)(getenv('SIF_UC020B_GRANT_ADMIN_KEY_ID')?:'');
    $adminSecret=(string)(getenv('SIF_UC020B_GRANT_ADMIN_SECRET')?:'');
    $auth=$config['internal_api']??[];
    if(preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$adminKey)!==1
        || strlen($adminSecret)<32
        || hash_equals((string)($auth['secret']??''),$adminSecret)) {
        throw SifException::unavailable('UC020b dedicated owner signing key unavailable.');
    }
    $who=(new InternalApiAuthenticator(
        $db,new InternalApiRequestRepository(),
        $adminKey,$adminSecret,(int)($auth['max_clock_skew_seconds']??300)
    ))->authenticate($_SERVER,$raw,'POST','/api/discount-evidence/grants.php');
    if(!hash_equals($admin,(string)($who['actor_id']??''))
        || !in_array($adminRole,(array)($who['roles']??[]),true)){
        throw SifException::forbidden('UC020b owner grant administrator unauthorized.');
    }
    try{$body=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}
    catch(JsonException){throw SifException::validation('UC020b owner grant JSON invalid.');}
    if(!is_array($body)||array_is_list($body)){
        throw SifException::validation('UC020b owner grant object required.');
    }
    $keys=array_keys($body);sort($keys);

    if(($body['action']??null)==='grant-current-case'){
        if($keys!==['action','id_insc','uuid_validation']||!is_int($body['id_insc'])||$body['id_insc']<1||$body['id_insc']>2147483647
            ||!is_string($body['uuid_validation'])||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$body['uuid_validation']))
            throw SifException::validation('UC020b current-case owner scope invalid.');
        // The dedicated owner identity/key above remains mandatory. The
        // existing live apartats permission is checked independently as well.
        $intranetDiscountAuthorization=\Prisma\Sif\Service\DiscountSectionIntranetAcl::authorize($config,$who,'uc116','grant-current-case');
        $policy=require dirname(__DIR__,3).'/config/discount-evidence.php';
        $projection=require dirname(__DIR__,3).'/config/uc020b-projection.php';
        new SensitiveDiscountProjectionCaseAuthority($projection['roles_by_action'],$projection['grant_codes_by_action']);
        $s=$db->prepare("SELECT v.UUID_VALIDATION,v.STATUS FROM commercial_operation o JOIN discount_validation v ON v.UUID_OPERATION=o.UUID_OPERATION
            WHERE o.SOURCE_CHANNEL='WEB' AND o.SOURCE_TYPE='INSCRIPCIO' AND o.SOURCE_ID=?
            AND v.DISCOUNT_TYPE IN ('5','6','7','8') AND v.STATUS IN ('PENDING','APPROVED','REJECTED')
            AND JSON_UNQUOTE(JSON_EXTRACT(o.PRICE_SNAPSHOT_JSON,'$.schema')) IN ('UC020B_WEB_PENDING_V1','UC020B_LEGACY_PENDING_V1')
            AND JSON_UNQUOTE(JSON_EXTRACT(v.RULE_SNAPSHOT_JSON,'$.kind'))='SENSITIVE_DOCUMENTARY_PENDING' LIMIT 2");
        if($s===false||$s->execute([(string)$body['id_insc']])!==true)throw SifException::unavailable('UC020b owner case lookup unavailable.');
        $rows=$s->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1||$rows[0]['UUID_VALIDATION']!==$body['uuid_validation'])throw SifException::conflict('UC020b owner enrollment/case binding changed.');
        $actions=[];
        if($rows[0]['STATUS']==='PENDING'){
            $actions[]='DECIDE_DISCOUNT';
            $s=$db->prepare("SELECT UUID_EVIDENCE FROM discount_evidence WHERE UUID_VALIDATION=? AND STORAGE_STATUS='READY' AND DELETED_AT IS NULL LIMIT 2");
            if($s===false||$s->execute([$body['uuid_validation']])!==true)throw SifException::unavailable('UC020b owner evidence lookup unavailable.');
            $proofs=$s->fetchAll(PDO::FETCH_ASSOC);
            if(count($proofs)>1)throw SifException::conflict('UC020b owner evidence versions require reconciliation.');
            if(count($proofs)===1)$actions[]='READ_EVIDENCE';
        }
        foreach(['inspect','bind-approved-amount','prepare','complete','reconcile','reconcile-notification'] as $action){
            $code=$projection['grant_codes_by_action'][$action]??null;
            if(!is_string($code)||!isset($projection['roles_by_action'][$action]))throw SifException::unavailable('UC020b owner projection mapping incomplete.');
            $policy['roles_by_action'][$code]=$projection['roles_by_action'][$action];$actions[]=$code;
        }
        $writer=new DiscountEvidenceGrantAdminService();
        foreach($actions as $code){
            $matching=array_values(array_intersect((array)($who['roles']??[]),(array)($policy['roles_by_action'][$code]??[])));
            if($matching===[])throw SifException::forbidden('UC020b owner does not hold an approved operational role.');
            $result=$writer->change($db,$policy['roles_by_action'],$admin,$body['uuid_validation'],$who['actor_id'],$matching[0],$code,96,true,false);
            if(($result['allowed']??null)!==true)throw SifException::conflict('UC020b case access was not fully prepared.');
        }
        JsonResponse::send(['ok'=>true,'result'=>['id_insc'=>$body['id_insc'],'uuid_validation'=>$body['uuid_validation'],'access_prepared'=>true]]);
        return;
    }
    if(($body['action']??null)==='list') {
        if($keys!==['action']) {
            throw SifException::validation('UC020b owner pending list shape invalid.');
        }
        // Owner-only bounded list, with no DNI, category, names or proof bytes.
        $q=$db->prepare(
            "SELECT o.SOURCE_ID AS ID_INSC,v.UUID_VALIDATION
             FROM commercial_operation o
             JOIN discount_validation v ON v.UUID_OPERATION=o.UUID_OPERATION
             JOIN discount_evidence e ON e.UUID_VALIDATION=v.UUID_VALIDATION
             WHERE o.SOURCE_CHANNEL='WEB' AND o.SOURCE_TYPE='INSCRIPCIO'
               AND v.STATUS='PENDING' AND e.STORAGE_STATUS='READY'
               AND e.DELETED_AT IS NULL
               AND JSON_UNQUOTE(JSON_EXTRACT(o.PRICE_SNAPSHOT_JSON,'$.schema')) IN ('UC020B_WEB_PENDING_V1','UC020B_LEGACY_PENDING_V1')
               AND JSON_UNQUOTE(JSON_EXTRACT(v.RULE_SNAPSHOT_JSON,'$.kind'))='SENSITIVE_DOCUMENTARY_PENDING'
             ORDER BY v.REQUESTED_AT DESC,v.UUID_VALIDATION DESC LIMIT 31"
        );
        $q->execute();
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(!is_array($rows)||count($rows)>31) {
            throw SifException::conflict('UC020b pending list is ambiguous or over limit.');
        }
        $hasMore=count($rows)>30;
        $rows=array_slice($rows,0,30);
        $entries=[];
        $seen=[];
        foreach($rows as $item) {
            $id=(string)($item['ID_INSC']??'');
            $uuid=(string)($item['UUID_VALIDATION']??'');
            if(preg_match('/^[1-9][0-9]{0,9}$/D',$id)!==1
                ||(int)$id>2147483647
                ||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',$uuid)!==1
                ||isset($seen[$uuid])) {
                throw SifException::conflict('UC020b pending list contains uncertain case scope.');
            }
            $seen[$uuid]=true;
            $entries[]=['id_insc'=>(int)$id,'uuid_validation'=>$uuid];
        }
        JsonResponse::send(['ok'=>true,'result'=>['entries'=>$entries,'has_more'=>$hasMore]]);
        return;
    }
    if(($body['action']??null)==='lookup') {
        if($keys!==['action','id_insc']
            || !is_int($body['id_insc']) || $body['id_insc']<1
            || $body['id_insc']>2147483647){
            throw SifException::validation('UC020b owner case lookup invalid.');
        }
        $stmt=$db->prepare(
            "SELECT v.UUID_VALIDATION,o.UUID_OPERATION,v.STATUS
             FROM commercial_operation o
             JOIN discount_validation v ON v.UUID_OPERATION=o.UUID_OPERATION
             WHERE o.SOURCE_CHANNEL='WEB' AND o.SOURCE_TYPE='INSCRIPCIO'
               AND o.SOURCE_ID=?
               AND JSON_UNQUOTE(JSON_EXTRACT(o.PRICE_SNAPSHOT_JSON,'$.schema')) IN ('UC020B_WEB_PENDING_V1','UC020B_LEGACY_PENDING_V1')
               AND JSON_UNQUOTE(JSON_EXTRACT(v.RULE_SNAPSHOT_JSON,'$.kind'))='SENSITIVE_DOCUMENTARY_PENDING'
             LIMIT 2"
        );
        $stmt->execute([(string)$body['id_insc']]);
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1){
            throw SifException::conflict('UC020b case not found or ambiguous.');
        }
        $v=(string)$rows[0]['UUID_VALIDATION'];
        $s=$db->prepare(
            "SELECT UUID_EVIDENCE FROM discount_evidence
             WHERE UUID_VALIDATION=? AND STORAGE_STATUS='READY'
             AND DELETED_AT IS NULL LIMIT 2"
        );
        $s->execute([$v]);$evidence=$s->fetchAll(PDO::FETCH_ASSOC);
        if(count($evidence)>1)throw SifException::conflict('UC020b evidence ambiguous.');
        JsonResponse::send(['ok'=>true,'result'=>[
            'uuid_validation'=>$v,
            'uuid_operation'=>(string)$rows[0]['UUID_OPERATION'],
            'status'=>(string)$rows[0]['STATUS'],
            'evidence_ready'=>count($evidence)===1,
        ]]);
        return;
    }
    if(!in_array($body['action']??null,['grant','revoke'],true)
        || $keys!==['action','actor','grant_action','hours','role','uuid_validation']
        || !is_string($body['uuid_validation'])
        || !is_string($body['actor'])
        || !is_string($body['role'])
        || !is_string($body['grant_action'])
        || !is_int($body['hours'])
        || $body['hours']<1 || $body['hours']>720
        || (!in_array($body['grant_action'],['READ_EVIDENCE','DECIDE_DISCOUNT'],true)
            && !($body['action']==='revoke' && $body['grant_action']==='SUBMIT_EVIDENCE')
            && preg_match('/^PROJECTION:(?:inspect|bind-approved-amount|prepare|acknowledge|complete|reconcile|reconcile-notification)$/D',$body['grant_action'])!==1)){
        throw SifException::validation('UC020b owner grant scope invalid.');
    }
    if($body['grant_action']==='SUBMIT_EVIDENCE') {
        // Administrative revocation only: never create or renew a WEB upload grant.
        $policy=require dirname(__DIR__,3).'/config/discount-evidence.php';
        if(!in_array($body['role'],(array)($policy['roles_by_action']['SUBMIT_EVIDENCE']??[]),true)){
            throw SifException::forbidden('UC020b upload role not approved.');
        }
        $result=(new Uc020bUploadGrantRevoker())->revoke(
            $db,$body['uuid_validation'],$body['actor']
        );
        JsonResponse::send(['ok'=>true,'result'=>$result]);
        return;
    }
    $policy=require dirname(__DIR__,3).'/config/discount-evidence.php';
    $grantedAction=$body['grant_action'];
    if(str_starts_with($grantedAction,'PROJECTION:')) {
        if(getenv('SIF_UC020B_PROJECTION_DEV_ENABLED')!=='1') {
            throw SifException::unavailable('UC020b projection permissions are disabled.');
        }
        $projectionAction=substr($grantedAction,strlen('PROJECTION:'));
        try {
            $projectionRoles=json_decode((string)(getenv('SIF_UC020B_PROJECTION_ROLES_JSON')?:'{}'),true,16,JSON_THROW_ON_ERROR);
            $projectionCodes=json_decode((string)(getenv('SIF_UC020B_PROJECTION_GRANT_CODES_JSON')?:'{}'),true,16,JSON_THROW_ON_ERROR);
        }catch(JsonException){throw SifException::unavailable('UC020b approved projection grant map unavailable.');}
        if(!is_array($projectionRoles)||!is_array($projectionCodes)) {
            throw SifException::unavailable('UC020b approved projection grant map unavailable.');
        }
        // Validate the *entire* already-approved role/code mapping before use.
        new SensitiveDiscountProjectionCaseAuthority($projectionRoles,$projectionCodes);
        $grantedAction=$projectionCodes[$projectionAction]??null;
        if(!is_string($grantedAction) || !isset($projectionRoles[$projectionAction])) {
            throw SifException::forbidden('UC020b projection grant action unapproved.');
        }
        $policy['roles_by_action'][$grantedAction]=$projectionRoles[$projectionAction];
    }
    $result=(new DiscountEvidenceGrantAdminService())->change(
        $db,$policy['roles_by_action'],$admin,
        $body['uuid_validation'],$body['actor'],$body['role'],
        $grantedAction,$body['hours'],true,$body['action']==='revoke'
    );
    JsonResponse::send(['ok'=>true,'result'=>[
        'allowed'=>$result['allowed'],
        'already_granted'=>$result['already_granted'],
        'applied'=>$result['applied'],
        'revoked'=>$result['revoked'],
    ]]);
} catch(Throwable $error) {
    $status=(int)$error->getCode();
    JsonResponse::send(['ok'=>false,'error'=>'UC020B_GRANT_ADMIN_UNAVAILABLE'],
        in_array($status,[401,403,405,409,422,503],true)?$status:503);
}
