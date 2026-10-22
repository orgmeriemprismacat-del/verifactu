<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\LegacyDivergenceContract as C;
use Prisma\Sif\Repository\PdoLegacyDivergenceStore;

final class FakeLedgerPdo extends PDO {
    public bool $active=false;
    public array $events=[], $row=[], $log=[];
    public ?Closure $tamperAudit = null;
    public function __construct(public ?Closure $mutate=null) {}
    public function prepare(string $query,array $options=[]): PDOStatement|false { return new FakeLedgerStatement($this,$query); }
    public function inTransaction():bool { return $this->active; }
    public function beginTransaction():bool {$this->active=true;return true;}
    public function commit():bool {$this->active=false;return true;}
    public function rollBack():bool {$this->active=false;return true;}
    public function executeFake(string $query,array $args):array {
        $this->log[]=[$query,$args];
        if(str_contains($query,'information_schema.TABLES'))
            return array_map(static fn($table)=>['TABLE_NAME'=>$table,'ENGINE'=>'InnoDB'],$args);
        if(str_contains($query,'GET_LOCK')||str_contains($query,'RELEASE_LOCK'))return [[1]];
        if(str_contains($query,'FROM reconciliation_item i')){
            $row=$this->row;
            if($this->mutate!==null)$row=($this->mutate)($row);
            return [$row];
        }
        if(str_contains($query,'SELECT CHANGESET_JSON')&&str_contains($query,'ORDER BY ID DESC')){
            if($this->events===[])return [];
            $e=end($this->events);
            $row=['CHANGESET_JSON'=>C::json($e),'UUID_EVENT'=>$e['uuid_event'],
                'RESOURCE_ID'=>$e['uuid_item'],'RESULT'=>$e['result'],'AFTER_HASH'=>$e['after_hash']];
            return [$this->tamperAudit===null ? $row : ($this->tamperAudit)($row)];
        }
        if(str_contains($query,'SELECT CHANGESET_JSON'))return [];
        throw new RuntimeException('Unexpected mock query '.$query);
    }
}
final class FakeLedgerStatement extends PDOStatement {
    private array $rows=[];private int $index=0;
    public function __construct(private FakeLedgerPdo $db,private string $sql){}
    public function execute(?array $params=null):bool{$this->rows=$this->db->executeFake($this->sql,$params??[]);return true;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return $this->rows[$this->index++]??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetchColumn(int $column=0):mixed{return $this->rows?array_values($this->rows[0])[$column]??false:false;}
}
$pass=0;
function check(bool $true,string $name):void{global $pass;if(!$true)throw new RuntimeException('FAIL '.$name);$pass++;echo "PASS $name\n";}
function rejects(callable $task,string $name,int $code=409):void {
    try{$task();}catch(Throwable $e){check($e->getCode()===$code,$name);return;}
    throw new RuntimeException('FAIL expected exception '.$name);
}
$uuid='00000000-0000-4000-8000-000000000001';
$ref=str_repeat('c',64);
$code='REFERENCE_PRESENT_NOT_FINANCIALLY_VERIFIED';
$d=['source_type'=>'INSCRIPCIO','source_id'=>'5','uuid_factura'=>$uuid,'relation_type'=>'ORIGIN','diagnostic_code'=>$code,'resolution_status'=>'NOT_VERIFIED'];
$json=['reference'=>$ref,'code'=>$code,'evidence'=>$d];
$json['hash']=hash('sha256',json_encode($json,JSON_THROW_ON_ERROR));
$row=['UUID_ITEM'=>$uuid,'UUID_RUN'=>C::stableUuid('batch'),'ITEM_TYPE'=>'LEGACY_IDENTITY',
    'SOURCE_REFERENCE'=>$ref,'DIFFERENCE_CODE'=>$code,'DIFFERENCE_JSON'=>json_encode($json,JSON_THROW_ON_ERROR),
    'RESOLUTION_STATUS'=>'PENDING','STATUS'=>'COMPLETED','RECONCILIATION_TYPE'=>'SIF_LEGACY_IDENTITY',
    'SOURCE_SYSTEM'=>'SIF_WEB','SUMMARY_JSON'=>'{"environment":"test"}'];
$db=new FakeLedgerPdo();$db->row=$row;
$store=new PdoLegacyDivergenceStore($db,'test');
$item=$store->item($uuid);
check(($item['target']['relation_type']??null)==='ORIGIN'&&($item['diagnostic']['diagnostic_code']??null)===$code,'valid frozen item reconstructs original relation');
check($item['scope']===C::scope(['invoice_uuids'=>[$uuid],'enrollment_ids'=>[5]]),'scope uses frozen enrollment and invoice');
check($item['base_evidence_hash']===$json['hash'],'immutable SHA256 from producer survives');
$changedOrder=new FakeLedgerPdo(static function(array $r):array{
    $original=json_decode($r['DIFFERENCE_JSON'],true,64,JSON_THROW_ON_ERROR);
    $original['evidence']=array_reverse($original['evidence'],true);
    $r['DIFFERENCE_JSON']=json_encode(array_reverse($original,true),JSON_THROW_ON_ERROR);
    return $r;
});$changedOrder->row=$row;
check((new PdoLegacyDivergenceStore($changedOrder,'test'))->item($uuid)['version']===$item['version'],'JSON key reordering is not false corruption');
foreach(['SOURCE_REFERENCE'=>$ref.'1','DIFFERENCE_CODE'=>'OTHER'] as $column=>$bad){
    $fault=new FakeLedgerPdo(static function(array $r)use($column,$bad):array{$r[$column]=$bad;return $r;});$fault->row=$row;
    rejects(fn()=>(new PdoLegacyDivergenceStore($fault,'test'))->item($uuid),'mismatched frozen '.$column);
}
$changeCode=new FakeLedgerPdo(static function(array $r):array{
    $raw=json_decode($r['DIFFERENCE_JSON'],true,64,JSON_THROW_ON_ERROR);
    $raw['code']='DIFFERENT';
    $raw['hash']=hash('sha256',json_encode(['reference'=>$raw['reference'],'code'=>$raw['code'],'evidence'=>$raw['evidence']],JSON_THROW_ON_ERROR));
    $r['DIFFERENCE_JSON']=json_encode($raw,JSON_THROW_ON_ERROR);
    $r['DIFFERENCE_CODE']='DIFFERENT';
    return $r;
});$changeCode->row=$row;
rejects(fn()=>(new PdoLegacyDivergenceStore($changeCode,'test'))->item($uuid),'internally rehashed code cannot override diagnostic');
rejects(fn()=>(new PdoLegacyDivergenceStore($db,'production'))->item($uuid),'foreign environment denied',403);
$badPayload=new FakeLedgerPdo(static function(array $r):array{
    $original=json_decode($r['DIFFERENCE_JSON'],true,64,JSON_THROW_ON_ERROR);
    $original['hash']=str_repeat('f',64);$r['DIFFERENCE_JSON']=json_encode($original,JSON_THROW_ON_ERROR);return $r;
});$badPayload->row=$row;
rejects(fn()=>(new PdoLegacyDivergenceStore($badPayload,'test'))->item($uuid),'corrupt original hash rejected');
// Missing terminal evidence must not silently imply a resolved item.
$db->row['RESOLUTION_STATUS']='RESOLVED';
rejects(fn()=> $store->item($uuid),'resolved item without any terminal event rejected');
$db->row['RESOLUTION_STATUS']='PENDING';
$terminal=$item;$terminal['sequence']++;$terminal['result']='MATCHED';$terminal['resolution_status']='RESOLVED';
unset($terminal['version']);$terminal['version']=C::hash($terminal);
$event=['uuid_event'=>C::stableUuid('terminal'), 'uuid_item'=>$uuid,'result'=>'RESOLVED',
    'response'=>['uuid_item'=>$uuid,'resolution_status'=>'RESOLVED','version'=>$terminal['version']],
    'item_state'=>$terminal,'after_hash'=>$terminal['version']];$db->events[]=$event;
rejects(fn()=> $store->item($uuid),'terminal event without matching persisted state is rejected');
$db->row['RESOLUTION_STATUS']='RESOLVED';
check($store->item($uuid)['version']===$terminal['version'],'matching persisted status loads terminal snapshot');
$forgedEvent=$event;
$forgedEvent['item_state']['target']['relation_type']='FOREIGN';
unset($forgedEvent['item_state']['version']);
$forgedEvent['item_state']['version']=C::hash($forgedEvent['item_state']);
$forgedEvent['after_hash']=$forgedEvent['item_state']['version'];
$db->events=[$forgedEvent];
rejects(fn()=> $store->item($uuid),'rehashed terminal target differing from frozen item rejected');
$db->events=[$event];
check($store->item($uuid)['version']===$terminal['version'],'original terminal remains recoverable after rejected forged event');
foreach (['result','item_id','response_status'] as $corruption) {
    $changed=$event;
    if($corruption==='result')$changed['result']='PENDING';
    if($corruption==='item_id')$changed['uuid_item']=C::stableUuid('foreign');
    if($corruption==='response_status')$changed['response']['resolution_status']='PENDING';
    $db->events=[$changed];
    rejects(fn()=> $store->item($uuid),'terminal envelope rejects '.$corruption);
}
$db->events=[$event];
check($store->item($uuid)['version']===$terminal['version'],
    'valid immutable terminal preserved after all negative cases');
foreach (['UUID_EVENT','RESOURCE_ID','RESULT','AFTER_HASH'] as $field) {
    $db->tamperAudit = static function(array $row)use($field):array {
        $row[$field]=$field==='RESULT'?'PENDING':'invalid';
        return $row;
    };
    rejects(fn()=> $store->item($uuid),'physical audit '.$field.' cannot disagree with frozen terminal');
}
$db->tamperAudit=null;
check($store->item($uuid)['version']===$terminal['version'],
    'correct physical audit envelope remains readable');
echo "UC053_PDO_STORE_FROZEN: {$pass} PASS / 0 FAIL (PDO doubles, no MySQL)\n";
