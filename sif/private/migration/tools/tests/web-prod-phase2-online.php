<?php
declare(strict_types=1);
define('PRISMA_WEB2_ONLINE_LIBRARY',true);
require_once dirname(__DIR__).'/web-prod-phase2-online-cron.php';
function onlineOk(bool $ok,string $m):void{if(!$ok)throw new RuntimeException($m);}
function onlineReject(callable $f,string $code):void{try{$f();onlineOk(false,'accepted '.$code);}catch(DomainException $e){onlineOk($e->getMessage()===$code,'wrong error '.$e->getMessage());}}
$spec=['pk'=>['ID'],'cols'=>['ID','DNI','IDPAG','antibug','INSC CURS']];
function srcRow(string $id):array{return ['ID'=>$id,'DNI'=>'12345678Z','IDPAG'=>'109','antibug'=>'2026-01-01 00:00:00','INSC CURS'=>'yes'];}
function targetRow(array $s):array{return $s+['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>null,'PAIS_DOMICILI'=>null,'USOC_PAYMENT_MODEL'=>null];}
function planItem(array $s,array $spec,string $status='DOCUMENT_FIELDS_CANDIDATE'):array{
    return ['key'=>[$s['ID']],'source_hash'=>MigrationInitialSource::digest($s,$spec['cols']),'status'=>$status,
        'before'=>['TIPUS_DOCUMENT'=>null,'PAIS_EMISSOR_DOCUMENT'=>null],'after'=>['TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>'ES'],'proof'=>'ORIGINAL_CHECKSUM'];
}
$ids=['1','2','3','4','5','6','7','8','9','10','11','125548','125549'];$sources=[];$targets=[];$claims=[];$items=[];
foreach($ids as $id){$s=srcRow($id);$i=planItem($s,$spec,$id==='10'?'DEV_MISSING':'DOCUMENT_FIELDS_CANDIDATE');$sources[$id]=$s;$targets[$id]=targetRow($s);$claims[MigrationInitialSource::hash([$id])]=['key_hash'=>MigrationInitialSource::hash([$id]),'row_hash'=>$i['source_hash']];$items[]=$i;}
$targets[1]['IDPAG']='888';$targets[1]['antibug']='2027-01-01 00:00:00';$targets[1]['INSC CURS']='no';
$targets[2]['TIPUS_DOCUMENT']='DNI';$targets[3]=array_replace($targets[3],$items[2]['after']);
$targets[4]['DNI']='00000000T';$targets[5]['PAIS_EMISSOR_DOCUMENT']='FR';
$sources[6]['antibug']='changed';unset($targets[7]);$claims[MigrationInitialSource::hash(['8'])]['row_hash']=str_repeat('f',64);unset($sources[9]);
$targets[11]['TIPUS_DOCUMENT']='';$targets[125548]['IDPAG']='998';$targets[125549]['INSC CURS']='no';
$targets[200000]=targetRow(srcRow('200000'));$sources[200000]=srcRow('200000');
$expected=['WRITTEN','WRITTEN','PRESENT','DOCUMENT_IDENTITY_DRIFT','DOCUMENT_VALUE_DRIFT','SOURCE_DRIFT','TARGET_MISSING','OWNER_DRIFT','SOURCE_MISSING','EXCLUDED','WRITTEN','ORIGINAL_HOLD','ORIGINAL_HOLD'];

final class OnlineStmt extends PDOStatement{
    private array $result=[];private int $count=0;
    function __construct(private OnlinePDO $d,private string $q){}
    public function execute(?array $params=null):bool{[$this->result,$this->count]=$this->d->run($this->q,$params??[]);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->result;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{return $this->result[0]??false;}
    public function closeCursor():bool{return true;}
    public function rowCount():int{return $this->count;}
}
final class OnlinePDO extends PDO{
    public array $writes=[];public array $reads=[];public bool $drift=false;public bool $warning=false;
    function __construct(public string $role,public array $data,public array $claims=[]){}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new OnlineStmt($this,$query);}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{$s=new OnlineStmt($this,$query);$s->execute();return $s;}
    public function getAttribute(int $attribute):mixed{return true;}
    public function inTransaction():bool{return true;}
    function run(string $q,array $a):array{
        if(str_starts_with($q,'SELECT ')&&str_contains($q,' FROM inscripcions')){
            $this->reads[]=$a;onlineOk(!array_intersect($a,['10','125548','125549','200000']),'locked or read noncandidate/hold/new ID');
            if($this->role==='web')onlineOk(str_ends_with($q,' FOR UPDATE')&&str_contains($q,'FORCE INDEX (PRIMARY)'),'missing target row lock');
            else onlineOk(!str_contains($q,'FOR UPDATE'),'source lock');
            $rows=array_intersect_key($this->data,array_fill_keys($a,true));ksort($rows,SORT_NUMERIC);return [array_values($rows),0];
        }
        onlineOk($this->role==='web','source mutation');
        if(str_contains($q,'FROM prisma_web_origin')){
            onlineOk($a[0]==='inscripcions'&&str_ends_with($q,'FOR UPDATE'),'claim lock');$rows=array_intersect_key($this->claims,array_fill_keys(array_slice($a,1),true));return [array_values($rows),0];
        }
        if(str_starts_with($q,'UPDATE ')){
            onlineOk(str_starts_with($q,'UPDATE inscripcions SET TIPUS_DOCUMENT=?,PAIS_EMISSOR_DOCUMENT=?,antibug=antibug WHERE ID IN (')&&$a[0]==='DNI'&&$a[1]==='ES','unexpected write');
            $ids=array_slice($a,2);foreach($ids as $id){
                onlineOk(in_array($id,['1','2','11'],true),'unexpected write ID');$this->data[$id]['TIPUS_DOCUMENT']=$a[0];$this->data[$id]['PAIS_EMISSOR_DOCUMENT']=$a[1];
                if($this->drift)$this->data[$id]['IDPAG']='changed';
                $this->writes[]=$id;
            }return [[],count($ids)];
        }
        if($q==='SHOW WARNINGS')return [$this->warning?[['Warning',1234,'private message']]:[],0];
        throw new RuntimeException('unexpected SQL');
    }
}
$g=new OnlinePDO('gestio',$sources);$w=new OnlinePDO('web',$targets,$claims);
$out=WebProdPhase2Online::slice($g,$w,$spec,$items);
onlineOk(array_column($out,'outcome')===$expected,'row classifications');
onlineOk($w->writes===['1','2','11'],'only eligible and partial rows written');
foreach(['1','2','11'] as $id){$t=array_replace($targets[$id],['TIPUS_DOCUMENT'=>'DNI','PAIS_EMISSOR_DOCUMENT'=>'ES']);onlineOk($w->data[$id]===$t,'non-document alteration');}
foreach(array_diff(array_keys($targets),[1,2,11]) as $id)onlineOk($w->data[$id]===$targets[$id],'excluded, held or new row altered');
$again=WebProdPhase2Online::slice($g,$w,$spec,$items);onlineOk(count($w->writes)===3&&count(array_filter($again,fn($x)=>$x['outcome']==='PRESENT'))===4,'retry not idempotent');
$bad=new OnlinePDO('web',$targets,$claims);$bad->drift=true;onlineReject(fn()=>WebProdPhase2Online::slice($g,$bad,$spec,$items),'WEB2O_READBACK_DRIFT');
$bad=new OnlinePDO('web',$targets,$claims);$bad->warning=true;onlineReject(fn()=>WebProdPhase2Online::slice($g,$bad,$spec,$items),'WEB2O_WRITE_WARNING_OR_COUNT');
$now=1800000000;$hash=str_repeat('a',64);
$backup=['database'=>'web','includes_inscripcions'=>true,'backup_at'=>gmdate('c',$now-10),'backup_reference'=>'export actual test'];
WebProdPhase2Online::backup($backup,'web',$now);
onlineReject(fn()=>WebProdPhase2Online::backup(array_replace($backup,['includes_inscripcions'=>false]),'web',$now),'WEB2O_BACKUP_RECEIPT');
onlineReject(fn()=>WebProdPhase2Online::backup($backup,'web_prisma',$now),'WEB2O_BACKUP_RECEIPT');
onlineReject(fn()=>WebProdPhase2Online::backup(array_replace($backup,['backup_at'=>gmdate('c',$now-172801)]),'web',$now),'WEB2O_BACKUP_RECEIPT');
$permit=WebProdPhase2Online::permitTemplate($hash,$hash,$now);WebProdPhase2Online::permit($permit,$hash,$hash,$now);
onlineReject(fn()=>WebProdPhase2Online::permit(array_replace($permit,['online_row_batches'=>false]),$hash,$hash,$now),'WEB2O_PERMIT');
onlineReject(fn()=>WebProdPhase2Online::permit(array_replace($permit,['expires_at'=>$now-1]),$hash,$hash,$now),'WEB2O_PERMIT');
onlineReject(fn()=>WebProdPhase2Online::permit($permit,str_repeat('b',64),$hash,$now),'WEB2O_PERMIT');
onlineReject(fn()=>WebProdPhase2Online::permit($permit,$hash,str_repeat('c',64),$now),'WEB2O_PERMIT');
$rows=0;for($i=0;$i<WebProdPhase2Online::SLICES;$i++){[$page,$offset,$n]=WebProdPhase2Online::part($i);onlineOk($page*500+$offset===$rows,'cursor gap');$rows+=$n;}
onlineOk($rows===118986&&WebProdPhase2Online::part(2379)===[237,450,36],'exact sealed coverage');
$s=WebProdPhase2Online::initial($hash);
while(count($items)<50){$id=(string)(30000+count($items));$items[]=planItem(srcRow($id),$spec,'DEV_MISSING');$out[]=['id'=>$id,'outcome'=>'EXCLUDED'];}
$r=['binding'=>$hash,'slice'=>0,'batch_sha256'=>$hash,'outcomes'=>$out];
$advanced=WebProdPhase2Online::advance($s,$r,$items,$hash);
onlineOk($advanced['slice']===1&&$advanced['rows']===50&&$advanced['written']===3&&$advanced['present']===1&&$advanced['original_holds']===2&&$advanced['new_holds']===6,'checkpoint totals');
onlineReject(fn()=>WebProdPhase2Online::advance($advanced,$r,$items,$hash),'WEB2O_CHUNK_RECEIPT');
$r['outcomes'][11]['outcome']='WRITTEN';onlineReject(fn()=>WebProdPhase2Online::advance($s,$r,$items,$hash),'WEB2O_RECEIPT_HOLD');
$e=new PDOException('test');$e->errorInfo=['HY000',1205,'test'];onlineOk(WebProdPhase2Online::contention($e),'lock retry');
echo "WEB2 ONLINE CONTRACT AND MOCK TRANSACTION PASS\n";
