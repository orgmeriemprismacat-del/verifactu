<?php

declare(strict_types=1);

// Private HMAC-only UC049 scoped cancellation. It cannot send or retry SMTP.
require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\InternalInvoiceScopeResolver;
use Prisma\Sif\Service\InternalInvoiceIssueScopeResolver;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\Uc049InvoiceMailScope;
use Prisma\Sif\Service\Uc049QaCancellationService;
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
        'dev' => '/api/notifications/uc049-cancel-dev.php',
        'fiscal' => '/api/notifications/uc049-cancel-fiscal.php',
        default => throw SifException::unavailable('UC049 cancellation route unavailable'),
    };
    $confirmation = $scope === 'CONFIRMED_FISCAL_CONTACT'
        ? 'CANCEL_UNSENT_FISCAL_INVOICE' : 'CANCEL_UNSENT_DEV_QA';
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
        JsonResponse::send(['ok' => false, 'status' => 'METHOD_NOT_ALLOWED'], 405);
        return;
    }
    if (preg_match('/^application\/json(?:;\s*charset=utf-8)?$/iD',
            trim((string) ($_SERVER['CONTENT_TYPE'] ?? ''))) !== 1) {
        JsonResponse::send(['ok' => false, 'status' => 'INVALID_MEDIA_TYPE'], 415);
        return;
    }
    $raw = file_get_contents('php://input', false, null, 0, 8193);
    if (!is_string($raw) || strlen($raw) > 8192) {
        JsonResponse::send(['ok' => false, 'status' => 'INVALID_BODY_SIZE'], 413);
        return;
    }
    try {
        $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    } catch (\JsonException) {
        throw SifException::validation('UC049 cancellation requires valid JSON');
    }
    if (!is_array($data) || array_is_list($data)) {
        throw SifException::validation('UC049 cancellation requires a JSON object');
    }
    $keys = array_keys($data);
    sort($keys);
    $commandId = $data['command_id'] ?? null;
    if ($keys !== ['command_id', 'confirmation']
        || ($data['confirmation'] ?? null) !== $confirmation
        || !is_string($commandId)
        || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
            $commandId) !== 1) {
        throw SifException::validation('UC049 cancellation requires exact confirmed UUIDv4 command');
    }
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    if (($config['env'] ?? null) !== $environment) {
        throw SifException::unavailable('UC049 cancellation config mismatch');
    }
    $roles = $config['invoice_query']['full_read_roles'] ?? [];
    if (!is_array($roles) || $roles === []) {
        throw SifException::forbidden('UC049 cancellation requires full fiscal read scope');
    }
    $db = ConnectionFactory::make($config);
    $internal = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(),
        (string) ($internal['key_id'] ?? ''),
        (string) ($internal['secret'] ?? ''),
        (int) ($internal['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER, $raw, 'POST', $signedPath);
    $actor = (new InternalInvoiceScopeResolver($roles))->resolve($actor);
    $actor = (new InternalInvoiceIssueScopeResolver(
        (array) ($config['invoice_issue']['write_roles'] ?? [])
    ))->resolve($actor);

    $uuid = new UuidGenerator();
    $result = (new Uc049QaCancellationService(
        new Uc049QaDeliveryStatusService(new NotificationOutboxRepository($uuid), $scope),
        new NotificationOutboxDeliveryService($uuid),
        new SifAuditEventRepository($uuid),
        $scope
    ))->cancel($db, $actor, $commandId);
    JsonResponse::send($result, 200);
} catch (\Throwable $error) {
    $status = $error instanceof SifException ? (int) $error->getCode() : 503;
    if (!in_array($status, [401, 403, 404, 409, 422, 503], true)) {
        $status = 503;
    }
    JsonResponse::send(['ok' => false, 'status' => 'UC049_CANCEL_UNAVAILABLE'], $status);
}
