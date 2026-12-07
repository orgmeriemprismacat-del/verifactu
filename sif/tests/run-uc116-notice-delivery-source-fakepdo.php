<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/Exception/SifException.php';
require dirname(__DIR__).'/src/Service/DiscountEvidenceNoticePlan.php';
require dirname(__DIR__).'/src/Service/DiscountEvidenceNoticeDeliverySource.php';
use Prisma\Sif\Service\DiscountEvidenceNoticePlan;
use Prisma\Sif\Service\DiscountEvidenceNoticeDeliverySource;
use Prisma\Sif\Exception\SifException;
final class DeliveryPdo extends PDO {
    public function __construct(public string $kind,public array $source,public array $projection,public array $notice,public string $bad=''){}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{return new DeliveryStmt($this,$sql);}
}
final class DeliveryStmt extends PDOStatement {
    private array $rows=[];
    public function __construct(private DeliveryPdo $db,private string $sql){}
    public function execute(?array $params=null):bool {
        $q=$this->sql;
        if(str_contains($q,'FROM notification_outbox')){
            $this->rows=[$this->db->notice];
        }elseif(str_contains($q,'FROM discount_evidence_work')){
            $this->rows=[$this->db->source];
        }elseif(str_contains($q,'FROM inscripcions')){
            $this->rows=[$this->db->source['WEB_ROW']];
        }elseif(str_contains($q,'FROM discount_documentary_projection')){
            $this->rows=[$this->db->projection];
        } else throw new RuntimeException('Unexpected SQL');
        return true;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->rows[0]??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,...$args):array{return $this->rows;}
    public function errorCode():?string{return '00000';}
}
$source=['SOURCE_ID'=>'42','IDPAG'=>'17','REQUEST_ID'=>'UC116:REQUEST:12345','SOURCE_TYPE'=>'UC116_DOC',
'CLASSIFICATION'=>'NON_BILLABLE','UUID_INTENT'=>null,'UUID_FACTURA'=>null,'WORK_STATUS'=>'PROJECTED',
'DECISION_STATUS'=>'APPROVED','WEB_ROW'=>['ID'=>42,'IDPAG'=>17,'TIPUS_DESC'=>'5','VALID_DESC'=>'1',
'INSC CURS'=>'0','PAGAMENT'=>'0.00','CORREU'=>'student@example.test']];
$projection=['ID_INSC'=>42,'IDPAG'=>17,'REQUEST_ID'=>'UC116:REQUEST:12345','ORIGINAL_TYPE'=>5,'STATE'=>'APPLIED'];
$plan=(new DiscountEvidenceNoticePlan())->build($source,$source['WEB_ROW'],$projection);
$notice=['UUID_NOTIFICATION'=>'12345678-1234-4234-8234-123456789012',
'IDEMPOTENCY_KEY'=>$plan['idempotency_key'],'TEMPLATE_CODE'=>$plan['template_code'],
'TEMPLATE_VERSION'=>$plan['template_version'],'RECIPIENT_TYPE'=>$plan['recipient_type'],
'RECIPIENT_HASH'=>$plan['recipient_hash'],'CORRELATION_ID'=>$plan['correlation_id'],
'PAYLOAD_JSON'=>json_encode(array_reverse($plan['payload'],true)),
'STATUS'=>'PENDING','UUID_PAYMENT'=>null,'UUID_FACTURA'=>null];
$pdo=new DeliveryPdo('sif',$source,$projection,$notice);
$web=new DeliveryPdo('web',$source,$projection,$notice);
$n=0;
function yes(bool $good,string $title):void {global $n;if(!$good)throw new RuntimeException('FAIL '.$title);$n++;}
function no(callable $fn,string $title):void {try{$fn();}catch(SifException $e){yes($e->getCode()===409,$title);return;}throw new RuntimeException('Allowed '.$title);}
$reader=new DiscountEvidenceNoticeDeliverySource();
$result=$reader->load($pdo,$web,$notice['UUID_NOTIFICATION']);
yes($result['email']==='student@example.test','recipient verified');
yes($result['plan']===$plan,'reordered JSON accepted');
foreach([['TEMPLATE_CODE','USOC'],['RECIPIENT_HASH',str_repeat('0',64)],['STATUS','FAILED'],
['UUID_PAYMENT','payment'],['RECIPIENT_TYPE','SECRETARY'],['CORRELATION_ID','other']] as [$k,$v]){
    $q=new DeliveryPdo('sif',$pdo->source,$pdo->projection,$pdo->notice);$q->notice[$k]=$v;no(fn()=>$reader->load($q,$web,$notice['UUID_NOTIFICATION']),'invalid outbox '.$k);
}
foreach([['IDPAG',18],['CORREU','somebody@example.test'],['VALID_DESC',0]] as [$k,$v]){
    $q=new DeliveryPdo('web',$web->source,$web->projection,$web->notice);$q->source['WEB_ROW'][$k]=$v;no(fn()=>$reader->load($pdo,$q,$notice['UUID_NOTIFICATION']),'WEB drift '.$k);
}
$q=new DeliveryPdo('sif',$pdo->source,$pdo->projection,$pdo->notice);$q->source['WORK_STATUS']='PENDING_PROJECTION';
no(fn()=>$reader->load($q,$web,$notice['UUID_NOTIFICATION']),'SIF state not projected');
$q=new DeliveryPdo('sif',$pdo->source,$pdo->projection,$pdo->notice);$q->notice['PAYLOAD_JSON']=json_encode($plan['payload']+['diagnosis'=>'secret']);
no(fn()=>$reader->load($q,$web,$notice['UUID_NOTIFICATION']),'extra payload rejected');
echo "UC116 notification source gate: {$n} PASS / 0 FAIL\n";
