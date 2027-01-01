<?php
declare(strict_types=1);
// No HTTP, no run parameters from requests, no writer or config edits.
if(PHP_SAPI!=='cli'||$argc!==1||realpath($_SERVER['SCRIPT_FILENAME']??'')!==realpath(__FILE__))exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
$pay=dirname(__DIR__,2);$private=$pay.'/private';$old=$private.'/migration';$root=null;$lock=null;$locked=false;$db=[];$state=null;$cfg=[];
try{
    require_once $old.'/lots/analysis-db.php';require_once $old.'/lots/initial-source.php';
    require_once $private.'/migration-coverage/audit-support.php';require_once $private.'/migration-coverage/coverage.php';
    foreach(['economic','projection','runtime'] as $name)require_once $private.'/migration-economics/'.$name.'.php';
    foreach(['batch','settlement','reconstruction','owners','schema','private-files','priority-documents','executor','prepare'] as $name)require_once __DIR__.'/'.$name.'.php';
    $cfg=EconomicFinalExecutor::config(__DIR__.'/prepare.local.php');
    MigrationEconomic::keys($cfg,['environment','run','queue_run','queue_report_sha256','evidence_index_sha256','budget_seconds','ca'],['dev_export_sha256','legacy_scope']);
    EconomicFinalPreparation::need($cfg['environment']==='production'&&MigrationLiveAnalysis::validRun($cfg['run'])
        &&MigrationLiveAnalysis::validRun($cfg['queue_run'])&&MigrationEconomic::hex($cfg['queue_report_sha256'])
        &&($cfg['evidence_index_sha256']===''||MigrationEconomic::hex($cfg['evidence_index_sha256']))
        &&is_int($cfg['budget_seconds'])&&$cfg['budget_seconds']>=3&&$cfg['budget_seconds']<=20&&is_array($cfg['ca']),'PREPARE_CONFIG');
    $base=$private.'/migration-economic-prepare-data';EconomicFinalFiles::dir($base,true);
    $root=$base.'/'.$cfg['run'];EconomicFinalFiles::dir($root,true);
    EconomicFinalPreparation::need(!is_link($base.'/lock'),'PREPARE_LOCK');$lock=fopen($base.'/lock','c');
    EconomicFinalPreparation::need(is_resource($lock)&&flock($lock,LOCK_EX|LOCK_NB),'PREPARE_BUSY');$locked=true;
    [$queueDir,$queue,$census]=EconomicFinalPreparation::source($pay,$cfg);
    require_once $pay.'/config/load-runtime-secrets.php';require_once $pay.'/src/autoload.php';
    $engine=EconomicFinalExecutor::config($old.'/produccio/config.php');$runtime=require $pay.'/config/sif.php';
    EconomicFinalPreparation::need(getenv('SIF_ENV')==='production'&&($runtime['env']??null)==='production'
        &&($engine['sif_root']??null)===$pay&&($engine['pins']['web']['schema']??'web')==='web'
        &&MigrationEconomic::hex($engine['snapshot']??null),'PREPARE_PROD_PIN');
    $vault=$engine['private'];EconomicFinalPreparation::need(is_string($vault)&&str_starts_with($vault,$private.'/'),'PREPARE_VAULT');
    EconomicFinalFiles::dir($vault);
    $export=null;$scope=$cfg['legacy_scope']??null;
    if($scope!==null){
        EconomicFinalPreparation::need($scope==='RESIDUAL'&&MigrationEconomic::hex($cfg['dev_export_sha256']??null),'LEGACY_PREPARE_CONFIG');
        $export=EconomicFinalFiles::json($vault.'/'.$cfg['dev_export_sha256'],67108864,$cfg['dev_export_sha256']);
        EconomicFinalPreparation::need(($export['format']??null)===EconomicLegacySource::FORMAT&&($export['environment']??null)==='development'
            &&($export['stable_two_passes']??null)===true&&($export['database_writes']??null)===0&&($export['apply_authorized']??null)===false
            &&is_array($export['graphs']??null)&&is_array($export['orphan_idpags']??null),'LEGACY_EXPORT_BINDING');
        EconomicFinalPreparation::verifiedExclusion($private,$export,$cfg['dev_export_sha256']);

    }else EconomicFinalPreparation::need(!isset($cfg['dev_export_sha256']),'LEGACY_PREPARE_CONFIG');
    $items=EconomicFinalPreparation::intake($vault,$cfg['evidence_index_sha256']);
    if($scope==='RESIDUAL')$items=EconomicFinalPreparation::residualInputs($vault,$items);
    // Reuse a previous verified reviewed corpus without rerunning that census.
    // The local config must still bind the exact run and review list; the
    // individual approved originals are hash checked again before copying.
    $ecoCfg=$private.'/migration-economics/economics.local.php';
    if($scope===null&&($census['review_total']??0)>0&&is_file($ecoCfg)){
        $ec=EconomicFinalExecutor::config($ecoCfg);
        if(($ec['run']??null)===$queue['census_run']&&($ec['environment']??null)==='production'&&MigrationEconomic::hex($ec['review_sha256']??null)){
            $er=$private.'/migration-economics-data/'.$queue['census_run'];
            $hs=EconomicFinalFiles::json($er.'/reviews.json',65536,$ec['review_sha256']);
            EconomicFinalPreparation::need(array_is_list($hs)&&count($hs)===$census['review_total']&&count($hs)<=MigrationEconomic::MAX_REVIEWS,'PREPARE_EXISTING_REVIEWS');
            foreach($hs as $h){
                EconomicFinalPreparation::need(MigrationEconomic::hex($h),'PREPARE_EXISTING_REVIEW_HASH');
                $p=EconomicFinalBatch::proof(EconomicFinalFiles::json($er.'/proofs/'.$h,1048576,$h),$h);
                // Copy only byte-exact private evidence. Do not copy data or a
                // DEV identity. No transformation of a reviewed proof.
                foreach([[$er.'/proofs/'.$h,$h],[$er.'/originals/'.$p['original_artifact'],$p['original_artifact']]] as [$file,$hash]){
                    $bytes=EconomicFinalFiles::bytes($file,33554432,$hash);$dest=$vault.'/'.$hash;
                    if(file_exists($dest)||is_link($dest))EconomicFinalFiles::bytes($dest,33554432,$hash);
                    else{
                        $tmp=tempnam($vault,'prepare-');EconomicFinalPreparation::need(is_string($tmp),'PREPARE_COPY');
                        try{EconomicFinalPreparation::need(chmod($tmp,0600)&&file_put_contents($tmp,$bytes,LOCK_EX)===strlen($bytes)&&rename($tmp,$dest),'PREPARE_COPY');}
                        finally{if(is_file($tmp))unlink($tmp);}
                    }
                }
                $items[]=['proof'=>$h];
            }
        }
    }
    // Same exact proof is one item (a competing approval with a different
    // proof SHA remains a collision). Never reintroduce a completed batch.
    $dedup=[];foreach($items as $item)$dedup[MigrationEconomic::hash($item)]=$item;$items=array_values($dedup);
    EconomicFinalPreparation::need(count($items)<=EconomicFinalPreparation::MAX_PROOFS,'PREPARE_INPUT_LIMIT');
    $plans=[];$descriptors=[];$planHashes=[];$audit=null;$chainBound=null;
    if($items||$export!==null){
        require_once $old.'/produccio/engine.php';require_once $old.'/lots/final-sif-audit.php';
        $audit=EconomicFinalExecutor::config($old.'/lots/final-sif-audit.local.php');
        EconomicFinalPreparation::need(is_array($audit['plans']??null)&&array_is_list($audit['plans'])&&count($audit['plans'])<=7,'PREPARE_PLAN_CONFIG');
        // A missing later sealed plan does not block earlier derived routes.
        // Never skip an earlier plan or accept a corrupted artifact.
        foreach($audit['plans'] as $h){
            EconomicFinalPreparation::need(MigrationEconomic::hex($h),'PREPARE_PLAN_HASH');
            if(!is_file($vault.'/'.$h)&&!is_link($vault.'/'.$h))break;
            $planHashes[]=$h;
        }
        if($planHashes)[$plans,$descriptors]=FinalSifAudit::plans($vault,$planHashes,$audit['document_snapshot'],$engine['pins']['gestio']['server']);
        $chainBound=MigrationEconomic::hash([$audit['plans'],$audit['document_snapshot'],$planHashes]);
    }
    $mapPath=$old.'/incremental-dev/panell/mapa.json';
    $spec=MigrationCoverageSupport::map(file_get_contents($mapPath));
    $files=[__FILE__,__DIR__.'/prepare.php',__DIR__.'/legacy-source.php',__DIR__.'/executor.php',__DIR__.'/batch.php',__DIR__.'/owners.php',
        __DIR__.'/reconstruction.php',__DIR__.'/settlement.php',__DIR__.'/priority-documents.php',__DIR__.'/private-files.php',
        $private.'/migration-economics/runtime.php',$private.'/migration-economics/economic.php',$mapPath,$old.'/lots/final-sif-audit.php'];
    $binding=MigrationEconomic::hash([$cfg,$engine['snapshot'],$engine['pins'],$chainBound,$items,array_map(fn($f)=>hash_file('sha256',$f),$files)]);
    $p=$root.'/state.json';
    $state=is_file($p)?EconomicFinalFiles::json($p,134217728):['binding'=>$binding,'phase'=>$export!==null?'LEGACY':($items?'PROOFS':'REQUESTS'),'cursor'=>0,'scanned'=>0,'skipped'=>0,'index'=>0,'manifest'=>0,'page'=>0,
        'rows'=>[],'map'=>[],'holds'=>[],'request_pages'=>[],'request_counts'=>[0,0,0],'batches'=>[],'pins'=>null,'finished'=>false];
    EconomicFinalPreparation::need(($state['binding']??null)===$binding,'PREPARE_RESUME_NEW_RUN');
    $report=static function(array $s,string $status,?string $code=null)use($cfg,$queue,$items,$planHashes,$descriptors,$scope):array{
        $phase=$s['phase'];$n=match($phase){'LEGACY'=>$s['scanned'],'PROOFS'=>$s['index'],'MANIFESTS'=>$s['manifest'],'SEAL'=>$s['seal']['cursor'],default=>$s['page']};
        $total=match($phase){'LEGACY'=>$queue['counts']['source_rows'],'PROOFS'=>count($items),'MANIFESTS'=>count($descriptors),'SEAL'=>count($s['seal']['rows']),default=>count($queue['review_pages'])};
        $ready=array_sum(array_column($s['batches'],'proofs'));
        return ['format'=>EconomicFinalPreparation::FORMAT,'environment'=>'production','run'=>$cfg['run'],'queue_run'=>$cfg['queue_run'],
            'status'=>$status,'legacy_scope'=>$scope,'skipped'=>$s['skipped']??0,'dev_excluded'=>$s['dev_excluded']??0,'outside_cutoff'=>$s['outside_cutoff']??0,'legacy_scanned'=>$s['scanned']??0,'derived_reviewed_inputs'=>$scope==='RESIDUAL'?count($items):0,'scope_complete'=>false,'code'=>$code,'phase'=>$phase,'processed'=>$n,'total'=>$total,
            'source_rows'=>$queue['counts']['source_rows'],'evidence_items'=>$scope!==null?($s['scanned']??0):count($items),'sealed_plans'=>count($planHashes),
            'sealed_batches'=>count($s['batches']),'sealed_proofs'=>$ready,'sealed_roles'=>array_count_values(array_column($s['batches'],'role')),'sealed_kinds'=>array_count_values(array_column($s['batches'],'kind')),'hold_counts'=>array_count_values(array_column($s['holds'],'code')),
            'priority_requests'=>$s['request_counts'],'request_pages'=>$s['request_pages'],
            'batches_index'=>$s['batches_index']??null,'next_batches'=>array_slice($s['batches'],0,20),
            'go'=>'NO_GO','apply_authorized'=>false,'database_writes'=>0,'flags_changed'=>0,'updated_utc'=>gmdate('c')];
    };
    if(!$state['finished']){
        $start=microtime(true);
        if(in_array($state['phase'],['PROOFS','REQUESTS','LEGACY'],true)){
            [$db,$pins]=MigrationCoverageSupport::connect($engine,$runtime,$cfg,'LEGACY');
            EconomicFinalPreparation::need($state['pins']===null||$state['pins']===$pins,'PREPARE_PINS_CHANGED');$state['pins']=$pins;
            $logical=['GESTIO'=>$db['gestio'],'WEB'=>$db['web'],'SIF'=>$db['factures']];
            if($state['phase']==='LEGACY'){
                EconomicFinalPreparation::need(count($planHashes)>0,'PRIORITY_SEAL_DOCUMENT_CHAIN');
                $prior=EconomicFinalExecutor::prior($pay,$engine,['format'=>EconomicFinalBatch::OPERATIONAL_FORMAT,'prior_plans'=>$planHashes,'document_manifests'=>[]]);
                $steps=0;$upper=MigrationEconomic::id($census['source_max_id']);$orphans=array_fill_keys($export['orphan_idpags'],true);
                // The old engine read one original per query and capped each
                // tick at 100 even for excluded rows. Keyset pages retain the
                // same upper bound; commit only actually examined cursors.
                $page=[];$blocked=[];
                while($steps<2500&&microtime(true)-$start<$cfg['budget_seconds']){
                    if(!$page){
                        $page=MigrationEconomic::read($logical['GESTIO'],'SELECT * FROM factures WHERE id>? AND id<=? ORDER BY id LIMIT 250',[$state['cursor'],$upper]);
                        if(!$page){
                            EconomicFinalPreparation::need($state['scanned']===$queue['counts']['source_rows'],'RESIDUAL_SOURCE_COUNT_CHANGED');
                            $state['phase']=$items?'PROOFS':'MANIFESTS';break;
                        }
                        $families=[];foreach($page as $r){
                            if(!isset($export['graphs'][(int)$r['id']])&&!empty($r['factura_relacionada']))$families[]=(int)$r['factura_relacionada'];
                        }
                        $blocked=EconomicFinalPreparation::residualOrphans($logical,array_values(array_unique($families)),$orphans);
                    }
                    $src=array_shift($page);$id=MigrationEconomic::dbId($src['id']);
                    $state['cursor']=$id;$state['scanned']++;$steps++;
                    try{
                        $class=EconomicFinalPreparation::residualClass($src,$export['graphs']);
                        if($class!=='CANDIDATE'){
                            $state['skipped']++;$k=$class==='DEV_EXCLUDED'?'dev_excluded':'outside_cutoff';$state[$k]=($state[$k]??0)+1;continue;
                        }
                        EconomicFinalPreparation::need(!isset($blocked[(int)$src['factura_relacionada']]),'DEV_UNALLOCATED_FAMILY');
                        $h=EconomicLegacySource::candidate($logical,$vault,$src,null);
                        if($h===null){$state['skipped']++;continue;}
                        $state['rows'][]=EconomicFinalPreparation::candidate($logical,$spec,$vault,['proof'=>$h],$prior,count($planHashes),$upper);
                    }catch(DomainException|TypeError|JsonException|\Prisma\Sif\Exception\SifException $e){
                        $state['holds'][]=['input'=>['invoice'=>$id],'code'=>EconomicFinalPreparation::code($e)];
                    }
                }
            }elseif($state['phase']==='PROOFS'){
                $prior=$planHashes?EconomicFinalExecutor::prior($pay,$engine,['format'=>EconomicFinalBatch::OPERATIONAL_FORMAT,
                    'prior_plans'=>$planHashes,'document_manifests'=>[]]):['keys'=>[],'seen'=>[],'taken'=>[],'date_parts'=>[],'environment'=>'production'];
                $steps=0;
                while($state['index']<count($items)&&$steps++<50&&microtime(true)-$start<$cfg['budget_seconds']){
                    $item=$items[$state['index']++];
                    try{
                        EconomicFinalPreparation::need(count($planHashes)>0,'PRIORITY_SEAL_DOCUMENT_CHAIN');
                        $state['rows'][]=EconomicFinalPreparation::candidate($logical,$spec,$vault,$item,$prior,count($planHashes),MigrationEconomic::id($census['source_max_id']));
                    }catch(DomainException|PDOException|TypeError|JsonException|\Prisma\Sif\Exception\SifException $e){
                        if($scope==='RESIDUAL'&&$e instanceof PDOException)throw $e;
                        $state['holds'][]=['input'=>$item,'code'=>EconomicFinalPreparation::code($e)];
                    }
                }
                if($state['index']===count($items))$state['phase']='MANIFESTS';
            }else{
                $steps=0;
                while($state['page']<count($queue['review_pages'])&&$steps++<8&&microtime(true)-$start<$cfg['budget_seconds']){
                    $h=$queue['review_pages'][$state['page']];
                    $page=EconomicFinalFiles::json($queueDir.'/'.$h,4194304,$h);
                    EconomicFinalPreparation::need(($page['format']??null)==='PRISMA_HISTORIC_REVIEW_QUEUE_PAGE_V1'
                        &&($page['environment']??null)==='production'&&($page['census_run']??null)===$queue['census_run']
                        &&($page['apply_authorized']??null)===false&&is_array($page['groups'])&&count($page['groups'])<=250,'PREPARE_QUEUE_PAGE');
                    $r=EconomicFinalPreparation::requests($logical,$page['groups']);
                    foreach($r as $rank=>$groups)if($groups){
                        $state['request_counts'][$rank]+=count($groups);
                        $state['request_pages'][]=EconomicFinalFiles::save($root,['format'=>'PRISMA_ECONOMIC_EVIDENCE_REQUESTS_V1',
                            'priority'=>$rank,'source_page'=>$h,'groups'=>$groups,'apply_authorized'=>false]);
                    }
                    $state['page']++;
                }
                if($state['page']===count($queue['review_pages']))$state['finished']=true;
            }
        }elseif($state['phase']==='MANIFESTS'){
            $required=[];foreach($state['rows'] as $r)foreach($r['documents'] as $k)$required[$k]=true;
            // Do not traverse historical manifests unnecessarily for a cohort
            // with no qualified proof or no document dependency.
            if(!$required)$state['manifest']=count($descriptors);
            $indexes=[];$steps=0;
            while($state['manifest']<count($descriptors)&&$steps++<100&&microtime(true)-$start<$cfg['budget_seconds']){
                $d=$descriptors[$state['manifest']++];$manifest=FinalSifAuditCron::manifest($vault,$d,$audit['document_snapshot'],$engine['pins']['gestio']['server']);
                foreach($manifest['entries'] as $e){
                    if(!in_array($e['kind'],['INVOICE','BRIDGE'],true))continue;
                    $k=MigrationDocumentPlan::key($e);if(!isset($required[$k]))continue;
                    if(!isset($indexes[$d['plan']])){
                        $plan=FinalSifAudit::artifact($vault,$plans[$d['plan']]['hash']);
                        $indexes[$d['plan']]=FinalSifAudit::artifact($vault,$plan['fingerprint_index'],33554432);
                    }
                    EconomicFinalPreparation::need(!isset($state['map'][$k])&&($indexes[$d['plan']][$k]??null)===MigrationDocumentPlan::digest($e),'PREPARE_DOCUMENT_INDEX');
                    $state['map'][$k]=$d['hash'];
                }
            }
            if($state['manifest']===count($descriptors)){
                // Global deduplication and ordering before any batch can be
                // published. The resumable SEAL phase keeps identical
                // boundaries regardless of cron tick length.
                $rows=array_column($state['rows'],null,'proof');
                $state['seal']=EconomicFinalPreparation::sealStart(array_values($rows));
                unset($state['rows']);$state['phase']='SEAL';
            }
        }elseif($state['phase']==='SEAL'){
            EconomicFinalPreparation::sealStep($state['seal'],$state['map'],$planHashes,$engine['snapshot'],fn($batch)=>EconomicFinalFiles::save($vault,$batch),$state['batches'],$state['holds'],1000,$start+$cfg['budget_seconds']);
            if($state['seal']['finished']){
                $state['batches_index']=EconomicFinalFiles::save($root,['format'=>'PRISMA_ECONOMIC_SEALED_BATCH_INDEX_V1',
                    'run'=>$cfg['run'],'environment'=>'production','batches'=>$state['batches'],'apply_authorized'=>false]);
                $state['finished']=true;
            }
        }else EconomicFinalPreparation::need(false,'PREPARE_PHASE');
        if($state['finished']&&$state['holds'])EconomicFinalFiles::save($root,['format'=>'PRISMA_ECONOMIC_PREPARATION_HOLDS_V1','holds'=>$state['holds'],'apply_authorized'=>false]);
        MigrationLiveAnalysis::atomic($p,$state);
    }
    $done=$state['finished'];$status=!$done?'IN_PROGRESS':($state['batches']?'FINISHED':'REVIEW_REQUIRED');
    $code=$done&&!$state['batches']?(($items||$export!==null)?'NO_SEALABLE_BATCH':'ORIGINAL_EVIDENCE_REQUIRED'):null;
    EconomicFinalFiles::report($root,$report($state,$status,$code));echo 'ECONOMIC_PREPARE_'.$status.PHP_EOL;exit(0);
}catch(Throwable $e){
    $code=class_exists('EconomicFinalPreparation')?EconomicFinalPreparation::code($e):'PREPARE_BOOT';
    if($locked&&$root)try{EconomicFinalFiles::report($root,['format'=>EconomicFinalPreparation::FORMAT,'run'=>$cfg['run'],
        'environment'=>'production','status'=>'ERROR','code'=>$code,'database_writes'=>0,'flags_changed'=>0,'apply_authorized'=>false,'go'=>'NO_GO']);}catch(Throwable){}
    fwrite(STDERR,'ECONOMIC_PREPARE_ERROR '.$code.PHP_EOL);exit(1);
}finally{
    foreach($db as $d)if($d->inTransaction())$d->rollBack();
    if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}
}
