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
    $audit='migration-data/final-sif-audit/audit-prod-00001/report.json';
    put($base,$audit,['format'=>'PROD_SIF_FINAL_RECONCILIATION_V1','status'=>'FINISHED','run'=>'audit-prod-00001','plans'=>[[] , []],'plan_chain_complete'=>true]);
    check(str_contains(MigrationMasterPanel::report($base,'production','audit')['detail'],'cadena incompleta'),'prefix not complete');
    check(MigrationMasterPanel::insert('<main><form></form></main>','<div>master</div>')==='<main><form></form><div>master</div></main>','existing controls preserved');
    check(MigrationMasterPanel::insert('login','<div>master</div>')==='login','no insertion without view boundary');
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
