<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
require_once dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2) . '/Uc030RejectedHeadAccess.php';

try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        throw new RuntimeException('Review requires POST', 405);
    }
    [$actor, $roles] = Uc030RejectedHeadAccess::authorize(true);
    $type = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
    if ($type !== 'application/json') throw new InvalidArgumentException('JSON required', 415);
    $body = file_get_contents('php://input', false, null, 0, Uc030RejectedHeadAccess::MAX_BODY_BYTES + 1);
    if (!is_string($body) || strlen($body) > Uc030RejectedHeadAccess::MAX_BODY_BYTES) {
        throw new InvalidArgumentException('Review request too large', 413);
    }
    try { $object = json_decode($body, false, 16, JSON_THROW_ON_ERROR); }
    catch (JsonException) { throw new InvalidArgumentException('Invalid review JSON', 422); }
    if (!$object instanceof stdClass) throw new InvalidArgumentException('Review object required', 422);
    $request = Uc030RejectedHeadAccess::normalize($object);
    $response = (new Uc030RejectedHeadClient())->request($actor, $roles, $request);
    $status = $response['_http_status'] ?? 0;
    unset($response['_http_status']);
    if (!is_int($status) || $status < 200 || $status >= 300 || ($response['ok'] ?? null) !== true) {
        throw new RuntimeException('Canonical review failed',
            in_array($status, [400, 401, 403, 404, 409, 413, 415, 422, 429], true) ? $status : 502);
    }
    http_response_code($status);
    echo json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    [$status, $response] = Uc030RejectedHeadAccess::error($error);
    http_response_code($status);
    echo json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
}
