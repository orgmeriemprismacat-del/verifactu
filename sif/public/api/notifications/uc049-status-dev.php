<?php

declare(strict_types=1);

// UC049 signed private status query: no SMTP, claims or notification mutation.
require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalInvoiceScopeResolver;
use Prisma\Sif\Service\Uc049InvoiceMailScope;
use Prisma\Sif\Service\Uc049QaDeliveryStatusService;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

try {
    require_once dirname(__DIR__, 3) . '/config/load-runtime-secrets.php';
    $scope = defined('UC049_MAIL_SCOPE') ? UC049_MAIL_SCOPE : 'DEV_QA_REDIRECT_ONLY';
    $definition = Uc049InvoiceMailScope::definition($scope);
    Uc049InvoiceMailScope::assertEnvironment($scope);
    $environment = strtolower(trim((string) getenv('SIF_ENV')));
    $signedPath = match ($definition['api_suffix']) {
        'dev' => '/api/notifications/uc049-status-dev.php',
        'fiscal' => '/api/notifications/uc049-status-fiscal.php',
        default => throw SifException::unavailable('UC049 status route unavailable'),
    };
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        JsonResponse::send(['ok'=>false,'status'=>'METHOD_NOT_ALLOWED'],405);
        return;
    }
    $contentType = trim((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (preg_match('/^application\/json(?:;\s*charset=utf-8)?$/iD',$contentType)!==1) {
        JsonResponse::send(['ok'=>false,'status'=>'INVALID_MEDIA_TYPE'],415);
        return;
    }
    $raw = file_get_contents('php://input',false,null,0,8193);
    if (!is_string($raw) || strlen($raw)>8192) {
        JsonResponse::send(['ok'=>false,'status'=>'INVALID_BODY_SIZE'],413);
        return;
    }
    try {
        $data = json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    } catch (\JsonException) {
        throw SifException::validation('UC049 status requires JSON object');
    }
    if (!is_array($data) || array_is_list($data) || array_keys($data)!==['command_id']
        || !is_string($data['command_id'])
        || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $data['command_id'])!==1
    ) {
        throw SifException::validation('UC049 status requires exact command UUIDv4');
    }
    $config = require dirname(__DIR__,3) . '/config/sif.php';
    if (($config['env']??null)!==$environment) {
        throw SifException::unavailable('UC049 status configuration mismatch');
    }
    $roles = $config['invoice_query']['full_read_roles']??[];
    if (!is_array($roles)||$roles===[]) {
        throw SifException::forbidden('UC049 status requires fiscal reader role');
    }
    $db = ConnectionFactory::make($config);
    $internal = $config['internal_api']??[];
    $actor = (new InternalApiAuthenticator(
        $db,new InternalApiRequestRepository(),
        (string) ($internal['key_id']??''),
        (string) ($internal['secret']??''),
        (int) ($internal['max_clock_skew_seconds']??300)
    ))->authenticate($_SERVER,$raw,'POST',$signedPath);
    $actor = (new InternalInvoiceScopeResolver($roles))->resolve($actor);
    $result = (new Uc049QaDeliveryStatusService(
        new NotificationOutboxRepository(new UuidGenerator()), $scope
    ))->read($db,$actor,$data['command_id']);
    JsonResponse::send($result,200);
} catch (\Throwable $error) {
    $status = $error instanceof SifException ? (int) $error->getCode() : 503;
    if (!in_array($status,[401,403,404,409,422,503],true)) $status=503;
    JsonResponse::send(['ok'=>false,'status'=>'UC049_STATUS_UNAVAILABLE'],$status);
}
