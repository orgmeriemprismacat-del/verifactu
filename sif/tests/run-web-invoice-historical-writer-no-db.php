<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\WebInvoiceRelationWriter;
use Prisma\Sif\Service\WebInvoiceRelationOutbox;

final class HistoricalWriterFakePdo extends PDO {
    public array $links=[];
    public string $failure='';
    public int $writes=0;
    public array $sql=[];
    public function __construct(){}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $this->sql[]=$query;
        return $this->failure==='prepare'?false:new HistoricalWriterFakeStatement($this,$query);
    }
}
final class HistoricalWriterFakeStatement extends PDOStatement {
    private array $rows=[];
    private string $state='00000';
    private int $affected=0;
    public function __construct(private HistoricalWriterFakePdo $db,private string $sql){}
    public function execute(?array $params=null):bool{
        if($this->db->failure==='execute')return false;
        if($this->db->failure==='sqlstate'){$this->state='HY000';return true;}
        $p=$params??[];
        if(str_contains($this->sql,'INSERT INTO fact_rels')){
            if($this->db->failure==='network')throw new PDOException('synthetic network outage');
            if($this->db->failure==='insert-false')return false;
            $this->db->writes++;
            $this->db->links[]=['ID'=>9,'FACTURA_RELACIONADA'=>$p[0],'SIF_UUID_FACTURA'=>$p[1],
                'TIPUS_DOCUMENT'=>$p[2],'FORMA_PAGAMENT'=>null,'SYNC_STATE'=>'VERIFIED','IDEMPOTENCY_KEY'=>$p[3]];
            $this->affected=$this->db->failure==='rowcount'?0:1;
        }elseif(str_contains($this->sql,'WHERE LOWER(SIF_UUID_FACTURA)')){
            $this->rows=array_values(array_filter($this->db->links,fn(array $r):bool=>strtolower($r['SIF_UUID_FACTURA'])===$p[0]));
        }elseif(str_contains($this->sql,'WHERE IDEMPOTENCY_KEY IN')){
            $this->rows=array_values(array_filter($this->db->links,fn(array $r):bool=>in_array($r['IDEMPOTENCY_KEY'],$p,true)));
        }else throw new RuntimeException('Unexpected SQL; no mutation outside canonical WEB insertion is allowed');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{
        if($this->db->failure==='fetch-state')$this->state='HY000';
        return $this->rows;
    }
    public function errorCode():?string{return $this->state;}
    public function rowCount():int{return $this->affected;}
}
$n=0;
function checkHistoricalWriter(bool $ok,string $label):void{global$n;if(!$ok)throw new RuntimeException($label);$n++;}
function rejectHistoricalWriter(callable $call,string $code):void{try{$call();}catch(Throwable $e){checkHistoricalWriter($e->getMessage()===$code,$code.': '.$e->getMessage());return;}throw new RuntimeException('Expected '.$code);}
$uuid='00000000-0000-4000-a000-000000000001';
$key='web-sif-group-v1:'.hash('sha256','20|'.$uuid.'|INVOICE');
$case=['uuid_factura'=>$uuid,'source_group'=>20,'document_type'=>'INVOICE','expected_web_link'=>null];
$candidates=[['factura_relacionada'=>20,'idempotency_key'=>$key]];
$writer=new WebInvoiceRelationWriter();$persist=new ReflectionMethod($writer,'persistHistoricalCandidate');
$run=static fn(HistoricalWriterFakePdo $db,array $c)=>$persist->invoke($writer,$db,$uuid,'INVOICE',$candidates,$c);
$db=new HistoricalWriterFakePdo();$run($db,$case);
checkHistoricalWriter($db->writes===1&&count($db->links)===1,'one canonical missing insertion');
checkHistoricalWriter($db->links[0]['FORMA_PAGAMENT']===null&&$db->links[0]['SYNC_STATE']==='VERIFIED','documentary metadata canonical');
$before=$db->links;$run($db,$case);
checkHistoricalWriter($db->writes===1&&$db->links===$before,'ambiguous committed result reread/replayed unchanged');
foreach(['PENDING','REVIEW_REQUIRED']as$state){$db2=new HistoricalWriterFakePdo();$db2->links=$before;$db2->links[0]['SYNC_STATE']=$state;$frozen=$db2->links;rejectHistoricalWriter(fn()=>$run($db2,$case),'EXISTING_LINK_REQUIRES_REVIEW');checkHistoricalWriter($db2->writes===0&&$db2->links===$frozen,'existing state never promoted');}
$db2=new HistoricalWriterFakePdo();$db2->links=$before;$db2->links[0]['FORMA_PAGAMENT']='TRANSFER';$legacyCase=$case;$legacyCase['expected_web_link']=$db2->links[0];$frozen=$db2->links;$run($db2,$legacyCase);
checkHistoricalWriter($db2->links===$frozen&&$db2->writes===0,'explicit full existing metadata preserved');
$db2->links[0]['FORMA_PAGAMENT']=null;rejectHistoricalWriter(fn()=>$run($db2,$legacyCase),'HISTORICAL_EXISTING_LINK_CHANGED');
foreach(['prepare'=>'HISTORICAL_WEB_READ_FAILED','execute'=>'HISTORICAL_WEB_READ_FAILED','sqlstate'=>'HISTORICAL_WEB_READ_FAILED','fetch-state'=>'HISTORICAL_WEB_READ_FAILED','insert-false'=>'HISTORICAL_WEB_WRITE_FAILED','network'=>'synthetic network outage','rowcount'=>'HISTORICAL_WEB_WRITE_FAILED']as$failure=>$code){$failed=new HistoricalWriterFakePdo();$failed->failure=$failure;rejectHistoricalWriter(fn()=>$run($failed,$case),$code);}
checkHistoricalWriter(array_filter($db->sql,static fn(string $sql):bool=>preg_match('/^\s*(UPDATE|DELETE|REPLACE|DROP|TRUNCATE)\b/i',$sql)===1)===[],'no rewrite or destructive SQL');
$scope=new WebInvoiceRelationOutbox();rejectHistoricalWriter(fn()=>$scope->claimForHistorical(new HistoricalWriterFakePdo(),[$uuid]),'HISTORICAL_OUTBOX_SCOPE_REQUIRED');
echo "PASS $n historical canonical persistence assertions (fake PDO, no DB)\n";
