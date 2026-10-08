<?php

$root = dirname(__DIR__, 2);
chdir($root);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$uc080Enabled = filter_var(
    getenv('SIF_UC080_DOCUMENT_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);

if (!$uc080Enabled) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'SIF document delivery is disabled']);
    return;
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    return;
}

require_once $root . '/LegacyInvoiceReadContext.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/SifAuthenticatedActor.php';
require_once $root . '/SifInternalDocumentClient.php';

$usuariObject = null;
$intranetObject = null;

try {
    [$usuariObject, $intranetObject] = LegacyInvoiceReadContext::open();
    LegacyInvoiceMutationAuthorization::assertSameOrigin(true);
    [$actorId, $roles] = SifAuthenticatedActor::fromUser($usuariObject);

    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody === false ? '' : $rawBody, true);
    if (!is_array($payload)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
        return;
    }

    $documentId = (int) ($payload['document_id'] ?? 0);
    if ($documentId <= 0) {
        http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Invalid document id']);
        return;
    }

    $response = (new SifInternalDocumentClient())->download(
        $actorId,
        $roles,
        $documentId
    );

    $status = (int) ($response['status'] ?? 0);
    $headers = is_array($response['headers'] ?? null) ? $response['headers'] : [];
    $bytes = (string) ($response['bytes'] ?? '');

    if ($status !== 200) {
        header('Content-Type: application/json; charset=utf-8');

        if ($status === 403) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Document access denied']);
            return;
        }

        if ($status === 404) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Document not found']);
            return;
        }

        if ($status === 409) {
            http_response_code(409);
            echo json_encode(['ok' => false, 'error' => 'Document integrity check failed']);
            return;
        }

        if ($status === 503) {
            http_response_code(503);
            echo json_encode(['ok' => false, 'error' => 'Document unavailable']);
            return;
        }

        http_response_code(502);
        echo json_encode(['ok' => false, 'error' => 'SIF document service unavailable']);
        return;
    }

    $contentType = strtolower(trim((string) ($headers['content-type'] ?? 'application/octet-stream')));
    if (!str_starts_with($contentType, 'application/pdf')
        && !str_starts_with($contentType, 'application/xml')
        && !str_starts_with($contentType, 'image/png')
        && $contentType !== 'application/octet-stream') {
        $contentType = 'application/octet-stream';
    }

    $documentType = strtoupper(trim((string) ($headers['x-sif-document-type'] ?? 'BIN')));
    $extension = $documentType === 'PDF' ? 'pdf' : ($documentType === 'XML' ? 'xml' : ($documentType === 'QR' ? 'png' : 'bin'));
    $filename = 'factura-document-' . $documentId . '.' . $extension;
    $upstreamDisposition = trim((string) ($headers['content-disposition'] ?? ''));
    if ($upstreamDisposition !== ''
        && preg_match('/filename="?([^";]+)"?/i', $upstreamDisposition, $matches) === 1) {
        $candidate = preg_replace('/[^A-Za-z0-9._-]+/', '-', basename((string) $matches[1]));
        if (is_string($candidate) && $candidate !== '' && strlen($candidate) <= 180) {
            $filename = $candidate;
        }
    }

    http_response_code(200);
    header('Content-Type: ' . $contentType);
    header('Content-Length: ' . strlen($bytes));
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: private, no-store, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    echo $bytes;
} catch (Throwable $exception) {
    $code = (int) $exception->getCode();
    $status = $code >= 400 && $code <= 599 ? $code : 500;
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'error' => $status >= 500 ? 'SIF document proxy failed' : $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    LegacyInvoiceReadContext::persist($usuariObject, $intranetObject);
}
