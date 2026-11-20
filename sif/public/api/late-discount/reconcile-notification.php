<?php

declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LateDiscountNotificationRecoveryInput;
use Prisma\Sif\Service\LateDiscountNotificationReconciliationService;
use Prisma\Sif\Service\LateDiscountPayerRuntime;

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD']??'') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok'=>false,'status'=>'UNAVAILABLE'],405);
    return;
}
try {
    require dirname(__DIR__,3).'/config/load-runtime-secrets.php';
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || getenv('SIF_UC090_NOTIFICATION_RECONCILIATION_DEV_ENABLED')!=='1') {
        throw SifException::unavailable('UC090 notification recovery disabled.');
    }
    $raw=file_get_contents('php://input',false,null,0,4097);
    if (!is_string($raw) || strlen($raw)>4096) throw SifException::validation('UC090 recovery request invalid.');
    $config=require dirname(__DIR__,3).'/config/sif.php';
    if (!in_array(($config['env']??null), ['development', 'preproduction'], true)) throw SifException::unavailable('UC090 recovery is DEV only.');
    $db=ConnectionFactory::make($config);
    if ($db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
        || $db->query('SELECT DATABASE()')->fetchColumn()!==(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')) {
        throw SifException::unavailable('UC090 recovery requires isolated DEV database.');
    }
    $internal=$config['internal_api']??[];
    $portal=(string)(getenv('SIF_UC090_PORTAL_HMAC_SECRET')?:'');
    if ($portal!=='' && $portal===(string)($internal['secret']??'')) {
        throw SifException::unavailable('UC090 recovery requires separate staff credentials.');
    }
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($internal['key_id']??''),(string)($internal['secret']??''),300))
        ->authenticate($_SERVER,$raw,'POST','/api/late-discount/reconcile-notification.php');
    $input=LateDiscountNotificationRecoveryInput::parse($raw);
    $roles=array_values(array_unique(array_filter(array_map('trim',explode(',',
        (string)(getenv('SIF_UC090_NOTIFICATION_RECONCILIATION_ROLES')?:''))))));
    $result=(new LateDiscountNotificationReconciliationService($db,LateDiscountPayerRuntime::storage(),$roles))
        ->run($actor,$input);
    JsonResponse::send(['ok'=>true,'result'=>$result]);
} catch (SifException $error) {
    $status=(int)$error->getCode();
    JsonResponse::send(['ok'=>false,'status'=>'RECOVERY_UNAVAILABLE'],
        in_array($status,[401,403,409,422,503],true)?$status:503);
} catch (InvalidArgumentException|JsonException) {
    JsonResponse::send(['ok'=>false,'status'=>'RECOVERY_INVALID'],422);
} catch (DomainException) {
    JsonResponse::send(['ok'=>false,'status'=>'RECOVERY_REVIEW_REQUIRED'],409);
} catch (Throwable) {
    JsonResponse::send(['ok'=>false,'status'=>'RECOVERY_ACK_UNKNOWN'],503);
}
