<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\NotificationMailComposer;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\RecipientScopedReceiptEvidence;
use Prisma\Sif\Service\RecipientScopedReceiptContract;
use Prisma\Sif\Service\RecipientScopedReceiptNotificationService;
use Prisma\Sif\Service\SharedRecipientPaymentStatusService;

final class Uc088NoticeDb extends PDO
{
    public bool $active = true;
    public array $reads = [];
    public array $writes = [];
    public ?array $outbox = null;
    public array $intent;
    public array $request;
    public array $charges;
    public array $allocations;
    public array $originals;
    public array $funds;
    public array $notifications;
    public array $jobs;
    public array $signed;
    public array $documents = [];
    public function __construct(array $snapshot)
    {
        $this->intent = ['UUID_INTENT'=>UC088_NOTICE_INTENT,'DS_ORDER'=>UC088_NOTICE_ORDER,'IDPAG'=>'71',
            'SOURCE_TYPE'=>'PACK','SOURCE_ID'=>'5','EXPECTED_AMOUNT'=>'1.00','CURRENCY'=>'EUR',
            'TERMINAL'=>'1','STATUS'=>'PROCESSED','EXPIRES_AT'=>'2099-01-01 00:00:00',
            'SNAPSHOT_JSON'=>json_encode($snapshot,JSON_THROW_ON_ERROR)];
        $this->request = ['REQUEST_KEY'=>'UC088|NOTICE','UUID_OPERATION'=>$snapshot['operation']['uuid'],
            'REQUEST_SHA256'=>RecipientScopedReceiptContract::fromIntent($this->intent)['request_sha256'],
            'UUID_INTENT'=>UC088_NOTICE_INTENT,'DS_ORDER'=>UC088_NOTICE_ORDER,'IDPAG'=>'71',
            'SOURCE_TYPE'=>'PACK','RECIPIENT_KEY'=>'NIF:12345678Z','AMOUNT'=>'1.00','STATUS'=>'SETTLED',
            'UUID_PAYMENT'=>UC088_NOTICE_PAYMENT,'RESULT_JSON'=>json_encode(['ok'=>true,'uuid_payment'=>UC088_NOTICE_PAYMENT,
                'recipient_key'=>'NIF:12345678Z','selected_inscription_ids'=>[101]]),
            'SNAPSHOT_SHA256'=>(new PayloadIdempotencyValidator())->calculateHash($snapshot)];
        $this->charges = [['UUID_PAYMENT'=>UC088_NOTICE_PAYMENT,'DS_ORDER'=>UC088_NOTICE_ORDER,'IDPAG'=>'71',
            'METODE'=>'REDSYS','SOURCE_CHANNEL'=>'REDSYS','PROVIDER_REF'=>UC088_NOTICE_ORDER,
            'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','IMPORT'=>'1.00']];
        $this->allocations = [['UUID_FACTURA'=>UC088_NOTICE_INVOICE,'IMPORT_ASSIGNAT'=>'1.00',
            'TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','NUM_VISIBLE'=>'A2026/000001','ESTAT_FACTURA'=>'ISSUED','BILLING_NIF_CIF'=>'12345678Z']];
        $this->originals = [UC088_NOTICE_INVOICE=>[['PAYLOAD_JSON'=>json_encode(['billing'=>$snapshot['confirmed_billing']],JSON_THROW_ON_ERROR)]]];
        $this->funds = [['UUID_FACTURA'=>UC088_NOTICE_INVOICE,'IMPORT'=>'1.00','ID_INSC_DESTI'=>'101',
            'ID_FACTURA_LINIA'=>'1','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'101','OWNER_MOVEMENT'=>UC088_NOTICE_PAYMENT]];
        $this->notifications = [['ID'=>'8','DS_ORDER'=>UC088_NOTICE_ORDER,'IDPAG'=>'71','IMPORT'=>'1.00',
            'TERMINAL'=>'1','CURRENCY_CODE'=>'978','RESPONSE_CODE'=>'0000','STATUS'=>'VALIDATED','SIGNATURE_VALID'=>'1',
            'PAYLOAD_HASH'=>hash('sha256','bank')]];
        $this->jobs = [['UUID_INTENT'=>UC088_NOTICE_INTENT,'NOTIFICATION_ID'=>'8','STATUS'=>'PROCESSED',
            'UUID_PAYMENT'=>UC088_NOTICE_PAYMENT,'RESULT_JSON'=>json_encode(['ok'=>true,'uuid_payment'=>UC088_NOTICE_PAYMENT])]];
        $this->signed = [['PAYLOAD_HASH'=>hash('sha256','bank'),'IMPORT'=>'1.00','RESPONSE_CODE'=>'0000','STATUS'=>'CAPTURED']];
    }
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query,array $options=[]): PDOStatement|false { return new Uc088NoticeStatement($this,$query); }
}
final class Uc088NoticeStatement extends PDOStatement
{
    private array $rows=[];
    public function __construct(private Uc088NoticeDb $db,private string $sql) {}
    public function execute(?array $params=null): bool
    {
        $p=$params??[];
        if (str_contains($this->sql,'INSERT INTO notification_outbox')) {
            $this->db->writes[]=$this->sql;
            $this->db->outbox=array_combine(['UUID_NOTIFICATION','IDEMPOTENCY_KEY','TEMPLATE_CODE','TEMPLATE_VERSION',
                'RECIPIENT_TYPE','RECIPIENT_HASH','PAYLOAD_JSON','UUID_FACTURA','UUID_PAYMENT','CORRELATION_ID'],$p);
            $this->db->outbox['STATUS']='PENDING';$this->rows=[];return true;
        }
        if (!str_starts_with(ltrim($this->sql),'SELECT ')) throw new LogicException('Unexpected business write');
        $this->db->reads[]=$this->sql;
        $this->rows=match(true) {
            str_contains($this->sql,'FROM notification_outbox')=>$this->db->outbox===null?[]:[$this->db->outbox],
            str_contains($this->sql,'FROM redsys_payment_intent')=>[$this->db->intent],
            str_contains($this->sql,'FROM shared_recipient_payment_request')=>[$this->db->request],
            str_contains($this->sql,'FROM payment_transaction')=>$this->db->charges,
            str_contains($this->sql,'FROM payment_allocation')=>$this->db->allocations,
            str_contains($this->sql,'FROM factura_registres')=>$this->db->originals[$p[0]]??[],
            str_contains($this->sql,'FROM enrollment_fund_movement')=>$this->db->funds,
            str_contains($this->sql,'FROM factura_documents')=>$this->db->documents[$p[0]]??[],
            str_contains($this->sql,'FROM redsys_notifications')=>$this->db->notifications,
            str_contains($this->sql,'FROM redsys_callback_queue')=>$this->db->jobs,
            str_contains($this->sql,'FROM redsys_signed_callback_evidence')=>$this->db->signed,
            default=>throw new LogicException('Unrecognized scoped receipt query'),
        };
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return $this->rows;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {return $this->rows[0]??false;}
}
const UC088_NOTICE_INTENT='11111111-1111-4111-8111-111111111111';
const UC088_NOTICE_PAYMENT='22222222-2222-4222-8222-222222222222';
const UC088_NOTICE_INVOICE='33333333-3333-4333-8333-333333333333';
const UC088_NOTICE_ORDER='1234AA567890';
$snapshot=['recipient_scoped_protocol'=>'UC088_V1','operation'=>['uuid'=>'44444444-4444-4444-8444-444444444444'],
    'pack'=>['ID_PACK'=>5],
    'payment'=>['idpag'=>71,'amount'=>'1.00'],'recipient_payment_scope'=>['idpag'=>71,'recipient_key'=>'NIF:12345678Z','inscription_ids'=>[101],'receipt_amount'=>'1.00'],
    'confirmed_billing'=>['nif'=>'12345678Z','id_type'=>'NIF','country'=>'ES','name'=>'Receiver A','email'=>'receiver-a@example.test',
        'address'=>'Carrer de Prova 1','cp'=>'08001','city'=>'Barcelona','province'=>'Barcelona'],
    'declared_payer'=>['source'=>'PAY_CHECKOUT_DECLARED','name'=>'Payer A','document'=>'12345678Z'],
    'billing_confirmed_at'=>'2026-10-27T01:00:00Z',
    'scoped_receipt'=>['version'=>1,'request_key'=>'UC088|NOTICE','recipient_key'=>'NIF:12345678Z','selected_inscription_ids'=>[101],
        'expires_at'=>'2099-01-01 00:00:00',
        'scope_sha256'=>str_repeat('a',64),'allocations'=>[['id_insc'=>101,'uuid_line'=>'55555555-5555-4555-8555-555555555555','amount'=>'1.00']]],
    'items'=>[['inscription'=>['ID'=>101,'CORREU'=>'student-a@example.test']],['inscription'=>['ID'=>202,'CORREU'=>'other-receiver@example.test']]]];
$settled=['ok'=>true,'uuid_payment'=>UC088_NOTICE_PAYMENT,'recipient_key'=>'NIF:12345678Z','selected_inscription_ids'=>[101],
    'invoice_allocations'=>[['uuid_factura'=>UC088_NOTICE_INVOICE,'amount'=>'1.00']]];
$n=0;
$check=static function(bool $ok,string $why)use(&$n):void{if(!$ok)throw new RuntimeException($why);++$n;};
$deny=static function(callable $action,string $why)use($check):void{try{$action();}catch(SifException $e){$check(in_array($e->getCode(),[409,422],true),$why);return;}throw new RuntimeException('Expected rejection: '.$why);};
$db=new Uc088NoticeDb($snapshot);
$outbox=new RecipientScopedReceiptNotificationService();
$first=$outbox->enqueue($db,UC088_NOTICE_ORDER,$snapshot,$settled);
$check($first['idempotency_reused']===false,'first receipt creates one durable notice');
$again=$outbox->enqueue($db,UC088_NOTICE_ORDER,$snapshot,$settled);
$check($again['idempotency_reused']===true&&count($db->writes)===1,'replay reuses exact outbox without another insert');
$reordered=$settled;$reordered['invoice_allocations']=[['amount'=>'1.00','uuid_factura'=>UC088_NOTICE_INVOICE]];
$check($outbox->enqueue($db,UC088_NOTICE_ORDER,$snapshot,$reordered)['idempotency_reused']===true,
    'MySQL JSON object member order does not change allocation replay semantics');
$payload=json_decode($db->outbox['PAYLOAD_JSON'],true);
$check($db->outbox['RECIPIENT_HASH']===hash('sha256','receiver-a@example.test'),'mail recipient is frozen fiscal receiver email');
$check($payload['inscription_ids']===[101],'outbox never includes other receiver enrollment');
$check(!str_contains($db->outbox['PAYLOAD_JSON'],'other-receiver')&&!str_contains($db->outbox['PAYLOAD_JSON'],'receiver-a@'),'outbox stores recipient hash without plaintext addresses');
$check($db->outbox['UUID_FACTURA']===null,'multi-invoice receipt is not mislabelled as one document');
$check(count($payload['invoice_allocations'])===1,'outbox carries only actual receipt invoices');
$noTransaction=new Uc088NoticeDb($snapshot);$noTransaction->active=false;
$deny(fn()=>$outbox->enqueue($noTransaction,UC088_NOTICE_ORDER,$snapshot,$settled),'outbox requires fiscal transaction');
foreach(['reservation','snapshot','request_key','request_semantics','terminal','source_id','expiry','operation','saved_result','payment','allocation','recipient','missing_original','fund_scope','fund_amount','fund_owner','selected_missing','duplicated_charge']as$variant){
    $bad=new Uc088NoticeDb($snapshot);
    switch($variant){
        case'reservation':$bad->request['SNAPSHOT_SHA256']=str_repeat('a',64);break;
        case'snapshot':$changed=$snapshot;$changed['confirmed_billing']['email']='changed@example.test';$bad->intent['SNAPSHOT_JSON']=json_encode($changed);break;
        case'request_key':$bad->request['REQUEST_KEY']='another';break;
        case'request_semantics':$bad->request['REQUEST_SHA256']=str_repeat('b',64);break;
        case'terminal':$bad->intent['TERMINAL']='2';break;
        case'source_id':$bad->intent['SOURCE_ID']='6';break;
        case'expiry':$bad->intent['EXPIRES_AT']='2099-01-02 00:00:00';break;
        case'operation':$bad->request['UUID_OPERATION']=UC088_NOTICE_INVOICE;break;
        case'saved_result':$bad->request['RESULT_JSON']='{}';break;
        case'payment':$bad->charges[0]['IMPORT']='2.00';break;
        case'allocation':$bad->allocations[0]['IMPORT_ASSIGNAT']='0.99';break;
        case'recipient':$bad->allocations[0]['BILLING_NIF_CIF']='87654321X';break;
        case'missing_original':$bad->originals=[];break;
        case'fund_scope':$bad->funds[0]['ID_INSC_DESTI']='202';break;
        case'fund_amount':$bad->funds[0]['IMPORT']='0.99';break;
        case'fund_owner':$bad->funds[0]['OWNER_MOVEMENT']=null;break;
        case'selected_missing':$bad->funds=[];break;
        case'duplicated_charge':$bad->charges[]=$bad->charges[0];break;
    }
    $deny(fn()=>$outbox->enqueue($bad,UC088_NOTICE_ORDER,$snapshot,$settled),'reject inconsistent scoped receipt: '.$variant);
    $check($bad->writes===[],'inconsistent '.$variant.' causes no outbox writes');
}
$status=new SharedRecipientPaymentStatusService();
$current=$status->status($db,UC088_NOTICE_ORDER,71,UC088_NOTICE_INTENT,'PACK');
$check($current['status']==='CONFIRMED'&&$current['invoice_count']===1,'status confirms reconciled receipt');
$check($current['receipt_amount']==='1.00'&&$current['document_status']==='PENDING','payment success is independent of pending PDF');
$check(count($db->writes)===1,'status performs no writes');
foreach(['QUEUED','PROCESSING','RETRY','ABSENT']as$queueState){
    $recovering=new Uc088NoticeDb($snapshot);$recovering->intent['STATUS']='PENDING';
    if($queueState==='ABSENT')$recovering->jobs=[];
    else{$recovering->jobs[0]['STATUS']=$queueState;$recovering->jobs[0]['UUID_PAYMENT']=null;$recovering->jobs[0]['RESULT_JSON']=null;}
    $recovered=$status->status($recovering,UC088_NOTICE_ORDER,71,UC088_NOTICE_INTENT,'PACK');
    $check($recovered['status']==='CONFIRMED'&&$recovered['projection_status']==='PENDING',
        'committed receipt remains confirmed while postcommit queue is '.$queueState);
}
foreach(['signed_missing','signed_changed','signed_invalid_hash','queue_wrong','scope_wrong','payment_wrong']as$variant){
    $bad=new Uc088NoticeDb($snapshot);
    switch($variant){case'signed_missing':$bad->signed=[];break;case'signed_changed':$bad->signed[0]['PAYLOAD_HASH']=str_repeat('b',64);break;
        case'signed_invalid_hash':$bad->signed[0]['PAYLOAD_HASH']='invalid';$bad->notifications[0]['PAYLOAD_HASH']='invalid';break;
        case'queue_wrong':$bad->jobs[0]['UUID_PAYMENT']=UC088_NOTICE_INVOICE;break;case'scope_wrong':$bad->funds[0]['ID_INSC_DESTI']='202';break;
        case'payment_wrong':$bad->charges[0]['PROVIDER_REF']='different';break;}
    $check($status->status($bad,UC088_NOTICE_ORDER,71,UC088_NOTICE_INTENT,'PACK')['status']==='REVIEW','status refuses contradictory '.$variant);
}
$pending=new Uc088NoticeDb($snapshot);$pending->notifications=[];$pending->signed=[];$pending->jobs=[];$pending->charges=[];
$pending->intent['STATUS']='PENDING';$pending->request['STATUS']='PENDING';$pending->request['UUID_PAYMENT']=null;$pending->request['RESULT_JSON']=null;
$state=$status->status($pending,UC088_NOTICE_ORDER,71,UC088_NOTICE_INTENT,'PACK');
$check($state['status']==='PENDING'&&$state['receipt_amount']==='1.00','pending preserves requested amount and no false confirmation');
$declined=new Uc088NoticeDb($snapshot);$declined->charges=[];$declined->jobs=[];$declined->request['STATUS']='PENDING';
$declined->request['UUID_PAYMENT']=null;$declined->request['RESULT_JSON']=null;
$declined->intent['STATUS']='PENDING';$declined->notifications[0]['STATUS']='ERROR';$declined->notifications[0]['RESPONSE_CODE']='0180';$declined->signed[0]['RESPONSE_CODE']='0180';
$check($status->status($declined,UC088_NOTICE_ORDER,71,UC088_NOTICE_INTENT,'PACK')['status']==='REJECTED','signed rejected receipt is displayed without retry or mutation');
$wrongSelector=false;try{$status->status($db,UC088_NOTICE_ORDER,72,UC088_NOTICE_INTENT,'PACK');}catch(SifException$e){$wrongSelector=$e->getCode()===404;}
$check($wrongSelector,'another IDPAG cannot query this receipt');
$mail=(new NotificationMailComposer())->prepare($db,$db,$db->outbox,'/missing/document/root');
$check($mail['ready']===false&&$mail['reason']==='WAIT_DOCUMENT','mail waits for own fiscal PDF without SMTP');
$check(!array_key_exists('to',$mail),'pending document response reveals no recipient email');
$forged=$db->outbox;$forged['RECIPIENT_HASH']=hash('sha256','other-receiver@example.test');
$refused=false;try{(new NotificationMailComposer())->prepare($db,$db,$forged,'/missing');}catch(RuntimeException){$refused=true;}
$check($refused,'composer cannot redirect committed receipt to another email');
$temporary=dirname(__DIR__,3).'/work/uc088-notification-'.bin2hex(random_bytes(8));
if(!mkdir($temporary,0700,true))throw new RuntimeException('Cannot create isolated document fixture');
try{
    $bytes="%PDF-1.4\nSynthetic scoped custody fixture\n%%EOF\n";
    file_put_contents($temporary.'/scoped.pdf',$bytes);
    $db->documents[UC088_NOTICE_INVOICE]=[['ID'=>'1','PATH_FITXER'=>'scoped.pdf','STORAGE_REF'=>null,'HASH_FITXER'=>hash('sha256',$bytes)]];
    $ready=(new NotificationMailComposer())->prepare($db,$db,$db->outbox,$temporary);
    $check($ready['ready']===true&&$ready['to']==='receiver-a@example.test','mail resolves exact frozen fiscal contact without legacy lookup');
    $check(count($ready['attachments'])===1&&$ready['attachments'][0]['bytes']===$bytes,'mail attaches only original receipt PDF after custody verification');
    $check(!str_contains($ready['text'],'Inscripció 202')&&!str_contains($ready['text'],'other-receiver')
        &&!str_contains($ready['text'],'student-a@'),'mail body reveals neither other enrollment nor other recipient');
    $check($status->status($db,UC088_NOTICE_ORDER,71,UC088_NOTICE_INTENT,'PACK')['document_status']==='READY','return exposes document readiness independently of payment success');
    $db->documents[UC088_NOTICE_INVOICE][0]['HASH_FITXER']=str_repeat('0',64);
    $refused=false;try{(new NotificationMailComposer())->prepare($db,$db,$db->outbox,$temporary);}catch(RuntimeException){$refused=true;}
    $check($refused,'changed PDF checksum cannot enter recipient mail');
}finally{
    if(is_file($temporary.'/scoped.pdf'))unlink($temporary.'/scoped.pdf');
    rmdir($temporary);
}
echo "UC088 scoped recipient notifications and return status: {$n} PASS (synthetic PDO, no SMTP/network).\n";
