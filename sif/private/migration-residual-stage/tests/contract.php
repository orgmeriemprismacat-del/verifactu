<?php
declare(strict_types=1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
$private=dirname(__DIR__,2);
require_once $private.'/migration/lots/analysis-core.php';
require_once $private.'/migration/lots/initial-source.php';
require_once $private.'/migration-coverage/audit-support.php';
require_once $private.'/migration-coverage/coverage.php';
require_once $private.'/migration-economics/economic.php';
require_once $private.'/migration-economic-final/batch.php';
require_once $private.'/migration-economic-final/private-files.php';
require_once $private.'/migration-dev-graph/graph.php';
require_once dirname(__DIR__).'/review.php';
require_once $private.'/migration-master/panel.php';
require_once $private.'/migration-master/workflow.php';
$n=0;
function ckResidual(bool $ok):void{global $n;if(!$ok)throw new RuntimeException('RESIDUAL assertion '.$n);$n++;}
function rejectResidual(callable $f):void{try{$f();}catch(DomainException){ckResidual(true);return;}throw new RuntimeException('expected rejection');}
$a=str_repeat('a',64);$b=str_repeat('b',64);$c=str_repeat('c',64);
$run='dev-historical-test-001';
$s=['run'=>$run,'binding'=>$a,'components'=>[['sha'=>$a,'hold'=>'GRAPH_ENROLLMENT_NOT_HISTORIC'],['sha'=>$b,'hold'=>'GRAPH_PARENT_MISSING'],['sha'=>$c,'hold'=>null]],
    'holds'=>['GRAPH_ENROLLMENT_NOT_HISTORIC'=>1,'GRAPH_PARENT_MISSING'=>1],'counts'=>['commercial_operation'=>3],'pass'=>1,'processed'=>3,'finished'=>false,'unresolved_scope'=>true];
$x=MigrationResidualReview::snapshot($s,$run,$c);
ckResidual(array_keys($x['items'])===[$b,$a]&&$x['unresolved_scope']&&!$x['export_finished']);
rejectResidual(fn()=>MigrationResidualReview::snapshot(array_replace($s,['holds'=>[]]),$run,$c));
rejectResidual(fn()=>MigrationResidualReview::snapshot($s,'other-run-123',$c));
ckResidual(MigrationResidualReview::heldRoot(['format'=>DevHistoricalGraph::FORMAT,'root'=>'commercial_operation:'.$a,'hold'=>'GRAPH_PARENT_MISSING'],'GRAPH_PARENT_MISSING')===['commercial_operation','commercial_operation:'.$a]);
rejectResidual(fn()=>MigrationResidualReview::heldRoot(['format'=>DevHistoricalGraph::FORMAT,'root'=>'users:'.$a,'hold'=>'GRAPH_PARENT_MISSING'],'GRAPH_PARENT_MISSING'));
ckResidual(MigrationResidualReview::route('GRAPH_PARENT_MISSING')==='RECOVER_EXACT_PARENT');
ckResidual(MigrationResidualReview::route('RECHECK_ELIGIBLE')==='SUPPLEMENTAL_GRAPH_REVIEW');
$src=['id'=>'42','data'=>'2026-10-29','import'=>'25.00','num'=>'A/42','E_FACT'=>'1'];
$f=['UUID_FACTURA'=>'u','CLAIM_UUID'=>'u','CLAIM_KEY'=>'HISTORIC_WEB_FACTURES:42','IDEMPOTENCY_KEY'=>'HISTORIC_WEB_FACTURES:42','ESTAT_FACTURA'=>'HISTORICAL','ESTAT_AEAT'=>'NO_VERIFACTU','SOURCE_CHANNEL'=>'MIGRACIO','NUM_VISIBLE'=>'A/42','TOTAL'=>'25.00','E_FACT'=>'1','EMESA_ABANS_COBRAMENT'=>'0'];
ckResidual(MigrationResidualReview::classifyOriginal($src,[$f],false,false)==='PROVISIONAL_CHARGE');
ckResidual(MigrationResidualReview::classifyOriginal($src,[],false,false)==='DOCUMENT_PENDING');
ckResidual(MigrationResidualReview::classifyOriginal($src,[$f],true,false)==='ECONOMIC_RECORD_PRESENT');
ckResidual(MigrationResidualReview::classifyOriginal($src,[$f],false,true)==='ECONOMIC_RECORD_PRESENT');
ckResidual(MigrationResidualReview::classifyOriginal(array_replace($src,['data'=>'2026-10-30']),[$f],false,false)==='OUTSIDE_CUTOFF');
ckResidual(MigrationResidualReview::classifyOriginal(array_replace($src,['data'=>'0000-00-00']),[$f],false,false)==='SOURCE_REVIEW');
ckResidual(MigrationResidualReview::classifyOriginal($src,[array_replace($f,['TOTAL'=>'24.00'])],false,false)==='DOCUMENT_REVIEW');
ckResidual(MigrationResidualReview::classifyOriginal($src,[array_replace($f,['EMESA_ABANS_COBRAMENT'=>'1'])],false,false)==='BEFORE_PAYMENT_REVIEW');
ckResidual(MigrationResidualReview::classifyOriginal(array_replace($src,['import'=>'-25.00']),[array_replace($f,['TOTAL'=>'-25.00'])],false,false)==='PROVISIONAL_REFUND');
$tasks=MigrationMasterWorkflow::tasks();
foreach(['dev-graph-hold-review'=>'development','economic-residual-stage'=>'production'] as $task=>$env){
    ckResidual($tasks[$task]['env']===[$env]&&!$tasks[$task]['write']&&MigrationMasterWorkflow::lane($task)==='A');
    ckResidual(MigrationMasterWorkflow::descriptor($task,$env,'valid-test-run-1')===$tasks[$task]);
    rejectResidual(fn()=>MigrationMasterWorkflow::descriptor($task,$env==='development'?'production':'development','valid-test-run-1'));
    $p=MigrationMasterProgress::metric($task,['status'=>'IN_PROGRESS','phase'=>'TEST','processed'=>10,'total'=>20],$tasks[$task]['done']);
    ckResidual($p['done']===10&&$p['total']===20);
}
echo "Residual review/stage contract: $n PASS\n";
