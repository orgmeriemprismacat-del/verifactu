<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

$root = dirname(__DIR__, 2);

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    return;
}

if (!filter_var(
    getenv('SIF_UC074_CLASSIFICATION_UI_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'UC-074 classification UI is disabled']);
    return;
}

require_once $root . '/LegacyInvoiceReadContext.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/SifAuthenticatedActor.php';
require_once $root . '/SifRectificationAccess.php';
require_once $root . '/SifRectificationInput.php';
require_once $root . '/SifInternalApiClient.php';

$user = null;
$intranet = null;

try {
    [$user, $intranet] = LegacyInvoiceReadContext::open();
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    $actor = SifRectificationAccess::resolve($user, $intranet);
    SifRectificationAccess::assertCsrf($_SERVER);

    $contentType = strtolower(trim((string) ($_SERVER['CONTENT_TYPE'] ?? '')));
    if (!str_starts_with($contentType, 'application/json')) {
        http_response_code(415);
        echo json_encode(['ok' => false, 'error' => 'Content-Type must be application/json']);
        return;
    }

    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody === false ? '' : $rawBody, true);
    if (!is_array($payload)) {
        throw new RuntimeException('JSON invàlid', 400);
    }

    if (strtolower(trim((string) ($payload['action'] ?? ''))) !== 'approve_rectification') {
        throw new RuntimeException('Acció UC-074 desconeguda', 422);
    }

    $uuidFactura = strtolower(trim((string) ($payload['uuid_factura'] ?? '')));
    if (!SifRectificationInput::isUuid($uuidFactura)) {
        throw new RuntimeException('UUID de factura SIF invàlid', 422);
    }

    $correction = SifRectificationInput::normalizeCorrection(
        $payload['correction'] ?? null
    );
    $approval = SifRectificationInput::normalizeApproval(
        $payload['approval'] ?? null
    );

    $url = trim((string) (
        getenv('SIF_UC074_CLASSIFICATION_API_URL')
            ?: getenv('SIF_RECTIFICATION_API_URL')
            ?: ''
    ));
    $signedPath = trim((string) (
        getenv('SIF_INTERNAL_UC074_SIGNED_PATH')
            ?: '/api/factures/classify-correction.php'
    ));

    $client = new SifInternalApiClient(
        null,
        null,
        null,
        null,
        10,
        null,
        null,
        null,
        null,
        null,
        null,
        null,
        null,
        null,
        null,
        null,
        null,
        null,
        null,
        null,
        null,
        $url,
        $signedPath
    );

    $response = $client->approveFiscalRectification(
        $actor['actor_id'],
        $actor['roles'],
        $uuidFactura,
        $correction,
        $approval
    );

    $status = (int) ($response['_http_status'] ?? 0);
    unset($response['_http_status']);

    if ($status === 401 || $status === 0 || $status >= 500) {
        http_response_code(502);
        echo json_encode(
            ['ok' => false, 'error' => 'SIF fiscal classification service unavailable'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        return;
    }

    http_response_code($status >= 100 && $status <= 599 ? $status : 502);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    $code = (int) $exception->getCode();
    $status = $code >= 400 && $code <= 599 ? $code : 500;

    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => $status >= 500
            ? 'SIF fiscal classification proxy failed'
            : $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    LegacyInvoiceReadContext::persist($user, $intranet);
}
