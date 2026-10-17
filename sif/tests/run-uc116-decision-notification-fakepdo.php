<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\DiscountEvidenceDecisionNotificationPlan;
use Prisma\Sif\Service\DiscountEvidenceDecisionNotificationService;
use Prisma\Sif\Service\DiscountEvidenceDecisionNotificationSource;

class Uc116NoticePdo extends PDO
{
    public bool $active=false;
    public array $source=[];
    public ?array $outbox=null;
    private ?array $before=null;
    public function __construct(public string $kind){}
    public function beginTransaction():bool{$this->active=true;$this->before=[$this->source,$this->outbox];return true;}
    public function commit():bool{$this->active=false;$this->before=null;return true;}
    public function rollBack():bool{[$this->source,$this->outbox]=$this->before;$this->active=false;return true;}
    public function inTransaction():bool{return $this->active;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        return new Uc116NoticeStmt($this,$query);
    }
}
class Uc116NoticeStmt extends PDOStatement
{
    public array $rows=[];
    public function __construct(public Uc116NoticePdo $db,public string $sql){}
    public function execute(?array $params=null):bool
    {
        $p=$params??[];$this->rows=[];$s=&$this->db->source;
        if($this->db->kind==='sif') {
            if(str_contains($this->sql,'FROM commercial_operation o')){
                $this->rows=[$s['case']];
            }elseif(str_contains($this->sql,'FROM notification_outbox')
                && str_contains($this->sql,'IDEMPOTENCY_KEY = ?')){
                if($this->db->outbox!==null && $this->db->outbox['IDEMPOTENCY_KEY']===$p[0])
                    $this->rows=[$this->db->outbox];
            }elseif(str_contains($this->sql,'FROM notification_outbox')
                && str_contains($this->sql,'UUID_NOTIFICATION=?')){
                if($this->db->outbox!==null && $this->db->outbox['UUID_NOTIFICATION']===$p[0])
                    $this->rows=[$this->db->outbox];
            }elseif(str_starts_with($this->sql,'INSERT INTO notification_outbox')){
                $fields=['UUID_NOTIFICATION','IDEMPOTENCY_KEY','TEMPLATE_CODE','TEMPLATE_VERSION',
                    'RECIPIENT_TYPE','RECIPIENT_HASH','PAYLOAD_JSON','UUID_FACTURA',
                    'UUID_PAYMENT','CORRELATION_ID'];
                $row=array_combine($fields,$p);$row['STATUS']='PENDING';
                $this->db->outbox=$row;
            }else throw new RuntimeException('Unexpected SIF SQL '.substr($this->sql,0,100));
        }else{
            if(str_contains($this->sql,'FROM inscripcions WHERE ID=?')
                ||str_contains($this->sql,'FROM inscripcions WHERE ID=? ')){
                $this->rows=[$s['enrollment']];
            }elseif(str_contains($this->sql,'FROM discount_documentary_projection')){
                $this->rows=[$s['offer']];
            }else throw new RuntimeException('Unexpected WEB SQL '.substr($this->sql,0,100));
        }
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,
        int $offset=0):mixed {return $this->rows[0]??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,...$args):array{return $this->rows;}
}
$check=0;
function pass(bool $condition,string $name):void {
    global $check;
    if(!$condition)throw new RuntimeException('FAIL '.$name);
    $check++;
}
function blocked(callable $callback,string $name):void {
    try{$callback();}
    catch(SifException $e){pass(in_array($e->getCode(),[409,422],true),$name);return;}
    throw new RuntimeException('FAIL admitted '.$name);
}
$sif=new Uc116NoticePdo('sif');$web=new Uc116NoticePdo('web');
$sif->source['case']=[
    'REQUEST_ID'=>'UC116:REVIEW-12345678',
    'WORK_STATUS'=>'AWAITING_RECONFIRMATION','UUID_VALIDATION'=>'validation-1',
    'DECISION'=>'REJECTED','SUBJECT_PARTY_KEY'=>'legacy-dni-sha256:'.hash('sha256','AB2341'),
    'DISCOUNT_TYPE'=>'5','SOURCE_TYPE'=>'UC116_DOC','SOURCE_ID'=>'42',
    'PRODUCT_CODE'=>'COURSE','PRODUCT_EDITION'=>'2026/10',
];
$web->source['enrollment']=[
    'ID'=>42,'IDPAG'=>700,'DNI'=>'AB-2341','CORREU'=>'Student@Example.com',
    'CURS'=>'COURSE','ANY'=>'2026','MES'=>'10','TIPUS_DESC'=>5,'VALID_DESC'=>0,
];
$web->source['offer']=[
    'ID_INSC'=>42,'IDPAG'=>700,'UUID_VALIDATION'=>'validation-1',
    'REQUEST_ID'=>'UC116:REVIEW-12345678','STATE'=>'AWAITING_RECONFIRMATION',
    'DECISION'=>'REJECTED','ORIGINAL_TYPE'=>5,'TARGET_TYPE'=>1,
];
$service=new DiscountEvidenceDecisionNotificationService(
    new NotificationOutboxRepository(new UuidGenerator()),
    new DiscountEvidenceDecisionNotificationPlan()
);
$first=$service->enqueueCommitted($sif,$web,42);
pass($first['idempotency_reused']===false,'outbox created');
pass($first['status']==='PENDING','pending status');
pass($sif->outbox!==null,'outbox exists');
pass(!str_contains($sif->outbox['PAYLOAD_JSON'],'Student@'),'email not persisted');
pass(!str_contains($sif->outbox['PAYLOAD_JSON'],'AB2341'),'DNI not persisted');
pass(!str_contains($sif->outbox['PAYLOAD_JSON'],'image/'),'no document metadata');
$second=$service->enqueueCommitted($sif,$web,42);
pass($second['idempotency_reused']===true,'same case reused');
$source=new DiscountEvidenceDecisionNotificationSource();
$validated=$source->load($sif,$web,$first['uuid_notification']);
pass($validated['decision']==='REJECTED','delivery source decision');
pass($validated['recipient_email']==='student@example.com','canonical email resolved only for delivery');
$web->source['enrollment']['CORREU']='changed@example.com';
blocked(fn()=>$source->load($sif,$web,$first['uuid_notification']),'reject recipient drift before SMTP');
$web->source['enrollment']['CORREU']='Student@Example.com';
$web->source['offer']['STATE']='ACCEPTED';$web->source['enrollment']['TIPUS_DESC']=1;
$web->source['enrollment']['VALID_DESC']=1;$sif->source['case']['WORK_STATUS']='OFFER_ACCEPTED';
pass($service->enqueueCommitted($sif,$web,42)['idempotency_reused']===true,
    'acceptance later does not duplicate review notice');
pass($source->load($sif,$web,$first['uuid_notification'])['decision']==='REJECTED',
    'accepted offer does not change notice identity');
$sif->outbox['PAYLOAD_JSON']=substr($sif->outbox['PAYLOAD_JSON'],0,-1).',"private":"diagnosis"}';
blocked(fn()=>$source->load($sif,$web,$first['uuid_notification']),'reject extra sensitive field');
echo "UC116 notification outbox and delivery source: {$check} PASS / 0 FAIL\n";