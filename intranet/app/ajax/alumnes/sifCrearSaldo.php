<?php

declare(strict_types=1);
require_once dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2) . '/CreditCreationAccess.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); throw new RuntimeException('POST required', 405); }
    if (strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0])) !== 'application/json') throw new RuntimeException('JSON required', 415);
    $body = file_get_contents('php://input', false, null, 0, 16385);
    if (!is_string($body) || strlen($body) > 16384) throw new RuntimeException('Request too large', 413);
    [$actor, $roles] = CreditCreationAccess::authorize(true);
    try { $payload = json_decode($body, true, 32, JSON_THROW_ON_ERROR); }
    catch (JsonException) { throw new RuntimeException('Invalid credit JSON', 422); }
    if (!is_array($payload) || array_is_list($payload)) throw new RuntimeException('Credit object required', 422);
    // No actor/role, URL, key or amount is derived from browser metadata.
    $response = (new CreditCreationClient())->request($actor, $roles, $payload);
    $status = $response['_http_status'] ?? 0; unset($response['_http_status']);
    if (!is_int($status) || $status < 200 || $status >= 300 || ($response['ok'] ?? null) !== true) {
        throw new RuntimeException('Credit command failed', in_array($status, [401,403,404,409,413,415,422,429], true) ? $status : 502);
    }
    echo json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    [$status, $response] = CreditCreationAccess::error($e); http_response_code($status);
    echo json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
}
