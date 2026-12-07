<?php

declare(strict_types=1);
require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LateDiscountFamilyNotificationContactService;
use Prisma\Sif\Service\LateDiscountPayerRuntime;

header('Cache-Control: private, no-store, max-age=0');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){
    header('Allow: POST');JsonResponse::send(['ok'=>false,'status'=>'UNAVAILABLE'],405);return;
}
try{
    require dirname(__DIR__,3).'/config/load-runtime-secrets.php';
    if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        ||getenv('SIF_UC090_FAMILY_NOTIFICATION_CONTACT_DEV_ENABLED')!=='1'){
        throw SifException::unavailable('UC090 family SMTP contact disabled.');
    }
    $raw=file_get_contents('php://input',false,null,0,3000001);
    if(!is_string($raw)||strlen($raw)>3000000){
        throw SifException::validation('UC090 private contact evidence too large.');
    }
    $cfg=require dirname(__DIR__,3).'/config/sif.php';
    $db=ConnectionFactory::make($cfg);
    if(!in_array(($cfg['env']??null), ['development', 'preproduction'], true)
        ||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
        ||$db->query('SELECT DATABASE()')->fetchColumn()!==(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')){
        throw SifException::unavailable('UC090 family contact requires SIF DEV.');
    }
    $staff=$cfg['internal_api']??[];
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($staff['key_id']??''),(string)($staff['secret']??''),300))
        ->authenticate($_SERVER,$raw,'POST',
            '/api/late-discount/family-notification-contact.php');
    $command=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
    if(!is_array($command)||array_is_list($command)){
        throw SifException::validation('UC090 contact request invalid.');
    }
    $roles=array_values(array_unique(array_filter(array_map('trim',explode(',',
        (string)(getenv('SIF_UC090_FAMILY_NOTIFICATION_CONTACT_ROLES')?:''))))));
    $root=(string)(getenv('SIF_UC090_FAMILY_CONTACT_STAGING_ROOT')?:'');
    $result=(new LateDiscountFamilyNotificationContactService(
        $db,LateDiscountPayerRuntime::storage(),$roles,$root))
        ->run($actor,$command);
    JsonResponse::send(['ok'=>true,'result'=>$result]);
}catch(SifException $e){
    $code=(int)$e->getCode();
    JsonResponse::send(['ok'=>false,'status'=>'UC090_CONTACT_UNAVAILABLE'],
        in_array($code,[401,403,409,422,503],true)?$code:503);
}catch(InvalidArgumentException|JsonException){
    JsonResponse::send(['ok'=>false,'status'=>'UC090_CONTACT_INVALID'],422);
}catch(DomainException){
    JsonResponse::send(['ok'=>false,'status'=>'UC090_CONTACT_REVIEW_REQUIRED'],409);
}catch(Throwable){
    JsonResponse::send(['ok'=>false,'status'=>'UC090_CONTACT_ACK_UNKNOWN'],503);
}
