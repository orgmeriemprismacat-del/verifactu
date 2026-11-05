<?php

declare(strict_types=1);

$root = dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2);
chdir($root);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'status' => 'METHOD_NOT_ALLOWED']);
    return;
}

require_once $root . '/LegacyInvoiceReadContext.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/SifAuthenticatedActor.php';
require_once $root . '/SifRectificationAccess.php';
require_once $root . '/SifInternalApiClient.php';

$user = null;
$intranet = null;
try {
    $scope = defined('UC049_MAIL_SCOPE') ? UC049_MAIL_SCOPE : 'DEV_QA_REDIRECT_ONLY';
    if (!in_array($scope, ['DEV_QA_REDIRECT_ONLY', 'CONFIRMED_FISCAL_CONTACT'], true)) {
        throw new RuntimeException('UC049 cancellation scope unavailable', 502);
    }
    $fiscal = $scope === 'CONFIRMED_FISCAL_CONTACT';
    $confirmation = $fiscal ? 'CANCEL_UNSENT_FISCAL_INVOICE' : 'CANCEL_UNSENT_DEV_QA';
    [$user, $intranet] = LegacyInvoiceReadContext::open();
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    $actor = SifRectificationAccess::resolve($user, $intranet);
    SifRectificationAccess::assertCsrf($_SERVER);

    $contentType = trim((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (preg_match('/^application\/json(?:;\s*charset=utf-8)?$/iD', $contentType) !== 1) {
        throw new RuntimeException('UC049 JSON media type required', 415);
    }
    $raw = file_get_contents('php://input', false, null, 0, 8193);
    if (!is_string($raw) || strlen($raw) > 8192) {
        throw new RuntimeException('UC049 request too large', 413);
    }
    try {
        $payload = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new RuntimeException('UC049 malformed JSON', 422);
    }
    if (!is_array($payload) || array_is_list($payload)) {
        throw new RuntimeException('UC049 cancellation object required', 422);
    }
    $keys = array_keys($payload);
    sort($keys);
    if ($keys !== ['command_id', 'confirmation']
        || ($payload['confirmation'] ?? null) !== $confirmation
        || !is_string($payload['command_id'] ?? null)
        || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di',
            $payload['command_id']) !== 1
    ) {
        throw new RuntimeException('UC049 cancellation requires confirmed UUIDv4', 422);
    }

    $client = new SifInternalApiClient();
    $response = $fiscal
        ? $client->cancelUc049InvoiceMail($actor['actor_id'], $actor['roles'], $payload['command_id'])
        : $client->cancelUc049DevInvoiceQa($actor['actor_id'], $actor['roles'], $payload['command_id']);
    $http = $response['_http_status'] ?? null;
    unset($response['_http_status']);
    if ($http !== 200) {
        http_response_code(in_array($http, [403, 404, 409, 422], true) ? $http : 502);
        echo json_encode(['ok' => false, 'status' => 'UC049_QA_CANCEL_UNAVAILABLE']);
        return;
    }
    if (($response['ok'] ?? null) !== true
        || ($response['status'] ?? null) !== 'CANCELLED'
        || ($response['recipient_scope'] ?? null) !== $scope
        || ($response['real_recipient_authorized'] ?? null) !== $fiscal
        || !is_bool($response['idempotency_reused'] ?? null)
        || !is_string($response['uuid_notification'] ?? null)
        || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di',
            $response['uuid_notification']) !== 1
    ) {
        throw new RuntimeException('UC049 unexpected cancellation response', 502);
    }
    http_response_code(200);
    echo json_encode([
        'ok' => true,
        'status' => 'CANCELLED',
        'uuid_notification' => $response['uuid_notification'],
        'idempotency_reused' => $response['idempotency_reused'],
        'recipient_scope' => $scope,
        'real_recipient_authorized' => $fiscal,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    $status = (int) $e->getCode();
    if (!in_array($status, [401, 403, 409, 413, 415, 422], true)) {
        $status = 502;
    }
    http_response_code($status);
    echo json_encode(['ok' => false, 'status' => 'UC049_QA_CANCEL_UNAVAILABLE']);
} finally {
    LegacyInvoiceReadContext::persist($user, $intranet);
}
