<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Content-Type: application/json; charset=utf-8');

require_once dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2) . '/Uc001HistoricalDocumentRuntime.php';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        throw new RuntimeException('Method not allowed', 405);
    }
    [$actor, $roles] = Uc001HistoricalDocumentRuntime::authorize(true);
    $body = file_get_contents('php://input', false, null, 0, 4097);
    if (!is_string($body) || strlen($body) > 4096) {
        throw new RuntimeException('Request too large', 413);
    }
    $payload = json_decode($body, true);
    if (!is_array($payload) || array_is_list($payload)
        || !in_array($payload['action'] ?? null, ['find', 'download'], true)) {
        throw new InvalidArgumentException('Invalid request', 422);
    }
    $allowed = $payload['action'] === 'find' ? ['action', 'number'] : ['action', 'number', 'document_id'];
    if (array_diff(array_keys($payload), $allowed) !== []) {
        throw new InvalidArgumentException('Unknown field', 422);
    }
    $reader = Uc001HistoricalDocumentRuntime::reader($actor, $roles);
    if ($payload['action'] === 'find') {
        $result = $reader->find($payload['number'] ?? null);
        unset($result['_uuid']);
        echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    } else {
        $result = $reader->download($payload['number'] ?? null, $payload['document_id'] ?? null);
        header('Content-Type: application/pdf');
        header('Content-Length: ' . strlen($result['bytes']));
        header('Content-Disposition: attachment; filename="' . $result['filename'] . '"');
        echo $result['bytes'];
    }
} catch (Throwable $error) {
    [$status, $response] = Uc001HistoricalDocumentRuntime::error($error);
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}
