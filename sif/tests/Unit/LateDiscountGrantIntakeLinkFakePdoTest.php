<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/Service/LateDiscountPostpaymentRequestEvidenceReader.php';
require_once __DIR__ . '/../../src/Service/LateDiscountGrantIntakeLinkJournal.php';

use Prisma\Sif\Service\LateDiscountPostpaymentRequestEvidenceReader;
use Prisma\Sif\Service\LateDiscountGrantIntakeLinkJournal;

final class Uc090LinkPdo extends PDO {
    public bool $active=true;
    public array $requests=[];
    public array $links=[];
    public int $inserts=0;
    public function __construct() {}
    public function inTransaction():bool{return $this->active;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        return new Uc090LinkStatement($this,$sql);
    }
}
final class Uc090LinkStatement extends PDOStatement {
    private array $rows=[];
    private int $affected=0;
    public function __construct(private Uc090LinkPdo $db,private string $sql) {}
    public function execute(?array $params=null):bool {
        $this->rows=[]; $this->affected=0;
        if (str_contains($this->sql,'FROM uc090_postpayment_request')) {
            if (isset($this->db->requests[$params[0]]))$this->rows=[$this->db->requests[$params[0]]];
        } elseif (str_contains($this->sql,'FROM uc090_grant_intake_link WHERE APPROVAL_ID')) {
            if (isset($this->db->links[$params[0]]))$this->rows=[$this->db->links[$params[0]]];
        } elseif (str_contains($this->sql,'FROM uc090_grant_intake_link WHERE REQUEST_ID')) {
            foreach($this->db->links as $row) {
                if ($row['REQUEST_ID']===$params[0])$this->rows[]=['APPROVAL_ID'=>$row['APPROVAL_ID']];
            }
        } elseif (str_contains($this->sql,'INSERT INTO uc090_grant_intake_link')) {
            [$approval,$request,$source,$approvalHash]=$params;
            if (isset($this->db->links[$approval]))return false;
            foreach ($this->db->links as $row)if($row['REQUEST_ID']===$request)return false;
            $this->db->links[$approval]=[
                'APPROVAL_ID'=>$approval,'REQUEST_ID'=>$request,
                'INTAKE_SOURCE_HASH'=>$source,'APPROVAL_SNAPSHOT_HASH'=>$approvalHash,
                'STATUS'=>'BOUND_PENDING_FISCAL',
            ];
            ++$this->db->inserts;$this->affected=1;
        } else throw new RuntimeException('Unexpected UC090 link SQL');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->rows;}
    public function rowCount():int{return $this->affected;}
}
$checks=0;
$ok=static function(bool $truth,string $name)use(&$checks):void{
    if (!$truth)throw new RuntimeException('UC090 intake link test failed: '.$name);
    ++$checks;
};
$reject=static function(callable $f,string $name)use($ok):void {
    try{$f();}catch(InvalidArgumentException|DomainException|LogicException|RuntimeException $e){
        $ok(true,$name);return;
    }
    throw new RuntimeException('Expected UC090 link failure: '.$name);
};
$request='44444444-4444-4444-8444-444444444444';
$payment='11111111-1111-4111-8111-111111111111';
$invoice='22222222-2222-4222-8222-222222222222';
$movement='33333333-3333-4333-8333-333333333333';
$approvalId='UC090-APPROVAL-42';
$source='UC090.REQUEST.'.hash('sha256','42|5');
$actor='secretaria-A';
$snapshot=[
    'version'=>'UC090_POSTPAY_REQUEST_V1',
    'id_insc'=>42,'idpag'=>27,'uuid_payment'=>$payment,
    'charge_amount_cents'=>10000,'charge_at'=>'2026-10-26 12:00:00',
    'requested_discount_type'=>5,
    'funds'=>[['uuid_movement'=>$movement,'uuid_factura'=>$invoice,
        'invoice_line_id'=>77,'amount_cents'=>4000]],
];
$json=json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
$sourceHash=hash('sha256',$json);
$requestHash=hash('sha256',json_encode([$request,$actor,$source,$sourceHash],
    JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
$row=[
 'REQUEST_ID'=>$request,'SOURCE_REF'=>$source,'ID_INSC'=>'42','IDPAG'=>'27',
 'UUID_PAYMENT'=>$payment,'REQUESTED_DISCOUNT_TYPE'=>'5',
 'CREATED_BY'=>$actor,'SOURCE_HASH'=>$sourceHash,'REQUEST_HASH'=>$requestHash,
 'SOURCE_SNAPSHOT_JSON'=>$json,'STATUS'=>'PENDING_COMMERCIAL_REVIEW'
];
$db=new Uc090LinkPdo();
$db->requests[$request]=$row;
$reader=new LateDiscountPostpaymentRequestEvidenceReader();
$link=new LateDiscountGrantIntakeLinkJournal();
$intake=$reader->inspect($db,$request,42,$payment);
$ok($intake['source_ref']===$source,'source deterministic per enrollment/type');
$ok($intake['frozen_fund_cents']===4000,'exact frozen lots');
$ok($intake['frozen_payment_cents']===10000,'confirmed charge amount preserved');
$ok($intake['commercial_approval_granted']===false,'intake is not a commercial grant');
$ok($intake['financial_effect_authorized']===false,'intake cannot move money');
$approval=[
 'status'=>'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW',
 'approval_id'=>$approvalId,'source_ref'=>$source,'id_insc'=>42,
 'uuid_payment'=>$payment,'snapshot_fingerprint'=>str_repeat('a',64),
 'fiscal_effect_authorized'=>false,'financial_effect_authorized'=>false
];
$posted=$link->record($db,$intake,$approval,false);
$ok($posted['status']==='BOUND_PENDING_FISCAL','bound but not fiscal authorized');
$ok($posted['reused']===false && $db->inserts===1,'one immutable link');
$ok($posted['financial_effect_authorized']===false,'no monetary effects');
$reused=$link->record($db,$intake,$approval,true);
$ok($reused['reused']===true && $db->inserts===1,'ACK replay never writes again');
$checked=$link->inspect($db,$intake,$approval);
$ok($checked['reused']===true && $db->inserts===1,
    'fiscal consumer revalidates original binding without writes');
$bad=$approval;$bad['source_ref']='UC090.REQUEST.'.str_repeat('b',64);
$reject(fn()=>$link->record($db,$intake,$bad,true),'foreign source cannot be bound');
$bad=$approval;$bad['id_insc']=99;
$reject(fn()=>$link->record($db,$intake,$bad,true),'foreign enrollment denied');
$bad=$approval;$bad['uuid_payment']=$invoice;
$reject(fn()=>$link->record($db,$intake,$bad,true),'different CHARGE denied');
$bad=$approval;$bad['fiscal_effect_authorized']=true;
$reject(fn()=>$link->record($db,$intake,$bad,true),'premature fiscal authorization denied');
$bad=$intake;$bad['commercial_approval_granted']=true;
$reject(fn()=>$link->record($db,$bad,$approval,true),'intake cannot assert approval');
$bad=$approval;$bad['snapshot_fingerprint']=str_repeat('b',64);
$reject(fn()=>$link->record($db,$intake,$bad,true),'approval fingerprint drift rejected');
$bad=$db->requests[$request];$db->requests[$request]['SOURCE_SNAPSHOT_JSON']='{}';
$reject(fn()=>$reader->inspect($db,$request,42,$payment),'tampered frozen request denied');
$db->requests[$request]=$bad;
$db->requests[$request]['REQUEST_HASH']=str_repeat('a',64);
$reject(fn()=>$reader->inspect($db,$request,42,$payment),'request replay fingerprint tamper');
$db->requests[$request]=$bad;
$reject(fn()=>$reader->inspect($db,$request,99,$payment),'wrong enrollment binding');
$reject(fn()=>$reader->inspect($db,$request,42,$invoice),'foreign CHARGE binding');
$changed=$db->requests[$request];
$modified=$snapshot;$modified['funds'][0]['amount_cents']=11000;
$db->requests[$request]['SOURCE_SNAPSHOT_JSON']=json_encode($modified);
$db->requests[$request]['SOURCE_HASH']=hash('sha256',$db->requests[$request]['SOURCE_SNAPSHOT_JSON']);
$db->requests[$request]['REQUEST_HASH']=hash('sha256',json_encode([$request,$actor,$source,$db->requests[$request]['SOURCE_HASH']]));
$reject(fn()=>$reader->inspect($db,$request,42,$payment),'frozen lots greater than charge denied');
$db->requests[$request]=$changed;
$second=$intake;$second['request_id']='55555555-5555-4555-8555-555555555555';
$otherApproval=$approval;$otherApproval['approval_id']='UC090-APPROVAL-55';
$reject(fn()=>$link->record($db,$second,$otherApproval,false),'request re-use for another grant denied');
$db->links[$approvalId]['INTAKE_SOURCE_HASH']=str_repeat('0',64);
$reject(fn()=>$link->record($db,$intake,$approval,true),'link hash tamper denied');
unset($db->links[$approvalId]);
$reject(fn()=>$link->record($db,$intake,$approval,true),'legacy approval cannot be silently linked');
$reject(fn()=>$link->inspect($db,$intake,$approval),
    'missing intake grant link blocks fiscal consumer');
$db->active=false;
$reject(fn()=>$reader->inspect($db,$request,42,$payment),'reader needs transaction');
$reject(fn()=>$link->record($db,$intake,$approval,false),'link needs transaction');
$ok($db->inserts===1,'no duplicate financial-side mutation');
echo "{$checks} PASS / 0 FAIL\n";
