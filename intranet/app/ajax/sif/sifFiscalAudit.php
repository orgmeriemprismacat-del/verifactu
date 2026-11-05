<?php

declare(strict_types=1);

$root = dirname((dirname(__DIR__, 3) . '/ajax/sif'), 2);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
$context = null;
$failure = null;
$response = null;
$accessCommand = false;
$accessRevision = null;
try {
    require_once $root . '/SifFiscalAuditRuntimeGate.php';
    SifFiscalAuditRuntimeGate::assertEnabled();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        throw new RuntimeException('POST required', 405);
    }
    if (strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0])) !== 'application/json') {
        throw new RuntimeException('JSON required', 415);
    }
    SifFiscalAuditRuntimeGate::assertSameOrigin($_SERVER);
    require_once $root . '/SifFiscalAuditAccess.php';
    require_once $root . '/IntranetMutationCsrf.php';
    require_once $root . '/SifFiscalAuditClient.php';
    $context = SifFiscalAuditAccess::open();
    IntranetMutationCsrf::assertValid(SifFiscalAuditRuntimeGate::CSRF_SCOPE, $_SERVER);
    $raw = file_get_contents('php://input', false, null, 0, 8193);
    if (!is_string($raw) || strlen($raw) > 8192) throw new RuntimeException('Request too large', 413);
    try { $payload = json_decode($raw, true, 16, JSON_THROW_ON_ERROR); }
    catch (JsonException) { throw new RuntimeException('Invalid query object', 422); }
    if (is_array($payload) && !array_key_exists('action', $payload) && strlen($raw) > 1024) {
        throw new RuntimeException('Request too large', 413);
    }
    $action = is_array($payload) ? ($payload['action'] ?? null) : null;
    if (in_array($action, ['access_bind', 'access_clear'], true)) {
        $accessCommand = true;
        SifFiscalAuditRuntimeGate::assertGrantsEnabled();
        $expected = $action === 'access_bind' ? ['action', 'grant_id', 'token', 'access_revision'] : ['action', 'access_revision'];
        if (!is_array($payload) || array_diff(array_keys($payload), $expected) !== []
            || array_diff($expected, array_keys($payload)) !== []) throw new RuntimeException('Invalid access command', 422);
        SifFiscalAuditGrantSession::assertRevisionShape($payload['access_revision']);
        if ($action === 'access_clear') {
            SifFiscalAuditGrantSession::clear($context['actor_id']);
            $response = ['ok' => true, 'data' => ['contract_version' => 'uc035.access.v1',
                'operation' => 'access_clear', 'bound' => false]];
        } else {
            if (!$context['can_auditor']) throw new RuntimeException('Auditor role is required', 403);
            $access = SifFiscalAuditGrantSession::normalize(['grant_id' => $payload['grant_id'], 'token' => $payload['token']]);
            // Retain the canonical session lock during this bounded validation only.
            // Clear/logout cannot be overtaken by a late bind that reinstalls credentials.
            SifFiscalAuditGrantSession::beginBind($context['actor_id'], $payload['access_revision']);
            $checked = (new SifFiscalAuditClient(timeout: 10))->request($context['actor_id'], $context['roles'],
                ['action' => 'search', 'filters' => (object) [], 'limit' => 1], $access);
            SifFiscalAuditGrantSession::bind($context['actor_id'], $access, $checked['data']['scope']);
            $response = ['ok' => true, 'data' => ['contract_version' => 'uc035.access.v1', 'operation' => 'access_bind',
                'scope' => $checked['data']['scope'], 'audit_event_uuid' => $checked['data']['audit_event_uuid']]];
        }
    } else {
        $payload = SifFiscalAuditClient::normalizeRequest($payload);
        $access = SifFiscalAuditGrantSession::read($context['actor_id']);
        if ($access === null && !$context['can_internal']) throw new RuntimeException('Temporary access must be connected', 403);
        if ($access !== null && !$context['can_auditor']) throw new RuntimeException('Temporary auditor role unavailable', 403);
        // Flush refreshed session/CSRF state and release its lock before a bounded SIF read.
        SifFiscalAuditAccess::persist($context);
        $actor = $context['actor_id'];
        $roles = $context['roles'];
        $context = null;
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        $response = (new SifFiscalAuditClient(timeout: isset($payload['action']) ? 30 : 10))->request($actor, $roles, $payload, $access);
    }
} catch (Throwable $error) {
    $failure = $error;
} finally {
    if ($context !== null) {
        try {
            if ($accessCommand) $accessRevision = SifFiscalAuditGrantSession::revision($context['actor_id']);
            SifFiscalAuditAccess::persist($context);
        } catch (Throwable $error) { $failure = $error; }
    }
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
}
if ($failure !== null) {
    [$status, $response] = class_exists(SifFiscalAuditRuntimeGate::class, false)
        ? SifFiscalAuditRuntimeGate::error($failure)
        : [503, ['ok' => false, 'error_code' => 'UC035_READ_UNAVAILABLE', 'error' => 'Consulta fiscal no disponible.']];
    http_response_code($status);
} else {
    http_response_code(200);
}
if ($accessRevision !== null) $response['access_revision'] = $accessRevision;
echo json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
