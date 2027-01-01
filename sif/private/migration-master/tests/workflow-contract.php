<?php
declare(strict_types=1);
define('PRISMA_BATCH_PRIVATE',true);
require dirname(__DIR__).'/workflow.php';
use MigrationMasterWorkflow as W;
umask(0077);
$base=sys_get_temp_dir().'/master-workflow-'.bin2hex(random_bytes(6));mkdir($base,0700);
$n=0;
function ck(bool $b,string $label):void{global $n;if(!$b)throw new RuntimeException($label);$n++;echo "PASS $label\n";}
function throws(callable $f,string $code):void{try{$f();}catch(DomainException $e){ck($e->getMessage()===$code,$code);return;}throw new RuntimeException('expected '.$code);}
function writeFile(string $p,string $b):void{if(!is_dir(dirname($p)))mkdir(dirname($p),0700,true);file_put_contents($p,$b);chmod($p,0600);}
function writeJson(string $p,array $r):void{writeFile($p,json_encode($r,JSON_THROW_ON_ERROR));}
function rm(string $p):void{if(is_dir($p)&&!is_link($p)){foreach(scandir($p) as $e)if($e!=='.'&&$e!=='..')rm($p.'/'.$e);rmdir($p);}else unlink($p);}
try{
    $run='coverage-prod-test-001';$c=['environment'=>'production','state'=>$base.'/migration-data/state'];
    mkdir($c['state'],0700,true);
    writeFile($base.'/migration/lots/local.php','<?php return [];');
    $cfg=$base.'/migration-coverage/coverage.local.php';writeFile($cfg,"<?php return ['environment'=>'production','run'=>'$run'];");
    writeFile($base.'/migration-coverage/cron.php','<?php exit(1);');
    $report=$base.'/migration-coverage-data/'.$run.'/report.json';
    $receipt=fn($state,$tick)=>['format'=>'PRISMA_WEB_SIF_MIGRATION_COVERAGE_V1','run'=>$run,'environment'=>'production','status'=>$state,'tick'=>$tick];
    ck(count(W::tasks())>=30,'all fixed tasks');
    throws(fn()=>W::descriptor('read-5','production','valid-run-1234'),'MASTER_TASK');
    throws(fn()=>W::descriptor('economic-apply','development','valid-run-1234'),'MASTER_TASK');
    throws(fn()=>W::descriptor('web-apply','production','web-prod-other-run'),'MASTER_TASK');
    throws(fn()=>W::descriptor('coverage','production','../outside-path'),'MASTER_TASK');
    $s=W::state($base);$p=['task'=>'coverage','run'=>$run,'confirm'=>'PREPARAR coverage '.$run];
    throws(function()use($base,$c,$p,&$s){W::enqueue($base,$c,array_replace($p,['confirm'=>'']),$s,100);},'MASTER_CONFIRM');
    W::enqueue($base,$c,$p,$s,100);ck(W::blocked($s)&&$s['job']['status']==='QUEUED','one slot');
    ck(W::state($base)===$s,'durable private state');
    throws(function()use($base,$c,$p,&$s){W::enqueue($base,$c,$p,$s,101);},'MASTER_ACTIVE');
    $calls=0;
    $launch=function($entry)use(&$calls,$report,$receipt){$calls++;if(!str_ends_with($entry,'/migration-coverage/cron.php'))throw new RuntimeException('entry');writeJson($report,$receipt($calls===1?'IN_PROGRESS':'FINISHED',$calls));return 0;};
    W::tick($base,$c,$s,$launch,102);ck($calls===1&&$s['job']['status']==='QUEUED','one bounded tick');
    W::tick($base,$c,$s,$launch,103);ck($calls===2&&$s['job']['status']==='FINISHED','terminal receipt');
    W::tick($base,$c,$s,$launch,104);ck($calls===2,'no repetition');
    throws(function()use($base,$c,$p,&$s){W::enqueue($base,$c,$p,$s,105);},'MASTER_ALREADY_DONE');
    $r2='coverage-prod-test-002';writeFile($cfg,"<?php return ['environment'=>'production','run'=>'$r2'];");
    $p2=['task'=>'coverage','run'=>$r2,'confirm'=>'PREPARAR coverage '.$r2];
    W::enqueue($base,$c,$p2,$s,110);
    writeFile($cfg,"<?php return ['environment'=>'production','run'=>'wrong-prod-run-123'];");
    W::tick($base,$c,$s,$launch,111);ck($s['job']['status']==='PAUSED'&&$calls===2&&$s['job']['code']==='MASTER_CONFIG_CHANGED','config drift blocks launch');
    W::enqueue($base,$c,array_replace($p2,['confirm'=>'REPRENDRE coverage '.$r2]),$s,112);
    W::tick($base,$c,$s,$launch,113);ck($s['job']['code']==='MASTER_OWNER_RUN'&&$calls===2,'configured run must match');
    writeFile($cfg,"<?php return ['environment'=>'production','run'=>'$r2'];");
    W::enqueue($base,$c,array_replace($p2,['confirm'=>'REPRENDRE coverage '.$r2]),$s,114);
    W::tick($base,$c,$s,$launch,114+43200);ck($s['job']['code']==='MASTER_EXPIRED'&&$calls===2,'no auto-renewal');
    $wp='web-prod-phase2-20270101-01';$wc=$base.'/migration/tools/web-prod-phase2-online.local.php';
    writeFile($wc,"<?php return ['mode'=>'apply'];");
    writeFile($base.'/migration/tools/web-prod-phase2-online-cron.php','<?php exit(1);');
    $a=['task'=>'web-apply','run'=>$wp,'confirm'=>'APLICAR web-apply '.$wp];
    throws(function()use($base,$c,$a,&$s){W::enqueue($base,$c,$a,$s,120);},'MASTER_OWNER_APPROVAL');
    W::enqueue($base,$c,$a+['ack'=>'1'],$s,120);
    W::tick($base,$c,$s,fn()=>1,121);
    ck($s['job']['status']==='UNCERTAIN'&&W::blocked($s),'write crash fails closed');
    throws(function()use($base,$c,$p2,&$s){W::enqueue($base,$c,$p2,$s,122);},'MASTER_ACTIVE');
    W::tick($base,$c,$s,function(){throw new RuntimeException('must not launch');},123);ck($s['job']['status']==='UNCERTAIN','uncertain not retried');
    $webReport=$base.'/migration-data/web-prod-phase2/'.$wp.'/execution/online/report.json';
    writeJson($webReport,['run'=>$wp,'status'=>'FINISHED','mode'=>'apply']);
    W::post($base,$c,['action'=>'master_review','revision'=>(string)$s['rev']]);
    $s=W::state($base);ck($s['job']['status']==='FINISHED','fresh terminal owner receipt recovers');
    throws(function()use($base,$c,$a,&$s){W::enqueue($base,$c,$a+['ack'=>'1'],$s,124);},'MASTER_ALREADY_DONE');
    throws(fn()=>W::post($base,$c,['action'=>'master_pause','revision'=>'0']),'MASTER_STALE');
    $checkRun='web-prod-phase2-20270101-01';
    $webCheck=W::descriptor('web-check','production',$checkRun);
    ck(W::terminal($webCheck,['value'=>['status'=>'BACKUP_REQUIRED','mode'=>'check']]),'check stops at backup gate');
    $wa=W::descriptor('web-apply','production',$checkRun);
    ck(!W::terminal($wa,['value'=>['status'=>'READY_NO_WRITES','mode'=>'check']]),'check never means applied');
    writeFile($wc,"<?php return ['mode'=>'check'];");
    throws(fn()=>W::validateOwner($base,$wa,$checkRun,'production'),'MASTER_OWNER_MODE');
    $held=$s;$held['job']['status']='PAUSED';$held['job']['write']=true;$held['job']['ticks']=2;
    ck(W::blocked($held),'partially applied paused writer blocks unrelated tasks');
    $t= W::descriptor('read-5','development','valid-run-1234');
    ck(str_contains($t['report'],'sif-dev-historical-links-transfer'),'fifth report owner exact');
    $e=W::descriptor('economic-apply','production','economic-prod-test-001');
    ck(W::terminal($e,['value'=>['mode'=>'verify','status'=>'FINISHED']]),'later economic stage blocks apply replay');
    ck(!W::terminal($e,['value'=>['mode'=>'preview','status'=>'FINISHED']]),'preview is not apply terminal');
    writeJson($c['state'].'/'.str_repeat('a',64).'.json',['phase'=>'apply','busy'=>'write','auto'=>false,'armed'=>false]);
    throws(fn()=>W::lotIdle($base,$c),'MASTER_LOT_ACTIVE');
    writeJson($c['state'].'/'.str_repeat('a',64).'.json',['phase'=>'finished','busy'=>false,'auto'=>false,'armed'=>true]);W::lotIdle($base,$c);ck(true,'finished prior lot preserved');
    $html=W::render($base,$c,str_repeat('b',64));ck(str_contains($html,'master_enqueue')&&!str_contains($html,'<?php return'),'authenticated UI never renders config');
    $html=W::render($base,$c,'',true);ck(!str_contains($html,'master_enqueue'),'readonly DEV form no actions');
    symlink($report,$base.'/alias.json');throws(fn()=>W::safe($base,'alias.json'),'MASTER_SYMLINK');
    echo "$n workflow checks PASS\n";
}finally{rm($base);}
