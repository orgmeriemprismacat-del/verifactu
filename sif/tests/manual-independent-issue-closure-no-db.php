<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualIndependentIssueClosure as ClosureService;

function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException('FAIL '.$label);}
function reject(callable $fn,int $code):void {
    try{$fn();}catch(SifException $e){check($e->getCode()===$code,'expected rejection');return;}
    throw new RuntimeException('FAIL unsafe issue closure accepted');
}

final class IssueClosureStatement extends PDOStatement
{
    private array $rows=[];
    public function __construct(private IssueClosureDb $db,private string $sql){}
    public function execute(?array $params=null):bool {
        if(str_contains($this->sql,'FROM sif_audit_event')){
            check($params===['MANUAL_INDEPENDENT_ISSUE_CLOSURE',$this->db->command,'CLOSE'],'exact audit command');
            $this->rows=$this->db->events;
        }else{
            check(str_contains($this->sql,'FOR UPDATE'),'evidence row lock');
            check(preg_match('/FROM ([a-z_]+) WHERE/',$this->sql,$m)===1,'known evidence SQL');
            $table=$m[1];$this->db->seen[]=$table;
            check(in_array($table,$this->db->tables,true),'only canonical evidence tables');
            $this->rows=$this->db->evidence===$table?[['identity'=>$this->db->command]]:[];
            if($this->db->fail===$table)return false;
        }
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function closeCursor():bool{return true;}
}
final class IssueClosureDb extends PDO
{
    public array $events=[],$seen=[];
    public ?string $evidence=null,$fail=null;
    public array $tables=['factura','payment_transaction','redsys_payment_intent','manual_invoice_independent_bank_audit','manual_invoice_independent_pending_audit','manual_independent_tpv_authorization'];
    public function __construct(public string $command){}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new IssueClosureStatement($this,$query);}
    public function inTransaction():bool{return true;}
}
$id='11111111-1111-4111-8111-111111111111';
$db=new IssueClosureDb($id);
check(ClosureService::closed($db,$id,'operator')===null,'no tombstone means no closure');
$check=new ReflectionMethod(ClosureService::class,'assertNoEvidence');
$check->invoke(null,$db,$id);
check($db->seen===$db->tables,'every canonical boundary checked');
foreach($db->tables as $table){
    $db->evidence=$table;
    reject(fn()=>$check->invoke(null,$db,$id),409);
}
$db->evidence=null;$db->fail='payment_transaction';
reject(fn()=>$check->invoke(null,$db,$id),503);
$db->fail=null;$db->events=[['ACTOR_ID'=>'operator','RESULT'=>'CLOSED']];
$proof=ClosureService::closed($db,$id,'operator');
check($proof===['ok'=>true,'status'=>'ISSUE_CLOSED','command_id'=>$id,'can_repeat_issue'=>false,'no_fiscal_write'=>true,'no_money_write'=>true],'exact terminal proof');
reject(fn()=>ClosureService::closed($db,$id,'other'),409);
$db->evidence='factura';
reject(fn()=>ClosureService::closed($db,$id,'operator'),409);
$db->evidence=null;$db->events[]=$db->events[0];
reject(fn()=>ClosureService::closed($db,$id,'operator'),409);
reject(fn()=>ClosureService::closed($db,'invalid','operator'),422);
echo "PASS manual independent issue closure, evidence barriers and actor-bound recovery (no DB)\n";
