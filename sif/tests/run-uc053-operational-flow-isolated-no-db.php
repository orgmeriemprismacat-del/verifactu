<?php
declare(strict_types=1);
namespace Prisma\Sif\Service {
    // Isolated comparison-only double; invoice/payment logic not assessed here.
    class LegacyDivergenceSnapshotInspector {
        public function inspect(array $snapshot):array { return ['items'=>$snapshot['items']]; }
    }
}
namespace {
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Service\LegacyDivergenceContract as C;
use Prisma\Sif\Service\LegacyDivergenceSource;
use Prisma\Sif\Service\SifLegacyReconciliationService;
use Prisma\Sif\Repository\PdoLegacyDivergenceStore;

final class Uc053FullPdo extends PDO {
    public bool $active=false;
    public bool $failTerminal=false;
    public array $row=[], $events=[], $queries=[];
    private ?array $checkpoint=null;
    public function __construct(){}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new Uc053FullStatement($this,$query);}
    public function inTransaction():bool{return $this->active;}
    public function beginTransaction():bool {if($this->active)throw new RuntimeException('nested txn');$this->checkpoint=[$this->row,$this->events];$this->active=true;return true;}
    public function commit():bool{$this->active=false;$this->checkpoint=null;return true;}
    public function rollBack():bool {if($this->checkpoint){[$this->row,$this->events]=$this->checkpoint;}$this->active=false;return true;}
    public function queryFake(string $sql,array $args):array {
        $this->queries[]=[$sql,$args];
        if(str_contains($sql,'information_schema.TABLES'))return array_map(static fn($v)=>['TABLE_NAME'=>$v,'ENGINE'=>'InnoDB'],$args);
        if(str_contains($sql,'GET_LOCK')||str_contains($sql,'RELEASE_LOCK'))return [[1]];
        if(str_contains($sql,'FROM reconciliation_item i'))return [$this->row];
        if(str_contains($sql,'SELECT CHANGESET_JSON')&&str_contains($sql,'ORDER BY ID DESC')) {
            foreach(array_reverse($this->events) as $event){if(in_array($event['result'],['RESOLVED','PENDING'],true))return [[
                'CHANGESET_JSON'=>C::json($event),'UUID_EVENT'=>$event['uuid_event'],
                'RESOURCE_ID'=>$event['uuid_item'],'RESULT'=>$event['result'],'AFTER_HASH'=>$event['after_hash']??null]];}
            return [];
        }
        if(str_contains($sql,'SELECT CHANGESET_JSON')){
            foreach($this->events as $event){if($event['uuid_event']===$args[0])return [['CHANGESET_JSON'=>C::json($event)]];}
            return [];
        }
        if(str_contains($sql,'UPDATE reconciliation_item')){
            if(!$this->active)throw new RuntimeException('write outside transaction');
            $this->row['RESOLUTION_STATUS']=$args[0];$this->row['RESOLUTION_ACTION']=$args[1];$this->row['RESOLVED_BY']=$args[2];
            return [];
        }
        if(str_contains($sql,'SELECT RESOLUTION_STATUS, RESOLUTION_ACTION, RESOLVED_BY')){
            return [[ 'RESOLUTION_STATUS'=>$this->row['RESOLUTION_STATUS'],
                'RESOLUTION_ACTION'=>$this->row['RESOLUTION_ACTION'],'RESOLVED_BY'=>$this->row['RESOLVED_BY']??null ]];
        }
        if(str_contains($sql,'INSERT INTO sif_audit_event')){
            if(!$this->active)throw new RuntimeException('audit outside transaction');
            $logged=json_decode($args[12],true,64,JSON_THROW_ON_ERROR);
            if($this->failTerminal && ($logged['result']??'')!=='REQUESTED')throw new RuntimeException('simulated SIF terminal write failure',503);
            $this->events[]=$logged;
            return [];
        }
        throw new RuntimeException('unknown SQL '.substr($sql,0,90));
    }
}
final class Uc053FullStatement extends PDOStatement {
    private array $rows=[];private int $ix=0;
    public function __construct(private Uc053FullPdo $db,private string $sql){}
    public function execute(?array $params=null):bool{$this->rows=$this->db->queryFake($this->sql,$params??[]);return true;}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0):mixed{return $this->rows[$this->ix++]??false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function fetchColumn(int $column=0):mixed{return $this->rows?array_values($this->rows[0])[$column]??false:false;}
}
final class Uc053FullSource implements LegacyDivergenceSource {
    public int $reads=0;
    public function __construct(public array $items){}
    public function read(array $scope):array{
        $this->reads++;
        $snap=['scope_complete'=>true,'detail_version'=>1,'requested_scope'=>$scope,'items'=>$this->items];
        return ['snapshot'=>$snap,'state_hash'=>C::hash($snap),'read_started_at'=>'2026-10-21T11:00:00Z','read_finished_at'=>'2026-10-21T11:00:01Z'];
    }
}
$pass=0;
function ok(bool $v,string $n):void{global $pass;if(!$v)throw new RuntimeException('FAIL '.$n);$pass++;echo "PASS $n\n";}
function refuse(callable $call,string $n):void{try{$call();}catch(Throwable $e){ok($e->getCode()===409,$n);return;}throw new RuntimeException('FAIL expected conflict '.$n);}
$uuid='00000000-0000-4000-8000-000000000001';$ref=str_repeat('c',64);$code='REFERENCE_PRESENT_NOT_FINANCIALLY_VERIFIED';
$e=['source_type'=>'INSCRIPCIO','source_id'=>'5','uuid_factura'=>$uuid,'relation_type'=>'ORIGIN','diagnostic_code'=>$code,'resolution_status'=>'NOT_VERIFIED'];
$frozen=['reference'=>$ref,'code'=>$code,'evidence'=>$e];$frozen['hash']=hash('sha256',json_encode($frozen,JSON_THROW_ON_ERROR));
$db=new Uc053FullPdo();
$db->row=['UUID_ITEM'=>$uuid,'UUID_RUN'=>C::stableUuid('batch'),'ITEM_TYPE'=>'LEGACY_IDENTITY','SOURCE_REFERENCE'=>$ref,
    'DIFFERENCE_CODE'=>$code,'DIFFERENCE_JSON'=>json_encode($frozen,JSON_THROW_ON_ERROR),'RESOLUTION_STATUS'=>'PENDING',
    'STATUS'=>'COMPLETED','RECONCILIATION_TYPE'=>'SIF_LEGACY_IDENTITY','SOURCE_SYSTEM'=>'SIF_WEB','SUMMARY_JSON'=>'{"environment":"test"}'];
$inspectedItem=['source_type'=>'INSCRIPCIO','source_id'=>'5','uuid_factura'=>$uuid,'relation_type'=>'ORIGIN','checks_complete'=>true,'comparison_codes'=>[]];
$store=new PdoLegacyDivergenceStore($db,'test');$source=new Uc053FullSource([$inspectedItem]);
$svc=new SifLegacyReconciliationService($source,$store,['TECH'],['TECH']);
$actor=['actor_id'=>'operator','roles'=>['TECH'],'request_id'=>'req-a','correlation_id'=>'case-a'];
$before=$store->item($uuid);
$first=$svc->resolve($uuid,$before['version'],'RECHECK','CHECK',$actor);
ok($first['resolution_status']==='RESOLVED','operational RECHECK resolves');
ok(count($db->events)===2 && $db->events[0]['result']==='REQUESTED' && $db->events[1]['result']==='RESOLVED','intent and terminal audit committed');
ok($db->row['RESOLUTION_STATUS']==='RESOLVED' && $db->row['RESOLVED_BY']==='operator','operational item fields updated');
ok($store->item($uuid)['version']===$first['version'],'terminal state reloaded from audit');
ok($source->reads===2,'exactly two independent source observations');
$replay=$svc->resolve($uuid,$before['version'],'RECHECK','CHECK',$actor);
ok($replay['idempotency_reused']===true && $source->reads===2,'replay returns receipt without source call');
refuse(fn()=> $svc->resolve($uuid,$before['version'],'RECHECK','CHECK',array_replace($actor,['correlation_id'=>'other'])),'correlation change rejected');
$source->items[0]['checks_complete']=false;$source->items[0]['comparison_codes']=['PAYMENT_AMOUNT_CONFLICT'];
$nextActor=array_replace($actor,['request_id'=>'req-b']);
$second=$svc->resolve($uuid,$first['version'],'RECHECK','REVIEW',$nextActor);
ok($second['resolution_status']==='PENDING' && $db->row['RESOLUTION_STATUS']==='PENDING','later discrepancy becomes PENDING');
ok(count($db->events)===4,'two complete attempts persist exactly 4 audit events');
$originalReplay=$svc->resolve($uuid,$before['version'],'RECHECK','CHECK',$actor);
ok($originalReplay['idempotency_reused']===true && $originalReplay['resolution_status']==='RESOLVED','historic receipt remains valid despite latest PENDING');
ok($source->reads===4,'historic receipt does not read SIF/WEB snapshot again');
$writes=array_filter($db->queries,static fn(array $row):bool=>preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP)/i',$row[0])===1);
ok(count($writes)===6 && count(array_filter($writes,static fn(array $r):bool=>str_contains($r[0],'reconciliation_item')))===2,'only 2 operational item updates and 4 audit appends');
// Dedicated UC-047 summary recovery path, still using exact UC-053 service and store.
$summaryDb=new Uc053FullPdo();
$summaryDb->row=$db->row;
$summarySource=new Uc053FullSource([array_replace($inspectedItem,
    ['checks_complete'=>false,'comparison_codes'=>['SUMMARY_MARKER_MISSING']])]);
$summaryStore=new PdoLegacyDivergenceStore($summaryDb,'test');
$summaryCalls=0;
$recover=static function(array $diagnostic,array $actor)use(&$summaryCalls,$summarySource,$inspectedItem):array {
    $summaryCalls++;
    $summarySource->items=[$inspectedItem]; // Simulated committed WEB projection.
    return ['status'=>'VERIFIED'];
};
$summarySvc=new SifLegacyReconciliationService($summarySource,$summaryStore,['TECH'],['TECH'],$recover);
$summaryActor=['actor_id'=>'operator','roles'=>['TECH'],'request_id'=>'summary-request','correlation_id'=>'summary-case'];
$summaryBefore=$summaryStore->item($uuid);
$summaryResult=$summarySvc->resolve($uuid,$summaryBefore['version'],'RECOVER_SUMMARY','RECOVER',$summaryActor);
ok($summaryResult['resolution_status']==='RESOLVED'&&$summaryCalls===1,'summary recovery delegated once to domain adapter');
ok($summarySource->reads===3,'summary recovery has pre-read plus two postcommit observations');
ok(count($summaryDb->events)===2&&$summaryDb->events[1]['result']==='RESOLVED','summary recovery terminal recorded');
$summaryReplay=$summarySvc->resolve($uuid,$summaryBefore['version'],'RECOVER_SUMMARY','RECOVER',$summaryActor);
ok($summaryReplay['idempotency_reused']===true&&$summaryCalls===1&&$summarySource->reads===3,'summary replay never repeats WEB projection');
// Fail after the external WEB-like projection but before terminal SIF audit.
$crashDb=new Uc053FullPdo();$crashDb->row=$db->row;$crashDb->failTerminal=true;
$crashStore=new PdoLegacyDivergenceStore($crashDb,'test');
$crashSource=new Uc053FullSource([array_replace($inspectedItem,['checks_complete'=>false,'comparison_codes'=>['SUMMARY_MARKER_MISSING']])]);
$crashCalls=0;
$crashRecover=static function(array $diagnostic,array $actor)use(&$crashCalls,$crashSource,$inspectedItem):array {
    $crashCalls++;$crashSource->items=[$inspectedItem];return ['status'=>'VERIFIED'];
};
$crashSvc=new SifLegacyReconciliationService($crashSource,$crashStore,['TECH'],['TECH'],$crashRecover);
$crashBefore=$crashStore->item($uuid);
$crashed=false;
try{$crashSvc->resolve($uuid,$crashBefore['version'],'RECOVER_SUMMARY','RECOVER',$summaryActor);}catch(Throwable $error){$crashed=$error->getCode()===503;}
ok($crashed&&$crashCalls===1,'failure after WEB projection surfaces without false terminal');
ok(count($crashDb->events)===1&&$crashDb->events[0]['result']==='REQUESTED'&&$crashDb->row['RESOLUTION_STATUS']==='PENDING','terminal rollback preserves durable intent and pending item');
$crashDb->failTerminal=false;
$recovered=$crashSvc->resolve($uuid,$crashBefore['version'],'RECOVER_SUMMARY','RECOVER',$summaryActor);
ok($recovered['resolution_status']==='RESOLVED'&&$crashCalls===1,'replay after post-WEB crash rechecks instead of mutating twice');
ok(count($crashDb->events)===2&&$crashDb->events[1]['result']==='RESOLVED','recovery eventually commits the terminal');
echo "UC053_OPER_FLOW_EXACT_SERVICES: {$pass} PASS / 0 FAIL (PDO and inspector doubles; no MySQL)\n";
}
