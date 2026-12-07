<?php

declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LateDiscountPayerHttpPolicy;
use Prisma\Sif\Service\LateDiscountPayerRuntime;
use Prisma\Sif\Service\LateDiscountFamilyPayerChoiceApplication;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD']??'')!=='POST'){
    header('Allow: POST');
    JsonResponse::send(['ok'=>false,'status'=>'UNAVAILABLE'],405);return;
}
try {
    require dirname(__DIR__,3).'/config/load-runtime-secrets.php';
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || getenv('SIF_UC090_PAYER_DEV_ENABLED')!=='1'
        || getenv('SIF_UC090_FAMILY_PAYER_CONSENT_DEV_ENABLED')!=='1') {
        throw SifException::unavailable('UC090 family payer consent disabled.');
    }
    $raw=file_get_contents('php://input',false,null,0,8193);
    if (!is_string($raw)||strlen($raw)>8192)throw SifException::validation('UC090 family payer request too large.');
    $config=require dirname(__DIR__,3).'/config/sif.php';
    $key=(string)(getenv('SIF_UC090_PORTAL_KEY_ID')?:'');
    $secret=(string)(getenv('SIF_UC090_PORTAL_HMAC_SECRET')?:'');
    $origin=(string)(getenv('SIF_UC090_CAMPUS_ORIGIN')?:'');
    if (!in_array(($config['env']??null), ['development', 'preproduction'], true)
        || preg_match('/^[A-Za-z0-9._:-]{1,64}$/D',$key)!==1
        || strlen($secret)<32
        || preg_match('~^https://[a-z0-9.-]{3,150}$~D',$origin)!==1
        || hash_equals($key,(string)($config['internal_api']['key_id']??''))
        || hash_equals($secret,(string)($config['internal_api']['secret']??''))) {
        throw SifException::unavailable('UC090 family portal requires an independent campus secret.');
    }
    $db=ConnectionFactory::make($config);
    if ($db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
        || $db->query('SELECT DATABASE()')->fetchColumn()!==(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')) {
        throw SifException::unavailable('UC090 family portal requires strict DEV database.');
    }
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        $key,$secret,300))->authenticate($_SERVER,$raw,'POST',
            '/api/late-discount/family-payer.php');
    $input=LateDiscountPayerHttpPolicy::parse($raw);
    if (($actor['roles']??null)!==['EXTERNAL_CAMPUS']
        || ($actor['actor_id']??null)!=='MOODLE:'.$input['identity']['provider_subject_id']
        || $input['identity']['origin']!==$origin
        || !str_starts_with($input['case_id'],'UC090.FAMILY.')) {
        throw SifException::forbidden('UC090 family payer signed origin or subject differs.');
    }
    $app=new LateDiscountFamilyPayerChoiceApplication($db,LateDiscountPayerRuntime::storage());
    $identity=$app->identityForCase($input['case_id'],$input['identity']);
    $result=$app->run($input,$identity,$actor['request_id']);
    JsonResponse::send(['ok'=>true,'result'=>$result]);
} catch (SifException $e) {
    $code=(int)$e->getCode();
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_PAYER_UNAVAILABLE'],
        in_array($code,[401,403,409,422,503],true)?$code:503);
} catch (\InvalidArgumentException|\JsonException) {
    JsonResponse::send(['ok'=>false,'status'=>'INVALID_FAMILY_PAYER_COMMAND'],422);
} catch (\DomainException) {
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_PAYER_REVIEW_REQUIRED'],409);
} catch (\Throwable) {
    JsonResponse::send(['ok'=>false,'status'=>'FAMILY_PAYER_ACK_UNKNOWN_VIEW_CASE'],503);
}
