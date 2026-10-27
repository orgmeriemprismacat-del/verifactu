<?php
declare(strict_types=1);

/** PREPARED ONLY. Native PHP execution remains deferred; no SQL/DB/Moodle. */
require_once __DIR__.'/../src/autoload.php';
require_once dirname(__DIR__,2).'/intranet/UsocCourseChangeAcademicService.php';

$passed=0;
$check=static function(string $label,callable $test) use (&$passed): void {
    $test(); ++$passed; echo '[PASS] '.$label.PHP_EOL;
};
$reject=static function(int $code,callable $test): void {
    try { $test(); } catch (Throwable $error) {
        if ((int)$error->getCode()===$code) return;
        throw $error;
    }
    throw new RuntimeException('Expected academic document boundary rejection');
};
$columns=[
    ['COLUMN_NAME'=>'TIPUS_DOCUMENT','DATA_TYPE'=>'varchar','CHARACTER_MAXIMUM_LENGTH'=>24,'IS_NULLABLE'=>'YES','EXTRA'=>''],
    ['COLUMN_NAME'=>'PAIS_EMISSOR_DOCUMENT','DATA_TYPE'=>'char','CHARACTER_MAXIMUM_LENGTH'=>2,'IS_NULLABLE'=>'YES','EXTRA'=>''],
];

foreach ([UsocCourseChangeAcademicService::class,Prisma\Sif\Service\UsocCourseChangeLegacyHandoffService::class] as $class) {
    $reflect=new ReflectionClass($class); $object=$reflect->newInstanceWithoutConstructor();
    $call=static function(string $method,mixed ...$arguments) use ($reflect,$object): mixed {
        return $reflect->getMethod($method)->invoke($object,...$arguments);
    };
    $check($class.' accepts only absent or complete supported schema',static function() use ($call,$columns,$reject): void {
        if ($call('documentSchemaFromColumns',[])!==false || $call('documentSchemaFromColumns',$columns)!==true) throw new RuntimeException('Wrong schema mode');
        $reject(503,static fn()=>$call('documentSchemaFromColumns',[$columns[0]]));
        $reject(503,static fn()=>$call('documentSchemaFromColumns',[$columns[0],$columns[0]]));
        foreach (['IS_NULLABLE'=>'NO','EXTRA'=>'STORED GENERATED','CHARACTER_MAXIMUM_LENGTH'=>1] as $field=>$value) {
            $bad=$columns; $bad[0][$field]=$value;
            $reject(503,static fn()=>$call('documentSchemaFromColumns',$bad));
        }
    });
    $check($class.' preserves exact declaration and unknown history',static function() use ($call,$reject): void {
        $raw=['DNI'=>'ABCDEFGHIJKLMNOPQRSTUVWXYZ1234','TIPUS_DOCUMENT'=>'PASSAPORT','PAIS_EMISSOR_DOCUMENT'=>'FR'];
        $expected=['type'=>'PASSAPORT','country'=>'FR'];
        if ($call('documentClassification',$raw,true)!==$expected || strlen($raw['DNI'])!==30) throw new RuntimeException('Declaration changed');
        if ($call('documentClassification',['DNI'=>'12345678Z'],false)!==['type'=>null,'country'=>null]) throw new RuntimeException('Legacy classification inferred');
        if ($call('documentClassification',['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>null],true)!==['type'=>null,'country'=>null]) throw new RuntimeException('Historical NULL declaration changed');
        foreach ([['TIPUS_DOCUMENT'=>'PASSAPORT'],['TIPUS_DOCUMENT'=>'PASSAPORT','PAIS_EMISSOR_DOCUMENT'=>null],
            ['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>'FR'],['TIPUS_DOCUMENT'=>'NIE','PAIS_EMISSOR_DOCUMENT'=>'FR']] as $bad) {
            $reject(409,static fn()=>$call('documentClassification',$bad,true));
        }
    });
    $check($class.' refuses incomplete metadata reads before any business effect',static function() use ($call,$columns,$reject): void {
        foreach (['prepare','execute','before_status','partial_fetch','empty_status','driver_error','close'] as $failure) {
            $db=new Uc087CourseChangeDocumentPdo($columns,$failure);
            $reject(503,static fn()=>$call('typedDocumentSchema',$db));
            if ($db->writes!==0) throw new RuntimeException('Metadata read mutated a fixture');
        }
        if ($call('typedDocumentSchema',new Uc087CourseChangeDocumentPdo($columns))!==true) throw new RuntimeException('Supported schema refused');
        if ($call('typedDocumentSchema',new Uc087CourseChangeDocumentPdo([]))!==false) throw new RuntimeException('Absent schema refused');
    });
    if ($class===Prisma\Sif\Service\UsocCourseChangeLegacyHandoffService::class) {
        $check('native JSON key order preserves exact declaration values',static function() use ($call): void {
            $current=['type'=>'PASSAPORT','country'=>'FR'];
            if ($call('documentSnapshotMatches',['country'=>'FR','type'=>'PASSAPORT'],$current)!==true) throw new RuntimeException('JSON key order rejected');
            foreach ([['type'=>'PASSAPORT','country'=>'DE'],['type'=>null,'country'=>'FR'],['type'=>'PASSAPORT','country'=>'FR','extra'=>true]] as $stored) {
                if ($call('documentSnapshotMatches',$stored,$current)!==false) throw new RuntimeException('Changed snapshot accepted');
            }
        });
    }
}
echo $passed.' prepared native checks passed; no DB/SQL/Moodle'.PHP_EOL;

final class Uc087CourseChangeDocumentPdo extends PDO
{
    public int $writes=0;
    public function __construct(public array $columns,public string $failure='') {}
    public function prepare(string $query,array $options=[]): PDOStatement|false
    {
        if (!str_contains($query,'FROM information_schema.COLUMNS')) { ++$this->writes; throw new RuntimeException('Unexpected query'); }
        return $this->failure==='prepare' ? false : new Uc087CourseChangeDocumentStatement($this);
    }
}
final class Uc087CourseChangeDocumentStatement extends PDOStatement
{
    private bool $fetched=false;
    public function __construct(private Uc087CourseChangeDocumentPdo $db) {}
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
