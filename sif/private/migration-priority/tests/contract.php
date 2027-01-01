<?php
declare(strict_types=1);
define('PRISMA_BATCH_PRIVATE',true);define('PRISMA_MIGRATION_ANALYSIS',true);
require dirname(__DIR__).'/priority.php';
require dirname(__DIR__,2).'/migration/lots/initial-source.php';
require dirname(__DIR__,2).'/migration-coverage/audit-support.php';
require dirname(__DIR__,2).'/migration-coverage/coverage.php';
require dirname(__DIR__,2).'/migration/lots/analysis-core.php';
require dirname(__DIR__,2).'/migration-master/workflow.php';
require dirname(__DIR__,2).'/migration-master/panel.php';
require dirname(__DIR__,2).'/migration-custody-preview/preview.php';
function ck(bool $b,string $label):void{if(!$b)throw new RuntimeException($label);echo "PASS $label\n";}
$row=['ID'=>11,'INSC CURS'=>'1','A_PAGAR'=>'100.00','PAGAMENT'=>'0.00','FACTURA_RELACIONADA'=>null,'TIPUS_INSC'=>'C','OBSERVACIONS'=>''];
$cols=array_keys($row);
$a=MigrationPriority::classify([$row],[$row],$cols);
ck(!$a['codes']&&!$a['paid']&&$a['members']===[11],'matched unpaid observation');
$b=array_replace($row,['PAGAMENT'=>'25.00','FACTURA_RELACIONADA'=>123]);
$a=MigrationPriority::classify([$b],[$b],$cols);
ck($a['paid']>0&&$a['families']===[123],'paid family original IDs');
$a=MigrationPriority::classify([$b],[$row],$cols);
ck(in_array('WEB_SOURCE_TARGET_DRIFT',$a['codes'],true),'no overwrite on drift');
$a=MigrationPriority::classify([],[$row],$cols);
ck(in_array('WEB_ONLY_NATIVE_OR_REVIEW',$a['codes'],true),'native target not reimported');
$a=MigrationPriority::classify([$row],[],$cols);
ck(in_array('WEB_COUNTERPART_MISSING',$a['codes'],true),'missing target');
$a=MigrationPriority::classify([$b,array_replace($row,['ID'=>12,'TIPUS_INSC'=>'P'])],[$b,array_replace($row,['ID'=>12,'TIPUS_INSC'=>'P'])],$cols);
ck($a['pack']&&$a['members']===[11,12],'whole family pack');
$a=MigrationPriority::classify([array_replace($row,['PAGAMENT'=>'-1','INSC CURS'=>'?'])],[],$cols);
ck(in_array('MONEY_REVIEW',$a['codes'],true)&&in_array('UNKNOWN_STATE',$a['codes'],true),'money and status holds');
$a=MigrationPriority::classify([array_replace($row,['PAGAMENT'=>null])],[],$cols);
ck(in_array('MONEY_REVIEW',$a['codes'],true),'null not zero');
$a=MigrationPriority::classify(array_fill(0,201,$row),[],$cols);
ck($a['codes']===['COHORT_TOO_LARGE'],'never truncate family silently');
$a=MigrationPriority::classify([],[],$cols);
ck($a['codes']===['NO_WEB_COHORT'],'intent without enrollment');
$a=MigrationPriority::classify([array_replace($row,['PAGAMENT'=>'5.00'])],[],$cols);
ck(in_array('PAID_WITHOUT_LEGACY_FAMILY',$a['codes'],true),'paid without document family');
$c=MigrationPriority::counts();MigrationPriority::countResult($c,['reasons'=>['PACK_REVIEW','ECONOMIC_PROVENANCE_REVIEW'],'document_ids_review'=>[1],'nonprocessed_intents'=>1]);
ck($c['families']===1&&$c['review']===1&&$c['pack_families']===1&&$c['economic_families']===1&&$c['intent_families']===1&&$c['document_families']===1,'distinct family counters');
$s=['counts'=>$c,'no_key'=>[],'run'=>'priority-prod-20270101-01'];$r=MigrationPriority::report($s,'FINISHED');
ck($r['go']==='NO_GO'&&$r['database_writes']===0&&$r['assessment']==='REVIEW_REQUIRED'&&!$r['apply_authorized'],'terminal not permission');
$s['counts']=MigrationPriority::counts();$s['no_key']=['gestio'=>1];
ck(MigrationPriority::report($s,'FINISHED')['assessment']==='REVIEW_REQUIRED','unkeyed rows not ignored');
ck(MigrationPriority::report($s,'IN_PROGRESS')['assessment']==='INCOMPLETE','partial no readiness');
ck(str_contains(MigrationPriority::FILTER,"A_PAGAR<>PAGAMENT")&&str_contains(MigrationPriority::INTENTS,"<>'PROCESSED'"),'closed different saldo and unprocessed intents scoped');
// Synthetic, SELECT-only PDO protocol fixtures: no real database or payments.
final class PriorityFixtureStatement extends PDOStatement {
    public function __construct(private array $rows){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
    public function closeCursor():bool{return true;}
}
final class PriorityFixturePDO extends PDO {
    public array $queries=[];
    function __construct(private Closure $handler){}
    public function inTransaction():bool{return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $this->queries[]=$query;return new PriorityFixtureStatement(($this->handler)($query));
    }
}
$pendingMeta=['SIF'=>['historical_pending_issue'=>['type'=>'BASE TABLE','columns'=>array_fill_keys(MigrationPriority::PENDING_COLUMNS,[])]]];
ck(MigrationPriority::pendingStatus(['SIF'=>[]])==='NOT_PRESENT','PROD optional pending table absent');
ck(MigrationPriority::pendingStatus($pendingMeta)==='OBSERVABLE','present base table with required columns');
$badMeta=$pendingMeta;unset($badMeta['SIF']['historical_pending_issue']['columns']['status']);
ck(MigrationPriority::pendingStatus($badMeta)==='STRUCTURE_REVIEW','incompatible pending schema is not an empty result');
$badMeta=$pendingMeta;$badMeta['SIF']['historical_pending_issue']['type']='VIEW';
ck(MigrationPriority::pendingStatus($badMeta)==='STRUCTURE_REVIEW','view cannot pass pending table boundary');
$original=['id'=>123,'num'=>'SYNTHETIC/123','import'=>'100.00','E_FACT'=>'0','generada'=>null,'factura_relacionada'=>123];
$pendingRow=['source_id'=>123,'original_reference'=>$original['num'],'family_id'=>123,'original_amount'=>'100.00','status'=>'PENDING_ISSUE'];
$claim=['AUDIT_SOURCE_ID'=>123,'CLAIM_UUID'=>'fixture-uuid','CLAIM_KEY'=>'HISTORIC_WEB_FACTURES:123','UUID_FACTURA'=>'fixture-uuid','IDEMPOTENCY_KEY'=>'HISTORIC_WEB_FACTURES:123','ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU','SOURCE_CHANNEL'=>'MIGRACIO','NUM_VISIBLE'=>$original['num'],'TOTAL'=>$original['import'],'E_FACT'=>'0'];
$g=new PriorityFixturePDO(static function($q)use($b,$original){if(str_contains($q,'FROM inscripcions'))return [$b];if(str_contains($q,'FROM factures'))return [$original];throw new RuntimeException('Unexpected fixture source query');});
$w=new PriorityFixturePDO(static function($q)use($b){if(str_contains($q,'FROM inscripcions'))return [$b];throw new RuntimeException('Unexpected fixture WEB query');});
$fixture=static function(string $kind)use($pendingRow,$claim):PriorityFixturePDO{return new PriorityFixturePDO(static function($q)use($kind,$pendingRow,$claim){
    if(str_contains($q,'FROM historical_invoice_legacy_coverage'))return $kind==='claim'?[$claim]:[];
    if(str_contains($q,'FROM historical_pending_issue')){
        if($kind==='missing'||$kind==='claim'||$kind==='sql_error'){$e=new PDOException('fixture missing table');$e->errorInfo=['42S02',1146,'fixture'];throw $e;}
        return $kind==='pending'?[$pendingRow]:[];
    }
    if(str_contains($q,'FROM fact_rels'))return str_contains($q,"RELATION_TYPE='HISTORIC_LINK'")?[['ID'=>1]]:[['SOURCE_ID'=>11,'IDPAG'=>22]];
    if(str_contains($q,'FROM payment_transaction')||str_contains($q,'FROM redsys_payment_intent'))return [['n'=>0]];
    throw new RuntimeException('Unexpected fixture SIF query');
});};
$missing=$fixture('missing');$fam=MigrationPriority::reportFamily(['gestio'=>$g,'web'=>$w,'factures'=>$missing],22,$cols,true,'NOT_PRESENT');
ck($fam['document_classes'][123]==='NO_FISCAL_CLAIM_PENDING_UNOBSERVABLE'&&$fam['document_ids_review']===[123]&&$fam['pending_originals']===null,'missing optional table preserves unresolved document evidence');
ck(in_array('PENDING_ISSUE_EVIDENCE_UNAVAILABLE',$fam['reasons'],true)&&in_array('DOCUMENT_DEPENDENCY_REVIEW',$fam['reasons'],true)&&!$fam['apply_authorized'],'absence causes family hold, not inferred empty pending evidence');
ck(!array_filter($missing->queries,static fn($q)=>str_contains($q,'FROM historical_pending_issue')),'actual family path never selects missing table');
$bad=$fixture('missing');$fam=MigrationPriority::reportFamily(['gestio'=>$g,'web'=>$w,'factures'=>$bad],22,$cols,true,'STRUCTURE_REVIEW');
ck($fam['pending_originals']===null&&!array_filter($bad->queries,static fn($q)=>str_contains($q,'FROM historical_pending_issue')),'incompatible metadata blocks only optional SELECT');
$exists=$fixture('pending');$fam=MigrationPriority::reportFamily(['gestio'=>$g,'web'=>$w,'factures'=>$exists],22,$cols,true,'OBSERVABLE');
ck($fam['document_classes'][123]==='PENDING_ISSUE_MATCH'&&$fam['pending_originals']===1&&in_array('PENDING_ISSUE_REVIEW',$fam['reasons'],true),'existing valid pending rows still checked');
$exists=$fixture('empty');$fam=MigrationPriority::reportFamily(['gestio'=>$g,'web'=>$w,'factures'=>$exists],22,$cols,true,'OBSERVABLE');
ck($fam['document_classes'][123]==='UNCOVERED_NOT_GENERATED'&&$fam['pending_originals']===0,'observed empty differs from absent');
$exists=$fixture('claim');$fam=MigrationPriority::reportFamily(['gestio'=>$g,'web'=>$w,'factures'=>$exists],22,$cols,true,'NOT_PRESENT');
ck($fam['document_classes'][123]==='ORIGIN_CLAIM_MATCH'&&!$fam['document_ids_review']&&$fam['pending_originals']===null,'known exact claim still checked independently');
$exists=$fixture('sql_error');$caught=false;try{MigrationPriority::reportFamily(['gestio'=>$g,'web'=>$w,'factures'=>$exists],22,$cols,true,'OBSERVABLE');}catch(PDOException $e){$caught=(int)$e->errorInfo[1]===1146;}
ck($caught&&MigrationPriority::failureStage()==='SIF_PENDING_ISSUE','actual SQL failure on observed table is not swallowed');
$summary=['counts'=>MigrationPriority::counts(),'run'=>'priority-prod-20270101-02','no_key'=>[],'pending_issue_observation'=>'NOT_PRESENT'];
$summaryReport=MigrationPriority::report($summary,'FINISHED');
ck($summaryReport['assessment']==='REVIEW_REQUIRED'&&$summaryReport['pending_issue_observation']==='NOT_PRESENT'&&$summaryReport['database_writes']===0&&!$summaryReport['apply_authorized'],'global missing evidence remains review even with no family holds');
$summary['pending_issue_observation']='OBSERVABLE';ck(MigrationPriority::report($summary,'FINISHED')['assessment']==='OBSERVED_NO_HOLD_IN_SCOPE','observed status not blanket denial');
$summaryReport=MigrationPriority::report($summary,'ERROR','PDO_1146');
ck($summaryReport['diagnostic_stage']==='SIF_PENDING_ISSUE'&&$summaryReport['assessment']==='INCOMPLETE'&&!$summaryReport['apply_authorized'],'fixed error stage and no raw exception');
$t=MigrationMasterWorkflow::tasks();ck($t['priority-check']['write']===false&&$t['priority-check']['env']===['production'],'priority owner prod read only');
ck($t['custody-preview']['write']===false&&MigrationMasterWorkflow::lane('custody-preview')==='B'&&MigrationMasterWorkflow::lane('priority-check')==='A','custody later');
ck(MigrationMasterWorkflow::lane('read-5')==='B'&&MigrationMasterWorkflow::lane('economic-apply')==='A'&&MigrationMasterWorkflow::lane('pack-apply')==='A','operational owner writers visible before full historic reconciliation');
ck($t['economic-apply']['write']===true&&$t['pack-apply']['write']===true,'real writers still require approval');
ck(MigrationCustodyPreview::signature('%PDF-1.0','PDF')&&!MigrationCustodyPreview::signature('bad','PDF'),'pdf signature');
ck(MigrationCustodyPreview::signature("\xEF\xBB\xBF <?xml version='1.0'?>",'XML'),'XML signature');
$sha=str_repeat('a',64);
ck(MigrationCustodyPreview::metadata([],$sha)==='ABSENT','custody absent not applied');
ck(MigrationCustodyPreview::metadata([['HASH_FITXER'=>$sha]],$sha)==='SAME_HASH','existing same hash');
ck(MigrationCustodyPreview::metadata([['HASH_FITXER'=>str_repeat('b',64)]],$sha)==='DIFFERENT','existing different bytes');
ck(MigrationCustodyPreview::metadata([[],[]],$sha)==='AMBIGUOUS','duplicate metadata block');
$base=sys_get_temp_dir().'/priority-test-'.bin2hex(random_bytes(6));umask(0077);mkdir($base,0700);
try{
  $rel='migration-priority-data/'.$r['run'];mkdir($base.'/'.$rel,0700,true);file_put_contents($base.'/'.$rel.'/report.json',json_encode($r));chmod($base.'/'.$rel.'/report.json',0600);
  $observed=MigrationMasterPanel::report($base,'production','priority-check');
  ck($observed['state']==='FINISHED'&&str_contains($observed['detail'],'1 famílies')&&str_contains($observed['detail'],'no GO'),'summary wired private report');
  ck(MigrationMasterPanel::report($base,'development','priority-check')===null,'no prod observation in dev');
  $html=MigrationMasterWorkflow::render($base,['environment'=>'production'],'fixture');
  ck(strpos($html,'A · Operativa prioritària')<strpos($html,'B · Històric i reconstrucció')&&str_contains($html,'value="priority-check"'),'priority first in selector');
}finally{unlink($base.'/'.$rel.'/report.json');rmdir($base.'/'.$rel);rmdir($base.'/migration-priority-data');rmdir($base);}
