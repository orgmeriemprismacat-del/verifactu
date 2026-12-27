<?php
declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PaymentLinkIntranetAcl;
use Prisma\Sif\Service\AcademicNoticePaymentRead;
use Prisma\Sif\Service\HistoricalPaymentAccess;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
        header('Allow: POST');throw new RuntimeException('METHOD_NOT_ALLOWED',405);
    }
    $raw=file_get_contents('php://input',false,null,0,8193);
    if (!is_string($raw)||strlen($raw)>8192) throw new RuntimeException('INVALID_BODY',413);
    $sifSharedDevOwner='CUR010';
    $config=require dirname(__DIR__,3).'/config/sif.php';
    if (getenv('SIF_ENV')!=='development' || !HistoricalPaymentAccess::enabled())
        throw new RuntimeException('CUR010_PAY_DISABLED',503);
    $sif=ConnectionFactory::make($config);
    if ($sif->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev')
        throw new RuntimeException('CUR010_PAY_DISABLED',503);
    $internal=(array)($config['internal_api']??[]);
    $actor=(new InternalApiAuthenticator($sif,new InternalApiRequestRepository(),
        (string)($internal['key_id']??''),(string)($internal['secret']??''),
        (int)($internal['max_clock_skew_seconds']??300)))->authenticate(
            $_SERVER,$raw,'POST','/api/students/course-activation-notice.php');
    if (in_array('PAYMENT_CHANNEL',(array)($actor['roles']??[]),true))
        throw new RuntimeException('CUR010_ACL_DENIED',403);
    // Re-read the same academic ACL; do not grant rights from a signed role,
    // a payment-channel identity, or a request-provided amount.
    (new PaymentLinkIntranetAcl())->assertCourseStateAllowed(
        ConnectionFactory::makeLegacyIntranet($config),(string)$actor['actor_id']);
    $p=json_decode($raw,true,12,JSON_THROW_ON_ERROR);
    if (!is_array($p)) throw new RuntimeException('INVALID_BODY',422);
    $result=(new AcademicNoticePaymentRead())->prepare(ConnectionFactory::makeLegacy($config),$sif,$p,$config,(string)$actor['actor_id']);
    JsonResponse::send(['ok'=>true,'read_only'=>true,'result'=>$result]);
} catch (Throwable $e) {
    $code=$e instanceof JsonException?422:(int)$e->getCode();
    $status=in_array($code,[401,403,405,409,413,422,503],true)?$code:503;
    // Never log a payment URL, a contact hash, the request body or raw SQL.
    JsonResponse::send(['ok'=>false,'error'=>'CUR010_PAYMENT_REVIEW'],$status);
}
