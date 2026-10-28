<?php

declare(strict_types=1);

// PREPARED, NOT EXECUTED in this lot: document regression remains deferred by #1376.
// Uses metadata only. It never fetches or renders PDF bytes, authenticates or opens a DB.
if (PHP_SAPI !== 'cli') { http_response_code(404); return; }
require dirname(__DIR__) . '/Uc001HistoricalDocumentReader.php';

$uuid = '11111111-1111-4111-8111-111111111111';
$invoice = ['uuid_factura' => $uuid, 'num_visible' => 'HIST-1', 'is_historical' => true,
    'estat_factura' => 'HISTORICAL', 'estat_aeat' => 'NO_VERIFACTU', 'source_channel' => 'MIGRACIO'];
$documents = [];
foreach (['CREATED', 'READY', 'ARCHIVED', 'PENDING', 'ERROR'] as $i => $state) {
    $documents[] = ['ID' => $i + 1, 'UUID_FACTURA' => $uuid, 'TIPUS' => 'PDF', 'ESTAT' => $state];
}
$documents[] = ['ID' => 6, 'UUID_FACTURA' => $uuid, 'TIPUS' => 'XML', 'ESTAT' => 'READY'];
$reader = new Uc001HistoricalDocumentReader(
    static fn (array $criteria, int $limit): array => ['_http_status' => 200, 'ok' => true,
        'results' => [$invoice], 'count' => 1, 'has_more' => false],
    static fn (string $requested): array => ['_http_status' => 200, 'ok' => true,
        'invoice' => $invoice, 'documents' => $documents],
    static function (): never { throw new RuntimeException('Document bytes must not be requested'); }
);
$selection = $reader->find('HIST-1');
if (array_column($selection['documents'], 'id') !== [2, 3]) {
    throw new RuntimeException('Only READY/ARCHIVED PDFs may be advertised as available');
}
echo "PASS: historical availability matches the authoritative READY/ARCHIVED PDF policy\n";
