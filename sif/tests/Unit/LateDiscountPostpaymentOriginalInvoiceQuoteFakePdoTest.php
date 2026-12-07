<?php

declare(strict_types=1);

require_once __DIR__.'/../../src/Domain/DecimalAmount.php';
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentOriginalInvoiceQuoteReader.php';

use Prisma\Sif\Service\LateDiscountPostpaymentOriginalInvoiceQuoteReader;

final class Uc090OriginalInvoiceDb extends PDO {
    public bool $active=true;
    public array $invoice=[];
    public array $lines=[];
    public array $relations=[];
    public array $corrections=[];
    public function __construct(){}
    public function inTransaction():bool{return $this->active;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{return new Uc090OriginalInvoiceStmt($this,$sql);}
}
final class Uc090OriginalInvoiceStmt extends PDOStatement {
    private array $rows=[];
    public function __construct(private Uc090OriginalInvoiceDb $db,private string $sql){}
    public function execute(?array $params=null):bool {
        if (str_contains($this->sql,'FROM factura WHERE'))$this->rows=$this->db->invoice===[]?[]:[$this->db->invoice];
        elseif(str_contains($this->sql,'FROM factura_linia'))$this->rows=$this->db->lines;
        elseif(str_contains($this->sql,'FROM fact_rels'))$this->rows=$this->db->relations;
        elseif(str_contains($this->sql,'FROM factura_rectificacio'))$this->rows=$this->db->corrections;
        else throw new RuntimeException('UC090 unexpected invoice SQL');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
}
$pass=0;
$ok=static function(bool $condition,string $label)use(&$pass):void{
    if(!$condition)throw new RuntimeException('UC090 original quote FAIL '.$label);
    ++$pass;
};
$reject=static function(callable $call,string $label)use($ok):void{
    try{$call();}catch(DomainException|LogicException $e){$ok(true,$label);return;}
    throw new RuntimeException('UC090 expected price denial '.$label);
};
$invoice='11111111-1111-4111-8111-111111111111';
$other='22222222-2222-4222-8222-222222222222';
$db=new Uc090OriginalInvoiceDb();
$db->invoice=['UUID_FACTURA'=>$invoice,'TOTAL'=>'100.00','TIPUS_FACTURA'=>'F1',
    'TIPUS_SERIE'=>'A','ESTAT_FACTURA'=>'ISSUED'];
$db->lines=[['ID'=>'77','UUID_FACTURA'=>$invoice,'SOURCE_TYPE'=>'INSCRIPCIO',
    'SOURCE_ID'=>'42','TOTAL'=>'100.00']];
$db->relations=[['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'42','RELATION_TYPE'=>'ORIGIN']];
$lot=['uuid_factura'=>$invoice,'invoice_line_id'=>77,'amount_cents'=>4000];
$intake=['id_insc'=>42,'status'=>'PENDING_COMMERCIAL_REVIEW',
    'source_fingerprint'=>str_repeat('a',64),
    'snapshot'=>['funds'=>[$lot]]];
$reader=new LateDiscountPostpaymentOriginalInvoiceQuoteReader();
$read=static function() use ($reader,$db,&$intake):array {return $reader->inspect($db,$intake);};
$original=$read();
$ok($original['status']==='ORIGINAL_PRICE_FROZEN_ONLY','not an approved quote');
$ok($original['before_net_cents']===10000,'invoice original net in integer cents');
$ok($original['line_ref']==='UC090.LINIA.77','single original line bound');
$ok(strlen($original['original_quote_hash'])===64,'immutable original quote binding');
$ok($original['after_net_cents']===null,'after-price cannot be invented');
$ok($original['financial_effect_authorized']===false,'no money entitlement');
$ok($original['eligible_discount_verified']===false,'no automatic discount');
$intake['snapshot']['funds'][]=$lot;
$ok($read()['original_quote_hash']===$original['original_quote_hash'],'second fraction same F1 does not double original price');
$intake['snapshot']['funds']=[$lot];
$bad=$lot;$bad['uuid_factura']=$other;
$intake['snapshot']['funds'][]=$bad;
$reject($read,'two invoices require N:M review');
$intake['snapshot']['funds']=[$lot];
$db->lines[]=['ID'=>'78','UUID_FACTURA'=>$invoice,'SOURCE_TYPE'=>'DESCOMPTE',
    'SOURCE_ID'=>null,'TOTAL'=>'-10.00'];
$reject($read,'discounted F1 requires fiscal composition analysis');
array_pop($db->lines);
$db->invoice['TIPUS_FACTURA']='F2';
$reject($read,'F2 not silently original F1');
$db->invoice['TIPUS_FACTURA']='F1';
$db->invoice['ESTAT_FACTURA']='DRAFT';
$reject($read,'unissued invoice not a price anchor');
$db->invoice['ESTAT_FACTURA']='ISSUED';
$db->invoice['TOTAL']='101.00';
$reject($read,'line and invoice totals differ');
$db->invoice['TOTAL']='100.00';
$db->invoice['TOTAL']='100.001';
$reject($read,'third decimal in issued invoice fails');
$db->invoice['TOTAL']='100.00';
$db->lines[0]['SOURCE_ID']='88';
$reject($read,'foreign enrollment line denied');
$db->lines[0]['SOURCE_ID']='42';
$db->relations=[];
$reject($read,'missing invoice origin denied');
$db->relations=[['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'88','RELATION_TYPE'=>'ORIGIN']];
$reject($read,'other enrollment fiscal relation denied');
$db->relations=[['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'42','RELATION_TYPE'=>'ORIGIN']];
$db->corrections=[['ID'=>'12']];
$reject($read,'existing rectificative demands fiscal review');
$db->corrections=[];
$intake['source_fingerprint']='BAD';
$reject($read,'unverified intake hash denied');
$intake['source_fingerprint']=str_repeat('a',64);
$db->active=false;
$reject($read,'transaction required');
$db->active=true;
$ok($pass===20,'all single F1 boundary cases');
echo "$pass PASS / 0 FAIL\n";
