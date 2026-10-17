<?php
declare(strict_types=1);
require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\DiscountEvidenceOfferAcceptanceWebConnection;
use Prisma\Sif\Service\DiscountEvidenceOfferAcceptanceService;

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD']??'')!=='POST'){
    header('Allow: POST');
    JsonResponse::send(['ok'=>false,'error'=>'METHOD_NOT_ALLOWED'],405);
    return;
}
try {
    if (!in_array((string)getenv('SIF_ENV'),['development','preproduction'],true)
        || getenv('SIF_UC116_ACCEPTANCE_ENABLED')!=='1') {
        throw SifException::unavailable('UC116 portal acceptance disabled.');
    }
    $raw=file_get_contents('php://input',false,null,0,4097);
    if (!is_string($raw)||strlen($raw)>4096)throw SifException::validation('Invalid UC116 acceptance body.');
    $config=require dirname(__DIR__,3).'/config/sif.php';
    $sif=ConnectionFactory::make($config);
    $auth=$config['internal_api']??[];
    $actor=(new InternalApiAuthenticator(
        $sif,new InternalApiRequestRepository(),
        (string)($auth['key_id']??''),(string)($auth['secret']??''),
        (int)($auth['max_clock_skew_seconds']??300)
    ))->authenticate($_SERVER,$raw,'POST','/api/discount-evidence/offer-accept.php');
    $expectedActor=(string)(getenv('SIF_UC116_PORTAL_ACTOR')?:'');
    $expectedRole=(string)(getenv('SIF_UC116_PORTAL_ROLE')?:'');
    if ($expectedActor===''||$expectedRole===''||!hash_equals($expectedActor,(string)($actor['actor_id']??''))
        || !in_array($expectedRole,(array)($actor['roles']??[]),true)) {
        throw SifException::forbidden('UC116 portal acceptance requires the authenticated portal actor.');
    }
    $data=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if (!is_array($data)
        || array_keys($data)!==['action','id_insc','idpag','moodle_origin','moodle_user_id','request_id']
        || $data['action']!=='accept'
        || !is_int($data['id_insc']) || $data['id_insc']<1
        || !is_int($data['idpag']) || $data['idpag']<1
        || !is_string($data['moodle_origin'])
        || !is_string($data['moodle_user_id'])
        || !is_string($data['request_id'])) {
        throw SifException::validation('UC116 acceptance contract invalid.');
    }
    $origin=(string)(getenv('SIF_UC116_CAMPUS_ORIGIN')?:'');
    if ($origin==='' || !hash_equals($origin,$data['moodle_origin'])) {
        throw SifException::forbidden('UC116 campus origin is not configured or different.');
    }
    $web=DiscountEvidenceOfferAcceptanceWebConnection::make();
    $result=(new DiscountEvidenceOfferAcceptanceService())->accept(
        $sif,$web,$data['id_insc'],$data['idpag'],
        $data['moodle_origin'],$data['moodle_user_id'],$data['request_id'],true
    );
    JsonResponse::send(['ok'=>true,'result'=>$result]);
} catch(Throwable $error) {
    $code=(int)$error->getCode();
    JsonResponse::send(['ok'=>false,'error'=>'UC116_OFFER_ACCEPTANCE_REJECTED'],
        in_array($code,[401,403,409,422,503],true)?$code:503);
}