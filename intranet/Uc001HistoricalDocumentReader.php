<?php

declare(strict_types=1);

/** Read existing historical PDFs through the signed SIF clients; never render or import. */
final class Uc001HistoricalDocumentReader
{
    public function __construct(
        private Closure $search,
        private Closure $view,
        private Closure $fetchDocument
    ) {
    }

    public function find(mixed $number): array
    {
        $number = self::number($number);
        $matches = ($this->search)(['num_visible' => $number], 2);
        self::successful($matches);
        if (!is_array($matches['results'] ?? null) || !array_is_list($matches['results'])
            || !is_int($matches['count'] ?? null)
            || $matches['count'] !== count($matches['results'])
            || !is_bool($matches['has_more'] ?? null)) {
            throw new RuntimeException('Incomplete invoice search', 502);
        }
        if ($matches['has_more'] || $matches['count'] > 1) {
            throw new RuntimeException('Ambiguous invoice number', 409);
        }
        if ($matches['count'] === 0) {
            throw new RuntimeException('Historical invoice not found', 404);
        }
        $uuid = self::historicalInvoice($matches['results'][0], $number);
        $view = ($this->view)($uuid);
        self::successful($view);
        if (self::historicalInvoice($view['invoice'] ?? null, $number) !== $uuid
            || !is_array($view['documents'] ?? null) || !array_is_list($view['documents'])
            || count($view['documents']) > 200) {
            throw new RuntimeException('Inconsistent invoice view', 502);
        }
        $documents = [];
        $seen = [];
        foreach ($view['documents'] as $document) {
            if (!is_array($document)
                || !is_string($document['UUID_FACTURA'] ?? null)
                || strtolower($document['UUID_FACTURA']) !== $uuid
                || !is_string($document['TIPUS'] ?? null)
                || !is_string($document['ESTAT'] ?? null)) {
                throw new RuntimeException('Inconsistent document metadata', 502);
            }
            try {
                $id = self::documentId($document['ID'] ?? null);
            } catch (InvalidArgumentException $error) {
                throw new RuntimeException('Invalid SIF document metadata', 502, $error);
            }
            if (isset($seen[$id])) {
                throw new RuntimeException('Duplicate document metadata', 502);
            }
            $seen[$id] = true;
            if ($document['TIPUS'] === 'PDF'
                && in_array($document['ESTAT'], ['CREATED', 'READY', 'ARCHIVED'], true)) {
                $documents[] = ['id' => $id, 'type' => 'PDF'];
            }
        }
        return ['ok' => true, 'invoice' => ['number' => $number], 'documents' => $documents,
            // Kept inside the server; the browser never selects an arbitrary UUID.
            '_uuid' => $uuid];
    }

    public function download(mixed $number, mixed $id): array
    {
        $id = self::documentId($id);
        // Re-resolve on every click; do not trust stale browser metadata or IDs.
        $selection = $this->find($number);
        if (!in_array($id, array_column($selection['documents'], 'id'), true)) {
            throw new RuntimeException('Document is not available for this invoice', 404);
        }
        $response = ($this->fetchDocument)($id);
        if (!is_array($response) || ($response['status'] ?? null) !== 200) {
            self::upstreamError(is_array($response) ? ($response['status'] ?? null) : null);
        }
        $headers = $response['headers'] ?? null;
        $bytes = $response['bytes'] ?? null;
        if (!is_array($headers)
            || !is_string($headers['x-sif-document-id'] ?? null)
            || $headers['x-sif-document-id'] !== (string) $id
            || ($headers['x-sif-document-type'] ?? null) !== 'PDF'
            || !is_string($headers['x-sif-invoice-uuid'] ?? null)
            || strtolower($headers['x-sif-invoice-uuid']) !== $selection['_uuid']
            || !is_string($headers['content-type'] ?? null)
            || strtolower(trim(explode(';', $headers['content-type'])[0])) !== 'application/pdf'
            || !is_string($bytes) || $bytes === '' || strlen($bytes) > 20971520
            || !is_string($headers['content-length'] ?? null)
            || !ctype_digit($headers['content-length'])
            || $headers['content-length'] !== (string) strlen($bytes)
            || !str_starts_with($bytes, '%PDF-')) {
            throw new RuntimeException('Document response does not match the selected invoice', 502);
        }
        // The SIF download service verifies the stored SHA-256 before delivery.
        // This bridge additionally verifies identity/type/size; it cannot infer a hash.
        return ['bytes' => $bytes, 'filename' => 'factura-historica-' . $id . '.pdf'];
    }

    public static function number(mixed $number): string
    {
        if (!is_string($number)) {
            throw new InvalidArgumentException('Invalid invoice number', 422);
        }
        $number = strtoupper(trim($number));
        if ($number === '' || strlen($number) > 40 || preg_match('/[\x00-\x1f\x7f]/', $number)) {
            throw new InvalidArgumentException('Invalid invoice number', 422);
        }
        return $number;
    }

    private static function documentId(mixed $id): int
    {
        if ((!is_int($id) && !is_string($id))
            || preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id) !== 1
            || (strlen((string) $id) === 10 && strcmp((string) $id, '2147483647') > 0)) {
            throw new InvalidArgumentException('Invalid document identifier', 422);
        }
        return (int) $id;
    }

    private static function historicalInvoice(mixed $invoice, string $number): string
    {
        if (!is_array($invoice) || !is_string($invoice['uuid_factura'] ?? null)
            || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/iD', $invoice['uuid_factura']) !== 1
            || ($invoice['num_visible'] ?? null) !== $number) {
            throw new RuntimeException('Inconsistent invoice identity', 502);
        }
        if (($invoice['is_historical'] ?? null) !== true
            || ($invoice['estat_factura'] ?? null) !== 'HISTORICAL'
            || ($invoice['estat_aeat'] ?? null) !== 'NO_VERIFACTU'
            || ($invoice['source_channel'] ?? null) !== 'MIGRACIO') {
            throw new RuntimeException('Invoice does not belong to historical custody', 409);
        }
        return strtolower($invoice['uuid_factura']);
    }

    private static function successful(mixed $response): void
    {
        if (!is_array($response) || ($response['_http_status'] ?? null) !== 200) {
            self::upstreamError(is_array($response) ? ($response['_http_status'] ?? null) : null);
        }
        if (($response['ok'] ?? null) !== true) {
            throw new RuntimeException('Invalid SIF response', 502);
        }
    }

    private static function upstreamError(mixed $status): never
    {
        throw new RuntimeException('SIF historical document service unavailable',
            is_int($status) && in_array($status, [403, 404, 409, 422, 503], true) ? $status : 502);
    }
}
