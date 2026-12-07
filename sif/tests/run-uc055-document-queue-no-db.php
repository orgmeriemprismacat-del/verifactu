<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\DocumentJobRepository;

// Deliberately never connects to MySQL: the fake driver can return false
// without throwing, as supported by PDO in non-exception error modes.
final class Uc055DocumentQueueFakePdo extends PDO
{
    public int $commits = 0;
    public int $rollbacks = 0;
    private bool $inTransaction = false;
    public int $lookups = 0;
    public int $inserts = 0;
    public int $executions = 0;
    private string $key = '';

    public function __construct(public string $scenario)
    {
    }

    public function beginTransaction(): bool
    {
        $this->inTransaction = true;
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->inTransaction;
    }

    public function commit(): bool
    {
        ++$this->commits;
        $this->inTransaction = false;
        return true;
    }

    public function rollBack(): bool
    {
        ++$this->rollbacks;
        $this->inTransaction = false;
        return true;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $lookup = str_contains($query, 'SELECT * FROM document_job WHERE IDEMPOTENCY_KEY');
        if (!$lookup && !str_contains($query, 'INSERT INTO document_job')) {
            throw new RuntimeException('Unexpected SQL');
        }
        if ($lookup) {
            ++$this->lookups;
            if ($this->scenario === 'lookup_prepare_false') {
                return false;
            }
        } else {
            ++$this->inserts;
            if ($this->scenario === 'insert_prepare_false') {
                return false;
            }
        }

        return new Uc055DocumentQueueFakeStatement($this, $lookup);
    }

    public function executeFake(bool $lookup, ?array $params): bool
    {
        ++$this->executions;
        if ($lookup) {
            $this->key = (string) ($params[0] ?? '');
            return $this->scenario !== 'lookup_execute_false';
        }
        if (str_starts_with($this->scenario, 'insert_duplicate')) {
            throw new PDOException('Duplicate entry', 23000);
        }

        return $this->scenario !== 'insert_execute_false';
    }

    public function fetchFake(): array|false
    {
        if ($this->scenario === 'existing'
            || str_starts_with($this->scenario, 'existing_')
            || (str_starts_with($this->scenario, 'insert_duplicate') && $this->lookups > 1)) {
            $row = [
                'ID' => 7,
                'UUID_JOB' => '33333333-3333-4333-8333-333333333333',
                'UUID_FACTURA' => '11111111-1111-4111-8111-111111111111',
                'DOCUMENT_TYPE' => 'PDF',
                'GENERATOR_VERSION' => 'uc055-v1',
                'STATUS' => $this->scenario === 'existing_error' ? 'ERROR' : 'PENDING',
                'IDEMPOTENCY_KEY' => $this->key,
                'CORRELATION_ID' => 'UC055|existing',
            ];
            switch ($this->scenario) {
                case 'existing_bad_invoice':
                    $row['UUID_FACTURA'] = '22222222-2222-4222-8222-222222222222';
                    break;
                case 'existing_bad_type':
                    $row['DOCUMENT_TYPE'] = 'QR';
                    break;
                case 'existing_bad_version':
                case 'insert_duplicate_bad_version':
                    $row['GENERATOR_VERSION'] = 'uc055-v2';
                    break;
                case 'existing_bad_key':
                    $row['IDEMPOTENCY_KEY'] = 'DOCUMENT|PDF|invalid';
                    break;
                case 'existing_bad_id':
                    $row['ID'] = 0;
                    break;
                case 'existing_bad_uuid':
                    $row['UUID_JOB'] = '';
                    break;
                case 'existing_bad_uuid_syntax':
                    $row['UUID_JOB'] = 'not-a-uuid';
                    break;
                case 'existing_bad_status':
                case 'insert_duplicate_bad_status':
                    $row['STATUS'] = 'UNKNOWN';
                    break;
                case 'existing_bad_id_text':
                    $row['ID'] = '7abc';
                    break;
                case 'existing_bad_id_overflow':
                    $row['ID'] = '9223372036854775808';
                    break;
            }
            return $row;
        }

        return false;
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return match ($this->scenario) {
            'insert_id_false' => false,
            'insert_id_zero' => '0',
            'insert_id_overflow' => '9223372036854775808',
            default => '8',
        };
    }
}

final class Uc055DocumentQueueFakeStatement extends PDOStatement
{
    public function __construct(
        private Uc055DocumentQueueFakePdo $db,
        private bool $lookup
    ) {
    }

    public function execute(?array $params = null): bool
    {
        return $this->db->executeFake($this->lookup, $params);
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        if (!$this->lookup) {
            throw new RuntimeException('Unexpected SELECT on INSERT');
        }

        return $this->db->fetchFake();
    }
}

$repo = new DocumentJobRepository();
$uuid = '11111111-1111-4111-8111-111111111111';
$count = 0;

foreach ([
    'lookup_prepare_false' => 'Document job idempotency lookup failed',
    'lookup_execute_false' => 'Document job idempotency lookup failed',
    'insert_prepare_false' => 'Document job could not be enqueued',
    'insert_execute_false' => 'Document job could not be enqueued',
    'insert_id_false' => 'Document job insert id is invalid',
    'insert_id_zero' => 'Document job insert id is invalid',
    'insert_id_overflow' => 'Document job insert id is invalid',
] as $scenario => $expected) {
    $db = new Uc055DocumentQueueFakePdo($scenario);
    try {
        $repo->ensurePending($db, $uuid, 'PDF', 'uc055-v1', 'UC055|test');
        throw new RuntimeException("{$scenario} falsely reported a queued job");
    } catch (SifException $exception) {
        if ($exception->getCode() !== 503 || $exception->getMessage() !== $expected) {
            throw new RuntimeException("Unexpected {$scenario} exception", 0, $exception);
        }
    }
    if ($scenario === 'lookup_execute_false' && $db->inserts !== 0) {
        throw new RuntimeException('Lookup failure unexpectedly reached INSERT');
    }
    ++$count;
}

foreach (['created', 'existing', 'existing_error', 'insert_duplicate'] as $scenario) {
    $db = new Uc055DocumentQueueFakePdo($scenario);
    $result = $repo->ensurePending($db, $uuid, 'PDF', 'uc055-v1', 'UC055|test');
    if ($result['ok'] !== true
        || $result['document_type'] !== 'PDF'
        || $result['document_job_id'] !== ($scenario === 'created' ? 8 : 7)
        || $result['reused'] !== ($scenario !== 'created')
        || $result['status'] !== ($scenario === 'existing_error' ? 'ERROR' : 'PENDING')
        || $db->inserts !== (in_array($scenario, ['existing', 'existing_error'], true) ? 0 : 1)) {
        throw new RuntimeException('Queue regression in ' . $scenario);
    }
    ++$count;
}

foreach ([
    'existing_bad_invoice',
    'existing_bad_type',
    'existing_bad_version',
    'existing_bad_key',
    'existing_bad_id',
    'existing_bad_uuid',
    'insert_duplicate_bad_version',
    'existing_bad_uuid_syntax',
    'existing_bad_status',
    'existing_bad_id_text',
    'existing_bad_id_overflow',
    'insert_duplicate_bad_status',
] as $scenario) {
    $db = new Uc055DocumentQueueFakePdo($scenario);
    try {
        $repo->ensurePending($db, $uuid, 'PDF', 'uc055-v1', 'UC055|test');
        throw new RuntimeException('Inconsistent document job was reused: ' . $scenario);
    } catch (SifException $exception) {
        if ($exception->getCode() !== 409
            || $exception->getMessage() !== 'Document job idempotency record mismatch') {
            throw new RuntimeException('Unexpected mismatch error: ' . $scenario, 0, $exception);
        }
    }
    if ($db->inserts !== (str_starts_with($scenario, 'insert_duplicate') ? 1 : 0)) {
        throw new RuntimeException('Mismatched job was incorrectly re-enqueued: ' . $scenario);
    }
    ++$count;
}

foreach ([
    [$uuid, 'ZIP', 'v1', 'corr'],
    [$uuid, 'PDF', '', 'corr'],
    [$uuid, 'PDF', 'v1', ''],
    ['invalid', 'PDF', 'v1', 'corr'],
] as [$invoice, $type, $version, $correlation]) {
    $db = new Uc055DocumentQueueFakePdo('created');
    try {
        $repo->ensurePending($db, $invoice, $type, $version, $correlation);
        throw new RuntimeException('Invalid document job accepted');
    } catch (SifException $exception) {
        if ($exception->getCode() !== 422) {
            throw $exception;
        }
    }
    if ($db->lookups !== 0 || $db->inserts !== 0) {
        throw new RuntimeException('Invalid document job metadata reached SQL');
    }
    ++$count;
}

foreach ([['insert_execute_false', false], ['created', true]] as [$scenario, $success]) {
    $db = new Uc055DocumentQueueFakePdo($scenario);
    try {
        (new TransactionRunner($db))->run(
            fn (PDO $connection): array => $repo->ensurePending(
                $connection,
                $uuid,
                'PDF',
                'uc055-v1',
                'UC055|transaction'
            )
        );
        if (!$success) {
            throw new RuntimeException('Failed document job INSERT incorrectly committed');
        }
    } catch (SifException $exception) {
        if ($success || $exception->getCode() !== 503) {
            throw $exception;
        }
    }
    if ($db->commits !== ($success ? 1 : 0)
        || $db->rollbacks !== ($success ? 0 : 1)
        || $db->inTransaction()) {
        throw new RuntimeException('Document job transaction contract broken for ' . $scenario);
    }
    ++$count;
}

echo "UC-055 document queue boundary: {$count}/29 PASS (no database)\n";
