<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalFractionDiagnostic as D;

final class HistoricalDiagnosticStatement extends PDOStatement {
    public function __construct(private array $rows,private string $state='00000'){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetchColumn(int $column=0):mixed{return $this->rows[0][$column]??false;}
    public function errorCode():?string{return $this->state;}
    public function closeCursor():bool{return true;}
}
final class HistoricalDiagnosticDb extends PDO {
    public array $queries=[];
    public function __construct(public string $name,private array $rows,private bool $transaction=true,private bool $fail=false){}
    public function inTransaction():bool{return $this->transaction;}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{
        if($query!=='SELECT DATABASE()')throw new RuntimeException('Unexpected query');
        return new HistoricalDiagnosticStatement([[$this->name]]);
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        if(!str_starts_with(trim($query),'SELECT')||$this->rows===[])throw new RuntimeException('Unexpected SQL: '.$query);
        $this->queries[]=$query;
        return new HistoricalDiagnosticStatement(array_shift($this->rows),$this->fail?'HY000':'00000');
    }
}
function check(bool $value,string $label):void{if(!$value)throw new RuntimeException($label);}
function deny(callable $run,int $code):void{try{$run();}catch(SifException $e){if($e->getCode()===$code)return;throw $e;}throw new RuntimeException("Expected $code");}

putenv('SIF_ENV=development');
$member=['ID'=>'101','TIPUS_INSC'=>'I','ENROLLMENT_STATE'=>'1','A_PAGAR'=>'56.00','PAGAMENT'=>'10.00',
    'FRACCIONAT'=>'1','FACTURA_RELACIONADA'=>'','DNI'=>'DO-NOT-OUTPUT'];
// Payment query, related origin, IDPAG notifications, intents.
$sif=new HistoricalDiagnosticDb('sif_dev',[[],[],[],[]]);
$web=new HistoricalDiagnosticDb('web_dev',[[$member]]);
$r=D::read($sif,$web,501);
check($r['web_paid_cents']===1000&&$r['web_contract_cents']===5600,'exact amounts');
check($r['status']==='REVIEW_REQUIRED'&&in_array('WEB_PAID_WITHOUT_VISIBLE_SIF_RECEIPT',$r['reasons'],true),'unaccredited WEB payment');
check(!str_contains(json_encode($r),'DO-NOT-OUTPUT'),'no PII');
check($r['receipts']===[]&&$r['fiscal_origins']===[],'empty evidence not invented');

$order='123456789012';$private='PRIVATE-BANK-REFERENCE';$uuid='10000000-0000-4000-8000-000000000001';
$p=['UUID_PAYMENT'=>$uuid,'IDPAG'=>'501','IMPORT'=>'10.00','ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE',
    'METODE'=>'REDSYS','SOURCE_CHANNEL'=>'MIGRATION','DS_ORDER'=>$order,'REFERENCIA_BANCARIA'=>$private];
$a=['IMPORT_ASSIGNAT'=>'10.00','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','UUID_FACTURA'=>$uuid,
    'ESTAT_FACTURA'=>'HISTORICAL','ESTAT_COBRAMENT'=>'PAID','EMESA_ABANS_COBRAMENT'=>0];
$m=['ID_INSC_DESTI'=>101,'ID_INSC_ORIGEN'=>null,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','IMPORT'=>'10.00','CURRENCY'=>'EUR'];
$f=['UUID_FACTURA'=>$uuid,'TOTAL'=>'10.00','ESTAT_FACTURA'=>'HISTORICAL','ESTAT_COBRAMENT'=>'PAID','EMESA_ABANS_COBRAMENT'=>0];
$sif=new HistoricalDiagnosticDb('sif_dev', [[$p],[$a],[$m],[$f],[],[],[]]);
$r=D::read($sif,new HistoricalDiagnosticDb('web_dev',[[$member]]),501);
check($r['direct_confirmed_member_funds_cents']===1000,'observed confirmed funds');
check($r['status']==='NO_AGGREGATE_DISCREPANCY_NOT_CHECKOUT_APPROVAL','not checkout approval');
$json=json_encode($r);
check(!str_contains($json,$order)&&!str_contains($json,$uuid)&&!str_contains($json,$private),'only receipt fingerprints, no private references');

$n=['DS_ORDER'=>$order,'STATUS'=>'VALIDATED','SIGNATURE_VALID'=>1,'IMPORT'=>'10.00'];
$r=D::read(new HistoricalDiagnosticDb('sif_dev',[[],[],[$n],[],[['STATUS'=>'CAPTURED']]]),
    new HistoricalDiagnosticDb('web_dev',[[$member]]),501);
check(in_array('BANK_NOTIFICATION_WITHOUT_VISIBLE_RECEIPT',$r['reasons'],true),'notification-only mismatch');
check($r['orders_without_matched_intent'][0]['signed_journal_states']===['CAPTURED'],'signed evidence without intent surfaced');
check(!str_contains(json_encode($r),$order),'bank order is redacted');

deny(fn()=>D::read(new HistoricalDiagnosticDb('factures',[]),new HistoricalDiagnosticDb('web_dev',[]),501),403);
deny(fn()=>D::read(new HistoricalDiagnosticDb('sif_dev',[],false),new HistoricalDiagnosticDb('web_dev',[]),501),403);
deny(fn()=>D::read(new HistoricalDiagnosticDb('sif_dev',[]),new HistoricalDiagnosticDb('web_dev',[[]],true,true),501),503);
deny(fn()=>D::idpag('501 OR 1=1'),422);
putenv('SIF_ENV=production');
deny(fn()=>D::read(new HistoricalDiagnosticDb('sif_dev',[]),new HistoricalDiagnosticDb('web_dev',[]),501),403);
echo "PASS historical fraction diagnostic: unmatched WEB, proved aggregate (not approval), bank-only evidence, redaction and DEV/read failure boundaries\n";
