<?php
declare(strict_types=1);
define('PRISMA_BATCH_PRIVATE',true);
require dirname(__DIR__,2).'/migration-master/workflow.php';
use MigrationMasterWorkflow as W;
umask(0077);$n=0;
function ok(bool $v,string $why):void{global $n;if(!$v)throw new RuntimeException($why);echo 'PASS '.$why."\n";$n++;}
function reject(callable $f,string $code):void{try{$f();}catch(DomainException $e){ok($e->getMessage()===$code,$code);return;}throw new RuntimeException('expected '.$code);}
function put(string $p,string $s):void{if(!is_dir(dirname($p)))mkdir(dirname($p),0700,true);file_put_contents($p,$s);chmod($p,0600);}
function rm(string $p):void{if(is_dir($p)&&!is_link($p)){foreach(scandir($p) as $x)if($x!=='.'&&$x!=='..')rm($p.'/'.$x);rmdir($p);}else unlink($p);}
function crlf(string $s):string{return str_replace("\n","\r\n",$s);}
$dir=sys_get_temp_dir().'/graph-crlf-test-'.bin2hex(random_bytes(6));mkdir($dir,0700);
try{
 $run='prod-historical-bulk-20270102-03';$base=$dir.'/migration-dev-graph-data/'.$run;$owner=$dir.'/migration-dev-graph';$here=dirname(__DIR__);$now=1800000000;
 $canonical=file_get_contents($here.'/cron.php');$auth=file_get_contents($here.'/panel-authorization.php');$entry=file_get_contents($here.'/panel-apply-cron.php');
 $oldEntry=preg_replace('~    // FTP text transfers[^\n]*\n.*?unset\(\$canonical\);~s',"    DevGraphPanelAuthorization::need(hash_file('sha256',__DIR__.'/cron.php')===DevGraphPanelAuthorization::CANONICAL_CRON,'GRAPH_PANEL_ENGINE_VERSION');",$entry,1,$replaced);
 ok($replaced===1&&hash('sha256',crlf($oldEntry))==='de142b5f78610d6617981fb3dca65017bb352d2445bd03214f4d1c640e4ab46c','exact original PROD wrapper');
 ok(hash('sha256',crlf($canonical))==='ee58dc7f4b661ebdd3dae0ec7490f04e1744a50c04ad04b5caaae6373e8d9a74','exact original PROD canonical engine');
 ok(hash('sha256',crlf($auth))==='483e584d5cd4aa7e2a7039dfef4a8426769c4025dbba6da8acc8921c0adbe9de','exact original PROD authorization code');
 ok(hash('sha256',str_replace("\r\n","\n",crlf($canonical)))===hash('sha256',$canonical)&&hash('sha256',crlf($canonical))!==hash('sha256',$canonical),'new code check accepts equivalence; raw hash differs');
 ok(strpos($oldEntry,'GRAPH_PANEL_ENGINE_VERSION')<strpos($oldEntry,'devGraphLock(')&&strpos($oldEntry,'devGraphLock(')<strpos($oldEntry,'prodConnections('),'old gate necessarily before lock and database');
 put($owner.'/cron.php',crlf($canonical));put($owner.'/panel-authorization.php',crlf($auth));put($owner.'/panel-apply-cron.php',crlf($oldEntry));
 put($owner.'/graph.local.php',"<?php return ['environment'=>'production','run'=>'$run','mode'=>'PREVIEW'];");put($dir.'/migration/lots/local.php','<?php return [];');
 $r=['format'=>'PRISMA_DEV_HISTORICAL_GRAPH_V1','environment'=>'production','run'=>$run,'mode'=>'PREVIEW','status'=>'FINISHED','apply_ready'=>true,'ready_count'=>53338,'manifest_sha256'=>str_repeat('a',64),'flags_changed'=>0];$bytes=json_encode($r,JSON_THROW_ON_ERROR);$sha=hash('sha256',$bytes);put($base.'/'.$sha,$bytes);put($base.'/preview-report.json',json_encode($r+['report_sha256'=>$sha]));
 $post=['task'=>'dev-graph-apply-panel','run'=>$run,'ack'=>'1','graph_backup_confirmed'=>'1','provider_backup_ref'=>'fixture-provider-snapshot','manual_backup_ref'=>'fixture-frozen-db-backup','confirm'=>'APLICAR dev-graph-apply-panel '.$run];$c=['environment'=>'production'];$s=['rev'=>0,'job'=>null,'history'=>[],'format'=>'PRISMA_MIGRATION_MASTER_V2'];
 W::enqueue($dir,$c,$post,$s,$now);$authBytes=file_get_contents($base.'/panel-apply-authorization.json');W::tick($dir,$c,$s,fn()=>1,$now+1);
 ok($s['job']['status']==='UNCERTAIN'&&$s['job']['ticks']===1&&$s['job']['report_sha']===null,'original boot error is uncertain');$held=$s['job'];
 $resume=['task'=>'dev-graph-apply-panel','run'=>$run,'ack'=>'1','confirm'=>'REPRENDRE dev-graph-apply-panel '.$run];
 put($owner.'/panel-apply-cron.php',crlf($entry));$t=W::descriptor($resume['task'],'production',$run);$current=W::configPins($dir,$t);
 ok(W::graphCrlfBootRepair($dir,$held,$current),'exact one-time replacement accepted');
 require_once dirname(__DIR__,2).'/migration-master/panel.php';
 $diagnostic=new ReflectionMethod(MigrationMasterPanel::class,'uncertainGraph');
 $html=$diagnostic->invoke(null,$dir,'production',$held);
 ok(str_contains($html,'PEDAÇ CRLF DISPONIBLE')&&str_contains($html,'Pins diferents · 1')&&str_contains($html,'Pin diferent · <code>migration-dev-graph/panel-apply-cron.php</code>')&&str_contains($html,'CANVI AUTORITZABLE')&&!str_contains($html,$current['migration-dev-graph/graph.local.php']),'panel diagnoses exact differing pin without config hashes');
 put($owner.'/panel-apply-cron.php',$entry);ok(W::graphCrlfBootRepair($dir,$held,W::configPins($dir,$t)),'LF replacement also accepted');
 put($owner.'/panel-apply-cron.php',crlf($entry)."// unexpected\n");reject(fn()=>W::enqueue($dir,$c,$resume,$s,$now+2),'MASTER_GRAPH_ORIGINAL_PIN');
 put($owner.'/panel-apply-cron.php',crlf($entry));
 put($base.'/apply-state.json','{}');reject(fn()=>W::enqueue($dir,$c,$resume,$s,$now+2),'MASTER_GRAPH_ORIGINAL_PIN');unlink($base.'/apply-state.json');
 put($base.'/apply-report.json','{}');ok(!W::graphCrlfBootRepair($dir,$held,$current),'any report blocks upgrade');unlink($base.'/apply-report.json');
 put($owner.'/graph.local.php',"<?php return ['environment'=>'production','run'=>'$run','mode'=>'APPLY'];");reject(fn()=>W::enqueue($dir,$c,$resume,$s,$now+2),'MASTER_GRAPH_ORIGINAL_PIN');put($owner.'/graph.local.php',"<?php return ['environment'=>'production','run'=>'$run','mode'=>'PREVIEW'];");
 ok(!W::graphCrlfBootRepair($dir,array_replace($held,['ticks'=>2]),$current)&&!W::graphCrlfBootRepair($dir,array_replace($held,['run'=>'prod-historical-bulk-20270102-04']),$current),'not another run or repeated tick');
 // The exact reviewed local transition from the real original job's pin.
 $reviewedLocal= <<<'CFG'
<?php
return [
    'environment' => 'production',
    'run' => 'prod-historical-bulk-20270102-03',
    'export_run' => 'dev-historical-bulk-20270102-01',
    'manifest_sha256' => 'd13bdaf0a3c6ac6ed7421975310c6d259fa0d55e41f4a46ec39b44757c8fb75f',
    'mode' => 'APPLY',
    'budget_seconds' => 15,
    'preview_sha256' => '2dfa7bc79bd14aafdcc3d805f473c3c0dbc508f06fcc63799eeba6aa8b42806a',
    'permit_sha256' => null,
];
CFG;
 $reviewedLocal.="\n";
 $localKey='migration-dev-graph/graph.local.php';$originalLocalPin='09261b55aba37535eb82c3adcf6a017ddfbfd8c2f01109af662696052673f3b0';
 ok(hash('sha256',crlf($reviewedLocal))==='c7bb6622919eb5186fc27a780e19d20c850cfc2208fa77bb66e92e2f28c6eb1d'&&hash('sha256',$reviewedLocal)==='3e25e3e97a806ed58409374748fc9aef1225e0133348635c8678edc501d40551','exact reviewed PROD local bytes');
 $s['job']['pins'][$localKey]=$originalLocalPin;$heldReviewed=$s['job'];
 put($owner.'/graph.local.php',crlf($reviewedLocal));$newCurrent=W::configPins($dir,$t);ok(W::graphCrlfBootRepair($dir,$heldReviewed,$newCurrent),'two precise reviewed pin changes accepted');
 put($owner.'/graph.local.php',$reviewedLocal);ok(W::graphCrlfBootRepair($dir,$heldReviewed,W::configPins($dir,$t)),'reviewed local LF also accepted');
 put($owner.'/graph.local.php',str_replace("'budget_seconds' => 15","'budget_seconds' => 20",$reviewedLocal));reject(fn()=>W::enqueue($dir,$c,$resume,$s,$now+2),'MASTER_GRAPH_ORIGINAL_PIN');
 put($owner.'/graph.local.php',crlf($reviewedLocal));$bad=$newCurrent;$bad['migration/lots/local.php']=str_repeat('b',64);ok(!W::graphCrlfBootRepair($dir,$heldReviewed,$bad),'no additional pin difference accepted');
 W::enqueue($dir,$c,$resume,$s,$now+2);ok($s['job']['status']==='QUEUED'&&$s['job']['ticks']===1&&$s['job']['pin_repair']['reason']==='EXACT_CRLF_PRELOCK_BOOT'&&$s['job']['pin_repair']['reviewed_config']['previous_sha256']===$originalLocalPin&&$s['job']['pin_repair']['reviewed_config']['sha256']===$newCurrent[$localKey],'resume same run with recorded repair and reviewed config');
 ok(file_get_contents($base.'/panel-apply-authorization.json')===$authBytes&&file_get_contents($owner.'/cron.php')===crlf($canonical)&&file_get_contents($base.'/'.$sha)===$bytes,'authorization, raw canonical and sealed preview untouched');
 W::tick($dir,$c,$s,function($entry)use($base,$run){put($base.'/apply-report.json',json_encode(['format'=>'PRISMA_DEV_HISTORICAL_GRAPH_V1','environment'=>'production','run'=>$run,'mode'=>'APPLY','status'=>'FINISHED']));return 0;},$now+3);ok($s['job']['status']==='FINISHED','new pins accepted at next tick');
 echo "$n CRLF recovery assertions PASS\n";
}finally{rm($dir);}
