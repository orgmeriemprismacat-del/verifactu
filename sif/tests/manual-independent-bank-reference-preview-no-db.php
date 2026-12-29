<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualWorkspaceIndependentIssueService;

function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException('FAIL '.$label);}
final class BankPreviewStatement extends PDOStatement
{
    private array $rows=[];
    public function __construct(private BankPreviewDb $db,private string $sql){}
    public function execute(?array $params=null):bool {
        if($this->sql==='SELECT DATABASE()')$this->rows=[[$this->db->schema]];
        elseif(str_contains($this->sql,'FROM payment_external_receipt_claim')){
            check($params===['BANK_REFERENCE|BANK-QA','BANK_REF|BANK-QA'],'canonical receipt aliases');
            $this->rows=$this->db->claims;
        }elseif(str_contains($this->sql,'FROM payment_transaction')){
            check($params===['BANK-QA'],'exact bank reference');$this->rows=$this->db->payments;
        }elseif(str_contains($this->sql,'FROM manual_invoice_independent_bank_audit')){
            check($params===['BANK-QA']&&str_contains($this->sql,'WHERE BANK_REFERENCE=? LIMIT 2'),'exact audit reference');
            if($this->db->auditFailed)return false;
            $this->rows=$this->db->reviews;
        }else throw new RuntimeException('Unexpected SQL: '.$this->sql);
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetchColumn(int $column=0):mixed{return $this->rows[0][$column]??false;}
}
final class BankPreviewDb extends PDO
{
    public string $schema='sif_dev';
    public array $claims=[],$payments=[],$reviews=[];
    public bool $auditFailed=false;
    public function __construct(){}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new BankPreviewStatement($this,$query);}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$s=$this->prepare($query);$s->execute();return $s;}
}
putenv('SIF_ENV=development');
$service=new ManualWorkspaceIndependentIssueService();
$config=['env'=>'development','invoice_issue'=>['write_roles'=>['2']]];
$actor=['actor_id'=>'qa','roles'=>['2']];
$request=['action'=>'CHECK_BANK_REFERENCE','term'=>'BANK-QA'];
$payment=['UUID_PAYMENT'=>'payment-a','REFERENCIA_BANCARIA'=>'BANK-QA'];
$audit=['UUID_PAYMENT'=>'payment-a'];
foreach([
    'new receipt'=>[[],[],[],'NOT_FOUND'],
    'payment only'=>[[],[$payment],[],'FOUND'],
    'alias only'=>[[$payment],[],[],'FOUND'],
    'matching audit'=>[[$payment],[$payment],[$audit],'FOUND'],
    'orphan audit (prevents false NOT_FOUND)'=>[[],[],[$audit],'REVIEW_REQUIRED'],
    'inconsistent audit'=>[[],[$payment],[['UUID_PAYMENT'=>'payment-b']],'REVIEW_REQUIRED'],
    'ambiguous audit'=>[[],[$payment],[$audit,$audit],'REVIEW_REQUIRED'],
    'ambiguous payment'=>[[],[$payment,$payment],[],'REVIEW_REQUIRED'],
] as $label=>[$claims,$payments,$reviews,$expected]){
    $db=new BankPreviewDb();$db->claims=$claims;$db->payments=$payments;$db->reviews=$reviews;
    $res=$service->checkBankReference($db,$config,$actor,$request);
    check($res===['ok'=>true,'status'=>'BANK_REFERENCE_CHECK','position'=>$expected,'no_fiscal_write'=>true],$label);
}
$db=new BankPreviewDb();$db->auditFailed=true;
try{$service->checkBankReference($db,$config,$actor,$request);throw new RuntimeException('FAIL unreadable audit accepted');}
catch(SifException $error){check($error->getCode()===503,'unreadable audit fails closed');}
try{$service->checkBankReference(new BankPreviewDb(),$config,['actor_id'=>'qa','roles'=>['3']],$request);throw new RuntimeException('FAIL unauthorized lookup accepted');}
catch(SifException $error){check($error->getCode()===403,'ACL intact');}
echo "PASS 10 bank-reference checks using service + payment repository (PDO fixture; no real DB)\n";
