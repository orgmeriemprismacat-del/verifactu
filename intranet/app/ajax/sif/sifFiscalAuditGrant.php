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
try {
    require_once $root . '/SifFiscalAuditRuntimeGate.php';
    SifFiscalAuditRuntimeGate::assertGrantsEnabled();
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
    require_once $root . '/SifFiscalAuditGrantClient.php';
    $context = SifFiscalAuditAccess::open(true);
    IntranetMutationCsrf::assertValid(SifFiscalAuditRuntimeGate::GRANT_CSRF_SCOPE, $_SERVER);
    $raw = file_get_contents('php://input', false, null, 0, 8193);
    if (!is_string($raw) || strlen($raw) > 8192) throw new RuntimeException('Request too large', 413);
    try { $payload = json_decode($raw, true, 16, JSON_THROW_ON_ERROR); }
    catch (JsonException) { throw new RuntimeException('Invalid grant object', 422); }
    $payload = SifFiscalAuditGrantClient::normalizeRequest($payload);
    $identity = null;
    if ($payload['action'] === 'create') {
        require_once $root . '/SifFiscalAuditBeneficiaryLookup.php';
        $identity = SifFiscalAuditBeneficiaryLookup::find($payload['beneficiary_actor_id']);
    }
    SifFiscalAuditAccess::persist($context);
    $actor = $context['actor_id']; $roles = $context['roles'];
    $context = null;
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $response = (new SifFiscalAuditGrantClient())->request($actor, $roles, $payload, $identity);
} catch (Throwable $error) {
    $failure = $error;
} finally {
    if ($context !== null) {
        try { SifFiscalAuditAccess::persist($context); } catch (Throwable $error) { $failure = $error; }
    }
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
}
if ($failure !== null) {
    [$status, $response] = class_exists(SifFiscalAuditRuntimeGate::class, false)
        ? SifFiscalAuditRuntimeGate::error($failure)
        : [503, ['ok' => false, 'error_code' => 'UC035_READ_UNAVAILABLE', 'error' => 'Accés temporal no disponible.']];
    http_response_code($status);
} else {
    http_response_code(200);
}
echo json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
