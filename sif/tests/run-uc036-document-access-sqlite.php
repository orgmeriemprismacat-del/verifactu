<?php

declare(strict_types=1);

// Real repositories, ACL, custody and audit; synthetic SQLite only, no runtime config.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\FiscalDocumentAccessRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Service\InvoiceDocumentAccessService;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\ResolvedDocumentAuthorizationPolicy;

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE factura (UUID_FACTURA TEXT PRIMARY KEY, NUM_VISIBLE TEXT);
CREATE TABLE factura_documents (ID INTEGER PRIMARY KEY, UUID_FACTURA TEXT, TIPUS TEXT,
 PATH_FITXER TEXT, STORAGE_REF TEXT, HASH_FITXER TEXT, ESTAT TEXT, CREATED_AT TEXT);
CREATE TABLE fact_rels (ID INTEGER, UUID_FACTURA TEXT, FACTURA_RELACIONADA TEXT,
 SOURCE_TYPE TEXT, SOURCE_ID TEXT, RELATION_TYPE TEXT, ID_FACTURA_LINIA INTEGER,
 IDPAG TEXT, DS_ORDER TEXT, VISIBLE_ALUMNE INTEGER, CREATED_AT TEXT);
CREATE TABLE fiscal_document_access (ID INTEGER PRIMARY KEY, UUID_ACCESS TEXT,
 FACTURA_DOCUMENT_ID INTEGER, UUID_FACTURA TEXT, ACTION TEXT, RESULT TEXT,
 TOKEN_FINGERPRINT TEXT, ACTOR_TYPE TEXT, ACTOR_ID TEXT, ACTOR_ROLE TEXT,
 SOURCE_CHANNEL TEXT, REQUEST_ID TEXT, CORRELATION_ID TEXT, REASON_CODE TEXT, OCCURRED_AT TEXT)');
$db->exec("INSERT INTO factura VALUES ('invoice-a', 'TEST-1')");
$root = sys_get_temp_dir() . '/uc036-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
$bytes = '%PDF-1.4 synthetic immutable document %%EOF';
$hash = hash('sha256', $bytes);
$passed = 0;
$check = static function (bool $ok, string $name) use (&$passed): void {
    if (!$ok) throw new RuntimeException('[FAIL] ' . $name);
    ++$passed;
    echo '[PASS] ' . $name . PHP_EOL;
};
$service = new InvoiceDocumentAccessService($db, new DocumentAccessRepository(),
    new InvoiceReadRepository(), new ResolvedDocumentAuthorizationPolicy(),
    new PrivateDocumentStore($root, 1024), new FiscalDocumentAccessRepository(new UuidGenerator()));
$actor = ['actor_id' => 'synthetic-operator', 'roles' => ['CONSULTA', 'GESTIO'],
    'invoice_scope_role' => 'GESTIO', 'request_id' => 'uc036-request',
    'correlation_id' => 'uc036-correlation', 'source_channel' => 'INTRANET',
    'invoice_scope' => ['invoices' => ['invoice-a' => 'FULL']]];
$reset = static function () use ($db, $root, $bytes, $hash): void {
    foreach (glob($root . '/*') ?: [] as $file) unlink($file);
    file_put_contents($root . '/invoice.pdf', $bytes);
    $db->exec('DELETE FROM factura_documents; DELETE FROM fiscal_document_access');
    $db->prepare('INSERT INTO factura_documents VALUES (1, ?, ?, ?, ?, ?, ?, ?)')
        ->execute(['invoice-a', 'PDF', 'invoice.pdf', null, $hash, 'READY', '2026-10-27']);
};
$audit = static function (string $result, string $reason) use ($db, $check): void {
    $row = $db->query('SELECT * FROM fiscal_document_access ORDER BY ID DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $check($row && $row['RESULT'] === $result && $row['REASON_CODE'] === $reason,
        'audit ' . $result . '/' . $reason);
};
$error = static function (callable $operation, int $code, string $name) use ($check): void {
    try { $operation(); } catch (SifException $e) {
        $check($e->getCode() === $code, $name);
        return;
    }
    throw new RuntimeException('[FAIL] expected denial: ' . $name);
};
try {
    foreach (['READY', 'ARCHIVED'] as $status) {
        $reset();
        $db->prepare('UPDATE factura_documents SET ESTAT = ?')->execute([$status]);
        $result = $service->download($actor, 1);
        $check($result['bytes'] === $bytes && $result['document']['status'] === $status, $status . ' returns original bytes');
        $audit('ALLOWED', 'OK');
    }
    $row = $db->query('SELECT * FROM fiscal_document_access')->fetch(PDO::FETCH_ASSOC);
    $check($row['ACTOR_ROLE'] === 'GESTIO' && $row['REQUEST_ID'] === 'uc036-request'
        && $row['CORRELATION_ID'] === 'uc036-correlation', 'effective granting role and correlation retained');
    foreach ([[], ['all' => true, 'projection' => 'MINIMAL'], ['invoices' => ['invoice-b' => 'FULL']]] as $scope) {
        $reset();
        $denied = array_replace($actor, ['invoice_scope' => $scope]);
        $error(fn () => $service->download($denied, 1), 403, 'missing/minimal/other invoice scope denied');
        $audit('DENIED', 'INVOICE_SCOPE');
    }
    foreach (['CREATED', 'ERROR', 'PROCESSING', ''] as $status) {
        $reset();
        $db->prepare('UPDATE factura_documents SET ESTAT = ?')->execute([$status]);
        $error(fn () => $service->download($actor, 1), 503, 'unpublished status denied: ' . $status);
        $audit('FAILED', 'DOCUMENT_STATUS');
    }
    $reset();
    file_put_contents($root . '/invoice.pdf', 'tampered');
    $error(fn () => $service->download($actor, 1), 409, 'changed bytes denied');
    $audit('FAILED', 'HASH_MISMATCH');
    $reset();
    unlink($root . '/invoice.pdf');
    $error(fn () => $service->download($actor, 1), 503, 'missing file denied');
    $audit('FAILED', 'STORAGE_UNAVAILABLE');
    $reset();
    $large = str_repeat('x', 1025);
    file_put_contents($root . '/invoice.pdf', $large);
    $db->prepare('UPDATE factura_documents SET HASH_FITXER = ?')->execute([hash('sha256', $large)]);
    $error(fn () => $service->download($actor, 1), 503, 'oversized bytes denied even with matching hash');
    $audit('FAILED', 'STORAGE_UNAVAILABLE');
    $reset();
    symlink($root . '/invoice.pdf', $root . '/alias.pdf');
    $db->exec("UPDATE factura_documents SET STORAGE_REF = 'alias.pdf'");
    $error(fn () => $service->download($actor, 1), 403, 'symlink denied despite valid target and hash');
    $audit('FAILED', 'PATH_OUTSIDE_STORAGE');
    $reset();
    $db->exec("UPDATE factura_documents SET PATH_FITXER = '/missing/legacy.pdf', STORAGE_REF = 'invoice.pdf'");
    $check($service->download($actor, 1)['bytes'] === $bytes, 'private storage reference takes precedence over legacy path');
    $reset();
    $error(fn () => $service->download($actor, 999), 404, 'missing document rejected');
    $error(fn () => $service->download($actor, 0), 422, 'invalid service ID rejected');
    // Persistence failure must never turn into a successful unaudited download.
    $db->exec("CREATE TRIGGER reject_audit BEFORE INSERT ON fiscal_document_access BEGIN SELECT RAISE(ABORT, 'synthetic audit unavailable'); END");
    try {
        $service->download($actor, 1);
        throw new RuntimeException('[FAIL] unaudited bytes returned');
    } catch (PDOException $e) {
        $check(str_contains($e->getMessage(), 'synthetic audit unavailable'), 'audit failure blocks delivery');
    }
    echo $passed . " passed, 0 failed\n";
} finally {
    foreach (glob($root . '/*') ?: [] as $file) unlink($file);
    rmdir($root);
}
