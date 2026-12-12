<?php
declare(strict_types=1);

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\PendingRefundCases;

require dirname(__DIR__,3).'/src/autoload.php';
header('Cache-Control: no-store');
if (getenv('SIF_ENV')!=='development' || getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
    || !in_array($_SERVER['HTTP_HOST']??'', ['pay-dev.prisma.cat','pay-dev.prisma.cat:443'],true)
    || ($_SERVER['REQUEST_METHOD']??'')!=='POST') {
    http_response_code(404);
    exit;
}
try {
    $base=require dirname(__DIR__,3).'/config/sif.php';
    $db=ConnectionFactory::make($base);
    $internal=$base['internal_api']??[];
    $raw=file_get_contents('php://input',false,null,0,16385);
    if (!is_string($raw)||strlen($raw)>16384) throw new DomainException();
    $identity=(new InternalApiAuthenticator($db,new InternalApiRequestRepository(),
        (string)($internal['key_id']??''),(string)($internal['secret']??''),
        (int)($internal['max_clock_skew_seconds']??300)))
        ->authenticate($_SERVER,$raw,'POST','/api/payments/pending-refunds.php');
    $cmd=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
    $actor=$identity['actor_id'];
    $service=new PendingRefundCases($db);
    $write=($cmd['action']??null)!=='list';
    if (!in_array($write?'FAC044_WRITE':'FAC044_READ',$identity['roles'],true)
        || ($write && getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1')) {
        http_response_code(403);
        exit;
    }
    $db->beginTransaction();
    if ($write) {
        $service->transition($actor,$cmd['name'],$cmd['case_id'],$cmd['version'],$cmd['action'],$cmd['reason']);
        $result=['ok'=>true];
    } else {
        $result=['ok'=>true,'cases'=>$service->inbox($actor)];
    }
    $db->commit();
    JsonResponse::send($result,200);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    JsonResponse::send(['ok'=>false],$e instanceof DomainException ? 409 : 503);
}
