<?php
declare(strict_types=1);
require dirname(__DIR__,3) . '/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\DiscountEvidenceAcceptancePreflight;
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST'); JsonResponse::send(['ok'=>false,'error'=>'Method not allowed'],405);return;
}
try {
    $raw=file_get_contents('php://input',false,null,0,8193);
    if (!is_string($raw) || strlen($raw)>8192) throw SifException::validation('Invalid UC116 acceptance request size.');
    $cfg=require dirname(__DIR__,3).'/config/sif.php';
    $db=ConnectionFactory::make($cfg);
    $key=$cfg['internal_api']??[];
    $authenticated=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($key['key_id']??''),(string)($key['secret']??''),(int)($key['max_clock_skew_seconds']??300)))
        ->authenticate($_SERVER,$raw,'POST','/api/discount-evidence/acceptance-check.php');
    $roles=array_filter(array_map('trim',explode(',',(string)(getenv('SIF_UC116_ACCEPTANCE_CHECK_ROLES')?:''))));
    if ($roles===[] || array_intersect($roles, (array)($authenticated['roles']??[]))===[]) {
        throw SifException::forbidden('UC116 acceptance access unavailable.');
    }
    try { $body=json_decode($raw,true,16,JSON_THROW_ON_ERROR); }
    catch (JsonException) { throw SifException::validation('Invalid UC116 acceptance request.'); }
    if (!is_array($body) || ($body['action']??null)!=='check_denied_offer'
        || !is_int($body['id_insc']??null) || !is_int($body['idpag']??null)
        || !is_string($body['uuid_validation']??null)
        || !is_string($body['review_request_id']??null)
        || !is_string($body['subject_party_key']??null)) {
        throw SifException::validation('Invalid UC116 acceptance binding.');
    }
    $result=(new DiscountEvidenceAcceptancePreflight())->check($db,$body['id_insc'],$body['idpag'],
        $body['uuid_validation'],$body['review_request_id'],$body['subject_party_key']);
    JsonResponse::send(['ok'=>true,'result'=>$result]);
} catch (Throwable $error) {
    $status=(int)$error->getCode();
    JsonResponse::send(['ok'=>false,'error'=>'UC116_ACCEPTANCE_NOT_CONFIRMED'],
        in_array($status,[401,403,405,409,422,503],true)?$status:503);
}
