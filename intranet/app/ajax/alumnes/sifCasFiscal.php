<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
require_once dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2) . '/InvoiceFiscalCaseAccess.php';
require_once dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2) . '/InvoiceFiscalCaseRequest.php';

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        throw new RuntimeException('Fiscal command requires POST', 405);
    }
    $type = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
    if ($type !== 'application/json') throw new InvalidArgumentException('JSON required', 415);
    $body = file_get_contents('php://input', false, null, 0, InvoiceFiscalCaseRequest::MAX_BODY_BYTES + 1);
    if (!is_string($body) || strlen($body) > InvoiceFiscalCaseRequest::MAX_BODY_BYTES) {
        throw new InvalidArgumentException('Fiscal request too large', 413);
    }
    [$actor, $roles] = InvoiceFiscalCaseAccess::authorize();
    try { $payload = json_decode($body, false, 32, JSON_THROW_ON_ERROR); }
    catch (JsonException $error) { throw new InvalidArgumentException('Invalid fiscal JSON', 422); }
    if (!$payload instanceof stdClass) throw new InvalidArgumentException('Fiscal object required', 422);
    $request = InvoiceFiscalCaseRequest::normalize($payload);
    $response = (new InvoiceFiscalCaseClient())->request($actor, $roles, $request);
    $status = $response['_http_status'] ?? 0;
    unset($response['_http_status']);
    if (!is_int($status) || $status < 200 || $status >= 300 || ($response['ok'] ?? null) !== true) {
        throw new RuntimeException('Canonical fiscal command failed', in_array($status, [400, 401, 403, 404, 409, 413, 415, 422, 429], true) ? $status : 502);
    }
    http_response_code($status);
    echo json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    [$status, $response] = InvoiceFiscalCaseAccess::error($error);
    http_response_code($status);
    echo json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
}
