<?php
declare(strict_types=1);
require __DIR__.'/../src/Exception/SifException.php';
require __DIR__.'/../src/Domain/DecimalAmount.php';
require __DIR__.'/../src/Service/SensitiveDiscountEconomicEffectGuard.php';
use Prisma\Sif\Service\SensitiveDiscountEconomicEffectGuard as Guard;
use Prisma\Sif\Exception\SifException;

final class EffectDb extends PDO
{
    public array $queries=[],$arguments=[];
    public function __construct(public array $steps=[],public bool $transaction=false){}
    public function inTransaction():bool{return $this->transaction;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $i=count($this->queries);$this->queries[]=$query;
        if(!str_starts_with($query,'SELECT 1 FROM '))throw new LogicException('Unexpected mutation');
        $step=$this->steps[$i]??[];
        if(($step['fault']??'')==='prepare')return false;
        if(($step['fault']??'')==='prepare-throw')throw new PDOException('PRIVATE_PREPARE');
        return new EffectStmt($step,$this,$i);
    }
}
final class EffectStmt extends PDOStatement
{
    public function __construct(private array $step,private EffectDb $db,private int $index){}
    public function execute(?array $params=null):bool{
        $this->db->arguments[$this->index]=$params;
        if(($this->step['fault']??'')==='execute-throw')throw new PDOException('PRIVATE_EXECUTE');
        return ($this->step['fault']??'')!=='execute';
    }
    public function fetchColumn(int $column=0):mixed{
        if(($this->step['fault']??'')==='fetch')throw new PDOException('PRIVATE_FETCH');
        return array_key_exists('row',$this->step)?$this->step['row']:false;
    }
    public function errorCode():?string{
        if(($this->step['fault']??'')==='state')throw new PDOException('PRIVATE_SQLSTATE');
        return array_key_exists('state',$this->step)?$this->step['state']:'00000';
    }
}
const OP=['UUID_OPERATION'=>'11111111-1111-4111-8111-111111111111','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'712'];
$pass=0;
function check(bool $ok):void{global $pass;if(!$ok)throw new RuntimeException('Economic effect guard regression');++$pass;}
function rejects(int $code,callable $run):void{
    try{$run();throw new RuntimeException('Expected rejection');}
    catch(SifException $e){check($e->getCode()===$code&&!str_contains($e->getMessage(),'PRIVATE_'));}
}
foreach([null,'',0,'0'] as $relation){Guard::assertNoLegacyInvoice($relation);check(true);}
foreach([1,'1',PHP_INT_MAX,(string)PHP_INT_MAX] as $relation)rejects(409,fn()=>Guard::assertNoLegacyInvoice($relation));
foreach([true,false,'abc',-7,'-7','1.0',' 0','0 ',[],str_repeat('9',30)] as $relation)rejects(503,fn()=>Guard::assertNoLegacyInvoice($relation));
foreach([0,'0',901,'901'] as $id)check(Guard::assertUnpaidWebRow(['IDPAG'=>$id,'PAGAMENT'=>'0.00'])===(int)$id);
foreach([null,true,'1.00','-1.00','unknown'] as $paid)rejects(409,fn()=>Guard::assertUnpaidWebRow(['IDPAG'=>0,'PAGAMENT'=>$paid]));
foreach([null,true,-1,'1junk','99999999999999'] as $id)rejects(409,fn()=>Guard::assertUnpaidWebRow(['IDPAG'=>$id,'PAGAMENT'=>'0.00']));
foreach([false,true] as $tx){
    $db=new EffectDb([], $tx);Guard::assertNoSifEffects($db,OP);
    check(count($db->queries)===3);
    check(count(array_filter($db->queries,fn($s)=>str_ends_with($s,' FOR UPDATE')))===($tx?3:0));
}
$db=new EffectDb();Guard::assertNoSifEffects($db,OP,901);check(count($db->queries)===4&&str_contains($db->queries[3],'payment_transaction'));
check($db->arguments===[['712'],[OP['UUID_OPERATION'],712,712],[712],[901]]);
$db=new EffectDb();Guard::assertNoSifEffects($db,OP,0);check(count($db->queries)===3);
foreach([-1,2147483648] as $id){$db=new EffectDb();rejects(409,fn()=>Guard::assertNoSifEffects($db,OP,$id));check($db->queries===[]);}
for($i=0;$i<4;++$i){
    foreach([1,'1'] as $row){$db=new EffectDb([$i=>['row'=>$row]]);rejects(409,fn()=>Guard::assertNoSifEffects($db,OP,901));check(count($db->queries)===$i+1);}
    foreach(['prepare','prepare-throw','execute','execute-throw','fetch','state'] as $fault){$db=new EffectDb([$i=>['fault'=>$fault]]);rejects(503,fn()=>Guard::assertNoSifEffects($db,OP,901));}
    foreach([null,'','HY000'] as $state){$db=new EffectDb([$i=>['state'=>$state]]);rejects(503,fn()=>Guard::assertNoSifEffects($db,OP,901));}
    foreach([0,true,null,'unexpected'] as $row){$db=new EffectDb([$i=>['row'=>$row]]);rejects(503,fn()=>Guard::assertNoSifEffects($db,OP,901));}
    $db=new EffectDb([$i=>['state'=>'02000']]);Guard::assertNoSifEffects($db,OP,901);check(count($db->queries)===4);
}
foreach([['SOURCE_ID'=>'999999999999999'],['SOURCE_ID'=>true],['SOURCE_TYPE'=>'OTHER'],['UUID_OPERATION'=>'invalid']] as $bad){
    $db=new EffectDb();rejects(409,fn()=>Guard::assertNoSifEffects($db,array_replace(OP,$bad)));check($db->queries===[]);
}
echo "UC020b economic ledger guard: {$pass} PASS / 0 FAIL (synthetic PDO, no DB)\n";
