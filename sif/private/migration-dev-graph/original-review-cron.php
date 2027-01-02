<?php
declare(strict_types=1);
// Independent, bounded GESTIO-only reader. No canonical APPLY lock or code
// change. No calls to prodConnections(): that would take WEB/SIF writer locks.
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
$root=null;$lock=null;$d=null;$s=null;
try{
    require __DIR__.'/bootstrap.php';require __DIR__.'/original-review.php';
    $cfg=devGraphConfig(__DIR__.'/graph.local.php','production');
    DevGraphOriginalReview::need($cfg['run']===DevGraphOriginalReview::RUN&&$cfg['manifest_sha256']===DevGraphOriginalReview::MANIFEST&&MigrationLiveAnalysis::validRun($cfg['export_run']??null),'ORIGINAL_REVIEW_RUN');
    [$root,$lock]=devGraphLock($private,'migration-original-review-data',$cfg['run']);
    $source=$private.'/migration-dev-graph-import/'.$cfg['export_run'];EconomicFinalFiles::dir($source);
    $m=EconomicFinalFiles::json($source.'/'.$cfg['manifest_sha256'],67108864,$cfg['manifest_sha256']);
    DevGraphOriginalReview::need(($m['format']??null)===DevHistoricalGraph::FORMAT&&($m['environment']??null)==='development'&&($m['run']??null)===$cfg['export_run']&&($m['cutoff']??null)===DevHistoricalGraph::CUT&&($m['stable_two_passes']??null)===true&&($m['database_writes']??null)===0&&($m['flags_changed']??null)===0,'ORIGINAL_REVIEW_MANIFEST');
    $preview=EconomicFinalFiles::json($private.'/migration-dev-graph-data/'.$cfg['run'].'/'.DevGraphOriginalReview::PREVIEW,67108864,DevGraphOriginalReview::PREVIEW);
    $eligible=DevGraphOriginalReview::cohort($m,$preview);unset($preview);
    $transport=new DevHistoricalGraphTransport($source,$m);unset($m);
    require_once $pay.'/config/load-runtime-secrets.php';require_once $old.'/produccio/core.php';
    MigrationLiveAnalysis::sourceConfigPrivate($old.'/produccio/config.php');$c=require $old.'/produccio/config.php';
    DevGraphOriginalReview::need(getenv('SIF_ENV')==='production'&&($c['sif_root']??null)===$pay&&realpath($pay)===$pay&&MigrationEconomic::hex($c['snapshot']??null)&&isset($c['pins']['gestio'],$c['connections']['gestio']),'ORIGINAL_REVIEW_PROD_PIN');
    $binding=DevHistoricalGraph::hash([$cfg['run'],$cfg['export_run'],$cfg['manifest_sha256'],DevGraphOriginalReview::PREVIEW,$c['pins']['gestio'],$c['snapshot'],$c['release'],devGraphCode(),hash_file('sha256',__FILE__),hash_file('sha256',__DIR__.'/original-review.php')]);
    $state=$root.'/state.json';$s=is_file($state)?EconomicFinalFiles::json($state,16777216):['binding'=>$binding,'cursor'=>0,'routes'=>[],'fields'=>[],'signatures'=>[],'samples'=>[],'pages'=>[],'original_occurrences'=>0];
    $total=count($eligible);DevGraphOriginalReview::need($s['binding']===$binding&&is_int($s['cursor'])&&$s['cursor']>=0&&$s['cursor']<=$total,'ORIGINAL_REVIEW_STATE');
    DevGraphOriginalReview::need(array_sum($s['routes'])===$s['cursor']&&array_sum(array_column($s['pages'],'count'))===$s['cursor'],'ORIGINAL_REVIEW_STATE');
    if($s['cursor']===$total&&is_file($root.'/report.json')){
        $last=EconomicFinalFiles::json($root.'/report.json',16777216);
        if(($last['status']??null)==='FINISHED'&&($last['processed']??null)===$total&&($last['preview_sha256']??null)===DevGraphOriginalReview::PREVIEW)exit(0);
    }
    if($s['cursor']<$total){
    // Same GESTIO PDO/session and identity pin as the original PREVIEW, but
    // do not open WEB or SIF connections and never request locks on them.
    $p=$c['connections']['gestio'];DevGraphOriginalReview::need(str_starts_with($p['dsn'],'mysql:'),'ORIGINAL_REVIEW_DRIVER');
    $d=new PDO($p['dsn'],$p['user'],$p['password'],[PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false,PDO::ATTR_PERSISTENT=>false,PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_STRINGIFY_FETCHES=>true]+($p['options']??[]));
    MigrationInitialSource::prepareSession($d);prodPin('gestio',single($d,'SELECT DATABASE() db,@@server_uuid AS `server`,CURRENT_USER() AS `account`,@@character_set_connection cs,@@foreign_key_checks fk,@@unique_checks uq,@@session.sql_mode modes'),$c['pins']['gestio']);
    DevGraphOriginalReview::need($d->exec('SET SESSION TRANSACTION READ ONLY')!==false&&$d->exec('START TRANSACTION READ ONLY')!==false&&$d->inTransaction(),'ORIGINAL_REVIEW_READ_ONLY');
    $deadline=microtime(true)+6;$first=$s['cursor'];
    while($s['cursor']<$total&&$s['cursor']-$first<512&&microtime(true)<$deadline){
        $orig=[];$ids=[];$offset=$s['cursor'];
        for($i=$offset;$i<min($total,$offset+128,$first+512);$i++){
            $item=$eligible[$i];$records=DevGraphOriginalReview::originals($transport->component($item));$orig[$item['sha']]=$records;
            foreach($records as $id=>$r)$ids[(string)$id]=true;
            if(microtime(true)>=$deadline)break;
        }
        $fetched=DevHistoricalGraph::sourceRows($d,array_keys($ids),true);$cases=[];
        foreach($orig as $h=>$records){$case=DevGraphOriginalReview::component($records,$fetched);$cases[$h]=$case;$route=$case['route'];$sig=$case['signature'];
            $s['routes'][$route]=($s['routes'][$route]??0)+1;$s['signatures'][$sig]=($s['signatures'][$sig]??0)+1;
            foreach($case['fields'] as $field)$s['fields'][$field]=($s['fields'][$field]??0)+1;
            $s['original_occurrences']+=count($records);
            // Max two representative components per pattern, with exact fields
            // private in the diagnostic report. Full cases are sealed pages.
            if(count($s['samples'][$sig]??[])<2)$s['samples'][$sig][]=['component_sha256'=>$h,'route'=>$route,'originals'=>array_slice($case['originals'],0,3)];
        }
        $n=count($cases);DevGraphOriginalReview::need($n>0,'ORIGINAL_REVIEW_BATCH');
        $page=EconomicFinalFiles::save($root,['format'=>'PRISMA_GRAPH_ORIGINAL_REVIEW_PAGE_V1','preview_sha256'=>DevGraphOriginalReview::PREVIEW,'offset'=>$offset,'cases'=>$cases,'apply_authorized'=>false]);
        $s['pages'][]=['sha'=>$page,'count'=>$n];$s['cursor']+=$n;MigrationLiveAnalysis::atomic($state,$s);
    }
    $d->rollBack();
    }
    arsort($s['signatures']);arsort($s['fields']);$finished=$s['cursor']===$total;
    EconomicFinalFiles::report($root,['format'=>DevGraphOriginalReview::FORMAT,'environment'=>'production','run'=>$cfg['run'],'preview_sha256'=>DevGraphOriginalReview::PREVIEW,'manifest_sha256'=>$cfg['manifest_sha256'],'status'=>$finished?'FINISHED':'IN_PROGRESS','processed'=>$s['cursor'],'total'=>$total,'route_counts'=>$s['routes'],'field_counts'=>$s['fields'],'field_signatures'=>$s['signatures'],'samples'=>$s['samples'],'original_occurrences'=>$s['original_occurrences'],'case_pages'=>$s['pages'],'scope'=>'GRAPH_ORIGINAL_CHANGED_ONLY','rolling'=>true,'database_writes'=>0,'flags_changed'=>0,'apply_authorized'=>false,'updated_utc'=>gmdate('c')]);
    exit(0);
}catch(Throwable $e){$code=function_exists('devGraphError')?devGraphError($e):'ORIGINAL_REVIEW_BOOT';if($root&&$lock)try{EconomicFinalFiles::report($root,['format'=>'PRISMA_GRAPH_ORIGINAL_REVIEW_V1','environment'=>'production','run'=>DevGraphOriginalReview::RUN,'preview_sha256'=>DevGraphOriginalReview::PREVIEW,'status'=>'ERROR','code'=>$code,'processed'=>$s['cursor']??0,'total'=>DevGraphOriginalReview::TOTAL,'database_writes'=>0,'flags_changed'=>0,'apply_authorized'=>false]);}catch(Throwable){}fwrite(STDERR,$code.PHP_EOL);exit(1);
}finally{if($d instanceof PDO&&$d->inTransaction())$d->rollBack();if(is_resource($lock))fclose($lock);}
