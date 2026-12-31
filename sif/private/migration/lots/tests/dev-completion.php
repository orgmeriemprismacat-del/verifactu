<?php
declare(strict_types=1);
define('PRISMA_MIGRATION_ANALYSIS',true);
require dirname(__DIR__).'/dev-completion.php';
function yes(bool $v):void{if(!$v)throw new RuntimeException('contract');}
function refuses(callable $f,string $reason):void{try{$f();throw new LogicException('not rejected');}catch(DomainException $e){yes($e->getMessage()===$reason);}}
$m=['pk'=>['ID'],'cols'=>['ID','DNI','A_PAGAR','antibug']];
$src=['ID'=>'17','DNI'=>'TEST-ONLY','A_PAGAR'=>'90.00','antibug'=>'2026-12-01 09:00:00'];
$target=$src;
$cmp=MigrationDevCompletion::compare($src,$target,$m);
yes($cmp['status']==='MATCH'&&MigrationDevCompletion::cohortCandidate($cmp,'inscripcions'));
yes(!MigrationDevCompletion::cohortCandidate($cmp,'factures'));
$target['DNI']='OTHER';$target['antibug']='2026-12-01 08:00:00';
$cmp=MigrationDevCompletion::compare($src,$target,$m);
yes($cmp['status']==='DIFFERENT'&&$cmp['fields']===['DNI','antibug']&&!MigrationDevCompletion::cohortCandidate($cmp,'inscripcions'));
yes(MigrationDevCompletion::compare($src,null,$m)['status']==='ABSENT');
$p=['priority'=>'P0_REVIEW_OR_OPEN','dev_snapshot'=>'ABSENT','evidence'=>'USOC_CLASSIFICATION_AND_TERMS','dev_specialized_evidence'=>[]];
yes(MigrationDevCompletion::priority($p)==='SPECIAL_TERMS_REQUIRED');
$p['priority']='P2_CLOSED_SETTLED_CANDIDATE';yes(MigrationDevCompletion::priority($p)==='HISTORICAL_DEFER_CANDIDATE');
$p['dev_snapshot']='DEV_ROW_REVIEW';yes(MigrationDevCompletion::priority($p)==='RECONCILE_ENROLLMENT_FIRST');
yes(!MigrationDevCompletion::fiscalCandidate('DEV_NO_HISTORICAL_CLAIM','COVERAGE_AND_BRIDGE_PRESENT_UNVERIFIED'));
yes(MigrationDevCompletion::fiscalCandidate('DEV_ORIGINAL_FIELDS_MATCH_UNVERIFIED','COVERAGE_AND_BRIDGE_PRESENT_UNVERIFIED'));
$invoice=['id'=>'10','factura_relacionada'=>'20','import'=>'25.00'];
$closure=['line'=>['n'=>'1','total'=>'25.00'],'relations'=>[['SOURCE_TYPE'=>'HISTORIC_WEB_FACTURES','RELATION_TYPE'=>'HISTORIC_LINK','SOURCE_ID'=>'10','FACTURA_RELACIONADA'=>'20']],'web'=>[['FACTURA_RELACIONADA'=>'20']]];
yes(MigrationDevCompletion::closureMatches($invoice,$closure));
$closure['web'][0]['FACTURA_RELACIONADA']='21';yes(!MigrationDevCompletion::closureMatches($invoice,$closure));
$map=MigrationLiveAnalysis::map();$s=MigrationDevCompletion::init($map,[],[],'test-run-20261231');
yes($s['order'][0]==='inscripcions'&&$s['order'][1]==='factures'&&count($s['order'])===count($map));
$r=MigrationDevCompletion::report($s);yes($r['go']==='NO_GO'&&$r['approved_jobs']===0&&!$r['prod_export_authorized']&&$r['manifest']===null);
refuses(fn()=>MigrationDevCompletion::compile([],[],['format'=>MigrationDevCompletion::FORMAT,'environment'=>'production','approved'=>true,'decisions'=>[[]]],'/none'),'DEV_REVIEW_REQUIRED');
refuses(fn()=>MigrationDevCompletion::compile([],[],['format'=>MigrationDevCompletion::FORMAT,'environment'=>'development','approved'=>true,'decisions'=>[['approved'=>false]]],'/none'),'DEV_PROOF_REQUIRED');
$src=file_get_contents(dirname(__DIR__).'/dev-completion-cron.php');
yes(str_contains($src,"PHP_SAPI!=='cli'||\$argc!==1")&&!str_contains($src,'devBatch(')&&!str_contains($src,'production('));
yes(str_contains(file_get_contents(dirname(__DIR__,2).'/incremental-dev/panell/base.php'),'SELECT ID_CURS FROM curs WHERE'));
echo "DEV COMPLETION CONTRACT PASS\n";
final class DevCompletionStatement extends PDOStatement{
    public function __construct(private array $data){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->data;}
    public function closeCursor():bool{return true;}
}
final class DevCompletionPDO extends PDO{
    public array $queries=[];
    public function __construct(private array $data){}
    public function inTransaction():bool{return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $this->queries[]=$query;return new DevCompletionStatement(array_shift($this->data));
    }
}
$meta=[['COLUMN_NAME'=>'ID','DATA_TYPE'=>'int'],['COLUMN_NAME'=>'NAME','DATA_TYPE'=>'varchar']];
$pk=[['COLUMN_NAME'=>'ID']];$row=['ID'=>'17','NAME'=>'synthetic'];
$map=['sample'=>['dest'=>'web_dev','pk'=>['ID'],'cols'=>['ID','NAME']]];
$a=new DevCompletionPDO([$meta,$pk,$meta,[$row]]);
$b=new DevCompletionPDO([$meta,$pk,$meta,[]]);
$ref=MigrationDevCompletion::compare($row,null,$map['sample']);
$job=MigrationDevCompletion::rowJob(['gestio'=>$a,'web_dev'=>$b],$map,['table'=>'sample','proof'=>str_repeat('a',64),'rows'=>[['key'=>['17'],'source_hash'=>$ref['source_hash'],'dev_hash'=>null]]]);
yes($job['dest']==='web_dev'&&$job['items'][0]['values']===$row&&$job['items'][0]['before']===null);
yes(!array_filter([...$a->queries,...$b->queries],fn($sql)=>!str_starts_with($sql,'SELECT ')));
echo "DEV COMPLETION LIVE ROW COMPILER CONTRACT PASS\n";
$progress=MigrationDevCompletion::progress($s);
yes($progress['table']==='inscripcions'&&$progress['pages']===0&&$progress['phase']==='scan');
$inv=['first'=>['status'=>'COUNT_PENDING','rows'=>null],'second'=>['status'=>'COUNT_PENDING','rows'=>null]];
$d=new DevCompletionPDO([[['n'=>'7']],[['n'=>'0']]]);
yes(!MigrationDevCompletion::projectionInventoryStep($inv,$d)&&$inv['first']['rows']===7&&$inv['second']['status']==='COUNT_PENDING'&&count($d->queries)===1);
yes(!MigrationDevCompletion::projectionInventoryStep($inv,$d)&&$inv['second']['status']==='NO_SYNTHETIC_BACKFILL');
yes(MigrationDevCompletion::projectionInventoryStep($inv,$d));
$e=new PDOException('private data should not be exposed');$e->errorInfo=['HY000',3024,'private values'];
$details=MigrationDevCompletion::errorDetails($e);
yes($details['mysql_errno']===3024&&$details['code']==='TIMEOUT'&&!str_contains(json_encode($details),'private'));
echo "DEV COMPLETION HEARTBEAT AND BOUNDED INVENTORY PASS\n";
$entry=file_get_contents(dirname(__DIR__).'/dev-completion-cron.php');
$dependency=file_get_contents(dirname(__DIR__).'/connection-check.php');
yes(str_contains($dependency,"if (!defined('PRISMA_BATCH_PRIVATE')) exit(1)"));
$marker=strpos($entry,"define('PRISMA_BATCH_PRIVATE',true);");$open=strpos($entry,'MigrationAnalysisDb::open($c)');
yes($marker!==false&&$open!==false&&$marker<$open);
yes(str_contains($entry,'UNEXPECTED_EARLY_EXIT'));
echo "DEV COMPLETION PRIVATE INCLUDE AND EARLY EXIT CONTRACT PASS\n";
