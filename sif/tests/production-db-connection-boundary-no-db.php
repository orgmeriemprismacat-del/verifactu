<?php
declare(strict_types=1);
// All rejections before any PDO construction; fake PDO only tests read-only report.
require_once dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
function check(bool $ok,string $label):void{if(!$ok)throw new LogicException($label);}
function reject(callable $fn,string $code):void{
    try{$fn();}catch(RuntimeException $e){check($e->getMessage()===$code,'expected '.$code);return;}
    throw new LogicException('Unexpected acceptance');
}
$cfg=['env'=>'production','db'=>['dsn'=>'mysql:host=fixture.invalid;dbname=factures','user'=>'fiscal','password'=>'synthetic-one'],
    'legacy_db'=>['dsn'=>'mysql:host=fixture.invalid;dbname=gestio','user'=>'reader','password'=>'synthetic-two']];
putenv('SIF_ENV=preproduction');
reject(fn()=>ConnectionFactory::make($cfg),'SIF_DATABASE_RUNTIME_ENVIRONMENT_MISMATCH');
putenv('SIF_ENV=production');
putenv('SIF_LEGACY_DB_DSN=mysql:host=fixture.invalid;dbname=web');
reject(fn()=>ConnectionFactory::makeLegacy($cfg),'SIF_DATABASE_RUNTIME_SCHEMA_MISMATCH');
putenv('SIF_LEGACY_DB_DSN');
reject(fn()=>ConnectionFactory::makeLegacy($cfg),'SIF_DB_WRONG_ENVIRONMENT_LEGACY_DB');

define('PRISMA_PRODUCTION_DB_CHECK_TEST_IMPORT',true);
require_once dirname(__DIR__).'/scripts/comvive-production-db-connections.php';

class CheckStatement extends PDOStatement {
    public function __construct(private mixed $v){}
    public function fetchColumn(int $column=0):mixed{return $this->v;}
    public function closeCursor():bool{return true;}
}
class CheckPdo extends PDO {
    public array $queries=[];
    private bool $active=false;
    public function __construct(private string $schema,private bool $tableDenied=false){}
    public function inTransaction():bool{return $this->active;}
    public function exec(string $statement):int|false{
        $this->queries[]=$statement;
        if($statement!=='START TRANSACTION READ ONLY')throw new LogicException('Unsafe statement');
        $this->active=true;return 0;
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{
        $this->queries[]=$query;
        if($query==='SELECT DATABASE()')return new CheckStatement($this->schema);
        if($query==='SELECT @@server_uuid')return new CheckStatement('12345678-1234-1234-1234-123456789abc');
        if($query==='SELECT 1 FROM `inscripcions` LIMIT 0'){
            if(!$this->active)throw new LogicException('Table read before READ ONLY');
            if($this->tableDenied)throw new RuntimeException('DO NOT REPORT sensitive fake data');
            return new CheckStatement(false);
        }
        throw new LogicException('Unexpected SQL');
    }
    public function rollBack():bool{$this->queries[]='ROLLBACK';$this->active=false;return true;}
}
$probe=new ReflectionMethod(ProductionDbConnectionsCheck::class,'probe');
$db=new CheckPdo('web');
$result=$probe->invoke(null,fn()=>'web',fn()=>$db,['inscripcions']);
check($result['ok']&&$result['connection_verified']&&$result['actual_schema']==='web'
    &&$result['tables']['inscripcions']==='READ_OK'&&strlen($result['server_schema_sha256'])===64,'native report contract');
check($db->queries===['SELECT DATABASE()','START TRANSACTION READ ONLY','SELECT @@server_uuid','SELECT 1 FROM `inscripcions` LIMIT 0','ROLLBACK'],'only read queries');
$wrong=new CheckPdo('gestio');
$result=$probe->invoke(null,fn()=>'web',fn()=>$wrong,['inscripcions']);
check(!$result['ok']&&!$result['connection_verified']&&$result['actual_schema']==='gestio'&&$wrong->queries===['SELECT DATABASE()'],'wrong schema denies table read');
$denied=new CheckPdo('web',true);
$result=$probe->invoke(null,fn()=>'web',fn()=>$denied,['inscripcions']);
check(!$result['ok']&&$result['connection_verified']&&$result['tables']['inscripcions']==='READ_BLOCKED_OR_MISSING'
    &&!str_contains(json_encode($result),'sensitive'),'table permission diagnosis redacts exception');
echo "PROD connection boundary and read-only report PASS (no DB)\n";
