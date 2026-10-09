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
