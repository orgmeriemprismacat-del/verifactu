<?php

declare(strict_types=1);

/** SQL protocol model for real UC047 composition; no SQL engine, locks or host isolation are simulated. */
final class Uc053SummaryCompositionPdo extends PDO
{
    public array $events = [];
    public int $legacyWrites = 0;
    public ?string $failWriteContaining = null;
    private array $checkpoint = [];

    public function __construct(public Uc053CanonicalV3Pdo $storage) {}
    public function getAttribute(int $attribute): mixed { return $this->storage->getAttribute($attribute); }
    public function inTransaction(): bool { return $this->storage->inTransaction(); }
    public function exec(string $statement): int|false { return $this->storage->exec($statement); }
    public function prepare(string $query, array $options = []): PDOStatement|false { return new Uc053SummaryCompositionStatement($this, $query); }
    public function beginTransaction(): bool
    {
        $this->checkpoint = [$this->storage->revision, $this->storage->projection, $this->storage->projectionItems,
            $this->storage->state, $this->storage->history, $this->storage->enrollment, $this->events, $this->legacyWrites];
        return $this->storage->beginTransaction();
    }
    public function commit(): bool { return $this->storage->commit(); }
    public function rollBack(): bool
    {
        [$this->storage->revision, $this->storage->projection, $this->storage->projectionItems,
            $this->storage->state, $this->storage->history, $this->storage->enrollment, $this->events, $this->legacyWrites] = $this->checkpoint;
        return $this->storage->rollBack();
    }

    public function executeSql(string $sql, array $p): array
    {
        $sql = preg_replace('/\s+/', ' ', trim($sql));
        $db = $this->storage;
        if ($this->failWriteContaining !== null && str_contains($sql, $this->failWriteContaining)) {
            throw new RuntimeException('Synthetic UC047 write failure');
        }
        if (str_starts_with($sql, 'SELECT ENGINE FROM information_schema.TABLES') && isset($p[0])) {
            return isset($db->catalog[$p[0]]) ? [['ENGINE' => $db->catalog[$p[0]]]] : [];
        }
        if (str_starts_with($sql, 'INSERT INTO sif_legacy_summary_revision')) {
            if ($db->revision === []) $db->revision[] = ['UUID_FACTURA' => $p[0], 'VERSION_NO' => 0, 'SNAPSHOT_HASH' => $p[1]];
            return $this->written($sql, $p);
        }
        if (str_starts_with($sql, 'UPDATE sif_legacy_summary_revision SET')) {
            foreach ($db->revision as &$row) if ($row['UUID_FACTURA'] === $p[2]) {
                $row['VERSION_NO'] = $p[0]; $row['SNAPSHOT_HASH'] = $p[1];
            }
            return $this->written($sql, $p);
        }
        if (str_starts_with($sql, 'INSERT INTO sif_legacy_summary_projection ')) {
            if (array_filter($db->projection, static fn(array $r): bool => $r['PROJECTION_KEY'] === $p[0]) === []) {
                $db->projection[] = ['PROJECTION_KEY' => $p[0], 'UUID_FACTURA' => $p[1], 'UUID_PAYMENT' => $p[2],
                    'PAYLOAD_JSON' => $p[3], 'STATUS' => 'PENDING', 'ATTEMPTS' => 0, 'LAST_ERROR_CODE' => null];
            }
            return $this->written($sql, $p);
        }
        if (str_starts_with($sql, 'INSERT INTO sif_legacy_summary_projection_item ')) {
            if ($this->items($p) === []) $db->projectionItems[] = ['PROJECTION_KEY' => $p[0], 'SOURCE_TYPE' => $p[1],
                'SOURCE_ID' => $p[2], 'RESULT' => 'PENDING', 'LAST_ERROR_CODE' => null];
            return $this->written($sql, $p);
        }
        if (str_starts_with($sql, 'SELECT RESULT, LAST_ERROR_CODE FROM sif_legacy_summary_projection_item')) return $this->items($p);
        if (str_starts_with($sql, 'UPDATE sif_legacy_summary_projection_item SET')) {
            foreach ($db->projectionItems as &$row) if ($row['PROJECTION_KEY'] === $p[2]
                && $row['SOURCE_TYPE'] === $p[3] && $row['SOURCE_ID'] === $p[4]) {
                $row['RESULT'] = $p[0]; $row['LAST_ERROR_CODE'] = $p[1];
            }
            return $this->written($sql, $p);
        }
        if (str_starts_with($sql, "UPDATE sif_legacy_summary_projection SET STATUS = 'PENDING'")) {
            foreach ($db->projection as &$row) if ($row['PROJECTION_KEY'] === $p[0]) {
                $row['STATUS'] = 'PENDING'; $row['ATTEMPTS']++;
            }
            return $this->written($sql, $p);
        }
        if (str_starts_with($sql, 'UPDATE sif_legacy_summary_projection SET STATUS = ?')) {
            foreach ($db->projection as &$row) if ($row['PROJECTION_KEY'] === $p[2]) {
                $row['STATUS'] = $p[0]; $row['LAST_ERROR_CODE'] = $p[1];
            }
            return $this->written($sql, $p);
        }
        if (str_starts_with($sql, 'SELECT * FROM sif_legacy_summary_projection WHERE')
            || str_starts_with($sql, 'SELECT STATUS, LAST_ERROR_CODE FROM sif_legacy_summary_projection WHERE')) {
            return array_values(array_filter($db->projection, static fn(array $r): bool => $r['PROJECTION_KEY'] === $p[0]));
        }
        if (str_starts_with($sql, 'INSERT INTO sif_legacy_summary_projection_event ')) {
            $this->events[] = ['projection_key' => $p[0], 'action' => $p[1], 'actor' => $p[2], 'reason' => $p[3], 'outcomes_json' => $p[4]];
            return $this->written($sql, $p);
        }
        if (str_starts_with($sql, 'UPDATE inscripcions SET FACTURA_RELACIONADA = CASE')) {
            if ($p[3] !== 101) throw new RuntimeException('Unexpected enrollment mutation');
            if (in_array($db->enrollment['FACTURA_RELACIONADA'], [null, 0, '0'], true)) $db->enrollment['FACTURA_RELACIONADA'] = $p[0];
            if (!str_contains($db->enrollment['OBSERVACIONS'], $p[1])) $db->enrollment['OBSERVACIONS'] .= $p[2];
            $this->legacyWrites++;
            return $this->written($sql, $p);
        }
        if (str_starts_with($sql, 'INSERT INTO sif_legacy_summary_history ')
            || str_starts_with($sql, 'INSERT INTO sif_legacy_summary_state ')) {
            $field = str_contains($sql, 'INSERT INTO sif_legacy_summary_history ') ? 'history' : 'state';
            $db->{$field}[] = array_combine(['UUID_FACTURA', 'SOURCE_TYPE', 'SOURCE_ID', 'VERSION_NO', 'NUM_VISIBLE',
                'ESTAT_COBRAMENT', 'SNAPSHOT_HASH', 'PROJECTION_KEY'], $p);
            return $this->written($sql, $p);
        }
        if (str_contains($sql, 'FROM sif_legacy_summary_state WHERE UUID_FACTURA = ?')
            || str_contains($sql, 'FROM sif_legacy_summary_history WHERE UUID_FACTURA = ?')) {
            $rows = str_contains($sql, 'FROM sif_legacy_summary_state ') ? $db->state : $db->history;
            $rows = array_values(array_filter($rows, static fn(array $r): bool => $r['UUID_FACTURA'] === $p[0]
                && $r['SOURCE_TYPE'] === $p[1] && $r['SOURCE_ID'] === $p[2]
                && (!isset($p[3]) || $r['VERSION_NO'] === $p[3])));
            return array_map(static fn(array $r): array => ['VERSION_NO' => $r['VERSION_NO']] + $r, $rows);
        }
        if (str_contains($sql, 'FROM sif_legacy_summary_state') && str_contains($sql, "SOURCE_TYPE='INSCRIPCIO'")) {
            return array_values(array_filter($db->state, static fn(array $r): bool => $r['SOURCE_ID'] === $p[0]));
        }
        if (str_contains($sql, 'FROM sif_legacy_summary_history h')) {
            return array_values(array_filter($db->history, static fn(array $r): bool => $r['SOURCE_ID'] === $p[0]));
        }
        if (str_contains($sql, 'FROM sif_legacy_summary_projection_item pi')) {
            $id = end($p);
            return array_values(array_filter($db->projectionItems, static fn(array $r): bool => $r['SOURCE_ID'] === $id));
        }
        if (str_contains($sql, 'FROM fact_rels r JOIN factura f')) {
            $sources = array_filter($db->relations, static fn(array $r): bool => $r['SOURCE_TYPE'] === 'INSCRIPCIO' && $r['SOURCE_ID'] === $p[0]);
            return array_values(array_map(static fn(array $r): array => ['UUID_FACTURA' => $r['UUID_FACTURA'],
                'NUM_VISIBLE' => $db->invoice['NUM_VISIBLE'], 'ESTAT_COBRAMENT' => $db->invoice['ESTAT_COBRAMENT'],
                'IDPAG' => $r['IDPAG'], 'FACTURA_RELACIONADA' => $r['FACTURA_RELACIONADA']], $sources));
        }
        if ($db->side === 'sif' && str_contains($sql, "FROM fact_rels WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=?")) {
            return array_values(array_filter($db->relations, static fn(array $r): bool => $r['SOURCE_TYPE'] === 'INSCRIPCIO' && $r['SOURCE_ID'] === $p[0]));
        }
        return $db->executeSql($sql, $p);
    }

    private function items(array $p): array
    {
        return array_values(array_filter($this->storage->projectionItems, static fn(array $r): bool =>
            $r['PROJECTION_KEY'] === $p[0] && $r['SOURCE_TYPE'] === $p[1] && $r['SOURCE_ID'] === $p[2]));
    }

    private function written(string $sql, array $p): array
    {
        if (!$this->inTransaction()) throw new RuntimeException('UC047 write without owned transaction');
        $this->storage->queries[] = ['sql' => $sql, 'parameters' => $p, 'transaction' => true];
        return [];
    }
}

final class Uc053SummaryCompositionStatement extends PDOStatement
{
    private array $rows = [];
    private int $position = 0;
    public function __construct(private Uc053SummaryCompositionPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool { $this->rows = $this->db->executeSql($this->sql, $params ?? []); $this->position = 0; return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return $this->rows[$this->position++] ?? false; }
    public function fetchColumn(int $column = 0): mixed { $row = $this->fetch(); return $row === false ? false : (array_values($row)[$column] ?? false); }
    public function rowCount(): int { return 1; }
}
