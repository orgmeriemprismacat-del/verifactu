<?php
declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\CommercialOperationPartyRepository;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\SensitiveDiscountPendingCommercialStager;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");

if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){
    header('Allow: POST');
    JsonResponse::send(['ok'=>false,'error'=>'METHOD_NOT_ALLOWED'],405);
    return;
}
$uc020bStagePhase = 'RUNTIME';
try{
    // Private PAY runtime values must be loaded before evaluating DEV gates.
    // config/sif.php loads the SIF runtime INI; no database is opened here.
    $config=require dirname(__DIR__,3).'/config/sif.php';
    $uc020bStagePhase = 'DEV_GATE';
    if(getenv('SIF_ENV')!=='development'
        ||getenv('SIF_UC020B_WEB_STAGE_DEV_ENABLED')!=='1'){
        throw SifException::unavailable('UC020b stage disabled.');
    }
    $uc020bStagePhase = 'REQUEST_BODY';
    $body=file_get_contents('php://input',false,null,0,2049);
    if(!is_string($body)||strlen($body)>2048)throw SifException::validation('UC020b stage request too large.');
    $uc020bStagePhase = 'STAGE_POLICY';
    $policy=require dirname(__DIR__,3).'/config/uc020b-stage.php';
    $uc020bStagePhase = 'SIF_DATABASE';
    $sif=ConnectionFactory::make($config);
    $auth=$config['internal_api']??[];
    $uc020bStagePhase = 'HMAC_AUTH';
    $who=(new InternalApiAuthenticator(
        $sif,new InternalApiRequestRepository(),
        (string)($auth['key_id']??''),(string)($auth['secret']??''),
        (int)($auth['max_clock_skew_seconds']??300)
    ))->authenticate($_SERVER,$body,'POST','/api/discount-sensitive/stage-pending.php');
    $uc020bStagePhase = 'REQUEST_VALIDATION';
    try{$request=json_decode($body,true,8,JSON_THROW_ON_ERROR);}
    catch(JsonException $e){throw SifException::validation('UC020b signed request invalid.');}
    if(!is_array($request)||array_is_list($request))throw SifException::validation('UC020b signed object required.');
    $keys=array_keys($request);sort($keys);
    if($keys!==['action','id_insc','request_hash']||($request['action']??null)!=='stage'
        ||!is_int($request['id_insc'])||$request['id_insc']<1||$request['id_insc']>2147483647
        ||!is_string($request['request_hash'])
        ||preg_match('/^[a-f0-9]{64}$/D',$request['request_hash'])!==1){
        throw SifException::validation('UC020b staging payload not allowlisted.');
    }
    // Signed request authenticated BEFORE using WEB readonly credentials.
    $uc020bStagePhase = 'WEB_READER';
    $web=ConnectionFactory::makeLegacy($config);
    $uc020bStagePhase = 'COMMERCIAL_STAGE';
    $result=(new SensitiveDiscountPendingCommercialStager(
        $policy,new UuidGenerator(),new CommercialOperationRepository(),
        new CommercialOperationPartyRepository()
    ))->stage($sif,$web,(string)$who['actor_id'],(array)$who['roles'],
        $request['id_insc'],$request['request_hash']);
    $uc020bStagePhase = 'RESULT_VALIDATION';
    if(!is_string($result['uuid_operation']??null)
        ||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$result['uuid_operation'])!==1
        ||($result['status']??null)!=='PENDING_VALIDATION'
        ||($result['id_insc']??null)!==$request['id_insc']
        ||($result['subject_party_key']??null)!=='INSCRIPCIO:'.$request['id_insc']
        ||!is_bool($result['idempotency_reused']??null)
        ||($result['payment_enabled']??null)!==false
        ||($result['fiscal_authorized']??null)!==false
        ||($result['sif_case_created']??null)!==false){
        throw SifException::conflict('UC020b staging result cannot be confirmed.');
    }
    JsonResponse::send(['ok'=>true,'result'=>$result],200);
}catch(Throwable $e){
    $status=(int)$e->getCode();
    $status=in_array($status,[401,403,409,422,503],true)?$status:503;
    // DEV-only private log with fixed phase/category. Never write credentials,
    // signed headers, raw error messages, IDs, request data or SQL details.
    if (getenv('SIF_ENV') === 'development') {
        $kind = $e instanceof \\PDOException ? 'DATABASE'
            : ($e instanceof SifException ? 'SIF_REJECTION'
            : ($e instanceof \\Error ? 'PHP_RUNTIME' : 'CONFIG_OR_RUNTIME'));
        error_log('UC020B_SIF_STAGE_FAILURE phase='.$uc020bStagePhase
            .' kind='.$kind.' http='.$status);
    }
    JsonResponse::send(['ok'=>false,'error'=>'UC020B_STAGE_REJECTED'],$status);
}
