<?php
declare(strict_types=1);
namespace Prisma\Sif\Tests\Support;

/** Offline persistence model, NOT a SQL engine or MySQL concurrency proof. */
final class Uc081MemoryPdo extends \PDO
{
    public array $incidents = [];
    public array $actions = [];
    public ?string $failNext = null;
    public ?int $failIncidentId = null;
    private int $lastId = 0;
    private ?array $transaction = null;
    private array $savepoints = [];
    public function __construct() {}
    private function snapshot(): array { return [$this->incidents, $this->actions, $this->lastId]; }
    private function restore(array $state): void { [$this->incidents, $this->actions, $this->lastId] = $state; }
    public function beginTransaction(): bool
    {
        if ($this->transaction !== null) throw new \RuntimeException('Nested transaction');
        $this->transaction = $this->snapshot(); return true;
    }
    public function inTransaction(): bool { return $this->transaction !== null; }
    public function commit(): bool { $this->transaction = null; $this->savepoints = []; return true; }
    public function rollBack(): bool
    {
        if ($this->transaction === null) throw new \RuntimeException('No transaction');
        $this->restore($this->transaction); $this->transaction = null; $this->savepoints = []; return true;
    }
    public function exec(string $statement): int|false
    {
        if (preg_match('/^SAVEPOINT (\w+)$/', $statement, $m)) { $this->savepoints[$m[1]] = $this->snapshot(); return 0; }
        if (preg_match('/^ROLLBACK TO SAVEPOINT (\w+)$/', $statement, $m)) { $this->restore($this->savepoints[$m[1]]); return 0; }
        if (preg_match('/^RELEASE SAVEPOINT (\w+)$/', $statement, $m)) { unset($this->savepoints[$m[1]]); return 0; }
        throw new \RuntimeException('Unsupported model exec: ' . $statement);
    }
    public function lastInsertId(?string $name = null): string|false { return (string) $this->lastId; }
    public function prepare(string $query, array $options = []): \PDOStatement|false { return new Uc081MemoryStatement($this, $query); }
    public function executeModel(string $query, array $params): array
    {
        $sql = preg_replace('/\s+/', ' ', trim($query));
        if ($this->failNext !== null && str_contains($sql, $this->failNext)
            && ($this->failIncidentId === null || ($params[6] ?? null) === $this->failIncidentId)) {
            $this->failNext = null; throw new \RuntimeException('Injected persistence failure');
        }
        if (str_starts_with($sql, 'INSERT INTO errors_verifactu')) {
            $columns = ['UUID_INCIDENT','UUID_FACTURA','UUID_PAYMENT','RESOURCE_TYPE','RESOURCE_ID','SOURCE_TYPE','SOURCE_ID','TIPUS_INCIDENCIA','SEVERITY','CORRELATION_ID','IDEMPOTENCY_KEY','IDEMPOTENCY_PAYLOAD_HASH','REASON_CODE','DETAILS'];
            $id = count($this->incidents) + 1;
            $this->incidents[$id] = array_merge(array_combine($columns, $params), ['ID'=>$id,'ESTAT'=>'OPEN','ASSIGNED_TO'=>null,'RESOLVED_AT'=>null,'RESOLUTION_NOTES'=>null,'CLOSURE_CRITERIA'=>null]);
            $this->lastId = $id; return [[], 1];
        }
        if (str_starts_with($sql, 'INSERT INTO sif_incident_action')) {
            $columns = ['UUID_ACTION','IDEMPOTENCY_KEY','PAYLOAD_HASH','INCIDENT_ID','ACTION_TYPE','PREVIOUS_STATUS','NEW_STATUS','SEVERITY','ASSIGNEE_ID','ACTOR_ID','ACTOR_ROLE','REASON_CODE','DETAILS','EVIDENCE_JSON','CORRELATION_ID'];
            foreach ($this->actions as $a) if ($a['IDEMPOTENCY_KEY'] === $params[1]) throw new \RuntimeException('Duplicate action in model');
            $id = count($this->actions) + 1;
            $this->actions[$id] = array_merge(array_combine($columns, $params), ['ID'=>$id,'CREATED_AT'=>'2026-10-16 12:00:00']);
            $this->lastId = $id; return [[], 1];
        }
        if (str_starts_with($sql, 'UPDATE errors_verifactu SET UUID_FACTURA = ?')) {
            $this->incidents[$params[1]]['UUID_FACTURA'] = $params[0]; return [[], 1];
        }
        if (str_starts_with($sql, "UPDATE errors_verifactu SET ESTAT = 'RESOLVED'")) {
            // Baseline SQL is supported too: the negative control must fail
            // for a missing journal, not for an unsupported model query.
            $affected=0;
            $beforeStatement=$this->incidents;
            foreach ($this->incidents as &$row) {
                if ($row['UUID_FACTURA']===$params[0] && in_array($row['ESTAT'],['OPEN','IN_PROGRESS'],true)
                    && $this->matchesAeatTypeFilter($sql, (string) $row['TIPUS_INCIDENCIA']) && str_starts_with($row['DETAILS'],rtrim($params[1],'%'))) {
                    if ($this->failNext !== null && str_contains($sql,$this->failNext) && $row['ID']===$this->failIncidentId) {
                        $this->failNext=null; unset($row); $this->incidents=$beforeStatement;
                        throw new \RuntimeException('Injected persistence failure');
                    }
                    $row['ESTAT']='RESOLVED'; $row['RESOLVED_AT']??='2026-10-16 12:00:00.000000';
                    $row['RESOLUTION_NOTES']??='AEAT queue reconciled without resend'; ++$affected;
                }
            }
            unset($row);
            return [[], $affected];
        }
        if (str_starts_with($sql, 'UPDATE errors_verifactu SET ESTAT = ?')) {
            $id = $params[6];
            foreach (['ESTAT','SEVERITY','ASSIGNED_TO','RESOLVED_AT','RESOLUTION_NOTES','CLOSURE_CRITERIA'] as $i=>$column) $this->incidents[$id][$column] = $params[$i];
            // updateLifecycle has 7 values: ID is the last one.
            return [[], 1];
        }
        if (str_starts_with($sql, 'SELECT') && str_contains($sql, 'FROM errors_verifactu')) {
            $rows = array_values($this->incidents);
            if (str_contains($sql, 'IDEMPOTENCY_KEY = ?')) $rows = array_values(array_filter($rows, fn($r)=>$r['IDEMPOTENCY_KEY']===$params[0]));
            elseif (str_contains($sql, 'WHERE ID = ?')) $rows = array_values(array_filter($rows, fn($r)=>$r['ID']===$params[0]));
            elseif (str_contains($sql, 'WHERE UUID_FACTURA = ?')) $rows = array_values(array_filter($rows, fn($r)=>$r['UUID_FACTURA']===$params[0] && in_array($r['ESTAT'], ['OPEN','IN_PROGRESS'],true) && $this->matchesAeatTypeFilter($sql, (string) $r['TIPUS_INCIDENCIA']) && str_starts_with($r['DETAILS'],rtrim($params[1],'%'))));
            else throw new \RuntimeException('Unsupported model query: '.$sql);
            if (str_starts_with($sql, 'SELECT CLOSURE_CRITERIA')) $rows = array_map(fn($r)=>['CLOSURE_CRITERIA'=>$r['CLOSURE_CRITERIA']],$rows);
            return [$rows, count($rows)];
        }
        if (str_starts_with($sql, 'SELECT') && str_contains($sql, 'FROM sif_incident_action')) {
            $rows = array_values($this->actions);
            if (str_contains($sql, 'IDEMPOTENCY_KEY = ?')) $rows = array_values(array_filter($rows, fn($r)=>$r['IDEMPOTENCY_KEY']===$params[0]));
            elseif (str_contains($sql, 'INCIDENT_ID = ?')) $rows = array_values(array_filter($rows, fn($r)=>$r['INCIDENT_ID']===$params[0]));
            else throw new \RuntimeException('Unsupported model query: '.$sql);
            if (str_contains($sql, "ACTION_TYPE <> 'ADD_EVIDENCE'")) $rows = array_values(array_filter($rows,fn($r)=>$r['ACTION_TYPE']!=='ADD_EVIDENCE'));
            if (str_contains($sql,'ORDER BY ID DESC')) { $rows=array_reverse($rows); $rows=array_slice($rows,0,1); }
            if (str_starts_with($sql,'SELECT ID, NEW_STATUS ')) {
                $rows = array_map(fn($r)=>['ID'=>$r['ID'], 'NEW_STATUS'=>$r['NEW_STATUS']], $rows);
            } elseif (str_starts_with($sql,'SELECT ID ')) {
                $rows = array_map(fn($r)=>['ID'=>$r['ID']], $rows);
            }
            return [$rows,count($rows)];
        }
        throw new \RuntimeException('Unsupported model SQL: '.$sql);
    }

    /**
     * Model the actual SQL, including LIKE's single-character wildcard.
     * The old query must select AEATX_* to make the regression FAIL against
     * the old repository; the corrected literal-prefix SQL must exclude it.
     * This remains a PDO fake, not a proof of MySQL execution or collation.
     */
    private function matchesAeatTypeFilter(string $sql, string $type): bool
    {
        if (str_contains($sql, "LEFT(TIPUS_INCIDENCIA, 5) = 'AEAT_'")) {
            return str_starts_with($type, 'AEAT_');
        }
        if (str_contains($sql, "TIPUS_INCIDENCIA LIKE 'AEAT_%'")) {
            return preg_match('/^AEAT./', $type) === 1;
        }
        throw new \RuntimeException('Unsupported model AEAT type predicate');
    }
}
final class Uc081MemoryStatement extends \PDOStatement
{
    private array $rows = [];
    private int $affected = 0;
    public function __construct(private Uc081MemoryPdo $db, private string $query) {}
    public function execute(?array $params = null): bool { [$this->rows,$this->affected]=$this->db->executeModel($this->query,$params??[]); return true; }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return array_shift($this->rows) ?? false; }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array { $rows=$this->rows; $this->rows=[]; return $rows; }
    public function fetchColumn(int $column = 0): mixed { $row=$this->fetch(); return $row===false ? false : array_values($row)[$column]; }
    public function rowCount(): int { return $this->affected; }
}
