<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\RedsysPackPaymentStatusService;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    JsonResponse::send(['ok' => false, 'error' => 'Method not allowed'], 405);
    return;
}
// HMAC authenticates the exact raw body. Limit input *before* allocating a
// potentially unbounded unauthenticated payload, including chunked requests.
// PACK status needs only order, IDPAG and UUID_INTENT; 4 KiB is generous.
$maxBodyBytes = 4096;
$declaredLength = $_SERVER['CONTENT_LENGTH'] ?? null;
if (is_string($declaredLength) && ctype_digit($declaredLength)
    && (float) $declaredLength > $maxBodyBytes) {
    JsonResponse::send(['ok' => false, 'error' => 'Request body too large'], 413);
    return;
}
$raw = file_get_contents('php://input', false, null, 0, $maxBodyBytes + 1);
if (!is_string($raw)) {
    JsonResponse::send(['ok' => false, 'error' => 'Invalid input'], 400);
    return;
}
if (strlen($raw) > $maxBodyBytes) {
    JsonResponse::send(['ok' => false, 'error' => 'Request body too large'], 413);
    return;
}
// Explicit read-only cutover. OFF on every host unless separately authorized.
// Reject before DB connection and HMAC nonce reservation.
if (getenv('SIF_REDSYS_PACK_RETURN_READ_ENABLED') !== '1') {
    JsonResponse::send(['ok' => false, 'error' => 'STATUS_UNAVAILABLE'], 503);
    return;
}
try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $auth = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db,
        new InternalApiRequestRepository(),
        (string) ($auth['key_id'] ?? ''),
        (string) ($auth['secret'] ?? ''),
        (int) ($auth['max_clock_skew_seconds'] ?? 300)
    ))->authenticate(
        $_SERVER, $raw, 'POST',
        (string) ($auth['redsys_pack_status_signed_path'] ?? '/api/redsys/pack-status.php')
    );
    if (!in_array('PAYMENT_CHANNEL', (array) ($actor['roles'] ?? []), true)) {
        throw SifException::forbidden('PAYMENT_CHANNEL role is required');
    }
    $payload = json_decode($raw, true);
    if (!is_array($payload) || !is_string($payload['ds_order'] ?? null)
        || !is_int($payload['idpag'] ?? null)
        || !is_string($payload['uuid_intent'] ?? null)) {
        throw SifException::validation('Invalid PACK status request');
    }
    $service = new RedsysPackPaymentStatusService(
        new RedsysPaymentIntentRepository(),
        new RedsysNotificationRepository(),
        new RedsysCallbackQueueRepository(new UuidGenerator())
    );
    JsonResponse::send([
        'ok' => true,
        'payment' => \Prisma\Sif\Service\RedsysReturnOutcome::decorate($db, $service->status(
            $db, $payload['ds_order'], $payload['idpag'], $payload['uuid_intent']
        )),
    ]);
} catch (\Throwable $error) {
    // Even unauthenticated callers can reach configuration/DB bootstrap.
    // Never echo exception messages: they may contain connection details,
    // internal SQL paths, secrets or identifiers from a failed lookup.
    $status = $error instanceof SifException ? (int) $error->getCode() : 503;
    if (!in_array($status, [401, 403, 404, 409, 422], true)) $status = 503;
    $publicError = match ($status) {
        401, 403 => 'ACCESS_DENIED',
        404 => 'STATUS_NOT_FOUND',
        422 => 'INVALID_STATUS_REQUEST',
        default => 'STATUS_UNAVAILABLE',
    };
    // Diagnostic intentionally contains no exception message or request PII.
    error_log('PACK_STATUS_API_FAIL kind=' . ($error instanceof SifException ? 'POLICY' : 'SERVICE')
        . ' http=' . $status);
    JsonResponse::send(['ok' => false, 'error' => $publicError], $status);
}
