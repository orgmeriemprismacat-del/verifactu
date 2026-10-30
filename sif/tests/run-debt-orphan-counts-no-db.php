<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\StructureAdditivePrefixGuard;

/** Exercise the existing zero-count boundary used by both new debt FK scans. */
final class DebtCountStatement extends PDOStatement
{
    public function __construct(private array $rows,private bool $ack=true) {}
    public function execute(?array $params=null):bool { return $this->ack; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array { return $this->rows; }
}
final class DebtCountPdo extends PDO
{
    public int $reads=0;public int $writes=0;
    public function __construct(private array $rows,private bool $ack=true) {}
    public function prepare(string $sql,array $options=[]):PDOStatement|false
    {
        ++$this->reads;
        if (!str_starts_with(ltrim($sql),'SELECT')) { ++$this->writes;throw new LogicException('WRITE_FORBIDDEN'); }
        return new DebtCountStatement($this->rows,$this->ack);
    }
    public function exec(string $sql):int|false { ++$this->writes;throw new LogicException('WRITE_FORBIDDEN'); }
}
$guard=new StructureAdditivePrefixGuard();$zero=new ReflectionMethod($guard,'zero');$passed=0;$failures=[];
$sql='SELECT COUNT(*) FROM debt_claim_case AS c WHERE c.UUID_FACTURA IS NOT NULL AND NOT EXISTS (SELECT 1 FROM factura AS p WHERE p.UUID_FACTURA=c.UUID_FACTURA)';
$cases=[
    'integer zero'=>[[['COUNT(*)'=>0]],true,true],
    'string zero'=>[[['COUNT(*)'=>'0']],true,true],
    'false count'=>[[['COUNT(*)'=>false]],true,false],
    'null count'=>[[['COUNT(*)'=>null]],true,false],
    'malformed numeric count'=>[[['COUNT(*)'=>'0junk']],true,false],
    'noncanonical zero'=>[[['COUNT(*)'=>'00']],true,false],
    'float zero'=>[[['COUNT(*)'=>0.0]],true,false],
    'positive orphan count'=>[[['COUNT(*)'=>1]],true,false],
    'negative count'=>[[['COUNT(*)'=>-1]],true,false],
    'missing row'=>[[],true,false],
    'two rows'=>[[['COUNT(*)'=>0],['COUNT(*)'=>0]],true,false],
    'two columns'=>[[['COUNT(*)'=>0,'unexpected'=>0]],true,false],
    'execution not acknowledged'=>[[['COUNT(*)'=>0]],false,false],
];
foreach ($cases as $name=>[$rows,$ack,$accept]) {
    try {
        $db=new DebtCountPdo($rows,$ack);$caught=null;
        try { $zero->invoke($guard,$db,$sql,'debt orphan count is not zero/qualified'); }
        catch (RuntimeException $e) { $caught=$e; }
        if (($caught===null)!==$accept||$db->reads!==1||$db->writes!==0) throw new LogicException('Wrong zero-count boundary');
        ++$passed;echo 'PASS '.$name."\n";
    } catch (Throwable $e) { $failures[]=$name.': '.$e->getMessage(); }
}
echo json_encode(['status'=>$failures===[]?'PASS':'FAIL','passed'=>$passed,'failures'=>$failures,'connections'=>0,'sql_writes'=>0,'scope'=>'existing strict zero helper; native fixtures verify complete debt guard integration'],JSON_THROW_ON_ERROR)."\n";
exit($failures===[]?0:1);
