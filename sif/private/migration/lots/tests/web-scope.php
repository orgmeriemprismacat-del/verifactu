<?php
declare(strict_types=1);
define('PRISMA_BATCH_PRIVATE',true);
require dirname(__DIR__,2).'/incremental-dev/panell/web-scope.php';
function must(bool $ok):void{if(!$ok)throw new RuntimeException('check failed');}
function refuses(callable $f,string $code):void{
    try{$f();throw new LogicException('not refused');}
    catch(DomainException $e){must($e->getMessage()===$code);}
}
$map=json_decode(file_get_contents(dirname(__DIR__,2).'/incremental-dev/panell/mapa.json'),true,64,JSON_THROW_ON_ERROR);
$catalog=DevMigrationWebScope::catalog($map);
must(count($catalog)===70);
must(!isset($catalog['params'],$catalog['intranet'],$catalog['factures']));
must(isset($catalog['prisma_migration_v3'],$catalog['idpag_sequence'],$catalog['fact_rels'],$catalog['historical_course_change_evidence']));
$statements=DevMigrationWebScope::probeStatements($catalog);
foreach($statements as [$table,$op,$sql]){
    must(str_starts_with($sql,'EXPLAIN ')&&!str_starts_with($sql,'EXPLAIN ANALYZE ')&&str_ends_with($sql,' WHERE 1=0'));
    must(isset($catalog[$table][$op])&&in_array($op,['read','insert','update'],true));
    must(!str_contains($sql,'`params`')&&!str_contains($sql,'`factures`'));
}
DevMigrationWebScope::assertWriteShape($catalog,'INSERT INTO `prisma_migration_v3` (`job_key`,`body_hash`,`plan_hash`,`job_type`,`evidence`) VALUES (?,?,?,?,?)',[1,2,3,4,5]);
DevMigrationWebScope::assertWriteShape($catalog,'UPDATE `inscripcions` SET `NOM`=? WHERE `ID`=?',['x',1]);
DevMigrationWebScope::assertWriteShape($catalog,'UPDATE idpag_sequence SET LAST_IDPAG=? WHERE ID=? AND LAST_IDPAG=?',[2,1,1]);
DevMigrationWebScope::assertWriteShape($catalog,'INSERT INTO `idpag_sequence` (`ID`,`LAST_IDPAG`) VALUES (?,?)',[1,184749]);
foreach([
    ['DELETE FROM `inscripcions` WHERE `ID`=?',[1]],
    ['INSERT INTO `params` (`ID`) VALUES (?)',[1]],
    ['INSERT INTO `factures` (`id`) VALUES (?)',[1]],
    ['INSERT INTO `inscripcions` (`UNEXPECTED`) VALUES (?)',[1]],
    ['INSERT INTO `inscripcions` (`ID`,`ID`) VALUES (?,?)',[1,1]],
    ['UPDATE `inscripcions` SET `ID`=? WHERE `ID`=?',[2,1]],
    ['UPDATE `inscripcions` SET `NOM`=? WHERE 1=1',['x']],
    ['UPDATE `inscripcions` SET `NOM`=? WHERE `ID`=? OR 1=1',['x',1]],
    ['UPDATE `idpag_sequence` SET `LAST_IDPAG`=? WHERE `ID`=?',[2,1]], // exact CAS is required by engine
] as [$sql,$args]) {
    // IDPAG sequence cannot be updated through the generic ROWS shape.
    refuses(fn()=>DevMigrationWebScope::assertWriteShape($catalog,$sql,$args),'WEB_SCOPE_SQL');
}

class ScopeStmt extends PDOStatement {
    public function __construct(private string $schema='web_dev',private bool $deny=false){}
    public function fetchColumn(int $column=0):mixed{return $this->schema;}
    public function execute(?array $params=null):bool{
        if($this->deny){$e=new PDOException('private values');$e->errorInfo=['42000',1142,'private values'];throw $e;}
        return true;
    }
    public function closeCursor():bool{return true;}
}
class ScopeDb extends PDO{
    public array $sql=[]; public bool $tx=false;
    public function __construct(private string $schema,private bool $denied=false){}
    public function inTransaction():bool{return $this->tx;}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{
        $this->sql[]=$query;must($query==='SELECT DATABASE()');return new ScopeStmt($this->schema);
    }
    public function exec(string $statement):int|false{$this->sql[]=$statement;must($statement==='SET SESSION lock_wait_timeout=2');return 0;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $this->sql[]=$query;must(str_starts_with($query,'EXPLAIN ')&&!str_starts_with($query,'EXPLAIN ANALYZE '));
        return new ScopeStmt($this->schema,$this->denied&&str_starts_with($query,'EXPLAIN INSERT INTO `inscripcions`'));
    }
}
$d=new ScopeDb('web_dev');$r=DevMigrationWebScope::probe($d,$map);
must($r['status']==='CATALOG_EXPLAIN_OK'&&$r['checked']===count($statements)&&$r['ok']===$r['total']);
$d=new ScopeDb('web_dev',true);$r=DevMigrationWebScope::probe($d,$map);
must($r['status']==='REVISIO_NECESSARIA'&&$r['failed']===[['table'=>'inscripcions','operation'=>'insert','reason'=>'PERMIS_DENEGAT (1142)']]);
must(!str_contains(json_encode($r),'private values'));
$d=new ScopeDb('web_dev');$r=DevMigrationWebScope::probe($d,$map,0);must($r['status']==='COMPROVACIO_INCOMPLETA'&&$r['checked']===0);
$d=new ScopeDb('web');refuses(fn()=>DevMigrationWebScope::probe($d,$map),'WRONG_SCHEMA');
putenv('SIF_ENV=development');$d=new ScopeDb('web_dev');DevMigrationWebScope::registerWriter($d,$map);
refuses(fn()=>DevMigrationWebScope::beforeWrite($d,'UPDATE `inscripcions` SET `NOM`=? WHERE `ID`=?',['x',1]),'WEB_SCOPE_TRANSACTION');
$d->tx=true;
DevMigrationWebScope::beforeWrite($d,'UPDATE `inscripcions` SET `NOM`=? WHERE `ID`=?',['x',1]);
DevMigrationWebScope::beforeWrite($d,'UPDATE `inscripcions` SET `NOM`=? WHERE `ID`=?',['y',2]);
must($d->sql===['SELECT DATABASE()','EXPLAIN UPDATE `inscripcions` SET `NOM`=? WHERE `ID`=?']);
putenv('SIF_ENV=production');refuses(fn()=>DevMigrationWebScope::registerWriter(new ScopeDb('web_dev'),$map),'WEB_SCOPE');
echo 'WEB scope: PASS ('.count($catalog).' tables, '.count($statements)." EXPLAIN shapes)\n";
