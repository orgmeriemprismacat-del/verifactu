<?php

declare(strict_types=1);

/**
 * UC-035 full service + HMAC handler, native PHP and SQLite :memory: only.
 * Synthetic CREATE TABLE fixtures are not application migrations. No config,
 * network, AEAT, operational DB, invoice/payment writer or migration is loaded.
 * SQLite proves these boundaries, not MySQL locking/isolation or hosting.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalAuditReadRepository;
use Prisma\Sif\Service\FiscalAuditQueryHandler;
use Prisma\Sif\Service\FiscalAuditReadService;

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "NO EXECUTAT: native PDO SQLite is required.\n");
    exit(2);
}

final class Uc035FaultStatement extends PDOStatement
{
    protected function __construct(private Uc035TestPdo $owner) {}

    public function execute(?array $params = null): bool
    {
        if ($this->owner->matches($this->queryString, 'execute_false')) {
            return false;
        }
        if ($this->owner->matches($this->queryString, 'execute_throw')) {
            throw new PDOException('Synthetic execute failure');
        }
        return parent::execute($params);
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($this->owner->matches($this->queryString, 'fetch_throw')) {
            throw new PDOException('Synthetic fetch failure');
        }
        if ($this->owner->matches($this->queryString, 'fetch_error')) {
            return [];
        }
        return parent::fetchAll($mode, ...$args);
    }

    public function errorCode(): ?string
    {
        if ($this->owner->matches($this->queryString, 'fetch_error')) {
            return 'HY000';
        }
        return parent::errorCode();
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if ($this->owner->matches($this->queryString, 'fetch_column_false')) {
            return false;
        }
        return parent::fetchColumn($column);
    }
}

final class Uc035TestPdo extends PDO
{
    public string $fault = '';
    public string $target = '';
    public array $prepared = [];
    public int $commits = 0;

    public function __construct()
    {
        parent::__construct('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [Uc035FaultStatement::class, [$this]]);
    }

    public function matches(string $sql, string $fault): bool
    {
        return $this->fault === $fault && ($this->target === '' || str_contains($sql, $this->target));
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->prepared[] = $query;
        if ($this->matches($query, 'prepare_false')) {
            return false;
        }
        if ($this->matches($query, 'prepare_throw')) {
            throw new PDOException('Synthetic prepare failure');
        }
        return parent::prepare($query, $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($this->matches($query, 'query_false')) {
            return false;
        }
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }

    public function beginTransaction(): bool
    {
        if ($this->fault === 'begin_false') {
            return false;
        }
        if ($this->fault === 'begin_throw') {
            throw new PDOException('Synthetic BEGIN failure');
        }
        $result = parent::beginTransaction();
        if ($this->fault === 'begin_false_after') {
            return false;
        }
        if ($this->fault === 'begin_throw_after') {
            throw new PDOException('Synthetic BEGIN outcome uncertainty');
        }
        return $result;
    }

    public function commit(): bool
    {
        if ($this->fault === 'commit_false') {
            return false;
        }
        if ($this->fault === 'commit_throw') {
            throw new PDOException('Synthetic COMMIT failure');
        }
        if ($this->fault === 'commit_unclosed') {
            return true;
        }
        $result = parent::commit();
        ++$this->commits;
        if ($this->fault === 'commit_false_after') {
            return false;
        }
        if ($this->fault === 'commit_throw_after') {
            throw new PDOException('Synthetic COMMIT acknowledgement loss');
        }
        return $result;
    }
}

const UC035_INVOICE = '11111111-1111-4111-8111-111111111111';
const UC035_OTHER = '22222222-2222-4222-8222-222222222222';
const UC035_MISSING = '33333333-3333-4333-8333-333333333333';

function uc035Uuid(): string
{
    static $sequence = 0;
    return 'aaaaaaaa-aaaa-4aaa-8aaa-' . str_pad((string) ++$sequence, 12, '0', STR_PAD_LEFT);
}

function uc035Config(): array
{
    return ['env' => 'test', 'aeat' => ['read_roles' => ['AUDITOR_FISCAL']],
        'uc035' => ['internal_read_roles' => ['AUDITOR_FISCAL']],
        'internal_api' => ['key_id' => 'uc035-synthetic-key',
            'secret' => str_repeat('synthetic-test-secret-', 3), 'max_clock_skew_seconds' => 300]];
}

function uc035Actor(array $overrides = []): array
{
    return array_replace(['actor_id' => 'Synthetic auditor', 'roles' => ['AUDITOR_FISCAL'],
        'source_channel' => 'INTERNAL_API', 'request_id' => uc035Uuid()], $overrides);
}

function uc035Fixture(): Uc035TestPdo
{
    $db = new Uc035TestPdo();
    $db->exec('CREATE TABLE factura (UUID_FACTURA TEXT PRIMARY KEY, NUM_VISIBLE TEXT,
        ESTAT_FACTURA TEXT, ESTAT_COBRAMENT TEXT, ESTAT_AEAT TEXT)');
    $db->exec('CREATE TABLE factura_registres (ID INTEGER PRIMARY KEY, UUID_FACTURA TEXT,
        FISCAL_ORDER INTEGER UNIQUE, TIPUS_REGISTRE TEXT, HASH_FACT TEXT, HASH_FACT_ANT TEXT,
        PAYLOAD_JSON TEXT, AEAT_RESPONSE_JSON TEXT, ESTAT_AEAT TEXT, DATE_CREATED TEXT, DATE_SENT TEXT)');
    $db->exec('CREATE TABLE fiscal_queue (ID INTEGER PRIMARY KEY, UUID_FACTURA TEXT,
        PAYLOAD_JSON TEXT, STATUS TEXT, ATTEMPTS INTEGER, NEXT_RETRY_AT TEXT, SENT_AT TEXT, AEAT_ERROR_CODE TEXT)');
    $db->exec('CREATE TABLE aeat_submission_attempt (ID INTEGER PRIMARY KEY, UUID_ATTEMPT TEXT,
        FACTURA_REGISTRE_ID INTEGER, FISCAL_QUEUE_ID INTEGER, ATTEMPT_NO INTEGER, ENVIRONMENT TEXT,
        ENDPOINT_CODE TEXT, STATUS TEXT, RESPONSE_CODE TEXT, RESPONSE_CSV TEXT, ERROR_CODE TEXT,
        STARTED_AT TEXT, FINISHED_AT TEXT)');
    $db->exec('CREATE TABLE fiscal_chain_state (ID INTEGER PRIMARY KEY, LAST_FISCAL_ORDER INTEGER, LAST_HASH TEXT)');
    $db->exec('CREATE TABLE sif_audit_event (UUID_EVENT TEXT PRIMARY KEY, REQUEST_ID TEXT,
        CORRELATION_ID TEXT, CAUSATION_ID TEXT, ACTION TEXT, RESULT TEXT, RESOURCE_TYPE TEXT,
        RESOURCE_ID TEXT, SOURCE_ENVIRONMENT TEXT, SOURCE_CHANNEL TEXT, ACTOR_TYPE TEXT,
        ACTOR_ID TEXT, ACTOR_ROLE TEXT, REASON_CODE TEXT, BEFORE_HASH TEXT, AFTER_HASH TEXT,
        CHANGESET_JSON TEXT, ERROR_CODE TEXT, OCCURRED_AT TEXT)');
    $db->exec('CREATE TABLE internal_api_request (REQUEST_ID TEXT PRIMARY KEY, KEY_ID TEXT,
        ACTOR_ID TEXT, ACTOR_ROLES TEXT, HTTP_METHOD TEXT, REQUEST_PATH TEXT, BODY_HASH TEXT, REQUESTED_AT TEXT)');
    $invoice = $db->prepare('INSERT INTO factura VALUES (?, ?, ?, ?, ?)');
    $invoice->execute([UC035_INVOICE, 'A-2026-001', 'CANCELLED', 'PAID', 'PENDING']);
    $invoice->execute([UC035_OTHER, 'A-2026-002', 'ISSUED', 'UNPAID', 'PENDING']);
    $previous = null;
    foreach ([1 => 'ALTA', 2 => 'ALTA', 3 => 'ANULACIO', 4 => 'SUBSANACIO'] as $order => $type) {
        $uuid = $order === 2 ? UC035_OTHER : UC035_INVOICE;
        $payload = ['uuid_factura' => $uuid, 'num_visible' => $order === 2 ? 'A-2026-002' : 'A-2026-001',
            'record_type' => $type, 'fiscal_order' => $order,
            'private_fixture_marker' => 'PRIVATE_SYNTHETIC_PAYLOAD_' . $order];
        $hash = (new HashCalculator())->calculate($payload, $previous);
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        $db->prepare('INSERT INTO factura_registres VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$order, $uuid, $order, $type, $hash, $previous, $json, null, 'PENDING',
                '2026-10-28 10:00:00', null]);
        $db->prepare('INSERT INTO fiscal_queue VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$order, $uuid, $json, 'PENDING', 0, null, null, null]);
        $previous = $hash;
    }
    $db->prepare('INSERT INTO fiscal_chain_state VALUES (1, 4, ?)')->execute([$previous]);
    $db->prepare('INSERT INTO aeat_submission_attempt VALUES (1, ?, 1, 1, 1, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([uc035Uuid(), 'preproduction', 'AEAT_PRE', 'FAILED', null, null, 'NETWORK',
            '2026-10-28 10:00:00', '2026-10-28 10:00:01']);
    $db->prepared = [];
    return $db;
}

function uc035BusinessSnapshot(PDO $db): array
{
    $result = [];
    foreach (['factura', 'factura_registres', 'fiscal_queue', 'aeat_submission_attempt', 'fiscal_chain_state'] as $table) {
        $result[$table] = $db->query('SELECT * FROM ' . $table . ' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
    }
    return $result;
}

function uc035Read(PDO $db, ?array $actor = null, ?array $input = null, ?array $config = null): array
{
    return (new FiscalAuditReadService())->history($db, $actor ?? uc035Actor(),
        $input ?? ['uuid_factura' => UC035_INVOICE], $config ?? uc035Config());
}

function uc035Same(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' expected ' . var_export($expected, true)
            . ', actual ' . var_export($actual, true));
    }
}

function uc035Error(int $status, callable $operation): Throwable
{
    try {
        $operation();
    } catch (SifException $exception) {
        uc035Same($status, $exception->getCode(), 'HTTP status');
        return $exception;
    }
    throw new RuntimeException('Expected fail-closed HTTP ' . $status . ', but data returned');
}

function uc035Count(PDO $db, string $table): int
{
    return (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
}

function uc035Signed(string $body, array $changes = [], ?string $signedPath = null,
    string $signedMethod = 'POST'): array
{
    $config = uc035Config()['internal_api'];
    $headers = array_replace(['REQUEST_METHOD' => 'POST', 'HTTP_X_SIF_KEY_ID' => $config['key_id'],
        'HTTP_X_SIF_TIMESTAMP' => (string) time(), 'HTTP_X_SIF_REQUEST_ID' => uc035Uuid(),
        'HTTP_X_SIF_ACTOR_ID' => 'Synthetic auditor', 'HTTP_X_SIF_ACTOR_ROLES' => 'AUDITOR_FISCAL'], $changes);
    $headers['HTTP_X_SIF_SIGNATURE'] = hash_hmac('sha256', implode("\n", [
        $signedMethod, $signedPath ?? FiscalAuditQueryHandler::SIGNED_PATH,
        $headers['HTTP_X_SIF_TIMESTAMP'], strtolower($headers['HTTP_X_SIF_REQUEST_ID']),
        $headers['HTTP_X_SIF_ACTOR_ID'], $headers['HTTP_X_SIF_ACTOR_ROLES'], hash('sha256', $body),
    ]), $config['secret']);
    return $headers;
}

$passed = 0;
$failed = 0;
function uc035Test(string $name, callable $test): void
{
    global $passed, $failed;
    try {
        $test();
        ++$passed;
        echo "PASS {$name}\n";
    } catch (Throwable $exception) {
        ++$failed;
        echo "FAIL {$name}: {$exception->getMessage()}\n";
    }
}

// Reuse the same fault-injecting fixture in the v2 regressions without executing this suite twice.
if (defined('UC035_FIXTURES_ONLY') && UC035_FIXTURES_ONLY === true) return;

uc035Test('Full invoice history uses global predecessor, redacts payload and preserves business data', function (): void {
    $db = uc035Fixture();
    $before = uc035BusinessSnapshot($db);
    $actor = uc035Actor();
    $data = uc035Read($db, $actor);
    uc035Same('uc035.v1', $data['contract_version']);
    uc035Same(['1', '3', '4'], array_column($data['records'], 'FISCAL_ORDER'));
    uc035Same('PASS', $data['chain']['status']);
    uc035Same('PASS', $data['records'][1]['integrity']['previous_link']);
    uc035Same(false, $data['chain']['full_chain_verified']);
    uc035Same($before, uc035BusinessSnapshot($db), 'Fiscal/queue/attempt data changed');
    uc035Same(1, $db->commits);
    uc035Same(false, $db->inTransaction());
    uc035Same(1, uc035Count($db, 'sif_audit_event'));
    $audit = $db->query('SELECT * FROM sif_audit_event')->fetch(PDO::FETCH_ASSOC);
    uc035Same($data['audit_event_uuid'], $audit['UUID_EVENT']);
    uc035Same($actor['request_id'], $audit['REQUEST_ID']);
    uc035Same('VIEW_FISCAL_HISTORY', $audit['ACTION']);
    uc035Same('READ', $audit['RESULT']);
    uc035Same('AUDITOR_FISCAL', $audit['ACTOR_ROLE']);
    uc035Same(false, str_contains(json_encode($data, JSON_THROW_ON_ERROR), 'PRIVATE_SYNTHETIC_PAYLOAD'));
    uc035Same(false, str_contains(json_encode($data, JSON_THROW_ON_ERROR), UC035_OTHER));
});

uc035Test('Repository cannot run without a consistent caller snapshot', function (): void {
    $db = uc035Fixture();
    uc035Error(503, fn () => (new FiscalAuditReadRepository())->snapshot($db, UC035_INVOICE));
    uc035Same([], $db->prepared);
});

uc035Test('Orphan attempt attached to invoice queue is reported rather than silently hidden', function (): void {
    $db = uc035Fixture();
    $orphanUuid = uc035Uuid();
    // Deliberately corrupt synthetic fixture: record 9999 does not exist.
    // The queue still belongs to this invoice, so the read must flag the link.
    $db->prepare('INSERT INTO aeat_submission_attempt
        (ID, UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO, ENVIRONMENT, STATUS)
        VALUES (2, ?, 9999, 1, 2, ?, ?)')->execute([$orphanUuid, 'preproduction', 'FAILED']);
    $before = uc035BusinessSnapshot($db);
    $data = uc035Read($db);
    uc035Same(true, in_array('ATTEMPT_BINDING_INVALID', $data['warnings'], true));
    uc035Same(1, count($data['records'][0]['attempts']), 'Valid attempt remains visible');
    uc035Same(false, str_contains(json_encode($data, JSON_THROW_ON_ERROR), $orphanUuid),
        'Orphan attempt must not be presented as belonging to a fiscal record');
    uc035Same($before, uc035BusinessSnapshot($db), 'Corruption evidence must be preserved');
});

uc035Test('Uppercase UUID is normalized without changing fiscal rows', function (): void {
    $db = uc035Fixture();
    // Include alphabetic hex digits in the request through a separate synthetic invoice.
    $uuid = 'abcdefab-cdef-4abc-8def-abcdefabcdef';
    $db->prepare('INSERT INTO factura VALUES (?, ?, ?, ?, ?)')->execute([$uuid, 'H-1', 'HISTORICAL', 'UNPAID', 'NO_VERIFACTU']);
    $data = uc035Read($db, null, ['uuid_factura' => strtoupper($uuid)]);
    uc035Same($uuid, $data['invoice']['UUID_FACTURA']);
    uc035Same([], $data['records']);
});

uc035Test('Unknown invoice returns audited 404 and no fiscal data', function (): void {
    $db = uc035Fixture();
    uc035Error(404, fn () => uc035Read($db, null, ['uuid_factura' => UC035_MISSING]));
    uc035Same('NOT_FOUND', $db->query('SELECT RESULT FROM sif_audit_event')->fetchColumn());
    uc035Same(false, $db->inTransaction());
});

foreach ([[], ['uuid_factura' => ''], ['uuid_factura' => ' ' . UC035_INVOICE],
    ['uuid_factura' => "' OR 1=1 --"], ['uuid_factura' => []],
    ['uuid_factura' => UC035_INVOICE, 'action' => 'retry']] as $index => $input) {
    uc035Test('Invalid input ' . $index . ' is audited and rejected before fiscal SELECT', function () use ($input): void {
        $db = uc035Fixture();
        uc035Error(422, fn () => uc035Read($db, null, $input));
        uc035Same('INVALID_REQUEST', $db->query('SELECT RESULT FROM sif_audit_event')->fetchColumn());
        foreach ($db->prepared as $sql) {
            uc035Same(false, str_contains($sql, 'FROM factura'), 'Unexpected business read');
        }
    });
}

foreach ([[], ['STUDENT'], ['AEAT_OPERATOR']] as $roles) {
    uc035Test('Unconfigured actor roles ' . json_encode($roles) . ' fail before fiscal read', function () use ($roles): void {
        $db = uc035Fixture();
        uc035Error(403, fn () => uc035Read($db, uc035Actor(['roles' => $roles])));
        uc035Same('DENIED', $db->query('SELECT RESULT FROM sif_audit_event')->fetchColumn());
        foreach ($db->prepared as $sql) {
            uc035Same(false, str_contains($sql, 'FROM factura'), 'Unauthorized business SELECT');
        }
    });
}

uc035Test('Empty configured read roles cannot open access', function (): void {
    $db = uc035Fixture(); $config = uc035Config(); $config['aeat']['read_roles'] = [];
    uc035Error(403, fn () => uc035Read($db, null, null, $config));
});
foreach ([['source_channel' => 'WEB'], ['request_id' => 'not-a-request'],
    ['actor_id' => "bad\nactor"], ['actor_id' => '']] as $index => $invalidActor) {
    uc035Test('Unauthenticated context ' . $index . ' never queries DB', function () use ($invalidActor): void {
        $db = uc035Fixture();
        uc035Error(401, fn () => uc035Read($db, uc035Actor($invalidActor)));
        uc035Same([], $db->prepared); uc035Same(0, uc035Count($db, 'sif_audit_event'));
    });
}
foreach (['production', 'preproduction', '', 'local'] as $environment) {
    uc035Test('Environment gate ' . $environment . ' is closed', function () use ($environment): void {
        $db = uc035Fixture(); $config = uc035Config(); $config['env'] = $environment;
        uc035Error(503, fn () => uc035Read($db, null, null, $config));
        uc035Same([], $db->prepared);
    });
}
uc035Test('Caller-owned transaction is rejected and remains owned by caller', function (): void {
    $db = uc035Fixture(); $db->beginTransaction();
    uc035Error(503, fn () => uc035Read($db)); uc035Same(true, $db->inTransaction());
    $db->rollBack(); uc035Same(0, uc035Count($db, 'sif_audit_event'));
});

foreach (['factura', 'factura_registres', 'fiscal_queue', 'aeat_submission_attempt', 'fiscal_chain_state', 'sif_audit_event'] as $missingTable) {
    uc035Test('Missing schema ' . $missingTable . ' fails closed in silent PDO', function () use ($missingTable): void {
        $db = uc035Fixture(); $db->exec('DROP TABLE ' . $missingTable);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
        uc035Error(503, fn () => uc035Read($db)); uc035Same(false, $db->inTransaction());
    });
}
foreach (['prepare_false', 'prepare_throw', 'execute_false', 'execute_throw', 'fetch_error', 'fetch_throw'] as $fault) {
    uc035Test('Failed SELECT ' . $fault . ' is not an empty invoice history', function () use ($fault): void {
        $db = uc035Fixture(); $before = uc035BusinessSnapshot($db);
        $db->fault = $fault; $db->target = 'FROM factura_registres r';
        uc035Error(503, fn () => uc035Read($db)); $db->fault = '';
        uc035Same($before, uc035BusinessSnapshot($db));
        uc035Same(0, uc035Count($db, 'sif_audit_event')); uc035Same(false, $db->inTransaction());
    });
}

foreach (['IGNORE', "ABORT, 'synthetic audit unavailable'"] as $triggerAction) {
    uc035Test('Audit INSERT RAISE(' . $triggerAction . ') blocks result', function () use ($triggerAction): void {
        $db = uc035Fixture(); $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
        $db->exec('CREATE TRIGGER deny_audit BEFORE INSERT ON sif_audit_event BEGIN SELECT RAISE(' . $triggerAction . '); END');
        uc035Error(503, fn () => uc035Read($db));
        uc035Same(0, uc035Count($db, 'sif_audit_event')); uc035Same(false, $db->inTransaction());
    });
}
foreach (['prepare_false', 'execute_false', 'fetch_error'] as $fault) {
    uc035Test('Audit readback ' . $fault . ' rolls back before release', function () use ($fault): void {
        $db = uc035Fixture(); $db->fault = $fault; $db->target = 'SELECT UUID_EVENT';
        uc035Error(503, fn () => uc035Read($db)); $db->fault = '';
        uc035Same(0, uc035Count($db, 'sif_audit_event')); uc035Same(false, $db->inTransaction());
    });
}
uc035Test('Audit row altered after INSERT blocks release even when event UUID and request match', function (): void {
    $db = uc035Fixture();
    $db->exec("CREATE TRIGGER alter_audit AFTER INSERT ON sif_audit_event BEGIN
        UPDATE sif_audit_event SET ACTOR_ID = 'Other synthetic actor', ACTION = 'ALTERED_ACTION',
            RESOURCE_ID = 'wrong-resource', RESULT = 'ALTERED_RESULT', ACTOR_ROLE = 'ALTERED_ROLE',
            CORRELATION_ID = 'wrong-correlation' WHERE UUID_EVENT = NEW.UUID_EVENT; END");
    uc035Error(503, fn () => uc035Read($db));
    uc035Same(0, uc035Count($db, 'sif_audit_event')); uc035Same(false, $db->inTransaction());
});
foreach (['begin_false', 'begin_throw', 'begin_false_after', 'begin_throw_after',
    'commit_false', 'commit_throw', 'commit_unclosed', 'commit_false_after', 'commit_throw_after'] as $fault) {
    uc035Test('Transaction fence ' . $fault . ' releases no fiscal result', function () use ($fault): void {
        $db = uc035Fixture(); $before = uc035BusinessSnapshot($db); $db->fault = $fault;
        uc035Error(503, fn () => uc035Read($db)); $db->fault = '';
        uc035Same(false, $db->inTransaction()); uc035Same($before, uc035BusinessSnapshot($db));
        uc035Same(str_contains($fault, 'commit_') && str_ends_with($fault, '_after') ? 1 : 0,
            uc035Count($db, 'sif_audit_event'), 'Uncertain acknowledged commit must not be claimed rolled back');
    });
}

uc035Test('History cap rejects truncation instead of claiming completeness', function (): void {
    $db = uc035Fixture();
    $statement = $db->prepare('INSERT INTO factura_registres (ID, UUID_FACTURA, FISCAL_ORDER) VALUES (?, ?, ?)');
    for ($i = 5; $i <= 1002; ++$i) { $statement->execute([$i, UC035_INVOICE, $i]); }
    uc035Error(503, fn () => uc035Read($db)); uc035Same(0, uc035Count($db, 'sif_audit_event'));
});
uc035Test('Queue cap rejects truncation', function (): void {
    $db = uc035Fixture(); $statement = $db->prepare('INSERT INTO fiscal_queue (ID, UUID_FACTURA) VALUES (?, ?)');
    for ($i = 5; $i <= 2002; ++$i) { $statement->execute([$i, UC035_INVOICE]); }
    uc035Error(503, fn () => uc035Read($db));
});
uc035Test('Attempt cap rejects truncation', function (): void {
    $db = uc035Fixture();
    $statement = $db->prepare('INSERT INTO aeat_submission_attempt (ID, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO) VALUES (?, 1, 1, ?)');
    for ($i = 2; $i <= 5001; ++$i) { $statement->execute([$i, $i]); }
    uc035Error(503, fn () => uc035Read($db));
});

$body = json_encode(['uuid_factura' => UC035_INVOICE], JSON_THROW_ON_ERROR);
uc035Test('Signed handler persists one replay claim and access audit, no business mutation', function () use ($body): void {
    $db = uc035Fixture(); $before = uc035BusinessSnapshot($db); $server = uc035Signed($body);
    $data = (new FiscalAuditQueryHandler())->handle($db, uc035Config(), $server, $body);
    uc035Same(true, $data['ok']); uc035Same(1, uc035Count($db, 'internal_api_request'));
    uc035Same(1, uc035Count($db, 'sif_audit_event')); uc035Same($before, uc035BusinessSnapshot($db));
    uc035Same(FiscalAuditQueryHandler::SIGNED_PATH, $db->query('SELECT REQUEST_PATH FROM internal_api_request')->fetchColumn());
});

foreach (['signature', 'body', 'path', 'signed_method', 'actor', 'roles', 'expired', 'key'] as $tamper) {
    uc035Test('HMAC rejects tampered ' . $tamper . ' before journal/business data', function () use ($tamper, $body): void {
        $db = uc035Fixture(); $server = uc035Signed($body); $input = $body;
        if ($tamper === 'signature') { $server['HTTP_X_SIF_SIGNATURE'] = str_repeat('0', 64); }
        if ($tamper === 'body') { $input = json_encode(['uuid_factura' => UC035_OTHER], JSON_THROW_ON_ERROR); }
        if ($tamper === 'path') { $server = uc035Signed($body, [], '/api/aeat/operations.php'); }
        if ($tamper === 'signed_method') { $server = uc035Signed($body, [], null, 'GET'); }
        if ($tamper === 'actor') { $server['HTTP_X_SIF_ACTOR_ID'] = 'Other actor'; }
        if ($tamper === 'roles') { $server['HTTP_X_SIF_ACTOR_ROLES'] = 'ADMIN'; }
        if ($tamper === 'expired') { $server = uc035Signed($body, ['HTTP_X_SIF_TIMESTAMP' => (string) (time() - 1200)]); }
        if ($tamper === 'key') { $server['HTTP_X_SIF_KEY_ID'] = 'Other key'; }
        uc035Error(401, fn () => (new FiscalAuditQueryHandler())->handle($db, uc035Config(), $server, $input));
        uc035Same(0, uc035Count($db, 'internal_api_request')); uc035Same(0, uc035Count($db, 'sif_audit_event'));
        uc035Same([], $db->prepared);
    });
}
uc035Test('Replay is rejected; explicit new signed query recovers a lost read response', function () use ($body): void {
    $db = uc035Fixture(); $before = uc035BusinessSnapshot($db); $handler = new FiscalAuditQueryHandler();
    $server = uc035Signed($body); $handler->handle($db, uc035Config(), $server, $body);
    uc035Error(409, fn () => $handler->handle($db, uc035Config(), $server, $body));
    uc035Same(1, uc035Count($db, 'sif_audit_event'));
    $handler->handle($db, uc035Config(), uc035Signed($body), $body);
    uc035Same(2, uc035Count($db, 'sif_audit_event')); uc035Same(2, uc035Count($db, 'internal_api_request'));
    uc035Same($before, uc035BusinessSnapshot($db));
});
uc035Test('Handler accepts no mutating action even with a valid HMAC', function (): void {
    $db = uc035Fixture(); $input = json_encode(['uuid_factura' => UC035_INVOICE, 'action' => 'retry'], JSON_THROW_ON_ERROR);
    uc035Error(422, fn () => (new FiscalAuditQueryHandler())->handle($db, uc035Config(), uc035Signed($input), $input));
    uc035Same('INVALID_REQUEST', $db->query('SELECT RESULT FROM sif_audit_event')->fetchColumn());
});
uc035Test('Handler method and byte limit reject requests before authentication', function () use ($body): void {
    $db = uc035Fixture(); $handler = new FiscalAuditQueryHandler();
    uc035Error(405, fn () => $handler->handle($db, uc035Config(), ['REQUEST_METHOD' => 'GET'], $body));
    uc035Error(413, fn () => $handler->handle($db, uc035Config(), ['REQUEST_METHOD' => 'POST'], str_repeat('X', FiscalAuditQueryHandler::MAX_BODY_BYTES + 1)));
    uc035Same([], $db->prepared);
});
uc035Test('Unconfigured short HMAC secret is unavailable', function () use ($body): void {
    $db = uc035Fixture(); $config = uc035Config(); $config['internal_api']['secret'] = 'short';
    uc035Error(503, fn () => (new FiscalAuditQueryHandler())->handle($db, $config, uc035Signed($body), $body));
    uc035Same([], $db->prepared);
});
uc035Test('Whitespace-only HMAC secret is unavailable even with a matching forged signature', function () use ($body): void {
    $db = uc035Fixture(); $config = uc035Config(); $config['internal_api']['secret'] = str_repeat(' ', 32);
    $server = uc035Signed($body);
    $server['HTTP_X_SIF_SIGNATURE'] = hash_hmac('sha256', implode("\n", [
        'POST', FiscalAuditQueryHandler::SIGNED_PATH, $server['HTTP_X_SIF_TIMESTAMP'],
        $server['HTTP_X_SIF_REQUEST_ID'], $server['HTTP_X_SIF_ACTOR_ID'], $server['HTTP_X_SIF_ACTOR_ROLES'],
        hash('sha256', $body),
    ]), $config['internal_api']['secret']);
    uc035Error(503, fn () => (new FiscalAuditQueryHandler())->handle($db, $config, $server, $body));
    uc035Same(0, uc035Count($db, 'internal_api_request')); uc035Same(0, uc035Count($db, 'sif_audit_event'));
});
uc035Test('HMAC credential padding follows the existing trimmed signing client contract', function () use ($body): void {
    $db = uc035Fixture(); $config = uc035Config();
    $config['internal_api']['secret'] = " \t" . $config['internal_api']['secret'] . "\t\n ";
    $config['internal_api']['key_id'] = ' ' . $config['internal_api']['key_id'] . ' ';
    $result = (new FiscalAuditQueryHandler())->handle($db, $config, uc035Signed($body), $body);
    uc035Same(true, $result['ok']); uc035Same(1, uc035Count($db, 'internal_api_request'));
    uc035Same(1, uc035Count($db, 'sif_audit_event'));
});
uc035Test('Broken replay-journal persistence cannot authenticate a read', function () use ($body): void {
    $db = uc035Fixture();
    $db->exec('CREATE TRIGGER ignore_claim BEFORE INSERT ON internal_api_request BEGIN SELECT RAISE(IGNORE); END');
    uc035Error(503, fn () => (new FiscalAuditQueryHandler())->handle($db, uc035Config(), uc035Signed($body), $body));
    uc035Same(0, uc035Count($db, 'internal_api_request')); uc035Same(0, uc035Count($db, 'sif_audit_event'));
});
uc035Test('Ignored duplicate INSERT cannot reuse a previously durable signed claim', function () use ($body): void {
    $db = uc035Fixture(); $server = uc035Signed($body); $handler = new FiscalAuditQueryHandler();
    $handler->handle($db, uc035Config(), $server, $body);
    $db->exec('CREATE TRIGGER ignore_duplicate BEFORE INSERT ON internal_api_request '
        . 'WHEN EXISTS (SELECT 1 FROM internal_api_request WHERE REQUEST_ID = NEW.REQUEST_ID) '
        . 'BEGIN SELECT RAISE(IGNORE); END');
    uc035Error(503, fn () => $handler->handle($db, uc035Config(), $server, $body));
    uc035Same(1, uc035Count($db, 'internal_api_request')); uc035Same(1, uc035Count($db, 'sif_audit_event'));
});
uc035Test('Persisted but altered request claim cannot authorize fiscal reading', function () use ($body): void {
    $db = uc035Fixture();
    $db->exec("CREATE TRIGGER alter_claim AFTER INSERT ON internal_api_request BEGIN
        UPDATE internal_api_request SET BODY_HASH = 'altered' WHERE REQUEST_ID = NEW.REQUEST_ID; END");
    uc035Error(503, fn () => (new FiscalAuditQueryHandler())->handle($db, uc035Config(), uc035Signed($body), $body));
    uc035Same(1, uc035Count($db, 'internal_api_request')); uc035Same(0, uc035Count($db, 'sif_audit_event'));
});
foreach (['query_false', 'fetch_column_false', 'fetch_error'] as $fault) {
    uc035Test('Replay INSERT acknowledgement ' . $fault . ' fails before fiscal reading', function () use ($fault, $body): void {
        $db = uc035Fixture(); $db->fault = $fault; $db->target = 'SELECT changes()';
        uc035Error(503, fn () => (new FiscalAuditQueryHandler())->handle($db, uc035Config(), uc035Signed($body), $body));
        $db->fault = ''; uc035Same(0, uc035Count($db, 'sif_audit_event'));
    });
}
foreach (['prepare_false', 'execute_false', 'fetch_error'] as $fault) {
    uc035Test('Replay claim readback ' . $fault . ' fails before fiscal reading', function () use ($fault, $body): void {
        $db = uc035Fixture(); $db->fault = $fault; $db->target = 'SELECT KEY_ID';
        uc035Error(503, fn () => (new FiscalAuditQueryHandler())->handle($db, uc035Config(), uc035Signed($body), $body));
        $db->fault = ''; uc035Same(0, uc035Count($db, 'sif_audit_event'));
    });
}

echo "UC035 native SQLite/service/HMAC: {$passed} PASS, {$failed} FAIL; no application migrations or external services.\n";
exit($failed === 0 ? 0 : 1);
