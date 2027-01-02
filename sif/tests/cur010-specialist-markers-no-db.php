<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\CourseCancellationSpecialistLease as Lease;
putenv('SIF_ENV=development');
final class MarkerStmt extends PDOStatement {
    public function __construct(private Closure $read,private array $values=[]) {}
    public function execute(?array $params=null):bool {$this->values=($this->read)($params);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->values;}
    public function fetchColumn(int $column=0):mixed{return $this->values[0]??false;}
}
final class MarkerDb extends PDO {
    public array $map=[];public string $schema='web_dev'; public function __construct(){}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        if($query==='SELECT DATABASE()') return new MarkerStmt(fn()=>[],[$this->schema]);throw new LogicException($query);
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        if(!str_contains($query,'LEFT JOIN intra_cur010_edition_admission'))throw new LogicException($query);
        return new MarkerStmt(fn($params)=>$this->map[implode(':',$params)]??[]);
    }
}
$db=new MarkerDb();$root='2027:01:ACO';$sibling='2027:02:ACO';$request=str_repeat('a',32);$scope=['editions'=>[$root,$sibling]];
$db->map=[$root=>[$request],$sibling=>[null]];
Lease::assertMarkers($db,$scope,$root,$request);echo "PASS root and sibling qualified\n";
foreach ([
  [$root=>[$request],$sibling=>[str_repeat('b',32)]],
  [$root=>[null],$sibling=>[null]],
  [$root=>[$request],$sibling=>[]],
  [$root=>[$request],$sibling=>[null,null]]
] as $map) {
    $db->map=$map;
    try {Lease::assertMarkers($db,$scope,$root,$request);throw new LogicException('unexpected acceptance');}
    catch(DomainException $e){echo "PASS rejected invalid commercial scope\n";}
}
