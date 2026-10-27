<?php
declare(strict_types=1);
/** PREPARED ONLY: native PHP remains deferred. No real SQL/database. */
require_once __DIR__.'/../src/autoload.php';
use Prisma\Sif\Service\Uc130CourseCheckoutContext as Context;
$call=static fn(string $name,mixed ...$args)=>(new ReflectionMethod(Context::class,$name))->invoke(null,...$args);
$reject=static function(int $code,callable $action):void {
    try{$action();}catch(Prisma\Sif\Exception\SifException $e){if($e->getCode()===$code)return;throw $e;}
    throw new RuntimeException('Expected rejection '.$code);
};
$assert=static function(bool $ok):void {if(!$ok)throw new RuntimeException('Assertion failed');};
$columns=[['COLUMN_NAME'=>'TIPUS_DOCUMENT','DATA_TYPE'=>'varchar','CHARACTER_MAXIMUM_LENGTH'=>24,'IS_NULLABLE'=>'YES','EXTRA'=>''],
    ['COLUMN_NAME'=>'PAIS_EMISSOR_DOCUMENT','DATA_TYPE'=>'char','CHARACTER_MAXIMUM_LENGTH'=>2,'IS_NULLABLE'=>'YES','EXTRA'=>'']];
$assert($call('documentSchemaFromColumns',[])===false);
$assert($call('documentSchemaFromColumns',$columns)===true);
foreach([[$columns[0]],[$columns[0],$columns[0]]] as $bad)$reject(503,fn()=>$call('documentSchemaFromColumns',$bad));
foreach(['DATA_TYPE'=>'text','CHARACTER_MAXIMUM_LENGTH'=>1,'IS_NULLABLE'=>'NO','EXTRA'=>'VIRTUAL GENERATED'] as $field=>$value){
    $bad=$columns;$bad[0][$field]=$value;$reject(503,fn()=>$call('documentSchemaFromColumns',$bad));
}
foreach(['prepare','execute','before_status','partial_fetch','empty_status','driver_error','close'] as $failure){
    $db=new Uc087Uc130DocumentPdo($columns,$failure);
    $reject(503,fn()=>$call('typedDocumentSchema',$db));$assert($db->writes===0);
}
$assert($call('typedDocumentSchema',new Uc087Uc130DocumentPdo($columns))===true);
$assert($call('typedDocumentSchema',new Uc087Uc130DocumentPdo([]))===false);
$row=['DNI'=>str_repeat('A',29).'1','TIPUS_DOCUMENT'=>'PASSAPORT','PAIS_EMISSOR_DOCUMENT'=>'FR'];
Context::assertSameAcademicDocument($row,array_reverse($row,true));
foreach(['DNI'=>str_repeat('B',29).'1','TIPUS_DOCUMENT'=>'DOC_ID_ESTRANGER','PAIS_EMISSOR_DOCUMENT'=>'DE'] as $field=>$value){
    $bad=$row;$bad[$field]=$value;$reject(409,fn()=>Context::assertSameAcademicDocument($row,$bad));
}
foreach(['AX','BL','EH','GF','GP','MF','MQ','SJ'] as $country){$valid=$row;$valid['PAIS_EMISSOR_DOCUMENT']=$country;$call('academicDocument',$valid);}
foreach(['ZZ','QU','XB','XU','XN','XG','fr',''] as $country){$bad=$row;$bad['PAIS_EMISSOR_DOCUMENT']=$country;$reject(409,fn()=>$call('academicDocument',$bad));}
$legacy=['DNI'=>'legacy.punctuation/01'];$unknown=$legacy+['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>null];
Context::assertSameAcademicDocument($legacy,$unknown);
$reject(409,fn()=>Context::assertSameAcademicDocument($legacy,$row));
$reject(409,fn()=>Context::assertSameAcademicDocument($row,$legacy));
foreach([['DNI'=>'ABC','TIPUS_DOCUMENT'=>null],['DNI'=>'ABC','PAIS_EMISSOR_DOCUMENT'=>null],
    ['DNI'=>'ABC','TIPUS_DOCUMENT'=>'NIE','PAIS_EMISSOR_DOCUMENT'=>'FR'],
    ['DNI'=>'ABC','TIPUS_DOCUMENT'=>'PASSAPORT','PAIS_EMISSOR_DOCUMENT'=>null],
    array_replace($row,['DNI'=>str_repeat('A',31)]),array_replace($row,['DNI'=>'AB<1']),
    array_replace($row,['DNI'=>'ABé1']),array_replace($row,['TIPUS_DOCUMENT'=>'UNKNOWN'])] as $bad){
    $reject(409,fn()=>$call('academicDocument',$bad));
}
echo "UC087/UC130 prepared native declaration/schema/replay checks PASS (no database)\n";

final class Uc087Uc130DocumentPdo extends PDO
{
    public int $writes=0;
    public function __construct(public array $columns,public string $failure='') {}
    public function prepare(string $query,array $options=[]): PDOStatement|false
    {
        if (!str_contains($query,'FROM information_schema.COLUMNS')) { ++$this->writes; throw new RuntimeException('Unexpected query'); }
        return $this->failure==='prepare' ? false : new Uc087Uc130DocumentStatement($this);
    }
}
final class Uc087Uc130DocumentStatement extends PDOStatement
{
    private bool $fetched=false;
    public function __construct(private Uc087Uc130DocumentPdo $db) {}
    public function execute(?array $params=null): bool { return $this->db->failure!=='execute'; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array
    {
        $this->fetched=true;
        return $this->db->failure==='partial_fetch' ? array_slice($this->db->columns,0,1) : $this->db->columns;
    }
    public function errorCode(): ?string
    {
        if ($this->db->failure==='empty_status') return null;
        if ($this->db->failure==='before_status' || ($this->fetched && $this->db->failure==='partial_fetch')) return 'HY000';
        return '00000';
    }
    public function errorInfo(): array
    {
        return $this->db->failure==='driver_error' ? ['00000',2013,'synthetic read failure'] : [$this->errorCode(),null,null];
    }
    public function closeCursor(): bool { return $this->db->failure!=='close'; }
}
