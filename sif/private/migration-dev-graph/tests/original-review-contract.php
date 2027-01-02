<?php
declare(strict_types=1);
define('PRISMA_BATCH_PRIVATE',true);
require_once dirname(__DIR__).'/graph.php';
require_once dirname(__DIR__).'/original-review.php';
function check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function reject(callable $f,string $code):void{try{$f();}catch(DomainException $e){check($e->getMessage()===$code,$code);return;}throw new RuntimeException('missed '.$code);}
$r=DevHistoricalGraph::row(['id'=>10,'num'=>'2020/123','import'=>'-12.40','E_FACT'=>'1','data'=>'2020-02-01','factura_relacionada'=>'9','num_comanda'=>null,'data_pagament'=>null]);
check(DevGraphOriginalReview::case($r,[$r])['route']==='ORIGINAL_EXACT_NOW','exact');
check(DevGraphOriginalReview::case($r,[array_replace($r,['import'=>'-012.4'])])['route']==='AMOUNT_REPRESENTATION_ONLY','cents');
foreach(['-12.401','12.40','-12.41',null,''] as $x)check(DevGraphOriginalReview::case($r,[array_replace($r,['import'=>$x])])['route']==='FISCAL_OR_IDENTITY_DIFFERENCE','money not exact');
check(DevGraphOriginalReview::case($r,[array_replace($r,['num_comanda'=>'','data_pagament'=>'2020-02-01'])])['route']==='PAYMENT_METADATA_ONLY','payment metadata');
foreach(['num'=>'2020/124','factura_relacionada'=>null,'E_FACT'=>'0'] as $k=>$v)check(DevGraphOriginalReview::case($r,[array_replace($r,[$k=>$v])])['route']==='FISCAL_OR_IDENTITY_DIFFERENCE',$k);
foreach([[],[$r,$r],[array_replace($r,['id'=>'11'])],[array_replace($r,['data'=>'0000-00-00'])],[array_replace($r,['data'=>'2026-10-30'])]] as $rows)check(DevGraphOriginalReview::case($r,$rows)['route']==='ORIGINAL_INVALID_OR_MISSING','invalid/missing');
$r2=array_replace($r,['id'=>'11']);$c=DevGraphOriginalReview::component([10=>$r,11=>$r2],[10=>[array_replace($r,['num_comanda'=>'x'])]]);
check($c['route']==='ORIGINAL_INVALID_OR_MISSING'&&$c['apply_authorized']===false,'component worst route');
check(DevGraphOriginalReview::originals(['format'=>DevHistoricalGraph::FORMAT,'graph'=>['evidence'=>['originals'=>[10=>$r]]]])===[10=>$r],'evidence');
reject(fn()=>DevGraphOriginalReview::originals(['format'=>DevHistoricalGraph::FORMAT,'graph'=>['evidence'=>['originals'=>[11=>$r]]]]),'ORIGINAL_REVIEW_ID');
$m=['components'=>[]];$p=['format'=>DevHistoricalGraph::FORMAT,'environment'=>'production','mode'=>'PREVIEW','status'=>'FINISHED','run'=>DevGraphOriginalReview::RUN,'manifest_sha256'=>DevGraphOriginalReview::MANIFEST,'hold_counts'=>['GRAPH_ORIGINAL_CHANGED'=>DevGraphOriginalReview::TOTAL],'flags_changed'=>0,'inserted_this_run'=>0,'holds'=>[],'ready_count'=>1,'ready_pages'=>[['components'=>[hash('sha256','ready')]]]];
for($i=0;$i<DevGraphOriginalReview::TOTAL;$i++){$h=hash('sha256','hold'.$i);$m['components'][]=['sha'=>$h,'hold'=>null];$p['holds'][$h]='GRAPH_ORIGINAL_CHANGED';}
$m['components'][]=['sha'=>hash('sha256','ready'),'hold'=>null];$other=hash('sha256','other');$m['components'][]=['sha'=>$other,'hold'=>null];$p['holds'][$other]='GRAPH_MEMBER_CHANGED';
check(count(DevGraphOriginalReview::cohort($m,$p))===56422,'cohort exact');
$bad=$p;$bad['ready_pages'][0]['components'][0]=$m['components'][0]['sha'];reject(fn()=>DevGraphOriginalReview::cohort($m,$bad),'ORIGINAL_REVIEW_COHORT');
$bad=$p;$bad['hold_counts']['GRAPH_ORIGINAL_CHANGED']--;reject(fn()=>DevGraphOriginalReview::cohort($m,$bad),'ORIGINAL_REVIEW_PREVIEW');
$runner=file_get_contents(dirname(__DIR__).'/original-review-cron.php');check(!str_contains($runner,'prodConnections($')&&!str_contains($runner,'GET_LOCK')&&str_contains($runner,'START TRANSACTION READ ONLY')&&str_contains($runner,'SET SESSION TRANSACTION READ ONLY'),'isolated read-only');
require_once dirname(__DIR__,2).'/migration-master/panel.php';
$method=new ReflectionMethod(MigrationMasterPanel::class,'uncertainGraph');
$job=['task'=>'dev-graph-apply-panel','status'=>'UNCERTAIN','run'=>DevGraphOriginalReview::RUN];
$html=$method->invoke(null,dirname(__DIR__,2),'production',$job);
check(str_contains($html,'VERSIÓ EXACTA')&&str_contains($html,'apply-report.json · ABSENT')&&!str_contains($html,'<form'),'uncertain read-only diagnosis');
check($method->invoke(null,dirname(__DIR__,2),'development',$job)===''&&$method->invoke(null,dirname(__DIR__,2),'production',array_replace($job,['status'=>'QUEUED']))==='','diagnosis only exact uncertain production owner');
echo "original-review contract PASS\n";
