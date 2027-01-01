<?php
declare(strict_types=1);
define('PRISMA_BATCH_PRIVATE',true);
require dirname(__DIR__).'/panel.php';
function check(bool $b,string $label):void {if(!$b)throw new RuntimeException($label);echo "PASS $label\n";}
umask(0077);
$base=sys_get_temp_dir().'/master-'.bin2hex(random_bytes(6));mkdir($base,0700);
function put(string $base,string $rel,array $r):void {
    $file=$base.'/'.$rel;if(!is_dir(dirname($file)))mkdir(dirname($file),0700,true);
    file_put_contents($file,json_encode($r,JSON_THROW_ON_ERROR));chmod($file,0600);
}
function removeTree(string $d):void {foreach(scandir($d) as $f){if(in_array($f,['.','..'],true))continue;$p=$d.'/'.$f;if(is_dir($p)&&!is_link($p))removeTree($p);else unlink($p);}rmdir($d);}
try {
    $hash=str_repeat('a',64);
    $s=['plan'=>$hash,'phase'=>'finished','busy'=>false,'auto'=>false,'total'=>10,'done'=>10,'completed'=>1,'batches'=>1];
    check(MigrationMasterPanel::lotState($s)['state']==='LOTS FINALITZATS','finished is not GO');
    check(MigrationMasterPanel::lotState(array_replace($s,['busy'=>'write']))['state']==='RESULTAT INCERT','uncertain write');
    check(MigrationMasterPanel::lotState(array_replace($s,['done'=>11]))['state']==='REVISIÓ','impossible progress');
    check(MigrationMasterPanel::lotState(array_replace($s,['error'=>'VERSION']))['state']==='BLOQUEJAT','blocked even finished');
    $cfg=['environment'=>'production','scope'=>'INITIAL_DOCUMENTS','run'=>'prod-docs-current-01','permit'=>null,'state'=>$base.'/migration-data/state'];
    $run='prod-docs-prior-01';
    $file='migration-data/state/'.hash('sha256',serialize(['production',$run])).'.json';
    put($base,$file,$s);
    put($base,'migration-master/runs.local.json',['environment'=>'production','lots'=>['plan1'=>['run'=>$run,'controller_plan'=>$hash]]]);
    $page=MigrationMasterPanel::render($base,$cfg,[]);
    check(str_contains($page,'A · Deixar WEB i SIF operatius')&&str_contains($page,'B · Històric i reconstrucció'),'two lanes');
    check(str_contains($page,'Pla documental 1 · registres inicials</b> · LOTS FINALITZATS'),'exact registered controller');
    check(!str_contains($page,'<form')&&!str_contains($page,'<section')&&!str_contains($page,'<script'),'existing form/sections untouched');
    put($base,'migration-master/runs.local.json',['environment'=>'development','lots'=>['plan1'=>['run'=>$run,'controller_plan'=>$hash]]]);
    check(!str_contains(MigrationMasterPanel::render($base,$cfg,[]),'registres inicials</b> · LOTS FINALITZATS'),'no cross-environment registration');
    $report='migration-economics-data/economics-prod-00001/report.json';
    put($base,$report,['format'=>'PRISMA_MIGRATION_ECONOMIC_V1','environment'=>'production','run'=>'economics-prod-00001','status'=>'FINISHED','secret'=>'<script>PII</script>']);
    check(MigrationMasterPanel::report($base,'production','economics')['state']==='FINISHED','current report');
    check(!str_contains(MigrationMasterPanel::render($base,$cfg,[]),'PII'),'no arbitrary report data');
    check(MigrationMasterPanel::report($base,'development','economics')===null,'report env mismatch');
    chmod($base.'/'.$report,0644);
    check(MigrationMasterPanel::report($base,'production','economics')===null,'public permissions rejected');
    chmod($base.'/'.$report,0600);
    $pack='migration-data/pack-final-normalization/pack-prod-preview-00001/report.json';
    $pr=['format'=>'PROD_PACK_FINAL_NORMALIZATION_PREVIEW_V1','version'=>'20270101-PACK-ACTIVE-ONLY-04','environment'=>'production','run'=>'pack-prod-preview-00001',
        'scope'=>'OPERATIONAL_UNPAID','status'=>'FINISHED','database_writes'=>0,'flags_changed'=>0,'apply_authorized'=>false,
        'statuses'=>['CANDIDATE_COMMERCIAL_ONLY'=>2,'REVIEW'=>1],'reasons'=>['PACK_COMPOSITION_AMBIGUOUS'=>1,'<script>PII</script>'=>1],'private_detail'=>'PII'];
    put($base,$pack,$pr);
    $page=MigrationMasterPanel::render($base,$cfg,[]);
    check(str_contains($page,'2 candidats')&&str_contains($page,'PACK_COMPOSITION_AMBIGUOUS')&&str_contains($page,hash_file('sha256',$base.'/'.$pack))&&!str_contains($page,'PII'),'PACK aggregate exact report SHA without private detail');
    check(MigrationMasterPanel::report($base,'development','pack-preview')===null,'PACK production only');
    put($base,$pack,array_replace($pr,['version'=>'old']));
    check(str_contains(MigrationMasterPanel::render($base,$cfg,[]),'PREVIEW anterior al criteri'),'old zero preview not prepared');
    put($base,$pack,array_replace($pr,['scope'=>'HISTORICAL']));
    check(str_contains(MigrationMasterPanel::render($base,$cfg,[]),'Normalització històrica diferida'),'historical report cannot suggest prepare');
    put($base,$pack,array_replace($pr,['statuses'=>['CANDIDATE_COMMERCIAL_ONLY'=>2,'DEFERRED_HISTORICAL_MEMBERS'=>1,'DEFERRED_INACTIVE_PACK'=>1]]));
    check(str_contains(MigrationMasterPanel::render($base,$cfg,[]),'2 famílies diferides'),'deferred families separate');
    put($base,$pack,array_replace($pr,['statuses'=>['REVIEW'=>3]]));
    check(str_contains(MigrationMasterPanel::render($base,$cfg,[]),'No hi ha candidats operatius'),'zero candidates no apply');
    put($base,$pack,$pr);
    put($base,'migration-data/pack-final-normalization/pack-prod-exec-00001/prepare-report.json',['status'=>'SEALED','scope'=>'OPERATIONAL_UNPAID',
        'preview_run'=>'pack-prod-preview-00001','environment'=>'production','database_writes'=>0,'apply_authorized'=>false,'counts'=>['REVIEW'=>3]]);
    check(str_contains(MigrationMasterPanel::render($base,$cfg,[]),'Cap cas executable: APPLY bloquejat.'),'sealed zero-ready explicit hold');
    $web='migration-data/web-prod-phase2/web-prod-phase2-20270101-01/execution/online/report.json';
    put($base,$web,['status'=>'ERROR','mode'=>'check','stage'=>'PROOF','code'=>'PREPARATION_HASH','state'=>null]);
    $wr=MigrationMasterPanel::report($base,'production','web-fields');
    check(str_contains($wr['detail'],'etapa PROOF')&&str_contains($wr['detail'],'codi PREPARATION_HASH'),'WEB error is actionable in the panel');
    put($base,$web,['status'=>'BACKUP_REQUIRED','mode'=>'check','stage'=>'REPORT','proof_compatibility'=>'DIRECT_ONLY','checked_batches'=>238,'total_batches'=>238,
        'proof_evidence'=>['DIAGNOSTIC'=>['match'=>'DOCUMENT_PROGRESS_ONLY','secret'=>'PII'],'PLAN'=>['match'=>'<script>PII</script>']]]);
    $wr=MigrationMasterPanel::report($base,'production','web-fields');
    check(str_contains($wr['detail'],'DIAGNOSTIC DOCUMENT_PROGRESS_ONLY')&&str_contains($wr['detail'],'238 / 238')&&str_contains($wr['detail'],'només via simplificada'),'normalized proof summary no GO');
    check(!str_contains(MigrationMasterPanel::render($base,$cfg,[]),'PII'),'no proof contents exposed');
    $audit='migration-data/final-sif-audit/audit-prod-00001/report.json';
    put($base,$audit,['format'=>'PROD_SIF_FINAL_RECONCILIATION_V1','status'=>'FINISHED','run'=>'audit-prod-00001','plans'=>[[] , []],'plan_chain_complete'=>true]);
    check(str_contains(MigrationMasterPanel::report($base,'production','audit')['detail'],'cadena incompleta'),'prefix not complete');
    check(MigrationMasterPanel::insert('<main><form></form></main>','<div>master</div>')==='<main><form></form><div>master</div></main>','existing controls preserved');
    check(MigrationMasterPanel::insert('login','<div>master</div>')==='login','no insertion without view boundary');
    // Refresh is an authenticated GET presentation feature only; never alter
    // the original lot controls, POST token or coordinator state.
    $activeFile='migration-master-data/state.json';$ownerRun='priority-prod-20270101-02';$task='priority-check';
    $queue=['format'=>'PRISMA_MIGRATION_MASTER_V2','rev'=>5,'history'=>[],'job'=>[
        'key'=>hash('sha256',"production\0".$task."\0".$ownerRun),'task'=>$task,'run'=>$ownerRun,'environment'=>'production',
        'status'=>'QUEUED','write'=>false,'pins'=>[],'expires'=>time()+43200,'ticks'=>1]];
    put($base,$activeFile,$queue);
    $oldPage='<main><form method="post"><input name="token" value="fixture-token"></form><script nonce="'.str_repeat('a',32).'">/* original */</script></main>';
    // Exact active-run incident summary; the later unrelated run may be
    // present in the private directory but is not the committed queue owner.
    $inc=['format'=>'PRISMA_MIGRATION_OPERATIONAL_PRIORITY_V1','environment'=>'production','run'=>$ownerRun,'status'=>'IN_PROGRESS',
        'counts'=>['families'=>1,'review'=>1,'observed'=>0,'document_families'=>0,'economic_families'=>0,'pack_families'=>0,'intent_families'=>0,'reasons'=>['MONEY_REVIEW'=>1]],
        'no_key'=>['gestio'=>0,'web'=>0,'intents'=>0,'payments'=>0],'go'=>'NO_GO','apply_authorized'=>false,'database_writes'=>0];
    put($base,'migration-priority-data/'.$ownerRun.'/report.json',$inc);
    $other='priority-prod-20270101-03';
    put($base,'migration-priority-data/'.$other.'/report.json',array_replace($inc,['run'=>$other,'counts'=>array_replace($inc['counts'],['reasons'=>['UNKNOWN_STATE'=>1]])]));
    $incidentPage=MigrationMasterPanel::render($base,$cfg,$s);
    $region=substr($incidentPage,strpos($incidentPage,'id="migration-incidents"'),strpos($incidentPage,'<p><b>Run del panell:')-strpos($incidentPage,'id="migration-incidents"'));
    check(str_contains($region,'Gestió i resolució d’incidències')&&str_contains($region,'MONEY_REVIEW')&&!str_contains($region,'UNKNOWN_STATE'),'incidents bind exact active run');
    check(!str_contains(MigrationMasterPanel::render($base,array_replace($cfg,['environment'=>'development']),$s),'id="migration-incidents"'),'no PROD incidence data in DEV');
    $master=MigrationMasterPanel::render($base,$cfg,$s);
    check(str_contains($master,'data-master-refresh="10"'),'queued owner enables 10 second refresh');
    check(str_contains(MigrationMasterPanel::render($base,$cfg,array_replace($s,['armed'=>true])),'data-master-refresh="10"'),'finished old lot approval marker does not block observation');
    $wrapped=MigrationMasterPanel::insert($oldPage,$master.'<div>coordinator</div>');
    check(str_contains($wrapped,'id="migration-master-live"')&&substr_count($wrapped,'nonce="'.str_repeat('a',32).'"')===2,'uses existing CSP nonce, wraps coordinator only');
    check(str_starts_with($wrapped,substr($oldPage,0,strpos($oldPage,'</main>')))&&str_contains($wrapped,'value="fixture-token"'),'old form and script preserved outside refresh region');
    check(str_contains($wrapped,"['inc_reason','inc_page','inc_idpag']")&&str_contains($wrapped,'url.searchParams.set(key,filter.get(key))'),'auto-refresh preserves read-only incident filters');
    check(str_contains($wrapped,"method:'GET',credentials:'same-origin',cache:'no-store',redirect:'error'")&&str_contains($wrapped,'const interval=10000')&&!str_contains($wrapped,"method:'POST'"),'only authenticated GET at 10 second interval');
    check(str_contains($wrapped,"document.addEventListener('submit',stop,true)")&&str_contains($wrapped,"details[open]")&&str_contains($wrapped,'window.scrollTo(x,y)'),'editing, expanded details, scroll protected');
    check(!str_contains(MigrationMasterPanel::insert('<main>no nonce</main>',$master),'const interval=10000'),'no script when existing nonce absent');
    $before=hash_file('sha256',$base.'/'.$activeFile);
    check(!str_contains(MigrationMasterPanel::render($base,$cfg,array_replace($s,['busy'=>'write'])),'data-master-refresh="10"'),'uncertain lot does not auto-refresh');
    check(!str_contains(MigrationMasterPanel::render($base,array_replace($cfg,['form_readonly'=>true]),$s),'data-master-refresh="10"'),'DEV form remains manual');
    check(!str_contains(MigrationMasterPanel::render($base,array_replace($cfg,['environment'=>'development']),$s),'data-master-refresh="10"'),'cross environment queue ignored');
    check(hash_file('sha256',$base.'/'.$activeFile)===$before,'GET presentation leaves queue bytes unchanged');
    foreach(['RUNNING','FINISHED','PAUSED','REVIEW','UNCERTAIN'] as $state){
        $fixture=$queue;$fixture['job']['status']=$state;put($base,$activeFile,$fixture);
        $master=MigrationMasterPanel::render($base,$cfg,$s);
        $wrapped=MigrationMasterPanel::insert($oldPage,$master.'<div>coordinator</div>');
        check(str_contains($wrapped,'id="migration-master-live"')&&str_contains($wrapped,'const interval=10000')===($state==='RUNNING'),'refresh gate '.$state.'; terminal still replaceable');
    }
    put($base,$activeFile,$queue);chmod($base.'/'.$activeFile,0644);
    check(!str_contains(MigrationMasterPanel::render($base,$cfg,$s),'data-master-refresh="10"'),'public queue file rejected');chmod($base.'/'.$activeFile,0600);
    $queue['job']['key']=str_repeat('b',64);put($base,$activeFile,$queue);
    check(!str_contains(MigrationMasterPanel::render($base,$cfg,$s),'data-master-refresh="10"'),'wrong queue identity rejected');
    mkdir($base.'/vault',0700);$snapshot=str_repeat('b',64);$server='server-verified';
    $m=[str_repeat('c',64),str_repeat('d',64)];
    foreach($m as $item)file_put_contents($base.'/vault/'.$item,'{}');
    $p=['format'=>'SIF_COORDINATED_DOCUMENTS_V1','status'=>'COMPILED_REQUIRES_PROD_PREFLIGHT','snapshot'=>$snapshot,'source_server'=>$server,'manifests'=>$m];
    $sha=hash('sha256',json_encode($p,JSON_THROW_ON_ERROR));put($base,'vault/'.$sha,$p);
    $cfg['config']=['private'=>$base.'/vault','snapshot'=>$snapshot,'pins'=>['gestio'=>['server'=>$server]]];
    $next=['run'=>'prod-docs-future-01','document_plan'=>$sha];
    $fragment=MigrationMasterPanel::documentFragment($base,$cfg,$s,$next);
    check(is_string($fragment)&&str_contains($fragment,"'permit' => NULL")&&strpos($fragment,$m[0])<strpos($fragment,$m[1]),'exact ordered fragment, no permit');
    check(MigrationMasterPanel::documentFragment($base,$cfg,array_replace($s,['phase'=>'apply']),$next)===null,'no fragment during active run');
    check(MigrationMasterPanel::documentFragment($base,array_replace($cfg,['permit'=>[]]),$s,$next)===null,'no fragment with permit');
    check(MigrationMasterPanel::documentFragment($base,$cfg,$s,['run'=>$cfg['run'],'document_plan'=>$sha])===null,'no run reuse');
    put($base,'vault/'.$sha,array_replace($p,['manifests'=>array_reverse($m)]));
    check(MigrationMasterPanel::documentFragment($base,$cfg,$s,$next)===null,'tampered plan bytes blocked');
} finally {removeTree($base);}

