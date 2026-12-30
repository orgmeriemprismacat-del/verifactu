<?php
declare(strict_types=1);
use Prisma\Sif\Service\Fac044UsocEntityInvoice as Owner;
require dirname(__DIR__).'/src/autoload.php';
$n=0;
function ck(bool $b):void{global $n;if(!$b)throw new RuntimeException('Unexpected result '.($n+1));$n++;}
function reject(Closure $f):void{try{$f();}catch(DomainException|\Prisma\Sif\Exception\SifException $e){ck(true);return;}throw new RuntimeException('Expected REVIEW');}
$r='11111111-1111-4111-8111-111111111111';
$id=Owner::commandId($r,'actor',42);
ck($id===Owner::commandId($r,'actor',42));
ck($id!==Owner::commandId($r,'actor',43)&&$id!==Owner::commandId($r,'another',42)&&$id!==$r);
$c=['action'=>'recover_usoc_entity_invoice','selected'=>['id'=>42,'dni'=>'TEST'],'request_id'=>$r];
ck(Owner::command($c)===['recover_usoc_entity_invoice',$r,['id'=>42,'dni'=>'TEST'],null]);
reject(fn()=>Owner::command($c+['uuid_factura'=>$r]));
reject(fn()=>Owner::command(array_replace($c,['request_id'=>'../file'])));
reject(fn()=>Owner::command(array_replace($c,['action'=>'confirm_usoc_entity_invoice'])));
reject(fn()=>Owner::command(array_replace($c,['selected'=>['id'=>42,'dni'=>'TEST','actor'=>'admin']])));
$b=['name'=>'Entitat de prova','nif'=>'B12345674','address'=>'Carrer de Prova 123','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'ES','email'=>'entity@example.org'];
$p=array_replace($c,['action'=>'preview_usoc_entity_invoice'])+['billing'=>$b];
$valid=Owner::command($p);ck($valid[3]['country']==='ES'&&$valid[3]['nif']===$b['nif']);
reject(fn()=>Owner::command($p+['amount'=>'10.00']));
reject(fn()=>Owner::command(array_replace($p,['billing'=>$b+['student_invoice'=>$r]])));
reject(fn()=>Owner::command(array_replace($p,['billing'=>array_replace($b,['country'=>'FR'])])));
$confirm=array_replace($p,['action'=>'confirm_usoc_entity_invoice'])+['review_token'=>str_repeat('a',64),'delivery'=>['destination'=>'GESTIO','fingerprint'=>str_repeat('b',64)]];
ck(Owner::command($confirm)[0]==='confirm_usoc_entity_invoice');
reject(fn()=>Owner::command(array_replace($confirm,['delivery'=>['destination'=>'OTHER','fingerprint'=>str_repeat('b',64)]])));
// Fiscal proof comes from the native journal. Recovery can continue only
// the original command and invoice, never a new fiscal or receipt operation.
$f='22222222-2222-4222-8222-222222222222';
$issued=['status'=>'SPECIALIST_COMMITTED','command_id'=>$id,'can_repeat'=>false,'kind'=>'USOC',
    'operation'=>'ISSUE','uuid_payment'=>null,'uuid_factura'=>$f,'num_visible'=>'A/2026/42','total'=>'80.00'];
ck(Owner::issuedReceipt($issued,$r,$id)['mail_reservation']==='NOT_CHECKED');
$calls=[];
$resume=function(string $command,string $invoice)use(&$calls):string{$calls[]=[$command,$invoice];return 'RESERVED';};
$ack=Owner::issuedReceipt($issued,$r,$id,$resume);
ck($ack['status']==='ISSUED'&&$ack['request_id']===$r&&$ack['uuid_factura']===$f
    &&$ack['mail_reservation']==='RESERVED'&&$calls===[[$id,$f]]);
foreach(['PENDING_DISABLED','PENDING_RECOVERY','NOT_REQUESTED'] as $mail){
    $ack=Owner::issuedReceipt($issued,$r,$id,static fn()=>$mail);
    ck($ack['status']==='ISSUED'&&$ack['mail_reservation']===$mail);
}
ck(Owner::issuedReceipt($issued,$r,$id,static fn()=>throw new RuntimeException('Outbox unavailable'))['mail_reservation']==='PENDING_RECOVERY');
ck(Owner::issuedReceipt($issued,$r,$id,static fn()=>'SENT')['mail_reservation']==='PENDING_RECOVERY');
foreach(['status'=>'SPECIALIST_OUTCOME_UNCERTAIN','command_id'=>$r,'can_repeat'=>true,'kind'=>'REGAL',
    'operation'=>'COLLECT','uuid_payment'=>$r,'uuid_factura'=>'','num_visible'=>'','total'=>'0.00'] as $k=>$v){
    reject(fn()=>Owner::issuedReceipt(array_replace($issued,[$k=>$v]),$r,$id,$resume));
}
ck($calls===[[$id,$f]]);
$source=file_get_contents(dirname(__DIR__).'/src/Service/Fac044UsocEntityInvoice.php');
ck(str_contains($source,"'recover_usoc_entity_invoice','recover_usoc_student_invoice'")&&str_contains($source,"ManualWorkspaceInvoiceMail::continueCommitted("));
$studentId=Owner::commandId($r,'actor',42,true);
ck($studentId!==$id&&$studentId===Owner::commandId($r,'actor',42,true));
$bank=['mode'=>'TRANSFER','amount'=>'10.00','date'=>'2026-01-02','bank'=>'BBVA','reference'=>'ACTUAL-RECEIPT-REFERENCE'];
$student=array_replace($p,['action'=>'preview_usoc_student_invoice','collection'=>$bank]);
ck(Owner::handles($student['action'])&&Owner::command($student)[4]===$bank);
reject(fn()=>Owner::command(array_replace($student,['collection'=>['mode'=>'NONE']])));
reject(fn()=>Owner::command(array_replace($student,['collection'=>$bank+['uuid_payment'=>$r]])));
reject(fn()=>Owner::command(array_replace($student,['collection'=>array_replace($bank,['amount'=>'0.00'])])));
reject(fn()=>Owner::command($p+['collection'=>$bank]));
$studentAck=array_replace($issued,['command_id'=>$studentId,'uuid_payment'=>$r,'total'=>'10.00',
    'student_balance'=>['paid'=>'10.00','pending'=>'5.00'],'web_projection_status'=>'PENDING']);
$ack=Owner::issuedReceipt($studentAck,$r,$studentId,null,true);
ck($ack['uuid_payment']===$r&&$ack['web_projection_status']==='PENDING'&&$ack['student_balance']['pending']==='5.00');
ck(Owner::issuedReceipt(array_replace($studentAck,['web_projection_status'=>'PROJECTED']),$r,$studentId,null,true)['web_projection_status']==='PROJECTED');
reject(fn()=>Owner::issuedReceipt($studentAck,$r,$studentId));
reject(fn()=>Owner::issuedReceipt(array_replace($studentAck,['uuid_payment'=>null]),$r,$studentId,null,true));
reject(fn()=>Owner::issuedReceipt(array_replace($studentAck,['student_balance'=>['paid'=>'9.00','pending'=>'6.00']]),$r,$studentId,null,true));
reject(fn()=>Owner::issuedReceipt(array_replace($studentAck,['web_projection_status'=>'GUESSED']),$r,$studentId,null,true));
$mailOwner=file_get_contents(dirname(__DIR__).'/src/Service/ManualWorkspaceInvoiceMail.php');
ck(str_contains($mailOwner,"if(!self::enabled())return 'PENDING_DISABLED'")&&str_contains($mailOwner,"?'RESERVED':'PENDING_RECOVERY'"));
// Local contract fixture: native PDO calls and lock ordering, never a
// physical financing case, issuance, permission or environment change.
final class Fac044ReviewStmt extends PDOStatement {
    private array $rows=[];
    public function __construct(private Closure $read){}
    public function execute(?array $params=null):bool{$this->rows=($this->read)($params??[]);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetchColumn(int $column=0):mixed{return $this->rows===[]?false:array_values($this->rows[0])[$column];}
}
final class Fac044ReviewDb extends PDO {
    public bool $held=false,$busy=false,$journal=false,$invoice=false,$prior=false,$error=false;
    public array $queries=[];
    public function __construct(){}
    public function inTransaction():bool{return false;}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{$s=$this->prepare($query);$s->execute();return $s;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{
        return new Fac044ReviewStmt(function(array $args)use($sql):array{
            $this->queries[]=$sql;
            if($sql==='SELECT DATABASE()')return [['sif_dev']];
            if(str_contains($sql,'GET_LOCK')){
                ck($args===['manual_specialist_usoc_42']);
                if($this->busy)return [[0]];
                $this->held=true;return [['acquired'=>1]];
            }
            if(str_contains($sql,'RELEASE_LOCK')){
                ck($this->held&&$args===['manual_specialist_usoc_42']);
                $this->held=false;return [['released'=>1]];
            }
            ck($this->held);
            if($this->error)throw new RuntimeException('fixture read failure');
            if(str_contains($sql,'SELECT RESOURCE_ID FROM sif_audit_event'))return $this->journal?[['RESOURCE_ID'=>'existing']]:[];
            if(str_contains($sql,'FROM usoc_financing_case')){
                ck($args===[42]);
                return [['UUID_STUDENT_INVOICE'=>'11111111-2222-4333-8444-555555555555','IDPAG'=>73,
                    'UUID_ENTITY_INVOICE'=>$this->invoice?'22222222-2222-4222-8222-222222222222':null]];
            }
            if(str_contains($sql,'NOT EXISTS'))return $this->prior?[['RESOURCE_ID'=>'prior']]:[];
            throw new LogicException('Unexpected fixture query '.$sql);
        });
    }
}
foreach(['SIF_ENV=development','SIF_AEAT_ENABLED=0','SIF_FISCAL_QR_ENABLED=0','SIF_MANUAL_LINKED_DEV_RELEASE_ENABLED=1',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV=1','SIF_REDSYS_COURSE_CUTOVER_ENABLED=1','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1',
    'SIF_MANUAL_SPECIALIST_WORKSPACE_WRITE_ENABLED=1'] as $setting)putenv($setting);
$cfg=['env'=>'development','aeat'=>['send_enabled'=>false],'documents'=>['fiscal_qr_enabled'=>false],
    'student_economics'=>['full_read_roles'=>['72']],'payments'=>['write_roles'=>['72']],
    'usoc'=>['manage_roles'=>['72']],'invoice_issue'=>['write_roles'=>['72']]];
$actor=['actor_id'=>'actor','roles'=>['72']];
$db=new Fac044ReviewDb();$native=new \Prisma\Sif\Service\ManualWorkspaceSpecialistCommand();
$runtime=\Prisma\Sif\Service\ManualLinkedRuntime::class;
ck(!$native->canReviewUndispatchedUsocEntity($db,$cfg,$actor,$id,42));
try{$runtime::fac044EntityIssue($cfg,$db,$actor,static fn()=>throw new LogicException('Must not execute'));throw new LogicException('Missing FAC044 grant accepted');}
catch(DomainException){ck(true);}
ck(!$runtime::active(null,true));
// Inject only the request-local state in this fixture: live INTRA ACL
// admission must still be verified on actual DEV, not simulated here.
$scope=new ReflectionProperty($runtime,'scope');$write=new ReflectionProperty($runtime,'write');
$scope->setValue(null,'SPECIALIST');$write->setValue(null,true);
try{
    ck($native->canReviewUndispatchedUsocEntity($db,$cfg,$actor,$id,42)&&!$db->held);
    foreach(['busy','journal','invoice','prior'] as $problem){
        $db->$problem=true;
        ck(!$native->canReviewUndispatchedUsocEntity($db,$cfg,$actor,$id,42)&&!$db->held);
        $db->$problem=false;
    }
    $db->error=true;
    try{$native->canReviewUndispatchedUsocEntity($db,$cfg,$actor,$id,42);throw new LogicException('Expected verification failure');}
    catch(RuntimeException $e){ck($e->getMessage()==='fixture read failure'&&!$db->held);}
}finally{$scope->setValue(null,null);$write->setValue(null,false);}
ck(!$runtime::active(null,true));
ck(substr_count($source,'ManualLinkedRuntime::fac044EntityIssue(')===4
    &&str_contains($source,"$". "undispatched?'REVIEW_REQUIRED':'OUTCOME_UNCERTAIN'"));
$runtimeSource=file_get_contents(dirname(__DIR__).'/src/Service/ManualLinkedRuntime.php');
$facScope=substr($runtimeSource,strpos($runtimeSource,'public static function fac044EntityIssue'),strpos($runtimeSource,'/** Must be called only after verification')-strpos($runtimeSource,'public static function fac044EntityIssue'));
ck(str_contains($facScope,'PendingRefundRuntimeOwner::economicIdentity($identity)')
    &&str_contains($facScope,"self::begin($"."config,$"."db,$"."actor,'SPECIALIST',true)")
    &&str_contains($facScope,'finally{self::$scope=null;self::$write=false;self::$devOperator=null;}'));
echo "FAC044 USOC native entity invoice: $n assertions PASS (command, scoped fiscal ACK and original mail reservation continuation; no fiscal issuance or mail)\n";
