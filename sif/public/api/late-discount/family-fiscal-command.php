<?php

declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LateDiscountFamilyFiscalCommandApplication;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if(($_SERVER['REQUEST_METHOD']??'')!=='POST') {
    header('Allow: POST');JsonResponse::send(['ok'=>false,'status'=>'UNAVAILABLE'],405);return;
}
try {
    require dirname(__DIR__,3).'/config/load-runtime-secrets.php';
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || getenv('SIF_UC090_FAMILY_SCOPE_DEV_ENABLED')!=='1'
        || getenv('SIF_UC090_FAMILY_FISCAL_DEV_ENABLED')!=='1'
        || getenv('SIF_UC090_FAMILY_FISCAL_EXECUTE_DEV_ENABLED')!=='1') {
        throw SifException::unavailable('UC090 family fiscal UC005 commands disabled.');
    }
    $raw=file_get_contents('php://input',false,null,0,65537);
    if(!is_string($raw)||strlen($raw)>65536){
        throw SifException::validation('UC090 family fiscal request too large.');
    }
    $config=require dirname(__DIR__,3).'/config/sif.php';
    if(!in_array(($config['env']??null), ['development', 'preproduction'], true)) {
        throw SifException::unavailable('UC090 family fiscal commands require DEV.');
    }
    $db=ConnectionFactory::make($config);
    if($db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
        || $db->query('SELECT DATABASE()')->fetchColumn()!==(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')) {
        throw SifException::unavailable('UC090 family fiscal command requires isolated SIF DEV.');
    }
    $internal=$config['internal_api']??[];
    $portal=(string)(getenv('SIF_UC090_PORTAL_HMAC_SECRET')?:'');
    if($portal!=='' && $portal===(string)($internal['secret']??'')) {
        throw SifException::unavailable('UC090 fiscal staff and portal HMAC secrets must be independent.');
    }
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($internal['key_id']??''),(string)($internal['secret']??''),300))
        ->authenticate($_SERVER,$raw,'POST','/api/late-discount/family-fiscal-command.php');
    $payload=json_decode($raw,true,24,JSON_THROW_ON_ERROR);
    if(!is_array($payload)||array_is_list($payload)) {
        throw SifException::validation('UC090 family fiscal command must be an object.');
    }
    $roles=array_values(array_unique(array_filter(array_map('trim',
        explode(',',(string)(getenv('SIF_UC090_FAMILY_FISCAL_EXECUTE_ROLES')?:''))))));
    if($roles===[])throw SifException::unavailable('UC090 family UC005 roles not configured.');
    $result=(new LateDiscountFamilyFiscalCommandApplication($db,$config,$roles))
        ->run($actor,$payload);
    JsonResponse::send(['ok'=>true,'result'=>$result]);
} catch(SifException $e){
    $code=(int)$e->getCode();
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_FISCAL_COMMAND_UNAVAILABLE'],
        in_array($code,[401,403,409,422,503],true)?$code:503);
} catch(\InvalidArgumentException|\JsonException){
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_FISCAL_COMMAND_INVALID'],422);
} catch(\DomainException){
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_FISCAL_COMMAND_REVIEW_REQUIRED'],409);
} catch(\Throwable){
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_FISCAL_COMMAND_ACK_UNKNOWN_CHECK_STATUS'],503);
}
