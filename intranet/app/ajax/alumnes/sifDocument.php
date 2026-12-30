<?php

$root = dirname(__DIR__, 3);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$uc080Enabled = getenv('SIF_UC080_DOCUMENT_ENABLED') === '1';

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

require_once $root . '/app/SifInvoiceReadContext.php';
require_once $root . '/app/Uc001ReadChannelGate.php';
require_once $root . '/app/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/app/SifAuthenticatedActor.php';
require_once $root . '/app/SifInternalDocumentClient.php';

$contextReference = null;
$contextStage = 'CONTEXT_READ';
try {
    Uc001ReadChannelGate::assertReady('SIF_UC080_DOCUMENT_ENABLED');
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    $rawBody = file_get_contents('php://input', false, null, 0, 131073);
    if (is_string($rawBody) && strlen($rawBody) > 131072) throw new RuntimeException('Request body too large', 413);
    $payload = json_decode($rawBody === false ? '' : $rawBody, true);
    // Ordinary Factures consumers retain their original ACL. Contextual
    // requests also prove their current selection, ACL and CSRF.
    $enrollmentContextual = is_array($payload) && array_key_exists('enrollment_context', $payload);
    $caseContextual = is_array($payload) && array_key_exists('case_context', $payload);
    if ($enrollmentContextual && $caseContextual) throw new RuntimeException('Ambiguous document context',422);
    $contextual = $enrollmentContextual || $caseContextual;
    if ($contextual) {
        $contextReference = bin2hex(random_bytes(8));
        header('X-Intra-Invoice-Reference: ' . $contextReference);
    } else [$actorId, $roles] = SifInvoiceReadContext::authenticate();
    if (!is_array($payload)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
        return;
    }

    $id = $payload['document_id'] ?? null;
    if ((!is_int($id) && !is_string($id)) || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id) !== 1
        || strlen((string) $id) === 10 && strcmp((string) $id, '2147483647') > 0) {
        http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Invalid document id']);
        return;
    }
    $documentId = (int) $id;
    $context = null;
    if ($caseContextual) {
        require_once $root . '/app/PendingRefundCaseInvoice.php';
        $context = PendingRefundCaseInvoice::authorizePdf($payload, $documentId);
        [$actorId, $roles] = $context['actor'];
    } elseif ($enrollmentContextual) {
        require_once $root . '/app/IntranetEnrollmentInvoicePdfContext.php';
        $context = IntranetEnrollmentInvoicePdfContext::authorize($payload, $documentId);
        [$actorId, $roles] = $context['actor'];
    }

    $contextStage = 'PAY_DOCUMENT';
    $response = (new SifInternalDocumentClient())->download(
        $actorId,
        $roles,
        $documentId
    );

    $status = (int) ($response['status'] ?? 0);
    $headers = is_array($response['headers'] ?? null) ? $response['headers'] : [];
    $bytes = (string) ($response['bytes'] ?? '');

    if ($status !== 200) {
        if ($contextReference !== null) error_log('INTRA_CONTEXT_INVOICE_PDF_FAIL stage=PAY_DOCUMENT status=' . $status . ' reference=' . $contextReference);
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

    // DEC-UC078-FORMATS-2026-10-16-01: recipient delivery is exclusively
    // a fiscal PDF with its QR embedded. Do not trust a READY metadata row,
    // Accept header or the upstream policy alone to authorize XML/QR/BIN.
    $contextStage = 'PDF_ENVELOPE';
    $contentType = strtolower(trim(explode(';', (string) ($headers['content-type'] ?? ''))[0]));
    $documentType = $headers['x-sif-document-type'] ?? null;
    $returnedId = $headers['x-sif-document-id'] ?? null;
    if ($contentType !== 'application/pdf'
        || !is_string($documentType) || strtoupper($documentType) !== 'PDF'
        || (string) $returnedId !== (string) $documentId) {
        throw new RuntimeException('Unexpected fiscal PDF response', 502);
    }
    if ($bytes === '' || strlen($bytes) > 20971520) throw new RuntimeException('Invalid document response size', 502);

    // UC-080 defense in depth: headers from PAY alone cannot prove that its
    // response bytes are PDF. Do not hand mismatched or synthetic content to
    // a browser even if MIME, type and document ID claim a valid PDF.
    // Authoritative custody/hash/audit remain on PAY (UC-078/080).
    if (!str_starts_with($bytes, '%PDF-')
        || preg_match('/%%EOF[ \\t\\r\\n]*\\z/', $bytes) !== 1) {
        // The PAY producer already validates the closing marker. Repeat this
        // check at the browser proxy: a truncated/mislabeled upstream body
        // must not escape as a seemingly complete fiscal invoice.
        throw new RuntimeException('Invalid fiscal PDF envelope', 502);
    }

    $filename = 'factura-document-' . $documentId . '.pdf';
    $upstreamDisposition = trim((string) ($headers['content-disposition'] ?? ''));
    if ($upstreamDisposition !== ''
        && preg_match('/filename="?([^";]+)"?/i', $upstreamDisposition, $matches) === 1) {
        $candidate = preg_replace('/[^A-Za-z0-9._-]+/', '-', basename((string) $matches[1]));
        if (is_string($candidate) && strlen($candidate) <= 180
            && preg_match('/^[A-Za-z0-9._-]+\.pdf$/iD', $candidate) === 1) {
            $filename = $candidate;
        }
    }

    if ($context !== null) {
        // Re-read the same ACL, exact WEB enrollment and SIF document selection
        // after transport. An identity, permission or fiscal membership change
        // during the signed download must not release bytes.
        $contextStage = 'CONTEXT_RECHECK';
        $after = $caseContextual
            ? PendingRefundCaseInvoice::authorizePdf($payload, $documentId)
            : IntranetEnrollmentInvoicePdfContext::authorize($payload, $documentId);
        if ($after !== $context) throw new RuntimeException('Ha canviat el context de la factura. Actualitza les factures.',409);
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
    if ($contextReference !== null) {
        error_log('INTRA_CONTEXT_INVOICE_PDF_FAIL stage=' . $contextStage . ' status=' . $status
            . ' class=' . get_class($exception) . ' reference=' . $contextReference);
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'error' => $status >= 500 ? 'SIF document proxy failed' : $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
