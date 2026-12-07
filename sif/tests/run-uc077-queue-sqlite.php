<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Aeat\{ResponseParser, SerialWorker, XmlCodec};
use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\AeatNotSentException;
use Prisma\Sif\Repository\{AeatSubmissionAttemptRepository, FiscalQueueIncidentRepository, FiscalQueueRepository};
use Prisma\Sif\Service\{FiscalQueueProcessor, FiscalSubsanationWorkflow, PayloadIdempotencyValidator};
use Prisma\Sif\Tests\Support\{AeatFixtures, Assert, SubsanationDatabase};

/** Real repositories and transactions with synthetic SQLite data. This adapter
 * translates SQL expressions and substitutes advisory-lock success; it does NOT
 * qualify MySQL clocks, row/advisory locks, DDL, isolation or concurrency. */
final class Uc077Sqlite extends PDO
{
    public bool $failIntegrityRead = false;

    public function __construct()
    {
        parent::__construct('sqlite::memory:');
        $this->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->sqliteCreateFunction('NOW', static fn (...$args) => date('Y-m-d H:i:s'));
        $this->sqliteCreateFunction('JSON_UNQUOTE', static fn (mixed $value): mixed => $value);
        $this->sqliteCreateFunction('DATABASE', static fn (): string => 'synthetic_uc031_worker');
        $this->sqliteCreateFunction('GET_LOCK', static fn (...$args): int => 1);
        $this->sqliteCreateFunction('RELEASE_LOCK', static fn (...$args): int => 1);
    }

    private function sql(string $sql): string
    {
        if ($this->failIntegrityRead && str_contains($sql, 'SELECT PAYLOAD_JSON, HASH_FACT')) {
            throw new PDOException('Synthetic database read unavailable');
        }
        $sql = preg_replace('/DATE_ADD\(NOW\(\), INTERVAL ([0-9]+) SECOND\)/', "datetime(NOW(), '+$1 seconds')", $sql);
        $sql = str_replace('DATE_ADD(NOW(), INTERVAL ? SECOND)', "datetime(NOW(), '+' || ? || ' seconds')", $sql);
        $sql = str_replace('DATE_SUB(NOW(), INTERVAL ? SECOND)', "datetime(NOW(), '-' || ? || ' seconds')", $sql);
        $sql = str_replace('DATE_SUB(FROM_UNIXTIME(?), INTERVAL ? SECOND)', "datetime(?, 'unixepoch', '-' || ? || ' seconds')", $sql);
        return str_replace(' FOR UPDATE', '', $sql);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare($this->sql($query), $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        return $fetchMode === null ? parent::query($this->sql($query))
            : parent::query($this->sql($query), $fetchMode, ...$fetchModeArgs);
    }

    public function exec(string $statement): int|false
    {
        return parent::exec($this->sql(str_replace('INSERT IGNORE INTO', 'INSERT OR IGNORE INTO', $statement)));
    }
}

function database(): Uc077Sqlite
{
    $db = new Uc077Sqlite();
    // Minimal synthetic schema for these repository paths, not a migration substitute.
    $tables = [
        'factura' => 'UUID_FACTURA TEXT PRIMARY KEY, TIPUS_FACTURA TEXT, ESTAT_AEAT TEXT',
        'factura_rectificacio' => 'UUID_FACTURA_RECTIFICATIVA TEXT, UUID_FACTURA_RECTIFICADA TEXT',
        'factura_registres' => 'ID INTEGER PRIMARY KEY, UUID_FACTURA TEXT, FISCAL_ORDER INTEGER, PAYLOAD_JSON TEXT, HASH_FACT TEXT, HASH_FACT_ANT TEXT, XML_PAYLOAD TEXT, AEAT_RESPONSE_JSON TEXT, ESTAT_AEAT TEXT, DATE_SENT TEXT',
        'fiscal_queue' => 'ID INTEGER PRIMARY KEY, UUID_FACTURA TEXT, PAYLOAD_JSON TEXT, STATUS TEXT, ATTEMPTS INTEGER DEFAULT 0, LOCKED_AT TEXT, CLAIM_TOKEN TEXT, LAST_ERROR TEXT, NEXT_RETRY_AT TEXT, AEAT_CSV TEXT, AEAT_ERROR_CODE TEXT, AEAT_ERROR_MESSAGE TEXT, FLOW_WAIT_SECONDS INTEGER, SENT_AT TEXT',
        'errors_verifactu' => 'ID INTEGER PRIMARY KEY, UUID_INCIDENT TEXT, UUID_FACTURA TEXT, UUID_PAYMENT TEXT, RESOURCE_TYPE TEXT, RESOURCE_ID TEXT, SOURCE_TYPE TEXT, SOURCE_ID TEXT, TIPUS_INCIDENCIA TEXT, SEVERITY TEXT, ASSIGNED_TO TEXT, CORRELATION_ID TEXT, IDEMPOTENCY_KEY TEXT UNIQUE, IDEMPOTENCY_PAYLOAD_HASH TEXT, REASON_CODE TEXT, ESTAT TEXT, DETAILS TEXT',
        'sif_incident_action' => 'ID INTEGER PRIMARY KEY, UUID_ACTION TEXT, IDEMPOTENCY_KEY TEXT UNIQUE, PAYLOAD_HASH TEXT, INCIDENT_ID INTEGER, ACTION_TYPE TEXT, PREVIOUS_STATUS TEXT, NEW_STATUS TEXT, SEVERITY TEXT, ASSIGNEE_ID TEXT, ACTOR_ID TEXT, ACTOR_ROLE TEXT, REASON_CODE TEXT, DETAILS TEXT, EVIDENCE_JSON TEXT, CORRELATION_ID TEXT',
        'operational_event' => 'ID INTEGER PRIMARY KEY, UUID_OPERATIONAL_EVENT TEXT, OPERATION_TYPE TEXT, SOURCE_TYPE TEXT, SOURCE_ID TEXT, UUID_FACTURA TEXT, UUID_PAYMENT TEXT, FISCAL_IMPACT TEXT, ECONOMIC_IMPACT TEXT, STATUS TEXT, REASON_CODE TEXT, BEFORE_SNAPSHOT_JSON TEXT, AFTER_SNAPSHOT_JSON TEXT, BEFORE_HASH TEXT, AFTER_HASH TEXT, ACTOR_TYPE TEXT, ACTOR_ID TEXT, ACTOR_ROLE TEXT, SOURCE_CHANNEL TEXT, CORRELATION_ID TEXT, OCCURRED_AT TEXT',
        'aeat_submission_attempt' => 'ID INTEGER PRIMARY KEY, UUID_ATTEMPT TEXT, FACTURA_REGISTRE_ID INTEGER, FISCAL_QUEUE_ID INTEGER, ATTEMPT_NO INTEGER, ENVIRONMENT TEXT, ENDPOINT_CODE TEXT, RELEASE_ID TEXT, REQUEST_HASH TEXT, EVIDENCE_ID TEXT, EVIDENCE_RESPONSE_SHA256 TEXT, EVIDENCE_HTTP_STATUS INTEGER, STATUS TEXT, STARTED_AT TEXT, FINISHED_AT TEXT, ERROR_DETAIL TEXT, RESPONSE_CODE TEXT, RESPONSE_CSV TEXT, RESPONSE_JSON TEXT, ERROR_CODE TEXT',
        // UC031 reads this existing audit table when a DEAD_LETTER is the head.
        // No certificate is created by the ordinary UC077 response fixtures.
        'sif_audit_event' => 'ID INTEGER PRIMARY KEY, ACTION TEXT, RESOURCE_TYPE TEXT, RESOURCE_ID TEXT',
    ];
    foreach ($tables as $name => $columns) {
        $db->exec("CREATE TABLE $name ($columns)");
    }
    $payload = ['uuid_factura' => '11111111-1111-4111-8111-111111111111', 'fiscal_order' => 1, 'total' => '100.00'];
    $json = json_encode($payload, JSON_THROW_ON_ERROR);
    $db->prepare("INSERT INTO factura VALUES (?, 'F1', 'PENDING')")->execute([$payload['uuid_factura']]);
    $db->prepare("INSERT INTO fiscal_queue (ID, UUID_FACTURA, PAYLOAD_JSON, STATUS) VALUES (1, ?, ?, 'PENDING')")
        ->execute([$payload['uuid_factura'], $json]);
    $db->prepare("INSERT INTO factura_registres (ID, UUID_FACTURA, FISCAL_ORDER, PAYLOAD_JSON, HASH_FACT, ESTAT_AEAT) VALUES (1, ?, 1, ?, ?, 'PENDING')")
        ->execute([$payload['uuid_factura'], $json, (new HashCalculator())->calculate($payload, null)]);
    return $db;
}

function transport(callable $send): AeatTransport
{
    return new class($send) implements AeatTransport {
        public function __construct(private $callback) {}
        public function send(array $fiscalPayload): array { return ($this->callback)($fiscalPayload); }
    };
}

function processor(Uc077Sqlite $db, AeatTransport $transport, bool $ledger = false): FiscalQueueProcessor
{
    return new FiscalQueueProcessor(new TransactionRunner($db), new FiscalQueueRepository(), $transport,
        3, 60, 3600, $ledger ? new AeatSubmissionAttemptRepository() : null);
}

function value(PDO $db, string $table, string $column): mixed
{
    return $db->query("SELECT $column FROM $table LIMIT 1")->fetchColumn();
}

/** Execute a real approved UC031 correction, then copy its synthetic in-memory
 * database into the worker SQL adapter. No production schema or data is used. */
function certifiedCorrectionDatabase(): Uc077Sqlite
{
    $source = new SubsanationDatabase();
    $workflow = new FiscalSubsanationWorkflow($source,
        ['env' => 'test', 'fiscal_correction' => ['policy_version' => 'test-policy-v1']],
        ['approval_enabled' => true, 'execution_enabled' => true,
            'approval_roles' => ['FACTURACIO'], 'execution_roles' => ['FACTURACIO'],
            'allowed_record_types' => ['SUBSANACIO'],
            'subsanacio_reason_codes' => ['TEST_REGISTRATION_ERROR']]);
    $actor = ['actor_id' => 'synthetic-uc077-reviewer', 'request_id' => 'synthetic-uc077-request',
        'roles' => ['FACTURACIO']];
    $request = ['action' => 'preview_record', 'uuid_factura' => $source->uuid,
        'record_type' => 'SUBSANACIO', 'input' => ['reason' => 'TEST_REGISTRATION_ERROR',
            'reference' => 'TEST-UC077-TERMINAL-CORRECTION', 'subsanation_kind' => 'SIN_REGISTRO_PREVIO']];
    $preview = $workflow->handle($actor, $request);
    $approved = $workflow->handle($actor, array_replace($request, [
        'action' => 'approve_record', 'approval_request_id' => 'test-uc077-terminal-approval',
        'expected_proposal_fingerprint' => $preview['proposal_fingerprint'],
        'approval_evidence' => ['legal_basis' => 'Synthetic approved registration-only correction',
            'business_facts' => 'Issued invoice stays immutable; correct the frozen registration text']]));
    $executed = $workflow->handle($actor, ['action' => 'execute_record',
        'uuid_factura' => $source->uuid, 'record_type' => 'SUBSANACIO',
        'classification_event_uuid' => $approved['decision_event_uuid']]);
    Assert::same('QUEUED', $executed['state']);

    $db = database();
    foreach ($source->query("SELECT name, sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_ASSOC) as $table) {
        $name = $table['name'];
        if (preg_match('/^[a-z][a-z0-9_]+$/D', $name) !== 1) {
            throw new RuntimeException('Invalid synthetic table name');
        }
        $db->exec('DROP TABLE IF EXISTS "' . $name . '"');
        $db->exec($table['sql']);
        foreach ($source->query('SELECT * FROM "' . $name . '"')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $db->prepare('INSERT INTO "' . $name . '" VALUES ('
                . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
        }
    }
    // Model the already-persisted UC077 incident without closing it in UC031.
    $db->beginTransaction();
    (new FiscalQueueIncidentRepository())->terminalResponse($db,
        $db->query('SELECT * FROM fiscal_queue WHERE ID=1')->fetch(PDO::FETCH_ASSOC), 'REJECTED');
    $db->commit();
    return $db;
}

$tests = [];
foreach (['ACCEPTED' => 'SENT', 'ACCEPTED_WITH_ERRORS' => 'SENT', 'REJECTED' => 'DEAD_LETTER'] as $remote => $local) {
    $tests['response ' . $remote] = static function () use ($remote, $local): void {
        $db = database();
        $original = value($db, 'fiscal_queue', 'PAYLOAD_JSON');
        $worker = processor($db, transport(static function (array $payload) use ($db, $remote): array {
            Assert::same(false, $db->inTransaction(), 'Network must be outside the DB transaction');
            return ['status' => $remote, 'request_xml' => '<synthetic/>', 'response' => [
                'csv' => 'TEST', 'error_code' => 'TEST_CODE',
                'evidence_id' => $payload['_sif_submission_attempt']['evidence_id'],
                'response_sha256' => hash('sha256', 'synthetic-' . $remote),
                'evidence_http_status' => 200,
            ]];
        }), true);
        $result = $worker->processNext();
        Assert::same($local, $result['queue_status']);
        Assert::same($remote, value($db, 'aeat_submission_attempt', 'STATUS'));
        Assert::same($local, value($db, 'fiscal_queue', 'STATUS'));
        Assert::same($remote, value($db, 'factura_registres', 'ESTAT_AEAT'));
        Assert::same('TEST', json_decode(value($db, 'factura_registres', 'AEAT_RESPONSE_JSON'), true)['csv']);
        Assert::same($original, value($db, 'fiscal_queue', 'PAYLOAD_JSON'));
        Assert::same($remote === 'ACCEPTED' ? 0 : 1, (int) value($db, 'operational_event', 'COUNT(*)'));
        Assert::same(false, $worker->processNext()['processed']);
    };
}
$tests['three certified pre-send failures exhaust budget and keep per-attempt ledger'] = static function (): void {
    $db = database();
    $worker = processor($db, transport(static fn () => throw new AeatNotSentException('Synthetic pre-send outage')), true);
    foreach (['RETRY', 'RETRY', 'DEAD_LETTER'] as $index => $expected) {
        $db->exec('UPDATE fiscal_queue SET NEXT_RETRY_AT = NULL');
        $result = $worker->processNext();
        Assert::same($expected, $result['queue_status']);
        Assert::same($index + 1, $result['attempts']);
        if ($index < 2) {
            Assert::same(true, abs(strtotime($result['next_retry_at']) - time() - 60 * (2 ** $index)) <= 2);
        }
    }
    Assert::same(3, (int) value($db, 'aeat_submission_attempt', 'COUNT(*)'));
    Assert::same(3, (int) $db->query("SELECT COUNT(*) FROM aeat_submission_attempt WHERE STATUS='FAILED'")->fetchColumn());
    Assert::same(1, (int) value($db, 'errors_verifactu', 'COUNT(*)'));
    Assert::same(1, (int) value($db, 'operational_event', 'COUNT(*)'));
    Assert::same(false, $worker->processNext()['processed']);
};
$tests['untyped failure cannot trigger blind resend'] = static function (): void {
    $db = database();
    $worker = processor($db, transport(static fn () => throw new RuntimeException('Crash after request')), true);
    Assert::same('REVIEW', $worker->processNext()['queue_status']);
    Assert::same('UNCERTAIN', value($db, 'aeat_submission_attempt', 'STATUS'));
    Assert::same(false, $worker->processNext()['processed']);
};
$tests['technical integrity query failure is not payload corruption'] = static function (): void {
    $db = database();
    $db->failIntegrityRead = true;
    $worker = processor($db, transport(static fn () => throw new LogicException('Must not send')));
    Assert::same('RETRY', $worker->processNext()['queue_status']);
    Assert::same(0, (int) value($db, 'errors_verifactu', 'COUNT(*)'));
};
$tests['tampered queue is quarantined before transport'] = static function (): void {
    $db = database();
    $db->exec("UPDATE fiscal_queue SET PAYLOAD_JSON = '{\"fiscal_order\":1,\"total\":\"200.00\"}'");
    $worker = processor($db, transport(static fn () => throw new LogicException('Must not send')));
    Assert::same('DEAD_LETTER', $worker->processNext()['queue_status']);
    Assert::same('FISCAL_PAYLOAD_CONFLICT', value($db, 'errors_verifactu', 'TIPUS_INCIDENCIA'));
};
$tests['obsolete claim cannot pass pre-send ownership check'] = static function (): void {
    $db = database(); $repo = new FiscalQueueRepository(); $runner = new TransactionRunner($db);
    $item = $runner->run(fn (PDO $tx) => $repo->claimNext($tx, 3));
    $db->exec("UPDATE fiscal_queue SET CLAIM_TOKEN = 'replacement'");
    Assert::throws(RuntimeException::class, fn () => $runner->run(fn (PDO $tx) => $repo->assertClaimOwnership($tx, $item)));
};
$tests['alert failure rolls back rejected response, incident and journal together'] = static function (): void {
    $db = database(); $repo = new FiscalQueueRepository(); $runner = new TransactionRunner($db);
    $item = $runner->run(fn (PDO $tx) => $repo->claimNext($tx, 3));
    $db->exec("CREATE TRIGGER fail_alert BEFORE INSERT ON operational_event BEGIN SELECT RAISE(ABORT, 'synthetic alert failure'); END");
    // main UC020 now maps operational-event PDO failures to the typed 503 boundary.
    // Keep the actual rollback/recovery assertions below unchanged.
    Assert::throws(\Prisma\Sif\Exception\SifException::class, fn () => $runner->run(fn (PDO $tx) => $repo->complete($tx, $item, 'REJECTED', ['error_code' => 'REJECT'], '<test/>')), 503);
    Assert::same('PROCESSING', value($db, 'fiscal_queue', 'STATUS'));
    Assert::same('PENDING', value($db, 'factura_registres', 'ESTAT_AEAT'));
    Assert::same(0, (int) value($db, 'errors_verifactu', 'COUNT(*)'));
    Assert::same(0, (int) value($db, 'sif_incident_action', 'COUNT(*)'));
    $db->exec('DROP TRIGGER fail_alert');
    $runner->run(fn (PDO $tx) => $repo->complete($tx, $item, 'REJECTED', ['error_code' => 'REJECT'], '<test/>'));
    Assert::same('DEAD_LETTER', value($db, 'fiscal_queue', 'STATUS'));
};
$tests['same terminal response produces one incident, journal entry and pending alert'] = static function (): void {
    $db = database(); $runner = new TransactionRunner($db);
    $item = $db->query('SELECT * FROM fiscal_queue')->fetch(PDO::FETCH_ASSOC);
    $alerts = new FiscalQueueIncidentRepository();
    $first = $runner->run(fn (PDO $tx) => $alerts->terminalResponse($tx, $item, 'REJECTED'));
    $second = $runner->run(fn (PDO $tx) => $alerts->terminalResponse($tx, $item, 'REJECTED'));
    Assert::same($first['incident_id'], $second['incident_id']);
    foreach (['errors_verifactu', 'sif_incident_action', 'operational_event'] as $table) {
        Assert::same(1, (int) value($db, $table, 'COUNT(*)'));
    }
    Assert::same('PENDING', value($db, 'operational_event', 'STATUS'));
};
$tests['reconciliation preserves rejected response without sending again'] = static function (): void {
    $db = database(); $repo = new FiscalQueueRepository();
    $db->exec("UPDATE fiscal_queue SET STATUS='REVIEW', ATTEMPTS=1");
    $runner = new TransactionRunner($db);
    $runner->run(function (PDO $tx) use ($repo): void {
        $item = $repo->reviewForUpdate($tx, 1);
        $repo->reconcileReview($tx, $item, 'REJECTED', ['error_code' => 'REJECT'], '<test/>');
    });
    Assert::same('DEAD_LETTER', value($db, 'fiscal_queue', 'STATUS'));
    Assert::same('REJECTED', value($db, 'factura_registres', 'ESTAT_AEAT'));
    Assert::same(1, (int) value($db, 'operational_event', 'COUNT(*)'));
};
$tests['accepted warning creates an alert without changing the remote acceptance'] = static function (): void {
    $db = database();
    $worker = processor($db, transport(static fn () => [
        'status' => 'ACCEPTED', 'response' => ['requires_review' => true],
    ]));
    Assert::same('SENT', $worker->processNext()['queue_status']);
    Assert::same('AEAT_RESPONSE_REVIEW', value($db, 'errors_verifactu', 'TIPUS_INCIDENCIA'));
    Assert::same(false, $worker->processNext()['processed']);
};
$tests['dead letter head blocks later invoices in the fiscal chain'] = static function (): void {
    $db = database();
    $db->exec("UPDATE fiscal_queue SET STATUS='DEAD_LETTER'");
    $db->exec("INSERT INTO fiscal_queue (ID, UUID_FACTURA, PAYLOAD_JSON, STATUS) SELECT 2, UUID_FACTURA, PAYLOAD_JSON, 'PENDING' FROM fiscal_queue WHERE ID=1");
    $worker = processor($db, transport(static fn () => throw new LogicException('Must not leapfrog')));
    Assert::same(false, $worker->processNext()['processed']);
    Assert::same(0, (int) $db->query('SELECT ATTEMPTS FROM fiscal_queue WHERE ID=2')->fetchColumn());
};
$tests['stale processing becomes review, clears claim and marks attempt uncertain'] = static function (): void {
    $db = database(); $repo = new FiscalQueueRepository(); $runner = new TransactionRunner($db);
    $ledger = new AeatSubmissionAttemptRepository();
    $item = $runner->run(fn (PDO $tx) => $repo->claimNext($tx, 3));
    $runner->run(fn (PDO $tx) => $ledger->begin($tx, $item, json_decode($item['PAYLOAD_JSON'], true)));
    $db->exec("UPDATE fiscal_queue SET LOCKED_AT='2026-01-01 00:00:00'");
    $worker = processor($db, transport(static fn () => throw new LogicException('Must not send')), true);
    Assert::same(1, $worker->recoverStaleLocks(60, new DateTimeImmutable('2026-01-02 00:00:00')));
    Assert::same('REVIEW', value($db, 'fiscal_queue', 'STATUS'));
    Assert::same(null, value($db, 'fiscal_queue', 'CLAIM_TOKEN'));
    Assert::same('UNCERTAIN', value($db, 'aeat_submission_attempt', 'STATUS'));
    Assert::same(0, $worker->recoverStaleLocks(60, new DateTimeImmutable('2026-01-02 00:00:00')));
    Assert::same(1, (int) value($db, 'operational_event', 'COUNT(*)'));
};
$tests['SOAP preflight errors explicitly certify that no request was sent'] = static function (): void {
    $directory = sys_get_temp_dir() . '/uc077-evidence-' . bin2hex(random_bytes(8));
    mkdir($directory, 0700);
    try {
        $soap = new \Prisma\Sif\Aeat\SoapTransport(
            new \Prisma\Sif\Aeat\ClientCertificate($directory . '/absent.p12', ''),
            new \Prisma\Sif\Aeat\EvidenceStore($directory)
        );
        Assert::throws(AeatNotSentException::class, fn () => $soap->send([]));
        Assert::same([], array_values(array_diff(scandir($directory), ['.', '..'])));
    } finally {
        rmdir($directory);
    }
};
$tests['serial worker delivers a certified UC031 correction without changing the rejected predecessor'] = static function (): void {
    $db = certifiedCorrectionDatabase();
    $originalQueue = $db->query('SELECT * FROM fiscal_queue WHERE ID=1')->fetch(PDO::FETCH_ASSOC);
    $originalRecord = $db->query('SELECT * FROM factura_registres WHERE ID=1')->fetch(PDO::FETCH_ASSOC);
    $incident = $db->query('SELECT * FROM errors_verifactu')->fetch(PDO::FETCH_ASSOC);
    $calls = 0;
    $worker = new SerialWorker($db, transport(static function (array $payload) use ($db, &$calls): array {
        $calls++;
        Assert::same(false, $db->inTransaction(), 'Transport must remain outside transactions');
        Assert::same(2, $payload['fiscal_order'], 'Only the approved correction may be sent');
        $xml = AeatFixtures::response($payload['aeat'], 'Correcto');
        $response = (new ResponseParser())->parse($xml, $payload['aeat'])['response'];
        $response['evidence_id'] = $payload['_sif_submission_attempt']['evidence_id'];
        $response['response_sha256'] = hash('sha256', $xml);
        $response['evidence_http_status'] = 200;
        return ['status' => 'ACCEPTED', 'request_xml' => (new XmlCodec())->request($payload['aeat']),
            'response' => $response];
    }));
    $result = $worker->runOnce();
    Assert::same(true, $result['processed']);
    Assert::same(2, $result['queue_id']);
    Assert::same('SENT', $result['queue_status']);
    Assert::same(1, $calls);
    Assert::same($originalQueue, $db->query('SELECT * FROM fiscal_queue WHERE ID=1')->fetch(PDO::FETCH_ASSOC));
    Assert::same($originalRecord, $db->query('SELECT * FROM factura_registres WHERE ID=1')->fetch(PDO::FETCH_ASSOC));
    Assert::same($incident, $db->query('SELECT * FROM errors_verifactu')->fetch(PDO::FETCH_ASSOC));
    Assert::same('OPEN', $incident['ESTAT']);
    Assert::same(3, (int) value($db, 'sif_audit_event', 'COUNT(*)'));
    Assert::same('ACCEPTED', $db->query('SELECT STATUS FROM aeat_submission_attempt WHERE FISCAL_QUEUE_ID=2')->fetchColumn());
    Assert::same('EMPTY', $worker->runOnce()['reason']);
    Assert::same(1, $calls, 'The historical rejected record must never be resent');
};
$tests['serial worker preserves global HOLD even with a legitimate terminal certificate'] = static function (): void {
    $db = certifiedCorrectionDatabase();
    $db->exec("UPDATE aeat_worker_state SET NEXT_SEND_AT='9999-12-31 23:59:59' WHERE ID=1");
    $beforeQueue = $db->query('SELECT * FROM fiscal_queue ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
    $beforeLedger = $db->query('SELECT * FROM aeat_submission_attempt ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC);
    $calls = 0;
    $worker = new SerialWorker($db, transport(static function () use (&$calls): array {
        $calls++;
        throw new LogicException('HOLD forbids transport');
    }));
    $result = $worker->runOnce();
    Assert::same(false, $result['processed']);
    Assert::same('FLOW_CONTROL_HOLD_REQUIRES_REVIEW', $result['reason']);
    Assert::same(0, $calls);
    Assert::same($beforeQueue, $db->query('SELECT * FROM fiscal_queue ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC));
    Assert::same($beforeLedger, $db->query('SELECT * FROM aeat_submission_attempt ORDER BY ID')->fetchAll(PDO::FETCH_ASSOC));
    Assert::same('9999-12-31 23:59:59', value($db, 'aeat_worker_state', 'NEXT_SEND_AT'));
    Assert::same(3, (int) value($db, 'sif_audit_event', 'COUNT(*)'));
};
$tests['missing terminal audit schema fails closed without claiming or sending'] = static function (): void {
    $db = database();
    $db->exec("UPDATE fiscal_queue SET STATUS='DEAD_LETTER'");
    $db->exec('DROP TABLE sif_audit_event');
    $worker = processor($db, transport(static fn () => throw new LogicException('Missing evidence forbids transport')));
    Assert::throws(PDOException::class, fn () => $worker->processNext());
    Assert::same('DEAD_LETTER', value($db, 'fiscal_queue', 'STATUS'));
    Assert::same(0, (int) value($db, 'fiscal_queue', 'ATTEMPTS'));
};
$failures = 0;
foreach ($tests as $name => $test) {
    try { $test(); echo "[PASS] $name\n"; }
    catch (Throwable $error) { ++$failures; echo "[FAIL] $name: {$error->getMessage()}\n"; }
}
echo count($tests) . " cases, $failures failures (SQLite compatibility; no MySQL/network qualification)\n";
exit($failures === 0 ? 0 : 1);
