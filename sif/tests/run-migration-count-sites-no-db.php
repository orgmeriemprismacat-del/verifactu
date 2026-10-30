<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/autoload.php';
require __DIR__.'/Unit/Uc010MigrationSafetyGuardTest.php';
require __DIR__.'/Unit/Uc010MigrationReadinessInspectorTest.php';

use Prisma\Sif\Database\UsocFundScopeMigrationGuard;
use Prisma\Sif\Tests\Unit\Uc010MigrationSafetyGuardTest;
use Prisma\Sif\Tests\Unit\Uc010MigrationReadinessInspectorTest;

final class FundCountSiteStatement extends PDOStatement
{
    private array $rows=[];private mixed $value=null;
    public function __construct(private FundCountSitePdo $db,private string $sql) {}
    public function execute(?array $params=null):bool
    {
        [$this->rows,$this->value]=$this->db->answer($this->sql,$params??[]);return true;
    }
    public function errorCode():?string { return '00000'; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array { return $this->rows; }
    public function fetchColumn(int $column=0):mixed { return $this->value; }
}
final class FundCountSitePdo extends PDO
{
    public int $writes=0;public array $countParameters=[];
    public function __construct(private array $counts) {}
    public function prepare(string $sql,array $options=[]):PDOStatement|false
    {
        if (!str_starts_with(ltrim($sql),'SELECT')) { ++$this->writes;throw new LogicException('WRITE_FORBIDDEN'); }
        return new FundCountSiteStatement($this,$sql);
    }
    public function query(string $sql,?int $mode=null,mixed ...$args):PDOStatement|false
    {
        $s=$this->prepare($sql);$s->execute();return $s;
    }
    public function exec(string $sql):int|false { ++$this->writes;throw new LogicException('WRITE_FORBIDDEN'); }
    public function answer(string $sql,array $params):array
    {
        if (str_contains($sql,'COUNT(*)')) {
            if ($this->counts===[]) throw new LogicException('Unexpected extra COUNT');
            $this->countParameters[]=$params;return [[],array_shift($this->counts)];
        }
        if (str_contains($sql,'information_schema.TABLES')) return [[
            ['TABLE_NAME'=>'factura','ENGINE'=>'InnoDB','TABLE_COLLATION'=>'utf8mb4_unicode_ci'],
            ['TABLE_NAME'=>'enrollment_fund_movement','ENGINE'=>'InnoDB','TABLE_COLLATION'=>'utf8mb4_unicode_ci'],
        ],null];
        if (str_contains($sql,'information_schema.COLUMNS')) {
            $uuid=['COLUMN_NAME'=>'UUID_FACTURA','COLUMN_TYPE'=>'char(36)','IS_NULLABLE'=>$params[0]==='factura'?'NO':'YES',
                'COLUMN_DEFAULT'=>null,'EXTRA'=>'','GENERATION_EXPRESSION'=>'','CHARACTER_SET_NAME'=>'utf8mb4','COLLATION_NAME'=>'utf8mb4_unicode_ci'];
            $rows=[$uuid];
            if ($params[0]==='enrollment_fund_movement') $rows[]=['COLUMN_NAME'=>'MOVEMENT_TYPE','COLUMN_TYPE'=>'varchar(40)','IS_NULLABLE'=>'NO','COLUMN_DEFAULT'=>null,'EXTRA'=>'','GENERATION_EXPRESSION'=>'','CHARACTER_SET_NAME'=>'utf8mb4','COLLATION_NAME'=>'utf8mb4_unicode_ci'];
            return [$rows,null];
        }
        if (str_contains($sql,'information_schema.STATISTICS')) return [[['INDEX_NAME'=>'UUID_FACTURA','COLUMN_NAME'=>'UUID_FACTURA','SEQ_IN_INDEX'=>1,'SUB_PART'=>null,'INDEX_TYPE'=>'BTREE','IS_VISIBLE'=>'YES','EXPRESSION'=>null]],null];
        throw new LogicException('Unexpected metadata SQL');
    }
}
$passed=0;$failures=[];
function countSiteCase(string $name,callable $test):void
{
    global $passed,$failures;try { $test();++$passed;echo 'PASS '.$name."\n"; }catch(Throwable $e) { $failures[]=$name.': '.$e->getMessage(); }
}
foreach ([new Uc010MigrationSafetyGuardTest(),new Uc010MigrationReadinessInspectorTest()] as $suite) {
    foreach ((new ReflectionClass($suite))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) if (str_starts_with($method->getName(),'test')) {
        countSiteCase(get_class($suite).'::'.$method->getName(),static fn()=>$method->invoke($suite));
    }
}
$source=dirname(__DIR__).'/database/migrations/'.UsocFundScopeMigrationGuard::MIGRATION;
foreach (['constraint false'=>[false],'constraint malformed'=>['0junk'],'index false'=>[0,false],'index malformed'=>[0,'0junk']] as $name=>$answers) {
    countSiteCase('fund scope '.$name.' cannot authorize ALTER',static function()use($source,$answers):void {
        $db=new FundCountSitePdo($answers);$error=null;
        try { (new UsocFundScopeMigrationGuard())->executionSql($db,$source); }catch(RuntimeException $e) { $error=$e; }
        if ($error===null||!str_contains($error->getMessage(),'Commercial count unavailable')||$db->writes!==0
            ||count($db->countParameters)!==count($answers)) throw new LogicException('Count read did not fail closed at the expected site');
    });
}
foreach ([[0,0],['0','0']] as $answers) countSiteCase('fund scope qualified zero counts retain exact parameter routing '.gettype($answers[0]),static function()use($source,$answers):void {
    $db=new FundCountSitePdo($answers);$sql=(new UsocFundScopeMigrationGuard())->executionSql($db,$source);
    $expected=[['fk_fund_transfer_source_invoice','fk_fund_transfer_destination_invoice','chk_fund_transfer_invoice_scope'],['enrollment_fund_movement','fk_fund_transfer_source_invoice','fk_fund_transfer_destination_invoice']];
    if ($db->writes!==0||$db->countParameters!==$expected||substr_count($sql,'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci')!==2) throw new LogicException('Existing query parameters/qualified ALTER changed');
});
echo json_encode(['status'=>$failures===[]?'PASS':'FAIL','passed'=>$passed,'failures'=>$failures,'connections'=>0,'sql_writes'=>0],JSON_THROW_ON_ERROR)."\n";
exit($failures===[]?0:1);
