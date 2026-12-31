<?php
declare(strict_types=1);
require __DIR__.'/../core.php';
function bulkYes(bool $ok):void{if(!$ok)throw new RuntimeException('bulk warning contract');}
function bulkReject(callable $f,string $expected):void{
    try{$f();}catch(DomainException $e){bulkYes($e->getMessage()===$expected);return;}
    throw new RuntimeException('missing rejection '.$expected);
}
final class BulkWarningStatement extends PDOStatement{
    public bool $closed=false;
    function __construct(private mixed $result=false,private int $count=1,private bool $closeOk=true){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->result;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->result;}
    public function rowCount():int{return $this->count;}
    public function closeCursor():bool{$this->closed=true;return $this->closeOk;}
}
final class BulkWarningPDO extends PDO{
    public bool $emulated=false;
    public array $modes=[],$commands=[];
    public ?BulkWarningStatement $lastWrite=null,$lastDiagnostic=null;
    public bool $transaction=true;
    function __construct(private array|false $warning=false,private bool $diagnosticFails=false,private bool $lost=false,private int $count=1,private bool $closeOk=true){}
    public function inTransaction():bool{return $this->transaction;}
    public function getAttribute(int $attribute):mixed{bulkYes($attribute===PDO::ATTR_EMULATE_PREPARES);return $this->emulated;}
    public function setAttribute(int $attribute,mixed $value):bool{
        bulkYes($attribute===PDO::ATTR_EMULATE_PREPARES&&is_bool($value));
        $this->modes[]=$value;$this->emulated=$value;return true;
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        bulkYes(!$this->emulated);$this->commands[]=$query;
        if($query==='SELECT DATABASE() db')return new BulkWarningStatement([['db'=>'web']]);
        bulkYes(str_starts_with($query,'INSERT INTO `'));
        return $this->lastWrite=new BulkWarningStatement(false,$this->count,$this->closeOk);
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{
        bulkYes($query==='SHOW WARNINGS'&&$this->lastWrite?->closed===true);$this->commands[]=$query;
        if($this->diagnosticFails)return false;
        if($this->lost)$this->transaction=false;
        // Model the known PDO native prepare diagnostic contamination.
        return $this->lastDiagnostic=new BulkWarningStatement($this->emulated?$this->warning:['Error',1295,'native prepare']);
    }
}
$origin=['table_name'=>'inscripcions','key_hash'=>str_repeat('a',64),'row_hash'=>str_repeat('b',64),'batch_hash'=>str_repeat('c',64)];
$enrollment=array_fill_keys(prodMap()['inscripcions']['cols'],'');
foreach(['prisma_web_origin'=>$origin,'inscripcions'=>$enrollment] as $t=>$row){
    $db=new BulkWarningPDO();prodBulkInsert($db,$t,[$row],1048576);
    [$sql]=prodBulkInsertSql($t,[$row]);
    bulkYes($db->commands===['SELECT DATABASE() db',$sql,'SHOW WARNINGS']);
    bulkYes(!$db->emulated&&$db->modes===[true,false]&&$db->lastDiagnostic?->closed===true);
    $type=$t==='inscripcions'?'ENROLLMENT':'ORIGIN';
    foreach([['Warning',1292,'private data'],['Error',1295,'genuine error'],['Note',1003,'private statement']] as $warning){
        $db=new BulkWarningPDO($warning);
        bulkReject(fn()=>prodBulkInsert($db,$t,[$row],1048576),'SQL_WARNING_BULK_'.$type.'_'.strtoupper($warning[0]).'_'.$warning[1]);
        bulkYes(!$db->emulated&&$db->modes===[true,false]&&$db->lastDiagnostic?->closed===true);
    }
}
$db=new BulkWarningPDO(false,true);
bulkReject(fn()=>prodBulkInsert($db,'prisma_web_origin',[$origin],1048576),'SQL_WARNING_UNAVAILABLE');
bulkYes(!$db->emulated&&$db->modes===[true,false]);
$db=new BulkWarningPDO(false,false,true);
bulkReject(fn()=>prodBulkInsert($db,'prisma_web_origin',[$origin],1048576),'BULK_TRANSACTION');
bulkYes(!$db->emulated&&$db->modes===[true,false]);
$db=new BulkWarningPDO(false,false,false,0);
bulkReject(fn()=>prodBulkInsert($db,'prisma_web_origin',[$origin],1048576),'WRITE_COUNT');
bulkYes(count($db->commands)===2&&$db->modes===[]);
$db=new BulkWarningPDO(false,false,false,1,false);
bulkReject(fn()=>prodBulkInsert($db,'prisma_web_origin',[$origin],1048576),'BULK_CURSOR');
bulkYes(count($db->commands)===2&&$db->modes===[]);
echo "PROD bulk warning text protocol, actual warning rejection and transaction guards PASS\n";
