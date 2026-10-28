<?php

declare(strict_types=1);

/** In-memory PDO protocol model. It does not parse SQL or model MySQL locks/isolation. */
final class Uc053CanonicalV3Pdo extends PDO
{
    public const INVOICE = '11111111-1111-4111-8111-111111111111';
    public array $catalog = [];
    public array $queries = [];
    public array $runs = [];
    public array $items = [];
    public array $commands = [];
    public array $audit = [];
    public array $paymentAudit = [];
    public array $state = [];
    public array $history = [];
    public array $revision = [];
    public array $projection = [];
    public array $projectionItems = [];
    public array $enrollment;
    public array $invoice;
    public array $relations;
    public array $webLinks;
    public array $allocations = [];
    public array $funds = [];
    public int $begins = 0;
    public int $commits = 0;
    public int $rollbacks = 0;
    public bool $failTerminal = false;
    public ?Closure $onItemLock = null;
    public ?string $failQueryContaining = null;
    private bool $transaction = false;
    private bool $nextReadOnly = false;
    private bool $readOnly = false;
    private array $checkpoint = [];

    public function __construct(public string $side)
    {
        $tables = $side === 'sif' ? ['factura', 'fact_rels', 'factura_linia', 'factura_rectificacio',
            'payment_transaction', 'payment_allocation', 'enrollment_fund_movement', 'reconciliation_run',
            'reconciliation_item', 'legacy_reconciliation_command', 'sif_audit_event', 'payment_action_event',
            'sif_legacy_summary_revision', 'sif_legacy_summary_projection', 'sif_legacy_summary_projection_item',
            'sif_legacy_summary_projection_event'] : ['inscripcions', 'fact_rels', 'sif_legacy_summary_state', 'sif_legacy_summary_history'];
        $this->catalog = array_fill_keys($tables, 'InnoDB');
        $this->enrollment = ['ID' => 101, 'IDPAG' => 17, 'FACTURA_RELACIONADA' => 23,
            'A_PAGAR' => '100.00', 'PAGAMENT' => '0.00',
            'OBSERVACIONS' => '\nSIF F/26/1 PENDING ' . self::INVOICE . '\nPrivate note must never escape'];
        $this->invoice = ['UUID_FACTURA' => self::INVOICE, 'NUM_VISIBLE' => 'F/26/1', 'TIPUS_FACTURA' => 'F1',
            'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_COBRAMENT' => 'PENDING', 'ESTAT_AEAT' => 'PENDING',
            'SOURCE_CHANNEL' => 'WEB', 'TOTAL' => '100.00'];
        $this->relations = [['ID' => 1, 'UUID_FACTURA' => self::INVOICE, 'SOURCE_TYPE' => 'INSCRIPCIO',
            'SOURCE_ID' => 101, 'RELATION_TYPE' => 'ORIGIN', 'ID_FACTURA_LINIA' => 7,
            'IDPAG' => 17, 'DS_ORDER' => null, 'FACTURA_RELACIONADA' => 23,
            'LINE_UUID' => self::INVOICE, 'LINE_SOURCE_TYPE' => 'INSCRIPCIO', 'LINE_SOURCE_ID' => 101]];
        $this->webLinks = [['FACTURA_RELACIONADA' => 23, 'SIF_UUID_FACTURA' => self::INVOICE,
            'TIPUS_DOCUMENT' => 'INVOICE', 'SYNC_STATE' => 'VERIFIED']];
        $hash = hash('sha256', json_encode(['F/26/1', 'PENDING'], JSON_THROW_ON_ERROR));
        $payload = ['version' => 2, 'uuid_factura' => self::INVOICE, 'uuid_payment' => null,
            'num_visible' => 'F/26/1', 'estat_cobrament' => 'PENDING',
            'relations' => [['source_type' => 'INSCRIPCIO', 'source_id' => 101, 'factura_relacionada' => 23]],
            'revision' => 1, 'snapshot_hash' => $hash];
        $key = (new Prisma\Sif\Repository\LegacySummaryProjectionJournal())->key($payload);
        $this->state = [['UUID_FACTURA' => self::INVOICE, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 101,
            'VERSION_NO' => 1, 'NUM_VISIBLE' => 'F/26/1', 'ESTAT_COBRAMENT' => 'PENDING',
            'SNAPSHOT_HASH' => $hash, 'PROJECTION_KEY' => $key]];
        $this->history = $this->state;
        $this->revision = [['UUID_FACTURA' => self::INVOICE, 'VERSION_NO' => 1, 'SNAPSHOT_HASH' => $hash]];
        $this->projection = [['PROJECTION_KEY' => $key, 'UUID_FACTURA' => self::INVOICE, 'UUID_PAYMENT' => null,
            'STATUS' => 'VERIFIED', 'PAYLOAD_JSON' => json_encode($payload, JSON_THROW_ON_ERROR)]];
        $this->projectionItems = [['PROJECTION_KEY' => $key, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => 101,
            'RESULT' => 'UPDATED', 'LAST_ERROR_CODE' => null]];
    }

    public function getAttribute(int $attribute): mixed
    {
        return match ($attribute) { PDO::ATTR_DRIVER_NAME => 'mysql', PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, default => null };
    }

    public function prepare(string $query, array $options = []): PDOStatement|false { return new Uc053CanonicalV3Statement($this, $query); }
    public function inTransaction(): bool { return $this->transaction; }
    public function exec(string $statement): int|false
    {
        $this->queries[] = ['sql' => $statement, 'parameters' => [], 'transaction' => $this->transaction];
        if ($statement === 'SET TRANSACTION READ ONLY') $this->nextReadOnly = true;
        return 0;
    }

    public function beginTransaction(): bool
    {
        if ($this->transaction) throw new RuntimeException('Nested synthetic transaction');
        $this->checkpoint = [$this->runs, $this->items, $this->commands, $this->audit, $this->paymentAudit];
        $this->transaction = true;
        $this->readOnly = $this->nextReadOnly;
        $this->nextReadOnly = false;
        $this->begins++;
        return true;
    }

    public function commit(): bool
    {
        if (!$this->transaction) throw new RuntimeException('Missing synthetic transaction');
        $this->transaction = false;
        $this->readOnly = false;
        $this->commits++;
        return true;
    }

    public function rollBack(): bool
    {
        if (!$this->transaction) throw new RuntimeException('Missing synthetic transaction');
        [$this->runs, $this->items, $this->commands, $this->audit, $this->paymentAudit] = $this->checkpoint;
        $this->transaction = false;
        $this->readOnly = false;
        $this->rollbacks++;
        return true;
    }

    public function executeSql(string $sql, array $parameters): array
    {
        $sql = preg_replace('/\s+/', ' ', trim($sql));
        $this->queries[] = ['sql' => $sql, 'parameters' => $parameters, 'transaction' => $this->transaction];
        if ($this->failQueryContaining !== null && str_contains($sql, $this->failQueryContaining)) throw new RuntimeException('Synthetic source outage');
        if (str_contains($sql, 'GET_LOCK(')) return [['acquired' => 1]];
        if (str_contains($sql, 'RELEASE_LOCK(')) return [['released' => 1]];
        if (str_contains($sql, 'information_schema.TABLES')) {
            $names = $parameters ?: ['legacy_reconciliation_command'];
            $rows = [];
            foreach ($names as $name) if (isset($this->catalog[$name])) $rows[] = ['TABLE_NAME' => $name, 'ENGINE' => $this->catalog[$name]];
            usort($rows, static fn(array $a, array $b): int => $a['TABLE_NAME'] <=> $b['TABLE_NAME']);
            return $rows;
        }
        if (preg_match('/^(INSERT|UPDATE|DELETE) /', $sql)) {
            if ($this->readOnly) throw new RuntimeException('Mutation in synthetic read-only snapshot');
            if (preg_match('/^INSERT INTO (payment_action_event|sif_audit_event) \(([^)]+)\)/', $sql, $match)) {
                $columns = array_map('trim', explode(',', $match[2]));
                $row = array_combine($columns, $parameters);
                if ($match[1] === 'payment_action_event') {
                    if ($this->failTerminal && $row['ACTION'] === 'RESOLVE_RECONCILIATION'
                        && $row['IS_TERMINAL'] === 1 && $row['RESULT'] === 'SUCCEEDED') throw new RuntimeException('Synthetic terminal failure');
                    $this->paymentAudit[] = $row;
                } else $this->audit[] = $row;
                return [];
            }
            if (str_starts_with($sql, 'INSERT INTO reconciliation_run ')) {
                [$uuid, $hash, $key, $actor, $correlation] = $parameters;
                $this->runs[$uuid] = ['UUID_RUN' => $uuid, 'RECONCILIATION_TYPE' => 'SIF_LEGACY', 'SOURCE_SYSTEM' => 'WEB',
                    'INPUT_HASH' => $hash, 'IDEMPOTENCY_KEY' => $key, 'STATUS' => 'RUNNING', 'STARTED_BY' => $actor,
                    'CORRELATION_ID' => $correlation, 'SUMMARY_JSON' => null];
                return [];
            }
            if (str_starts_with($sql, 'INSERT INTO reconciliation_item ')) {
                $columns = ['UUID_ITEM', 'UUID_RUN', 'ITEM_TYPE', 'SOURCE_REFERENCE', 'UUID_FACTURA', 'UUID_PAYMENT',
                    'RESULT', 'DIFFERENCE_CODE', 'DIFFERENCE_JSON', 'RESOLUTION_STATUS', 'RESOLUTION_ACTION'];
                $row = array_combine($columns, $parameters) + ['RESOLVED_BY' => null, 'RESOLVED_AT' => null];
                $this->items[$row['UUID_ITEM']] = $row;
                return [];
            }
            if (str_starts_with($sql, 'UPDATE reconciliation_run ')) {
                $this->runs[$parameters[1]]['SUMMARY_JSON'] = $parameters[0];
                $this->runs[$parameters[1]]['STATUS'] = 'COMPLETED';
                return [];
            }
            if (str_starts_with($sql, 'INSERT INTO legacy_reconciliation_command ')) {
                $columns = ['COMMAND_KEY', 'UUID_ITEM', 'ACTION', 'INPUT_HASH', 'EXPECTED_HASH', 'ACTOR_ID',
                    'REQUEST_ID', 'CORRELATION_ID', 'REASON_CODE', 'RESULT_JSON'];
                $row = array_combine($columns, $parameters) + ['STATUS' => 'PENDING'];
                $this->commands[$row['COMMAND_KEY']] = $row;
                return [];
            }
            if (str_starts_with($sql, 'UPDATE reconciliation_item SET ')) {
                $row =& $this->items[$parameters[2]];
                $row['RESOLUTION_STATUS'] = 'RESOLVED'; $row['RESOLUTION_ACTION'] = $parameters[0];
                $row['RESOLVED_BY'] = $parameters[1]; $row['RESOLVED_AT'] = '2026-10-28 12:00:00.000000';
                return [];
            }
            if (str_starts_with($sql, 'UPDATE legacy_reconciliation_command SET ')) {
                $this->commands[$parameters[1]]['STATUS'] = 'COMPLETED';
                $this->commands[$parameters[1]]['RESULT_JSON'] = $parameters[0];
                return [];
            }
            throw new RuntimeException('Unexpected business mutation in canonical reconciliation test');
        }
        if (str_contains($sql, 'FROM reconciliation_run WHERE IDEMPOTENCY_KEY')) {
            return array_values(array_filter($this->runs, static fn(array $r): bool => $r['IDEMPOTENCY_KEY'] === $parameters[0]));
        }
        if (str_contains($sql, 'FROM reconciliation_item i JOIN reconciliation_run r')) {
            if (str_ends_with($sql, 'FOR UPDATE') && $this->onItemLock !== null) { $hook = $this->onItemLock; $this->onItemLock = null; $hook(); }
            $item = $this->items[$parameters[0]] ?? null;
            if ($item === null) return [];
            $run = $this->runs[$item['UUID_RUN']];
            if ($run['RECONCILIATION_TYPE'] !== 'SIF_LEGACY') return [];
            foreach (['RECONCILIATION_TYPE', 'SOURCE_SYSTEM', 'STATUS', 'INPUT_HASH', 'SUMMARY_JSON'] as $field) $item['RUN_' . $field] = $run[$field];
            return [$item];
        }
        if (str_contains($sql, 'FROM reconciliation_item WHERE UUID_RUN')) {
            return array_values(array_filter($this->items, static fn(array $r): bool => $r['UUID_RUN'] === $parameters[0]));
        }
        if (str_contains($sql, 'FROM legacy_reconciliation_command WHERE COMMAND_KEY')) {
            return isset($this->commands[$parameters[0]]) ? [$this->commands[$parameters[0]]] : [];
        }
        if (str_contains($sql, 'FROM sif_audit_event')) {
            return array_slice(array_values(array_filter($this->audit, static function(array $row) use ($parameters): bool {
                $changes = json_decode($row['CHANGESET_JSON'] ?? '{}', true);
                return $row['RESOURCE_TYPE'] === 'RECONCILIATION_ITEM' && $row['RESOURCE_ID'] === $parameters[0]
                    && $row['ACTION'] === 'RESOLVE_LEGACY_RECONCILIATION' && ($changes['command_key'] ?? null) === $parameters[1];
            })), 0, 2);
        }
        if (str_contains($sql, 'FROM sif_legacy_summary_history')) return $this->history;
        if (str_contains($sql, 'FROM sif_legacy_summary_state')) return $this->state;
        if (str_contains($sql, 'FROM sif_legacy_summary_revision')) return $this->revision;
        if (str_contains($sql, 'FROM sif_legacy_summary_projection_item')) return $this->projectionItems;
        if (str_contains($sql, 'FROM sif_legacy_summary_projection')) return $this->projection;
        if (str_contains($sql, 'FROM inscripcions')) {
            if ((int) $parameters[0] !== 101) return [];
            $row = $this->enrollment;
            if (str_contains($sql, 'NULL AS OBSERVACIONS')) $row['OBSERVACIONS'] = null;
            elseif (!str_contains($sql, 'OBSERVACIONS')) unset($row['OBSERVACIONS']);
            return [$row];
        }
        if ($this->side === 'web' && str_contains($sql, 'FROM fact_rels')) return $this->webLinks;
        if (str_contains($sql, 'FROM factura_rectificacio')) return [];
        if (str_contains($sql, 'FROM factura_linia')) return [['ID' => 7]];
        if (str_contains($sql, 'FROM factura WHERE')) return $this->invoice === [] ? [] : [$this->invoice];
        if (str_contains($sql, 'FROM enrollment_fund_movement')) return $this->funds;
        if (str_contains($sql, 'FROM fact_rels r JOIN factura f')) {
            if ($this->invoice === []) return [];
            return array_map(fn(array $r): array => ['UUID_FACTURA' => $r['UUID_FACTURA'], 'NUM_VISIBLE' => $this->invoice['NUM_VISIBLE'],
                'ESTAT_COBRAMENT' => $this->invoice['ESTAT_COBRAMENT'], 'IDPAG' => $r['IDPAG'],
                'FACTURA_RELACIONADA' => $r['FACTURA_RELACIONADA']], $this->relations);
        }
        if (str_contains($sql, 'FROM fact_rels r JOIN payment_allocation')) return [];
        if (str_contains($sql, 'FROM payment_transaction')) return [];
        if (str_contains($sql, 'FROM payment_allocation')) return $this->allocations;
        if (str_contains($sql, 'FROM fact_rels r LEFT JOIN factura_linia')) return $this->relations;
        if (str_contains($sql, 'FROM fact_rels WHERE')) return $this->relations;
        throw new RuntimeException('Unmodelled canonical query: ' . $sql);
    }
}

final class Uc053CanonicalV3Statement extends PDOStatement
{
    private array $rows = [];
    private int $position = 0;
    public function __construct(private Uc053CanonicalV3Pdo $db, private string $sql) {}
    public function execute(?array $params = null): bool { $this->rows = $this->db->executeSql($this->sql, $params ?? []); $this->position = 0; return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return $this->rows[$this->position++] ?? false; }
    public function fetchColumn(int $column = 0): mixed { $row = $this->fetch(); return $row === false ? false : (array_values($row)[$column] ?? false); }
    public function rowCount(): int { return 1; }
}
