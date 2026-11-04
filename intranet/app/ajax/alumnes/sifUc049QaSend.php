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
    [$user, $intranet] = LegacyInvoiceReadContext::open();
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    $actor = SifRectificationAccess::resolve($user, $intranet);
    SifRectificationAccess::assertCsrf($_SERVER);
    $scope = defined('UC049_MAIL_SCOPE') ? UC049_MAIL_SCOPE : 'DEV_QA_REDIRECT_ONLY';
    if (!in_array($scope, ['DEV_QA_REDIRECT_ONLY', 'CONFIRMED_FISCAL_CONTACT'], true)) {
        throw new RuntimeException('UC049 invalid mail scope', 422);
    }
    $fiscal = $scope === 'CONFIRMED_FISCAL_CONTACT';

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
        throw new RuntimeException('UC049 command object required', 422);
    }
    $keys = array_keys($payload);
    sort($keys);
    if ($keys !== ['command_id', 'confirmation', 'document_id']
        || ($payload['confirmation'] ?? null) !== ($fiscal ? 'SEND_CONFIRMED_FISCAL_CONTACT' : 'SEND_DEV_TEST_ONLY')
    ) {
        throw new RuntimeException('UC049 command must be explicitly confirmed', 422);
    }
    $id = $payload['document_id'];
    $commandId = $payload['command_id'] ?? null;
    if ((!is_int($id) && !is_string($id))
        || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id) !== 1
        || ((int) $id > 2147483647)
        || !is_string($commandId)
    ) {
        throw new RuntimeException('UC049 document/command identity invalid', 422);
    }

    $client = new SifInternalApiClient();
    $response = $fiscal
        ? $client->requestUc049InvoiceMail($actor['actor_id'], $actor['roles'], (int) $id, $commandId)
        : $client->requestUc049DevInvoiceQa($actor['actor_id'], $actor['roles'], (int) $id, $commandId);
    $status = $response['_http_status'] ?? null;
    unset($response['_http_status']);
    if (!is_int($status) || ($status !== 200 && $status !== 202)) {
        http_response_code($status === 403 || $status === 409 || $status === 422
            ? $status : 502);
        echo json_encode(['ok' => false, 'status' => 'UC049_QA_SEND_UNAVAILABLE']);
        return;
    }
    $validStates = ['PENDING', 'AMBIGUOUS_REVIEW', 'SENT', 'FAILED_REVIEW', 'CANCELLED'];
    if (($response['ok'] ?? null) !== true
        || ($response['delivery_scope'] ?? null) !== $scope
        || ($response['real_recipient_authorized'] ?? null) !== $fiscal
        || !in_array($response['status'] ?? null, $validStates, true)
        || !is_bool($response['smtp_accepted'] ?? null)
        || ($response['smtp_accepted'] !== ($response['status'] === 'SENT'))
        || ($status === 200) !== $response['smtp_accepted']
        || !is_bool($response['idempotency_reused'] ?? null)
        || !is_string($response['uuid_notification'] ?? null)
        || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/Di', $response['uuid_notification']) !== 1
    ) {
        throw new RuntimeException('UC049 unexpected SIF QA response', 502);
    }
    http_response_code($status);
    echo json_encode([
        'ok' => true,
        'uuid_notification' => $response['uuid_notification'],
        'status' => $response['status'],
        'smtp_accepted' => $response['smtp_accepted'],
        'idempotency_reused' => $response['idempotency_reused'],
        'delivery_scope' => $scope,
        'real_recipient_authorized' => $fiscal,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    $status = (int) $e->getCode();
    if (!in_array($status, [401, 403, 409, 413, 415, 422], true)) {
        $status = 502;
    }
    http_response_code($status);
    echo json_encode(['ok' => false, 'status' => 'UC049_QA_SEND_UNAVAILABLE']);
} finally {
    LegacyInvoiceReadContext::persist($user, $intranet);
}

