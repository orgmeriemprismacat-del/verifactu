<?php
declare(strict_types=1);
// Execute with php -n so the native mysqli extension is absent.
// The only database-like objects are the spies below, without network access.
if (extension_loaded('mysqli')) {
    fwrite(STDERR, "UC020c simulator requires php -n (no mysqli extension)\n");
    exit(2);
}
class mysqli
{
    public array $queries = [];
    public array $writes = [];
    public string $base = '100.00';
    public array $rules;
    public array $tables = [
        ['preu', 'InnoDB'], ['descomptes', 'InnoDB'],
        ['inscripcions', 'InnoDB'], ['course_enrollment_temporal_snapshot', 'InnoDB'],
    ];
    public bool $snapshotSchemaAvailable = true;
    public array $primaryKey = [[1, 1]];
    public string $isolation = 'REPEATABLE-READ';
    public bool $ruleIndexAvailable = true;
    public array $storedEnrollment = [['8123','80.00','20','ABC','OCT']];
    public function __construct() {
        $this->rules = [
            ['33', '4', '20', 'ABC', 'OCT', '20', '80.00', '100', '300', '200'],
        ];
    }
    public function prepare(string $sql): mysqli_stmt|false
    {
        $this->queries[] = $sql;
        if (str_contains($sql, 'information_schema.TABLES')) {
            return new mysqli_stmt($this, $sql, $this->tables);
        }
        if (str_contains($sql, 'information_schema.STATISTICS')) {
            if (str_contains($sql, 'idx_desc_price_window')) {
                return new mysqli_stmt($this, $sql,
                    [[$this->ruleIndexAvailable ? 1 : 0]]);
            }
            return new mysqli_stmt($this, $sql, $this->primaryKey);
        }
        if (str_contains($sql, '@@session.transaction_isolation')) {
            return new mysqli_stmt($this, $sql, [[$this->isolation]]);
        }
        if (str_contains($sql, 'WHERE 1 = 0')) {
            return $this->snapshotSchemaAvailable ? new mysqli_stmt($this, $sql, []) : false;
        }
        if (str_contains($sql, 'SELECT IMPORT FROM preu')) {
            return new mysqli_stmt($this, $sql, [[$this->base]]);
        }
        if (str_contains($sql, 'FROM descomptes')) {
            return new mysqli_stmt($this, $sql, $this->rules);
        }
        if (str_contains($sql, 'SELECT IDPAG, A_PAGAR, TIPUS_DESC, CURS, MES')) {
            return new mysqli_stmt($this, $sql, $this->storedEnrollment);
        }
        if (str_contains($sql, 'INSERT INTO course_enrollment_temporal_snapshot')) {
            return new mysqli_stmt($this, $sql, []);
        }
        throw new RuntimeException('Unexpected SQL: ' . $sql);
    }
}
class mysqli_stmt
{
    public int $num_rows;
    public int $affected_rows = 0;
    private array $values = [];
    private array $bindings = [];
    private int $cursor = 0;
    public function __construct(private mysqli $db, private string $sql, private array $rows)
    {
        $this->num_rows = count($rows);
    }
    public function bind_param(string $types, mixed &...$params): bool
    {
        if (strlen($types) !== count($params)) {
            throw new RuntimeException('Binding count mismatch');
        }
        $this->values = [$types, ...$params];
        return true;
    }
    public function execute(): bool
    {
        if (str_contains($this->sql, 'INSERT INTO course_enrollment_temporal_snapshot')) {
            $this->db->writes[] = $this->values;
            $this->affected_rows = 1;
        }
        return true;
    }
    public function store_result(): bool { return true; }
    public function bind_result(mixed &...$vars): bool
    {
        foreach ($vars as $i=>&$var) $this->bindings[$i] =& $var;
        return true;
    }
    public function fetch(): bool
    {
        if ($this->cursor >= count($this->rows)) return false;
        $row=$this->rows[$this->cursor++];
        foreach ($row as $i=>$value) $this->bindings[$i]=$value;
        return true;
    }
    public function close(): bool { return true; }
}
require_once dirname(__DIR__) . '/inc/CourseTemporalPromotionEnrollment.php';
$count = 0;
$ok = static function (bool $condition, string $description) use (&$count): void {
    if (!$condition) throw new LogicException('FAIL ' . $description);
    $count++;
};
$reject = static function (callable $callback, string $error) use (&$count): void {
    try { $callback(); } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== $error) {
            throw new LogicException('Wrong error: ' . $exception->getMessage() . ', expected ' . $error);
        }
        $count++;
        return;
    }
    throw new LogicException('Expected ' . $error);
};
$db = new mysqli();
CourseTemporalPromotionEnrollment::assertAvailable($db);
$ok(count($db->queries) === 5, 'engine, schema, PK, isolation and range index contract');
$proof = CourseTemporalPromotionEnrollment::selectedProof($db,4,'ABC','30','OCT',20,'100.00','80.00');
$ok($proof['discount_id'] === 33, 'server-only rule identity');
$ok($proof['discount_amount'] === '20.00', 'server exact discount amount');
$ok($proof['valid_to_epoch'] === 300, 'inclusive upper time bound');
$locked = CourseTemporalPromotionEnrollment::selectedProof($db,4,'ABC','30','OCT',20,'100.00','80.00',true);
$ok(hash_equals($proof['rule_fingerprint'], $locked['rule_fingerprint']), 'first and locked fingerprints match');
$ok(str_contains($db->queries[array_key_last($db->queries)], 'FOR UPDATE'), 'locking rule SQL');
$ok(str_contains($db->queries[array_key_last($db->queries)], 'FORCE INDEX (idx_desc_price_window)'),
    'locking rule uses the verified price/window range index');
CourseTemporalPromotionEnrollment::insertSnapshot($db,$locked,91,8123,'100.00','80.00');
$ok(count($db->writes) === 1, 'single durable snapshot write');
$write = $db->writes[0];
$ok($write[0] === 'iiiiisssssiiiissss' && count($write) === 19, '18 bound INSERT fields');
$ok($write[1] === 91 && $write[2] === 8123 && $write[5] === 33, 'identity/IDPAG fields frozen');
$ok($write[8] === 'ABC' && $write[9] === '30' && $write[10] === 'OCT', 'original enrollment context frozen');
$ok($write[16] === '20.00' && $write[17] === '80.00', 'amount and net frozen');
$ok(array_any($db->queries, static fn($sql) =>
    str_contains($sql, 'FROM inscripcions WHERE ID = ? FOR UPDATE')),
    'persisted enrollment is locked and re-read before snapshot');
$originalEnrollment = $db->storedEnrollment;
foreach ([
    'IDPAG' => ['8124','80.00','20','ABC','OCT'],
    'A_PAGAR' => ['8123','81.00','20','ABC','OCT'],
    'TIPUS_DESC' => ['8123','80.00','21','ABC','OCT'],
    'CURS' => ['8123','80.00','20','XYZ','OCT'],
    'MES' => ['8123','80.00','20','ABC','NOV'],
] as $field => $storedRow) {
    $db->storedEnrollment = [$storedRow];
    $reject(fn()=>CourseTemporalPromotionEnrollment::insertSnapshot(
        $db,$locked,91,8123,'100.00','80.00'),
        'COURSE_TEMPORAL_ENROLLMENT_MISMATCH');
}
$db->storedEnrollment = [];
$reject(fn()=>CourseTemporalPromotionEnrollment::insertSnapshot(
    $db,$locked,91,8123,'100.00','80.00'),
    'COURSE_TEMPORAL_ENROLLMENT_NOT_UNIQUE');
$db->storedEnrollment = [$originalEnrollment[0],$originalEnrollment[0]];
$reject(fn()=>CourseTemporalPromotionEnrollment::insertSnapshot(
    $db,$locked,91,8123,'100.00','80.00'),
    'COURSE_TEMPORAL_ENROLLMENT_NOT_UNIQUE');
$db->storedEnrollment = $originalEnrollment;
$ok(count($db->writes) === 1,
    'no fiscal evidence written when persisted enrollment is invalid');
$originalRule = $db->rules[0];
$db->rules[0][0] = '34'; // Same TIPUS/net amount; different catalogue row.
$replacedRow = CourseTemporalPromotionEnrollment::selectedProof(
    $db,4,'ABC','30','OCT',20,'100.00','80.00',true
);
$ok(!hash_equals($proof['rule_fingerprint'], $replacedRow['rule_fingerprint']),
    'same-net different source ID cannot silently survive checkout revalidation');
$db->rules[0] = $originalRule;
$db->rules[0][5] = '0'; // Zero is NOT a separate fixed-amount mode.
$reject(fn()=>CourseTemporalPromotionEnrollment::selectedProof(
    $db,4,'ABC','30','OCT',20,'100.00','80.00',true
), 'COURSE_TEMPORAL_PERCENT_INVALID');
$db->rules[0][5] = '21'; // Percentage changes but net was not updated.
$reject(fn()=>CourseTemporalPromotionEnrollment::selectedProof(
    $db,4,'ABC','30','OCT',20,'100.00','80.00',true
), 'COURSE_TEMPORAL_PERCENT_MISMATCH');
$db->rules[0] = $originalRule;
$db->rules[0][7] = '101';
$changedWindow = CourseTemporalPromotionEnrollment::selectedProof(
    $db,4,'ABC','30','OCT',20,'100.00','80.00',true
);
$ok(!hash_equals($proof['rule_fingerprint'], $changedWindow['rule_fingerprint']),
    'same-net start-window edit invalidates earlier commercial evidence');
$db->rules[0] = $originalRule;
$reject(fn()=>CourseTemporalPromotionEnrollment::selectedProof($db,4,'ABC','30','OCT',19,'100.00','80.00'),'COURSE_TEMPORAL_PRECEDENCE_CHANGED');
$reject(fn()=>CourseTemporalPromotionEnrollment::selectedProof($db,4,'ABC','30','OCT',20,'100.00','79.99'),'COURSE_TEMPORAL_RECONFIRM');
$db->rules[]=['34','4','20','ABC','OCT','20','80.00','100','300','200'];
$reject(fn()=>CourseTemporalPromotionEnrollment::selectedProof($db,4,'ABC','30','OCT',20,'100.00','80.00'),'COURSE_TEMPORAL_RULE_AMBIGUOUS');
$db->rules=array_slice($db->rules,0,1);
$db->base='120.00';
$reject(fn()=>CourseTemporalPromotionEnrollment::selectedProof($db,4,'ABC','30','OCT',20,'100.00','80.00'),'COURSE_TEMPORAL_RECONFIRM');
$db->base='100.00';
$db->rules=[['35','4','21','ABC','OCT','10','90.00','100','300','200'],['33','4','20','ABC','OCT','20','80.00','100','300','200']];
$reject(fn()=>CourseTemporalPromotionEnrollment::selectedProof($db,4,'ABC','30','OCT',20,'100.00','80.00'),'COURSE_TEMPORAL_PRECEDENCE_CHANGED');
// Explicit unresolved TYPE 15 collision: while the business rule/preview
// is owned by #963, a lower-priority rule MUST fail closed rather than
// granting it silently with the same net price.
$db->rules=[['41','4','16','ABC','OCT','20','80.00','100','300','200'],
            ['42','4','15','ABC','OCT','20','80.00','100','300','200']];
$reject(fn()=>CourseTemporalPromotionEnrollment::selectedProof($db,4,'ABC','30','OCT',15,'100.00','80.00'),
    'COURSE_TEMPORAL_PRECEDENCE_CHANGED');
$db->rules=[['41','4','15','ABC','OCT','20','80.00','100','300','200'],
            ['42','4','15','ABC','OCT','20','80.00','100','300','200']];
$reject(fn()=>CourseTemporalPromotionEnrollment::selectedProof($db,4,'ABC','30','OCT',15,'100.00','80.00'),
    'COURSE_TEMPORAL_RULE_AMBIGUOUS');
$db->tables[0][1]='MyISAM';
$reject(fn()=>CourseTemporalPromotionEnrollment::assertAvailable($db),'COURSE_TEMPORAL_INNODB_REQUIRED');
$db->tables[0][1]='InnoDB';$db->snapshotSchemaAvailable=false;
$reject(fn()=>CourseTemporalPromotionEnrollment::assertAvailable($db),'COURSE_TEMPORAL_SCHEMA_NOT_READY');
$db->snapshotSchemaAvailable=true;$db->primaryKey=[[2,1]];
$reject(fn()=>CourseTemporalPromotionEnrollment::assertAvailable($db),'COURSE_TEMPORAL_PRIMARY_KEY_REQUIRED');
$db->primaryKey=[[1,0]];
$reject(fn()=>CourseTemporalPromotionEnrollment::assertAvailable($db),'COURSE_TEMPORAL_PRIMARY_KEY_REQUIRED');
$db->primaryKey=[[1,1]];$db->isolation='READ-COMMITTED';
$reject(fn()=>CourseTemporalPromotionEnrollment::assertAvailable($db),'COURSE_TEMPORAL_REPEATABLE_READ_REQUIRED');
$db->isolation='REPEATABLE-READ';$db->ruleIndexAvailable=false;
$reject(fn()=>CourseTemporalPromotionEnrollment::assertAvailable($db),'COURSE_TEMPORAL_RANGE_INDEX_REQUIRED');
$db->ruleIndexAvailable=true;
$reject(fn()=>CourseTemporalPromotionEnrollment::insertSnapshot($db,$locked,91,8123,'100.00','81.00'),'COURSE_TEMPORAL_SNAPSHOT_INVALID');
echo "UC-020c simulated mysqli boundaries: {$count} PASS (PHP native, no DB)\n";
