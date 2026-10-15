<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocLifecycleExecutionRepository;
use Prisma\Sif\Service\UsocCourseChangeExecutionService;

final class Uc013ClaimStatement extends PDOStatement {
    public function __construct(private int|false $value, private array|false $row = false) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchColumn(int $column = 0): mixed { return $this->value; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $orientation = PDO::FETCH_ORI_NEXT, int $offset = 0): mixed { return $this->row; }
}
final class Uc013ClaimPdo extends PDO {
    public array $queries = [];
    public function __construct(private bool $nested, private int|false $lockResult, private array|false $row = false) {}
    public function inTransaction(): bool { return $this->nested; }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        $this->queries[] = $query;
        if (str_contains($query, 'GET_LOCK')) return new Uc013ClaimStatement($this->lockResult);
        if (str_contains($query, 'RELEASE_LOCK')) return new Uc013ClaimStatement(1);
        if (str_contains($query, 'FROM usoc_lifecycle_execution')) return new Uc013ClaimStatement(false, $this->row);
        throw new RuntimeException('Unexpected SQL; pure test must not reach fiscal effects');
    }
}
$service = (new ReflectionClass(UsocCourseChangeExecutionService::class))->newInstanceWithoutConstructor();
(new ReflectionProperty($service, 'executions'))->setValue($service, new UsocLifecycleExecutionRepository(new UuidGenerator()));
$cases=[
    ['source identity invalid',false,1,0,422,0,false],
    ['nested transaction refused',true,1,10,409,0,false],
    ['busy source lock refused',false,0,10,503,1,false],
    ['unknown lock result refused',false,false,10,503,1,false],
    ['claim released when preparation absent',false,1,10,409,2,true],
];
$passes=0;
foreach ($cases as [$name,$nested,$claim,$id,$code,$minimum,$release]) {
    $db = new Uc013ClaimPdo($nested,$claim);
    try { $service->execute($db,$id,20,'request-test','actor-test',[],30,[]); throw new RuntimeException('Expected rejection'); }
    catch (SifException $exception) { if ($exception->getCode() !== $code) throw $exception; }
    $released = count(array_filter($db->queries, fn($sql)=>str_contains($sql,'RELEASE_LOCK')))===1;
    if (count($db->queries)<$minimum || $released!==$release) throw new RuntimeException('Wrong lock boundary: '.$name);
    foreach ($db->queries as $sql) if (!str_starts_with($sql,'SELECT')) throw new RuntimeException('Fiscal write reached');
    echo "PASS: {$name}\n"; ++$passes;
}
$interrupted = [
    'ID_INSC'=>10, 'IDPAG'=>20, 'OPERATION'=>'COURSE_CHANGE', 'ACTOR_ID'=>'actor-test',
    'STATE'=>'REQUESTED', 'REQUEST_JSON'=>json_encode(['target'=>[]]),
    'PLAN_JSON'=>json_encode(['target'=>[], 'fund_plan'=>['payers'=>[]], 'lifecycle_plan'=>['actions'=>[]]]),
    'RESULT_JSON'=>json_encode(['phase'=>'FISCAL_EXECUTING']),
];
$db = new Uc013ClaimPdo(false,1,$interrupted);
try {
    (new ReflectionMethod($service,'executeClaimed'))->invoke($service,$db,10,20,'request-test','actor-test',[],30,[]);
    throw new RuntimeException('Interrupted fiscal execution was replayed');
} catch (SifException $exception) {
    if ($exception->getCode()!==409 || !str_contains($exception->getMessage(),'durably confirmed')) throw $exception;
}
if (count($db->queries)!==1) throw new RuntimeException('Interrupted replay reached fiscal operations');
echo "PASS: durable interrupted marker blocks replay before fiscal services\n"; ++$passes;
echo "UC013 claim boundary: {$passes} PASS / 0 FAIL; PDO fixtures, no fiscal execution\n";
