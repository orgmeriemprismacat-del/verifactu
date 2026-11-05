<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
require_once dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2) . '/InvoiceTreatmentReviewRuntime.php';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        throw new RuntimeException('Method not allowed', 405);
    }
    [$actor, $roles] = InvoiceTreatmentReviewRuntime::authorize(true);
    $type = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
    if ($type !== 'application/json') throw new InvalidArgumentException('JSON required', 415);
    $body = file_get_contents('php://input', false, null, 0, 1025);
    if (!is_string($body) || strlen($body) > 1024) throw new InvalidArgumentException('Request too large', 413);
    try { $payload = json_decode($body, true, 8, JSON_THROW_ON_ERROR); }
    catch (JsonException) { throw new InvalidArgumentException('Invalid JSON', 422); }
    if (!is_array($payload) || array_is_list($payload)) throw new InvalidArgumentException('Object required', 422);
    $result = InvoiceTreatmentReview::lookup($payload,
        static fn (string $uuid): array => InvoiceTreatmentReviewRuntime::view($actor, $roles, $uuid),
        static fn (string $number): array => InvoiceTreatmentReviewRuntime::search($actor, $roles, $number));
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    [$status, $result] = InvoiceTreatmentReviewRuntime::error($error);
    http_response_code($status);
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
}
