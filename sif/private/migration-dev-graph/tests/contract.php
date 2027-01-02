<?php
declare(strict_types=1);
define('PRISMA_MIGRATION_ANALYSIS',true);
require_once dirname(__DIR__,2).'/migration/lots/analysis-core.php';
require_once dirname(__DIR__,2).'/migration/lots/initial-source.php';
require_once dirname(__DIR__,2).'/migration-coverage/audit-support.php';
require_once dirname(__DIR__,2).'/migration-economic-final/batch.php';
require_once dirname(__DIR__,2).'/migration-economic-final/private-files.php';
require_once dirname(__DIR__).'/graph.php';
require_once dirname(__DIR__).'/target.php';
require_once dirname(__DIR__,2).'/migration-coverage/coverage.php';
require_once dirname(__DIR__,2).'/migration-economics/economic.php';
$n=0;
function gassert(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('graph assertion '.$n);$n++;}
function greject(callable $fn):void{try{$fn();}catch(DomainException){gassert(true);return;}throw new RuntimeException('expected graph rejection');}
$schema=['keys'=>['PRIMARY'=>['ID'],'uq_payment'=>['UUID_PAYMENT'],'uq_idempotency'=>['IDEMPOTENCY_KEY']],'auto'=>'ID'];
$r=['ID'=>'17','UUID_PAYMENT'=>'dev-payment','IDEMPOTENCY_KEY'=>'historical-A','IMPORT'=>'100.00','CREATED_AT'=>'2026-12-01'];
$ids=DevHistoricalGraph::identities('payment_transaction',$r,$schema);
gassert(count($ids)===2&&!in_array(['ID'=>'17'],$ids,true));
$existing=$r;$existing['ID']='829';$existing['UUID_PAYMENT']='prod-payment';$existing['CREATED_AT']='2027-01-01';
gassert(DevHistoricalGraphTarget::normalized('payment_transaction',$r,$schema)===DevHistoricalGraphTarget::normalized('payment_transaction',$existing,$schema));
$existing['IMPORT']='200.00';
gassert(DevHistoricalGraphTarget::normalized('payment_transaction',$r,$schema)!==DevHistoricalGraphTarget::normalized('payment_transaction',$existing,$schema));
$a=['UUID_PAYMENT'=>'dev-payment','UUID_FACTURA'=>'dev-invoice','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT','IMPORT_ASSIGNAT'=>'60.00','ID'=>'1'];
$b=$a;$b['ID']='2';$b['UUID_FACTURA']='dev-invoice-2';$b['IMPORT_ASSIGNAT']='30.00';
$as=['keys'=>['PRIMARY'=>['ID']],'auto'=>'ID'];gassert(count(DevHistoricalGraph::identities('payment_allocation',$a,$as))===1);
gassert(DevHistoricalGraph::identities('payment_allocation',$a,$as)!==DevHistoricalGraph::identities('payment_allocation',$b,$as));
$payment=['table'=>'payment_transaction','row'=>$r+['TIPUS_MOVIMENT'=>'CHARGE']];
$nodes=[$payment,['table'=>'payment_allocation','row'=>$a],['table'=>'payment_allocation','row'=>$b]];
DevHistoricalGraph::validateEconomic($nodes);gassert(true);
$nodes[2]['row']['IMPORT_ASSIGNAT']='41.00';greject(fn()=>DevHistoricalGraph::validateEconomic($nodes));
$nodes[2]['row']['IMPORT_ASSIGNAT']='40.00';DevHistoricalGraph::validateEconomic($nodes);gassert(true);
$pay2=$payment;$pay2['row']['UUID_PAYMENT']='duplicate';$pay2['row']['DS_ORDER']='00123';$payment['row']['DS_ORDER']='123';
greject(fn()=>DevHistoricalGraph::validateEconomic([$payment,$pay2]));
gassert(DevHistoricalGraph::refKey(['UUID_PAYMENT'=>'P','ID_FACTURA_LINIA'=>'3'],['UUID_PAYMENT'=>'UUID_PAYMENT','ID_FACTURA_LINIA'=>'ID'])===['UUID_PAYMENT'=>'P','ID'=>'3']);
gassert(DevHistoricalGraph::refKey(['UUID_PAYMENT'=>null],['UUID_PAYMENT'=>'UUID_PAYMENT'])===null);
greject(fn()=>DevHistoricalGraphTarget::jsonReferences(['SNAPSHOT_JSON'=>'{"ID_FACTURA_LINIA":3}'],[['3','18']]));
DevHistoricalGraphTarget::jsonReferences(['SNAPSHOT_JSON'=>'{"amount":3}'],[['3','18']]);gassert(true);
$one=['x'=>['table'=>'payment_allocation','action'=>'INSERT','body'=>'hash']];
$two=$one;$two['x']['action']='EXISTS';
gassert(DevHistoricalGraphTarget::bodies($one)===DevHistoricalGraphTarget::bodies($two));
gassert(DevHistoricalGraphTarget::inserts($one)===1&&DevHistoricalGraphTarget::inserts($two)===0);
// Mapping of a shared allocation and a physical invoice-line reference.
class GraphDummyPDO extends PDO{public function __construct(){}}
$node=['table'=>'payment_allocation','row'=>$a];$m=['payment_allocation'=>$as];
$k=DevHistoricalGraph::key('payment_allocation',$a,$m);
$g=['edges'=>[$k=>[['P',['UUID_PAYMENT'=>'UUID_PAYMENT']],['F',['UUID_FACTURA'=>'UUID_FACTURA']]]]];
[$ok,$mapped]=DevHistoricalGraphTarget::joined(new GraphDummyPDO(),$node,$m,$g,['P'=>['UUID_PAYMENT'=>'prod-P'],'F'=>['UUID_FACTURA'=>'prod-F']],false);
gassert($ok&&$mapped['UUID_PAYMENT']==='prod-P'&&$mapped['UUID_FACTURA']==='prod-F'&&$mapped['IMPORT_ASSIGNAT']==='60.00');
[$ok,$mapped]=DevHistoricalGraphTarget::joined(new GraphDummyPDO(),$node,$m,$g,['P'=>['UUID_PAYMENT'=>'prod-P']],false);
gassert(!$ok);
// Exact FK closure is isolated from batch correlation IDs and receipt labels.
class GraphFixtureStatement extends PDOStatement{
    private array $out=[];
    public function __construct(private string $sql,private array $rows){}
    public function execute(?array $params=null):bool{
        $this->out=[];$offset=0;
        foreach(explode(' UNION ALL ',$this->sql) as $part){
            $tag=null;
            if(preg_match('/^\(SELECT (\d+) AS __prisma_graph_probe, t\.\* FROM `([^`]+)` t WHERE (.+) LIMIT (\d+)\)$/D',$part,$m)){
                $tag=$m[1];$table=$m[2];$where=$m[3];$limit=(int)$m[4];
            }elseif(preg_match('/^SELECT \* FROM `([^`]+)` WHERE (.+) LIMIT (\d+)$/D',$part,$m)){
                $table=$m[1];$where=$m[2];$limit=(int)$m[3];
            }else throw new RuntimeException('unexpected fixture query: '.$part);
            preg_match_all('/`([^`]+)` <=> \?/',$where,$cols);
            $args=array_slice($params,$offset,count($cols[1]));$offset+=count($cols[1]);
            $rows=array_slice(array_values(array_filter($this->rows[$table]??[],static function($r)use($cols,$args){
                foreach($cols[1] as $i=>$c)if(($r[$c]??null)!==$args[$i])return false;return true;
            })),0,$limit);
            foreach($rows as $r)$this->out[]=$tag===null?$r:['__prisma_graph_probe'=>$tag]+$r;
        }return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->out;}
}
class GraphFixturePDO extends PDO{
    public int $calls=0;
    public function __construct(private array $rows){}
    public function prepare(string $query,array $options=[]):PDOStatement|false{$this->calls++;return new GraphFixtureStatement($query,$this->rows);}
}
$fixture=[
 'payment_transaction'=>[['UUID_PAYMENT'=>'P1','DS_ORDER'=>'000123'],['UUID_PAYMENT'=>'P2','DS_ORDER'=>'123']],
 'payment_allocation'=>[['ID'=>'1','UUID_PAYMENT'=>'P1','UUID_FACTURA'=>'F1'],['ID'=>'2','UUID_PAYMENT'=>'P1','UUID_FACTURA'=>'F2'],['ID'=>'3','UUID_PAYMENT'=>'P2','UUID_FACTURA'=>'F3']],
 'factura'=>[['UUID_FACTURA'=>'F1'],['UUID_FACTURA'=>'F2'],['UUID_FACTURA'=>'F3']],
 'operational_event'=>[['ID'=>'1','UUID_PAYMENT'=>'P1','CORRELATION_ID'=>'BATCH'],['ID'=>'2','UUID_PAYMENT'=>'P2','CORRELATION_ID'=>'BATCH']],
 'enrollment_import_run'=>[['UUID_IMPORT_RUN'=>'R1','STATUS'=>'COMPLETED']],
 'enrollment_import_item'=>[['ID'=>'1','UUID_IMPORT_RUN'=>'R1'],['ID'=>'2','UUID_IMPORT_RUN'=>'R1']],
];
$spec=[];foreach($fixture as $t=>$rows)$spec[$t]=['keys'=>['PRIMARY'=>[array_key_first($rows[0])]]];
$spec['payment_allocation']['refs']=['payment'=>['table'=>'payment_transaction','map'=>['UUID_PAYMENT'=>'UUID_PAYMENT']],'document'=>['table'=>'factura','map'=>['UUID_FACTURA'=>'UUID_FACTURA']]];
$spec['operational_event']['refs']=['payment'=>['table'=>'payment_transaction','map'=>['UUID_PAYMENT'=>'UUID_PAYMENT']]];
$spec['enrollment_import_item']['refs']=['run'=>['table'=>'enrollment_import_run','map'=>['UUID_IMPORT_RUN'=>'UUID_IMPORT_RUN']]];
$fd=new GraphFixturePDO($fixture);
$closure=DevHistoricalGraph::closure($fd,$spec,'payment_transaction',$fixture['payment_transaction'][0],$diag);
gassert(count($closure['rows'])===6&&$diag['rows']===6&&$diag['tables']['factura']===2&&$diag['tables']['payment_transaction']===1&&$diag['tables']['operational_event']===1);
gassert(!isset($closure['rows'][DevHistoricalGraph::key('payment_transaction',$fixture['payment_transaction'][1],$spec)]));
$closure=DevHistoricalGraph::closure($fd,$spec,'enrollment_import_item',$fixture['enrollment_import_item'][0],$diag);
gassert(count($closure['rows'])===2&&$diag['tables']['enrollment_import_item']===1&&$diag['tables']['enrollment_import_run']===1);
gassert(!in_array('enrollment_import_run',DevHistoricalGraph::ROOTS,true));
gassert(in_array('000000000123',DevHistoricalGraph::receiptValues('DS_ORDER','00123'),true));
gassert(DevHistoricalGraph::receiptValues('DS_ORDER','0000')===[]);
$shared=['run'=>['table'=>'enrollment_import_run','action'=>'INSERT','body'=>'R'],'x'=>['table'=>'payment_allocation','action'=>'INSERT','body'=>'X']];
$ready=DevHistoricalGraphTarget::sharedActions($shared);$shared['run']['action']='EXISTS';
gassert(DevHistoricalGraphTarget::sharedTransition($ready,$shared));
$notReady=DevHistoricalGraphTarget::sharedActions($shared);$shared['run']['action']='INSERT';
gassert(!DevHistoricalGraphTarget::sharedTransition($notReady,$shared));
// The recovery entrypoint does not load config or connect when included here.
require_once dirname(__DIR__).'/export.php';
require_once dirname(__DIR__).'/export-diagnostic-cron.php';
$pdoError=new PDOException('raw secret DSN=mysql:password=PRIVATE');
$pdoError->errorInfo=['42S22',1054,"Unknown column 'p.IMPORT' in 'field list'"];
$diag=devGraphDiagnostic($pdoError,'EXPORT_TICK',dirname(__DIR__,3),['processed'=>16,'table'=>0,'pass'=>1],$spec,12);
gassert($diag['exception_type']==='PDOException'&&$diag['sqlstate']==='42S22'&&$diag['mysql_errno']===1054&&$diag['unknown_column']==='p.IMPORT');
gassert($diag['seed_table']==='historical_invoice_legacy_coverage'&&$diag['checkpoint_processed']===12&&$diag['attempted_processed']===16);
gassert($diag['frames']!==[]&&str_starts_with($diag['frames'][0]['file'],'private/')&&!str_contains(json_encode($diag),'PRIVATE'));
$pdoError->errorInfo=['23000',1062,"Duplicate entry 'PERSONAL_DATA' for key 'uq'"];
$diag=devGraphDiagnostic($pdoError,'EXPORT_TICK',dirname(__DIR__,3),null,null,0);
gassert(!isset($diag['unknown_column'])&&!str_contains(json_encode($diag),'PERSONAL_DATA')&&$diag['mysql_errno']===1062);
$diag=devGraphDiagnostic(new TypeError('PRIVATE'), 'EXPORT_TICK',dirname(__DIR__,3),null,null,0);
gassert($diag['exception_type']==='TypeError'&&!str_contains(json_encode($diag),'PRIVATE')&&!isset($diag['sqlstate']));
$runner=file_get_contents(dirname(__DIR__).'/export-diagnostic-cron.php');
gassert(str_contains($runner,"devGraphConfig(__DIR__.'/export.local.php','development')")&&str_contains($runner,"devGraphLock($". "private,'migration-dev-graph-export-data'"));
gassert(str_contains($runner,'DevHistoricalGraphExport::tick(')&&str_contains($runner,'devGraphCode()')&&str_contains($runner,'START TRANSACTION READ ONLY'));
// Canonical DEV import is split: history has invoices, WEB has enrollment.
// Deliberately fail if any query routes inscripcions to history or vice versa.
class GraphRouteStatement extends PDOStatement{
    private array $out=[];
    public function __construct(private string $role,private string $sql,private bool $missing=false){}
    public function execute(?array $params=null):bool{
        $table=$this->role==='history'?'factures':'inscripcions';
        if(str_contains($this->sql,'information_schema.COLUMNS')){
            if(($params[0]??null)!==$table)throw new RuntimeException('wrong schema route');
            $cols=$this->role==='history'?['id','num','import','E_FACT','data','factura_relacionada','num_comanda','data_pagament']:['ID','IDPAG','FACTURA_RELACIONADA','DATA_INSC','DATA_BAIXA','A_PAGAR','PAGAMENT','ANY'];
            if($this->missing)array_pop($cols);
            $this->out=array_map(static fn($v)=>['COLUMN_NAME'=>$v],$cols);
            return true;
        }
        if(!str_contains($this->sql,' FROM '.$table.' '))throw new RuntimeException('wrong schema route');
        if($this->role==='history'){$this->out=[['id'=>'42','num'=>'F42','import'=>'100.00','E_FACT'=>'F','data'=>'2020-01-01','factura_relacionada'=>'51','num_comanda'=>'','data_pagament'=>null]];return true;}
        $row=['ID'=>(string)($params[0]??'51'),'IDPAG'=>'7','FACTURA_RELACIONADA'=>'51','DATA_INSC'=>'2020-01-01'];
        $this->out=[str_starts_with($this->sql,'SELECT IDPAG FROM')?['IDPAG'=>'7']:(str_starts_with($this->sql,'SELECT ID FROM')?['ID'=>'51']:$row)];
        if(str_contains($this->sql,' ID IN ('))$this->out=array_map(static fn($v)=>array_replace($row,['ID'=>(string)$v]),$params);return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->out;}
}
class GraphRoutePDO extends PDO{
    public function __construct(private string $role,private bool $missing=false){}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new GraphRouteStatement($this->role,$query,$this->missing);}
}
$history=new GraphRoutePDO('history');$web=new GraphRoutePDO('web');
DevHistoricalGraphExport::sourceSchema($history,$web);gassert(true);
greject(fn()=>DevHistoricalGraphExport::sourceSchema($history,new GraphRoutePDO('web',true)));
greject(fn()=>DevHistoricalGraphExport::sourceSchema(new GraphRoutePDO('history',true),$web));
$graph=['rows'=>[
    ['table'=>'operational_event','row'=>['ENROLLMENT_ID'=>'51','SOURCE_CHANNEL'=>'MIGRACIO','OPERATION_TYPE'=>'HISTORICAL_IMPORT']],
    ['table'=>'fact_rels','row'=>['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'52']],
    ['table'=>'billing_profile_history','row'=>['SUBJECT_TYPE'=>'ENROLLMENT','SUBJECT_ID'=>'53','CHANGE_REASON'=>'HISTORIC']],
]];
$e=DevHistoricalGraph::evidence(new GraphDummyPDO(),$history,$web,$graph);
gassert(array_keys($e['members'])===[51,52,53]&&$e['members'][51]['IDPAG']==='7');
gassert(DevHistoricalGraph::original($history,'42')['num']==='F42');
gassert(DevHistoricalGraphExport::priority($web,$e));
gassert(DevHistoricalGraphExport::priority($web,['originals'=>[['factura_relacionada'=>'51']],'members'=>[]]));
gassert(DevHistoricalGraphExport::memberIdpag($web,'51')==='7');
$claim=['UUID_FACTURA'=>'F','CLAIM_UUID'=>'F','CLAIM_KEY'=>'HISTORIC|LEGACY:ASSO:42','IDEMPOTENCY_KEY'=>'HISTORIC|LEGACY:ASSO:42','ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU','SOURCE_CHANNEL'=>'MIGRACIO'];
gassert(DevHistoricalGraph::sourceCoverage([$claim],42)&&!MigrationCoverageSupport::goodCoverage([$claim],42));
gassert(!DevHistoricalGraph::sourceCoverage([$claim],43));
$claim['CLAIM_UUID']='wrong';gassert(!DevHistoricalGraph::sourceCoverage([$claim],42));
$done=['STATUS'=>'SNAPSHOT_COMPLETED','COMPLETED_AT'=>'2026-10-30 00:00:00','TOTAL_ROWS'=>'100','ACCEPTED_ROWS'=>'99','REUSED_ROWS'=>'1','REJECTED_ROWS'=>'0'];
gassert(DevHistoricalGraph::closedRun($done));$done['TOTAL_ROWS']='101';gassert(!DevHistoricalGraph::closedRun($done));
$spec2=['factura'=>['keys'=>['PRIMARY'=>['UUID_FACTURA']]],'billing_profile_history'=>['keys'=>['PRIMARY'=>['UUID_PROFILE_VERSION']]]];
$profile=['UUID_PROFILE_VERSION'=>'P','SUBJECT_TYPE'=>'HISTORICAL_INVOICE','SUBJECT_ID'=>'F'];
$req=DevHistoricalGraph::edgeRequests($spec2,'billing_profile_history',$profile);
gassert(count($req)===1&&$req[0]['key']===['UUID_FACTURA'=>'F']);
$req=DevHistoricalGraph::edgeRequests($spec2,'factura',['UUID_FACTURA'=>'F']);
gassert(count($req)===1&&$req[0]['key']===['SUBJECT_TYPE'=>'HISTORICAL_INVOICE','SUBJECT_ID'=>'F']);
$src=['UUID_FACTURA'=>'dev-invoice','TAX_SNAPSHOT_JSON'=>'{"uuid_factura":"dev-invoice","tax":0,"nested":{"a":1}}'];
$dst=DevHistoricalGraphTarget::remapTaxSnapshot($src,['UUID_FACTURA'=>'prod-invoice','TAX_SNAPSHOT_JSON'=>$src['TAX_SNAPSHOT_JSON']]);
gassert(json_decode($dst['TAX_SNAPSHOT_JSON'],true)===['uuid_factura'=>'prod-invoice','tax'=>0,'nested'=>['a'=>1]]);
gassert($dst['TAX_SNAPSHOT_JSON']===str_replace('"dev-invoice"','"prod-invoice"',$src['TAX_SNAPSHOT_JSON']));
$precise=['UUID_FACTURA'=>'dev-invoice','TAX_SNAPSHOT_JSON'=>'{"uuid_factura": "dev-invoice", "precision": 123.000000000000000001, "text": "dev-invoice"}'];
$mapped=DevHistoricalGraphTarget::remapTaxSnapshot($precise,['UUID_FACTURA'=>'prod-invoice']);
gassert($mapped['TAX_SNAPSHOT_JSON']==='{"uuid_factura": "prod-invoice", "precision": 123.000000000000000001, "text": "dev-invoice"}');
$uuid='a1234567-0000-0000-0000-000000000001';$other='b1234567-0000-0000-0000-000000000001';
$snapshot=['OPERATION_TYPE'=>'HISTORICAL_INVOICE_IMPORT','SOURCE_CHANNEL'=>'MIGRACIO','AFTER_SNAPSHOT_JSON'=>json_encode(['UUID_FACTURA'=>$uuid])];
DevHistoricalGraphTarget::jsonReferences($snapshot,[[$uuid,$other]],'operational_event');gassert(true);
$snapshot['SOURCE_CHANNEL']='WEB';greject(fn()=>DevHistoricalGraphTarget::jsonReferences($snapshot,[[$uuid,$other]],'operational_event'));
gassert(!in_array('payment_action_event',DevHistoricalGraph::TABLES,true)&&in_array('fact_rels_context',DevHistoricalGraph::TABLES,true));
$pins=['gestio_dev'=>'A','web_dev'=>'B','sif_dev'=>'C'];$counts=['factura'=>2];$schema=['factura'=>[]];$cfg=['run'=>'dev-historical-graph-20270101-02','environment'=>'development','budget_seconds'=>15];$newCode=str_repeat('a',64);
$previous=DevHistoricalGraph::hash([$pins,$counts,$schema,DevHistoricalGraphExport::PREVIOUS_CODE,$cfg]);
$pristine=DevHistoricalGraphExport::initial($previous,$cfg['run'],$counts);
$fresh=DevHistoricalGraphExport::checkpoint($pristine,$pins,$counts,$schema,$newCode,$cfg);
gassert($fresh['processed']===0&&$fresh['binding']!==$previous);
gassert(DevHistoricalGraphExport::checkpoint(null,$pins,$counts,$schema,$newCode,$cfg)===$fresh);
gassert(DevHistoricalGraphExport::checkpoint($fresh,$pins,$counts,$schema,$newCode,$cfg)===$fresh);
$used=$pristine;$used['processed']=1;greject(fn()=>DevHistoricalGraphExport::checkpoint($used,$pins,$counts,$schema,$newCode,$cfg));
$used=$pristine;$used['components']=[['sha'=>'aa']];greject(fn()=>DevHistoricalGraphExport::checkpoint($used,$pins,$counts,$schema,$newCode,$cfg));
$changed=$pins;$changed['web_dev']='changed';greject(fn()=>DevHistoricalGraphExport::checkpoint($pristine,$changed,$counts,$schema,$newCode,$cfg));
$changed=$cfg;$changed['budget_seconds']=16;greject(fn()=>DevHistoricalGraphExport::checkpoint($pristine,$pins,$counts,$schema,$newCode,$changed));
$changed=$cfg;$changed['run']='other-run';greject(fn()=>DevHistoricalGraphExport::checkpoint($pristine,$pins,$counts,$schema,$newCode,$changed));
gassert(str_contains(file_get_contents(dirname(__DIR__).'/target.php'),'DevHistoricalGraph::enrollment($gestio,(string)$id)===$row&&DevHistoricalGraph::enrollment($web,(string)$id)===$row'));
define('PRISMA_BATCH_PRIVATE',true);$tasks=require dirname(__DIR__,2).'/migration-master/tasks.php';
foreach(['export','preview','apply','verify'] as $m)gassert($tasks['dev-graph-'.$m]['write']===($m==='apply'));
gassert($tasks['dev-graph-export']['env']===['development']&&$tasks['dev-graph-apply']['env']===['production']);
gassert(!in_array('factura',array_diff(DevHistoricalGraph::TABLES,DevHistoricalGraph::DOC),true));
// Two distinct requests are one SQL round trip; exact NULL and composite
// predicates are handled by the database, not string equality in PHP.
$reads=new DevHistoricalGraphReads($fd);$before=$fd->calls;
$q1=['table'=>'payment_allocation','key'=>['UUID_PAYMENT'=>'P1'],'limit'=>DevHistoricalGraph::LIMIT+1];
$q2=['table'=>'payment_allocation','key'=>['UUID_PAYMENT'=>'P2'],'limit'=>DevHistoricalGraph::LIMIT+1];
$reads->prefetch([$q1,$q2]);gassert(count($reads->get($q1))===2&&count($reads->get($q2))===1&&$fd->calls===$before+1);
[$sql,$params]=DevHistoricalGraphReads::sql([['table'=>'payment_allocation','key'=>['ID'=>'1','UUID_PAYMENT'=>null],'limit'=>3],['table'=>'payment_allocation','key'=>['ID'=>'2','UUID_PAYMENT'=>'P1'],'limit'=>3]]);
gassert(substr_count($sql,'LIMIT 3')===2&&str_contains($sql,'<=> ?')&&$params===['1',null,'2','P1']);
$many=[];for($i=0;$i<80;$i++)$many[]=['ID'=>(string)$i,'UUID_PAYMENT'=>'P1'];$large=new GraphFixturePDO(['payment_allocation'=>$many]);
$reads=new DevHistoricalGraphReads($large);$reads->prefetch([$q1,$q2]);
gassert(count($reads->get($q1))===80&&$reads->get($q2)===[]&&$large->calls===2);
$unique=['table'=>'payment_allocation','key'=>['UUID_PAYMENT'=>'P1'],'limit'=>3];
$reads->prefetch([$unique,['table'=>'payment_allocation','key'=>['UUID_PAYMENT'=>'P2'],'limit'=>3]]);
greject(fn()=>$reads->get($unique));
// A grouped INSERT is allowed only with a known identity; no guessed AUTO
// values. Fake PDO records the generated statement, never touches MySQL.
class GraphInsertStatement extends PDOStatement{
    private int $n=0;
    function __construct(private string $sql,private int $columns){}
    function execute(?array $params=null):bool{$this->n=intdiv(count($params),$this->columns);return true;}
    function rowCount():int{return $this->n;}
}
class GraphInsertPDO extends PDO{
    public array $queries=[];private int $next=100;
    function __construct(){}
    function inTransaction():bool{return true;}
    function prepare(string $query,array $options=[]):PDOStatement|false{
        $this->queries[]=$query;preg_match('/\(([^)]+)\) VALUES/',$query,$m);return new GraphInsertStatement($query,count(explode(',',$m[1])));
    }
    function lastInsertId(?string $name=null):string|false{return (string)++$this->next;}
}
$writer=new GraphInsertPDO();
$batch=DevHistoricalGraph::insertMany($writer,'operation_line_invoice_link',['a'=>['UUID_LINE'=>'1','UUID_FACTURA'=>'F1'],'b'=>['UUID_LINE'=>'2','UUID_FACTURA'=>'F2']],['keys'=>['PRIMARY'=>['UUID_LINE']]]);
gassert(count($writer->queries)===1&&str_contains($writer->queries[0],'VALUES (?,?),(?,?)')&&array_keys($batch)===['a','b']);
$writer=new GraphInsertPDO();$batch=DevHistoricalGraph::insertMany($writer,'payment_allocation',['a'=>['ID'=>'11','UUID_PAYMENT'=>'P1'],'b'=>['ID'=>'12','UUID_PAYMENT'=>'P2']],['auto'=>'ID','keys'=>['PRIMARY'=>['ID']]]);
gassert(count($writer->queries)===2&&$batch['a']['ID']==='101'&&$batch['b']['ID']==='102');
greject(fn()=>DevHistoricalGraph::insertMany($writer,'factura',['a'=>['UUID_FACTURA'=>'F']],[]));
// Transport hash, exact membership and paged PREVIEW proof.
$dir=sys_get_temp_dir().'/graph-transport-'.bin2hex(random_bytes(6));mkdir($dir,0700);umask(0077);
try{
    $components=[];for($i=0;$i<130;$i++){
        $v=['format'=>DevHistoricalGraph::FORMAT,'root'=>'ROOT'.$i,'hold'=>'TEST'];
        $h=EconomicFinalFiles::save($dir,$v);$components[]=['sha'=>$h,'hold'=>'TEST','priority'=>false];
    }
    $pack=['components'=>$components,'pack_cursor'=>0];
    DevHistoricalGraphTransport::pack($dir,$pack,INF);
    gassert($pack['pack_cursor']===130&&$pack['bundle_count']===2&&$pack['components'][0]['bundle']!==$pack['components'][129]['bundle']);
    $reader=new DevHistoricalGraphTransport($dir,['transport'=>DevHistoricalGraphTransport::FORMAT,'components'=>$pack['components']]);
    // Import works without individual source files.
    foreach($components as $item)unlink($dir.'/'.$item['sha']);
    gassert($reader->component($pack['components'][0])['root']==='ROOT0'&&$reader->component($pack['components'][129])['root']==='ROOT129');
    $bad=$pack['components'][0];$bad['bundle']=$pack['components'][129]['bundle'];greject(fn()=>$reader->component($bad));
    $s=['ready'=>[]];foreach($components as $i=>$item)$s['ready'][$item['sha']]=['body'=>'B'.$i];
    DevHistoricalGraphReady::flush($dir,$s);gassert($s['ready_count']===130&&count($s['ready_pages'])===2&&$s['ready']===[]);
    $idx=new DevHistoricalGraphReady($dir,$s);gassert($idx->count()===130&&$idx->get($components[129]['sha'])['body']==='B129');
    $bad=$s;$bad['ready_pages'][0]['components'][]=$components[129]['sha'];greject(fn()=>new DevHistoricalGraphReady($dir,$bad));
    $h=$pack['components'][0]['bundle'];file_put_contents($dir.'/'.$h.'.gz','corrupt');
    $reader=new DevHistoricalGraphTransport($dir,['transport'=>DevHistoricalGraphTransport::FORMAT,'components'=>$pack['components']]);
    greject(fn()=>$reader->component($pack['components'][0]));
}finally{foreach(scandir($dir) as $f)if($f!=='.'&&$f!=='..')unlink($dir.'/'.$f);rmdir($dir);}
$previous=DevHistoricalGraph::hash([$pins,$counts,$schema,DevHistoricalGraphExport::ROUTED_CODE,$cfg]);
gassert(DevHistoricalGraphExport::checkpoint(DevHistoricalGraphExport::initial($previous,$cfg['run'],$counts),$pins,$counts,$schema,$newCode,$cfg)['processed']===0);
echo "DEV graph contract: $n assertions PASS";
