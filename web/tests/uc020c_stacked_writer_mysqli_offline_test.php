<?php
declare(strict_types=1);

// Only fake mysqli; invoke the real WEB writers and proof implementations.
// Run as: php -n web/tests/uc020c_stacked_writer_mysqli_offline_test.php
if (extension_loaded('mysqli')) {
    fwrite(STDERR, "Run with php -n (no native mysqli)\n");
    exit(2);
}
class mysqli
{
    public array $queries = [];
    public array $writes = [];
    public bool $stackTableExists = true;
    public bool $failSecondInsert = false;
    public bool $stackPrimaryKeyPresent = true;
    public array $storedEnrollment = [['8123','72.00','20','ABC','OCT']];
    public array $originalInsert = [];
    public function prepare(string $sql): mysqli_stmt|false
    {
        $this->queries[] = $sql;
        if (str_contains($sql, 'information_schema.TABLES')) {
            if (str_contains($sql, "TABLE_NAME = 'course_enrollment_stacked_coupon_snapshot'")) {
                return new mysqli_stmt($this,$sql,$this->stackTableExists ? [['InnoDB']] : []);
            }
            return new mysqli_stmt($this,$sql,[
                ['preu','InnoDB'],['descomptes','InnoDB'],
                ['inscripcions','InnoDB'],['course_enrollment_temporal_snapshot','InnoDB'],
            ]);
        }
        if (str_contains($sql, 'information_schema.STATISTICS')) {
            if (str_contains($sql, 'idx_desc_price_window')) {
                return new mysqli_stmt($this,$sql,[[1]]);
            }
            if (str_contains($sql, "TABLE_NAME = 'course_enrollment_stacked_coupon_snapshot'")) {
                return new mysqli_stmt($this,$sql,[$this->stackPrimaryKeyPresent ? [1,1] : [0,0]]);
            }
            return new mysqli_stmt($this,$sql,[[1,1]]);
        }
        if (str_contains($sql, '@@session.transaction_isolation')) {
            return new mysqli_stmt($this,$sql,[['REPEATABLE-READ']]);
        }
        if (str_contains($sql, 'WHERE 1 = 0') || str_contains($sql, 'WHERE 1=0')) {
            return new mysqli_stmt($this,$sql,[]);
        }
        if (str_contains($sql, 'SELECT IDPAG, A_PAGAR, TIPUS_DESC, CURS, MES')) {
            return new mysqli_stmt($this,$sql,$this->storedEnrollment);
        }
        if (str_contains($sql, 'SELECT RULE_FINGERPRINT, NET_AMOUNT, BASE_AMOUNT')) {
            if ($this->originalInsert === []) return new mysqli_stmt($this,$sql,[]);
            $v = $this->originalInsert;
            return new mysqli_stmt($this,$sql,[[$v[18],$v[17],$v[15]]]);
        }
        if (str_contains($sql, 'INSERT INTO course_enrollment_temporal_snapshot')
            || str_contains($sql, 'INSERT INTO course_enrollment_stacked_coupon_snapshot')) {
            return new mysqli_stmt($this,$sql,[]);
        }
        throw new RuntimeException('Unrecognized synthetic SQL: '.$sql);
    }
}
class mysqli_stmt
{
    public int $num_rows;
    public int $affected_rows = 0;
    private array $values = [];
    private array $bindings = [];
    private int $cursor = 0;
    public function __construct(private mysqli $db,private string $sql,private array $rows) {
        $this->num_rows=count($rows);
    }
    public function bind_param(string $types, mixed &...$params): bool {
        if (strlen($types)!==count($params)) throw new LogicException('Wrong bind types');
        $this->values = [$types, ...$params];
        return true;
    }
    public function execute(): bool {
        if (str_contains($this->sql, 'INSERT INTO course_enrollment_temporal_snapshot')) {
            $this->db->originalInsert=$this->values;
            $this->db->writes[]=['temporal',$this->values];
            $this->affected_rows=1;
        }
        if (str_contains($this->sql, 'INSERT INTO course_enrollment_stacked_coupon_snapshot')) {
            $this->db->writes[]=['stacked',$this->values];
            $this->affected_rows = $this->db->failSecondInsert ? 0 : 1;
        }
        return true;
    }
    public function store_result(): bool { return true; }
    public function bind_result(mixed &...$variables): bool {
        foreach ($variables as $i=>&$variable) $this->bindings[$i] =& $variable;
        return true;
    }
    public function fetch(): bool {
        if (!isset($this->rows[$this->cursor])) return false;
        foreach ($this->rows[$this->cursor++] as $i=>$v) $this->bindings[$i]=$v;
        return true;
    }
    public function close(): bool { return true; }
}
require_once dirname(__DIR__) . '/app/inc/CourseTemporalStackedSnapshotEnrollment.php';
require_once dirname(__DIR__) . '/app/inc/CoursePromotionSequentialQuote.php';
$count=0;
$assert=static function (bool $valid,string $label)use(&$count):void{
    if(!$valid)throw new LogicException('Stacked writer: '.$label);
    ++$count;
};
$reject=static function (callable $fn,string $expected)use(&$count):void{
    try{$fn();}catch(RuntimeException $e){
        if($e->getMessage()!==$expected)throw new LogicException('Unexpected error '.$e->getMessage());
        ++$count;return;
    }
    throw new LogicException('Expected rejection: '.$expected);
};
$rule=[
    'ID'=>'33','ID_PREU'=>'4','TIPUS'=>'20','CURS'=>'ABC','MES'=>'OCT',
    'PERCENTATGE'=>'20','PREU'=>'80.00',
    'START_EPOCH'=>'100','END_EPOCH'=>'300',
];
$original=CourseTemporalPromotionProof::fromSelectedRow(
    $rule,4,'ABC','30','OCT','100.00',200
);
$coupon=[
    'ID'=>'42','CODI_DESCOMPTE'=>'AUTUMN10','ACUM'=>'1',
    'TIPUS_CALC'=>'0','PERCENTATGE'=>'10','PREU'=>'0.00',
    'PREU_FIX'=>'0.00','USED'=>'0','VALID_NOW'=>'1',
];
$quote=CoursePromotionSequentialQuote::calculate(10000,8000,$coupon);
$stack=CourseTemporalStackedEvidence::freeze(
    $original,$quote,str_repeat('a',64),91,8123
);
$db=new mysqli();
CourseTemporalStackedSnapshotEnrollment::assertAvailable($db);
$assert(count($db->writes)===0,'preflight never writes anything');
CourseTemporalStackedSnapshotEnrollment::insertPair($db,$original,$stack,91,8123);
$assert(count($db->writes)===2,'both immutable evidence rows inserted');
$assert($db->writes[0][0]==='temporal'
    && $db->writes[1][0]==='stacked','temporal before composite');
$assert($db->writes[0][1][17]==='80.00'
    && $db->writes[1][1][17]==='72.00',
    'first temporal net 80 and final stacked net 72');
$assert($db->writes[1][1][0]==='iisssisiiissssssss'
    && count($db->writes[1][1])===19,'18 stacked columns bound exactly');
$assert(!array_any($db->queries, static fn($sql)=>
    str_contains($sql, 'COMMIT') || str_contains($sql, 'UPDATE promocions')),
    'writer neither commits nor duplicates code claim');
$assert(array_any($db->queries, static fn($sql)=>
    str_contains($sql, 'FROM inscripcions WHERE ID = ? FOR UPDATE')),
    'locked persisted enrollment validated before evidence');

$bad = $stack;
$bad['COUPON_DISCOUNT_AMOUNT']='9.00';
$other=new mysqli();
$reject(static fn()=>CourseTemporalStackedSnapshotEnrollment::insertPair(
    $other,$original,$bad,91,8123
),'COURSE_STACKED_COMPONENTS_INVALID');
$assert(count($other->writes)===0,'bad coupon amount cannot write either snapshot');

$other=new mysqli();
$other->storedEnrollment=[['8123','80.00','20','ABC','OCT']];
$reject(static fn()=>CourseTemporalStackedSnapshotEnrollment::insertPair(
    $other,$original,$stack,91,8123
),'COURSE_TEMPORAL_ENROLLMENT_MISMATCH');
$assert(count($other->writes)===0,'mismatched final A_PAGAR does not freeze quote');

$other=new mysqli();
$other->stackTableExists=false;
$reject(static fn()=>CourseTemporalStackedSnapshotEnrollment::assertAvailable($other),
    'COURSE_STACKED_SCHEMA_NOT_READY');
$assert(count($other->writes)===0,'missing DDL rejected before writes');
$other->stackTableExists=true;
$other->stackPrimaryKeyPresent=false;
$reject(static fn()=>CourseTemporalStackedSnapshotEnrollment::assertAvailable($other),
    'COURSE_STACKED_PRIMARY_KEY_REQUIRED');

$other=new mysqli();
$other->failSecondInsert=true;
$reject(static fn()=>CourseTemporalStackedSnapshotEnrollment::insertPair(
    $other,$original,$stack,91,8123
),'COURSE_STACKED_INSERT_FAILED');
$assert(count($other->writes)===2,
    'failure after original insert MUST propagate to outer transaction rollback');
echo "UC-020c stacked WEB pair writer with fake mysqli: {$count} PASS (no database)\n";
