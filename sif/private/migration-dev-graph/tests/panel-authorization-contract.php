<?php
declare(strict_types=1);
define('PRISMA_BATCH_PRIVATE',true);
require dirname(__DIR__).'/panel-authorization.php';
require dirname(__DIR__,2).'/migration-master/workflow.php';
use DevGraphPanelAuthorization as A;
use MigrationMasterWorkflow as W;
umask(0077);$n=0;
function ok(bool $v,string $why):void{global $n;if(!$v)throw new RuntimeException($why);echo 'PASS '.$why."\n";$n++;}
function reject(callable $f,string $code):void{try{$f();}catch(DomainException $e){ok($e->getMessage()===$code,$code);return;}throw new RuntimeException('expected '.$code);}
function put(string $p,string $s):void{if(!is_dir(dirname($p)))mkdir(dirname($p),0700,true);file_put_contents($p,$s);chmod($p,0600);}
function rm(string $p):void{if(is_dir($p)&&!is_link($p)){foreach(scandir($p) as $x)if($x!=='.'&&$x!=='..')rm($p.'/'.$x);rmdir($p);}else unlink($p);}
$dir=sys_get_temp_dir().'/graph-operator-test-'.bin2hex(random_bytes(6));mkdir($dir,0700);
try{
 $run='prod-historical-bulk-20270102-03';$now=1800000000;$m=str_repeat('a',64);
 $r=['format'=>'PRISMA_DEV_HISTORICAL_GRAPH_V1','environment'=>'production','run'=>$run,'mode'=>'PREVIEW','status'=>'FINISHED','apply_ready'=>true,'ready_count'=>53338,'manifest_sha256'=>$m,'flags_changed'=>0];
 $bytes=json_encode($r,JSON_THROW_ON_ERROR);$sha=hash('sha256',$bytes);$r['report_sha256']=$sha;
 $post=['ack'=>'1','graph_backup_confirmed'=>'1','provider_backup_ref'=>'fixture-provider-snapshot','manual_backup_ref'=>'fixture-frozen-db-backup'];
 $a=A::create($r,$post,$now);A::validate($a,$run,$m,$sha,$now+1);ok($a['provider_checksums_verified']===false&&$a['restore_tested_by_migrator']===false,'explicit operator evidence, not fake verification');
 reject(fn()=>A::create($r,array_replace($post,['graph_backup_confirmed'=>'0']),$now),'MASTER_GRAPH_BACKUP_CONFIRMATION');
 reject(fn()=>A::create($r,array_replace($post,['manual_backup_ref'=>'']),$now),'MASTER_GRAPH_BACKUP_CONFIRMATION');
 reject(fn()=>A::create(array_replace($r,['ready_count'=>0]),$post,$now),'MASTER_GRAPH_PREVIEW_REQUIRED');
 reject(fn()=>A::validate($a,$run,$m,str_repeat('b',64),$now+1),'GRAPH_PANEL_BACKUP_OR_FREEZE');
 reject(fn()=>A::validate($a,$run,$m,$sha,$a['expires']),'GRAPH_PANEL_BACKUP_OR_FREEZE');
 reject(fn()=>A::validate(array_replace($a,['operator_confirmed_writers_stopped'=>false]),$run,$m,$sha,$now+1),'GRAPH_PANEL_BACKUP_OR_FREEZE');
 ok(hash_file('sha256',dirname(__DIR__).'/cron.php')===A::CANONICAL_CRON,'original sealed cron stays unchanged');
 $base=$dir.'/migration-dev-graph-data/'.$run;put($base.'/'.$sha,$bytes);put($base.'/preview-report.json',json_encode($r));
 put($dir.'/migration-dev-graph/panel-authorization.php',file_get_contents(dirname(__DIR__).'/panel-authorization.php'));
 // Helper is already loaded in this test process; avoid redefinition via require_once on fixture path.
 put($dir.'/migration-dev-graph/panel-authorization.php','<?php // already loaded by this fixture');
 W::panelGraphAuthorization($dir,$run,$post,$now);$f=$base.'/'.A::FILE;$first=file_get_contents($f);ok((fileperms($f)&0077)===0,'private operator receipt');
 W::panelGraphAuthorization($dir,$run,array_replace($post,['provider_backup_ref'=>'other']),$now+1);ok(file_get_contents($f)===$first,'immutable authorization on resume');
 put($base.'/preview-report.json',json_encode(array_replace($r,['ready_count'=>1])));reject(fn()=>W::panelGraphAuthorization($dir,$run,$post,$now),'MASTER_GRAPH_PREVIEW_SEAL');
 put($base.'/preview-report.json',json_encode($r));unlink($f);put($base.'/apply-state.json','{}');reject(fn()=>W::panelGraphAuthorization($dir,$run,$post,$now),'MASTER_GRAPH_EXISTING_APPLY');
 $t=W::descriptor('dev-graph-apply-panel','production',$run);ok($t['write']===true&&in_array('migration-dev-graph-data/'.$run.'/'.A::FILE,$t['extra'],true),'receipt pinned to exact run');
 ok(W::descriptor('dev-graph-apply','production',$run)['entry']==='migration-dev-graph/cron.php','manual APPLY unchanged');
 reject(fn()=>W::descriptor('dev-graph-apply-panel','development',$run),'MASTER_TASK');
 // Test the actual master enqueue and fake CLI receipt, never SQL or real data.
 unlink($base.'/apply-state.json');
 put($dir.'/migration-dev-graph/graph.local.php',"<?php return ['environment'=>'production','run'=>'$run','mode'=>'PREVIEW'];");
 put($dir.'/migration-dev-graph/cron.php','<?php exit(1);');
 put($dir.'/migration-dev-graph/panel-apply-cron.php','<?php exit(1);');
 put($dir.'/migration/lots/local.php','<?php return [];');
 $state=['rev'=>0,'job'=>null,'history'=>[],'format'=>'PRISMA_MIGRATION_MASTER_V2'];$c=['environment'=>'production'];
 $form=$post+['task'=>'dev-graph-apply-panel','run'=>$run,'confirm'=>'APLICAR dev-graph-apply-panel '.$run];
 W::enqueue($dir,$c,$form,$state,$now);ok($state['job']['status']==='QUEUED'&&$state['job']['write']===true,'actual panel queues only after confirmation');
 W::tick($dir,$c,$state,function($entry)use($base,$run){ok(str_ends_with($entry,'/panel-apply-cron.php'),'dedicated CLI selected even with local PREVIEW');put($base.'/apply-report.json',json_encode(['format'=>'PRISMA_DEV_HISTORICAL_GRAPH_V1','environment'=>'production','run'=>$run,'mode'=>'APPLY','status'=>'FINISHED']));return 0;},$now+1);
 ok($state['job']['status']==='FINISHED','master accepts owner APPLY result '.($state['job']['code']??''));
 reject(function()use($dir,$c,$run,&$state,$now){W::enqueue($dir,$c,['task'=>'dev-graph-apply','run'=>$run,'confirm'=>'APLICAR dev-graph-apply '.$run,'ack'=>'1'],$state,$now+2);},'MASTER_ALREADY_DONE');
 echo "$n assertions PASS\n";
}finally{rm($dir);}
