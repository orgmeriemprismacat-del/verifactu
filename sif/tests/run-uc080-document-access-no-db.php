<?php

declare(strict_types=1);

// UC-080: exercise the actual service/repositories with a synthetic PDO
// double, without connecting to MySQL, invoking HTTP, or touching fiscal data.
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

final class Uc080FakePDO extends PDO
{
    public array $document = [];
    public array $invoice = [];
    public array $auditRows = [];
    public bool $failAuditPrepare = false;
    public bool $failDocumentPrepare = false;
    public bool $failDocumentExecute = false;
    public bool $failAuditExecute = false;
    public bool $activeTransaction = false;
    public int $errorMode = PDO::ERRMODE_EXCEPTION;
    public bool $startTransactionOnAudit = false;

    public function __construct()
    {
    }

    public function inTransaction(): bool
    {
        return $this->activeTransaction;
    }

    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === PDO::ATTR_ERRMODE) {
            return $this->errorMode;
        }
        throw new RuntimeException('Unexpected PDO attribute');
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->failAuditPrepare && str_contains($query, 'INSERT INTO fiscal_document_access')) {
            return false; // Simulate PDO::ERRMODE_SILENT.
        }
        if ($this->failDocumentPrepare && str_contains($query, 'FROM factura_documents')) {
            return false; // Document lookup must fail closed, not return 404.
        }
        return new Uc080FakeStatement($this, $query);
    }
}

final class Uc080FakeStatement extends PDOStatement
{
    public function __construct(private Uc080FakePDO $database, private string $sql)
    {
    }

    public function execute(?array $params = null): bool
    {
        if ($this->database->failDocumentExecute && str_contains($this->sql, 'FROM factura_documents')) {
            return false; // A silently failed SELECT is not proof of 404.
        }
        if (str_contains($this->sql, 'INSERT INTO fiscal_document_access')) {
            if ($this->database->failAuditExecute) {
                return false; // Simulate a silent failed INSERT.
            }
            if ($this->database->startTransactionOnAudit) {
                $this->database->activeTransaction = true;
            }
            $this->database->auditRows[] = [
                'document_id' => $params[1] ?? null,
                'action' => $params[3] ?? null,
                'result' => $params[4] ?? null,
                'actor_role' => $params[8] ?? null,
                'request_id' => $params[10] ?? null,
                'reason' => $params[12] ?? null,
            ];
        }
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (str_contains($this->sql, 'FROM factura_documents')) {
            return $this->database->document ?: false;
        }
        if (str_contains($this->sql, 'FROM factura WHERE')) {
            return $this->database->invoice ?: false;
        }
        return false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return [];
    }
}

$passed = 0;
$check = static function (bool $value, string $description) use (&$passed): void {
    if (!$value) {
        throw new RuntimeException('[FAIL] ' . $description);
    }
    $passed++;
    echo '[PASS] ' . $description . PHP_EOL;
};
$expectError = static function (callable $call, int $status, string $description) use ($check): void {
    try {
        $call();
    } catch (SifException $exception) {
        $check($exception->getCode() === $status, $description);
        return;
    }
    throw new RuntimeException('[FAIL] expected denial: ' . $description);
};
$expectAuditFailure = static function (callable $call, string $description) use ($check): void {
    try {
        $call();
    } catch (RuntimeException $exception) {
        $check(str_contains($exception->getMessage(), 'Document access audit persistence failed'), $description);
        return;
    }
    throw new RuntimeException('[FAIL] unaudited delivery: ' . $description);
};

$root = sys_get_temp_dir() . '/uc080-private-' . bin2hex(random_bytes(7));
if (!mkdir($root, 0700) && !is_dir($root)) {
    throw new RuntimeException('Could not create synthetic private directory');
}
$path = $root . '/sample.pdf';
$bytes = '%PDF-1.4 synthetic UC-080 immutable bytes %%EOF';
file_put_contents($path, $bytes);

$db = new Uc080FakePDO();
$db->invoice = ['UUID_FACTURA' => 'test-invoice', 'NUM_VISIBLE' => 'TEST-080'];
$db->document = [
    'ID' => 1, 'UUID_FACTURA' => 'test-invoice', 'TIPUS' => 'PDF',
    'PATH_FITXER' => 'sample.pdf', 'STORAGE_REF' => null,
    'HASH_FITXER' => hash('sha256', $bytes), 'ESTAT' => 'READY',
];
$service = new InvoiceDocumentAccessService(
    $db, new DocumentAccessRepository(), new InvoiceReadRepository(),
    new ResolvedDocumentAuthorizationPolicy(), new PrivateDocumentStore($root, 1024),
    new FiscalDocumentAccessRepository(new UuidGenerator())
);
$actor = [
    'actor_id' => 'uc080-operator', 'roles' => ['SUPORT', 'FACTURACIO'],
    'invoice_scope_role' => 'FACTURACIO', 'source_channel' => 'INTRANET',
    'request_id' => 'uc080-fake-request',
    'invoice_scope' => ['invoices' => ['test-invoice' => 'FULL']],
];
$lastAudit = static fn () => end($db->auditRows);

try {
    $download = $service->download($actor, 1);
    $check($download['bytes'] === $bytes, 'READY PDF returns original verified bytes');
    $check($lastAudit()['result'] === 'ALLOWED' && $lastAudit()['reason'] === 'OK', 'allowed access audited');
    $check($lastAudit()['actor_role'] === 'FACTURACIO', 'effective scope-granting role audited');

    $db->document['ESTAT'] = 'ARCHIVED';
    $check($service->download($actor, 1)['bytes'] === $bytes, 'ARCHIVED PDF remains available');
    $db->document['ESTAT'] = 'READY';

    // UC-078 owns the decision to deny unapproved formats. Simulate the
    // owner policy without copying its implementation: UC-080 must audit
    // a format denial differently from a missing invoice/role grant.
    $recipientPolicy = new class implements \Prisma\Sif\Contract\DocumentAuthorizationPolicyInterface {
        public function canDownload(array $actor, array $invoice, array $relations, array $document): bool
        {
            $type = $document['TIPUS'] ?? null;
            return is_string($type) && strtoupper($type) === 'PDF'
                && (new ResolvedDocumentAuthorizationPolicy())
                    ->canDownload($actor, $invoice, $relations, $document);
        }
    };
    $recipientService = new InvoiceDocumentAccessService(
        $db, new DocumentAccessRepository(), new InvoiceReadRepository(),
        $recipientPolicy, new PrivateDocumentStore($root, 1024),
        new FiscalDocumentAccessRepository(new UuidGenerator())
    );
    foreach (['XML', 'QR', 'BIN'] as $deniedType) {
        $db->document['TIPUS'] = $deniedType;
        $expectError(fn () => $recipientService->download($actor, 1), 403,
            'owner policy rejects ' . $deniedType . ' with HTTP 403');
        $check($lastAudit()['result'] === 'DENIED'
            && $lastAudit()['reason'] === 'DOCUMENT_FORMAT_NOT_APPROVED',
            'UC-080 records true denied format cause: ' . $deniedType);
    }
    $db->document['TIPUS'] = 'PDF';

    $db->document['ESTAT'] = 'CREATED';
    $expectError(fn () => $service->download($actor, 1), 503, 'CREATED is not available');
    $check($lastAudit()['result'] === 'FAILED' && $lastAudit()['reason'] === 'DOCUMENT_STATUS', 'status failure audited');
    $db->document['ESTAT'] = 'READY';

    $minimal = $actor;
    $minimal['invoice_scope'] = ['all' => true, 'projection' => 'MINIMAL'];
    $expectError(fn () => $service->download($minimal, 1), 403, 'MINIMAL cannot download PDF');
    $check($lastAudit()['result'] === 'DENIED' && $lastAudit()['reason'] === 'INVOICE_SCOPE', 'scope denial audited');

    $db->errorMode = PDO::ERRMODE_SILENT;
    $before = count($db->auditRows);
    $expectError(fn () => $service->download($actor, 1), 503, 'silent PDO mode cannot silently misclassify invoice scope');
    $check(count($db->auditRows) === $before, 'silent PDO mode does not invent an audit decision');
    $db->errorMode = PDO::ERRMODE_EXCEPTION;

    $db->activeTransaction = true;
    $expectError(fn () => $service->download($actor, 1), 503, 'open PDO transaction cannot promise a durable audit');
    $db->activeTransaction = false;
    $db->startTransactionOnAudit = true;
    $expectError(fn () => $service->download($actor, 1), 503, 'implicit transaction begun during audit blocks bytes');
    $db->startTransactionOnAudit = false;
    $db->activeTransaction = false;

    $db->document['HASH_FITXER'] = hash('sha256', 'other bytes');
    $expectError(fn () => $service->download($actor, 1), 409, 'mismatched custody hash fails closed');
    $check($lastAudit()['result'] === 'FAILED' && $lastAudit()['reason'] === 'HASH_MISMATCH', 'tamper failure is audited');
    $db->document['HASH_FITXER'] = hash('sha256', $bytes);

    // A matching immutable hash does not make XML bytes a fiscal PDF.
    // The reader must reject incorrectly labelled PDF metadata before ALLOWED.
    $wrongBytes = '<?xml version="1.0"?><fiscal>synthetic</fiscal>';
    file_put_contents($path, $wrongBytes);
    $db->document['HASH_FITXER'] = hash('sha256', $wrongBytes);
    $expectError(fn () => $service->download($actor, 1), 409,
        'non-PDF bytes rejected even when metadata SHA matches');
    $check($lastAudit()['result'] === 'FAILED'
        && $lastAudit()['reason'] === 'PDF_SIGNATURE_INVALID',
        'invalid PDF signature audit is distinct from checksum corruption');
    file_put_contents($path, $bytes);
    $db->document['HASH_FITXER'] = hash('sha256', $bytes);

    foreach (['failAuditPrepare', 'failAuditExecute'] as $property) {
        $before = count($db->auditRows);
        $db->$property = true;
        $expectAuditFailure(fn () => $service->download($actor, 1), 'silent audit SQL failure blocks delivery: ' . $property);
        $check(count($db->auditRows) === $before, 'failed audit cannot be recorded as successful');
        $db->$property = false;
    }

    // A failed SQL SELECT is NOT the same as an absent document: preserve 503.
    foreach (['failDocumentPrepare', 'failDocumentExecute'] as $property) {
        $before = count($db->auditRows);
        $db->$property = true;
        $expectError(fn () => $service->download($actor, 1), 503, 'failed document SELECT is unavailable: ' . $property);
        $check(count($db->auditRows) === $before, 'failed SELECT does not invent a fiscal audit row');
        $db->$property = false;
    }

    // Lack of matching document UUID means fiscal_document_access (FK) cannot
    // capture this denial; the signed request is claimed in internal_api_request.
    $db->document = [];
    $expectError(fn () => $service->download($actor, 1), 404, 'unknown document fails closed');
    echo "UC-080 document access pure: {$passed} PASS, 0 FAIL" . PHP_EOL;
} finally {
    if (is_file($path)) {
        unlink($path);
    }
    rmdir($root);
}
