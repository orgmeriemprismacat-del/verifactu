<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Support;

use Prisma\Sif\Aeat\{FiscalMapper, RecordFactory};
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

/** SQLite in-memory SQL fixture. FOR UPDATE and advisory locks are NOT emulated. */
final class SubsanationDatabase extends \PDO
{
    public string $uuid = '11111111-1111-4111-8111-111111111111';
    public int $commits = 0;
    public ?int $failCommitAt = null;
    public bool $durableOnFailure = false;
    public ?string $failPrepareContaining = null;
    public array $executedSql = [];

    public function __construct(string $state = 'REJECTED')
    {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->sqliteCreateFunction('NOW', static fn (): string => '2026-10-26 12:00:00');
        $this->exec('PRAGMA foreign_keys = ON');
        $this->exec('CREATE TABLE factura (UUID_FACTURA TEXT PRIMARY KEY, NUM_VISIBLE TEXT,
            TIPUS_FACTURA TEXT, ESTAT_FACTURA TEXT, ESTAT_AEAT TEXT, DATA_EMISSIO TEXT,
            BILLING_NOM_RAO TEXT, BILLING_NIF_CIF TEXT, TOTAL TEXT)');
        $this->exec('CREATE TABLE factura_registres (ID INTEGER PRIMARY KEY AUTOINCREMENT,
            UUID_FACTURA TEXT REFERENCES factura(UUID_FACTURA), FISCAL_ORDER INTEGER UNIQUE,
            TIPUS_REGISTRE TEXT, HASH_FACT TEXT, HASH_FACT_ANT TEXT, PAYLOAD_JSON TEXT,
            ESTAT_AEAT TEXT DEFAULT "PENDING", DATE_SENT TEXT)');
        $this->exec('CREATE TABLE fiscal_chain_state (ID INTEGER PRIMARY KEY, LAST_FISCAL_ORDER INTEGER, LAST_HASH TEXT)');
        $this->exec('CREATE TABLE fiscal_queue (ID INTEGER PRIMARY KEY AUTOINCREMENT, UUID_FACTURA TEXT,
            IDEMPOTENCY_KEY TEXT UNIQUE, PAYLOAD_JSON TEXT, STATUS TEXT DEFAULT "PENDING", ATTEMPTS INTEGER DEFAULT 0)');
        $this->exec('CREATE TABLE factura_registre_control (ID INTEGER PRIMARY KEY AUTOINCREMENT,
            FACTURA_REGISTRE_ID INTEGER UNIQUE REFERENCES factura_registres(ID),
            PREVIOUS_REGISTRE_ID INTEGER REFERENCES factura_registres(ID), RECORD_ACTION TEXT,
            CORRECTION_KIND TEXT, REJECTION_PREVIOUS INTEGER, WITHOUT_PREVIOUS_RECORD INTEGER,
            XML_HASH TEXT, GENERATOR_VERSION TEXT, CORRELATION_ID TEXT)');
        $this->exec('CREATE TABLE sif_audit_event (ID INTEGER PRIMARY KEY AUTOINCREMENT, UUID_EVENT TEXT UNIQUE,
            REQUEST_ID TEXT, CORRELATION_ID TEXT, CAUSATION_ID TEXT, ACTION TEXT, RESULT TEXT,
            RESOURCE_TYPE TEXT, RESOURCE_ID TEXT, SOURCE_ENVIRONMENT TEXT, SOURCE_CHANNEL TEXT,
            ACTOR_TYPE TEXT, ACTOR_ID TEXT, ACTOR_ROLE TEXT, REASON_CODE TEXT, BEFORE_HASH TEXT,
            AFTER_HASH TEXT, CHANGESET_JSON TEXT, ERROR_CODE TEXT, OCCURRED_AT TEXT, RECORDED_AT TEXT)');
        $payload = Fixtures::invoicePayload();
        $snapshot = ['version' => 1, 'invoice' => ['number' => 'A2026/000001', 'type' => 'F1',
            'issued_at' => '2026-10-01T12:00:00+02:00', 'billing' => $payload['billing'],
            'totals' => $payload['totals'], 'lines' => $payload['lines'], 'description' => 'Formació'],
            'issuer' => ['name' => 'EMISOR TEST', 'nif' => '89890001K'],
            'system' => ['producer_name' => 'PRODUCTOR TEST', 'producer_nif' => '89890001K',
                'name' => 'SIF TEST', 'id' => 'PM', 'version' => 'TEST', 'installation_id' => 'SYNTHETIC']];
        $mapped = (new FiscalMapper())->map($snapshot);
        // Simulate an older, syntactically valid mapper whose registration text
        // disagreed with the issued invoice. The invoice itself stays immutable.
        $mapped['aeat_fields']['DescripcionOperacion'] = 'TEXT ERRONI DEL REGISTRE';
        $aeat = (new RecordFactory())->freeze('RegistroAlta', $mapped['aeat_header'], $mapped['aeat_fields'],
            null, new \DateTimeImmutable('2026-10-01T12:00:00+02:00'));
        $record = ['uuid_factura' => $this->uuid, 'num_visible' => 'A2026/000001', 'fiscal_order' => 1,
            'type' => 'F1', 'fiscal_snapshot' => $snapshot,
            'fiscal_snapshot_sha256' => (new PayloadIdempotencyValidator())->calculateHash($snapshot), 'aeat' => $aeat];
        $hash = (new HashCalculator())->calculate($record, null);
        $this->prepare('INSERT INTO factura VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
            $this->uuid, 'A2026/000001', 'F1', 'ISSUED', $state, '2026-10-01 12:00:00',
            $payload['billing']['name'], $payload['billing']['nif'], '120.00']);
        $this->prepare('INSERT INTO factura_registres (UUID_FACTURA,FISCAL_ORDER,TIPUS_REGISTRE,HASH_FACT,PAYLOAD_JSON,ESTAT_AEAT) VALUES (?,1,?,?,?,?)')
            ->execute([$this->uuid, 'ALTA', $hash, json_encode($record, JSON_THROW_ON_ERROR), $state]);
        $this->prepare('INSERT INTO fiscal_chain_state VALUES (1,1,?)')->execute([$hash]);
        $this->prepare('INSERT INTO fiscal_queue (UUID_FACTURA,IDEMPOTENCY_KEY,PAYLOAD_JSON,STATUS,ATTEMPTS) VALUES (?,?,?,?,?)')
            ->execute([$this->uuid, 'AEAT|ORIGINAL', json_encode($record, JSON_THROW_ON_ERROR), $state === 'PENDING' ? 'PENDING' : 'SENT', $state === 'PENDING' ? 0 : 1]);
    }

    private function sql(string $sql): string
    {
        $this->executedSql[] = $sql;
        if ($this->failPrepareContaining !== null && str_contains($sql, $this->failPrepareContaining)) {
            throw new \PDOException('Injected SQL boundary failure');
        }
        if (str_contains($sql, 'GET_LOCK(') || str_contains($sql, 'RELEASE_LOCK(')) {
            return 'SELECT CASE WHEN ? IS NOT NULL THEN 1 ELSE 0 END';
        }
        return preg_replace('/\s+FOR UPDATE\b/i', '', $sql);
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return parent::prepare($this->sql($query), $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$args): \PDOStatement|false
    {
        return parent::query($this->sql($query), $fetchMode, ...$args);
    }

    public function commit(): bool
    {
        $this->commits++;
        if ($this->commits === $this->failCommitAt) {
            if ($this->durableOnFailure) {
                parent::commit();
            }
            return false;
        }
        return parent::commit();
    }

    public function countRows(string $table): int
    {
        return (int) $this->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
    }
}
