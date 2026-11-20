<?php

declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LateDiscountFamilyPayerReviewApplication;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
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
        ||getenv('SIF_UC090_FAMILY_PAYER_REVIEW_DEV_ENABLED')!=='1'){
        throw SifException::unavailable('UC090 family payer review disabled.');
    }
    $raw=file_get_contents('php://input',false,null,0,2049);
    if(!is_string($raw)||strlen($raw)>2048)throw SifException::validation('UC090 family payer input too large.');
    $config=require dirname(__DIR__,3).'/config/sif.php';
    if(!in_array(($config['env']??null), ['development', 'preproduction'], true))throw SifException::unavailable('UC090 family payer requires DEV.');
    $db=ConnectionFactory::make($config);
    if($db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
        ||$db->query('SELECT DATABASE()')->fetchColumn()!==(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')){
        throw SifException::unavailable('UC090 family payer requires isolated SIF DEV.');
    }
    $internal=$config['internal_api']??[];
    $portal=(string)(getenv('SIF_UC090_PORTAL_HMAC_SECRET')?:'');
    if($portal!==''&&$portal===(string)($internal['secret']??'')){
        throw SifException::unavailable('UC090 independent staff/portal HMAC secrets required.');
    }
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($internal['key_id']??''),(string)($internal['secret']??''),300))
        ->authenticate($_SERVER,$raw,'POST','/api/late-discount/family-payer-review.php');
    $p=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if(!is_array($p)||array_is_list($p))throw SifException::validation('UC090 family payer scope invalid.');
    $roles=array_values(array_unique(array_filter(array_map('trim',
        explode(',',(string)(getenv('SIF_UC090_FAMILY_PAYER_REVIEW_ROLES')?:''))))));
    if($roles===[])throw SifException::unavailable('UC090 family payer role policy missing.');
    $result=(new LateDiscountFamilyPayerReviewApplication($db,$roles))->preview($actor,$p);
    JsonResponse::send(['ok'=>true,'result'=>$result]);
}catch(SifException $e){
    $c=(int)$e->getCode();JsonResponse::send(['ok'=>false,'status'=>'FAMILY_PAYER_REVIEW_UNAVAILABLE'],
        in_array($c,[401,403,409,422,503],true)?$c:503);
}catch(\InvalidArgumentException|\JsonException){
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_PAYER_INPUT_INVALID'],422);
}catch(\DomainException){
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_PAYER_ALLOCATION_REVIEW_REQUIRED'],409);
}catch(\Throwable){
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_PAYER_RECONCILIATION_UNCERTAIN'],503);
}
