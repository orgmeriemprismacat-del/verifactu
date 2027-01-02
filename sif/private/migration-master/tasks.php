<?php
declare(strict_types=1);
if (!defined('PRISMA_BATCH_PRIVATE')) exit(1);
// Fixed owner entrypoints, never paths or command arguments supplied by HTTP.
// runKey null means a fixed run. Reports with {run} live in a run-specific directory.
$lots='migration/lots/';$analysis=$lots.'analysis.local.php';$data='migration-data/';
$t=[];
$add=static function(string $id,string $label,array $env,string $entry,?string $cfg,?string $runKey,string $report,
    ?string $fixed=null,?array $mode=null,array $done=['FINISHED'],bool $write=false,array $extra=[],bool $runField=true)use(&$t):void{
    $t[$id]=compact('label','env','entry','cfg','runKey','report','fixed','mode','done','write','extra','runField');
};
$d=['development'];$p=['production'];$both=['development','production'];
$add('schema-check','Identitat i connexions de BD PROD',$p,'@scripts/comvive-production-db-connections.php',null,null,'logs/production-db-connections-last.json','prod-db-check',null,['VERIFIED','REVIEW_REQUIRED'],false,[],false);
$add('services-check','Disponibilitat dels serveis PROD',$p,'@scripts/comvive-production-services-readiness.php',null,null,'logs/production-services-readiness-last.json','prod-services-check',null,['VERIFIED','REVIEW_REQUIRED'],false,[],false);
$add('production-check','Contrast de preparació PROD des de DEV',$d,$lots.'production-check-cron.php',$lots.'production-check.local.php','run',$data.'preparation-live/production-check/status.json');
$add('coverage','Cens global WEB/SIF',$both,'migration-coverage/cron.php','migration-coverage/coverage.local.php','run','migration-coverage-data/{run}/report.json');
$add('complement','Complement de dades mestres i originals',$both,'migration-complement/cron.php','migration-complement/complement.local.php','run','migration-complement-data/{run}/report.json');
$add('economics','Cens de cobraments i assignacions',$both,'migration-economics/cron.php','migration-economics/economics.local.php','run','migration-economics-data/{run}/report.json');
$add('web-prepare','WEB fase 2 · preparació DEV',$d,'migration/tools/web-prod-phase2-prepare-cron.php','migration/tools/web-prod-phase2.local.php','run',$data.'web-prod-phase2/{run}/report.json');
$web='migration/tools/web-prod-phase2-';$webRun='web-prod-phase2-20270101-01';$webReport=$data.'web-prod-phase2/{run}/execution/online/report.json';
$webExtra=[$web.'execute.local.php',$web.'recovery.local.php'];
$add('web-check','WEB fase 2 · comprovació online',$p,$web.'online-check-cron.php',$web.'online.local.php',null,$webReport,$webRun,['mode','check'],['READY_NO_WRITES','BACKUP_REQUIRED','ALREADY_FINISHED_NO_WRITES','FINISHED','FINISHED_WITH_HOLDS'],false,$webExtra,false);
$add('web-apply','WEB fase 2 · aplicació amb permís del propietari',$p,$web.'online-cron.php',$web.'online.local.php',null,$webReport,$webRun,['mode','apply'],['FINISHED','FINISHED_WITH_HOLDS','ALREADY_FINISHED_NO_WRITES'],true,[...$webExtra,$data.'web-prod-phase2/'.$webRun.'/execution/online/permit.json',$data.'web-prod-phase2/'.$webRun.'/execution/online/backup-receipt.json'],false);
$add('web-apply-direct','WEB fase 2 · aplicació simplificada (còpia real obligatòria)',$p,$web.'online-apply-cron.php',$web.'online.local.php',null,$webReport,$webRun,['mode','check'],['FINISHED','FINISHED_WITH_HOLDS','ALREADY_FINISHED_NO_WRITES'],true,$webExtra,false);
$add('initial-source','Originals GESTIO · lectura DEV',$d,$lots.'initial-source-cron.php',$analysis,'initial_run',$data.'initial-source/report.json');
$add('initial-evidence','Proves documentals GESTIO · lectura DEV',$d,$lots.'initial-evidence-cron.php',$analysis,'initial_run',$data.'initial-source/evidence-report.json');
$add('initial-compile','Compilació GESTIO DEV',$d,$lots.'initial-documents-compile.php',$analysis,'initial_run',$data.'initial-source/{run}/compile-status.json',null,null,['FINISHED'],false,[],false);
$add('dev-final-batches','Proposta final dels lots DEV',$d,$lots.'dev-final-batches-cron.php',$analysis,'dev_completion_run',$data.'dev-completion/final-report.json');
foreach ([
 ['read-1','Pla 1 · lector', 'sif-dev-transfer','sif_transfer_run'],
 ['read-2','Pla 2 · lector', 'sif-dev-relations-transfer','sif_relations_run'],
 ['read-3','Pla 3 · lector', 'sif-dev-remainder-transfer','sif_remainder_run'],
 ['read-4','Pla 4 · lector', 'sif-dev-structured-transfer','sif_structured_run'],
 ['read-5','Pla 5 · lector', 'sif-dev-historical-links-transfer','sif_historical_links_run'],
 ['read-6-base','Pla 6 · diagnòstic', 'sif-dev-residual-rectifications','sif_residual_rectifications_run'],
 ['read-6','Pla 6 · recuperació originals', 'sif-dev-residual-originals-transfer','sif_residual_originals_run'],
 ['read-7','Pla 7 · D17', 'd17-complement','d17_run'],
] as [$id,$label,$entry,$key]){
    $done=$id==='read-7'?['COMPILED_REQUIRES_PROD_PREFLIGHT','PREVIEW_SQL_REQUIRED','REVIEW_REQUIRED']:['FINISHED'];
    $add($id,$label.' DEV',$d,$lots.$entry.'-cron.php',$analysis,$key,$data.$entry.'/report.json',null,null,$done);
}
$add('remainder-inspect','Diagnosi de residuals DEV',$d,$lots.'sif-dev-remainder-inspect-cron.php',$analysis,'sif_remainder_run',$data.'sif-dev-remainder-inspect/report.json');
$add('sif-compile','Compilar el manifest SIF DEV',$d,$lots.'sif-dev-transfer-compile.php',$analysis,'sif_transfer_run',$data.'sif-dev-transfer/{run}/compile-status.json',null,null,['FINISHED'],false,[],false);
$add('coordinate-first','Segellar el primer pla documental DEV',$d,$lots.'document-coordinate-cron.php',$analysis,'sif_transfer_run',$data.'document-coordination/status.json',null,null,['FINISHED'],false,[],false);
$add('coordinate-delta','Segellar un pla suplementari DEV',$d,$lots.'document-coordinate-cron.php',$analysis,'sif_transfer_run',$data.'document-coordination/supplements/{run}/status.json',null,null,['FINISHED'],false,[],false);
$add('custody-preview','Històric · contrast de PDF/XML original (lectura PROD)',$p,'migration-custody-preview/cron.php','migration-custody-preview/custody.local.php','run','migration-custody-preview-data/{run}/report.json');
$add('audit','Auditoria fiscal independent PROD',$p,$lots.'final-sif-audit-cron.php',$lots.'final-sif-audit.local.php','run',$data.'final-sif-audit/{run}/report.json');
$add('dev-graph-export','A · DEV · export de grafs històrics complets',$d,'migration-dev-graph/export-cron.php','migration-dev-graph/export.local.php','run','migration-dev-graph-export-data/{run}/report.json');
$add('dev-graph-hold-review','A · DEV · resoldre dependències retingudes (snapshot privat)',$d,'migration-residual-stage/holds-cron.php','migration-residual-stage/holds.local.php','run','migration-graph-hold-review-data/{run}/report.json',null,null,['REVIEW_REQUIRED'],false);
$add('dev-graph-supplement-export','A · DEV · lots suplementaris i parelles documentals (lectura)',$d,'migration-supplement/dev-cron.php','migration-supplement/dev.local.php','run','migration-supplement-dev-data/{run}/report.json');
foreach(['PREVIEW','APPLY','VERIFY'] as $mode){
    $id='dev-graph-supplement-'.strtolower($mode);
    $add($id,'A · DEV → PROD · '.$mode.' suplement de matrícules'.($mode==='PREVIEW'?' i preparació de parelles':''),$p,'migration-supplement/prod-cron.php','migration-supplement/prod.local.php','run',
        'migration-supplement-prod-data/{run}/'.strtolower($mode).'-report.json',null,['mode',$mode],['FINISHED'],$mode==='APPLY');
}
$add('dev-graph-remaining-export','A · DEV · suplement final de 321 retinguts',$d,'migration-residual-supplement/dev-cron.php','migration-residual-supplement/dev.local.php','run','migration-residual-supplement-dev-data/{run}/report.json');
foreach(['PREVIEW','APPLY','VERIFY'] as $mode){
    $id='dev-graph-remaining-'.strtolower($mode);
    $add($id,'A · DEV → PROD · '.$mode.' matrícules residuals',$p,'migration-residual-supplement/prod-cron.php','migration-residual-supplement/prod.local.php','run',
        'migration-residual-supplement-prod-data/{run}/'.strtolower($mode).'-report.json',null,['mode',$mode],['FINISHED'],$mode==='APPLY');
}
$add('economic-residual-stage','A · Preparació anticipada residual WEB/SIF (sense segell APPLY)',$p,'migration-residual-stage/stage-cron.php','migration-residual-stage/stage.local.php','run','migration-residual-stage-data/{run}/report.json',null,null,['FINISHED'],false);
foreach(['PREVIEW','APPLY','VERIFY'] as $mode){
    $id='dev-graph-'.strtolower($mode);
    $add($id,'A · DEV → PROD · '.$mode.' grafs històrics',$p,'migration-dev-graph/cron.php','migration-dev-graph/graph.local.php','run',
        'migration-dev-graph-data/{run}/'.strtolower($mode).'-report.json',null,['mode',$mode],['FINISHED'],$mode==='APPLY');
}
$add('dev-graph-apply-panel','DEV → PROD · APPLY amb còpia confirmada per operador',$p,'migration-dev-graph/panel-apply-cron.php','migration-dev-graph/graph.local.php','run','migration-dev-graph-data/{run}/apply-report.json',null,['mode','APPLY'],['FINISHED'],true,['migration-dev-graph/cron.php','migration-dev-graph/panel-authorization.php','migration-dev-graph-data/{run}/panel-apply-authorization.json']);
foreach(['PREVIEW','APPLY','VERIFY'] as $mode){
    $phase=strtolower($mode);$id='dev-graph-amount-'.$phase;
    $extra=['migration-dev-graph/graph.local.php'];
    if($mode==='APPLY')$extra[]='migration-amount-residual-data/{run}/panel-apply-authorization.json';
    $add($id,'A · PROD · '.$mode.' grafs residuals (cèntims exactes)',$p,'migration-dev-graph/amount-'.$phase.'-cron.php',null,null,'migration-amount-residual-data/{run}/'.$phase.'-report.json','prod-historical-amount-residual-20270102-01',['mode',$mode],['FINISHED'],$mode==='APPLY',$extra);
}
$add('economic-dev-export','Llegat · export econòmic V1 (substituït per dev-graph-export)',$d,'migration-economic-final/dev-export-cron.php','migration-economic-final/dev-export.local.php','run','migration-economic-dev-export-data/{run}/report.json');
$add('economic-prepare','A · Preparar reconstrucció residual / proves originals',$p,'migration-economic-final/prepare-cron.php',
    'migration-economic-final/prepare.local.php','run','migration-economic-prepare-data/{run}/report.json',null,null,['FINISHED','REVIEW_REQUIRED'],false);
foreach(['QUEUE','PREVIEW','APPLY','VERIFY'] as $mode){
    $add('economic-'.strtolower($mode),'Reconstrucció econòmica A/B · '.$mode,$mode==='QUEUE'?$both:$p,'migration-economic-final/cron.php',
        'migration-economic-final/economic-final.local.php','run','migration-economic-final-data/{run}/report.json',null,
        ['operation',$mode],['FINISHED','REVIEW_REQUIRED'],$mode==='APPLY',[],false);
}
$add('pack-dev','PACK · comprovació DEV',$d,'pack-final-normalization/dev-check-cron.php',null,null,'pack-final-dev-check-data/report.json','pack-dev-check',null,['FINISHED'],false,[],false);
$add('pack-preview','PACK · PREVIEW (només actius no cobrats)',$p,'pack-final-normalization/preview-cron.php','pack-final-normalization/preview.local.php','run',$data.'pack-final-normalization/{run}/report.json');
foreach(['PREPARE'=>['prepare-report.json',['SEALED']],'APPLY'=>['apply-report.json',['APPLY_COMPLETE_RECONCILE_REQUIRED']],'RECONCILE'=>['reconciliation-report.json',['RECONCILED','REVIEW_REQUIRED']]] as $mode=>[$report,$done]){
    $add('pack-'.strtolower($mode),'PACK · '.$mode.($mode==='RECONCILE'?' (run original)':' (només actius)'),$p,'pack-final-normalization/final-cron.php','pack-final-normalization/final.local.php','run',
        $data.'pack-final-normalization/{run}/'.$report,null,['mode',$mode],$done,$mode==='APPLY',
        $mode==='APPLY'?['pack-final-normalization/apply.local.php']:[],false);
}
$add('priority-check','CONTRAST · famílies operatives (lectura; després dels lots)',$p,'migration-priority/cron.php','migration-priority/priority.local.php','run','migration-priority-data/{run}/report.json',null,null,['FINISHED'],false,[]);
return $t;


