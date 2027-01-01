<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupedUc004Coverage;
use Prisma\Sif\Service\Uc004InvoiceLinkExclusionRecovery as Recovery;
use Prisma\Sif\Service\Uc004MultilineModel as Model;
use Prisma\Sif\Service\Uc004MultilineInvoiceLinkScope as Scope;
use Prisma\Sif\Service\SharedInvoicePaymentLinkScope as Shared;

function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function reject(callable $fn,string $label):void {try{$fn();}catch(SifException $e){check($e->getCode()===409,$label);return;}throw new RuntimeException('Expected blocked: '.$label);}

const ROOT='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
const KEY='INTRANET|FACTURA_ABANS_COBRAR|SEL:fixture';
function scope(bool $group=false):array {
    $s=['uuid_factura'=>ROOT,'kind'=>$group?'GRUP':Scope::KIND,'fiscal_document'=>ROOT,'replacement_preflight_ready'=>true,
        'bank_review_required'=>false,'pending_cents'=>10000,'members'=>[
            ['id_insc'=>11,'idpag'=>101,'pending_cents'=>4000,'bank_review_required'=>false],
            ['id_insc'=>12,'idpag'=>$group?101:102,'pending_cents'=>6000,'bank_review_required'=>false]]];
    if($group)$s+=['shared_idpag'=>101,'shared_native'=>true,'shared_invoices'=>[['uuid_factura'=>ROOT,'allocated_before'=>'0.00']]];
    return $s;
}
function profile(array $s):string {
    $tax=['iva_regim'=>'EXEMPT','iva_pct'=>'0.00','iva_import'=>'0.00','exemption_reason'=>'E1'];
    $base=['uc004_invoice_before_payment'=>1,'emesa_abans_cobrament'=>1,'source_channel'=>'INTRANET','series'=>'A','type'=>'F1','idempotency_key'=>KEY,
        'uc004_context'=>['line_schema'=>GroupedUc004Coverage::SCHEMA,'billing_entity_id'=>1,'inscription_ids'=>[11,12],
            'participant_detail'=>'Realitzat per: A i B.','additional_detail'=>'','course_title'=>'Curs'],
        'lines'=>[['concept'=>'Curs','detail'=>'Realitzat per: A i B.','quantity'=>'1.00','unit_price'=>'100.00','base'=>'100.00',
            'source_type'=>'CURS','import_base'=>'100.00','discount_amount'=>'0.00','taxable_base'=>'100.00','total'=>'100.00']+$tax],
        'totals'=>['import_base'=>'100.00','discount'=>'0.00','taxable_base'=>'100.00','total'=>'100.00']+$tax,
        'relations'=>array_map(static fn($m)=>['source_type'=>'INSCRIPCIO','source_id'=>$m['id_insc'],'idpag'=>$m['idpag'],
            'relation_type'=>'ORIGIN','uc004_amount'=>$m['pending_cents']===4000?'40.00':'60.00'],$s['members'])];
    return json_encode(Model::apply($base,['course_discount'=>'0.00','free_lines'=>[]]),JSON_THROW_ON_ERROR);
}

// Unit-level PDO contract fixtures only: no DEV connections, no bank, no
// publication, no SMTP, no fiscal writes. SQL dialect/locking still needs MySQL.
final class ExclusionFixture extends PDO {
    public array $reads=[];public bool $tx=true;public ?string $blocked=null;public ?array $blocks=null;
    public function __construct(public array $scope){}
    public function inTransaction():bool{return $this->tx;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new ExclusionStatement($this,$query);}
    public function result(string $q,array $args):array {
        if(!str_starts_with($q,'SELECT '))throw new RuntimeException('Recovery must not write');
        $this->reads[]=$q;
        if($this->blocked!==null&&str_contains($q,$this->blocked))return [['FOREIGN'=>'evidence']];
        if(str_starts_with($q,'SELECT TOTAL,TIPUS_FACTURA'))return [['TOTAL'=>'100.00','TIPUS_FACTURA'=>'F1','EMESA_ABANS_COBRAMENT'=>1,'ESTAT_FACTURA'=>'ISSUED','ESTAT_COBRAMENT'=>'PENDING','IDEMPOTENCY_KEY'=>KEY]];
        if(str_starts_with($q,'SELECT IDEMPOTENCY_KEY'))return [['IDEMPOTENCY_KEY'=>KEY]];
        if(str_starts_with($q,'SELECT BILLING_SNAPSHOT_JSON'))return [['BILLING_SNAPSHOT_JSON'=>profile($this->scope)]];
        if(str_contains($q,'FROM invoice_before_payment_coverage'))return [['UUID_FACTURA'=>ROOT]];
        if(str_contains($q,'FROM payment_link_source_block'))return $this->blocks??[['SOURCE_TYPE'=>Shared::isShared($this->scope)?$this->scope['kind']:'CURS','SOURCE_ID'=>(string)(Shared::isShared($this->scope)?101:((int)$args[0]-90)),'REASON_CODE'=>'INVOICE_COVERAGE']];
        return [];
    }
}
final class ExclusionStatement extends PDOStatement {
    public function errorCode():?string{return '00000';}
    private array $rows=[];
    public function __construct(private ExclusionFixture $db,private string $sql){}
    public function execute(?array $params=null):bool {$this->rows=$this->db->result($this->sql,$params??[]);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function closeCursor():bool{return true;}
}

$flags=['SIF_ENV'=>'development','SIF_INVOICE_PAYMENT_LINK_DEV_ENABLED'=>'1','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1',
    'SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0'];
$previous=[];foreach($flags as $k=>$v){$previous[$k]=getenv($k);putenv($k.'='.$v);}
try {
    foreach([false,true] as $group){
        $s=scope($group);$db=new ExclusionFixture($s);
        check(Recovery::members($s)===[11=>101,12=>$group?101:102],$group?'native group scope':'native ordinary scope');
        Recovery::assertReusable($db,$s);check(count($db->reads)>15,'read-only full custody contract '.$s['kind']);
        if($group){$db=new ExclusionFixture($s);Shared::blockOriginal($db,$s,false,'unit');check(count($db->reads)>15,'existing group block retained under guarded publication');}
        foreach(['FROM payment_allocation','FROM factura_rectificacio','FROM invoice_payment_link_event e','FROM fact_rels','FROM factura_linia','FROM commercial_course_invoice_coverage','FROM commercial_operation WHERE','FROM invoice_payment_link WHERE','FROM redsys_payment_intent','FROM payment_transaction','FROM enrollment_fund_movement'] as $point){
            $db=new ExclusionFixture($s);$db->blocked=$point;reject(fn()=>Recovery::assertReusable($db,$s),'competing '.$point.' '.$s['kind']);
        }
        $db=new ExclusionFixture($s);$db->blocked='FROM invoice_before_payment_coverage';reject(fn()=>Recovery::assertReusable($db,$s),'alien or missing original claim');
        $db=new ExclusionFixture($s);$db->blocks=[['SOURCE_TYPE'=>$group?'GRUP':'CURS','SOURCE_ID'=>$group?'101':'11','REASON_CODE'=>'WITHDRAWAL']];reject(fn()=>Recovery::assertReusable($db,$s),'withdrawal is never recovery');
        $db=new ExclusionFixture($s);$db->blocks=[];reject(fn()=>Recovery::assertReusable($db,$s),'no invented exclusion');
        foreach(['partial_coverage'=>true,'bank_review_required'=>true,'historical_lots'=>['old'],'pending_cents'=>10001,'fiscal_document'=>'other','replacement_preflight_ready'=>false] as $key=>$value){$bad=$s;$bad[$key]=$value;reject(fn()=>Recovery::members($bad),'reject '.$key);}
        $bad=$s;$bad['members'][0]['original_pending_cents']=5000;reject(fn()=>Recovery::members($bad),'no uncovered debt');
        $bad=$s;$bad['members'][0]['bank_review_required']=true;reject(fn()=>Recovery::members($bad),'member bank review is never recovery');
        $bad=$s;$bad['members'][0]['shared_paid_before_cents']=1;reject(fn()=>Recovery::members($bad),'prior member receipt not supported');
        $db=new ExclusionFixture($s);$db->tx=false;reject(fn()=>Recovery::assertReusable($db,$s),'require owning transaction');
    }
    $pack=scope(true);$pack['kind']='PACK';$db=new ExclusionFixture($pack);Shared::blockOriginal($db,$pack,false,'unit');check(count($db->reads)>15,'native PACK original exclusion retained');
    $db=new ExclusionFixture($pack);$db->blocks=[['SOURCE_TYPE'=>'GRUP','SOURCE_ID'=>'101','REASON_CODE'=>'INVOICE_COVERAGE']];reject(fn()=>Shared::blockOriginal($db,$pack,false,'unit'),'never reuse another shared family type');
    $bad=scope(true);$bad['shared_invoices'][]=['uuid_factura'=>ROOT,'allocated_before'=>'0.00'];reject(fn()=>Recovery::members($bad),'no multiple shared roots');
    $bad=scope();$bad['members'][1]['idpag']=101;reject(fn()=>Recovery::members($bad),'no ambiguous ordinary shared IDPAG');
    putenv('SIF_INVOICE_PAYMENT_LINK_DEV_ENABLED=0');$s=scope();$db=new ExclusionFixture($s);reject(fn()=>Recovery::assertReusable($db,$s),'existing publication gate must be open');check($db->reads===[],'closed gate performs no SQL');
    $service=file_get_contents(__DIR__.'/../src/Service/InvoicePaymentLinkService.php');
    $history=strpos($service,'SELECT ID FROM invoice_payment_link_event WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE');
    $insert=strpos($service,'INSERT INTO invoice_payment_link (UUID_FACTURA');
    check($history!==false&&$insert!==false&&$history<$insert,'custody history check precedes first physical link insert');
} finally {foreach($previous as $k=>$v)putenv($v===false?$k:$k.'='.$v);}
