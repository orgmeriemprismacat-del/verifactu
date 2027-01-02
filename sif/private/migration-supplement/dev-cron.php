<?php
declare(strict_types=1);
// Only read live held roots; never open or lock the export checkpoint.
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
$root=null;$lock=null;$db=[];$cfg=[];
try{
    require dirname(__DIR__).'/migration-dev-graph/bootstrap.php';require __DIR__.'/supplement.php';
    $cfg=devGraphConfig(__DIR__.'/dev.local.php','development');
    MigrationSupplement::need(MigrationLiveAnalysis::validRun($cfg['export_run']??null)&&MigrationSupplement::hash($cfg['evidence_sha256']??null),'SUPPLEMENT_CONFIG');
    [$root,$lock]=devGraphLock($private,'migration-supplement-dev-data',$cfg['run']);
    $input=$private.'/migration-supplement-input';EconomicFinalFiles::dir($input);
    $e=EconomicFinalFiles::json($input.'/prisma-retinguts-evidencia-20270102.json',8388608,$cfg['evidence_sha256']);
    $items=MigrationSupplement::input($e,$cfg['export_run']);
    $source=$private.'/migration-dev-graph-export-data/'.$cfg['export_run'];EconomicFinalFiles::dir($source);
    [$db,$pins]=MigrationAnalysisDb::open(['source_mode'=>'import']);
    foreach($db as $d){$d->setAttribute(PDO::ATTR_STRINGIFY_FETCHES,true);MigrationSupplement::need($d->exec('START TRANSACTION READ ONLY')!==false&&$d->inTransaction(),'SUPPLEMENT_READ_ONLY');}
    $d=$db['sif_dev'];$m=DevHistoricalGraph::schema($d);
    $binding=DevHistoricalGraph::hash([$cfg,$pins,$m,devGraphCode(),hash_file('sha256',__FILE__),hash_file('sha256',__DIR__.'/supplement.php')]);
    $file=$root.'/state.json';
    $s=is_file($file)?EconomicFinalFiles::json($file,16777216):['binding'=>$binding,'pass'=>1,'cursor'=>0,'components'=>[],'results'=>[],'holds'=>[],'counts'=>[],'pack_cursor'=>0,'finished'=>false];
    MigrationSupplement::need($s['binding']===$binding,'SUPPLEMENT_SOURCE_NEW_RUN');
    $end=microtime(true)+$cfg['budget_seconds'];$total=count($items);
    while(!$s['finished']&&microtime(true)<$end){
        if($s['pass']===3){
            DevHistoricalGraphTransport::pack($root,$s,$end);
            if($s['pack_cursor']===count($s['components'])){
                $s['manifest']=EconomicFinalFiles::save($root,['format'=>MigrationSupplement::FORMAT,'environment'=>'development','run'=>$cfg['run'],
                    'export_run'=>$cfg['export_run'],'evidence_sha256'=>$cfg['evidence_sha256'],'source_checkpoint_sha256'=>$e['source_checkpoint_sha256'],'schema'=>$m,
                    'stable_two_passes'=>true,'transport'=>DevHistoricalGraphTransport::FORMAT,'components'=>$s['components'],'holds'=>$s['holds'],
                    'counts'=>$s['counts'],'source_cases'=>$total,'scope_complete'=>false,'apply_authorized'=>false,'database_writes'=>0,'flags_changed'=>0]);
                $s['finished']=true;
            }
            break;
        }
        if($s['cursor']===$total){$s['pass']++;$s['cursor']=0;continue;}
        $it=$items[$s['cursor']];$x=$it['row'];$kind=$it['kind'];$h=$x['held_sha256'];$result=null;$code=null;
        try{
            $held=EconomicFinalFiles::json($source.'/'.$h,65536,$h);
            $table=$kind==='PAIR'?'payment_transaction':'commercial_operation';
            $seed=DevHistoricalGraph::one(DevHistoricalGraph::find($d,$table,$kind==='PAIR'?['ID'=>(string)$x['payment_id_dev']]:['UUID_OPERATION'=>$x['operation_uuid']],false,2),'SUPPLEMENT_ROOT_MISSING');
            MigrationSupplement::held($held,$x,$kind,$m,$seed);
            $diag=null;$g=DevHistoricalGraph::closure($d,$m,$table,$seed,$diag);
            $artifact=['format'=>MigrationSupplement::FORMAT,'kind'=>$kind,'entry'=>$x,'graph'=>$g,'held_sha256'=>$h,'apply_authorized'=>false];
            if($kind==='ENROLLMENT'){
                $member=MigrationSupplement::enrollment($g,$x);
                MigrationSupplement::need(MigrationSupplement::liveMember($db['web_dev'],$member['ID'])===$member,'SUPPLEMENT_DEV_MEMBER_CHANGED');
                $artifact['member']=$member;
            }else $artifact['pair']=MigrationSupplement::pair($d,$db['gestio_dev'],$g,$x,$m);
            $result=EconomicFinalFiles::save($root,$artifact);
        }catch(DomainException $ex){$code=devGraphError($ex);}
        $v=['sha'=>$result,'hold'=>$code];
        if($s['pass']===1){
            $s['results'][$h]=$v;
            if($code!==null){$s['holds'][$h]=$code;$s['counts'][$kind.'_HOLD']=($s['counts'][$kind.'_HOLD']??0)+1;}
            else{$s['components'][]=['sha'=>$result,'kind'=>$kind,'held_sha256'=>$h,'hold'=>null];$s['counts'][$kind.'_PREPARED']=($s['counts'][$kind.'_PREPARED']??0)+1;}
        }else MigrationSupplement::need(($s['results'][$h]??null)===$v,'SUPPLEMENT_SOURCE_CHANGED_NEW_RUN');
        $s['cursor']++;
    }
    MigrationLiveAnalysis::atomic($file,$s);
    $pack=$s['pass']===3;
    EconomicFinalFiles::report($root,['format'=>MigrationSupplement::FORMAT,'environment'=>'development','run'=>$cfg['run'],'status'=>$s['finished']?'FINISHED':'IN_PROGRESS',
        'phase'=>$pack?'PACK':'PASS_'.$s['pass'],'processed'=>$pack?$s['pack_cursor']:($s['pass']-1)*$total+$s['cursor'],'total'=>$pack?count($s['components']):2*$total,
        'source_cases'=>$total,'counts'=>$s['counts'],'hold_counts'=>array_count_values($s['holds']),'bundle_count'=>$s['bundle_count']??0,'direct_components'=>$s['direct_components']??0,
        'manifest_sha256'=>$s['manifest']??null,'scope_complete'=>false,'apply_authorized'=>false,'database_writes'=>0,'flags_changed'=>0,'updated_utc'=>gmdate('c')]);
    exit(0);
}catch(Throwable $e){
    $code=function_exists('devGraphError')?devGraphError($e):'SUPPLEMENT_BOOT';
    if($root&&$lock)try{EconomicFinalFiles::report($root,['format'=>'PRISMA_HELD_SUPPLEMENT_V1','environment'=>'development','run'=>$cfg['run'],'status'=>'ERROR','code'=>$code,'flags_changed'=>0,'database_writes'=>0,'apply_authorized'=>false]);}catch(Throwable){}
    fwrite(STDERR,$code.PHP_EOL);exit(1);
}finally{foreach($db as $d)if($d->inTransaction())$d->rollBack();if(is_resource($lock))fclose($lock);}
