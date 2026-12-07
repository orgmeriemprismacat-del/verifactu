<?php

declare(strict_types=1);

// Destructive fixtures ONLY in a dedicated local sif_test_uc036* database.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\DocumentRepository;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\FiscalDocumentJobProcessor;
use Prisma\Sif\Service\PdfEngineFactory;
use Prisma\Sif\Service\PdfQrReadbackVerifier;
use Prisma\Sif\Service\PhpQrCodePngEncoder;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\VerifactuFiscalPdfRenderer;
use Prisma\Sif\Tests\Integration\IssueInvoiceTest;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

$lockDb = TestDatabase::connect();
$db = $lockDb;
if (preg_match('/^sif_test_uc036(?:_[a-z0-9_]+)?$/D', (string) $db->query('SELECT DATABASE()')->fetchColumn()) !== 1) {
    throw new RuntimeException('Requires exclusive local sif_test_uc036* fixture database');
}
// Same suite lock as the general test runner; do not reset another running suite.
$lock = $db->prepare('SELECT GET_LOCK(?, 0)');
$lock->execute(['sif_tests:' . $db->query('SELECT DATABASE()')->fetchColumn()]);
if ((int) $lock->fetchColumn() !== 1) throw new RuntimeException('Test database is in use');
$db = TestDatabase::fresh();
$invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
    'idempotency_key' => 'TEST|UC036|SIGNED-HTTP',
]));
$root = sys_get_temp_dir() . '/uc036-http-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
$urlBuilder = new AeatInvoiceQrUrlBuilder('https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR');
$worker = new FiscalDocumentJobProcessor($db, new TransactionRunner($db), new DocumentJobRepository(),
    new VerifactuFiscalPdfRenderer(PdfEngineFactory::fromConfig(['pdf_engine' => 'tfpdf']),
        new PhpQrCodePngEncoder(dirname(__DIR__) . '/vendor/phpqrcode/phpqrcode.php'),
        $urlBuilder, 'G00000000', 'PROVA SINTETICA', 35),
    new PrivateDocumentWriter($root), new DocumentRepository(), documentTypeFilter: 'PDF');
$job = $worker->processNext();
if (($job['status'] ?? '') !== 'COMPLETED') throw new RuntimeException('Real PDF worker did not complete');
$id = (int) $job['document_id'];
$documentPath = $root . '/' . $job['storage_key'];
$bytes = (new PrivateDocumentStore($root))->readVerified($job['storage_key'], $job['output_hash']);
$snapshot = (new InvoiceDocumentSnapshotRepository())->loadFrozen($db, $invoice['uuid_factura']);
$expectedUrl = $urlBuilder->build($snapshot['payload']['fiscal_snapshot']['issuer']['nif'],
    $snapshot['invoice']['num_visible'], $snapshot['invoice']['issued_at'],
    $snapshot['payload']['totals']['total'])['url'];
// Override ONLY the child process: no operational credentials/configuration changed.
$environment = getenv();
$environment['SIF_DOCUMENT_ROOT'] = $root;
$environment['SIF_INTERNAL_API_KEY_ID'] = 'uc036-synthetic-key';
$environment['SIF_INTERNAL_API_SECRET'] = bin2hex(random_bytes(32));
$environment['SIF_INVOICE_FULL_READ_ROLES'] = 'UC036_FULL';
$environment['SIF_INVOICE_MINIMAL_READ_ROLES'] = 'UC036_MINIMAL';
$environment['SIF_INTERNAL_DOCUMENT_SIGNED_PATH'] = '/api/documents/download.php';
$listener = stream_socket_server('tcp://127.0.0.1:0', $code, $message);
if (!$listener) throw new RuntimeException('Could not allocate loopback port');
$address = stream_socket_get_name($listener, false);
fclose($listener);
$process = proc_open([PHP_BINARY, '-S', $address, '-t', dirname(__DIR__) . '/public'],
    [['pipe','r'], ['file', $root . '/server.log', 'a'], ['file', $root . '/server.log', 'a']],
    $pipes, null, $environment);
if (!is_resource($process)) throw new RuntimeException('Could not start local HTTP server');
fclose($pipes[0]);
$passed = 0;
$check = static function (bool $ok, string $name) use (&$passed): void {
    if (!$ok) throw new RuntimeException('[FAIL] ' . $name);
    ++$passed; echo '[PASS] ' . $name . PHP_EOL;
};
$sign = static function (string $body, string $role = 'UC036_FULL') use ($environment): array {
    $timestamp = (string) time(); $requestId = (new UuidGenerator())->generate();
    $canonical = implode("\n", ['POST', '/api/documents/download.php', $timestamp,
        $requestId, 'uc036-synthetic-operator', $role, hash('sha256', $body)]);
    return ['X-SIF-Key-Id: ' . $environment['SIF_INTERNAL_API_KEY_ID'],
        'X-SIF-Timestamp: ' . $timestamp, 'X-SIF-Request-Id: ' . $requestId,
        'X-SIF-Actor-Id: uc036-synthetic-operator', 'X-SIF-Actor-Roles: ' . $role,
        'X-SIF-Signature: ' . hash_hmac('sha256', $canonical, $environment['SIF_INTERNAL_API_SECRET'])];
};
$request = static function (string $body, array $headers, string $method = 'POST') use ($address): array {
    $context = stream_context_create(['http' => ['method' => $method, 'timeout' => 10,
        'ignore_errors' => true, 'header' => implode("\r\n", array_merge(['Content-Type: application/json'], $headers)),
        'content' => $body]]);
    $response = file_get_contents('http://' . $address . '/api/documents/download.php', false, $context);
    $responseHeaders = $http_response_header ?? [];
    preg_match('/^HTTP\/\S+ (\d+)/', $responseHeaders[0] ?? '', $m);
    return [(int) ($m[1] ?? 0), $response, strtolower(implode("\n", $responseHeaders))];
};
$audit = static function (string $result, string $reason) use ($db, $check): void {
    $row = $db->query('SELECT RESULT, REASON_CODE FROM fiscal_document_access ORDER BY ID DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $check($row && $row['RESULT'] === $result && $row['REASON_CODE'] === $reason, 'MySQL audit ' . $result . '/' . $reason);
};
try {
    $ready = false;
    for ($i = 0; $i < 100; ++$i) {
        $probe = @stream_socket_client('tcp://' . $address, $code, $message, 0.05);
        if ($probe) { fclose($probe); $ready = true; break; }
        usleep(20000);
    }
    $check($ready, 'local real PHP HTTP server ready');
    $body = json_encode(['document_id' => $id], JSON_THROW_ON_ERROR);
    $headers = $sign($body);
    [$status, $response, $metadata] = $request($body, $headers);
    $check($status === 200 && $response === $bytes, 'signed request returns exact original private bytes');
    $check(str_contains($metadata, 'content-type: application/pdf')
        && str_contains($metadata, 'content-length: ' . strlen($bytes))
        && str_contains($metadata, 'x-sif-document-id: ' . $id)
        && str_contains($metadata, 'x-sif-invoice-uuid: ' . $invoice['uuid_factura']), 'PDF HTTP representation matches document');
    $check(str_contains($metadata, 'no-store') && str_contains($metadata, 'nosniff'), 'download is uncacheable with nosniff');
    (new PdfQrReadbackVerifier())->verify($response, $expectedUrl, 35);
    $check(true, 'independent optical QR readback of exact HTTP-downloaded PDF');
    $audit('ALLOWED', 'OK');
    $check($request($body, $headers)[0] === 409, 'real MySQL replay claim rejects identical signed request');
    $check((int) $db->query('SELECT COUNT(*) FROM fiscal_document_access')->fetchColumn() === 1, 'replay does not add another access event');
    $tampered = json_encode(['document_id' => $id + 1], JSON_THROW_ON_ERROR);
    [$status, , $metadata] = $request($tampered, $sign($body));
    $check($status === 401, 'tampered body rejected by real HMAC');
    $check(str_contains($metadata, 'no-store') && str_contains($metadata, 'nosniff'), 'authentication errors are uncacheable');
    [$status, , $metadata] = $request($body, $sign($body, 'UC036_MINIMAL'));
    $check($status === 403, 'signed minimal role cannot obtain bytes');
    $check(str_contains($metadata, 'no-store'), 'authorization errors are uncacheable');
    $audit('DENIED', 'INVOICE_SCOPE');
    $invalid = '{"document_id":"01"}';
    $check($request($invalid, $sign($invalid))[0] === 422, 'signed noncanonical ID rejected');
    foreach (['CREATED' => 503, 'ARCHIVED' => 200] as $state => $expected) {
        $db->prepare('UPDATE factura_documents SET ESTAT = ? WHERE ID = ?')->execute([$state, $id]);
        [$status, $response] = $request($body, $sign($body));
        $check($status === $expected && ($expected !== 200 || $response === $bytes), 'HTTP document state ' . $state);
        $audit($expected === 200 ? 'ALLOWED' : 'FAILED', $expected === 200 ? 'OK' : 'DOCUMENT_STATUS');
    }
    file_put_contents($documentPath, 'tampered');
    $check($request($body, $sign($body))[0] === 409, 'real HTTP hash mismatch fails closed');
    $audit('FAILED', 'HASH_MISMATCH');
    unlink($documentPath);
    $check($request($body, $sign($body))[0] === 503, 'real HTTP missing bytes fails closed');
    $audit('FAILED', 'STORAGE_UNAVAILABLE');
    file_put_contents($documentPath, $bytes);
    $db->exec("CREATE TRIGGER uc036_reject_audit BEFORE INSERT ON fiscal_document_access FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic audit failure'");
    [$status, $response] = $request($body, $sign($body));
    $check($status === 500 && !str_starts_with((string) $response, '%PDF-'), 'MySQL audit failure blocks HTTP delivery');
    $db->exec('DROP TRIGGER uc036_reject_audit');
    $check((int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn() === 1, 'download never issues another invoice');
    echo "$passed passed, 0 failed\n";
} finally {
    $db->exec('DROP TRIGGER IF EXISTS uc036_reject_audit');
    proc_terminate($process); proc_close($process);
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,
        FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname());
    }
    rmdir($root);
}
