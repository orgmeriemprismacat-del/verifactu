<?php

declare(strict_types=1);

require_once __DIR__.'/../../src/Domain/DecimalAmount.php';
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentOriginalInvoiceQuoteReader.php';
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentApprovedPriceReader.php';

use Prisma\Sif\Service\LateDiscountPostpaymentOriginalInvoiceQuoteReader;
use Prisma\Sif\Service\LateDiscountPostpaymentApprovedPriceReader;

final class Uc090ApprovedPriceDb extends PDO {
    public bool $active=true;
    public array $invoice=[];
    public array $lines=[];
    public array $relations=[];
    public array $corrections=[];
    public array $approved=[];
    public function __construct() {}
    public function inTransaction():bool{return $this->active;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{
        return new Uc090ApprovedPriceStmt($this,$sql);
    }
}
final class Uc090ApprovedPriceStmt extends PDOStatement {
    private array $rows=[];
    public function __construct(private Uc090ApprovedPriceDb $db, private string $sql){}
    public function execute(?array $args=null):bool {
        if(str_contains($this->sql,'FROM factura WHERE'))$this->rows=$this->db->invoice===[]?[]:[$this->db->invoice];
        elseif(str_contains($this->sql,'FROM factura_linia'))$this->rows=$this->db->lines;
        elseif(str_contains($this->sql,'FROM fact_rels'))$this->rows=$this->db->relations;
        elseif(str_contains($this->sql,'FROM factura_rectificacio'))$this->rows=$this->db->corrections;
        elseif(str_contains($this->sql,'FROM uc090_postpayment_approved_price'))$this->rows=$this->db->approved;
        else throw new RuntimeException('Unexpected UC090 price query: '.$this->sql);
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
}
$pass=0;
$ok=static function(bool $yes,string $message)use(&$pass):void{
    if(!$yes)throw new RuntimeException('UC090 authorized price FAIL '.$message);
    ++$pass;
};
$reject=static function(callable $action,string $message)use($ok):void{
    try{$action();}catch(DomainException|LogicException|InvalidArgumentException $e){$ok(true,$message);return;}
    throw new RuntimeException('UC090 approved quote expected denial '.$message);
};
$invoice='11111111-1111-4111-8111-111111111111';
$payment='22222222-2222-4222-8222-222222222222';
$movement='33333333-3333-4333-8333-333333333333';
$request='44444444-4444-4444-8444-444444444444';
$hash=str_repeat('a',64);
$db=new Uc090ApprovedPriceDb();
$db->invoice=['UUID_FACTURA'=>$invoice,'TOTAL'=>'100.00','TIPUS_FACTURA'=>'F1',
    'TIPUS_SERIE'=>'A','ESTAT_FACTURA'=>'ISSUED'];
$db->lines=[['ID'=>'77','UUID_FACTURA'=>$invoice,'SOURCE_TYPE'=>'INSCRIPCIO',
    'SOURCE_ID'=>'42','TOTAL'=>'100.00']];
$db->relations=[['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'42','RELATION_TYPE'=>'ORIGIN']];
$intake=['request_id'=>$request,'status'=>'PENDING_COMMERCIAL_REVIEW',
    'id_insc'=>42,'uuid_payment'=>$payment,'requested_discount_type'=>5,
    'source_fingerprint'=>$hash,'snapshot'=>['charge_at'=>'2026-10-26 12:00:00',
    'funds'=>[['uuid_movement'=>$movement,'uuid_factura'=>$invoice,'invoice_line_id'=>77,
        'amount_cents'=>4000]]]];
$rule=['origin'=>'AUTHORIZED_RULE_REGISTRY','enabled'=>true,'discount_type'=>5,
    'rule_ref'=>'RULE-DOC-5','rule_version'=>'VERSION1','allows_stacking'=>true];
$actor='secretaria-A';
$original=(new LateDiscountPostpaymentOriginalInvoiceQuoteReader())->inspect($db,$intake);
$record=[
 'request_id'=>$request,'id_insc'=>42,'uuid_payment'=>$payment,
 'intake_source_hash'=>$hash,'discount_type'=>5,'rule_ref'=>'RULE-DOC-5','rule_version'=>'VERSION1',
 'original_quote_hash'=>$original['original_quote_hash'],
 'before_net_cents'=>10000,'reduction_cents'=>2000,'after_net_cents'=>8000,
 'approved_by'=>$actor,'approved_at'=>'2026-10-26 13:00:00',
 'currency'=>'EUR','status'=>'APPROVED',
];
$stored=[
 'REQUEST_ID'=>$request,'ID_INSC'=>'42','UUID_PAYMENT'=>$payment,
 'INTAKE_SOURCE_HASH'=>$hash,'DISCOUNT_TYPE'=>'5','RULE_REF'=>'RULE-DOC-5','RULE_VERSION'=>'VERSION1',
 'ORIGINAL_QUOTE_HASH'=>$original['original_quote_hash'],
 'BEFORE_NET_CENTS'=>'10000','REDUCTION_CENTS'=>'2000','AFTER_NET_CENTS'=>'8000',
 'APPROVED_BY'=>$actor,'APPROVED_AT'=>'2026-10-26 13:00:00',
 'CURRENCY'=>'EUR','STATUS'=>'APPROVED',
 'SNAPSHOT_HASH'=>LateDiscountPostpaymentApprovedPriceReader::digest($record),
];
$db->approved=[$stored];
$reader=new LateDiscountPostpaymentApprovedPriceReader();
$run=static function() use ($reader,$db,$intake,&$rule,$actor):array {return $reader->inspect($db,$intake,$rule,$actor);};
$result=$run();
$ok($result['origin']==='LOCKED_PRICING_AUTHORITY','authorized backend row');
$ok($result['before_net_cents']===10000,'before from already-issued invoice');
$ok($result['after_net_cents']===8000,'after explicitly approved with 2000 discount');
$ok($result['approved_price_fingerprint']===$stored['SNAPSHOT_HASH'],'immutable approved quote hash');
$ok($result['original_quote_hash']===$original['original_quote_hash'],'same original quote');
$ok($result['fiscal_effect_authorized']===false,'not fiscal authorization');
$ok($result['financial_effect_authorized']===false,'no financial entitlement');
$ok($result['historical_discount_codes_verified']===false,'single F1 does not prove historic discounts absent');
$previousRule=$rule;$rule['allows_stacking']=false;
$reject($run,'nonstackable discount requires historic provenance');$rule=$previousRule;
$copy=$stored;$db->approved=[];
$reject($run,'missing approved price');
$db->approved=[$copy,$copy];
$reject($run,'ambiguous approved price');
$db->approved=[$copy];
$bad=$copy;$bad['AFTER_NET_CENTS']='9000';$db->approved=[$bad];
$reject($run,'sum of before reduction and after must match');
$bad=$copy;$bad['REDUCTION_CENTS']='0';$db->approved=[$bad];
$reject($run,'no zero discount grant');
$bad=$copy;$bad['SNAPSHOT_HASH']=str_repeat('b',64);$db->approved=[$bad];
$reject($run,'immutable row hash altered');
$bad=$copy;$bad['RULE_VERSION']='VERSION2';$db->approved=[$bad];
$reject($run,'rule version changed');
$bad=$copy;$bad['DISCOUNT_TYPE']='6';$db->approved=[$bad];
$reject($run,'rule category changed');
$bad=$copy;$bad['ORIGINAL_QUOTE_HASH']=str_repeat('b',64);$db->approved=[$bad];
$reject($run,'original invoice quote drift');
$bad=$copy;$bad['APPROVED_BY']='another-actor';$db->approved=[$bad];
$reject($run,'unauthorized approver cannot reuse quote');
$bad=$copy;$bad['APPROVED_AT']='2026-10-26 11:00:00';$db->approved=[$bad];
$reject($run,'approval earlier than CHARGE');
$bad=$copy;$bad['STATUS']='PENDING';$db->approved=[$bad];
$reject($run,'unapproved price proposal');
$bad=$copy;$bad['CURRENCY']='USD';$db->approved=[$bad];
$reject($run,'different currency');
$bad=$copy;$bad['INTAKE_SOURCE_HASH']=str_repeat('0',64);$db->approved=[$bad];
$reject($run,'another frozen commercial request');
$bad=$copy;$bad['UUID_PAYMENT']=$invoice;$db->approved=[$bad];
$reject($run,'another payment CHARGE cannot inherit quote');
$db->approved=[$copy];$db->corrections=[['ID'=>'12']];
$reject($run,'already rectified invoice blocked');
$db->corrections=[];
$db->lines[]=['ID'=>'78','UUID_FACTURA'=>$invoice,'SOURCE_TYPE'=>'DESCOMPTE',
 'SOURCE_ID'=>null,'TOTAL'=>'-10.00'];
$reject($run,'multi-line invoice blocked');
array_pop($db->lines);
$db->active=false;
$reject($run,'no transaction');
$db->active=true;
$ok($pass===26,'all approved price boundary checks');
echo "$pass PASS / 0 FAIL\n";
