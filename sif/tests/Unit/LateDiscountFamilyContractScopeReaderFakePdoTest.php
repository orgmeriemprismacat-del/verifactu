<?php

declare(strict_types=1);
foreach(['Exception/SifException','Service/CourseCommercialReceiptScope','Service/SharedReceiptCommercialParticipantPolicy',
    'Service/LateDiscountFamilyData','Service/LateDiscountFamilyContractScopeReader'] as $path)require_once __DIR__.'/../../src/'.$path.'.php';
use Prisma\Sif\Service\LateDiscountFamilyContractScopeReader as Reader;
function familyUuid(int $n):string{return sprintf('%08d-1111-4111-8111-111111111111',$n);}
final class FamilyScopeDb extends PDO {
    public bool $active=true,$failPrepare=false,$failExecute=false;
    public array $headers=[],$lines=[],$links=[],$operations=[],$commercial=[],$parties=[],$corrections=[],$sql=[];
    public function __construct(){}
    public function inTransaction():bool{return $this->active;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{
        if($this->failPrepare)return false;
        if(!str_starts_with($sql,'SELECT '))throw new LogicException('Contract reader must never write.');
        if(!str_contains($sql,'SELECT DISTINCT')&&!str_contains($sql,'FOR UPDATE'))throw new LogicException('Unprotected source');
        $this->sql[]=$sql;return new FamilyScopeStmt($this,$sql);
    }
}
final class FamilyScopeStmt extends PDOStatement {
    private array $args=[];
    public function __construct(private FamilyScopeDb $db,private string $sql){}
    public function execute(?array $args=null):bool{$this->args=$args??[];return !$this->db->failExecute;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{
        $s=$this->sql;$p=$this->args;$db=$this->db;
        if(str_contains($s,'SELECT DISTINCT fl.UUID_FACTURA')){
            $ids=[];foreach($db->lines as $invoice=>$lines)foreach($lines as $l)if(($l['SOURCE_TYPE']??null)==='INSCRIPCIO'&&(string)$l['SOURCE_ID']===(string)$p[0])$ids[$invoice]=true;
            ksort($ids);return array_map(static fn(string $id):array=>['UUID_FACTURA'=>$id],array_keys($ids));
        }
        if(str_contains($s,'SELECT DISTINCT col.UUID_OPERATION')){
            $ids=[];foreach($p as $invoice)foreach($db->links[$invoice]??[] as $l)$ids[$l['UUID_OPERATION']]=true;
            ksort($ids);return array_map(static fn(string $id):array=>['UUID_OPERATION'=>$id],array_keys($ids));
        }
        if(str_contains($s,'FROM commercial_operation WHERE'))return isset($db->operations[$p[0]])?[$db->operations[$p[0]]]:[];
        if(str_contains($s,'FROM factura WHERE'))return isset($db->headers[$p[0]])?[$db->headers[$p[0]]]:[];
        if(str_contains($s,'FROM factura_rectificacio'))return $db->corrections[$p[0]]??[];
        if(str_contains($s,'FROM factura_linia WHERE'))return $db->lines[$p[0]]??[];
        if(str_contains($s,'FROM operation_line_invoice_link'))return $db->links[$p[0]]??[];
        if(str_contains($s,'FROM commercial_operation_line WHERE UUID_LINE'))return isset($db->commercial[$p[0]])?[$db->commercial[$p[0]]]:[];
        if(str_contains($s,'FROM commercial_operation_party'))return array_values(array_filter($db->parties[$p[0]]??[],static fn(array $r):bool=>$r['PARTY_ROLE']==='PAYER'));
        if(str_contains($s,'FROM commercial_operation_line l JOIN')){
            $rows=[];foreach($db->commercial as $l){if($l['UUID_OPERATION']!==$p[0])continue;
                foreach($db->parties[$p[0]]??[] as $party)if($party['PARTY_KEY']===$l['PARTICIPANT_PARTY_KEY'])$rows[]=$l+$party;
            }return $rows;
        }
        throw new LogicException('Unhandled family SQL: '.$s);
    }
}
function scopeFixture(bool $shared=false,int $invoiceCount=2):array{
    $db=new FamilyScopeDb();$funds=[];
    for($i=1;$i<=$invoiceCount;$i++){
        $invoice=familyUuid(100+$i);$op=familyUuid($shared?1:$i);$line=familyUuid($shared?201:200+$i);
        $net=$shared?'40.00':'50.00';$total=$shared?'90.00':$net;
        $db->headers[$invoice]=['UUID_FACTURA'=>$invoice,'TOTAL'=>$total,'TIPUS_FACTURA'=>'F1','TIPUS_SERIE'=>'A','ESTAT_FACTURA'=>'ISSUED'];
        $db->lines[$invoice]=[['ID'=>(string)(1000+$i),'UUID_FACTURA'=>$invoice,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'71','TOTAL'=>$net,'DESC_IMPORT'=>'0.00']];
        $db->links[$invoice]=[['UUID_LINE'=>$line,'FACTURA_LINE_ID'=>(string)(1000+$i),'LINK_TYPE'=>'MATERIALISED_AS','LINKED_AMOUNT'=>$net,'UUID_OPERATION'=>$op]];
        $db->operations[$op]=['UUID_OPERATION'=>$op,'SOURCE_TYPE'=>$shared?'GRUP_INVOICE':'CURS_PAYMENT',
            'SOURCE_ID'=>$shared?'IDPAG:77':'ID_INSC:71|IDPAG:77|PAID_BEFORE:'.(($i-1)*5000),
            'NET_AMOUNT'=>$shared?'150.00':'50.00','CURRENCY'=>'EUR','PRICE_SNAPSHOT_JSON'=>$shared?'{}':json_encode([
                'source'=>'legacy_pending_balance','contract_total'=>'100.00','paid_before'=>$i===1?'0.00':'50.00','requested_amount'=>'50.00'])];
        $db->commercial[$line]=['UUID_LINE'=>$line,'UUID_OPERATION'=>$op,'LINE_TYPE'=>'PRODUCT','PRODUCT_TYPE'=>'CURS',
            'PRODUCT_CODE'=>'101','PRODUCT_EDITION'=>'2026-11','PARTICIPANT_PARTY_KEY'=>$shared?'legacy-inscription:71':'person1',
            'NET_AMOUNT'=>$shared?'100.00':'50.00','SNAPSHOT_JSON'=>json_encode(['source_type'=>'INSCRIPCIO','source_id'=>71])];
        if($shared){
            $other=familyUuid(299);$db->lines[$invoice][]=['ID'=>'1099','UUID_FACTURA'=>$invoice,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'72','TOTAL'=>'50.00','DESC_IMPORT'=>'0.00'];
            $db->links[$invoice][]=['UUID_LINE'=>$other,'FACTURA_LINE_ID'=>'1099','LINK_TYPE'=>'MATERIALISED_AS','LINKED_AMOUNT'=>'50.00','UUID_OPERATION'=>$op];
            $db->commercial[$other]=['UUID_LINE'=>$other,'UUID_OPERATION'=>$op,'LINE_TYPE'=>'PRODUCT','PRODUCT_TYPE'=>'CURS','PRODUCT_CODE'=>'101','PRODUCT_EDITION'=>'2026-11',
                'PARTICIPANT_PARTY_KEY'=>'legacy-inscription:72','NET_AMOUNT'=>'50.00','SNAPSHOT_JSON'=>json_encode(['source_type'=>'INSCRIPCIO','source_id'=>72])];
            $db->parties[$op]=[['PARTY_KEY'=>'payer-entity','PARTY_ROLE'=>'PAYER','NIF_CIF'=>'B12345678'],
                ['PARTY_KEY'=>'legacy-inscription:71','PARTY_ROLE'=>'PARTICIPANT'],['PARTY_KEY'=>'legacy-inscription:72','PARTY_ROLE'=>'PARTICIPANT']];
        }
        if($i===1)$funds[]=['uuid_movement'=>familyUuid(500),'uuid_factura'=>$invoice,'invoice_line_id'=>1000+$i,'amount_cents'=>5000];
    }
    return [$db,['status'=>'PENDING_COMMERCIAL_REVIEW','id_insc'=>71,'idpag'=>77,'request_id'=>familyUuid(900),
        'uuid_payment'=>familyUuid(800),'source_fingerprint'=>str_repeat('a',64),'snapshot'=>['funds'=>$funds]]];
}
$n=0;$ok=static function(bool $v,string $label)use(&$n):void{if(!$v)throw new RuntimeException('Family scope FAIL: '.$label);++$n;};
$deny=static function(Closure $fn,string $label)use($ok):void{try{$fn();}catch(DomainException|LogicException|RuntimeException|JsonException $e){$ok(true,$label);return;}throw new RuntimeException('Expected denial '.$label);};
$reader=new Reader();[$db,$intake]=scopeFixture();$r=$reader->inspect($db,$intake);
$ok($r['before_net_cents']===10000,'two 50 invoices retain full 100 contractual price');
$ok($r['family_source']['covered_net_cents']===10000&&$r['family_source']['unbilled_net_cents']===0,'complete materialization');
$ok(count($r['family_source']['invoices'])===2,'both original invoices frozen');
$ok($r['invoice_uuid']===null&&$r['invoice_line_id']===null,'family never masquerades as a single F1');
$ok(str_starts_with($r['line_ref'],'UC090.FAMILY.'),'explicit family source reference');
$ok($r['financial_effect_authorized']===false&&$r['fiscal_effect_authorized']===false,'quote authorizes no effect');
$ok($reader->inspect($db,$intake)['original_quote_hash']===$r['original_quote_hash'],'stable repeated quote');
[$partial,$pi]=scopeFixture(false,1);$q=$reader->inspect($partial,$pi);
$ok($q['before_net_cents']===10000&&$q['family_source']['covered_net_cents']===5000,'one fraction not full contract');
$ok($q['family_source']['unbilled_net_cents']===5000,'separate unbilled debt');
[$group,$gi]=scopeFixture(true,1);$g=$reader->inspect($group,$gi);
$ok($g['before_net_cents']===10000,'group member contract not whole shared total150');
$ok($g['family_source']['covered_net_cents']===4000&&$g['family_source']['unbilled_net_cents']===6000,'only own shared attribution counted');
$ok($g['affected_enrollment_ids']===[71,72],'all touched enrollments discovered');
$ok($g['family_source']['invoices'][familyUuid(101)]['header']['TOTAL']==='90.00','complete shared original retained');
$op=familyUuid(1);$group->operations[$op]['SOURCE_TYPE']='PACK_PAYMENT';$group->operations[$op]['SOURCE_ID']='IDPAG:77|PACK:10';
$group->parties[$op]=[['PARTY_KEY'=>'payer-entity','PARTY_ROLE'=>'PAYER','NIF_CIF'=>'B12345678']];
foreach($group->commercial as &$line)$line['PARTICIPANT_PARTY_KEY']='payer-entity';unset($line);
$ok($reader->inspect($group,$gi)['before_net_cents']===10000,'PACK shared policy reused with actual member net');
$mutate=static function(Closure $change,string $label)use($reader,$deny):void{[$d,$i]=scopeFixture();$change($d,$i);$deny(fn()=>$reader->inspect($d,$i),$label);};
$mutate(static function($d,&$i){$d->operations[familyUuid(2)]['PRICE_SNAPSHOT_JSON']=json_encode(['source'=>'legacy_pending_balance','contract_total'=>'101.00','paid_before'=>'50.00','requested_amount'=>'50.00']);},'fractional prices disagree');
$mutate(static function($d,&$i){$d->operations[familyUuid(1)]['CURRENCY']='USD';},'wrong currency');
$mutate(static function($d,&$i){$d->commercial[familyUuid(202)]['PRODUCT_EDITION']='2027-01';},'mixed contract edition');
$mutate(static function($d,&$i){$d->links[familyUuid(101)][0]['LINKED_AMOUNT']='49.99';},'incomplete net materialization');
$mutate(static function($d,&$i){$d->links[familyUuid(101)][]=$d->links[familyUuid(101)][0];},'duplicate line coverage');
$mutate(static function($d,&$i){$d->headers[familyUuid(101)]['ESTAT_FACTURA']='CANCELLED';},'invalid original state');
$mutate(static function($d,&$i){$d->corrections[familyUuid(101)]=[['UUID_FACTURA_RECTIFICATIVA'=>familyUuid(600)]];},'prior corrections cannot be silently reinterpreted');
$mutate(static function($d,&$i){$d->operations[familyUuid(1)]['SOURCE_ID']='ID_INSC:72|IDPAG:77|PAID_BEFORE:0';},'contract belongs to another enrollment');
$mutate(static function($d,&$i){$d->lines[familyUuid(101)][0]['TOTAL']=50.0;},'inexact floating money denied');
$mutate(static function($d,&$i){$i['snapshot']['funds'][0]['invoice_line_id']=9999;},'original request anchor not in family');
$mutate(static function($d,&$i){$d->active=false;},'must hold transaction');
$mutate(static function($d,&$i){$d->failPrepare=true;},'query prepare errors are not empty family');
$mutate(static function($d,&$i){$d->failExecute=true;},'query execute errors are not empty family');
$mutate(static function($d,&$i){$d->headers[familyUuid(101)]['TOTAL']='49.00';},'header and lines disagree');
$opLock=null;$invoiceLock=null;foreach($db->sql as $idx=>$sql){if($opLock===null&&str_contains($sql,'FROM commercial_operation WHERE'))$opLock=$idx;if($invoiceLock===null&&str_contains($sql,'FROM factura WHERE'))$invoiceLock=$idx;}
$ok(is_int($opLock)&&is_int($invoiceLock)&&$opLock<$invoiceLock,'operation locks precede fiscal row locks');
echo "$n PASS / 0 FAIL\n";
