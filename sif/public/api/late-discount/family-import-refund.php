<?php

declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LateDiscountExternalRefundAttestation;
use Prisma\Sif\Service\LateDiscountFamilyRefundAttestationImporter;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){
    header('Allow: POST');
    JsonResponse::send(['ok'=>false,'status'=>'UNAVAILABLE'],405);
    return;
}
try{
    require dirname(__DIR__,3).'/config/load-runtime-secrets.php';
    if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        ||getenv('SIF_UC090_FAMILY_REFUND_COLLECTOR_DEV_ENABLED')!=='1'){
        throw SifException::unavailable('UC090 independently signed bank collector disabled.');
    }
    $raw=file_get_contents('php://input',false,null,0,8193);
    if(!is_string($raw)||$raw===''||strlen($raw)>8192){
        throw SifException::validation('UC090 signed bank envelope too large.');
    }
    $cfg=require dirname(__DIR__,3).'/config/sif.php';
    if(!in_array(($cfg['env']??null), ['development', 'preproduction'], true)){
        throw SifException::unavailable('UC090 bank collector is DEV-only.');
    }
    $key=(string)(getenv('SIF_UC090_BANK_COLLECTOR_HMAC_KEY_ID')?:'');
    $secret=(string)(getenv('SIF_UC090_BANK_COLLECTOR_HMAC_SECRET')?:'');
    $expectedActor=(string)(getenv('SIF_UC090_BANK_COLLECTOR_ACTOR')?:'');
    $staff=$cfg['internal_api']??[];
    $campus=(string)(getenv('SIF_UC090_PORTAL_HMAC_SECRET')?:'');
    if(preg_match('/^[A-Za-z0-9._:-]{1,64}$/D',$key)!==1
        ||strlen($secret)<32
        ||preg_match('/^BANK:[A-Za-z0-9._:-]{3,80}$/D',$expectedActor)!==1
        ||hash_equals($secret,(string)($staff['secret']??''))
        ||($campus!==''&&hash_equals($secret,$campus))
        ||hash_equals($key,(string)($staff['key_id']??''))){
        throw SifException::unavailable('UC090 requires isolated independently authorized collector HMAC.');
    }
    $db=ConnectionFactory::make($cfg);
    if($db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
        ||$db->query('SELECT DATABASE()')->fetchColumn()!==(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')){
        throw SifException::unavailable('UC090 signed bank collector requires isolated SIF DEV.');
    }
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        $key,$secret,300))->authenticate($_SERVER,$raw,'POST',
            '/api/late-discount/family-import-refund.php');
    if(($actor['actor_id']??null)!==$expectedActor
        ||($actor['roles']??null)!==['EXTERNAL_BANK_COLLECTOR']){
        throw SifException::forbidden('UC090 verified bank collector HMAC principal mismatch.');
    }
    $envelope=json_decode($raw,true,24,JSON_THROW_ON_ERROR);
    if(!is_array($envelope)||array_keys($envelope)!==['evidence','external_signature']
        ||!is_array($envelope['evidence'])||!is_string($envelope['external_signature'])){
        throw SifException::validation('UC090 external bank signature envelope invalid.');
    }
    $result=(new LateDiscountFamilyRefundAttestationImporter())->importFromVerifiedCollector(
        $db,$envelope['evidence'],$envelope['external_signature'],
        LateDiscountExternalRefundAttestation::configuration(),$expectedActor);
    JsonResponse::send(['ok'=>true,'result'=>[
        'case_id'=>$result['case_id'],
        'evidence_id'=>$result['evidence_id'],
        'status'=>$result['status'],
        'reused'=>$result['reused'],
        'payment_registered'=>false,
        'bank_instruction_sent'=>false
    ]]);
}catch(SifException $e){
    $code=(int)$e->getCode();
    JsonResponse::send(['ok'=>false,'status'=>'UC090_BANK_COLLECTOR_UNAVAILABLE'],
        in_array($code,[401,403,409,422,503],true)?$code:503);
}catch(InvalidArgumentException|JsonException){
    JsonResponse::send(['ok'=>false,'status'=>'UC090_BANK_ENVELOPE_INVALID'],422);
}catch(DomainException){
    JsonResponse::send(['ok'=>false,'status'=>'UC090_BANK_EVIDENCE_REVIEW_REQUIRED'],409);
}catch(Throwable){
    JsonResponse::send(['ok'=>false,'status'=>'UC090_BANK_IMPORT_ACK_UNKNOWN_SAME_REQUEST'],503);
}
