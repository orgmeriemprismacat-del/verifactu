<?php
declare(strict_types=1);

require dirname(__DIR__,3).'/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\GiftCardRecoveryService;
use Prisma\Sif\Service\GiftCardCustody;
use Prisma\Sif\Service\PaidGiftCardService;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        JsonResponse::send(['ok'=>false,'status'=>'METHOD_NOT_ALLOWED'],405); return;
    }
    if (!preg_match('/^application\/json(?:;\s*charset=utf-8)?$/iD',trim((string)($_SERVER['CONTENT_TYPE']??'')))) {
        JsonResponse::send(['ok'=>false,'status'=>'INVALID_MEDIA_TYPE'],415); return;
    }
    $raw=file_get_contents('php://input',false,null,0,8193);
    if (!is_string($raw)||strlen($raw)>8192) {
        JsonResponse::send(['ok'=>false,'status'=>'INVALID_BODY_SIZE'],413); return;
    }
    $config=require dirname(__DIR__,3).'/config/sif.php';
    if (($config['env']??null)!==getenv('SIF_ENV') || getenv('SIF_GIFT_CARD_RECOVERY_ENABLED')!=='1') {
        throw SifException::unavailable('Gift recovery disabled');
    }
    $db=ConnectionFactory::make($config);
    $i=$config['internal_api']??[];
    $actor=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($i['key_id']??''),(string)($i['secret']??''),(int)($i['max_clock_skew_seconds']??300)))
        ->authenticate($_SERVER,$raw,'POST','/api/gifts/card-recovery.php');
    try { $cmd=json_decode($raw,true,32,JSON_THROW_ON_ERROR); }
    catch (\JsonException) { throw SifException::validation('Invalid JSON'); }
    if (!is_array($cmd)||array_is_list($cmd)||!is_string($cmd['action']??null)) throw SifException::validation('Invalid command');
    GiftCardRecoveryService::authorize($actor,$cmd['action']);
    $service=new GiftCardRecoveryService(
        new PaidGiftCardService(new GiftCardCustody((string)($config['documents']['root']??''),dirname(__DIR__,3).'/public')),
        new NotificationOutboxRepository(new UuidGenerator()),
        new SifAuditEventRepository()
    );
    $result=$service->execute($db,ConnectionFactory::makeLegacy($config),$actor,$cmd);
    JsonResponse::send($result,$cmd['action']==='resend'?202:200);
} catch (\Throwable $e) {
    $status=$e instanceof SifException?(int)$e->getCode():503;
    if (!in_array($status,[401,403,404,409,422,503],true)) $status=503;
    JsonResponse::send(['ok'=>false,'status'=>'GIFT_CARD_RECOVERY_UNAVAILABLE'],$status);
}
