<?php

declare(strict_types=1);

// Owner handoff: no PDO driver, DB connection, configuration or network is used.
// Exit 1 means the expected production-code incompatibility is reproduced;
// exit 0 means both economic paths succeeded and the dependency needs re-review.
if (PHP_SAPI !== 'cli') { http_response_code(404); return; }
require_once dirname(__DIR__, 3) . '/sif/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

$ledger = $argv[1] ?? dirname(__DIR__, 3) . '/sif/src/Repository/EnrollmentFundMovementRepository.php';
if (count($argv) > 2 || !is_file($ledger)) { fwrite(STDERR, "Usage: php reproduce-shared-consumer-dependency.php [reviewed-ledger-file]\n"); exit(2); }
require_once $ledger;

/** Exact statements needed by insertOrReuseCreditCreate; unexpected SQL fails. */
final class SharedConsumerProbePdo extends PDO
{
    public const INVOICE = '11111111-1111-4111-8111-111111111111';
    public const SOURCE = '22222222-2222-4222-8222-222222222222';
    public const REFUND = '33333333-3333-4333-8333-333333333333';
    public const CREDIT = '44444444-4444-4444-8444-444444444444';
    public array $rows = [];
    public array $edges = [];
    public int $commits = 0;
    public int $rollbacks = 0;
    private bool $active = false;
    private array $before = [];

    public function __construct(string $sourceType)
    {
        $this->rows = [
            self::SOURCE => $this->row(2, self::SOURCE, $sourceType, '100.00', $sourceType === 'INTERNAL_TRANSFER' ? 27 : null, 28),
            self::REFUND => $this->row(3, self::REFUND, 'REFUND_EXIT', '10.00', 28, null),
        ];
        $this->rows[self::SOURCE]['UUID_FACTURA'] = $sourceType === 'INTERNAL_TRANSFER' ? null : self::INVOICE;
        $this->rows[self::SOURCE]['SOURCE_UUID_FACTURA'] = $sourceType === 'INTERNAL_TRANSFER' ? '55555555-5555-4555-8555-555555555555' : null;
        $this->rows[self::SOURCE]['DESTINATION_UUID_FACTURA'] = $sourceType === 'INTERNAL_TRANSFER' ? self::INVOICE : null;
        $this->rows[self::REFUND]['UUID_PAYMENT'] = '66666666-6666-4666-8666-666666666666';
        $this->edges[self::REFUND] = [$this->edge(self::REFUND, self::SOURCE, '10.00')];
    }

    private function row(int $id, string $uuid, string $type, string $amount, ?int $origin, ?int $destination): array
    {
        return ['ID' => $id, 'UUID_MOVEMENT' => $uuid, 'IDEMPOTENCY_KEY' => 'SYNTHETIC-' . $uuid,
            'MOVEMENT_TYPE' => $type, 'ORDRE' => 1, 'UUID_PAYMENT' => null, 'UUID_CREDIT' => null,
            'UUID_FACTURA' => self::INVOICE, 'ID_FACTURA_LINIA' => null, 'ID_INSC_ORIGEN' => $origin,
            'ID_INSC_DESTI' => $destination, 'IMPORT' => $amount, 'CURRENCY' => 'EUR',
            'UUID_OPERATION' => null, 'CORRELATION_ID' => str_repeat('a', 64), 'NOTES' => null,
            'REVERSES_UUID_MOVEMENT' => null, 'SOURCE_UUID_FACTURA' => null, 'DESTINATION_UUID_FACTURA' => null];
    }

    private function edge(string $consumer, string $source, string $amount): array
    {
        $row = $this->rows[$source];
        return ['ID' => 1, 'UUID_MOVEMENT' => $consumer, 'UUID_SOURCE_MOVEMENT' => $source,
            'RELATION_TYPE' => 'CONSUMES', 'ORDRE' => 1, 'IMPORT' => $amount,
            'SOURCE_LEDGER_ID' => $row['ID'], 'SOURCE_MOVEMENT_TYPE' => $row['MOVEMENT_TYPE'],
            'SOURCE_ID_INSC_DESTI' => $row['ID_INSC_DESTI'], 'SOURCE_CURRENCY' => $row['CURRENCY'],
            'SOURCE_UUID_PAYMENT' => $row['UUID_PAYMENT'], 'SOURCE_UUID_CREDIT' => $row['UUID_CREDIT'],
            'SOURCE_UUID_FACTURA' => $row['UUID_FACTURA'], 'SOURCE_DESTINATION_UUID_FACTURA' => $row['DESTINATION_UUID_FACTURA'],
            'SOURCE_REVERSED' => 0];
    }

    public function beginTransaction(): bool { $this->before = [$this->rows, $this->edges]; return $this->active = true; }
    public function inTransaction(): bool { return $this->active; }
    public function commit(): bool { ++$this->commits; $this->active = false; return true; }
    public function rollBack(): bool { [$this->rows, $this->edges] = $this->before; ++$this->rollbacks; $this->active = false; return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false { return new SharedConsumerProbeStatement($this, preg_replace('/\s+/', ' ', trim($query))); }

    public function queryRows(string $sql, array $p): array
    {
        if ($sql === 'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE') {
            return isset($this->rows[$p[0]]) ? [$this->rows[$p[0]]] : [];
        }
        if (str_contains($sql, 'WHERE IDEMPOTENCY_KEY = ?')) {
            return array_values(array_filter($this->rows, static fn(array $r): bool => $r['IDEMPOTENCY_KEY'] === $p[0]));
        }
        if (str_starts_with($sql, 'SELECT UUID_CREDIT, IMPORT_ORIGINAL, ESTAT FROM credit_balance')) {
            return [['UUID_CREDIT' => self::CREDIT, 'IMPORT_ORIGINAL' => '90.00', 'ESTAT' => 'ACTIVE']];
        }
        if (str_starts_with($sql, 'SELECT m.ID, m.UUID_MOVEMENT, m.MOVEMENT_TYPE, m.ID_INSC_ORIGEN')) {
            return array_values(array_filter($this->rows, static fn(array $r): bool => $r['ID_INSC_ORIGEN'] === $p[0] || $r['ID_INSC_DESTI'] === $p[1]));
        }
        if (str_starts_with($sql, 'INSERT INTO enrollment_fund_movement (')) {
            $row = $this->row(4, $p[0], $p[2], $p[7], $p[6], null);
            $row['IDEMPOTENCY_KEY'] = $p[1]; $row['UUID_CREDIT'] = $p[4]; $row['UUID_FACTURA'] = $p[5];
            $row['CORRELATION_ID'] = $p[10]; $this->rows[$p[0]] = $row;
            return [];
        }
        if (str_starts_with($sql, 'SELECT ID FROM enrollment_fund_movement WHERE UUID_MOVEMENT = ?')) return [[$this->rows[$p[0]]['ID']]];
        if (str_contains($sql, 'WHERE ID_INSC_ORIGEN = ? AND ID <= ?')) {
            return array_values(array_filter($this->rows, static fn(array $r): bool => $r['ID_INSC_ORIGEN'] === $p[0] && $r['ID'] <= $p[1]));
        }
        if (str_starts_with($sql, 'SELECT p.ID, p.UUID_MOVEMENT, p.UUID_SOURCE_MOVEMENT,')) return $this->edges[$p[0]] ?? [];
        if (str_starts_with($sql, 'SELECT ID, UUID_MOVEMENT, MOVEMENT_TYPE, UUID_PAYMENT,')) {
            return array_values(array_filter($this->rows, static fn(array $r): bool => $r['ID'] < $p[0] && $r['ID_INSC_DESTI'] === $p[2]));
        }
        if (str_starts_with($sql, 'SELECT COALESCE(SUM(p.IMPORT), 0)')) {
            $cents = 0;
            foreach ($this->edges as $edges) foreach ($edges as $edge) if ($edge['UUID_SOURCE_MOVEMENT'] === $p[0]) $cents += (int) str_replace('.', '', $edge['IMPORT']);
            return [[sprintf('%d.%02d', intdiv($cents, 100), $cents % 100)]];
        }
        if (str_starts_with($sql, 'INSERT INTO enrollment_fund_movement_provenance (')) {
            $this->edges[$p[0]][] = $this->edge($p[0], $p[1], $p[4]);
            return [];
        }
        throw new RuntimeException('Probe encountered an unmodelled SQL statement');
    }
}

final class SharedConsumerProbeStatement extends PDOStatement
{
    private array $rows = [];
    public function __construct(private SharedConsumerProbePdo $db, private string $sql) {}
    public function execute(?array $params = null): bool { $this->rows = $this->db->queryRows($this->sql, $params ?? []); return true; }
    public function errorCode(): ?string { return '00000'; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return array_shift($this->rows) ?? false; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function fetchColumn(int $column = 0): mixed { $row = array_shift($this->rows); return is_array($row) ? array_values($row)[$column] : false; }
}

function probe(string $type): array
{
    $db = new SharedConsumerProbePdo($type);
    $repository = new EnrollmentFundMovementRepository(new UuidGenerator());
    $before = $db->rows;
    $db->beginTransaction();
    $result = ['source_type' => $type, 'source_amount' => '100.00', 'previous_refund' => '10.00', 'new_credit' => '90.00'];
    try {
        $available = $repository->availableAmountForInscription($db, 28, true);
        if ($available !== '90.00') throw new RuntimeException('Fixture does not have the expected remaining funds');
        $credit = $repository->insertOrReuseCreditCreate($db, ['idempotency_key' => 'SYNTHETIC-CREDIT-AFTER-REFUND',
            'order' => 1, 'id_insc_origin' => 28, 'uuid_credit' => SharedConsumerProbePdo::CREDIT,
            'uuid_factura' => SharedConsumerProbePdo::INVOICE, 'amount' => '90.00', 'correlation_id' => 'SYNTHETIC-OWNER-HANDOFF']);
        if ($credit['amount'] !== '90.00' || $repository->availableAmountForInscription($db, 28, true) !== '0.00') {
            throw new RuntimeException('Credit result does not preserve the expected conservation');
        }
        $result += ['status' => 'PASS', 'economic_result' => 'credit90_provenance_valid'];
    } catch (SifException $error) {
        $result += ['status' => 'FAIL', 'exception_code' => $error->getCode(), 'exception_message' => $error->getMessage()];
    } finally {
        $db->rollBack();
    }
    $result += ['economic_commit_count' => $db->commits, 'rollback_count' => $db->rollbacks, 'fixture_unchanged_after_rollback' => $db->rows === $before];
    return $result;
}

try {
    $direct = probe('EXTERNAL_ALLOCATION');
    $transfer = probe('INTERNAL_TRANSFER');
    $bytes = file_get_contents($ledger);
    $observed = ['scope' => 'Real repository class; strict SQL-simulated PDO; no DB/network. Prior persisted REFUND fixture; upstream external validation and completed UC028 journal are intentionally not simulated.',
        'ledger_git_blob' => sha1('blob ' . strlen($bytes) . "\0" . $bytes), 'direct_control' => $direct, 'transfer_dependency' => $transfer];
    if ($direct['status'] !== 'PASS') throw new RuntimeException('Direct control failed; dependency was not isolated');
    $blocked = $transfer['status'] === 'FAIL' && ($transfer['exception_code'] ?? null) === 409
        && ($transfer['exception_message'] ?? null) === 'Refund provenance references funds of a different invoice or unverified transfer';
    $observed['dependency_status'] = $blocked ? 'FAIL_REPRODUCED_OWNER_CHANGE_REQUIRED' : 'NOT_REPRODUCED_REVIEW_REQUIRED';
    echo json_encode($observed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    exit($blocked ? 1 : 0);
} catch (Throwable $error) {
    fwrite(STDERR, 'Probe invalid: ' . $error->getMessage() . "\n");
    exit(2);
}
