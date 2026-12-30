<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoicePaymentLinkService;
use Prisma\Sif\Service\Uc004IssuedResultStatus;

// Read-only PDO fixture: tests the real result projection and SQL error
// boundary, not the live MySQL, SMTP or publication path.
final class ResultCustodyDb extends PDO
{
    public array $queries=[];
    public function __construct(public array $fixtures,public array $errors=[]) {}
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        if(!str_starts_with($query,'SELECT ')||str_contains($query,'FOR UPDATE'))throw new LogicException('Unexpected non-read-only status query');
        $this->queries[]=$query;
        if(!preg_match('/FROM ([a-z_]+)\b/',$query,$m))throw new LogicException('Unrecognized query');
        $table=$m[1];
        return new ResultCustodyStatement($this->fixtures[$table]??[],$this->errors[$table]??'00000');
    }
}
final class ResultCustodyStatement extends PDOStatement
{
    private array $args=[];
    public function __construct(private array $rows,private string $state){}
    public function execute(?array $params=null):bool{$this->args=$params??[];return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array
    {
        if(isset($this->rows['primary']))return str_ends_with($this->args[0],'|PRIMARY')?$this->rows['primary']:$this->rows['copy'];
        return $this->rows;
    }
    public function errorCode():?string{return $this->state;}
    public function closeCursor():bool{return true;}
}
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
putenv('SIF_ENV=development');
$uuid='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
$primary='aaaaaaaa-bbbb-cccc-dddd-111111111111';$copy='aaaaaaaa-bbbb-cccc-dddd-222222222222';
$decision=['mode'=>'UC004_DIRECT','choice'=>['destination'=>'CONTACT'],'destination'=>'CONTACT','primary'=>$primary,'copy'=>$copy];
$row=static fn($kind,$notice,$state,$next)=>['UUID_NOTIFICATION'=>$notice,'IDEMPOTENCY_KEY'=>'MANUAL_LINKED_MAIL|'.$uuid.'|'.$kind,'UUID_FACTURA'=>$uuid,
    'TEMPLATE_CODE'=>'UC004_DIRECT_INVOICE_'.$kind,'STATUS'=>$state,'NEXT_ATTEMPT_AT'=>$next];
$future=(new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->modify('+2 minutes')->format('Y-m-d H:i:s.u');
$past=(new DateTimeImmutable('now',new DateTimeZone('Europe/Madrid')))->modify('-2 minutes')->format('Y-m-d H:i:s.u');
$fixtures=['sif_audit_event'=>[['CHANGESET_JSON'=>json_encode($decision)]],
    'notification_outbox'=>['primary'=>[$row('PRIMARY',$primary,'PENDING',$future)],'copy'=>[$row('COPY',$copy,'SENT',null)]],
    'invoice_payment_link'=>[],'invoice_payment_link_event'=>[]];
$invoice=['UUID_FACTURA'=>$uuid,'ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PENDING','TOTAL'=>'154.00'];
$read=static fn(array $f,array $errors=[])=>(new Uc004IssuedResultStatus())->read(new ResultCustodyDb($f,$errors),$invoice);
$r=$read($fixtures);
check($r['invoice_payment_link']['state']==='NOT_CREATED','no link or history is genuinely unpublished');
check($r['mail_delivery']['primary_status']==='PENDING'&&$r['mail_delivery']['copy_status']==='SENT','primary and archive are independent');
check($r['mail_delivery']['primary_queue_state']==='DEFERRED'&&str_starts_with($r['mail_delivery']['primary_next_attempt_at'],substr($future,0,10).'T'),'Madrid deferred schedule is exposed');
check(!isset($r['mail_delivery']['copy_next_attempt_at']),'terminal archive has no retry time');
$f=$fixtures;$f['invoice_payment_link_event']=[['ID'=>1]];check($read($f)['invoice_payment_link']['state']==='REVIEW_REQUIRED','deleted link with prior custody is not pending publication');
$f=$fixtures;$f['notification_outbox']['primary'][0]['NEXT_ATTEMPT_AT']=$past;check($read($f)['mail_delivery']['primary_queue_state']==='DUE','past schedule is due');
$f['notification_outbox']['primary'][0]['NEXT_ATTEMPT_AT']=null;check($read($f)['mail_delivery']['primary_queue_state']==='DUE','null schedule is due');
$f['notification_outbox']['primary'][0]['NEXT_ATTEMPT_AT']='2026-02-31 00:01:00';check($read($f)['mail_delivery']['primary_queue_state']==='UNKNOWN','invalid schedule is not due');
$f=$fixtures;$f['notification_outbox']['primary'][]=$f['notification_outbox']['primary'][0];$r=$read($f);check($r['mail_delivery']['primary_status']==='REVIEW_REQUIRED'&&!isset($r['mail_delivery']['primary_next_attempt_at']),'duplicate reservation cannot attest schedule');
$f=$fixtures;$f['notification_outbox']['primary'][0]['UUID_FACTURA']='wrong';$r=$read($f);check($r['mail_delivery']['primary_status']==='REVIEW_REQUIRED'&&!isset($r['mail_delivery']['primary_next_attempt_at']),'foreign reservation cannot expose schedule');
$f=$fixtures;foreach([null,'tomorrow','2026-02-31 00:00:00'] as $bad){$f['invoice_payment_link']=[['STATE'=>'ACTIVE','EXPIRES_AT'=>$bad]];check($read($f)['invoice_payment_link']['state']==='REVIEW_REQUIRED','malformed expiry is not a valid token');}
$f['invoice_payment_link']=[['STATE'=>'ACTIVE','EXPIRES_AT'=>gmdate('Y-m-d H:i:s',time()+60)]];check($read($f)['invoice_payment_link']['state']==='ACTIVE','valid future UTC expiry');
$f['invoice_payment_link']=[['STATE'=>'ACTIVE','EXPIRES_AT'=>gmdate('Y-m-d H:i:s',time()-60)]];check($read($f)['invoice_payment_link']['state']==='EXPIRED','valid past expiry');
check($read($fixtures,['invoice_payment_link'=>'HY000'])['invoice_payment_link']['state']==='REVIEW_REQUIRED','silent link fetch error cannot look unpublished');
check($read($fixtures,['invoice_payment_link_event'=>'HY000'])['invoice_payment_link']['state']==='REVIEW_REQUIRED','silent history fetch error cannot attest absence');
check($read($fixtures,['notification_outbox'=>'HY000'])['mail_delivery']['status']==='REVIEW_REQUIRED','silent outbox error cannot attest mail status');
try{InvoicePaymentLinkService::rows(new ResultCustodyDb([],['redsys_payment_intent'=>'HY000']),'SELECT UUID_INTENT FROM redsys_payment_intent',[]);throw new LogicException('bank read failure was not blocked');}
catch(SifException $e){check($e->getCode()===503,'shared custody reader stops on silent bank fetch failure');}
