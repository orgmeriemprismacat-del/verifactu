<?php

declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LateDiscountFamilyAttestedRefundSettlementService;
use Prisma\Sif\Service\LateDiscountExternalRefundAttestation;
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
        ||getenv('SIF_UC090_FAMILY_REFUND_SETTLEMENT_DEV_ENABLED')!=='1'){
        throw SifException::unavailable('UC090 family refund settlement disabled.');
    }
    $raw=file_get_contents('php://input',false,null,0,2049);
    if(!is_string($raw)||strlen($raw)>2048)
        throw SifException::validation('UC090 family refund command too large.');
    $config=require dirname(__DIR__,3).'/config/sif.php';
    if(!in_array(($config['env']??null), ['development', 'preproduction'], true))throw SifException::unavailable('DEV only.');
    $db=ConnectionFactory::make($config);
    if($db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
        ||$db->query('SELECT DATABASE()')->fetchColumn()!==(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')){
        throw SifException::unavailable('UC090 family REFUND needs isolated SIF DEV.');
    }
    $internal=$config['internal_api']??[];
    $portal=(string)(getenv('SIF_UC090_PORTAL_HMAC_SECRET')?:'');
    if($portal!==''&&hash_equals($portal,(string)($internal['secret']??''))){
        throw SifException::unavailable('UC090 bank settlement staff and payer keys must differ.');
    }
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($internal['key_id']??''),(string)($internal['secret']??''),300))
        ->authenticate($_SERVER,$raw,'POST','/api/late-discount/family-settle-refund.php');
    $p=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
    if(!is_array($p)||array_is_list($p))throw SifException::validation('Invalid refund command.');
    $roles=array_values(array_unique(array_filter(array_map('trim',
        explode(',',(string)(getenv('SIF_UC090_FAMILY_REFUND_SETTLEMENT_ROLES')?:''))))));
    $result=(new LateDiscountFamilyAttestedRefundSettlementService(
        $db,LateDiscountPayerRuntime::storage(),$roles,
        LateDiscountExternalRefundAttestation::configuration()))->run($actor,$p);
    JsonResponse::send(['ok'=>true,'result'=>$result]);
}catch(SifException $e){
    $code=(int)$e->getCode();
    JsonResponse::send(['ok'=>false,'status'=>'UC090_FAMILY_REFUND_UNAVAILABLE'],
        in_array($code,[401,403,409,422,503],true)?$code:503);
}catch(InvalidArgumentException|JsonException){
    JsonResponse::send(['ok'=>false,'status'=>'UC090_FAMILY_REFUND_INVALID'],422);
}catch(DomainException){
    JsonResponse::send(['ok'=>false,'status'=>'UC090_FAMILY_REFUND_REVIEW_REQUIRED'],409);
}catch(Throwable){
    JsonResponse::send(['ok'=>false,'status'=>'UC090_FAMILY_REFUND_ACK_UNKNOWN_USE_ORIGINAL_REQUEST'],503);
}
