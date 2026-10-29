<?php

declare(strict_types=1);

// UC-055 document publication boundary. Pure fixtures, no PDO, web, SMTP or AEAT.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceBeforePaymentDocumentProjectionService;

$service = new InvoiceBeforePaymentDocumentProjectionService();
$count = 0;
$ready = ['ID' => 42, 'TIPUS' => 'PDF', 'ESTAT' => 'READY'];
$archived = ['ID' => 42, 'TIPUS' => 'PDF', 'ESTAT' => 'ARCHIVED'];
$created = ['ID' => 42, 'TIPUS' => 'PDF', 'ESTAT' => 'CREATED'];
$error = ['ID' => 42, 'TIPUS' => 'PDF', 'ESTAT' => 'ERROR'];
$job = ['DOCUMENT_TYPE' => 'PDF', 'STATUS' => 'COMPLETED', 'FACTURA_DOCUMENT_ID' => 42];

$check = static function (string $label, array $documents, array $jobs, string $status, bool $available, ?int $id) use ($service, &$count): void {
    $actual = $service->project($documents, $jobs);
    if (($actual['document_status'] ?? null) !== $status
        || ($actual['download_available'] ?? null) !== $available
        || ($actual['document_id'] ?? null) !== $id) {
        throw new RuntimeException($label . ' returned ' . json_encode($actual));
    }
    ++$count;
};

$check('completed READY', [$ready], [$job], 'READY', true, 42);
$check('completed ARCHIVED', [$archived], [$job], 'READY', true, 42);
$check('completed CREATED must not publish', [$created], [$job], 'ERROR', false, null);
$check('completed ERROR must not publish', [$error], [$job], 'ERROR', false, null);
$check('completed missing document', [], [$job], 'ERROR', false, null);
$check('completed mismatched type', [['ID' => 42, 'TIPUS' => 'XML', 'ESTAT' => 'READY']], [$job], 'ERROR', false, null);
$check('PENDING job with READY file still blocked', [$ready], [[
    'DOCUMENT_TYPE' => 'PDF', 'STATUS' => 'PENDING', 'FACTURA_DOCUMENT_ID' => 42,
]], 'PENDING', false, null);
$check('no-job READY fallback', [$ready], [], 'READY', true, 42);
$check('no-job ARCHIVED fallback', [$archived], [], 'READY', true, 42);
$check('no-job CREATED fallback not downloadable', [$created], [], 'CREATED', false, null);
$check('no-job ERROR fallback not downloadable', [$error], [], 'ERROR', false, null);
$check('no-job no PDF', [], [], 'NOT_ENQUEUED', false, null);
$check('newer CREATED fallback supersedes older READY', [$ready, $created], [], 'CREATED', false, null);
$check('newer PENDING job supersedes completed old one', [$ready], [
    $job, ['DOCUMENT_TYPE' => 'PDF', 'STATUS' => 'PENDING', 'FACTURA_DOCUMENT_ID' => 0],
], 'PENDING', false, null);

$service->assertCurrentDownload([$ready], [$job], 42);
++$count;
foreach ([
    ['label' => 'completed CREATED download', 'docs' => [$created], 'jobs' => [$job], 'id' => 42],
    ['label' => 'no-job CREATED download', 'docs' => [$created], 'jobs' => [], 'id' => 42],
    ['label' => 'different document ID', 'docs' => [$ready], 'jobs' => [$job], 'id' => 43],
    ['label' => 'zero ID', 'docs' => [$ready], 'jobs' => [$job], 'id' => 0],
] as $negative) {
    try {
        $service->assertCurrentDownload($negative['docs'], $negative['jobs'], $negative['id']);
        throw new RuntimeException($negative['label'] . ' unexpectedly allowed download');
    } catch (SifException $exception) {
        if ($exception->getCode() !== 409) {
            throw new RuntimeException($negative['label'] . ' expected HTTP 409', 0, $exception);
        }
    }
    ++$count;
}
echo "UC-055 document READY/CREATED projection: {$count}/{$count} PASS (no database)\n";
