<?php

/**
 * UC-004: validates the response boundary from signed SIF to intranet.
 * This is deliberately independent of sessions and storage so it can be
 * unit-tested without network or MySQL.
 */
final class SifUc004DocumentResponseGuard
{
    public static function assertStatusPayload(array $payload, array $headers, string $requestedUuid): void
    {
        $contentType = strtolower(trim((string) ($headers['content-type'] ?? '')));
        if (!preg_match('~^application/json(?:\s*;|$)~', $contentType)) {
            throw new RuntimeException('Invalid SIF UC-004 status content type', 502);
        }

        if (($payload['ok'] ?? null) !== true) {
            throw new RuntimeException('Invalid SIF UC-004 document status response', 502);
        }

        self::assertInvoiceUuid($payload['uuid_factura'] ?? null, $requestedUuid);

        // A 200 status is trusted by the browser to enable PDF download.
        // Only the SIF's canonical projection (READY + positive integer ID)
        // may expose a document; all other statuses must fail closed.
        $status = $payload['document_status'] ?? null;
        $available = $payload['download_available'] ?? null;
        $documentId = $payload['document_id'] ?? null;
        if (!is_string($status) || $status === '' || trim($status) !== $status
            || !is_bool($available)
        ) {
            throw new RuntimeException('Invalid SIF UC-004 document status fields', 502);
        }
        if ($status === 'READY') {
            if ($available !== true || !is_int($documentId)
                || $documentId <= 0 || $documentId > 9007199254740991
            ) {
                throw new RuntimeException('Invalid SIF UC-004 ready PDF state', 502);
            }
        } elseif ($available !== false || $documentId !== null) {
            throw new RuntimeException('Invalid SIF UC-004 unavailable PDF state', 502);
        }
    }

    public static function assertLookupPayload(array $payload, array $headers, string $number): void
    {
        if (($payload['num_visible'] ?? null) !== $number || ($payload['recovered_result'] ?? null) !== true
            || !is_string($payload['uuid_factura'] ?? null)) {
            throw new RuntimeException('SIF UC004 fiscal number mismatch', 409);
        }
        self::assertStatusPayload($payload, $headers, $payload['uuid_factura']);
    }

    public static function assertPdf(array $headers, string $bytes, string $requestedUuid): void
    {
        self::assertInvoiceUuid($headers['x-sif-invoice-uuid'] ?? null, $requestedUuid);

        $type = strtolower(trim((string) ($headers['content-type'] ?? '')));
        if (!preg_match('~^application/pdf(?:\s*;|$)~', $type)) {
            throw new RuntimeException('SIF UC-004 did not return PDF media type', 502);
        }

        if (strtoupper(trim((string) ($headers['x-sif-document-type'] ?? ''))) !== 'PDF') {
            throw new RuntimeException('SIF UC-004 did not return the fiscal PDF document type', 502);
        }

        // The private store already verifies the persisted SHA-256. Check
        // the format too; a 200 HTML/error payload must never be downloaded as PDF.
        if (preg_match('/^%PDF-[0-9]\.[0-9]/', $bytes) !== 1) {
            throw new RuntimeException('SIF UC-004 returned invalid PDF bytes', 502);
        }
    }

    private static function assertInvoiceUuid(mixed $actual, string $requestedUuid): void
    {
        $canonicalActual = is_string($actual) ? strtolower(trim($actual)) : '';
        $canonicalRequested = strtolower(trim($requestedUuid));
        if (preg_match(
            '/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',
            $canonicalActual
        ) !== 1 || !hash_equals($canonicalRequested, $canonicalActual)) {
            throw new RuntimeException('SIF UC-004 invoice UUID mismatch', 409);
        }
    }
}
