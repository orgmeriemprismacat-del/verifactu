<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
$context = null;
$failure = null;
$response = null;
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
    require_once $root . '/SifAeatAccess.php';
    require_once $root . '/IntranetMutationCsrf.php';
    require_once $root . '/SifFiscalAuditClient.php';
    $context = SifAeatAccess::open();
    IntranetMutationCsrf::assertValid(SifFiscalAuditRuntimeGate::CSRF_SCOPE, $_SERVER);
    $raw = file_get_contents('php://input', false, null, 0, 8193);
    if (!is_string($raw) || strlen($raw) > 8192) throw new RuntimeException('Request too large', 413);
    try { $payload = json_decode($raw, true, 16, JSON_THROW_ON_ERROR); }
    catch (JsonException) { throw new RuntimeException('Invalid query object', 422); }
    if (is_array($payload) && !array_key_exists('action', $payload) && strlen($raw) > 1024) {
        throw new RuntimeException('Request too large', 413);
    }
    $payload = SifFiscalAuditClient::normalizeRequest($payload);
    // Flush refreshed session/CSRF state and release its lock before a bounded SIF read.
    SifAeatAccess::persist($context);
    $actor = $context['actor_id'];
    $roles = $context['roles'];
    $context = null;
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $response = (new SifFiscalAuditClient(timeout: isset($payload['action']) ? 30 : 10))->request($actor, $roles, $payload);
} catch (Throwable $error) {
    $failure = $error;
} finally {
    if ($context !== null) {
        try { SifAeatAccess::persist($context); } catch (Throwable $error) { $failure = $error; }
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
echo json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
