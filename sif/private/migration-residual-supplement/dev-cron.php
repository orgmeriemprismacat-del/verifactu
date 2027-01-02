<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
$root=null;$lock=null;$db=[];$cfg=[];
try{
    require dirname(__DIR__).'/migration-dev-graph/bootstrap.php';
    require dirname(__DIR__).'/migration-supplement/supplement.php';require dirname(__DIR__).'/migration-residual-stage/review.php';require __DIR__.'/remaining.php';
    $cfg=devGraphConfig(__DIR__.'/dev.local.php','development');
    [$root,$lock]=devGraphLock($private,'migration-residual-supplement-dev-data',$cfg['run']);
    [$main,$prior,$source]=MigrationRemainingSupplement::sourceManifests($private,$cfg,true);
    $cohort=MigrationRemainingSupplement::cohort($main,$prior,$cfg['export_run'],$cfg['supplement_run']);
    $transport=new DevHistoricalGraphTransport($source,$main);
    [$db,$pins]=MigrationAnalysisDb::open(['source_mode'=>'import']);
    foreach($db as $d){$d->setAttribute(PDO::ATTR_STRINGIFY_FETCHES,true);MigrationRemainingSupplement::need($d->exec('START TRANSACTION READ ONLY')!==false&&$d->inTransaction(),'REMAINING_READ_ONLY');}
    $d=$db['sif_dev'];$m=DevHistoricalGraph::schema($d);
    MigrationRemainingSupplement::need($m===$main['schema'],'REMAINING_SOURCE_SCHEMA');
    $binding=DevHistoricalGraph::hash([$cfg,$pins,$m,devGraphCode(),hash_file('sha256',__FILE__),hash_file('sha256',__DIR__.'/remaining.php'),
        hash_file('sha256',dirname(__DIR__).'/migration-supplement/supplement.php'),hash_file('sha256',dirname(__DIR__).'/migration-residual-stage/review.php')]);
    $file=$root.'/state.json';
    $s=is_file($file)?EconomicFinalFiles::json($file,16777216):['binding'=>$binding,'phase'=>'LOCATE','pending'=>[],'table_cursor'=>[],'roots'=>[],'scan_rows'=>0,'located'=>0,'cursor'=>0,'pass'=>1,'components'=>[],'cases'=>[],'holds'=>[],'counts'=>[],'members'=>[],'pack_cursor'=>0,'finished'=>false];
    MigrationRemainingSupplement::need($s['binding']===$binding,'REMAINING_NEW_RUN');
    $end=microtime(true)+$cfg['budget_seconds'];$items=array_keys($cohort);
    if($s['phase']==='LOCATE'){
        if(!isset($s['intake_done'])){
            foreach($cohort as $h=>$it){
                [$table,$key]=MigrationResidualReview::heldRoot($transport->component($it),$it['hold']);
                MigrationRemainingSupplement::need(!isset($s['pending'][$table][$key]),'REMAINING_DUPLICATE_ROOT');$s['pending'][$table][$key]=$h;
            }$s['intake_done']=true;
        }
        foreach(array_keys($s['pending']) as $t){
            $pk=$m[$t]['keys']['PRIMARY']??[];MigrationRemainingSupplement::need(count($pk)===1,'REMAINING_PK');
            $col=DevHistoricalGraph::q($pk[0]);$table=DevHistoricalGraph::q($t);
            while(microtime(true)<$end){
                $cursor=$s['table_cursor'][$t]??null;
                $rows=DevHistoricalGraph::read($d,'SELECT '.$col.' FROM '.$table.($cursor===null?'':' WHERE '.$col.' > ?').' ORDER BY '.$col.' LIMIT 1000',$cursor===null?[]:[$cursor]);
                if(!$rows){foreach($s['pending'][$t] as $key=>$h)$s['roots'][$h]=['table'=>$t,'key'=>$key,'pk'=>null];unset($s['pending'][$t]);break;}
                foreach($rows as $r){
                    $key=DevHistoricalGraph::key($t,$r,$m);
                    if(isset($s['pending'][$t][$key])){$h=$s['pending'][$t][$key];$s['roots'][$h]=['table'=>$t,'key'=>$key,'pk'=>$r[$pk[0]]];$s['located']++;unset($s['pending'][$t][$key]);}
                    $s['table_cursor'][$t]=$r[$pk[0]];$s['scan_rows']++;
                }
                if(!$s['pending'][$t]){unset($s['pending'][$t]);break;}
            }
            if(microtime(true)>=$end)break;
        }
        if(!$s['pending'])$s['phase']='PASS_1';
    }
    while(!$s['finished']&&$s['phase']!=='LOCATE'&&microtime(true)<$end){
        if($s['phase']==='PACK'){
            DevHistoricalGraphTransport::pack($root,$s,$end);
            if($s['pack_cursor']===count($s['components'])){
                $s['manifest']=EconomicFinalFiles::save($root,['format'=>MigrationRemainingSupplement::FORMAT,'environment'=>'development','run'=>$cfg['run'],
                    'export_run'=>$cfg['export_run'],'export_manifest_sha256'=>$cfg['export_manifest_sha256'],'supplement_run'=>$cfg['supplement_run'],'supplement_manifest_sha256'=>$cfg['supplement_manifest_sha256'],
                    'schema'=>$m,'stable_two_passes'=>true,'transport'=>DevHistoricalGraphTransport::FORMAT,'components'=>$s['components'],'holds'=>$s['holds'],'cases'=>$s['cases'],'counts'=>$s['counts'],
                    'source_cases'=>count($items),'scope_complete'=>false,'apply_authorized'=>false,'database_writes'=>0,'flags_changed'=>0]);
                $s['finished']=true;
            }break;
        }
        if($s['cursor']===count($items)){$s['pass']++;$s['cursor']=0;$s['phase']=$s['pass']===3?'PACK':'PASS_2';continue;}
        $h=$items[$s['cursor']];$old=$cohort[$h]['hold'];$r=$s['roots'][$h];$t=$r['table'];$code='ROOT_NOT_FOUND';$candidate=null;$artifact=null;$diag=null;$facts=null;$missing=null;$memberId=null;$g=null;
        if($r['pk']!==null){
            $pk=$m[$t]['keys']['PRIMARY'][0];
            $seed=DevHistoricalGraph::read($d,'SELECT * FROM '.DevHistoricalGraph::q($t).' WHERE '.DevHistoricalGraph::q($pk).'=? LIMIT 2',[$r['pk']]);
            if(count($seed)===1&&DevHistoricalGraph::key($t,$seed[0],$m)===$r['key']){
                $reads=new DevHistoricalGraphReads($d);
                try{
                    $g=DevHistoricalGraph::closure($d,$m,$t,$seed[0],$diag,$reads);
                    if($old==='GRAPH_ENROLLMENT_NOT_HISTORIC'&&$t==='commercial_operation'){
                        $x=MigrationRemainingSupplement::entry($g,$h,$r['key']);$member=MigrationSupplement::enrollment($g,$x);$memberId=$member['ID'];
                        MigrationRemainingSupplement::need(MigrationSupplement::liveMember($db['web_dev'],$memberId)===$member,'REMAINING_MEMBER_CHANGED');
                        MigrationRemainingSupplement::need(!isset($s['members'][$memberId])||$s['members'][$memberId]===$h,'REMAINING_DUPLICATE_MEMBER');
                        $artifact=EconomicFinalFiles::save($root,['format'=>MigrationRemainingSupplement::FORMAT,'kind'=>'ENROLLMENT','entry'=>$x,'graph'=>$g,'member'=>$member,'held_sha256'=>$h,'apply_authorized'=>false]);
                        $code='ENROLLMENT_PREPARED';
                    }else{
                        $g['evidence']=DevHistoricalGraph::evidence($d,$db['gestio_dev'],$db['web_dev'],$g,$m);
                        // Other components may overlap the principal graph;
                        // preserve evidence, never add them to the writer lane.
                        $candidate=EconomicFinalFiles::save($root,['format'=>'PRISMA_GRAPH_SUPPLEMENT_CANDIDATE_V1','held_sha256'=>$h,'graph'=>$g,'apply_authorized'=>false]);
                        $code='RECHECK_ELIGIBLE';
                    }
                }catch(DomainException $ex){$code=devGraphError($ex);}
                if($code==='GRAPH_PARENT_MISSING')try{$missing=MigrationResidualReview::missingParent($m,$t,$seed[0],$reads,microtime(true)+3);}catch(DomainException){}
                if($g!==null&&$artifact===null)$facts=MigrationResidualReview::facts($g,$db['web_dev']);
            }
        }
        $case=EconomicFinalFiles::save($root,['format'=>'PRISMA_REMAINING_CASE_V1','held_sha256'=>$h,'original_hold'=>$old,'current_hold'=>$code,'root'=>$r,
            'route'=>$artifact!==null?'ENROLLMENT_PREPARED':MigrationResidualReview::route($code),'facts'=>$facts,'edge'=>$diag['edge']??null,'missing_parent'=>$missing,'candidate_sha256'=>$candidate,'enrollment_sha256'=>$artifact,'apply_authorized'=>false]);
        if($s['pass']===1){
            $s['cases'][$h]=$case;$s['counts'][$code]=($s['counts'][$code]??0)+1;
            if($artifact!==null){$s['members'][$memberId]=$h;$s['components'][]=['sha'=>$artifact,'kind'=>'ENROLLMENT','held_sha256'=>$h,'hold'=>null];}
            else $s['holds'][$h]=$code;
        }else MigrationRemainingSupplement::need(($s['cases'][$h]??null)===$case,'REMAINING_SOURCE_CHANGED_NEW_RUN');
        $s['cursor']++;
    }
    MigrationLiveAnalysis::atomic($file,$s);
    $pack=$s['phase']==='PACK';$total=count($items);
    EconomicFinalFiles::report($root,['format'=>MigrationRemainingSupplement::FORMAT,'environment'=>'development','run'=>$cfg['run'],'status'=>$s['finished']?'FINISHED':'IN_PROGRESS',
        'phase'=>$s['phase'],'processed'=>$pack?$s['pack_cursor']:($s['phase']==='LOCATE'?$s['located']:($s['pass']-1)*$total+$s['cursor']),
        'total'=>$pack?count($s['components']):($s['phase']==='LOCATE'?$total:2*$total),'source_cases'=>$total,'located'=>$s['located'],'scan_rows'=>$s['scan_rows'],
        'counts'=>$s['counts'],'hold_counts'=>array_count_values($s['holds']),'prepared'=>count($s['components']),'bundle_count'=>$s['bundle_count']??0,
        'direct_components'=>$s['direct_components']??0,'manifest_sha256'=>$s['manifest']??null,'scope_complete'=>false,'apply_authorized'=>false,'database_writes'=>0,'flags_changed'=>0,'updated_utc'=>gmdate('c')]);
    exit(0);
}catch(Throwable $e){
    $code=function_exists('devGraphError')?devGraphError($e):'REMAINING_BOOT';
    if($root&&$lock)try{EconomicFinalFiles::report($root,['format'=>'PRISMA_HELD_RESIDUAL_SUPPLEMENT_V1','environment'=>'development','run'=>$cfg['run'],'status'=>'ERROR','code'=>$code,'flags_changed'=>0,'database_writes'=>0,'apply_authorized'=>false]);}catch(Throwable){}
    fwrite(STDERR,$code.PHP_EOL);exit(1);
}finally{foreach($db as $d)if($d->inTransaction())$d->rollBack();if(is_resource($lock))fclose($lock);}
