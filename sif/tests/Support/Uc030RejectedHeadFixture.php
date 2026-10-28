<?php
declare(strict_types=1);

/**
 * Synthetic SQLite-only UC030 fixture. Real fiscal writers, audit and attempt
 * repositories execute SQL against an in-memory database. FOR UPDATE and the
 * advisory locks are syntax adapters, not a MySQL concurrency qualification.
 */
require_once __DIR__ . '/CommonRecordCaseFixture.php';
require_once __DIR__ . '/AeatFixtures.php';

use Prisma\Sif\Aeat\{ResponseParser, XmlCodec};
use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\AeatSubmissionAttemptRepository;
use Prisma\Sif\Service\{AeatRejectedHeadPolicy, AeatRejectedHeadReviewService, FiscalCorrectionCaseRuntime};
use Prisma\Sif\Tests\Support\AeatFixtures;

/** Deliberately reproduce PDO silent failures without changing production PDO settings. */
final class Uc030RejectedHeadStatement extends PDOStatement
{
    public ?string $syntheticOriginalSql = null;

    protected function __construct(private Uc030RejectedHeadDatabase $database) {}

    public function execute(?array $params = null): bool
    {
        $needle = $this->database->falseExecuteContaining;
        if ($needle !== null && str_contains($this->syntheticOriginalSql ?? $this->queryString, $needle)) return false;
        return parent::execute($params);
    }
}

final class Uc030RejectedHeadDatabase extends PDO
{
    public string $uuid = '11111111-1111-4111-8111-111111111111';
    public string $clock = '2026-10-28 12:00:00';
    public array $executedSql = [];
    public ?string $failPrepareContaining = null;
    public ?string $falsePrepareContaining = null;
    public ?string $falseExecuteContaining = null;
    public bool $releaseLockReturnsZero = false;
    public bool $loseNextCommitAcknowledgement = false;

    public function __construct(PDO $seed)
    {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->sqliteCreateFunction('NOW', fn (mixed ...$ignored): string => $this->clock);
        $this->sqliteCreateFunction('DATABASE', static fn (): string => 'uc030_memory_fixture');
        $this->sqliteCreateFunction('JSON_UNQUOTE', static fn (mixed $value): mixed => $value);
        $tables = $seed->query("SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY rowid")
            ->fetchAll(PDO::FETCH_ASSOC);
        foreach ($tables as $table) parent::exec($table['sql']);
        foreach ($tables as $table) {
            $rows = $seed->query('SELECT * FROM ' . $table['name'])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $statement = parent::prepare('INSERT INTO ' . $table['name'] . ' (' . implode(',', array_keys($row))
                    . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')');
                $statement->execute(array_values($row));
            }
        }
        parent::exec('PRAGMA foreign_keys = ON');
        foreach (['XML_PAYLOAD TEXT', 'AEAT_RESPONSE_JSON TEXT'] as $column) {
            parent::exec('ALTER TABLE factura_registres ADD COLUMN ' . $column);
        }
        foreach (['LOCKED_AT TEXT', 'CLAIM_TOKEN TEXT', 'NEXT_RETRY_AT TEXT', 'LAST_ERROR TEXT',
            'AEAT_CSV TEXT', 'AEAT_ERROR_CODE TEXT', 'AEAT_ERROR_MESSAGE TEXT', 'FLOW_WAIT_SECONDS INTEGER',
            'SENT_AT TEXT'] as $column) {
            parent::exec('ALTER TABLE fiscal_queue ADD COLUMN ' . $column);
        }
        parent::exec('CREATE TABLE aeat_worker_state (ID INTEGER PRIMARY KEY, NEXT_SEND_AT TEXT)');
        parent::exec('INSERT INTO aeat_worker_state (ID) VALUES (1)');
        parent::exec('CREATE TABLE aeat_submission_attempt (ID INTEGER PRIMARY KEY AUTOINCREMENT,
            UUID_ATTEMPT TEXT UNIQUE, FACTURA_REGISTRE_ID INTEGER REFERENCES factura_registres(ID),
            FISCAL_QUEUE_ID INTEGER REFERENCES fiscal_queue(ID), ATTEMPT_NO INTEGER,
            ENVIRONMENT TEXT, ENDPOINT_CODE TEXT, RELEASE_ID TEXT, REQUEST_HASH TEXT, EVIDENCE_ID TEXT,
            STATUS TEXT, STARTED_AT TEXT, FINISHED_AT TEXT, RESPONSE_CODE TEXT, RESPONSE_CSV TEXT,
            RESPONSE_JSON TEXT, ERROR_CODE TEXT, ERROR_DETAIL TEXT, EVIDENCE_RESPONSE_SHA256 TEXT,
            EVIDENCE_HTTP_STATUS INTEGER, UNIQUE(FACTURA_REGISTRE_ID, ATTEMPT_NO))');
        parent::exec('CREATE TABLE factura_rectificacio (UUID_FACTURA_RECTIFICATIVA TEXT, UUID_FACTURA_RECTIFICADA TEXT)');
        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [Uc030RejectedHeadStatement::class, [$this]]);
    }

    private function translate(string $sql): string
    {
        $this->executedSql[] = $sql;
        if ($this->failPrepareContaining !== null && str_contains($sql, $this->failPrepareContaining)) {
            throw new PDOException('Synthetic UC030 persistence failure');
        }
        if (str_contains($sql, 'RELEASE_LOCK(') && $this->releaseLockReturnsZero) {
            return 'SELECT CASE WHEN ? IS NOT NULL THEN 0 ELSE 0 END';
        }
        if (str_contains($sql, 'GET_LOCK(') || str_contains($sql, 'RELEASE_LOCK(')) {
            return 'SELECT CASE WHEN ? IS NOT NULL THEN 1 ELSE 0 END';
        }
        $sql = preg_replace('/\s+FOR UPDATE\b/i', '', $sql);
        $sql = preg_replace('/\bINSERT IGNORE INTO\b/i', 'INSERT OR IGNORE INTO', $sql);
        $sql = preg_replace('/DATE_ADD\(NOW\(\), INTERVAL \? SECOND\)/i', "datetime(NOW(), '+' || ? || ' seconds')", $sql);
        return preg_replace('/DATE_SUB\(NOW\(\), INTERVAL \? SECOND\)/i', "datetime(NOW(), '-' || ? || ' seconds')", $sql);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $translated = $this->translate($query);
        if ($this->falsePrepareContaining !== null && str_contains($query, $this->falsePrepareContaining)) return false;
        $statement = parent::prepare($translated, $options);
        if ($statement instanceof Uc030RejectedHeadStatement) $statement->syntheticOriginalSql = $query;
        return $statement;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        return parent::query($this->translate($query), $fetchMode, ...$args);
    }

    public function exec(string $statement): int|false
    {
        return parent::exec($this->translate($statement));
    }

    public function commit(): bool
    {
        $committed = parent::commit();
        if ($this->loseNextCommitAcknowledgement) {
            $this->loseNextCommitAcknowledgement = false;
            return false; // Durable COMMIT, lost acknowledgement only.
        }
        return $committed;
    }

    public function countRows(string $table): int
    {
        return (int) $this->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
    }
}

function uc030RejectedHeadFixture(string $headType = 'ANULACIO'): object
{
    if (!in_array($headType, ['ALTA', 'ANULACIO'], true)) throw new InvalidArgumentException('Unsupported synthetic head');
    $f = commonRecordFixture('ACCEPTED');
    $f->db = new Uc030RejectedHeadDatabase($f->db);
    $f->core = FiscalCorrectionCaseRuntime::make($f->db, $f->config);
    if ($headType === 'ANULACIO') {
        $first = $f->core->handle($f->actor, commonRecordRequest($f));
        $f->rejectedResult = commonRecordConfirm($f, $first);
    }
    $head = $f->db->query('SELECT * FROM fiscal_queue ORDER BY ID DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    $f->headQueueId = (int) $head['ID'];
    $f->db->prepare("UPDATE fiscal_queue SET STATUS = 'PROCESSING', ATTEMPTS = 1,
        LOCKED_AT = NOW(), CLAIM_TOKEN = 'synthetic-first-rejection' WHERE ID = ?")->execute([$f->headQueueId]);
    $head = $f->db->query('SELECT * FROM fiscal_queue WHERE ID = ' . $f->headQueueId)->fetch(PDO::FETCH_ASSOC);
    $payload = json_decode($head['PAYLOAD_JSON'], true, 64, JSON_THROW_ON_ERROR);
    $f->headFiscalOrder = $payload['fiscal_order'];
    $ledger = new AeatSubmissionAttemptRepository('preproduction');
    $attempt = $ledger->begin($f->db, $head, $payload);
    $f->attemptUuid = $attempt['uuid_attempt'];
    $xml = AeatFixtures::response($payload['aeat'], 'Incorrecto');
    $parsed = (new ResponseParser())->parse($xml, $payload['aeat']);
    $response = $parsed['response'] + ['evidence_id' => $attempt['evidence_id'], 'evidence_http_status' => 200];
    $ledger->anchorEvidenceResponse($f->db, $f->attemptUuid, $attempt['evidence_id'], hash('sha256', $xml), 200);
    $ledger->complete($f->db, $f->attemptUuid, 'REJECTED', $response);
    // Materialize the terminal projection only. The rejected wire response and
    // immutable request/response anchor above use the real canonical methods.
    $f->db->prepare("UPDATE fiscal_queue SET STATUS = 'DEAD_LETTER', LOCKED_AT = NULL,
        CLAIM_TOKEN = NULL, SENT_AT = NOW(), AEAT_CSV = ? WHERE ID = ?")
        ->execute([$response['csv'], $f->headQueueId]);
    $f->db->prepare("UPDATE factura_registres SET ESTAT_AEAT = 'REJECTED', XML_PAYLOAD = ?,
        AEAT_RESPONSE_JSON = ?, DATE_SENT = NOW() WHERE FISCAL_ORDER = ?")
        ->execute([(new XmlCodec())->request($payload['aeat']),
            json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $f->headFiscalOrder]);
    $f->db->exec("UPDATE factura SET ESTAT_AEAT = 'REJECTED'");
    $request = commonRecordRequest($f);
    $request['operation_request_id'] = '20000000-0000-4000-8000-000000000002';
    $f->actor['request_id'] = '10000000-0000-4000-8000-000000000002';
    $next = $f->core->handle($f->actor, $request);
    commonRecordAssert($next['state'] === 'PROPOSED' && $next['proposal']['display']['mode'] === 'RECHAZO_PREVIO',
        'Fixture must obtain its successor through the real canonical approval');
    $f->successorResult = commonRecordConfirm($f, $next);
    $f->successorQueueId = (int) $f->db->query('SELECT MAX(ID) FROM fiscal_queue')->fetchColumn();
    $f->successorFiscalOrder = $f->successorResult['result']['fiscal_order'];
    $f->context = ['source_environment' => 'test', 'submission_environment' => 'preproduction', 'release_id' => null];
    $f->policy = new AeatRejectedHeadPolicy(['enabled' => true, 'review_roles' => ['SYNTHETIC_STAFF']]);
    $f->review = new AeatRejectedHeadReviewService(new TransactionRunner($f->db), $f->policy, $f->context);
    $f->previewRequest = ['action' => 'preview', 'head_queue_id' => $f->headQueueId,
        'successor_queue_id' => $f->successorQueueId, 'attempt_uuid' => $f->attemptUuid];
    return $f;
}

function uc030ReviewCommand(object $f, ?array $preview = null): array
{
    $preview ??= $f->review->handle($f->actor, $f->previewRequest);
    return array_replace($f->previewRequest, ['action' => 'confirm',
        'command_id' => '30000000-0000-4000-8000-000000000001',
        'expected_fingerprint' => $preview['proof_fingerprint'],
        'reason' => 'Synthetic human review of the anchored rejection and approved continuation.', 'confirmed' => true]);
}

function uc030FiscalSnapshot(PDO $db): array
{
    $snapshot = [];
    foreach (['factura', 'factura_registres', 'fiscal_chain_state', 'fiscal_queue',
        'factura_registre_control', 'aeat_submission_attempt', 'aeat_worker_state'] as $table) {
        $snapshot[$table] = $db->query('SELECT * FROM ' . $table . ' ORDER BY rowid')->fetchAll(PDO::FETCH_ASSOC);
    }
    return $snapshot;
}

final class Uc030AcceptedSyntheticTransport implements AeatTransport
{
    public int $calls = 0;
    public array $orders = [];

    public function send(array $fiscalPayload): array
    {
        ++$this->calls;
        $this->orders[] = $fiscalPayload['fiscal_order'];
        $xml = AeatFixtures::response($fiscalPayload['aeat'], 'Correcto');
        $result = (new ResponseParser())->parse($xml, $fiscalPayload['aeat']);
        $result['response']['evidence_id'] = $fiscalPayload['_sif_submission_attempt']['evidence_id'];
        $result['response']['evidence_http_status'] = 200;
        $result['request_xml'] = (new XmlCodec())->request($fiscalPayload['aeat']);
        return $result;
    }
}
