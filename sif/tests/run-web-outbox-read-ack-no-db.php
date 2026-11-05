<?php

declare(strict_types=1);

// The real guard reads synthetic metadata through PDO doubles only.
// No connection, DDL, ledger, migration source or invoice row is touched.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\WebInvoiceRelationOutboxMigrationGuard;

final class WebOutboxReadAckStatement extends \PDOStatement
{
    public int $executeCalls = 0;
    public int $fetches = 0;
    public int $scalarFetches = 0;
    public array $params = [];

    public function __construct(
        private WebOutboxReadAckPdo $db,
        public readonly string $kind,
        private array $fault,
    ) {}

    public function execute(?array $params = null): bool
    {
        ++$this->executeCalls;
        $this->params = $params ?? [];
        if ($this->fault['execute_throw'] ?? false) {
            throw new \PDOException('Synthetic metadata execute failure');
        }
        return !($this->fault['execute_false'] ?? false);
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode !== \PDO::FETCH_ASSOC || $this->executeCalls !== 1) {
            throw new \LogicException('Metadata must be fetched associatively after execute');
        }
        ++$this->fetches;
        if ($this->fault['fetch_throw'] ?? false) {
            throw new \PDOException('Synthetic metadata fetch failure');
        }
        if ($this->fault['execute_false'] ?? false) {
            return [];
        }
        return array_key_exists('rows', $this->fault)
            ? $this->fault['rows'] : $this->db->rows($this->kind, $this->params);
    }

    // Retain the old scalar engine path so baseline failures demonstrate the
    // ignored read acknowledgement rather than an unavailable test-double API.
    public function fetchColumn(int $column = 0): mixed
    {
        if ($this->kind !== 'engine' || $column !== 0 || $this->executeCalls !== 1) {
            throw new \LogicException('Unexpected scalar metadata read');
        }
        ++$this->fetches;
        ++$this->scalarFetches;
        if ($this->fault['fetch_throw'] ?? false) {
            throw new \PDOException('Synthetic scalar metadata fetch failure');
        }
        if ($this->fault['execute_false'] ?? false) {
            return false;
        }
        $rows = array_key_exists('rows', $this->fault)
            ? $this->fault['rows'] : $this->db->rows($this->kind, $this->params);
        return $rows[0]['ENGINE'] ?? false;
    }

    public function errorCode(): ?string
    {
        $phase = $this->fetches === 0 ? 'before' : 'after';
        if ($this->fault['error_throw_' . $phase] ?? false) {
            throw new \PDOException('Synthetic metadata SQLSTATE failure');
        }
        return array_key_exists('state_' . $phase, $this->fault)
            ? $this->fault['state_' . $phase] : '00000';
    }
}

final class WebOutboxReadAckPdo extends \PDO
{
    public array $prepared = [];
    public array $statements = [];
    public array $rawQueries = [];
    public array $mutations = [];
    private array $occurrences = [];
    public bool $faultReached = false;

    public function __construct(private array $fixture = [], private array $fault = []) {}

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->prepared[] = $query;
        $sql = strtoupper((string) preg_replace('/\s+/', ' ', trim($query)));
        if (!str_starts_with($sql, 'SELECT ') || str_contains($sql, ';')
            || !str_contains($sql, 'TABLE_SCHEMA=DATABASE()')) {
            throw new \LogicException('Outbox guard must use closed metadata SELECT statements');
        }
        $kind = match (true) {
            str_contains($sql, 'FROM INFORMATION_SCHEMA.COLUMNS ') => 'columns',
            str_contains($sql, 'FROM INFORMATION_SCHEMA.TABLES ') => 'engine',
            str_contains($sql, 'FROM INFORMATION_SCHEMA.STATISTICS ') => 'indexes',
            str_contains($sql, 'FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE ') => 'foreign',
            default => throw new \LogicException('Unexpected metadata source or ledger read'),
        };
        $occurrence = $this->occurrences[$kind] = ($this->occurrences[$kind] ?? 0) + 1;
        $selected = ($this->fault['kind'] ?? null) === $kind
            && ($this->fault['occurrence'] ?? 1) === $occurrence;
        $fault = $selected ? $this->fault : [];
        $this->faultReached = $this->faultReached || $selected;
        if ($fault['prepare_throw'] ?? false) {
            throw new \PDOException('Synthetic metadata prepare failure');
        }
        if ($fault['prepare_false'] ?? false) {
            return false;
        }
        $statement = new WebOutboxReadAckStatement($this, $kind, $fault);
        $this->statements[] = $statement;
        return $statement;
    }

    public function rows(string $kind, array $params): array
    {
        $table = $params[0] ?? null;
        if (!in_array($table, ['factura', 'web_invoice_relation_outbox',
            'web_invoice_relation_projection_event'], true)) {
            throw new \LogicException('Unexpected metadata table');
        }
        $present = $table === 'factura' || in_array($table, $this->fixture['children'] ?? [], true);
        if (!$present) {
            return [];
        }
        if ($kind === 'engine') {
            return [['ENGINE' => $this->fixture['engine'] ?? 'InnoDB']];
        }
        if ($kind === 'columns') {
            $spec = match ($table) {
                'factura' => ['UUID_FACTURA' => ['char(36)', 'NO']],
                'web_invoice_relation_outbox' => [
                    'UUID_FACTURA' => ['char(36)', 'NO'], 'STATUS' => ['varchar(24)', 'NO'],
                    'ATTEMPTS' => ['int unsigned', 'NO'], 'NEXT_ATTEMPT_AT' => ['datetime(6)', 'NO'],
                    'LEASE_TOKEN' => ['char(32)', 'YES'], 'LEASE_UNTIL' => ['datetime(6)', 'YES'],
                    'LAST_CODE' => ['varchar(80)', 'YES'], 'CREATED_AT' => ['datetime(6)', 'NO'],
                    'UPDATED_AT' => ['datetime(6)', 'NO'],
                ],
                default => [
                    'ID' => ['bigint unsigned', 'NO'], 'UUID_FACTURA' => ['char(36)', 'NO'],
                    'LEASE_TOKEN' => ['char(32)', 'NO'], 'ATTEMPT' => ['int unsigned', 'NO'],
                    'RESULT_STATUS' => ['varchar(24)', 'NO'], 'RESULT_CODE' => ['varchar(80)', 'NO'],
                    'CREATED_AT' => ['datetime(6)', 'NO'],
                ],
            };
            $rows = [];
            foreach ($spec as $column => [$type, $nullable]) {
                $charset = $column === 'UUID_FACTURA' ? ($this->fixture['charset'] ?? 'utf8mb4')
                    : ($column === 'LEASE_TOKEN' ? 'ascii' : null);
                $collation = $column === 'UUID_FACTURA' ? ($this->fixture['collation'] ?? 'utf8mb4_unicode_ci')
                    : ($column === 'LEASE_TOKEN' ? 'ascii_bin' : null);
                $rows[] = ['COLUMN_NAME' => $column, 'COLUMN_TYPE' => $type, 'IS_NULLABLE' => $nullable,
                    'CHARACTER_SET_NAME' => $charset, 'COLLATION_NAME' => $collation,
                    'EXTRA' => $column === 'ID' ? 'auto_increment' : ''];
            }
            return $rows;
        }
        if ($kind === 'indexes') {
            $keys = $table === 'web_invoice_relation_outbox'
                ? ['PRIMARY' => [['UUID_FACTURA'], true],
                    'idx_web_invoice_relation_outbox_work' => [['STATUS', 'NEXT_ATTEMPT_AT', 'LEASE_UNTIL'], false]]
                : ['PRIMARY' => [['ID'], true],
                    'uq_web_invoice_relation_projection_lease' => [['UUID_FACTURA', 'LEASE_TOKEN'], true],
                    'idx_web_invoice_relation_projection_document' => [['UUID_FACTURA', 'ID'], false]];
            $rows = [];
            foreach ($keys as $name => [$columns, $unique]) {
                foreach ($columns as $index => $column) {
                    $rows[] = ['INDEX_NAME' => $name, 'NON_UNIQUE' => $unique ? 0 : 1,
                        'COLUMN_NAME' => $column, 'SEQ_IN_INDEX' => $index + 1];
                }
            }
            return $rows;
        }
        $expectedForeign = $table === 'web_invoice_relation_outbox'
            ? 'fk_web_invoice_relation_outbox_invoice' : 'fk_web_invoice_relation_projection_event';
        if (($params[1] ?? null) !== $expectedForeign) {
            throw new \LogicException('Unexpected metadata FK');
        }
        return [['COLUMN_NAME' => 'UUID_FACTURA', 'REFERENCED_TABLE_NAME' => 'factura',
            'REFERENCED_COLUMN_NAME' => 'UUID_FACTURA', 'SAME_SCHEMA' => 1,
            'UPDATE_RULE' => 'RESTRICT', 'DELETE_RULE' => 'RESTRICT']];
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$args): \PDOStatement|false
    {
        $this->rawQueries[] = $query;
        throw new \LogicException('Outbox metadata requires prepared execution');
    }

    public function exec(string $statement): int|false
    {
        $this->mutations[] = $statement;
        throw new \LogicException('Outbox guard must not mutate SQL or ledger');
    }

    public function beginTransaction(): bool
    {
        $this->mutations[] = 'BEGIN';
        throw new \LogicException('Outbox guard must not begin a transaction');
    }

    public function commit(): bool
    {
        $this->mutations[] = 'COMMIT';
        throw new \LogicException('Outbox guard must not commit');
    }

    public function rollBack(): bool
    {
        $this->mutations[] = 'ROLLBACK';
        throw new \LogicException('Outbox guard must not roll back');
    }
}

$both = ['web_invoice_relation_outbox', 'web_invoice_relation_projection_event'];
$cases = [];
$add = static function (string $name, array $fixture = [], array $fault = [], bool $reject = false,
    string $method = 'before', ?string $migration = null, bool $noReads = false) use (&$cases): void {
    $cases[$name] = compact('fixture', 'fault', 'reject', 'method', 'migration', 'noReads');
};
$add('dynamic preflight accepts confirmed absent children');
$add('static preflight accepts confirmed absent unicode children', [], [], false, 'before',
    WebInvoiceRelationOutboxMigrationGuard::STATIC_PRELUDE);
$add('dynamic preflight accepts complete canonical children', ['children' => $both]);
$add('postflight accepts complete canonical children', ['children' => $both], [], false, 'after');
$add('postflight rejects confirmed absent children', [], [], true, 'after');
$add('postflight rejects confirmed partial children', ['children' => [$both[0]]], [], true, 'after');
$add('dynamic preflight accepts confirmed partial children', ['children' => [$both[0]]]);
foreach (['ascii_bin' => 'ascii', 'utf8mb4_0900_ai_ci' => 'utf8mb4'] as $collation => $charset) {
    $fixture = compact('charset', 'collation') + ['children' => $both];
    $add('static preserves complete ' . $collation . ' children', $fixture, [], false, 'before',
        WebInvoiceRelationOutboxMigrationGuard::STATIC_PRELUDE);
    $add('historical preserves complete ' . $collation . ' children', $fixture, [], false, 'before',
        WebInvoiceRelationOutboxMigrationGuard::HISTORICAL);
    $add('postflight accepts complete ' . $collation . ' children', $fixture, [], false, 'after');
}
$add('static rejects absent children on ascii parent', ['charset' => 'ascii', 'collation' => 'ascii_bin'],
    [], true, 'before', WebInvoiceRelationOutboxMigrationGuard::STATIC_PRELUDE);
$add('historical rejects absent children on unicode parent', [], [], true, 'before',
    WebInvoiceRelationOutboxMigrationGuard::HISTORICAL);
$add('historical accepts absent children on ascii parent', ['charset' => 'ascii', 'collation' => 'ascii_bin'],
    [], false, 'before', WebInvoiceRelationOutboxMigrationGuard::HISTORICAL);
$add('unknown migration rejects before metadata reads', [], [], true, 'before', 'unknown.sql', true);
$add('non-InnoDB parent remains incompatible', ['engine' => 'MyISAM'], [], true);

$add('empty engine rows with confirmed EOF mean absent child', [],
    ['kind' => 'engine', 'occurrence' => 2, 'state_after' => '02000']);
$add('empty parent engine rows never mean a valid parent', [],
    ['kind' => 'engine', 'rows' => []], true);
foreach ([
    'duplicate' => [['ENGINE' => 'InnoDB'], ['ENGINE' => 'InnoDB']],
    'NULL engine' => [['ENGINE' => null]],
    'missing engine property' => [[]],
    'wrong engine property' => [['NOT_ENGINE' => 'InnoDB']],
    'scalar row' => [false],
    'nonlist result' => ['row' => ['ENGINE' => 'InnoDB']],
] as $name => $rows) {
    $add('child engine rejects ' . $name, ['children' => $both],
        ['kind' => 'engine', 'occurrence' => 2, 'rows' => $rows], true);
}

// Exercise every private metadata reader through public preflight. Selecting
// the child engine specifically distinguishes failed reads from true absence.
foreach ([['engine', 2], ['columns', 2], ['indexes', 1], ['foreign', 1]] as [$kind, $occurrence]) {
    foreach (['prepare_false', 'prepare_throw', 'execute_false', 'execute_throw', 'fetch_throw',
        'error_throw_before', 'error_throw_after'] as $failure) {
        $add($kind . ' rejects ' . $failure, ['children' => $both],
            ['kind' => $kind, 'occurrence' => $occurrence, $failure => true], true);
    }
    foreach (['before', 'after'] as $phase) {
        foreach (['HY000', null, '02000'] as $state) {
            $add($kind . ' rejects ' . $phase . ' SQLSTATE ' . ($state ?? 'NULL'), ['children' => $both],
                ['kind' => $kind, 'occurrence' => $occurrence, 'state_' . $phase => $state], true);
        }
    }
}

$strict = in_array('--require-qualified-rows', $argv, true);
$passed = 0;
$scalarReads = 0;
foreach ($cases as $name => $case) {
    $db = new WebOutboxReadAckPdo($case['fixture'], $case['fault']);
    $error = null;
    $unexpected = null;
    try {
        $guard = new WebInvoiceRelationOutboxMigrationGuard();
        if ($case['method'] === 'after') {
            $guard->assertAfter($db);
        } else {
            $guard->assertBefore($db, $case['migration'] ?? WebInvoiceRelationOutboxMigrationGuard::MIGRATION);
        }
    } catch (\RuntimeException|\InvalidArgumentException|\DomainException $exception) {
        $error = $exception;
    } catch (\Throwable $exception) {
        $unexpected = $exception;
    }
    $scalars = array_sum(array_map(static fn(WebOutboxReadAckStatement $statement): int
        => $statement->scalarFetches, $db->statements));
    $scalarReads += $scalars;
    $valid = $unexpected === null && ($error !== null) === $case['reject']
        && $db->rawQueries === [] && $db->mutations === []
        && (!$strict || $scalars === 0)
        && ($case['fault'] === [] || $db->faultReached)
        && (!$case['noReads'] || $db->prepared === []);
    if (!$case['reject']) {
        $valid = $valid && $db->prepared !== [];
        foreach ($db->statements as $statement) {
            $valid = $valid && $statement->executeCalls === 1 && $statement->fetches === 1;
        }
    }
    echo $valid ? '[PASS] ' : '[FAIL] ', $name,
        $unexpected === null ? '' : ': ' . $unexpected->getMessage(), PHP_EOL;
    $passed += (int) $valid;
}
echo 'WEB outbox qualified metadata reads: ', $passed, '/', count($cases), ' passed; scalar engine reads=',
    $scalarReads, '; no connection, DDL or ledger mutation', PHP_EOL;
exit($passed === count($cases) ? 0 : 1);
