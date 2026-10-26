<?php
declare(strict_types=1);

/** Actual Intranet production helper exercised via reflection with a fake PDO.
 * Does not connect to MySQL or create a handoff, invoice, bank request or DDL. */
require_once dirname(__DIR__).'/uc130/CommercialPaymentHandoff.php';

use Prisma\Intranet\Uc130\{CommercialPaymentHandoff,CommercialValue,Uc130Error};

final class Uc130ReviewIntraStatement extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, ...$args): array { return $this->rows; }
}
final class Uc130ReviewIntraPDO extends PDO
{
    public string $lastSql = '';
    public function __construct(private array $rows=[]) {}
    public function prepare(string $query,array $options=[]): PDOStatement|false
    {
        if (!str_contains($query, "state='REVIEW' FOR UPDATE")
            || !str_contains($query, 'WHERE group_id=?')) {
            throw new LogicException('Unexpected UC130 production query');
        }
        $this->lastSql=$query;
        return new Uc130ReviewIntraStatement($this->rows);
    }
}

$group='00000000-0000-4000-a000-000000000011';
$make=static function(array $ids)use($group):array {
    $snapshot=['contract_version'=>'UC130-PAYMENT-SNAPSHOT-V1',
        'group_id'=>$group,'commercial_version'=>1,'enrollment_ids'=>$ids,'lines'=>[],'total_cents'=>100];
    return ['group_id'=>$group,'commercial_version'=>1,
        'payload_hash'=>CommercialValue::hash($snapshot),
        'snapshot_json'=>CommercialValue::json($snapshot)];
};
$reflection=new ReflectionClass(CommercialPaymentHandoff::class);
$method=new ReflectionMethod(CommercialPaymentHandoff::class,'assertNoReviewedOverlap');
$pdoProperty=new ReflectionProperty(CommercialPaymentHandoff::class,'intranet');
$checks=0;
$run=static function(array $reviewRows,array $ids,?string $expectedCode=null,?int $expectedStatus=null)use(
    $reflection,$method,$pdoProperty,$group,&$checks):void {
    $service=$reflection->newInstanceWithoutConstructor();
    $database=new Uc130ReviewIntraPDO($reviewRows);
    $pdoProperty->setValue($service,$database);
    try {
        $method->invoke($service,$group,$ids);
        if($expectedCode!==null)throw new RuntimeException('Unsafe incident accepted: '.$expectedCode);
    } catch (Uc130Error $e) {
        if($expectedCode===null||$e->errorCode!==$expectedCode||$e->getCode()!==$expectedStatus)
            throw new RuntimeException('Unexpected UC130 incident outcome',0,$e);
    }
    if(!str_contains($database->lastSql,"state='REVIEW' FOR UPDATE"))
        throw new RuntimeException('Missing transactional-review query');
    ++$checks;
};
$run([], [1]);
$run([$make([1,2])],[1,2],'UC130_HANDOFF_IN_REVIEW',409);
$run([$make([1,2])],[1],'UC130_HANDOFF_IN_REVIEW',409);
$run([$make([1,2])],[2],'UC130_HANDOFF_IN_REVIEW',409);
$run([$make([1,2])],[3]);
$run([$make([1,2]),$make([4])],[4],'UC130_HANDOFF_IN_REVIEW',409);
$wrongHash=$make([1]);$wrongHash['payload_hash']=str_repeat('0',64);
$run([$wrongHash],[3],'UC130_HANDOFF_SNAPSHOT_CORRUPT',503);
$badJson=$make([1]);$badJson['snapshot_json']='{broken';
$run([$badJson],[3],'UC130_HANDOFF_SNAPSHOT_CORRUPT',503);
$badVersion=$make([1]);$badVersion['commercial_version']=2;
$run([$badVersion],[3],'UC130_HANDOFF_SNAPSHOT_CORRUPT',503);
$run([$make([1,1])],[3],'UC130_DUPLICATE_MEMBER',409);
echo "UC130 Intranet REVIEW production helper: {$checks} PASS (fake PDO, no MySQL)\n";
