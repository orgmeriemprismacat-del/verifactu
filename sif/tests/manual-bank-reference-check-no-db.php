<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\ManualWorkspaceIndependentIssueService;
use Prisma\Sif\Exception\SifException;

final class BankCheckStmt extends PDOStatement {
    public function __construct(private array $rows,private mixed $value=null){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetchColumn(int $column=0):mixed{return $this->value;}
}
final class BankCheckDb extends PDO {
    public array $queries=[];
    public function __construct(public array $claims=[],public array $rows=[],public string $database='sif_dev'){}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false {
        if($query!=='SELECT DATABASE()')throw new RuntimeException('Unexpected query');
        return new BankCheckStmt([],$this->database);
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        $this->queries[]=$query;
        if(!str_starts_with(trim($query),'SELECT')||str_contains($query,'FOR UPDATE'))throw new RuntimeException('Unexpected write or lock');
        if(str_contains($query,'payment_external_receipt_claim'))return new BankCheckStmt($this->claims);
        if(str_contains($query,'WHERE REFERENCIA_BANCARIA = ?'))return new BankCheckStmt($this->rows);
        throw new RuntimeException('Unexpected query');
    }
}
function check(bool $valid,string $label):void{if(!$valid)throw new RuntimeException('FAIL '.$label);}
function rejects(callable $fn,int $code):void{
    try{$fn();}catch(SifException $e){check($e->getCode()===$code,'expected '.$code);return;}
    throw new RuntimeException('Expected rejection');
}
putenv('SIF_ENV=development');
$config=['env'=>'development','invoice_issue'=>['write_roles'=>['GESTIO']]];
$actor=['actor_id'=>'qa','roles'=>['GESTIO']];
$service=new ManualWorkspaceIndependentIssueService();
$req=['action'=>'CHECK_BANK_REFERENCE','term'=>'BANK-REF-1'];
$row=['UUID_PAYMENT'=>'secret','REFERENCIA_BANCARIA'=>'BANK-REF-1','IMPORT'=>'100.00'];
foreach([
    [new BankCheckDb(),'NOT_FOUND'],
    [new BankCheckDb([$row],[$row]),'FOUND'],
    [new BankCheckDb([$row],[]),'FOUND'],
    [new BankCheckDb([],[$row]),'FOUND'],
    [new BankCheckDb([],[$row,$row]),'REVIEW_REQUIRED'],
] as [$db,$position]){
    $actual=$service->checkBankReference($db,$config,$actor,$req);
    check($actual===['ok'=>true,'status'=>'BANK_REFERENCE_CHECK','position'=>$position,'no_fiscal_write'=>true],$position);
    check(count($db->queries)===2 || $position==='REVIEW_REQUIRED','both canonical namespaces queried');
}
rejects(fn()=>$service->checkBankReference(new BankCheckDb(),$config,['actor_id'=>'qa','roles'=>['OTHER']],$req),403);
rejects(fn()=>$service->checkBankReference(new BankCheckDb(),$config,$actor,['action'=>'CHECK_BANK_REFERENCE','term'=>'']),422);
rejects(fn()=>$service->checkBankReference(new BankCheckDb(),$config,$actor,$req+['entity_id'=>7]),422);
rejects(fn()=>$service->checkBankReference(new BankCheckDb([],[],'factures'),$config,$actor,$req),503);
echo "Manual bank reference canonical read/role/privacy: PASS\n";
