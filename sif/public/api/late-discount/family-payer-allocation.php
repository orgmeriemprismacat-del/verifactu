<?php

declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LateDiscountFamilyPayerAllocationApplication;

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
        ||getenv('SIF_UC090_FAMILY_SCOPE_DEV_ENABLED')!=='1'
        ||getenv('SIF_UC090_FAMILY_FISCAL_DEV_ENABLED')!=='1'
        ||getenv('SIF_UC090_FAMILY_PAYER_REVIEW_DEV_ENABLED')!=='1'
        ||getenv('SIF_UC090_FAMILY_OWNER_ALLOCATION_DEV_ENABLED')!=='1'){
        throw SifException::unavailable('UC090 family owner allocation disabled.');
    }
    $raw=file_get_contents('php://input',false,null,0,3000001);
    if(!is_string($raw)||strlen($raw)>3000000)throw SifException::validation('UC090 owner split request too large.');
    $config=require dirname(__DIR__,3).'/config/sif.php';
    if(!in_array(($config['env']??null), ['development', 'preproduction'], true))throw SifException::unavailable('UC090 owner split requires DEV.');
    $db=ConnectionFactory::make($config);
    if($db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
        ||$db->query('SELECT DATABASE()')->fetchColumn()!==(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev'))throw SifException::unavailable('UC090 owner split requires strict DEV database.');
    $internal=$config['internal_api']??[];
    $portal=(string)(getenv('SIF_UC090_PORTAL_HMAC_SECRET')?:'');
    if($portal!=='' && $portal===(string)($internal['secret']??'')){
        throw SifException::unavailable('UC090 staff and campus secrets must be independent.');
    }
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($internal['key_id']??''),(string)($internal['secret']??''),300))
        ->authenticate($_SERVER,$raw,'POST','/api/late-discount/family-payer-allocation.php');
    $p=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
    if(!is_array($p)||array_is_list($p))throw SifException::validation('UC090 owner split expects an object.');
    if(($p['action']??null)!=='mandate-open' && strlen($raw)>65536){
        throw SifException::validation('UC090 regular owner review command too large.');
    }
    $roles=array_values(array_unique(array_filter(array_map('trim',
        explode(',',(string)(getenv('SIF_UC090_FAMILY_OWNER_ALLOCATION_ROLES')?:''))))));
    if($roles===[])throw SifException::unavailable('UC090 original-payer review role policy missing.');
    $result=(new LateDiscountFamilyPayerAllocationApplication($db,$roles))->run($actor,$p);
    JsonResponse::send(['ok'=>true,'result'=>$result]);
}catch(SifException $e){
    $code=(int)$e->getCode();
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_PAYER_ALLOCATION_UNAVAILABLE'],
        in_array($code,[401,403,409,422,503],true)?$code:503);
}catch(\InvalidArgumentException|\JsonException){
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_PAYER_ALLOCATION_INVALID'],422);
}catch(\DomainException){
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_PAYER_ALLOCATION_REVIEW_REQUIRED'],409);
}catch(\Throwable){
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_PAYER_ALLOCATION_ACK_UNKNOWN_CHECK_ORIGINAL_REQUEST'],503);
}
