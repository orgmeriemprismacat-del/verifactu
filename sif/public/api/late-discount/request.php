<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LateDiscountPostpaymentRequestService;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok' => false, 'status' => 'UNAVAILABLE'], 405);
    return;
}

try {
    // Disabled by default, including production: no implied release permission.
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || getenv('SIF_UC090_INTAKE_DEV_ENABLED') !== '1') {
        throw SifException::unavailable('UC090 intake is disabled.');
    }
    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if (!is_string($raw) || strlen($raw) > 4096) {
        throw SifException::validation('UC090 request body is invalid.');
    }
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $db = ConnectionFactory::make($config);
    $authConfig = $config['internal_api'] ?? [];
    $actor = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(),
        (string)($authConfig['key_id'] ?? ''),
        (string)($authConfig['secret'] ?? ''),
        (int)($authConfig['max_clock_skew_seconds'] ?? 300)
    ))->authenticate($_SERVER, $raw, 'POST', '/api/late-discount/request.php');
    try {
        $payload = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw SifException::validation('UC090 request JSON is invalid.');
    }
    if (!is_array($payload)) {
        throw SifException::validation('UC090 request must be an object.');
    }
    $rawRoles = trim((string)(getenv('SIF_UC090_INTAKE_ALLOWED_ROLES') ?: ''));
    $allowlist = array_values(array_filter(array_map('trim', explode(',', $rawRoles))));
    $service = new LateDiscountPostpaymentRequestService($allowlist);
    $action = $payload['action'] ?? null;
    $keys = array_keys($payload);
    sort($keys, SORT_STRING);
    if ($action === 'open') {
        if ($keys !== ['action','id_insc','request_id','requested_discount_type','uuid_payment']) {
            throw SifException::validation('UC090 open requires its exact input fields.');
        }
    } elseif ($action === 'status') {
        if ($keys !== ['action','request_id']) {
            throw SifException::validation('UC090 status requires its exact input fields.');
        }
    } else {
        throw SifException::validation('UC090 unknown intake action.');
    }
    if (!is_string($payload['request_id'] ?? null)) {
        throw SifException::validation('UC090 request id must be a UUID string.');
    }
    if ($db->inTransaction()) {
        throw SifException::conflict('UC090 intake cannot inherit an open transaction.');
    }
    $db->beginTransaction();
    try {
        $result = $action === 'open'
            ? $service->open($db, $actor, $payload)
            : $service->status($db, $actor, (string)$payload['request_id']);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
    JsonResponse::send(['ok' => true, 'result' => $result]);
} catch (Throwable $error) {
    $code = $error instanceof SifException ? (int)$error->getCode()
        : ($error instanceof InvalidArgumentException ? 422
            : ($error instanceof DomainException ? 409 : 503));
    $status = in_array($code, [401,403,409,422,503], true) ? $code : 503;
    // No SQL details, actor information, source UUIDs or private proofs on HTTP.
    JsonResponse::send(['ok' => false, 'status' => 'REVIEW_REQUIRED'], $status);
}
