<?php

declare(strict_types=1);

// UC-078 PDF-only consumer guard, implemented at UC-080 download boundary.
// Real service, auth policy, metadata repositories, audit writer, private
// reader and original byte/hash verification; fake PDO and synthetic bytes.
// No SQL server, HTTP, invoice issuance, SMTP, AEAT, migration or flags.
if (PHP_SAPI !== 'cli') { exit(2); }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\FiscalDocumentAccessRepository;
use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Service\InvoiceDocumentAccessService;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\ResolvedDocumentAuthorizationPolicy;

final class Uc080PdfSignaturePdo extends PDO
{
    public array $document = [];
    public array $audit = [];
    public function __construct() {}
    public function inTransaction(): bool { return false; }
    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === PDO::ATTR_ERRMODE) return PDO::ERRMODE_EXCEPTION;
        throw new RuntimeException('Unexpected synthetic PDO attribute');
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc080PdfSignatureStmt($this, $query);
    }
}
final class Uc080PdfSignatureStmt extends PDOStatement
{
    public function __construct(private Uc080PdfSignaturePdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        if (str_contains($this->sql, 'INSERT INTO fiscal_document_access')) {
            $this->db->audit[] = [
                'result' => $params[4] ?? null,
                'reason' => $params[12] ?? null,
            ];
        }
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->sql, 'FROM factura_documents')) return $this->db->document ?: false;
        if (str_contains($this->sql, 'FROM factura WHERE')) {
            return ['UUID_FACTURA' => 'test-invoice', 'NUM_VISIBLE' => 'TEST-078'];
        }
        return false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
}

$root = sys_get_temp_dir() . '/uc080-pdf-envelope-' . bin2hex(random_bytes(8));
if (!mkdir($root, 0700)) throw new RuntimeException('Cannot create private fixture');
$path = $root . '/invoice.pdf';
$db = new Uc080PdfSignaturePdo();
$db->document = [
    'ID' => 7, 'UUID_FACTURA' => 'test-invoice', 'TIPUS' => 'PDF',
    'ESTAT' => 'READY', 'PATH_FITXER' => 'invoice.pdf', 'STORAGE_REF' => '',
    'HASH_FITXER' => str_repeat('0', 64),
];
$service = new InvoiceDocumentAccessService(
    $db, new DocumentAccessRepository(), new InvoiceReadRepository(),
    new ResolvedDocumentAuthorizationPolicy(), new PrivateDocumentStore($root, 1024),
    new FiscalDocumentAccessRepository(new UuidGenerator())
);
$actor = ['actor_id' => 'synthetic-operator', 'roles' => ['FACTURACIO'],
    'invoice_scope' => ['invoices' => ['test-invoice' => 'FULL']]];
$pass = 0;
$check = static function (bool $condition, string $name) use (&$pass): void {
    if (!$condition) throw new RuntimeException('[FAIL] ' . $name);
    ++$pass;
    echo '[PASS] ' . $name . PHP_EOL;
};
$last = static fn (): array => end($db->audit) ?: [];
$put = static function (string $bytes) use ($db, $path): void {
    file_put_contents($path, $bytes);
    clearstatcache(true, $path);
    $db->document['HASH_FITXER'] = hash('sha256', $bytes);
};
$reject = static function (int $status, callable $action, string $name) use ($check): void {
    try { $action(); } catch (SifException $e) {
        $check($e->getCode() === $status, $name);
        return;
    }
    throw new RuntimeException('[FAIL] expected rejection: ' . $name);
};

try {
    $valid = "%PDF-1.7\nSynthetic file, not a real invoice\n%%EOF\n";
    $put($valid);
    $check($service->download($actor, 7)['bytes'] === $valid, 'READY actual PDF header returns exact bytes');
    $check($last()['result'] === 'ALLOWED' && $last()['reason'] === 'OK', 'valid PDF audit ALLOWED');
    $validWithWhitespace = $valid . " \\r\\n";
    $put($validWithWhitespace);
    $check($service->download($actor, 7)['bytes'] === $validWithWhitespace,
        'PDF final EOF with trailing whitespace is readable');
    $check($last()['result'] === 'ALLOWED', 'trailing whitespace PDF audit ALLOWED');
    $put($valid);
    $db->document['ESTAT'] = 'ARCHIVED';
    $check($service->download($actor, 7)['bytes'] === $valid, 'ARCHIVED valid PDF stays readable');
    $db->document['ESTAT'] = 'READY';

    foreach ([
        'XML mislabeled PDF' => '<?xml version="1.0"?><Factura>test</Factura>',
        'PNG mislabeled PDF' => "\x89PNG\r\n\x1a\nSYNTHETIC",
        'arbitrary bytes labeled PDF' => 'Synthetic text with a valid SHA256',
        'leading whitespace before PDF' => " \n%PDF-1.7\n%%EOF\n",
        'incomplete header labeled PDF' => '%PD-1.7',
        'PDF header but missing terminal EOF' => "%PDF-1.7\\ntruncated content",
        'EOF followed by junk' => "%PDF-1.7\\n%%EOF\\nUNTRUSTED",
        'earlier EOF with cut incremental revision' => "%PDF-1.7\\n%%EOF\\n1 0 obj",
        'wrong case EOF marker' => "%PDF-1.7\\n%%eof\\n",
    ] as $name => $bytes) {
        $put($bytes);
        $before = count($db->audit);
        $reject(409, static fn () => $service->download($actor, 7), $name . ' returns integrity conflict');
        $check(count($db->audit) === $before + 1, $name . ' creates one audit event');
        $check($last()['result'] === 'FAILED'
            && $last()['reason'] === 'PDF_SIGNATURE_INVALID', $name . ' is audited before ALLOWED');
    }

    $put('plain text');
    $db->document['HASH_FITXER'] = str_repeat('0', 64);
    $reject(409, static fn () => $service->download($actor, 7), 'SHA mismatch still fails before MIME check');
    $check($last()['reason'] === 'HASH_MISMATCH', 'SHA mismatch keeps original audit reason');
    $check($last()['result'] === 'FAILED', 'SHA mismatch has FAILED audit status');
    echo "UC-080/078 stored PDF magic: {$pass} PASS, 0 FAIL (fake PDO)\n";
} finally {
    @unlink($path);
    @rmdir($root);
}
