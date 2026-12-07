<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Domain/DecimalAmount.php';
require_once __DIR__ . '/../../src/Exception/SifException.php';
require_once __DIR__ . '/../../src/Repository/EnrollmentPaymentFlowLockRepository.php';
require_once __DIR__ . '/../../src/Service/LateDiscountPostpaymentRequestService.php';

use Prisma\Sif\Service\LateDiscountPostpaymentRequestService;

final class Uc090RequestPDO extends PDO {
    public bool $active=true;
    public bool $failWrites=false;
    public array $charge=[];
    public array $funds=[];
    public array $requests=[];
    public int $writes=0;
    public int $lockReads=0;
    public function __construct() {}
    public function inTransaction(): bool {return $this->active;}
    public function prepare(string $query,array $options=[]): PDOStatement|false {return new Uc090RequestStmt($this,$query);}
}
final class Uc090RequestStmt extends PDOStatement {
    private array $rows=[];
    private int $affected=0;
    public function __construct(private Uc090RequestPDO $db,private string $sql) {}
    public function execute(?array $params=null):bool {
        $this->rows=[];$this->affected=0;
        if(str_contains($this->sql,'INSERT IGNORE INTO enrollment_payment_flow_lock')){
            if (($params[0]??null)!=='INSCRIPCIO'||($params[1]??null)!==42)return false;
        }elseif(str_contains($this->sql,'FROM enrollment_payment_flow_lock')){
            if (($params[0]??null)!=='INSCRIPCIO'||($params[1]??null)!==42)return false;
            $this->rows=[['SOURCE_ID'=>'42']];
            ++$this->db->lockReads;
        }elseif(str_contains($this->sql,'FROM payment_transaction')){
            if(($params[0]??null)===($this->db->charge['UUID_PAYMENT']??null))$this->rows=[$this->db->charge];
        }elseif(str_contains($this->sql,'FROM enrollment_fund_movement')){
            $this->rows=$this->db->funds;
        }elseif(str_contains($this->sql,'FROM uc090_postpayment_request WHERE REQUEST_ID')){
            if(isset($this->db->requests[$params[0]]))$this->rows=[$this->db->requests[$params[0]]];
        }elseif(str_contains($this->sql,'FROM uc090_postpayment_request WHERE SOURCE_REF')){
            foreach($this->db->requests as $row)if($row['SOURCE_REF']===$params[0])$this->rows=[['REQUEST_ID'=>$row['REQUEST_ID']]];
        }elseif(str_contains($this->sql,'INSERT INTO uc090_postpayment_request')){
            if($this->db->failWrites)return false;
            [$req,$source,$id,$idpag,$payment,$type,$actor,$sourceHash,$requestHash,$json]=$params;
            if(isset($this->db->requests[$req]))return false;
            $this->db->requests[$req]=['REQUEST_ID'=>$req,'SOURCE_REF'=>$source,
                'ID_INSC'=>$id,'IDPAG'=>$idpag,'UUID_PAYMENT'=>$payment,
                'REQUESTED_DISCOUNT_TYPE'=>$type,'CREATED_BY'=>$actor,
                'SOURCE_HASH'=>$sourceHash,'REQUEST_HASH'=>$requestHash,
                'SOURCE_SNAPSHOT_JSON'=>$json,'STATUS'=>'PENDING_COMMERCIAL_REVIEW'];
            ++$this->db->writes;$this->affected=1;
        }else{throw new RuntimeException('Unexpected SQL: '.$this->sql);}
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function rowCount():int{return $this->affected;}
    public function fetchColumn(int $column=0):mixed{return $this->rows[0]['SOURCE_ID']??false;}
}
$passes=0;
$ok=static function(bool $condition,string $name)use(&$passes):void {
    if(!$condition)throw new RuntimeException('UC090 intake FAIL '.$name);
    ++$passes;
};
$reject=static function(callable $task,string $name)use($ok):void {
    try{$task();}catch(DomainException|InvalidArgumentException|LogicException|RuntimeException $e){$ok(true,$name);return;}
    throw new RuntimeException('UC090 intake expected rejection '.$name);
};
$uuid='11111111-1111-4111-8111-111111111111';
$movement='22222222-2222-4222-8222-222222222222';
$invoice='33333333-3333-4333-8333-333333333333';
$req='44444444-4444-4444-8444-444444444444';
$db=new Uc090RequestPDO();
$db->charge=['UUID_PAYMENT'=>$uuid,'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED',
    'IDPAG'=>'27','IMPORT'=>'100.00','DATA_MOVIMENT'=>'2026-10-26 12:00:00'];
$db->funds=[['UUID_MOVEMENT'=>$movement,'UUID_PAYMENT'=>$uuid,'ID_INSC_DESTI'=>'42',
    'UUID_FACTURA'=>$invoice,'ID_FACTURA_LINIA'=>'77','MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION',
    'IMPORT'=>'40.00','CURRENCY'=>'EUR','REVERSES_UUID_MOVEMENT'=>null,
    'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'42']];
$roles=['actor_id'=>'secretaria-A','roles'=>['UC090_INTAKE']];
$input=['request_id'=>$req,'id_insc'=>42,'uuid_payment'=>$uuid,'requested_discount_type'=>5];
$svc=new LateDiscountPostpaymentRequestService(['UC090_INTAKE']);
$opened=$svc->open($db,$roles,$input);
$ok($opened['status']==='PENDING_COMMERCIAL_REVIEW','pending only');
$ok($opened['reused']===false,'first submission');
$ok($opened['commercial_approval_granted']===false,'intake is not approval');
$ok($opened['financial_effect_authorized']===false,'no financial effect');
$ok($opened['fiscal_effect_authorized']===false,'no fiscal effect');
$ok($db->writes===1,'one immutable insert');
$ok($db->lockReads===1,'enrollment coordination lock precedes CHARGE');
$ok(strlen($db->requests[$req]['SOURCE_HASH'])===64,'frozen evidence fingerprint');
$ok(json_decode($db->requests[$req]['SOURCE_SNAPSHOT_JSON'],true)['funds'][0]['amount_cents']===4000,'exact lot cents');
$second=$svc->open($db,$roles,$input);
$ok($second['reused']===true&&$db->writes===1,'same request replay reused');
$state=$svc->status($db,$roles,$req);
$ok($state['reused']===true&&$state['source_ref']===$opened['source_ref'],'read-only status');
$reject(fn()=>$svc->status($db,['actor_id'=>'secretaria-B','roles'=>['UC090_INTAKE']],$req),'foreign actor cannot read case');
$reject(fn()=>$svc->open($db,['actor_id'=>'client','roles'=>['PAYER']],$input),'role not authorized');
$bad=$input;$bad['requested_discount_type']=6;
$reject(fn()=>$svc->open($db,$roles,$bad),'replay payload mismatch');
$bad=$input;$bad['request_id']='55555555-5555-4555-8555-555555555555';
$reject(fn()=>$svc->open($db,$roles,$bad),'same source second request denied');
$newPayment='66666666-6666-4666-8666-666666666666';
$oldCharge=$db->charge; $oldFunds=$db->funds;
$db->charge['UUID_PAYMENT']=$newPayment;
$db->funds[0]['UUID_PAYMENT']=$newPayment;
$db->funds[0]['UUID_MOVEMENT']='77777777-7777-4777-8777-777777777777';
$otherFraction=$input;
$otherFraction['request_id']='88888888-8888-4888-8888-888888888888';
$otherFraction['uuid_payment']=$newPayment;
$reject(fn()=>$svc->open($db,$roles,$otherFraction),
    'a second confirmed fraction cannot claim same enrollment discount twice');
$db->charge=$oldCharge; $db->funds=$oldFunds;

$db->requests[$req]['SOURCE_SNAPSHOT_JSON']='{}';
$reject(fn()=>$svc->status($db,$roles,$req),'tampered evidence rejected');
$db->requests[$req]['SOURCE_SNAPSHOT_JSON']=json_encode(['original'=>'mismatch']);
$reject(fn()=>$svc->open($db,$roles,$input),'source drift replay denied');
$good=$db->requests[$req];unset($db->requests[$req]);
$db->charge['ESTAT']='PENDING';
$reject(fn()=>$svc->open($db,$roles,$input),'unconfirmed bank payment');
$db->charge['ESTAT']='CONFIRMED';
$db->funds=[];
$reject(fn()=>$svc->open($db,$roles,$input),'missing allocation to inscription');
$db->funds=[['UUID_MOVEMENT'=>$movement,'UUID_PAYMENT'=>$uuid,'ID_INSC_DESTI'=>'42',
    'UUID_FACTURA'=>$invoice,'ID_FACTURA_LINIA'=>'77','MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION',
    'IMPORT'=>'40.00','CURRENCY'=>'EUR','REVERSES_UUID_MOVEMENT'=>null,
    'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'42']];
$db->funds[0]['SOURCE_ID']='99';
$reject(fn()=>$svc->open($db,$roles,$input),'different enrollment invoice line rejected');
$db->funds[0]['SOURCE_ID']='42';
$db->funds[0]['IMPORT']='100.01';
$reject(fn()=>$svc->open($db,$roles,$input),'overpayment allocation rejected');
$db->funds[0]['IMPORT']='40.00';
$db->funds[0]['CURRENCY']='USD';
$reject(fn()=>$svc->open($db,$roles,$input),'wrong currency');
$db->funds[0]['CURRENCY']='EUR';
$db->funds[0]['REVERSES_UUID_MOVEMENT']=$invoice;
$reject(fn()=>$svc->open($db,$roles,$input),'reversal is not clean charge');
$db->funds[0]['REVERSES_UUID_MOVEMENT']=null;
$db->funds[0]['IMPORT']='40.001';
$reject(fn()=>$svc->open($db,$roles,$input),'reject third decimal');
$db->funds[0]['IMPORT']='40.00';
$db->active=false;
$reject(fn()=>$svc->open($db,$roles,$input),'must own transaction');
$db->active=true;$db->failWrites=true;
$reject(fn()=>$svc->open($db,$roles,$input),'failed insert rolls back by caller');
$ok($db->writes===1,'all negative cases do not create second request');
$reject(fn()=>new LateDiscountPostpaymentRequestService([]),'no permissive default roles');
$bad=$input;$bad['id_insc']=0;
$reject(fn()=>$svc->open($db,$roles,$bad),'bad id input');
$bad=$input;$bad['requested_discount_type']=100;
$reject(fn()=>$svc->open($db,$roles,$bad),'bad discount code input');
$ok($db->writes===1,'bounded exact request side effects');
echo "{$passes} PASS / 0 FAIL\n";
