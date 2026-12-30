<?php
declare(strict_types=1);
define('PRISMA_MIGRATION_ANALYSIS',true);
require dirname(__DIR__).'/analysis-db.php';
function ok(bool $pass):void{if(!$pass)throw new RuntimeException('check failed');}
function refused(callable $f,string $reason):void{try{$f();throw new LogicException('not refused');}catch(DomainException $e){if($e->getMessage()!==$reason)throw $e;}}
$c=['run'=>'test-20261230','source_mode'=>'direct-existing-account','source'=>['dsn'=>'mysql:host=localhost;dbname=gestio;charset=utf8mb4','user'=>'app','password'=>'fake'],'batch_rows'=>500,'budget_seconds'=>15,'reserve_minutes'=>239,'margin_percent'=>25,'fixed_minutes'=>null,'measured_rates'=>[]];
MigrationLiveAnalysis::validate($c);
refused(fn()=>MigrationLiveAnalysis::validate(array_replace($c,['source'=>array_replace($c['source'],['dsn'=>'mysql:host=localhost;dbname=gestio_dev'])])),'DSN_INVALID');
refused(fn()=>MigrationLiveAnalysis::validate(array_replace($c,['source'=>array_replace($c['source'],['password'=>''])])),'SOURCE_CONFIG');
refused(fn()=>MigrationLiveAnalysis::validate(array_replace($c,['source_mode'=>'import','source_run'=>'gestio-20261230-01'])),'SOURCE_CREDENTIALS_ON_DEV');
foreach(['SELECT ID FROM inscripcions','SELECT @@session.transaction_read_only','SELECT SHA2(CONCAT(`ID`,\'V\'),256) FROM `factures`'] as $sql)MigrationLiveAnalysis::readSql($sql);
foreach(['UPDATE gestio.inscripcions SET ID=1','DELETE FROM inscripcions','INSERT INTO factures VALUES (1)','SELECT 1; DELETE FROM factures','SELECT 1 INTO OUTFILE \'/tmp/file\'','SELECT 1 INTO DUMPFILE \'/tmp/file\'','SELECT * FROM factures FOR UPDATE','SELECT * FROM factures FOR SHARE','SELECT * FROM factures LOCK IN SHARE MODE','SELECT GET_LOCK(\'x\',1)','SELECT RELEASE_LOCK(\'x\')','SELECT LOAD_FILE(\'/tmp/x\')','SELECT 1 /* comment */','SELECT @x:=1'] as $sql)refused(fn()=>MigrationLiveAnalysis::readSql($sql),'READ_QUERY');
$path=sys_get_temp_dir().'/source-config-private-'.bin2hex(random_bytes(5));file_put_contents($path,'test');chmod($path,0644);refused(fn()=>MigrationLiveAnalysis::sourceConfigPrivate($path),'SOURCE_CONFIG_PERMISSIONS');chmod($path,0600);MigrationLiveAnalysis::sourceConfigPrivate($path);unlink($path);
class ReadOnlyTestStmt extends PDOStatement {
    public function __construct(private mixed $value){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchColumn(int $column=0):mixed{return $this->value;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return is_array($this->value)?$this->value:[];}
    public function closeCursor():bool{return true;}
}
class ReadOnlyTestDb extends PDO {
    public array $events=[];public bool $active=false;
    public function __construct(private int $ro=1,private string $schema='gestio',private bool $startOk=true,private bool $writer=true){}
    public function setAttribute(int $attribute,mixed $value):bool{return true;}
    public function inTransaction():bool{return $this->active;}
    public function exec(string $statement):int|false{
        $this->events[]=$statement;
        if($statement==='START TRANSACTION READ ONLY'){$this->active=$this->startOk;return $this->startOk?0:false;}
        if(in_array($statement,['SET SESSION TRANSACTION READ ONLY','SET NAMES utf8mb4','SET SESSION MAX_EXECUTION_TIME=2500'],true))return 0;
        throw new RuntimeException('unexpected exec');
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{
        $this->events[]=$query;
        return new ReadOnlyTestStmt(match($query){
            'SELECT @@session.transaction_read_only'=>$this->ro,
            'SELECT DATABASE()'=>$this->schema,
            'SHOW GRANTS FOR CURRENT_USER()'=>$this->writer?['GRANT ALL PRIVILEGES ON `gestio`.* TO `app`@`localhost`']:['GRANT SELECT ON `gestio`.* TO `reader`@`localhost`'],
            default=>throw new RuntimeException('unexpected query'),
        });
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $this->events[]=$query;
        return new ReadOnlyTestStmt([['ok'=>1]]);
    }
}
// The real adapter allows the existing account only under the explicit mode,
// verifies the schema and session state, and starts a read-only transaction.
$d=new ReadOnlyTestDb();$pin=MigrationAnalysisDb::prepareSource($d,'direct-existing-account');ok(strlen($pin)===64&&$d->active);
ok($d->events===['SET SESSION TRANSACTION READ ONLY','SELECT @@session.transaction_read_only','SELECT DATABASE()','SET NAMES utf8mb4','SET SESSION MAX_EXECUTION_TIME=2500','SELECT @@hostname AS host,@@port AS port,DATABASE() AS db,CURRENT_USER() AS account','START TRANSACTION READ ONLY']);
MigrationAnalysisDb::query($d,'SELECT ID FROM inscripcions');$n=count($d->events);refused(fn()=>MigrationAnalysisDb::query($d,'SELECT ID FROM inscripcions FOR UPDATE'),'READ_QUERY');ok(count($d->events)===$n);
$d->active=false;refused(fn()=>MigrationAnalysisDb::query($d,'SELECT ID FROM inscripcions'),'READ_ONLY_FAILED');ok(count($d->events)===$n);
$d=new ReadOnlyTestDb(0);refused(fn()=>MigrationAnalysisDb::prepareSource($d,'direct-existing-account'),'READ_ONLY_FAILED');ok(!in_array('START TRANSACTION READ ONLY',$d->events,true));
$d=new ReadOnlyTestDb(1,'gestio_dev');refused(fn()=>MigrationAnalysisDb::prepareSource($d,'direct-existing-account'),'READ_ONLY_FAILED');ok(!$d->active);
$d=new ReadOnlyTestDb(1,'gestio',false);refused(fn()=>MigrationAnalysisDb::prepareSource($d,'direct-existing-account'),'READ_ONLY_FAILED');ok(!$d->active);
$d=new ReadOnlyTestDb();refused(fn()=>MigrationAnalysisDb::prepareSource($d,'direct'),'SOURCE_GRANTS');ok(!$d->active&&in_array('SHOW GRANTS FOR CURRENT_USER()',$d->events,true));
$d=new ReadOnlyTestDb(1,'gestio',true,false);MigrationAnalysisDb::prepareSource($d,'direct');ok($d->active&&in_array('SHOW GRANTS FOR CURRENT_USER()',$d->events,true));
// All catalogue identifiers are covered by the query policy, including composite PK.
foreach(MigrationLiveAnalysis::map() as $t=>$m)MigrationLiveAnalysis::readSql('SELECT '.MigrationLiveAnalysis::projection($m).' FROM '.MigrationLiveAnalysis::id($t));
$cron=file_get_contents(dirname(__DIR__).'/analysis-cron.php');ok(str_contains($cron,"PHP_SAPI!=='cli'||\$argc!==1")&&str_contains($cron,'sourceConfigPrivate($cfgFile)')&&!str_contains($cron,'lotEngine('));
echo "DIRECT EXISTING ACCOUNT READ ONLY PASS\n";
