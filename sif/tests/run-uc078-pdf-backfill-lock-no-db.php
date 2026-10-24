<?php

declare(strict_types=1);

// UC-078: run the REAL invoice PDF backfill service against isolated PDO
// doubles. The candidate query sees an invoice first; the locked re-read
// may see changed fiscal eligibility. No MySQL, invoice writes or --apply.
if (PHP_SAPI !== 'cli') {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;
use Prisma\Sif\Service\InvoicePdfJobRecoveryService;

final class Uc078BackfillPdo extends PDO
{
    public const UUID = '00000000-0000-4000-8000-000000000078';
    public int $begins = 0;
    public int $commits = 0;
    public int $guards = 0;
    public int $locks = 0;
    public bool $activeTransaction = false;

    public function __construct(
        public string $status,
        public string $aeat,
        public string $channel,
        public bool $rowPresent = true
    ) {}

    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        if (!str_contains($query, 'FROM factura f')
            || !str_contains($query, "TIPUS_REGISTRE = 'ALTA'")
            || !str_contains($query, "j.DOCUMENT_TYPE = 'PDF'")) {
            throw new RuntimeException('Unexpected candidate enumeration SQL');
        }
        return new Uc078BackfillStatement($this, 'candidate');
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'FROM factura') && str_contains($query, 'FOR UPDATE')) {
            // The source MUST guard against a changed row state beneath the
            // invoice lock, rather than trust the earlier SELECT of candidates.
            foreach ([
                "ESTAT_FACTURA <> 'HISTORICAL'",
                "ESTAT_AEAT <> 'NO_VERIFACTU'",
                "UPPER(SOURCE_CHANNEL) NOT IN ('MIGRACIO', 'MIGRATION')",
            ] as $required) {
                if (!str_contains($query, $required)) {
                    throw new RuntimeException('Locked SQL omitted eligibility condition: ' . $required);
                }
            }
            ++$this->locks;
            return new Uc078BackfillStatement($this, 'locked');
        }
        if (str_contains($query, 'AS already_present')) {
            ++$this->guards;
            return new Uc078BackfillStatement($this, 'already');
        }
        throw new RuntimeException('Unexpected SQL; no PDF job may be inserted by this fixture');
    }

    public function eligibleAtLock(): bool
    {
        return $this->rowPresent
            && strtoupper($this->status) !== 'HISTORICAL'
            && strtoupper($this->aeat) !== 'NO_VERIFACTU'
            && !in_array(strtoupper($this->channel), ['MIGRACIO', 'MIGRATION'], true);
    }

    public function beginTransaction(): bool { ++$this->begins; $this->activeTransaction = true; return true; }
    public function commit(): bool { ++$this->commits; $this->activeTransaction = false; return true; }
    public function rollBack(): bool { $this->activeTransaction = false; return true; }
    public function inTransaction(): bool { return $this->activeTransaction; }
}

final class Uc078BackfillStatement extends PDOStatement
{
    public function __construct(
        private Uc078BackfillPdo $db,
        private string $kind
    ) {}

    public function execute(?array $params = null): bool
    {
        if ($this->kind !== 'candidate'
            && ($params === null || $params[0] !== Uc078BackfillPdo::UUID)) {
            throw new RuntimeException('Invoice lock/guard lost its UUID parameter');
        }
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($this->kind !== 'candidate' || $mode !== PDO::FETCH_COLUMN) {
            throw new RuntimeException('Unexpected candidate fetch');
        }
        return [Uc078BackfillPdo::UUID];
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return match ($this->kind) {
            'locked' => $this->db->eligibleAtLock() ? Uc078BackfillPdo::UUID : false,
            // Eligible test row already has a PDF by the time of this guard:
            // avoid any insertion/snapshot access in a safe synthetic test.
            'already' => 1,
            default => throw new RuntimeException('Unexpected column fetch'),
        };
    }
}

$cases = [
    'historical after preview' => ['HISTORICAL', 'PENDING', 'WEB', true, 0],
    'NO_VERIFACTU after preview' => ['EMITTED', 'NO_VERIFACTU', 'WEB', true, 0],
    'MIGRACIO after preview' => ['EMITTED', 'PENDING', 'MIGRACIO', true, 0],
    'MIGRATION after preview' => ['EMITTED', 'PENDING', 'MIGRATION', true, 0],
    'invoice deleted before lock' => ['EMITTED', 'PENDING', 'WEB', false, 0],
    'eligible but job already present' => ['EMITTED', 'PENDING', 'WEB', true, 1],
];
$passed = 0;
$failed = 0;
foreach ($cases as $label => [$status, $aeat, $channel, $present, $expectedGuards]) {
    try {
        $db = new Uc078BackfillPdo($status, $aeat, $channel, $present);
        $service = new InvoicePdfJobRecoveryService(
            $db,
            new TransactionRunner($db),
            new DocumentJobRepository(),
            new InvoiceDocumentSnapshotRepository(),
            'uc004-fiscal-pdf-v1'
        );
        $result = $service->run(1, true);
        if (($result['ok'] ?? false) !== true
            || $result['candidates'] !== 1
            || $result['enqueued'] !== 0
            || $result['failed'] !== 0
            || $result['already_reconciled'] !== 1
            || $db->locks !== 1
            || $db->guards !== $expectedGuards
            || $db->begins !== 1
            || $db->commits !== 1) {
            throw new RuntimeException('Failed invoice eligibility/recovery contract: ' . json_encode($result));
        }
        echo '[PASS] ', $label, PHP_EOL;
        ++$passed;
    } catch (Throwable $error) {
        echo '[FAIL] ', $label, ': ', $error->getMessage(), PHP_EOL;
        ++$failed;
    }
}
// In DRY_RUN, not even the fake invoice lock should run.
try {
    $db = new Uc078BackfillPdo('EMITTED', 'PENDING', 'WEB');
    $service = new InvoicePdfJobRecoveryService(
        $db, new TransactionRunner($db), new DocumentJobRepository(),
        new InvoiceDocumentSnapshotRepository(), 'uc004-fiscal-pdf-v1'
    );
    $report = $service->run(1, false);
    if ($report['mode'] !== 'DRY_RUN' || $report['candidates'] !== 1
        || $db->begins !== 0 || $db->locks !== 0 || $db->guards !== 0) {
        throw new RuntimeException('Dry-run mutated or locked a fiscal invoice');
    }
    ++$passed;
    echo '[PASS] dry-run never acquires invoice locks', PHP_EOL;
} catch (Throwable $error) {
    ++$failed;
    echo '[FAIL] dry-run: ', $error->getMessage(), PHP_EOL;
}
echo "UC-078 PDF backfill lock revalidation: {$passed} PASS, {$failed} FAIL\n";
exit($passed === 7 && $failed === 0 ? 0 : 1);
