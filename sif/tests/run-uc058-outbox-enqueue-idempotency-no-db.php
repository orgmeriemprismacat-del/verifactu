<?php

declare(strict_types=1);

/**
 * UC-058: the real NotificationOutboxRepository must not report a created or
 * reused notification after a silent failed SELECT/INSERT, nor bypass frozen
 * idempotency data during a duplicate-key race. PDO fake; no DB/SMTP.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1
    || in_array(strtolower(trim((string) getenv('SIF_ENV'))), ['preproduction', 'production'], true)) {
    fwrite(STDERR, "UC-058 enqueue regression is local CLI-only\n");
    exit(2);
}

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;

final class Uc058EnqueueProbePdo extends PDO
{
    public int $prepares = 0;
    public int $reads = 0;
    public int $inserts = 0;
    public ?array $insertParams = null;

    public function __construct(public string $scenario) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->prepares;
        $kind = str_contains($query, 'INSERT INTO notification_outbox') ? 'insert' : 'select';
        if (($this->scenario === 'select_prepare_false' && $kind === 'select')
            || ($this->scenario === 'insert_prepare_false' && $kind === 'insert')) {
            return false;
        }
        return new Uc058EnqueueProbeStatement($this, $kind);
    }

    public function existingRow(): array
    {
        $row = $this->insertParams !== null ? [
            'UUID_NOTIFICATION' => $this->insertParams[0],
            'IDEMPOTENCY_KEY' => $this->insertParams[1],
            'TEMPLATE_CODE' => $this->insertParams[2],
            'TEMPLATE_VERSION' => $this->insertParams[3],
            'RECIPIENT_TYPE' => $this->insertParams[4],
            'RECIPIENT_HASH' => $this->insertParams[5],
            'PAYLOAD_JSON' => $this->insertParams[6],
            'UUID_FACTURA' => $this->insertParams[7],
            'UUID_PAYMENT' => $this->insertParams[8],
            'STATUS' => 'PENDING',
            'CORRELATION_ID' => $this->insertParams[9],
        ] : [
            'UUID_NOTIFICATION' => 'deafbeef-1111-4111-8111-abcdefabcdef',
            'IDEMPOTENCY_KEY' => 'uc058:confirmed:1',
            'TEMPLATE_CODE' => 'PACK_PAYMENT_CONFIRMED',
            'TEMPLATE_VERSION' => 'v1',
            'RECIPIENT_TYPE' => 'ALUMNE',
            'RECIPIENT_HASH' => hash('sha256', 'student@example.invalid'),
            'PAYLOAD_JSON' => '{"idpag":123,"ds_order":"SYNTHETIC"}',
            'UUID_FACTURA' => null,
            'UUID_PAYMENT' => null,
            'STATUS' => 'PENDING',
            'CORRELATION_ID' => 'uc058:synthetic:1',
        ];
        if (str_starts_with($this->scenario, 'duplicate_')) {
            $row['UUID_NOTIFICATION'] = 'deafbeef-1111-4111-8111-abcdefabcdef';
        }
        if ($this->scenario === 'created_uuid_mismatch') {
            $row['UUID_NOTIFICATION'] = 'deafbeef-1111-4111-8111-abcdefabcdef';
        }
        if (in_array($this->scenario, ['duplicate_mismatch', 'created_mismatch'], true)) {
            $row['TEMPLATE_CODE'] = 'UNRELATED_TEMPLATE';
        }
        return $row;
    }
}

final class Uc058EnqueueProbeStatement extends PDOStatement
{
    public function __construct(
        private Uc058EnqueueProbePdo $db,
        private string $kind
    ) {}

    public function execute(?array $params = null): bool
    {
        if ($this->kind === 'select') {
            ++$this->db->reads;
            return !($this->db->scenario === 'select_execute_false'
                || ($this->db->scenario === 'created_read_failed' && $this->db->inserts > 0));
        }
        ++$this->db->inserts;
        $this->db->insertParams = $params;
        return !in_array($this->db->scenario, [
            'insert_execute_false', 'duplicate_silent', 'duplicate_mismatch',
            'duplicate_missing',
        ], true);
    }

    #[\ReturnTypeWillChange]
    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ) {
        if ($this->kind !== 'select') {
            throw new RuntimeException('Unexpected fetch on INSERT');
        }
        if ($this->db->scenario === 'select_fetch_error'
            || ($this->db->scenario === 'created_fetch_error' && $this->db->inserts > 0)) {
            return false;
        }
        if (in_array($this->db->scenario, ['existing', 'existing_multiple'], true)) {
            return $this->db->existingRow();
        }
        if ($this->db->inserts === 0
            || in_array($this->db->scenario, ['created_missing', 'duplicate_missing'], true)) {
            return false;
        }
        return $this->db->existingRow();
    }

    #[\ReturnTypeWillChange]
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args)
    {
        $row = $this->fetch($mode);
        if ($row === false) {
            // A failed fetch may be reported as [] by PDO in SILENT mode;
            // the repository must inspect the SQLSTATE separately.
            return [];
        }
        if ($this->db->scenario === 'existing_multiple') {
            return [$row, $row];
        }
        return [$row];
    }

    public function errorCode(): ?string
    {
        if ($this->kind === 'select') {
            if ($this->db->scenario === 'select_fetch_no_data') {
                return '02000';
            }
            return in_array($this->db->scenario, ['select_fetch_error', 'created_fetch_error'], true)
                ? 'HY000' : '00000';
        }
        return str_starts_with($this->db->scenario, 'duplicate_') ? '23000' : 'HY000';
    }

    public function rowCount(): int
    {
        return match ($this->db->scenario) {
            'insert_row_zero' => 0,
            'insert_row_two' => 2,
            default => 1,
        };
    }
}

$message = [
    'idempotency_key' => 'uc058:confirmed:1',
    'template_code' => 'PACK_PAYMENT_CONFIRMED',
    'template_version' => 'v1',
    'recipient_type' => 'ALUMNE',
    'recipient_hash' => hash('sha256', 'student@example.invalid'),
    'payload' => ['idpag' => 123, 'ds_order' => 'SYNTHETIC'],
    'correlation_id' => 'uc058:synthetic:1',
];
$repository = new NotificationOutboxRepository(new UuidGenerator());
$checks = 0;

foreach ([
    'select_prepare_false', 'select_execute_false', 'select_fetch_error',
    'insert_prepare_false', 'insert_execute_false',
    'insert_row_zero', 'insert_row_two',
    'created_missing', 'created_read_failed', 'created_fetch_error',
    'created_mismatch', 'created_uuid_mismatch',
    'existing_multiple',
    'duplicate_missing', 'duplicate_mismatch',
] as $scenario) {
    $db = new Uc058EnqueueProbePdo($scenario);
    $rejected = false;
    try {
        $repository->enqueue($db, $message);
    } catch (RuntimeException) {
        $rejected = true;
    }
    if (!$rejected) {
        throw new RuntimeException('Outbox enqueue silently accepted ' . $scenario);
    }
    if (str_starts_with($scenario, 'select_') && $db->inserts !== 0) {
        throw new RuntimeException('Failed SELECT reached INSERT: ' . $scenario);
    }
    ++$checks;
}

foreach ([
    'created_success' => [false, 1],
    'select_fetch_no_data' => [false, 1],
    'existing' => [true, 0],
    'duplicate_silent' => [true, 1],
] as $scenario => [$reused, $expectedInserts]) {
    $db = new Uc058EnqueueProbePdo($scenario);
    $result = $repository->enqueue($db, $message);
    if (($result['idempotency_reused'] ?? null) !== $reused
        || ($result['status'] ?? null) !== 'PENDING'
        || $db->inserts !== $expectedInserts
        || !is_string($result['uuid_notification'] ?? null)) {
        throw new RuntimeException('Incorrect outbox idempotency result: ' . $scenario);
    }
    ++$checks;
}

// The repository is also the persistence primitive for UC-111. This probe
// tests only outbox idempotency, NOT the separate journal/SMTP gate.
$uc111 = $message;
$uc111['idempotency_key'] = 'NOTIFY|UC111|DECISION|12345678-1234-4234-8234-123456789abc|ALUMNE';
$uc111['template_code'] = 'NOVICE_DECISION_VALIDATED_ALUMNE';
$uc111['correlation_id'] = 'NOVICE|DECISION|12345678-1234-4234-8234-123456789abc';
$uc111['payload'] = [
    'source_type' => 'CURS', 'course_code' => 'JASOM', 'inscription_id' => 123,
    'decision' => 'VALIDATED', 'recipient_resolution' => 'LEGACY_JASOM_EMAIL_HASH',
    'contains_secret_or_code' => false,
];
foreach (['created_success' => false, 'duplicate_silent' => true] as $scenario => $reused) {
    $db = new Uc058EnqueueProbePdo($scenario);
    $result = $repository->enqueue($db, $uc111);
    if (($result['idempotency_reused'] ?? null) !== $reused
        || ($result['status'] ?? null) !== 'PENDING'
        || $db->inserts !== 1) {
        throw new RuntimeException('Shared UC-111 outbox enqueue drift: ' . $scenario);
    }
    ++$checks;
}

foreach (['idempotency_key', 'template_code', 'template_version',
          'recipient_type', 'correlation_id'] as $field) {
    $invalid = $message;
    $invalid[$field] = '   ';
    $db = new Uc058EnqueueProbePdo('created_success');
    $rejected = false;
    try {
        $repository->enqueue($db, $invalid);
    } catch (SifException $error) {
        $rejected = $error->getCode() === 422;
    }
    if (!$rejected || $db->prepares !== 0 || $db->inserts !== 0) {
        throw new RuntimeException('Whitespace identity was accepted: ' . $field);
    }
    ++$checks;
}

echo "UC-058 enqueue idempotency and silent PDO: {$checks} PASS / 0 FAIL (no DB/SMTP)\n";
