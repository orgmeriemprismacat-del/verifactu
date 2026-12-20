<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\GroupedPaymentAccessOtpService;
use Prisma\Sif\Service\GroupedPaymentInvitationPolicy;
use Prisma\Sif\Service\InternalApiAuthenticator;

require dirname(__DIR__,3).'/src/autoload.php';
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
        header('Allow: POST'); JsonResponse::send(['ok'=>false,'error'=>'Method not allowed'],405); return;
    }
    require_once dirname(__DIR__,3).'/config/load-runtime-secrets.php';
    GroupedPaymentAccessOtpService::assertEnabled();
    $raw=file_get_contents('php://input',false,null,0,4097);
    if (!is_string($raw)||strlen($raw)>4096) throw SifException::validation('Invalid invitation command');
    $config=require dirname(__DIR__,3).'/config/sif.php';
    $db=ConnectionFactory::make($config);
    $i=$config['internal_api']??[];
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($i['key_id']??''),(string)($i['secret']??''),(int)($i['max_clock_skew_seconds']??300)))
        ->authenticate($_SERVER,$raw,'POST','/api/payment-access/grouped-invitation.php');
    $roles=array_map('strtoupper',(array)($actor['roles']??[]));
    if (!in_array('INTRANET_PAYMENT_LINK_REVOCATION_GRANTED',$roles,true)
        || in_array('PAYMENT_CHANNEL',$roles,true)) throw SifException::forbidden('Secretary finance permission required');
    $c=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    if (!is_array($c)||array_diff(array_keys($c),['source','idpag','action','expected_version'])!==[]
        || !in_array($c['source']??null,['PACK','GRUP'],true)
        || !is_int($c['idpag']??null)||$c['idpag']<1
        || !in_array($c['action']??null,['READ','ROTATE','REVOKE'],true)
        || ($c['action']!=='READ'&&(!is_int($c['expected_version']??null)||$c['expected_version']<0))
        || ($c['action']==='READ'&&array_key_exists('expected_version',$c))) {
        throw SifException::validation('Invalid invitation command');
    }
    $result=GroupedPaymentInvitationPolicy::command($db,ConnectionFactory::makeLegacy($config),
        $c['source'],$c['idpag'],$c['action'],$c['expected_version']??null,(string)($actor['actor_id']??''));
    JsonResponse::send(['ok'=>true,'result'=>$result]);
} catch (\JsonException $e) {
    JsonResponse::send(['ok'=>false,'error'=>'Invalid invitation command'],422);
} catch (\Throwable $e) {
    // An authenticated actor gets an actionable status, never SQL or a token
    // from an exception. READ recovers version/URL after uncertain delivery.
    $status=(int)$e->getCode();
    if (!in_array($status,[400,401,403,409,422,429,503],true)) $status=503;
    JsonResponse::send(['ok'=>false,'error'=>$status===409?'Invitation scope or version has changed':
        ($status===403?'Access denied':'Invitation unavailable')],$status);
}
