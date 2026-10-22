<?php
declare(strict_types=1);

/**
 * UC-008 preparation prototype: executable fake-PDO regressions only.
 * Does not connect to MySQL, mutate real data, use HTTP or enable a flag.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\IncidentCommandPreparation;

final class Uc008SchemaStatement extends PDOStatement
{
    public function __construct(private Uc008PrepareDb $db, private string $sql) {}
    public function fetchColumn(int $column = 0): mixed {
        return $this->sql === 'SELECT @@SESSION.autocommit' ? $this->db->autocommit : $this->db->schema;
    }
}

final class Uc008PrepareDb extends PDO
{
    public array $prepared = [];
    public array $journal = [];
    public bool $missingTable = false;
    public string $schema = 'sif_dev';
    public array $schemaProbes = [];
    public bool $transaction = false;
    public bool $failBegin = false;
    public bool $failCommit = false;
    public bool $failClaimExecute = false;
    public bool $failInsertExecute = false;
    public bool $zeroInsertAffected = false;
    public bool $failStatusExecute = false;
    public bool $failKeyExecute = false;
    public bool $failJournalExecute = false;
    public bool $failPrepareInsert = false;
    public bool $failPrepareStatus = false;
    public int|string|null $autocommit = 1;
    public bool $failAutocommitQuery = false;
    public int $commits = 0;
    public int $rollbacks = 0;
    public function __construct() {}
    public function inTransaction(): bool { return $this->transaction; }
    public function beginTransaction(): bool { if ($this->failBegin) return false; $this->transaction = true; return true; }
    public function commit(): bool { if ($this->failCommit) return false; $this->transaction = false; $this->commits++; return true; }
    public function rollBack(): bool { $this->transaction = false; $this->rollbacks++; return true; }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($query === 'SELECT @@SESSION.autocommit' && $this->failAutocommitQuery) {
            throw new RuntimeException('Synthetic session autocommit unavailable');
        }
        if (!in_array($query, ['SELECT DATABASE()', 'SELECT @@SESSION.autocommit'], true)) {
            throw new LogicException('Unexpected schema probe');
        }
        $this->schemaProbes[] = $query;
        return new Uc008SchemaStatement($this, $query);
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (($this->failPrepareInsert && str_starts_with($query, 'INSERT INTO sif_incident_command_prepare'))
            || ($this->failPrepareStatus && str_contains($query, 'FOR UPDATE'))) {
            return false;
        }
        if ($this->missingTable) {
            $e = new PDOException('Synthetic missing table', 0);
            $e->errorInfo = ['42S02', 1146, 'Table missing'];
            throw $e;
        }
        return new Uc008PrepareStmt($this, $query);
    }
}

final class Uc008PrepareStmt extends PDOStatement
{
    private array $args = [];
    private array $rows = [];
    private int $affected = 0;
    public function __construct(private Uc008PrepareDb $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->args = $params ?? [];
        $this->rows = [];
        $this->affected = 0;
        if ($this->db->failInsertExecute && str_starts_with($this->sql, 'INSERT INTO sif_incident_command_prepare')) return false;
        if ($this->db->zeroInsertAffected && str_starts_with($this->sql, 'INSERT INTO sif_incident_command_prepare')) return true;
        if ($this->db->failStatusExecute && str_contains($this->sql, 'FOR UPDATE')) return false;
        if ($this->db->failKeyExecute && str_contains($this->sql, 'FROM sif_incident_command_prepare WHERE IDEMPOTENCY_KEY')) return false;
        if ($this->db->failJournalExecute && str_contains($this->sql, 'FROM sif_incident_action')) return false;
        if (str_starts_with($this->sql, 'INSERT INTO sif_incident_command_prepare')) {
            [$actor, $incident, $action, $correlation, $key, $hash] = $this->args;
            foreach ($this->db->prepared as $row) {
                if (strcasecmp((string) $row['IDEMPOTENCY_KEY'], $key) === 0
                    || ($row['ACTOR_ID'] === $actor && $row['COMPLETED_AT'] === null)) {
                    $e = new PDOException('Synthetic duplicate unique index', 23000);
                    $e->errorInfo = ['23000', 1062, 'Duplicate'];
                    throw $e;
                }
            }
            $this->db->prepared[] = [
                'ID' => count($this->db->prepared) + 1,
                'ACTOR_ID' => $actor, 'INCIDENT_ID' => $incident,
                'ACTION_TYPE' => $action, 'CORRELATION_ID' => $correlation,
                'IDEMPOTENCY_KEY' => $key, 'PAYLOAD_SHA256' => $hash,
                'COMPLETED_AT' => null, 'DISPATCH_CLAIMED_AT' => null,
            ];
            $this->affected = 1;
        } elseif (str_contains($this->sql, 'FROM sif_incident_command_prepare WHERE IDEMPOTENCY_KEY')) {
            $this->rows = array_values(array_filter($this->db->prepared,
                fn ($r) => strcasecmp($r['IDEMPOTENCY_KEY'], $this->args[0]) === 0));
            $this->rows = array_slice($this->rows, 0, 1);
        } elseif (str_contains($this->sql, 'FROM sif_incident_command_prepare')
                  && str_contains($this->sql, 'FOR UPDATE')) {
            if (!str_contains($this->sql, 'LIMIT 2 FOR UPDATE')) {
                throw new LogicException('Active preparation scan must be bounded to two locked rows');
            }
            $this->rows = array_slice(array_values(array_filter($this->db->prepared,
                fn ($r) => $r['ACTOR_ID'] === $this->args[0]
                  && $r['COMPLETED_AT'] === null)), 0, 2);
        } elseif (str_contains($this->sql, 'FROM sif_incident_action')) {
            $this->rows = array_values(array_filter($this->db->journal,
                fn ($r) => $r['INCIDENT_ID'] === $this->args[0]
                  && strcasecmp($r['IDEMPOTENCY_KEY'], $this->args[1]) === 0));
            $this->rows = array_slice($this->rows, 0, 1);
        } elseif (str_starts_with($this->sql, 'UPDATE sif_incident_command_prepare')
                  && str_contains($this->sql, 'SET DISPATCH_CLAIMED_AT')) {
            if ($this->db->failClaimExecute) return false;
            [$actor, $incident, $type, $correlation, $key, $hash] = $this->args;
            foreach ($this->db->prepared as &$row) {
                if ($row['ACTOR_ID'] === $actor
                    && $row['INCIDENT_ID'] === $incident
                    && $row['ACTION_TYPE'] === $type
                    && $row['CORRELATION_ID'] === $correlation
                    && $row['IDEMPOTENCY_KEY'] === $key
                    && $row['PAYLOAD_SHA256'] === $hash
                    && $row['COMPLETED_AT'] === null
                    && $row['DISPATCH_CLAIMED_AT'] === null) {
                    $row['DISPATCH_CLAIMED_AT'] = '2026-10-21 12:31:00.000000';
                    $this->affected++;
                }
            }
            unset($row);
        } elseif (str_starts_with($this->sql, 'UPDATE sif_incident_command_prepare')) {
            foreach ($this->db->prepared as &$row) {
                if ($row['ID'] === $this->args[0]
                    && $row['ACTOR_ID'] === $this->args[1]
                    && $row['COMPLETED_AT'] === null) {
                    $row['COMPLETED_AT'] = '2026-10-21 11:30:00.000000';
                    $this->affected++;
                }
            }
            unset($row);
        } else {
            throw new LogicException('Unrecognized SQL in fake PDO: ' . $this->sql);
        }
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->rows[0] ?? false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
    public function rowCount(): int { return $this->affected; }
}

$ledger = new IncidentCommandPreparation();
$actor = ['actor_id' => 'manager-1', 'roles' => ['SIF_ADMIN']];
$roles = ['SIF_ADMIN'];
$correlation = '12345678-1234-4234-9234-123456789abc';
$command = [
    'action' => 'assign', 'incident_id' => 7, 'correlation_id' => $correlation,
    'idempotency_key' => 'PANEL|ASSIGN|7|' . $correlation,
    'assignee_id' => 'synthetic-owner', 'reason_code' => 'TRIAGE'
];
$tests = [];
$check = static function (string $name, callable $run) use (&$tests): void { $tests[$name] = $run; };
$expect = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
};
$errCode = static function (callable $callback, int $code): void {
    try { $callback(); }
    catch (Throwable $e) { if ((int) $e->getCode() === $code) return; }
    throw new RuntimeException('Expected failure ' . $code);
};
$check('default OFF and DEV-only exact opt in', function () use ($expect): void {
    $oldFlag = getenv('SIF_UC008_DURABLE_PREPARE_ENABLED');
    $oldEnv = getenv('SIF_ENV');
    try {
        putenv('SIF_UC008_DURABLE_PREPARE_ENABLED');
        putenv('SIF_ENV=development');
        $expect(!IncidentCommandPreparation::enabled(), 'default was enabled');
        putenv('SIF_UC008_DURABLE_PREPARE_ENABLED=1');
        $expect(IncidentCommandPreparation::enabled(), 'DEV explicit 1 blocked');
        foreach (['production', 'preproduction', 'test', 'local', ''] as $env) {
            putenv('SIF_ENV=' . $env);
            $expect(!IncidentCommandPreparation::enabled(), 'unexpected activation ' . $env);
        }
    } finally {
        $oldFlag === false ? putenv('SIF_UC008_DURABLE_PREPARE_ENABLED') :
            putenv('SIF_UC008_DURABLE_PREPARE_ENABLED=' . $oldFlag);
        $oldEnv === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $oldEnv);
    }
});
$check('prepare stores only opaque actor identity and payload hash', function () use ($ledger, $actor, $roles, $command, $expect): void {
    $db = new Uc008PrepareDb();
    $result = $ledger->prepare($db, $actor, $roles, $command);
    $row = $db->prepared[0];
    $expect($result['prepared'] === true && $result['retry_authorized'] === false, 'prepare response');
    $expect(!array_key_exists('assignee_id', $row) && !array_key_exists('reason_code', $row), 'payload leaked');
    $expect(strlen($row['PAYLOAD_SHA256']) === 64, 'hash absent');
});
$check('prepare replay with identical bytes is idempotent', function () use ($ledger, $actor, $roles, $command, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $expect($ledger->prepare($db, $actor, $roles, $command)['reused'] === true, 'not reused');
    $expect(count($db->prepared) === 1, 'duplicate intent');
});
$check('same key altered payload is rejected', function () use ($ledger, $actor, $roles, $command, $errCode): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $errCode(fn () => $ledger->prepare($db, $actor, $roles,
        array_replace($command, ['reason_code' => 'MODIFIED'])), 409);
});
$check('collation-equivalent key cannot alias intent', function () use ($ledger, $actor, $roles, $command, $errCode): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $changed = $command;
    $changed['correlation_id'] = strtoupper($changed['correlation_id']);
    $changed['idempotency_key'] = strtoupper($changed['idempotency_key']);
    $errCode(fn () => $ledger->prepare($db, $actor, $roles, $changed), 409);
});
$check('unconfirmed command blocks second reservation', function () use ($ledger, $actor, $roles, $command, $errCode): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $other = $command;
    $other['incident_id'] = 8;
    $other['idempotency_key'] = str_replace('ASSIGN|7|', 'ASSIGN|8|', $command['idempotency_key']);
    $errCode(fn () => $ledger->prepare($db, $actor, $roles, $other), 409);
});
$check('reject mutation lacking matching preparation', function () use ($ledger, $actor, $roles, $command, $errCode): void {
    $db = new Uc008PrepareDb();
    $errCode(fn () => $ledger->assertPrepared($db, $actor, $roles, $command), 409);
    $ledger->prepare($db, $actor, $roles, $command);
    $ledger->assertPrepared($db, $actor, $roles, $command);
    $errCode(fn () => $ledger->assertPrepared($db, $actor, $roles,
        array_replace($command, ['assignee_id' => 'changed'])), 409);
});
$check('absent journal returns REVIEW_REQUIRED without retry', function () use ($ledger, $actor, $roles, $command, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $state = $ledger->status($db, $actor, $roles);
    $expect($state['status'] === 'REVIEW_REQUIRED' && !$state['retry_authorized'], 'unknown commit unlocked');
    $expect($db->prepared[0]['COMPLETED_AT'] === null, 'unconfirmed row completed');
});
$check('matching journal identity does not prove prepared HTTP payload', function () use ($ledger, $actor, $roles, $command, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $db->journal[] = [
        'INCIDENT_ID' => 7,
        'ACTOR_ID' => 'manager-1',
        'ACTION_TYPE' => 'ASSIGN',
        'CORRELATION_ID' => $command['correlation_id'],
        'IDEMPOTENCY_KEY' => $command['idempotency_key'],
        'UUID_ACTION' => '87654321-9876-4876-9876-123456789abc',
        // UC-081 hash represents a DIFFERENT server-side canonical payload;
        // even a plausible digest is not equivalent to the pre-submit JSON.
        'PAYLOAD_HASH' => str_repeat('a', 64),
    ];
    foreach ([1, 2] as $attempt) {
        $state = $ledger->status($db, $actor, $roles);
        $expect($state['status'] === 'REVIEW_REQUIRED', 'identity-only match released the slot');
        $expect(($state['journal_identity_confirmed'] ?? false) === true, 'journal identity was not acknowledged');
        $expect(($state['payload_provenance_confirmed'] ?? true) === false, 'unverified payload reported as confirmed');
        $expect($state['retry_authorized'] === false, 'retry was incorrectly authorized');
        $expect($db->prepared[0]['COMPLETED_AT'] === null, 'identity-only match completed the reservation');
    }
});
$check('matching journal cannot be used to bypass payload-proof guard with another body', function () use ($ledger, $actor, $roles, $command, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $db->journal[] = [
        'INCIDENT_ID' => 7, 'ACTOR_ID' => 'manager-1',
        'ACTION_TYPE' => 'ASSIGN', 'CORRELATION_ID' => $command['correlation_id'],
        'IDEMPOTENCY_KEY' => $command['idempotency_key'],
        'UUID_ACTION' => '87654321-9876-4876-9876-123456789abc',
        'PAYLOAD_HASH' => str_repeat('f', 64),
    ];
    $state = $ledger->status($db, $actor, $roles);
    $expect($state['status'] === 'REVIEW_REQUIRED'
        && ($state['payload_provenance_confirmed'] ?? null) === false
        && $db->prepared[0]['COMPLETED_AT'] === null,
        'incomparable journal digest unlocked prepared command');
});
$check('foreign actor may not release pending command', function () use ($ledger, $actor, $roles, $command, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $expect($ledger->status($db, ['actor_id' => 'another-manager', 'roles' => ['SIF_ADMIN']], $roles)['status'] === 'READY', 'foreign active scope');
    $expect($db->prepared[0]['COMPLETED_AT'] === null, 'foreign mutation');
});
$check('collation-mismatched journal cannot release', function () use ($ledger, $actor, $roles, $command, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $db->journal[] = [
        'INCIDENT_ID' => 7, 'ACTOR_ID' => 'manager-1',
        'ACTION_TYPE' => 'ASSIGN', 'CORRELATION_ID' => $command['correlation_id'],
        'IDEMPOTENCY_KEY' => strtoupper($command['idempotency_key']),
        'UUID_ACTION' => '87654321-9876-4876-9876-123456789abc',
    ];
    $expect($ledger->status($db, $actor, $roles)['status'] === 'REVIEW_REQUIRED', 'casefolded journal accepted');
});
$check('insufficient role denied before SQL', function () use ($ledger, $roles, $command, $errCode): void {
    $errCode(fn () => $ledger->prepare(new Uc008PrepareDb(),
        ['actor_id' => 'viewer', 'roles' => ['AUDITOR_FISCAL']], $roles, $command), 403);
});
$check('incorrect command identity rejected', function () use ($ledger, $actor, $roles, $command, $errCode): void {
    $errCode(fn () => $ledger->prepare(new Uc008PrepareDb(), $actor, $roles,
        array_replace($command, ['correlation_id' => 'invalid'])), 422);
});
$check('missing table fails closed before mutation', function () use ($ledger, $actor, $roles, $command, $expect): void {
    $db = new Uc008PrepareDb();
    $db->missingTable = true;
    $error = null;
    try { $ledger->prepare($db, $actor, $roles, $command); }
    catch (PDOException $e) { $error = $e; }
    $expect($error instanceof PDOException, 'schema bypass');
});

$check('non-DEV schema blocks preparation before persistence', function () use ($ledger, $actor, $roles, $command, $errCode, $expect): void {
    $db = new Uc008PrepareDb(); $db->schema = 'factures';
    $errCode(fn () => $ledger->prepare($db, $actor, $roles, $command), 503);
    $expect($db->prepared === [], 'wrong schema prepared a command');
});
$check('non-DEV schema blocks status before opening a transaction', function () use ($ledger, $actor, $roles, $errCode, $expect): void {
    $db = new Uc008PrepareDb(); $db->schema = 'sif_pre';
    $errCode(fn () => $ledger->status($db, $actor, $roles), 503);
    $expect(!$db->transaction && $db->commits === 0, 'wrong schema opened transaction');
});
$check('non-DEV schema blocks mutation even with an earlier valid prepared row', function () use ($ledger, $actor, $roles, $command, $errCode): void {
    $db = new Uc008PrepareDb(); $ledger->prepare($db, $actor, $roles, $command);
    $db->schema = 'factures';
    $errCode(fn () => $ledger->assertPrepared($db, $actor, $roles, $command), 503);
});
$check('missing effective schema blocks all preparation', function () use ($ledger, $actor, $roles, $command, $errCode): void {
    $db = new Uc008PrepareDb(); $db->schema = '';
    $errCode(fn () => $ledger->prepare($db, $actor, $roles, $command), 503);
});
$check('a disabled opt-in blocks the service even with DEV schema', function () use ($ledger, $actor, $roles, $command, $errCode): void {
    $old = getenv('SIF_UC008_DURABLE_PREPARE_ENABLED');
    try {putenv('SIF_UC008_DURABLE_PREPARE_ENABLED=0');
        $errCode(fn () => $ledger->prepare(new Uc008PrepareDb(), $actor, $roles, $command), 503);
    } finally { $old === false ? putenv('SIF_UC008_DURABLE_PREPARE_ENABLED') : putenv('SIF_UC008_DURABLE_PREPARE_ENABLED=' . $old); }
});

$check('multiple active actor reservations fail closed with bounded locking read', function () use ($ledger, $actor, $roles, $command, $errCode, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $duplicate = $db->prepared[0];
    $duplicate['ID'] = 2;
    $duplicate['IDEMPOTENCY_KEY'] = 'PANEL|ASSIGN|8|' . $command['correlation_id'];
    $duplicate['INCIDENT_ID'] = 8;
    $db->prepared[] = $duplicate; // simulated invalid legacy/corrupted schema
    $errCode(fn () => $ledger->status($db, $actor, $roles), 409);
    $expect($db->rollbacks === 1 && $db->commits === 0, 'Ambiguous active rows did not roll back');
    $expect($db->prepared[0]['COMPLETED_AT'] === null, 'First command prematurely resolved');
});
$check('failed journal/schema SELECT inside status rolls back', function () use ($ledger, $actor, $roles, $command, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $db->missingTable = true;
    $failed = false;
    try { $ledger->status($db, $actor, $roles); }
    catch (PDOException) { $failed = true; }
    $expect($failed && $db->rollbacks === 1 && !$db->transaction, 'Failed query left transaction open');
});

$check('status transaction begin false never reports READY', function () use ($ledger, $actor, $roles, $errCode, $expect): void {
    $db = new Uc008PrepareDb();
    $db->failBegin = true;
    $errCode(fn () => $ledger->status($db, $actor, $roles), 503);
    $expect($db->commits === 0 && !$db->transaction, 'Failed begin reported success');
});
$check('status transaction commit false never reports READY', function () use ($ledger, $actor, $roles, $errCode, $expect): void {
    $db = new Uc008PrepareDb();
    $db->failCommit = true;
    $errCode(fn () => $ledger->status($db, $actor, $roles), 503);
    $expect($db->commits === 0 && $db->rollbacks === 1 && !$db->transaction,
        'Failed commit was not rolled back');
});

$check('no command can dispatch before durable preparation', function () use ($ledger, $actor, $roles, $command, $errCode): void {
    $errCode(fn () => $ledger->claimDispatch(new Uc008PrepareDb(), $actor, $roles, $command), 409);
});
$check('first exact dispatch claim succeeds and duplicate fails closed', function () use ($ledger, $actor, $roles, $command, $errCode, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $ledger->claimDispatch($db, $actor, $roles, $command);
    $expect($db->prepared[0]['DISPATCH_CLAIMED_AT'] !== null, 'claim not persisted');
    $errCode(fn () => $ledger->claimDispatch($db, $actor, $roles, $command), 409);
    $expect(count($db->prepared) === 1 && $db->journal === [], 'duplicate dispatch changed journal');
});
$check('payload mismatch cannot consume prepared dispatch', function () use ($ledger, $actor, $roles, $command, $errCode, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $errCode(fn () => $ledger->claimDispatch($db, $actor, $roles,
        array_replace($command, ['assignee_id' => 'other'])), 409);
    $expect($db->prepared[0]['DISPATCH_CLAIMED_AT'] === null, 'wrong payload claimed dispatch');
});
$check('other actor cannot consume dispatch claim', function () use ($ledger, $actor, $roles, $command, $errCode, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $errCode(fn () => $ledger->claimDispatch($db,
        ['actor_id' => 'second-actor', 'roles' => ['SIF_ADMIN']], $roles, $command), 409);
    $expect($db->prepared[0]['DISPATCH_CLAIMED_AT'] === null, 'second actor claimed dispatch');
});
$check('nonthrowing SQL claim failure remains unavailable', function () use ($ledger, $actor, $roles, $command, $errCode, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $db->failClaimExecute = true;
    $errCode(fn () => $ledger->claimDispatch($db, $actor, $roles, $command), 503);
    $expect($db->prepared[0]['DISPATCH_CLAIMED_AT'] === null, 'false execution still wrote a claim');
});
$check('autocommit OFF refuses claim without consuming prepared slot', function () use ($ledger, $actor, $roles, $command, $errCode, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $db->autocommit = 0;
    $errCode(fn () => $ledger->claimDispatch($db, $actor, $roles, $command), 503);
    $expect($db->prepared[0]['DISPATCH_CLAIMED_AT'] === null, 'claim written without autocommit');
});
$check('unknown autocommit refuses claim', function () use ($ledger, $actor, $roles, $command, $errCode, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $db->autocommit = null;
    $errCode(fn () => $ledger->claimDispatch($db, $actor, $roles, $command), 503);
    $expect($db->prepared[0]['DISPATCH_CLAIMED_AT'] === null, 'unknown autocommit wrote claim');
});
$check('autocommit query failure refuses claim without leaking diagnostics', function () use ($ledger, $actor, $roles, $command, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $db->failAutocommitQuery = true;
    try { $ledger->claimDispatch($db, $actor, $roles, $command); }
    catch (Throwable $e) {
        $expect((int)$e->getCode() === 503 && !str_contains($e->getMessage(), 'Synthetic'),
            'autocommit error was leaked');
        $expect($db->prepared[0]['DISPATCH_CLAIMED_AT'] === null, 'autocommit failure wrote claim');
        return;
    }
    throw new RuntimeException('Autocommit query failure did not reject');
});
$check('claimed command remains REVIEW_REQUIRED even with no journal', function () use ($ledger, $actor, $roles, $command, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $ledger->claimDispatch($db, $actor, $roles, $command);
    $status = $ledger->status($db, $actor, $roles);
    $expect($status['status'] === 'REVIEW_REQUIRED'
        && $status['retry_authorized'] === false
        && $db->prepared[0]['COMPLETED_AT'] === null, 'claim authorized retry or completion');
});

$check('prepare rejects nonthrowing INSERT failure without acknowledgement', function () use ($ledger, $actor, $roles, $command, $errCode, $expect): void {
    $db = new Uc008PrepareDb();
    $db->failInsertExecute = true;
    $errCode(fn () => $ledger->prepare($db, $actor, $roles, $command), 503);
    $expect($db->prepared === [], 'False INSERT acknowledged or persisted');
});
$check('prepare rejects successful INSERT with zero rows affected', function () use ($ledger, $actor, $roles, $command, $errCode, $expect): void {
    $db = new Uc008PrepareDb();
    $db->zeroInsertAffected = true;
    $errCode(fn () => $ledger->prepare($db, $actor, $roles, $command), 503);
    $expect($db->prepared === [], 'Zero-row INSERT acknowledged');
});
$check('prepare rejects PDO prepare returning false', function () use ($ledger, $actor, $roles, $command, $errCode, $expect): void {
    $db = new Uc008PrepareDb();
    $db->failPrepareInsert = true;
    $errCode(fn () => $ledger->prepare($db, $actor, $roles, $command), 503);
    $expect($db->prepared === [], 'Missing INSERT statement acknowledged');
});
$check('prepare requires autocommit and no outer transaction', function () use ($ledger, $actor, $roles, $command, $errCode, $expect): void {
    $db = new Uc008PrepareDb();
    $db->autocommit = 0;
    $errCode(fn () => $ledger->prepare($db, $actor, $roles, $command), 503);
    $expect($db->prepared === [], 'Uncommitted pre-submit accepted');
    $db->autocommit = 1;
    $db->beginTransaction();
    $errCode(fn () => $ledger->prepare($db, $actor, $roles, $command), 409);
    $expect($db->prepared === [], 'Nested prepare accepted');
    $db->rollBack();
});
$check('status execute=false cannot report READY and rolls back', function () use ($ledger, $actor, $roles, $errCode, $expect): void {
    $db = new Uc008PrepareDb();
    $db->failStatusExecute = true;
    $errCode(fn () => $ledger->status($db, $actor, $roles), 503);
    $expect($db->commits === 0 && $db->rollbacks === 1 && !$db->transaction,
        'False SELECT was treated as an empty active ledger');
});
$check('status PDO prepare=false cannot report READY', function () use ($ledger, $actor, $roles, $errCode, $expect): void {
    $db = new Uc008PrepareDb();
    $db->failPrepareStatus = true;
    $errCode(fn () => $ledger->status($db, $actor, $roles), 503);
    $expect($db->rollbacks === 1 && !$db->transaction, 'Missing SELECT statement unlocked actor');
});
$check('failed journal SELECT returns 503, never proves absence', function () use ($ledger, $actor, $roles, $command, $errCode, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $db->failJournalExecute = true;
    $errCode(fn () => $ledger->status($db, $actor, $roles), 503);
    $expect($db->rollbacks === 1 && $db->prepared[0]['COMPLETED_AT'] === null,
        'Journal error was treated as a legitimate absence');
});
$check('failed key lookup cannot permit dispatch or duplicate replay', function () use ($ledger, $actor, $roles, $command, $errCode, $expect): void {
    $db = new Uc008PrepareDb();
    $ledger->prepare($db, $actor, $roles, $command);
    $db->failKeyExecute = true;
    $errCode(fn () => $ledger->claimDispatch($db, $actor, $roles, $command), 503);
    $errCode(fn () => $ledger->prepare($db, $actor, $roles, $command), 503);
    $expect($db->prepared[0]['DISPATCH_CLAIMED_AT'] === null, 'Failed lookup allowed a claim');
});

$oldEnv = getenv('SIF_ENV');
$oldFlag = getenv('SIF_UC008_DURABLE_PREPARE_ENABLED');
putenv('SIF_ENV=development');
putenv('SIF_UC008_DURABLE_PREPARE_ENABLED=1');
$failed = 0;
foreach ($tests as $name => $run) {
    try { $run(); echo 'PASS ' . $name . PHP_EOL; }
    catch (Throwable $e) { $failed++; echo 'FAIL ' . $name . ' : ' . $e->getMessage() . PHP_EOL; }
}
($oldEnv === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $oldEnv));
($oldFlag === false ? putenv('SIF_UC008_DURABLE_PREPARE_ENABLED') : putenv('SIF_UC008_DURABLE_PREPARE_ENABLED=' . $oldFlag));
echo count($tests)-$failed, ' PASS / ', $failed, ' FAIL / ', count($tests), ' checks', PHP_EOL;
exit($failed ? 1 : 0);
