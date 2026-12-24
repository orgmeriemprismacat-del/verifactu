<?php
declare(strict_types=1);

// UC-023 single canonical first-F1/CHARGE terminal dispatch, PRIVATE HMAC.
// Do not remove this unconditional 503 before the joint UC-002/023/047/058
// HTTP/MySQL/concurrency/fiscal approval and explicit release authorization.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
require dirname(__DIR__,3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\Uc023FirstManualSettlementDispatcher;

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    JsonResponse::send(['ok'=>false,'error'=>'Method not allowed'], 405);
    return;
}
try {
    $body=file_get_contents('php://input',false,null,0,16385);
    if (!is_string($body) || strlen($body)>16384
        || strtolower(trim(explode(';',(string) ($_SERVER['CONTENT_TYPE']??''),2)[0]))
            !== 'application/json') {
        throw SifException::validation('Invalid UC023 settlement request');
    }
    $config=require dirname(__DIR__,3) . '/config/sif.php';
    if (!(\Prisma\Sif\Service\ManualLinkedRuntime::writeEnabled('UC023',$config)||\Prisma\Sif\Service\ManualLinkedRuntime::writeEnabled('LATER',$config))
        || !\Prisma\Sif\Service\TransitionalBusinessRuntime::payRequest($_SERVER))
        throw SifException::unavailable('UC023 linked workspace terminal disabled');
    $sif=ConnectionFactory::make($config);
    $internal=$config['internal_api']??[];
    $actor=(new InternalApiAuthenticator($sif,new InternalApiRequestRepository(),
        (string)($internal['key_id']??''),(string)($internal['secret']??''),
        (int)($internal['max_clock_skew_seconds']??300)
    ))->authenticate($_SERVER,$body,'POST','/api/payments/uc023-first-manual-settlement.php');
    $request=json_decode($body,true,16,JSON_THROW_ON_ERROR);
    $route=is_array($request)&&is_string($request['action']??null)?\Prisma\Sif\Service\ManualLinkedRuntime::action($request['action']):null;
    if ($route===null||!in_array($request['action'],['CONFIRM_WORKSPACE_FIRST_MANUAL','CONFIRM_WORKSPACE_LATER_MANUAL'],true))
        throw SifException::unavailable('Only linked manual commands allowed');
    \Prisma\Sif\Service\ManualLinkedRuntime::begin($config,$sif,$actor,$route[0],true);
    if (is_array($request)&&($request['action']??null)==='CONFIRM_WORKSPACE_FIRST_MANUAL') {
        $result=(new \Prisma\Sif\Service\ManualWorkspaceUc023Command())->execute(
            $sif,ConnectionFactory::makeLegacy($config),ConnectionFactory::makeLegacyIntranet($config),
            $config,$actor,$request
        );
        JsonResponse::send($result,200);
        return;
    }
    if (is_array($request)&&($request['action']??null)==='CONFIRM_WORKSPACE_LATER_MANUAL') {
        JsonResponse::send((new \Prisma\Sif\Service\ManualWorkspaceLaterInstallmentCommand())->execute(
            $sif,ConnectionFactory::makeLegacy($config),ConnectionFactory::makeLegacyIntranet($config),
            $config,$actor,$request),200);
        return;
    }
    if (!is_array($request)
        || array_keys($request)!==['action','uuid_review']
        || ($request['action']??null)!=='ISSUE_FIRST_MANUAL_F1'
        || !is_string($request['uuid_review'])) {
        throw SifException::validation('UC023 settlement accepts only one persisted reviewed receipt UUID');
    }
    $result=(new Uc023FirstManualSettlementDispatcher())->execute(
        $sif,$actor,$request['uuid_review'],$config
    );
    JsonResponse::send($result,200);
} catch (\Throwable $error) {
    // A fiscal COMMIT can succeed even when its ACK was lost. The UI must
    // reconcile original SIF keys, not generate a different instruction.
    JsonResponse::fromThrowable($error);
}
