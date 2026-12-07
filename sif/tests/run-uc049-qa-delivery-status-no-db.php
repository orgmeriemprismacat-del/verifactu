<?php

declare(strict_types=1);

namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException {
        public static function validation(string $s): self { return new self($s,422); }
        public static function conflict(string $s): self { return new self($s,409); }
        public static function unavailable(string $s): self { return new self($s,503); }
        public static function forbidden(string $s): self { return new self($s,403); }
        public static function notFound(string $s): self { return new self($s,404); }
    }
}
namespace Prisma\Sif\Service {
    use Prisma\Sif\Exception\SifException;
    final class Uc049InvoiceEmailPreflight {
        public static function assertInternalFullReader(array $a): void {
            if (($a['invoice_scope_source']??null)!=='INTERNAL_ROLE'
                || ($a['invoice_scope']['projection']??null)!=='FULL'
                || ($a['invoice_scope']['all']??null)!==true
                || !in_array($a['invoice_scope_role']??'', $a['roles']??[], true)) {
                throw SifException::forbidden('Invalid role');
            }
        }
    }
}
namespace Prisma\Sif\Repository {
    final class NotificationOutboxRepository {
        public ?array $row=null;
        public function findByIdempotencyKey(\PDO $db,string $key):?array {
            throw new \RuntimeException('Separate outbox reads can race with delivery');
        }
    }
}
namespace {
    require dirname(__DIR__).'/src/Service/Uc049InvoiceMailScope.php';
    require dirname(__DIR__).'/src/Service/Uc049QaDeliveryStatusService.php';
    use Prisma\Sif\Service\Uc049QaDeliveryStatusService;
    use Prisma\Sif\Repository\NotificationOutboxRepository;
    use Prisma\Sif\Exception\SifException;
    final class Uc049StatusFakePdo extends PDO {
        public bool $tx=false,$executeOk=true,$prepareOk=true;
        public int $mode=PDO::ERRMODE_EXCEPTION;
        public int $queries=0;
        public ?array $row=null;
        public array $attempts=[],$snapshotOverrides=[];
        public bool $duplicate=false;
        public ?string $sqlState='00000';
        public string $expectedKey='UC049|DEV_QA|12345678-1234-4234-8234-123456789012';
        public ?\Closure $afterExecute=null;
        public function __construct() {}
        public function inTransaction():bool{return $this->tx;}
        public function getAttribute(int $attribute):mixed{return $attribute===PDO::ATTR_ERRMODE?$this->mode:null;}
        public function prepare(string $query,array $options=[]):PDOStatement|false {
            ++$this->queries;
            if (!str_starts_with($query,'SELECT o.*')
                || !str_contains($query,'FROM notification_outbox o')
                || !str_contains($query,'LEFT JOIN notification_delivery_attempt a')
                || !str_contains($query,'previous_attempt.ATTEMPT_NO < a.ATTEMPT_NO')
                || !str_contains($query,"previous_attempt.STATUS IN ('SENDING', 'SENT')")
                || !str_contains($query,'WHERE o.IDEMPOTENCY_KEY = ?')
                || preg_match('/\b(?:UPDATE|INSERT|DELETE|LOCK|START|COMMIT)\b/i',$query)) {
                throw new RuntimeException('Expected one read-only delivery snapshot');
            }
            return $this->prepareOk?new Uc049StatusFakeStatement($this):false;
        }
    }
    final class Uc049StatusFakeStatement extends PDOStatement {
        private array $snapshot=[];
        public function __construct(private Uc049StatusFakePdo $db) {}
        public function execute(?array $params=null):bool {
            if(count($params??[])!==1||$params[0]!==$this->db->expectedKey)throw new RuntimeException('Wrong command scope');
            // Capture both tables at execution, as one InnoDB SELECT does.
            // A simulated concurrent worker may change live data afterwards.
            $this->snapshot=[];
            if($this->db->row!==null){
                $attempts=$this->db->attempts;
                usort($attempts,static fn(array $a,array $b):int=>(int)$b['ATTEMPT_NO']<=>(int)$a['ATTEMPT_NO']);
                $latest=$attempts[0]??null;
                $invalid=0;$unsafe=0;
                foreach($attempts as $attempt){
                    if(($attempt['CHANNEL']??null)!=='SMTP'
                        ||!in_array($attempt['STATUS']??null,['SENDING','SENT','FAILED'],true)
                        ||(int)($attempt['ATTEMPT_NO']??0)<1){++$invalid;}
                    if($latest!==null&&(int)$attempt['ATTEMPT_NO']<(int)$latest['ATTEMPT_NO']
                        &&in_array($attempt['STATUS']??null,['SENDING','SENT'],true)){++$unsafe;}
                }
                $row=$this->db->row+[
                    'QA_ATTEMPT_NO'=>$latest['ATTEMPT_NO']??null,
                    'QA_ATTEMPT_STATUS'=>$latest['STATUS']??null,
                    'QA_ATTEMPT_CHANNEL'=>$latest['CHANNEL']??null,
                    'QA_PROVIDER_REF'=>$latest['PROVIDER_REF']??null,
                    'QA_INVALID_ATTEMPT_COUNT'=>(string)$invalid,
                    'QA_EARLIER_UNSAFE_COUNT'=>(string)$unsafe,
                ];
                $row=array_replace($row,$this->db->snapshotOverrides);
                $this->snapshot=[$row];
                if($this->db->duplicate)$this->snapshot[]=$row;
            }
            if($this->db->afterExecute!==null)($this->db->afterExecute)($this->db);
            return $this->db->executeOk;
        }
        public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {
            if($mode!==PDO::FETCH_ASSOC)throw new RuntimeException('Unexpected fetch mode');
            return $this->snapshot;
        }
        public function errorCode():?string{return $this->db->sqlState;}
    }
    $command='12345678-1234-4234-8234-123456789012';
    $invoice='11111111-2222-4333-8444-555555555555';
    $notification='aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
    $actor=['actor_id'=>'secretaria-qa','roles'=>['FACTURACIO'], 'request_id'=>'ffffffff-ffff-4fff-8fff-ffffffffffff',
        'source_channel'=>'INTERNAL_API','invoice_scope_source'=>'INTERNAL_ROLE','invoice_scope_role'=>'FACTURACIO',
        'invoice_scope'=>['all'=>true,'projection'=>'FULL']];
    $payload=['actor_sha256'=>hash('sha256',$actor['actor_id']),'command_id'=>$command,'document_id'=>12,
        'document_sha256'=>str_repeat('b',64),'fiscal_contact_evidence'=>'NO_OPERATOR_CONFIRMATION_RECORD',
        'invoice_uuid'=>$invoice,'purpose'=>'DEV_QA_REDIRECT_ONLY','relation_scope'=>'SINGLE_ENROLLMENT_UNVERIFIED'];
    $row=['UUID_NOTIFICATION'=>$notification,'IDEMPOTENCY_KEY'=>'UC049|DEV_QA|'.$command,
        'CORRELATION_ID'=>'UC049|DEV_QA|'.$command,'TEMPLATE_CODE'=>'UC049_DEV_INVOICE_QA',
        'TEMPLATE_VERSION'=>'v1','RECIPIENT_TYPE'=>'FISCAL_CONTACT_QA','UUID_FACTURA'=>$invoice,
        'UUID_PAYMENT'=>null,'RECIPIENT_HASH'=>str_repeat('c',64),'PAYLOAD_JSON'=>json_encode($payload,JSON_THROW_ON_ERROR),
        'STATUS'=>'PENDING'];
    $attempt=['ATTEMPT_NO'=>'1','STATUS'=>'SENT','CHANNEL'=>'SMTP','PROVIDER_REF'=>'<test@mail.invalid>'];
    $db=new Uc049StatusFakePdo();$repo=new NotificationOutboxRepository();$repo->row=$row;
    $db->row=&$repo->row;
    $service=new Uc049QaDeliveryStatusService($repo);putenv('SIF_ENV=development');
    $passed=0;$failed=0;
    $check=static function(callable $f,int $expected,string $label,?string $status=null)use(&$passed,&$failed):void{
        try{$o=$f();$code=200;$ok=$status===null||($o['status']??null)===$status;
            if($status==='SENT')$ok=$ok&&($o['smtp_accepted']??null)===true;
            if($status!=='SENT'&&$status!==null)$ok=$ok&&($o['smtp_accepted']??null)===false;
        }catch(SifException $e){$code=$e->getCode();$ok=true;}catch(\Throwable $e){$code=0;$ok=false;}
        if($code===$expected&&$ok){++$passed;echo "PASS $label\n";}else{++$failed;echo "FAIL $label (code=$code)\n";}
    };
    $call=static fn()=> $service->read($db,$actor,$command);
    $check($call,200,'pending no attempt','PENDING');
    $check(static function()use($db){if($db->queries!==1)throw new RuntimeException('Mixed reads');return [];},200,
        'outbox and ledger use one SELECT');
    $db->afterExecute=static function(Uc049StatusFakePdo $pdo)use($attempt):void{
        $pdo->row['STATUS']='SENDING';
        $pdo->attempts=[array_replace($attempt,['STATUS'=>'SENDING','PROVIDER_REF'=>null])];
    };
    $check($call,200,'concurrent worker commit cannot mix old outbox and new attempt','PENDING');
    $db->afterExecute=null;
    $check($call,200,'next observation sees committed worker state','AMBIGUOUS_REVIEW');
    $repo->row['STATUS']='SENT';$db->attempts=[$attempt];
    $check($call,200,'SENT requires accepted attempt','SENT');
    $db->attempts=[];$check($call,409,'SENT without attempt denied');
    $db->attempts=[array_replace($attempt,['PROVIDER_REF'=>null])];$check($call,409,'SENT without provider ref denied');
    $db->attempts=[array_replace($attempt,['STATUS'=>'SENDING'])];$check($call,409,'SENT while attempt SENDING denied');
    $repo->row['STATUS']='SENDING';$check($call,200,'ambiguous in-flight does not assert delivery','AMBIGUOUS_REVIEW');
    $db->attempts=[$attempt];$check($call,409,'in-flight with accepted attempt inconsistent');
    $repo->row['STATUS']='FAILED';$db->attempts=[array_replace($attempt,['STATUS'=>'FAILED'])];
    $check($call,200,'failure is not delivery','FAILED_REVIEW');
    $repo->row['STATUS']='CANCELLED';$check($call,200,'cancellation is not delivery','CANCELLED');
    $repo->row['STATUS']='PENDING';$db->attempts=[array_replace($attempt,['STATUS'=>'SENDING'])];$check($call,409,'pending while sending denied');
    $db->attempts=[$attempt];$check($call,409,'pending despite SMTP acceptance denied');
    $repo->row['STATUS']='CANCELLED';$db->attempts=[array_replace($attempt,['STATUS'=>'SENDING'])];
    $check($call,409,'cancelled despite in-flight SMTP denied');
    $db->attempts=[$attempt];$check($call,409,'cancelled despite accepted SMTP denied');
    $repo->row['STATUS']='FAILED';$db->attempts=[array_replace($attempt,['STATUS'=>'SENDING'])];
    $check($call,409,'failed despite in-flight SMTP denied');
    $db->attempts=[$attempt];$check($call,409,'failed despite accepted SMTP denied');
    foreach(['PENDING','FAILED','CANCELLED','SENDING','SENT'] as $outboxStatus){
        $repo->row['STATUS']=$outboxStatus;
        $latestStatus=match($outboxStatus){'SENDING'=>'SENDING','SENT'=>'SENT',default=>'FAILED'};
        foreach(['SENDING','SENT'] as $olderStatus){
            $db->attempts=[
                array_replace($attempt,['ATTEMPT_NO'=>'3','STATUS'=>$latestStatus]),
                array_replace($attempt,['ATTEMPT_NO'=>'2','STATUS'=>'FAILED','PROVIDER_REF'=>null]),
                array_replace($attempt,['ATTEMPT_NO'=>'1','STATUS'=>$olderStatus]),
            ];
            $check($call,409,$outboxStatus.' cannot hide older '.$olderStatus.' beyond last two attempts');
        }
    }
    $repo->row['STATUS']='SENT';
    $db->attempts=[
        array_replace($attempt,['ATTEMPT_NO'=>'3']),
        array_replace($attempt,['ATTEMPT_NO'=>'2','STATUS'=>'FAILED','PROVIDER_REF'=>null]),
        array_replace($attempt,['ATTEMPT_NO'=>'1','STATUS'=>'FAILED','PROVIDER_REF'=>null]),
    ];
    $check($call,200,'confirmed send after known failures remains readable','SENT');
    $db->attempts[2]['CHANNEL']='WEBHOOK';
    $check($call,409,'earlier non-SMTP history denied');
    $db->attempts[2]['CHANNEL']='SMTP';$db->attempts[2]['STATUS']='UNKNOWN';
    $check($call,409,'earlier invalid status denied');
    $db->attempts=[];
    $repo->row['STATUS']='UNKNOWN';$check($call,409,'unrecognized state denied');
    $repo->row=$row;
    $repo->row['PAYLOAD_JSON']='{';$check($call,409,'malformed payload denied');
    $repo->row=$row;
    $repo->row['PAYLOAD_JSON']=json_encode($payload+['unexpected'=>1]);$check($call,403,'extra payload denied');
    $repo->row=$row;
    $repo->row['PAYLOAD_JSON']=json_encode(array_replace($payload,['actor_sha256'=>str_repeat('e',64)]));
    $check($call,403,'different actor denied');
    $repo->row=$row;
    $repo->row['RECIPIENT_HASH']='bad';$check($call,403,'invalid recipient hash denied');
    $repo->row=$row;
    $repo->row['TEMPLATE_CODE']='COURSE_PAYMENT_CONFIRMED';$check($call,403,'other template denied');
    $repo->row=$row;
    $repo->row['UUID_FACTURA']='deadbeef';$check($call,403,'invoice drift denied');
    $repo->row=$row;
    $repo->row['UUID_PAYMENT']='fake';$check($call,403,'payment notification denied');
    $repo->row=$row;
    $repo->row['UUID_PAYMENT']='0';$check($call,403,'zero-string payment reference denied');
    $repo->row=$row;
    $repo->row['UUID_FACTURA']='0';
    $repo->row['PAYLOAD_JSON']=json_encode(array_replace($payload,['invoice_uuid'=>'0']));
    $check($call,403,'malformed invoice identity denied');
    $repo->row=$row;
    $repo->row['PAYLOAD_JSON']=json_encode(array_replace($payload,['relation_scope'=>'PUBLIC']));
    $check($call,403,'unrecognized fiscal scope denied');
    $repo->row=$row;
    $repo->row['PAYLOAD_JSON']=json_encode(array_replace($payload,['fiscal_contact_evidence'=>'MAILBOX_PROVEN']));
    $check($call,403,'invented mailbox evidence denied');
    $repo->row=$row;
    $repo->row['STATUS']='PENDING';$db->tx=true;$check($call,409,'open transaction denied');$db->tx=false;
    $db->mode=PDO::ERRMODE_SILENT;$check($call,409,'silent PDO denied');$db->mode=PDO::ERRMODE_EXCEPTION;
    $db->prepareOk=false;$check($call,503,'PDO prepare false denied');$db->prepareOk=true;
    $db->executeOk=false;$check($call,503,'PDO execute false denied');$db->executeOk=true;
    $db->sqlState='HY000';$check($call,503,'failed SQL fetch is not an empty ledger');$db->sqlState='00000';
    $db->duplicate=true;$check($call,409,'non-unique joined snapshot denied');$db->duplicate=false;
    foreach(['QA_INVALID_ATTEMPT_COUNT','QA_EARLIER_UNSAFE_COUNT'] as $field){
        foreach([null,false,'','-1','0.0'] as $invalidCount){
            $db->snapshotOverrides=[$field=>$invalidCount];
            $check($call,503,'invalid history count '.$field.' '.json_encode($invalidCount));
        }
    }
    $db->snapshotOverrides=[];
    $repo->row=null;$check($call,404,'missing command denied');$repo->row=$row;
    $check(static fn()=> $service->read($db,array_replace($actor,['source_channel'=>'BROWSER']),$command),403,'unsigned actor denied');
    $check(static fn()=> $service->read($db,array_replace($actor,['invoice_scope'=>['all'=>true,'projection'=>'MINIMAL']]),$command),403,'partial role denied');
    $check(static fn()=> $service->read($db,$actor,'invalid'),422,'invalid command denied');
    putenv('SIF_ENV=production');$check($call,503,'production denied for QA');
    $fiscalService=new Uc049QaDeliveryStatusService($repo,'CONFIRMED_FISCAL_CONTACT');
    $fiscalPayload=array_replace($payload,[
        'purpose'=>'CONFIRMED_FISCAL_CONTACT',
        'fiscal_contact_evidence'=>'UC069_OPERATOR_SNAPSHOT_CONFIRMED',
    ]);
    $fiscalRow=array_replace($row,[
        'IDEMPOTENCY_KEY'=>'UC049|FISCAL_CONTACT|'.$command,
        'CORRELATION_ID'=>'UC049|FISCAL_CONTACT|'.$command,
        'TEMPLATE_CODE'=>'UC049_FISCAL_INVOICE',
        'RECIPIENT_TYPE'=>'FISCAL_CONTACT',
        'PAYLOAD_JSON'=>json_encode($fiscalPayload,JSON_THROW_ON_ERROR),
    ]);
    $db->expectedKey='UC049|FISCAL_CONTACT|'.$command;
    $repo->row=$fiscalRow;$db->attempts=[];
    $fiscalCall=static fn()=> $fiscalService->read($db,$actor,$command);
    foreach(['development','test','preproduction','production'] as $environment){
        putenv('SIF_ENV='.$environment);
        putenv('SIF_NOTIFICATION_SMTP_ENABLED=0');
        putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=0');
        $check($fiscalCall,200,$environment.' fiscal status does not depend on SMTP activation','PENDING');
    }
    $check(static function()use($fiscalCall){
        $r=$fiscalCall();
        if(($r['recipient_scope']??null)!=='CONFIRMED_FISCAL_CONTACT'
            ||($r['real_recipient_authorized']??null)!==true)throw new RuntimeException('Wrong fiscal scope');
        return $r;
    },200,'fiscal response preserves confirmed recipient scope');
    $repo->row['PAYLOAD_JSON']=json_encode(array_replace($fiscalPayload,
        ['fiscal_contact_evidence'=>'NO_OPERATOR_CONFIRMATION_RECORD']));
    $check($fiscalCall,403,'fiscal status rejects missing contact confirmation');
    $repo->row=$fiscalRow;
    $repo->row['PAYLOAD_JSON']=json_encode(array_replace($fiscalPayload,['purpose'=>'DEV_QA_REDIRECT_ONLY']));
    $check($fiscalCall,403,'fiscal status rejects QA payload');
    $repo->row=$row;
    $check($fiscalCall,403,'fiscal status cannot read QA row with same command identifier');
    $repo->row=$fiscalRow;putenv('SIF_ENV=development');
    $db->expectedKey='UC049|DEV_QA|'.$command;
    $check($call,403,'QA status cannot read fiscal row with same command identifier');
    $db->expectedKey='UC049|FISCAL_CONTACT|'.$command;
    $repo->row['STATUS']='SENT';$db->attempts=[$attempt];
    $check($fiscalCall,200,'fiscal SENT requires the same durable acknowledgement','SENT');
    $db->attempts=[];
    $check($fiscalCall,409,'fiscal SENT without acknowledgement denied');
    $repo->row=$fiscalRow;
    $db->attempts=[array_replace($attempt,['ATTEMPT_NO'=>'1','STATUS'=>'SENDING']),
        array_replace($attempt,['ATTEMPT_NO'=>'2','STATUS'=>'FAILED'])];
    $check($fiscalCall,409,'fiscal pending cannot hide an earlier ambiguous attempt');
    putenv('SIF_ENV=unknown');
    $check($fiscalCall,503,'unknown fiscal environment denied');
    putenv('SIF_ENV');putenv('SIF_NOTIFICATION_SMTP_ENABLED');putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION');
    echo "UC049 QA delivery status: $passed PASS / $failed FAIL (no SMTP/MySQL)\n";
    exit($failed===0?0:1);
}

