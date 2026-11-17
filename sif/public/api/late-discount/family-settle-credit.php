<?php

declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LateDiscountFamilyCreditSettlementService;
use Prisma\Sif\Service\LateDiscountPayerRuntime;

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){
    header('Allow: POST');
    JsonResponse::send(['ok'=>false,'status'=>'UNAVAILABLE'],405);return;
}
try{
    require dirname(__DIR__,3).'/config/load-runtime-secrets.php';
    if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        ||getenv('SIF_UC090_FAMILY_CREDIT_SETTLEMENT_DEV_ENABLED')!=='1'){
        throw SifException::unavailable('UC090 family credit disabled.');
    }
    $raw=file_get_contents('php://input',false,null,0,4097);
    if(!is_string($raw)||strlen($raw)>4096)
        throw SifException::validation('UC090 family credit request too large.');
    $config=require dirname(__DIR__,3).'/config/sif.php';
    if(!in_array(($config['env']??null), ['development', 'preproduction'], true))throw SifException::unavailable('DEV only.');
    $db=ConnectionFactory::make($config);
    if($db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
        ||$db->query('SELECT DATABASE()')->fetchColumn()!==(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')){
        throw SifException::unavailable('UC090 family credit requires isolated SIF DEV.');
    }
    $staff=$config['internal_api']??[];
    if((string)(getenv('SIF_UC090_PORTAL_HMAC_SECRET')?:'')!==''
        &&hash_equals((string)$staff['secret'],
            (string)(getenv('SIF_UC090_PORTAL_HMAC_SECRET')?:''))){
        throw SifException::unavailable('UC090 staff and payer keys must be different.');
    }
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($staff['key_id']??''),(string)($staff['secret']??''),300))
        ->authenticate($_SERVER,$raw,'POST','/api/late-discount/family-settle-credit.php');
    $input=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
    if(!is_array($input)||array_is_list($input))throw SifException::validation('Invalid command.');
    $roles=array_values(array_unique(array_filter(array_map('trim',explode(',',
        (string)(getenv('SIF_UC090_FAMILY_CREDIT_SETTLEMENT_ROLES')?:''))))));
    $result=(new LateDiscountFamilyCreditSettlementService(
        $db,LateDiscountPayerRuntime::storage(),$roles))->run($actor,$input);
    JsonResponse::send(['ok'=>true,'result'=>$result]);
}catch(SifException $e){
    $code=(int)$e->getCode();
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_CREDIT_UNAVAILABLE'],
        in_array($code,[401,403,409,422,503],true)?$code:503);
}catch(InvalidArgumentException|JsonException){
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_CREDIT_INVALID'],422);
}catch(DomainException){
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_CREDIT_REVIEW_REQUIRED'],409);
}catch(Throwable){
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_CREDIT_ACK_UNKNOWN_USE_ORIGINAL_CASE'],503);
}
