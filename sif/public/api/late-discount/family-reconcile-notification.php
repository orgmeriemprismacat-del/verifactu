<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LateDiscountFamilyNotificationReconciliationService;
use Prisma\Sif\Service\LateDiscountPayerRuntime;

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){
    header('Allow: POST');JsonResponse::send(['ok'=>false,'status'=>'UNAVAILABLE'],405);return;
}
try{
    require dirname(__DIR__,3).'/config/load-runtime-secrets.php';
    if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        ||getenv('SIF_UC090_FAMILY_NOTIFICATION_RECONCILIATION_DEV_ENABLED')!=='1'){
        throw SifException::unavailable('UC090 family recovery disabled.');
    }
    $raw=file_get_contents('php://input',false,null,0,4097);
    if(!is_string($raw)||strlen($raw)>4096)throw SifException::validation('Invalid recovery bytes.');
    $cfg=require dirname(__DIR__,3).'/config/sif.php';
    $db=ConnectionFactory::make($cfg);
    if(!in_array(($cfg['env']??null), ['development', 'preproduction'], true)
        ||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
        ||$db->query('SELECT DATABASE()')->fetchColumn()!==(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')){
        throw SifException::unavailable('UC090 family recovery requires SIF DEV.');
    }
    $staff=$cfg['internal_api']??[];
    $portal=(string)(getenv('SIF_UC090_PORTAL_HMAC_SECRET')?:'');
    if($portal!=='' && hash_equals($portal,(string)($staff['secret']??'')))
        throw SifException::unavailable('UC090 staff and campus secrets must differ.');
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($staff['key_id']??''),(string)($staff['secret']??''),300))
        ->authenticate($_SERVER,$raw,'POST',
            '/api/late-discount/family-reconcile-notification.php');
    $p=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
    if(!is_array($p)||array_is_list($p))throw SifException::validation('UC090 recovery command invalid.');
    $roles=array_values(array_unique(array_filter(array_map('trim',explode(',',
        (string)(getenv('SIF_UC090_FAMILY_NOTIFICATION_RECONCILIATION_ROLES')?:''))))));
    $result=(new LateDiscountFamilyNotificationReconciliationService(
        $db,LateDiscountPayerRuntime::storage(),$roles))->run($actor,$p);
    JsonResponse::send(['ok'=>true,'result'=>$result]);
}catch(SifException $e){
    $code=(int)$e->getCode();
    JsonResponse::send(['ok'=>false,'status'=>'UC090_FAMILY_RECOVERY_UNAVAILABLE'],
        in_array($code,[401,403,409,422,503],true)?$code:503);
}catch(InvalidArgumentException|JsonException){
    JsonResponse::send(['ok'=>false,'status'=>'UC090_FAMILY_RECOVERY_INVALID'],422);
}catch(DomainException){
    JsonResponse::send(['ok'=>false,'status'=>'UC090_FAMILY_RECOVERY_REVIEW_REQUIRED'],409);
}catch(Throwable){
    JsonResponse::send(['ok'=>false,'status'=>'UC090_FAMILY_RECOVERY_ACK_UNKNOWN'],503);
}
