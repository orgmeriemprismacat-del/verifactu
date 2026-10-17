<?php
declare(strict_types=1);

// Native PDO spy for the production SELECT-only composed reader.
// No database, payment, SMTP, fiscal invoice or network connection.
require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/src/Repository/TemporalCourseStackedSnapshotReader.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\TemporalCourseStackedSnapshotReader;

final class Uc020cStackSpyDb extends PDO
{
    public array $sql = [];
    public array $params = [];
    public bool $failPrepare = false;
    public bool $failExecute = false;
    public function __construct(public array $rows) {}
    public function prepare(string $query, array $options=[]): PDOStatement|false
    {
        $this->sql[]=$query;
        return $this->failPrepare ? false : new Uc020cStackSpyStmt($this);
    }
}
final class Uc020cStackSpyStmt extends PDOStatement
{
    public function __construct(private Uc020cStackSpyDb $db) {}
    public function execute(?array $params=null): bool {
        $this->db->params[]=$params;
        return !$this->db->failExecute;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,
        int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0): mixed {
        return $this->db->rows === [] ? false : array_shift($this->db->rows);
    }
}
$checks=0;
$check=static function(bool $ok,string $label)use(&$checks):void {
    if(!$ok) throw new LogicException('stacked reader: '.$label);
    ++$checks;
};
$reject=static function(callable $op,string $label)use(&$checks):void {
    try{$op();}catch(SifException $e){
        if($e->getCode()!==409) throw new LogicException('wrong conflict: '.$label);
        ++$checks;return;
    }
    throw new LogicException('not blocked: '.$label);
};
$reader=new TemporalCourseStackedSnapshotReader();
$row=['ID_INSC'=>91,'IDPAG'=>'8123',
    'TEMPORAL_RULE_FINGERPRINT'=>str_repeat('a',64),
    'COMPOSITE_FINGERPRINT'=>str_repeat('b',64)];
$db=new Uc020cStackSpyDb([$row]);
$actual=$reader->load($db,91);
$check($actual===$row,'single exact snapshot row returned');
$check(count($db->sql)===1,'one SELECT query');
$check($db->params===[[91]],'bind only frozen enrollment ID');
$check(str_contains($db->sql[0], 'course_enrollment_stacked_coupon_snapshot')
    && str_contains($db->sql[0], 'WHERE ID_INSC = ?'),
    'strict prepared read by ID_INSC');
$check(str_contains($db->sql[0], 'COMPOSITE_FINGERPRINT')
    && str_contains($db->sql[0], 'COUPON_ROW_FINGERPRINT'),
    'complete commercial provenance fetched');
$check(!str_contains($db->sql[0], 'FROM promocions')
    && !str_contains($db->sql[0], 'FROM descomptes')
    && !preg_match('/\b(?:INSERT|UPDATE|DELETE)\b\s+/i',$db->sql[0]),
    'never selects mutable catalogue or writes data');
$optional = new Uc020cStackSpyDb([]);
$check($reader->loadOptional($optional,91) === null,
    'successful SELECT with no row permits legitimate temporal-only enrollment');
$check(count($optional->sql) === 1 && $optional->params === [[91]],
    'optional reader uses one prepared read scoped by ID_INSC');
$one = new Uc020cStackSpyDb([$row]);
$check($reader->loadOptional($one,91) === $row,
    'optional read returns the exact one-row immutable source');
$reject(static fn()=> $reader->loadOptional(new Uc020cStackSpyDb([$row,$row]),91),
    'optional reader blocks duplicate composite snapshots');
$reject(static fn()=> $reader->loadOptional(new Uc020cStackSpyDb([$row]),0),
    'optional reader blocks invalid ID_INSC');
$optionalFailed = new Uc020cStackSpyDb([$row]);
$optionalFailed->failPrepare=true;
$reject(static fn()=> $reader->loadOptional($optionalFailed,91),
    'optional reader does not turn schema errors into absence');
$optionalFailed = new Uc020cStackSpyDb([$row]);
$optionalFailed->failExecute=true;
$reject(static fn()=> $reader->loadOptional($optionalFailed,91),
    'optional reader does not turn execution failure into absence');

$reject(static fn()=> $reader->load(new Uc020cStackSpyDb([]),91),
    'missing composite snapshot');
$reject(static fn()=> $reader->load(new Uc020cStackSpyDb([$row,$row]),91),
    'duplicate composite snapshot');
$reject(static fn()=> $reader->load(new Uc020cStackSpyDb([$row]),0),
    'invalid enrollment ID');
$db=new Uc020cStackSpyDb([$row]);$db->failPrepare=true;
$reject(static fn()=> $reader->load($db,91),'prepare failure');
$db=new Uc020cStackSpyDb([$row]);$db->failExecute=true;
$reject(static fn()=> $reader->load($db,91),'execute failure');
echo "UC-020c stacked WEB read-only PDO spy: {$checks} PASS (no DB)\n";
