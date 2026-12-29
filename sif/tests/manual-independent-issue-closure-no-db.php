<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualIndependentIssueClosure as ClosureService;
use Prisma\Sif\Service\InternalInvoiceIssueScopeResolver;
use Prisma\Sif\Service\PaymentAuditContextFactory;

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
        if($this->sql==='SELECT DATABASE()'){
            $this->rows=[[$this->db->schema]];
        }elseif($this->sql==='SELECT GET_LOCK(?,10)'){
            check(!$this->db->locked&&!$this->db->inTransaction(),'lock before transaction');
            check($params===['sif:manual:'.hash('sha1',$this->db->command)],'original command lock');
            $this->db->locked=true;$this->rows=[[1]];
        }elseif($this->sql==='SELECT RELEASE_LOCK(?)'){
            check($this->db->locked&&!$this->db->inTransaction(),'release after transaction');
            check($params===['sif:manual:'.hash('sha1',$this->db->command)],'release original command lock');
            $this->db->locked=false;$this->rows=[[1]];
        }elseif(str_starts_with($this->sql,'INSERT INTO sif_audit_event')){
            check($this->db->locked&&$this->db->inTransaction(),'audit under lock and transaction');
            check($params[4]==='CLOSE'&&$params[5]==='CLOSED'&&$params[6]==='MANUAL_INDEPENDENT_ISSUE_CLOSURE'
                &&$params[7]===$this->db->command&&$params[2]===$this->db->command,'canonical terminal identity');
            check($params[8]==='DEVELOPMENT'&&$params[9]==='INTRANET'&&$params[10]==='HUMAN','audit origin');
            check(json_decode($params[16],true,512,JSON_THROW_ON_ERROR)===['no_fiscal_write'=>true,'no_money_write'=>true],'audit evidence');
            if($this->db->fail==='sif_audit_event')return false;
            $this->db->pendingEvent=['ACTOR_ID'=>$params[11],'RESULT'=>$params[5],'ROLE'=>$params[12]];
        }elseif(str_contains($this->sql,'FROM sif_audit_event')){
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
    public function fetchColumn(int $column=0):mixed{return $this->rows[0][$column]??false;}
    public function closeCursor():bool{return true;}
}
final class IssueClosureDb extends PDO
{
    public array $events=[],$seen=[];
    public string $schema='sif_dev';
    public bool $locked=false,$transaction=true;
    public ?array $pendingEvent=null;
    public int $commits=0,$rollbacks=0;
    public ?string $evidence=null,$fail=null;
    public array $tables=['factura','payment_transaction','redsys_payment_intent','manual_invoice_independent_bank_audit','manual_invoice_independent_pending_audit','manual_independent_tpv_authorization'];
    public function __construct(public string $command){}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new IssueClosureStatement($this,$query);}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{
        $statement=$this->prepare($query);$statement->execute();return $statement;
    }
    public function inTransaction():bool{return $this->transaction;}
    public function beginTransaction():bool{
        check(!$this->transaction&&$this->locked,'begin under command lock');$this->transaction=true;return true;
    }
    public function commit():bool{
        check($this->transaction&&$this->locked,'commit under command lock');
        if($this->pendingEvent!==null){$this->events[]=$this->pendingEvent;$this->pendingEvent=null;}
        $this->transaction=false;$this->commits++;return true;
    }
    public function rollBack():bool{
        $this->pendingEvent=null;$this->transaction=false;$this->rollbacks++;return true;
    }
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

/* Regression of the DEV 422 at PaymentAuditContextFactory.php:47:
 * execute the actual closure, resolver and audit repository using only a PDO fixture. */
$config=['env'=>'development','manual_workspace_acl_roles'=>['0','2','FINANCE']];
$actor=['actor_id'=>'operator','request_id'=>'test-original-request','roles'=>['0','2','FINANCE']];
$previous=getenv('SIF_ENV');
putenv('SIF_ENV=development');
try{
    $resolver=new InternalInvoiceIssueScopeResolver(['0','2','FINANCE']);
    $resolved=$resolver->resolve($actor);
    check($resolved['roles']===['0','2','FINANCE']&&$resolved['invoice_issue_role']==='0','numeric role retained as string, including 0');
    $factory=new PaymentAuditContextFactory();
    foreach(['0','2','finance'] as $role){
        $context=$factory->build($config,$actor+['effective_role'=>$role],[],'CLOSE','INTRANET');
        check($context['actor_role']===strtoupper((string)$role),'granted numeric/text role audit');
    }
    check($factory->build($config,$actor,[],'CLOSE','INTRANET')['actor_role']==='0','default zero role preserved');
    foreach([false,null,'',[],0,2,3,'OTHER',0.0] as $role){
        reject(fn()=>$factory->build($config,$actor+['effective_role'=>$role],[],'CLOSE','INTRANET'),422);
    }
    reject(fn()=>$resolver->resolve(['actor_id'=>'operator','roles'=>['99']]),403);
    echo "PASS role normalization, granted numeric (including zero), named and denied roles\n";
    foreach(['0',0,'2',2,'FINANCE'] as $role){
        $fixture=new IssueClosureDb($id);$fixture->transaction=false;
        $singleActor=$actor;$singleActor['roles']=[$role];
        $terminal=ClosureService::close($fixture,$config,$singleActor,$id);
        check($terminal===$proof,'CLOSE_ISSUE exact terminal proof');
        check($fixture->seen===$fixture->tables,'CLOSE checks all six original evidence sources');
        check($fixture->events===[['ACTOR_ID'=>'operator','RESULT'=>'CLOSED','ROLE'=>(string)$role]],'durable audit actor role');
        check($fixture->commits===1&&!$fixture->locked&&!$fixture->transaction,'commit and release');
        check(ClosureService::close($fixture,$config,$singleActor,$id)===$proof,'same command idempotent terminal');
        check(count($fixture->events)===1,'no duplicate audit event');
    }
    echo "PASS real closure path under command lock and audit insert for roles 0, 2 and FINANCE (PDO fixture)\n";
    foreach($db->tables as $table){
        $fixture=new IssueClosureDb($id);$fixture->transaction=false;$fixture->evidence=$table;
        reject(fn()=>ClosureService::close($fixture,$config,$actor,$id),409);
        check($fixture->events===[]&&$fixture->rollbacks===1&&!$fixture->locked,'evidence blocks closure without audit');
    }
    $fixture=new IssueClosureDb($id);$fixture->transaction=false;$fixture->fail='sif_audit_event';
    reject(fn()=>ClosureService::close($fixture,$config,$actor,$id),503);
    check($fixture->events===[]&&$fixture->rollbacks===1&&!$fixture->locked,'failed audit cannot acknowledge closure');
    $fixture=new IssueClosureDb($id);$fixture->transaction=false;$fixture->schema='sif';
    reject(fn()=>ClosureService::close($fixture,$config,$actor,$id),503);
    check($fixture->events===[]&&!$fixture->locked,'wrong physical schema cannot close');
    echo "PASS all six evidence barriers, audit rollback and physical schema denial\n";
}finally{
    putenv($previous===false?'SIF_ENV':'SIF_ENV='.$previous);
}
