<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Support;

use Prisma\Sif\Aeat\{FiscalMapper, RecordFactory, ResponseParser, XmlCodec};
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
        $this->sqliteCreateFunction('JSON_UNQUOTE', static fn (mixed $value): mixed => $value);
        $this->exec('PRAGMA foreign_keys = ON');
        $this->exec('CREATE TABLE factura (UUID_FACTURA TEXT PRIMARY KEY, NUM_VISIBLE TEXT,
            TIPUS_FACTURA TEXT, ESTAT_FACTURA TEXT, ESTAT_AEAT TEXT, DATA_EMISSIO TEXT,
            BILLING_NOM_RAO TEXT, BILLING_NIF_CIF TEXT, TOTAL TEXT)');
        $this->exec('CREATE TABLE factura_registres (ID INTEGER PRIMARY KEY AUTOINCREMENT,
            UUID_FACTURA TEXT REFERENCES factura(UUID_FACTURA), FISCAL_ORDER INTEGER UNIQUE,
            TIPUS_REGISTRE TEXT, HASH_FACT TEXT, HASH_FACT_ANT TEXT, PAYLOAD_JSON TEXT,
            ESTAT_AEAT TEXT DEFAULT "PENDING", DATE_SENT TEXT, XML_PAYLOAD TEXT, AEAT_RESPONSE_JSON TEXT,
            DATE_CREATED TEXT DEFAULT "2026-10-26 12:00:00")');
        $this->exec('CREATE TABLE fiscal_chain_state (ID INTEGER PRIMARY KEY, LAST_FISCAL_ORDER INTEGER, LAST_HASH TEXT)');
        $this->exec('CREATE TABLE fiscal_queue (ID INTEGER PRIMARY KEY AUTOINCREMENT, UUID_FACTURA TEXT,
            IDEMPOTENCY_KEY TEXT UNIQUE, PAYLOAD_JSON TEXT, STATUS TEXT DEFAULT "PENDING", ATTEMPTS INTEGER DEFAULT 0,
            CREATED_AT TEXT DEFAULT "2026-10-26 12:00:00", NEXT_RETRY_AT TEXT, LOCKED_AT TEXT,
            CLAIM_TOKEN TEXT, LAST_ERROR TEXT, AEAT_CSV TEXT, AEAT_ERROR_CODE TEXT,
            AEAT_ERROR_MESSAGE TEXT, FLOW_WAIT_SECONDS INTEGER, SENT_AT TEXT)');
        $this->exec('CREATE TABLE aeat_submission_attempt (ID INTEGER PRIMARY KEY AUTOINCREMENT,
            UUID_ATTEMPT TEXT UNIQUE, FACTURA_REGISTRE_ID INTEGER REFERENCES factura_registres(ID),
            FISCAL_QUEUE_ID INTEGER REFERENCES fiscal_queue(ID), ATTEMPT_NO INTEGER,
            ENVIRONMENT TEXT, ENDPOINT_CODE TEXT, RELEASE_ID TEXT, REQUEST_HASH TEXT,
            EVIDENCE_ID TEXT, EVIDENCE_RESPONSE_SHA256 TEXT, EVIDENCE_HTTP_STATUS INTEGER,
            RESPONSE_HTTP_CODE INTEGER, RESPONSE_CODE TEXT, RESPONSE_CSV TEXT, RESPONSE_JSON TEXT,
            STATUS TEXT, ERROR_CODE TEXT, ERROR_DETAIL TEXT, STARTED_AT TEXT, FINISHED_AT TEXT,
            CREATED_AT TEXT DEFAULT "2026-10-26 12:00:00",
            UNIQUE (FACTURA_REGISTRE_ID, ATTEMPT_NO))');
        $this->exec('CREATE TABLE aeat_worker_state (ID INTEGER PRIMARY KEY, NEXT_SEND_AT TEXT)');
        $this->exec('INSERT INTO aeat_worker_state (ID) VALUES (1)');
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
            ->execute([$this->uuid, 'AEAT|ORIGINAL', json_encode($record, JSON_THROW_ON_ERROR), 'PENDING', 0]);
        if (in_array($state, ['ACCEPTED', 'ACCEPTED_WITH_ERRORS', 'REJECTED'], true)) {
            $this->setTerminal(1, $state);
        }
    }

    /**
     * Synthetic, locally anchored ledger/response, never real AEAT evidence.
     * This seeds the state persisted by UC077; it does not execute its worker.
     * Repeated calls append a new attempt, allowing stale-approval regressions.
     */
    public function setTerminal(int $recordId, string $status, array $responseOverrides = []): array
    {
        $lineState = match ($status) {
            'ACCEPTED' => 'Correcto', 'ACCEPTED_WITH_ERRORS' => 'AceptadoConErrores',
            'REJECTED' => 'Incorrecto', default => throw new \InvalidArgumentException('Invalid fixture terminal'),
        };
        $stmt = $this->prepare('SELECT * FROM factura_registres WHERE ID = ?');
        $stmt->execute([$recordId]);
        $record = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($record)) throw new \RuntimeException('Fixture record unavailable');
        $payload = json_decode($record['PAYLOAD_JSON'], true, 64, JSON_THROW_ON_ERROR);
        $stmt = $this->prepare('SELECT * FROM fiscal_queue WHERE UUID_FACTURA = ? ORDER BY ID');
        $stmt->execute([$record['UUID_FACTURA']]);
        $queue = null;
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $queued = json_decode($row['PAYLOAD_JSON'], true, 64, JSON_THROW_ON_ERROR);
            if (($queued['fiscal_order'] ?? null) !== $payload['fiscal_order']) continue;
            if ($queue !== null) throw new \RuntimeException('Ambiguous fixture queue');
            $queue = $row;
        }
        if (!is_array($queue)) throw new \RuntimeException('Fixture queue unavailable');
        $stmt = $this->prepare('SELECT COALESCE(MAX(ATTEMPT_NO),0) FROM aeat_submission_attempt WHERE FISCAL_QUEUE_ID = ?');
        $stmt->execute([$queue['ID']]);
        $attemptNo = (int) $stmt->fetchColumn() + 1;
        $attemptUuid = sprintf('31000000-0000-4000-8000-%012x', $recordId * 65536 + $attemptNo);
        $evidenceId = '20261028T120000Z-' . substr(hash('sha256', $attemptUuid), 0, 24);
        $xml = (new XmlCodec())->request($payload['aeat']);
        $remoteXml = AeatFixtures::response($payload['aeat'], $lineState);
        $response = array_replace((new ResponseParser())->parse($remoteXml, $payload['aeat'])['response'],
            ['evidence_id' => $evidenceId, 'evidence_http_status' => 200], $responseOverrides);
        $json = json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $this->prepare('INSERT INTO aeat_submission_attempt (
            UUID_ATTEMPT,FACTURA_REGISTRE_ID,FISCAL_QUEUE_ID,ATTEMPT_NO,ENVIRONMENT,ENDPOINT_CODE,
            REQUEST_HASH,EVIDENCE_ID,EVIDENCE_RESPONSE_SHA256,EVIDENCE_HTTP_STATUS,RESPONSE_HTTP_CODE,
            RESPONSE_CODE,RESPONSE_CSV,RESPONSE_JSON,STATUS,STARTED_AT,FINISHED_AT)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute([
                $attemptUuid, $recordId, $queue['ID'], $attemptNo, 'preproduction', 'AEAT_WORKER',
                hash('sha256', $xml), $evidenceId, hash('sha256', $remoteXml), 200, 200,
                $lineState, $response['csv'] ?? null, $json, $status,
                '2026-10-28 12:00:00.000000', '2026-10-28 12:00:01.000000']);
        $this->prepare('UPDATE factura_registres SET ESTAT_AEAT=?,XML_PAYLOAD=?,AEAT_RESPONSE_JSON=?,DATE_SENT=? WHERE ID=?')
            ->execute([$status, $xml, $json, '2026-10-28 12:00:01', $recordId]);
        $this->prepare('UPDATE fiscal_queue SET STATUS=?,ATTEMPTS=?,SENT_AT=?,LOCKED_AT=NULL,CLAIM_TOKEN=NULL,
            NEXT_RETRY_AT=NULL,LAST_ERROR=NULL,AEAT_CSV=?,FLOW_WAIT_SECONDS=? WHERE ID=?')->execute([
                $status === 'REJECTED' ? 'DEAD_LETTER' : 'SENT', $attemptNo, '2026-10-28 12:00:01',
                $response['csv'] ?? null, $response['flow_wait_seconds'] ?? null, $queue['ID']]);
        $this->prepare('UPDATE factura SET ESTAT_AEAT=? WHERE UUID_FACTURA=?')->execute([$status, $record['UUID_FACTURA']]);
        return ['record_id' => $recordId, 'queue_id' => (int) $queue['ID'],
            'attempt_uuid' => $attemptUuid, 'evidence_id' => $evidenceId];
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
        // Compatibility expressions only: these do NOT emulate MySQL clock,
        // timezone, DATE_SUB edge cases, row locks or advisory lock concurrency.
        $sql = preg_replace('/DATE_SUB\(NOW\(\),\s*INTERVAL\s+\?\s+SECOND\)/i',
            "datetime(NOW(), '-' || ? || ' seconds')", $sql);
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
