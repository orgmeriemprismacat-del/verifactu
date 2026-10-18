<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Service\InvoiceBeforePaymentDocumentQueueService;

// Synthetic transaction/SQL driver: exercises the real UC-004 producer and UC-055 repository.
final class Uc055InvoiceQueueFakeDatabase extends PDO
{
    public int $begins = 0;
    public int $commits = 0;
    public int $rollbacks = 0;
    public int $inserts = 0;
    public ?array $job = null;
    private bool $active = false;

    public function __construct(public string $mode = 'ok') {}

    public function beginTransaction(): bool
    {
        ++$this->begins;
        $this->active = true;
        return true;
    }

    public function inTransaction(): bool { return $this->active; }

    public function commit(): bool
    {
        ++$this->commits;
        $this->active = false;
        return true;
    }

    public function rollBack(): bool
    {
        ++$this->rollbacks;
        $this->active = false;
        return true;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $isSelect = str_contains($query, 'SELECT * FROM document_job WHERE IDEMPOTENCY_KEY');
        $isInsert = str_contains($query, 'INSERT INTO document_job');
        if (!$isSelect && !$isInsert) {
            throw new RuntimeException('Unexpected SQL in UC-055 producer smoke');
        }
        return new Uc055InvoiceQueueFakeStatement($this, $isSelect);
    }

    public function executeFake(bool $isSelect, ?array $params): bool
    {
        if ($isSelect) {
            if ($this->mode === 'lookup_fail') {
                return false;
            }
            return true;
        }
        if ($this->mode === 'insert_fail') {
            return false;
        }
        ++$this->inserts;
        $this->job = [
            'ID' => 11,
            'UUID_JOB' => (string) ($params[0] ?? ''),
            'UUID_FACTURA' => (string) ($params[1] ?? ''),
            'DOCUMENT_TYPE' => (string) ($params[2] ?? ''),
            'IDEMPOTENCY_KEY' => (string) ($params[3] ?? ''),
            'GENERATOR_VERSION' => (string) ($params[4] ?? ''),
            'STATUS' => 'PENDING',
            'CORRELATION_ID' => (string) ($params[5] ?? ''),
        ];
        return true;
    }

    public function lastInsertId(?string $name = null): string|false { return '11'; }
}

final class Uc055InvoiceQueueFakeStatement extends PDOStatement
{
    public function __construct(
        private Uc055InvoiceQueueFakeDatabase $db,
        private bool $isSelect
    ) {}

    public function execute(?array $params = null): bool
    {
        return $this->db->executeFake($this->isSelect, $params);
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (!$this->isSelect) {
            throw new RuntimeException('Unexpected FETCH on INSERT');
        }
        return $this->db->job ?? false;
    }
}

$count = 0;
$uuid = '11111111-1111-4111-8111-111111111111';
$db = new Uc055InvoiceQueueFakeDatabase();
$producer = new InvoiceBeforePaymentDocumentQueueService(new TransactionRunner($db), new DocumentJobRepository(), ' uc055-v1 ');
$created = $producer->ensurePdf($uuid, ' INVOICE|IDENTITY|001 ');
$expectedCorrelation = 'UC004-DOC:' . hash('sha256', 'INVOICE|IDENTITY|001');
if ($created['ok'] !== true || $created['document_job_id'] !== 11
    || $created['document_type'] !== 'PDF' || $created['reused'] !== false
    || $db->inserts !== 1 || $db->commits !== 1 || $db->rollbacks !== 0
    || $db->job['CORRELATION_ID'] !== $expectedCorrelation || $db->job['GENERATOR_VERSION'] !== 'uc055-v1') {
    throw new RuntimeException('UC-055 producer did not atomically queue a PDF with stable correlation');
}
++$count;

$reused = $producer->ensurePdf($uuid, 'INVOICE|IDENTITY|001');
if ($reused['ok'] !== true || $reused['reused'] !== true
    || $reused['document_job_id'] !== 11 || $reused['uuid_job'] !== $created['uuid_job']
    || $db->inserts !== 1 || $db->commits !== 2 || $db->rollbacks !== 0) {
    throw new RuntimeException('UC-055 producer replay created duplicate work');
}
++$count;

foreach (['lookup_fail', 'insert_fail'] as $mode) {
    $brokenDb = new Uc055InvoiceQueueFakeDatabase($mode);
    $brokenProducer = new InvoiceBeforePaymentDocumentQueueService(new TransactionRunner($brokenDb), new DocumentJobRepository(), 'uc055-v1');
    try {
        $brokenProducer->ensurePdf($uuid, 'INVOICE|IDENTITY|001');
        throw new RuntimeException('Queue failure incorrectly reported success: ' . $mode);
    } catch (SifException $error) {
        if ($error->getCode() !== 503) {
            throw new RuntimeException('Queue error should fail closed with 503', 0, $error);
        }
    }
    if ($brokenDb->begins !== 1 || $brokenDb->commits !== 0 || $brokenDb->rollbacks !== 1
        || $brokenDb->inTransaction() || $brokenDb->job !== null) {
        throw new RuntimeException('Queue failure did not roll back: ' . $mode);
    }
    ++$count;
}

try {
    new InvoiceBeforePaymentDocumentQueueService(new TransactionRunner(new Uc055InvoiceQueueFakeDatabase()), new DocumentJobRepository(), '  ');
    throw new RuntimeException('Blank document generator version was accepted');
} catch (RuntimeException $error) {
    if ($error->getMessage() !== 'UC-004 document generator version is not configured') {
        throw $error;
    }
}
++$count;

echo "UC-055 producer-to-queue contract: {$count}/5 PASS (no database)\n";
