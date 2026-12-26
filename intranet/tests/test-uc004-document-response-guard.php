<?php

declare(strict_types=1);

require dirname(__DIR__) . '/SifUc004DocumentResponseGuard.php';

// Unit tests without DB, session, HTTP or server secrets.
$uuid = '11111111-1111-4111-8111-111111111111';
$other = '22222222-2222-4222-8222-222222222222';
$statusHeaders = ['content-type' => 'application/json; charset=utf-8'];
$pdfHeaders = [
    'content-type' => 'application/pdf',
    'x-sif-invoice-uuid' => $uuid,
    'x-sif-document-type' => 'PDF',
];
$pdf = "%PDF-1.7\n1 0 obj\n<< /Type /Catalog >>\nendobj\n";
$tests = [
    'status correct UUID and JSON accepted' => static function () use ($uuid, $statusHeaders): void {
        SifUc004DocumentResponseGuard::assertStatusPayload(
            ['ok' => true, 'uuid_factura' => $uuid, 'document_status' => 'PENDING',
                'download_available' => false, 'document_id' => null],
            $statusHeaders,
            $uuid
        );
    },
    'status wrong UUID returns 409' => static function () use ($uuid, $other, $statusHeaders): void {
        try {
            SifUc004DocumentResponseGuard::assertStatusPayload(
                ['ok' => true, 'uuid_factura' => $other],
                $statusHeaders, $uuid
            );
        } catch (RuntimeException $error) {
            if ($error->getCode() === 409) return;
        }
        throw new RuntimeException('Expected 409 for mismatched status UUID');
    },
    'status invalid content type returns 502' => static function () use ($uuid): void {
        try {
            SifUc004DocumentResponseGuard::assertStatusPayload(
                ['ok' => true, 'uuid_factura' => $uuid],
                ['content-type' => 'text/html'], $uuid
            );
        } catch (RuntimeException $error) {
            if ($error->getCode() === 502) return;
        }
        throw new RuntimeException('Expected 502 for non-JSON status');
    },
    'status ok false returns 502' => static function () use ($uuid, $statusHeaders): void {
        try {
            SifUc004DocumentResponseGuard::assertStatusPayload(
                ['ok' => false, 'uuid_factura' => $uuid], $statusHeaders, $uuid
            );
        } catch (RuntimeException $error) {
            if ($error->getCode() === 502) return;
        }
        throw new RuntimeException('Expected 502 for malformed 200 status');
    },
    'status READY with integer PDF document ID accepted' => static function () use ($uuid, $statusHeaders): void {
        SifUc004DocumentResponseGuard::assertStatusPayload([
            'ok' => true, 'uuid_factura' => $uuid, 'document_status' => 'READY',
            'download_available' => true, 'document_id' => 12,
        ], $statusHeaders, $uuid);
    },
    'status non-ready unavailable with null ID accepted' => static function () use ($uuid, $statusHeaders): void {
        foreach (['PENDING', 'FAILED', 'ERROR', 'NOT_ENQUEUED'] as $status) {
            SifUc004DocumentResponseGuard::assertStatusPayload([
                'ok' => true, 'uuid_factura' => $uuid, 'document_status' => $status,
                'download_available' => false, 'document_id' => null,
            ], $statusHeaders, $uuid);
        }
    },
    'status malformed READY IDs fail closed with 502' => static function () use ($uuid, $statusHeaders): void {
        foreach (['12', '1bad', 0, -1, 1.5, PHP_INT_MAX, null, true] as $id) {
            $payload = [
                'ok' => true, 'uuid_factura' => $uuid, 'document_status' => 'READY',
                'download_available' => true, 'document_id' => $id,
            ];
            try {
                SifUc004DocumentResponseGuard::assertStatusPayload($payload, $statusHeaders, $uuid);
            } catch (RuntimeException $error) {
                if ($error->getCode() === 502) {
                    continue;
                }
            }
            throw new RuntimeException('Expected 502 for malformed READY document ID');
        }
    },
    'status inconsistent availability fails closed with 502' => static function () use ($uuid, $statusHeaders): void {
        $base = ['ok' => true, 'uuid_factura' => $uuid,
            'document_status' => 'PENDING', 'download_available' => false, 'document_id' => null];
        foreach ([
            ['document_status' => 'READY', 'download_available' => false, 'document_id' => 12],
            ['document_status' => 'PENDING', 'download_available' => true, 'document_id' => 12],
            ['document_status' => 'ERROR', 'download_available' => false, 'document_id' => 12],
            ['document_status' => 'READY', 'download_available' => true, 'document_id' => null],
            ['document_status' => 'PENDING', 'download_available' => 'false'],
            ['document_status' => ' READY'],
            ['document_status' => []],
            ['document_status' => ''],
        ] as $patch) {
            try {
                SifUc004DocumentResponseGuard::assertStatusPayload(
                    array_replace($base, $patch), $statusHeaders, $uuid
                );
            } catch (RuntimeException $error) {
                if ($error->getCode() === 502) {
                    continue;
                }
            }
            throw new RuntimeException('Expected 502 for inconsistent document status');
        }
    },
    'bridge enforces status and PDF checks' => static function (): void {
        $bridge = file_get_contents(dirname(__DIR__) . '/app/ajax/alumnes/sifFacturaAbansPagarDocument.php');
        if (!is_string($bridge)
            || !str_contains($bridge, 'SifUc004DocumentResponseGuard::assertStatusPayload(')
            || !str_contains($bridge, 'SifUc004DocumentResponseGuard::assertPdf(')
        ) {
            throw new RuntimeException('Document proxy must validate both status and binary PDF');
        }
    },
    'bridge has no permissive missing MIME fallback' => static function (): void {
        $bridge = file_get_contents(dirname(__DIR__) . '/app/ajax/alumnes/sifFacturaAbansPagarDocument.php');
        if (!is_string($bridge) || str_contains($bridge, "['content-type'] ?? 'application/pdf'")) {
            throw new RuntimeException('Missing PDF Content-Type must never default to application/pdf');
        }
    },
    'bridge rejects permissive PHP document_id casts' => static function (): void {
        $bridge = file_get_contents(dirname(__DIR__) . '/app/ajax/alumnes/sifFacturaAbansPagarDocument.php');
        if (!is_string($bridge)
            || !str_contains($bridge, 'is_int($rawDocumentId)')
            || !str_contains($bridge, 'FILTER_VALIDATE_INT')
            || str_contains($bridge, '(int) ($payload[\'document_id\'] ?? 0)')
        ) {
            throw new RuntimeException('Document proxy must reject booleans, arrays and numeric prefixes');
        }
    },
    'bridge validates UUID and action scalar types' => static function (): void {
        $bridge = file_get_contents(dirname(__DIR__) . '/app/ajax/alumnes/sifFacturaAbansPagarDocument.php');
        if (!is_string($bridge)
            || !str_contains($bridge, 'is_string($payload[\'action\'] ?? null)')
            || !str_contains($bridge, 'is_string($payload[\'uuid_factura\'] ?? null)')
        ) {
            throw new RuntimeException('Document proxy must reject non-string action/UUID fields');
        }
    },
    'bridge maps SIF redirects to 502' => static function (): void {
        $bridge = file_get_contents(dirname(__DIR__) . '/app/ajax/alumnes/sifFacturaAbansPagarDocument.php');
        if (!is_string($bridge)
            || !str_contains($bridge, '$status !== 200 && ($status < 400 || $status > 499)')
        ) {
            throw new RuntimeException('SIF redirects must not propagate to browser from status proxy');
        }
    },
    'valid current fiscal PDF accepted' => static function () use ($uuid, $pdfHeaders, $pdf): void {
        SifUc004DocumentResponseGuard::assertPdf($pdfHeaders, $pdf, $uuid);
    },
    'PDF wrong invoice UUID returns 409' => static function () use ($other, $pdfHeaders, $pdf): void {
        try {
            SifUc004DocumentResponseGuard::assertPdf($pdfHeaders, $pdf, $other);
        } catch (RuntimeException $error) {
            if ($error->getCode() === 409) return;
        }
        throw new RuntimeException('Expected 409 for wrong PDF UUID');
    },
    'PDF missing Content-Type returns 502' => static function () use ($uuid, $pdfHeaders, $pdf): void {
        $headers = $pdfHeaders;
        unset($headers['content-type']);
        try {
            SifUc004DocumentResponseGuard::assertPdf($headers, $pdf, $uuid);
        } catch (RuntimeException $error) {
            if ($error->getCode() === 502) return;
        }
        throw new RuntimeException('Expected 502 for missing PDF media type');
    },
    'PDF missing fiscal document type returns 502' => static function () use ($uuid, $pdfHeaders, $pdf): void {
        $headers = $pdfHeaders;
        unset($headers['x-sif-document-type']);
        try {
            SifUc004DocumentResponseGuard::assertPdf($headers, $pdf, $uuid);
        } catch (RuntimeException $error) {
            if ($error->getCode() === 502) return;
        }
        throw new RuntimeException('Expected 502 for missing fiscal PDF type');
    },
    'HTML bytes disguised as PDF return 502' => static function () use ($uuid, $pdfHeaders): void {
        try {
            SifUc004DocumentResponseGuard::assertPdf(
                $pdfHeaders, '<html>Internal server error</html>', $uuid
            );
        } catch (RuntimeException $error) {
            if ($error->getCode() === 502) return;
        }
        throw new RuntimeException('Expected 502 for HTML bytes');
    },
];

foreach ($tests as $name => $test) {
    try {
        $test();
        echo '[PASS] ' . $name . PHP_EOL;
    } catch (Throwable $error) {
        fwrite(STDERR, '[FAIL] ' . $name . ': ' . $error->getMessage() . PHP_EOL);
        exit(1);
    }
}
echo count($tests) . " UC-004 P06 proxy response guard tests passed (no HTTP/MySQL)\n";
