<?php
declare(strict_types=1);
// CLI PAY-DEV only. No DB connection or application; all outputs private.
// A skipped *empty* reader is not a coordinated plan. Prove the sealed fifth
// input and every page/index are empty of selections before omitting its plan.
final class MigrationEmptyHistoricalSupplement
{
    static function prove(array $m,array $r,array $index,string $server,callable $read):string{
        $C=MigrationDocumentPlan::class;
        $digest=$m['manifest']??null;unset($m['manifest']);
        $C::check(MigrationInitialSource::hex($digest)&&$digest===($index['supplement_historical']??null)
            &&$digest===MigrationInitialSource::hash($m)&&($m['format']??null)===SifDevTransfer::FORMAT
            &&($m['run']??null)===($index['supplement_historical_run']??null)
            &&($m['source_server']??null)===$server&&($m['approved']??null)===false
            &&($m['record_policy']??null)===$C::RECORD_POLICY,'COORDINATE_EMPTY_HISTORICAL_MANIFEST');
        foreach(['supplement_of','supplement_source_run','supplement_previous','supplement_previous_run',
            'supplement_remainder','supplement_remainder_run','supplement_structured','supplement_structured_run'] as $key){
            $C::check(isset($m[$key],$index[$key])&&$m[$key]===$index[$key],'COORDINATE_EMPTY_HISTORICAL_CHAIN');
        }
        $C::check(!isset($m['supplement_historical'])&&!isset($m['supplement_historical_run'])
            &&($r['format']??null)==='SIF_DEV_HISTORICAL_LINKS_TRANSFER_V1'&&($r['status']??null)==='FINISHED'
            &&($r['go']??null)==='NO_GO'&&($r['run']??null)===$m['run']&&($r['manifest']??null)===$digest
            &&($r['production_writes']??null)===0&&($r['approvals']??null)===0
            &&is_int($r['pages_total']??null)&&$r['pages_total']>=0&&($r['pages_processed']??null)===$r['pages_total']
            &&($r['counts']??null)===($m['counts']??null),'COORDINATE_EMPTY_HISTORICAL_REPORT');
        $counts=$m['counts']['factura']??[];
        $selected=$m['counts']['selected_kind']??[];
        $C::check(is_array($counts)&&($counts['CANDIDATE_REVIEW']??0)===0&&is_array($selected)
            &&!array_filter($selected,fn($n)=>$n!==0)&&($m['inventory']??null)===[]
            &&is_array($m['pages']??null)&&array_is_list($m['pages']),'COORDINATE_HISTORICAL_NOT_EMPTY');
        $actual=[];$seen=[];
        foreach($m['pages'] as $p){
            $C::check(is_string($p['file']??null)&&preg_match('/^page-[0-9]{7}\.json$/D',$p['file'])===1
                &&($p['index']??null)==='index-'.substr($p['file'],5)&&!isset($seen[$p['file']])
                &&MigrationInitialSource::hex($p['sha256']??null)&&MigrationInitialSource::hex($p['index_sha256']??null)
                &&is_int($p['n']??null)&&$p['n']>=0,'COORDINATE_EMPTY_HISTORICAL_PAGE');
            $seen[$p['file']]=true;
            $page=$read($p['file'],33554432,$p['sha256']);
            $compact=$read($p['index'],2097152,$p['index_sha256']);
            $C::check($compact===[]&&($page['format']??null)===SifDevTransfer::FORMAT&&($page['table']??null)==='factura'
                &&is_array($page['entries']??null)&&array_is_list($page['entries'])&&count($page['entries'])===$p['n'],'COORDINATE_HISTORICAL_NOT_EMPTY');
            foreach($page['entries'] as $e){
                $status=$e['status']??null;
                $C::check(is_string($status)&&$status!=='CANDIDATE_REVIEW'&&!isset($e['entry']),'COORDINATE_HISTORICAL_NOT_EMPTY');
                $actual[$status]=($actual[$status]??0)+1;
            }
        }
        $C::check(!array_filter($counts,fn($n)=>!is_int($n)||$n<0),'COORDINATE_EMPTY_HISTORICAL_COUNT');
        $counts=array_filter($counts,fn($n)=>$n>0);ksort($counts);ksort($actual);
        $C::check($actual===$counts,'COORDINATE_EMPTY_HISTORICAL_COUNT');
        return $digest;
    }
}

if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
ini_set('display_errors','0');umask(0077);
require_once __DIR__.'/sif-dev-transfer.php'; // existing validation + DocumentPlan via jobs.php
$C=MigrationDocumentPlan::class;
$lock=null;$active=false;$root=null;$binding=null;$statusRoot=null;
try{
    require_once dirname(__DIR__,3).'/config/load-runtime-secrets.php';
    $C::check(getenv('SIF_ENV')==='development','COORDINATE_DEV_ONLY');
    $cfg=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;MigrationLiveAnalysis::validate($c);
    $parent=dirname(__DIR__,2).'/migration-data';MigrationPreparation::privateDir($parent);
    $root=$parent.'/document-coordination';MigrationPreparation::privateDir($root);$statusRoot=$root;
    $selectedRun=$c['sif_transfer_run']??$c['run'];
    if(($c['sif_relations_run']??null)===$selectedRun||($c['sif_remainder_run']??null)===$selectedRun||($c['sif_structured_run']??null)===$selectedRun||($c['sif_historical_links_run']??null)===$selectedRun||($c['sif_residual_rectifications_run']??null)===$selectedRun||($c['sif_residual_originals_run']??null)===$selectedRun){
        $C::check(MigrationLiveAnalysis::validRun($selectedRun),'COORDINATE_RUN');
        $supplements=$root.'/supplements';MigrationPreparation::privateDir($supplements);
        $statusRoot=$supplements.'/'.$selectedRun;MigrationPreparation::privateDir($statusRoot);
    }
    $C::check(!is_link($root.'/lock'),'PATH');$lock=fopen($root.'/lock','c');$C::check(is_resource($lock),'LOCK');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "DOCUMENT_COORDINATE_BUSY\n";exit;}$active=true;
    $read=static function(string $p,int $max=16777216,?string $sha=null):array{
        MigrationLiveAnalysis::sourceConfigPrivate($p);return MigrationPreparation::read($p,$max,$sha);
    };
    $dir=static function(string $p)use($C):string{
        $C::check(is_dir($p)&&realpath($p)===$p&&!is_link($p)&&(fileperms($p)&0077)===0,'PATH');return $p;
    };
    // Reuse the other chat's final-batch handoff; it is not an approval.
    $finalBase=$dir($parent.'/dev-completion');$final=$read($finalBase.'/final-report.json');
    $C::check(($final['format']??null)==='DEV_FINAL_BATCH_PROPOSALS_V1'&&($final['status']??null)==='FINISHED'
        &&($final['go']??null)==='NO_GO'&&($final['approved_jobs']??null)===0&&($final['scope']??null)===['inscripcions','factures']
        &&MigrationLiveAnalysis::validRun($final['run']??null)&&($c['dev_completion_run']??$c['run'])===$final['run']
        &&MigrationInitialSource::hex($final['binding']??null)
        &&($final['pages_processed']??null)===($final['pages_total']??null),'COORDINATE_DEV_FINAL_REQUIRED');
    $finalDir=$dir($dir($finalBase.'/'.$final['run']).'/final-batches-v1');$fm=$read($finalDir.'/manifest.json');
    $C::check(($fm['format']??null)===$final['format']&&($fm['binding']??null)===$final['binding']&&($fm['approved']??null)===false
        &&($fm['go']??null)==='NO_GO'&&($fm['pages']??null)===$final['pages']&&($fm['manifest']??null)===$final['batch_manifest']
        &&MigrationInitialSource::hash([$fm['binding'],$fm['pages']])===$fm['manifest'],'COORDINATE_DEV_FINAL_MANIFEST');
    // Explicit finished output from each compiler. Do not select an arbitrary
    // old index left on disk after a failed compile/review.
    $gRun=$c['initial_run']??$c['run'];$dRun=$c['sif_transfer_run']??$c['run'];
    $C::check(MigrationLiveAnalysis::validRun($gRun)&&MigrationLiveAnalysis::validRun($dRun),'COORDINATE_RUN');
    $gDir=$dir($dir($parent.'/initial-source').'/'.$gRun);$dDir=$dir($dir($parent.'/sif-dev-transfer').'/'.$dRun);
    $gs=$read($gDir.'/compile-status.json');$ds=$read($dDir.'/compile-status.json');
    foreach([$gs,$ds] as $status)$C::check(($status['status']??null)==='FINISHED'&&($status['go']??null)==='NO_GO'
        &&MigrationInitialSource::hex($status['index_sha256']??null),'COORDINATE_COMPILER_REQUIRED');
    $C::check(MigrationInitialSource::hex($ds['binding']??null),'COORDINATE_COMPILER_REQUIRED');
    $dirs=[$dir($gDir.'/compiled'),$dir($dir($dDir.'/compiled').'/'.$ds['binding'])];
    $indexes=[$read($dirs[0].'/index.json',16777216,$gs['index_sha256']),$read($dirs[1].'/index.json',16777216,$ds['index_sha256'])];
    $snapshot=$indexes[0]['snapshot']??null;$server=$indexes[0]['source_server']??null;
    $C::check(MigrationInitialSource::hex($snapshot)&&is_string($server)&&preg_match('/^[a-f0-9-]{36}$/D',$server)===1,'COORDINATE_CUT');
    $supplement=isset($indexes[1]['supplement_of']);
    if($supplement){
        $C::check(MigrationInitialSource::hex($indexes[1]['supplement_of'])
            &&MigrationLiveAnalysis::validRun($indexes[1]['supplement_source_run']??null)
            &&$statusRoot!==$root,'COORDINATE_SUPPLEMENT_CONFIG');
    }
    $remainder=isset($indexes[1]['supplement_previous']);
    if($remainder)$C::check($supplement&&MigrationInitialSource::hex($indexes[1]['supplement_previous'])
        &&MigrationLiveAnalysis::validRun($indexes[1]['supplement_previous_run']??null),'COORDINATE_REMAINDER');
    $structured=isset($indexes[1]['supplement_remainder']);
    if($structured)$C::check($remainder&&MigrationInitialSource::hex($indexes[1]['supplement_remainder'])
        &&MigrationLiveAnalysis::validRun($indexes[1]['supplement_remainder_run']??null),'COORDINATE_STRUCTURED');
    $historical=isset($indexes[1]['supplement_structured']);
    if($historical)$C::check($structured&&MigrationInitialSource::hex($indexes[1]['supplement_structured'])
        &&MigrationLiveAnalysis::validRun($indexes[1]['supplement_structured_run']??null),'COORDINATE_HISTORICAL_LINKS');
    $residual=isset($indexes[1]['supplement_historical']);
    if($residual)$C::check($historical&&MigrationInitialSource::hex($indexes[1]['supplement_historical'])
        &&MigrationLiveAnalysis::validRun($indexes[1]['supplement_historical_run']??null)
        &&(($c['sif_residual_rectifications_run']??null)===$selectedRun||($c['sif_residual_originals_run']??null)===$selectedRun),'COORDINATE_RESIDUAL_RECTIFICATIONS');
    $files=[];
    foreach($indexes as $origin=>$index){
        $C::check(($index['status']??null)==='COMPILED_REQUIRES_PROD_PREFLIGHT'&&($index['go']??null)==='NO_GO'
            &&($index['snapshot']??null)===$snapshot&&($index['source_server']??null)===$server&&MigrationInitialSource::hex($index['review_sha256']??null)
            &&is_array($index['manifests']??null)&&array_is_list($index['manifests'])&&count($index['manifests'])===count(array_unique($index['manifests']))
            &&(!$origin||(($index['format']??null)===SifDevTransfer::FORMAT&&MigrationInitialSource::hex($index['manifest']??null))),'COORDINATE_INDEX');
        foreach($index['manifests'] as $sha){$C::check(MigrationInitialSource::hex($sha),'COORDINATE_MANIFEST');if(!$supplement||$origin)$files[]=[$origin,$sha];}
    }
    // An optional prior *coordinated* snapshot is a comparison baseline, never
    // proof of production commit. All currently approved unchanged entries
    // remain in the output: the durable PROD journal is the authority.
    $baseline=$c['document_coordination_baseline']??null;$old=[];
    $previousBaseline=$remainder?($c['document_coordination_previous_supplement']??null):null;
    $remainderBaseline=$structured?($c['document_coordination_remainder_baseline']??null):null;
    $structuredBaseline=$historical?($c['document_coordination_structured_baseline']??null):null;
    $historicalBaseline=$residual?($c['document_coordination_historical_baseline']??null):null;
    $historicalEmptyManifest=null;
    if($residual)$C::check(($indexes[1]['residual_original_plan']??null)===$baseline,'COORDINATE_RESIDUAL_ORIGINAL_PLAN');
    if($supplement)$C::check(MigrationInitialSource::hex($baseline),'COORDINATE_SUPPLEMENT_BASELINE');
    if($baseline!==null){
        $C::check(MigrationInitialSource::hex($baseline),'COORDINATE_BASELINE');
        $prev=$read($root.'/plans/'.$baseline,16777216,$baseline);
        $C::validate($prev,$prev['snapshot'],$server);
        if($supplement){
            $priorDir=$dir($parent.'/sif-dev-transfer/'.$indexes[1]['supplement_source_run']);
            $priorStatus=$read($priorDir.'/compile-status.json');
            $C::check(($priorStatus['status']??null)==='FINISHED'&&($priorStatus['index_sha256']??null)===$prev['sif_dev_index']
                &&$prev['snapshot']===$snapshot&&$prev['gestio_index']===$gs['index_sha256'],'COORDINATE_SUPPLEMENT_BASELINE');
            $priorIndex=$read($dir($dir($priorDir.'/compiled').'/'.$priorStatus['binding']).'/index.json',16777216,$prev['sif_dev_index']);
            $C::check(($priorIndex['manifest']??null)===$indexes[1]['supplement_of'],'COORDINATE_SUPPLEMENT_BASELINE');
        }
        $old=$read($root.'/plans/'.$prev['fingerprint_index'],67108864,$prev['fingerprint_index']);
        $C::check(count($old)<=$C::MAX_KEYS&&!array_filter($old,fn($h)=>!MigrationInitialSource::hex($h)),'COORDINATE_BASELINE');
    }
    if($remainder){
        $C::check(MigrationInitialSource::hex($previousBaseline)&&$previousBaseline!==$baseline,'COORDINATE_REMAINDER_BASELINE');
        $previousPlan=$read($root.'/plans/'.$previousBaseline,16777216,$previousBaseline);
        $C::validate($previousPlan,$snapshot,$server);
        $C::check(($previousPlan['supplement_of']??null)===$baseline&&$previousPlan['gestio_index']===$gs['index_sha256'],'COORDINATE_REMAINDER_BASELINE');
        $previousDir=$dir($parent.'/sif-dev-transfer/'.$indexes[1]['supplement_previous_run']);
        $previousStatus=$read($previousDir.'/compile-status.json');
        $C::check(($previousStatus['status']??null)==='FINISHED'&&($previousStatus['index_sha256']??null)===$previousPlan['sif_dev_index']
            &&MigrationInitialSource::hex($previousStatus['binding']??null),'COORDINATE_REMAINDER_BASELINE');
        $previousIndex=$read($dir($dir($previousDir.'/compiled').'/'.$previousStatus['binding']).'/index.json',16777216,$previousPlan['sif_dev_index']);
        $C::check(($previousIndex['manifest']??null)===$indexes[1]['supplement_previous']
            &&($previousIndex['supplement_of']??null)===$indexes[1]['supplement_of'],'COORDINATE_REMAINDER_BASELINE');
        $previousFingerprints=$read($root.'/plans/'.$previousPlan['fingerprint_index'],67108864,$previousPlan['fingerprint_index']);
        $C::check(count($old)+count($previousFingerprints)<=$C::MAX_KEYS&&!array_filter($previousFingerprints,fn($h)=>!MigrationInitialSource::hex($h)),'COORDINATE_REMAINDER_BASELINE');
        $C::supplementDisjoint($old,$previousFingerprints);$old+=$previousFingerprints;
    }
    if($structured){
        $C::check(MigrationInitialSource::hex($remainderBaseline)&&!in_array($remainderBaseline,[$baseline,$previousBaseline],true),'COORDINATE_STRUCTURED_BASELINE');
        $remainderPlan=$read($root.'/plans/'.$remainderBaseline,16777216,$remainderBaseline);
        $C::validate($remainderPlan,$snapshot,$server);
        $C::check(($remainderPlan['supplement_of']??null)===$baseline&&($remainderPlan['supplement_previous']??null)===$previousBaseline
            &&$remainderPlan['gestio_index']===$gs['index_sha256'],'COORDINATE_STRUCTURED_BASELINE');
        $remainderDir=$dir($parent.'/sif-dev-transfer/'.$indexes[1]['supplement_remainder_run']);
        $remainderStatus=$read($remainderDir.'/compile-status.json');
        $C::check(($remainderStatus['status']??null)==='FINISHED'&&($remainderStatus['index_sha256']??null)===$remainderPlan['sif_dev_index']
            &&MigrationInitialSource::hex($remainderStatus['binding']??null),'COORDINATE_STRUCTURED_BASELINE');
        $remainderIndex=$read($dir($dir($remainderDir.'/compiled').'/'.$remainderStatus['binding']).'/index.json',16777216,$remainderPlan['sif_dev_index']);
        $C::check(($remainderIndex['manifest']??null)===$indexes[1]['supplement_remainder']
            &&($remainderIndex['supplement_of']??null)===$indexes[1]['supplement_of']
            &&($remainderIndex['supplement_previous']??null)===$indexes[1]['supplement_previous'],'COORDINATE_STRUCTURED_BASELINE');
        $remainderFingerprints=$read($root.'/plans/'.$remainderPlan['fingerprint_index'],67108864,$remainderPlan['fingerprint_index']);
        $C::check(count($old)+count($remainderFingerprints)<=$C::MAX_KEYS&&!array_filter($remainderFingerprints,fn($h)=>!MigrationInitialSource::hex($h)),'COORDINATE_STRUCTURED_BASELINE');
        $C::supplementDisjoint($old,$remainderFingerprints);$old+=$remainderFingerprints;
    }
    if($historical){
        $C::check(MigrationInitialSource::hex($structuredBaseline)&&!in_array($structuredBaseline,[$baseline,$previousBaseline,$remainderBaseline],true),'COORDINATE_HISTORICAL_BASELINE');
        $structuredPlan=$read($root.'/plans/'.$structuredBaseline,16777216,$structuredBaseline);
        $C::validate($structuredPlan,$snapshot,$server);
        $C::check(($structuredPlan['supplement_of']??null)===$baseline&&($structuredPlan['supplement_previous']??null)===$previousBaseline
            &&($structuredPlan['supplement_remainder']??null)===$remainderBaseline&&$structuredPlan['gestio_index']===$gs['index_sha256'],'COORDINATE_HISTORICAL_BASELINE');
        $structuredDir=$dir($parent.'/sif-dev-transfer/'.$indexes[1]['supplement_structured_run']);
        $structuredStatus=$read($structuredDir.'/compile-status.json');
        $C::check(($structuredStatus['status']??null)==='FINISHED'&&($structuredStatus['index_sha256']??null)===$structuredPlan['sif_dev_index']
            &&MigrationInitialSource::hex($structuredStatus['binding']??null),'COORDINATE_HISTORICAL_BASELINE');
        $structuredIndex=$read($dir($dir($structuredDir.'/compiled').'/'.$structuredStatus['binding']).'/index.json',16777216,$structuredPlan['sif_dev_index']);
        $C::check(($structuredIndex['manifest']??null)===$indexes[1]['supplement_structured']
            &&($structuredIndex['supplement_of']??null)===$indexes[1]['supplement_of']
            &&($structuredIndex['supplement_previous']??null)===$indexes[1]['supplement_previous']
            &&($structuredIndex['supplement_remainder']??null)===$indexes[1]['supplement_remainder'],'COORDINATE_HISTORICAL_BASELINE');
        $structuredFingerprints=$read($root.'/plans/'.$structuredPlan['fingerprint_index'],67108864,$structuredPlan['fingerprint_index']);
        $C::check(count($old)+count($structuredFingerprints)<=$C::MAX_KEYS&&!array_filter($structuredFingerprints,fn($h)=>!MigrationInitialSource::hex($h)),'COORDINATE_HISTORICAL_BASELINE');
        $C::supplementDisjoint($old,$structuredFingerprints);$old+=$structuredFingerprints;
    }
    if($residual&&$historicalBaseline===null){
        // No plan hash must be fabricated for a fifth reader with zero jobs.
        $historicalDir=$dir($parent.'/sif-dev-transfer/'.$indexes[1]['supplement_historical_run']);
        $historicalReport=$read($dir($parent.'/sif-dev-historical-links-transfer').'/report.json');
        $historicalManifest=$read($historicalDir.'/manifest.json');
        $historicalEmptyManifest=MigrationEmptyHistoricalSupplement::prove($historicalManifest,$historicalReport,$indexes[1],$server,
            static fn(string $name,int $limit,string $sha):array=>$read($historicalDir.'/'.$name,$limit,$sha));
    }elseif($residual){
        $C::check(MigrationInitialSource::hex($historicalBaseline)&&!in_array($historicalBaseline,[$baseline,$previousBaseline,$remainderBaseline,$structuredBaseline],true),'COORDINATE_RESIDUAL_BASELINE');
        $historicalPlan=$read($root.'/plans/'.$historicalBaseline,16777216,$historicalBaseline);
        $C::validate($historicalPlan,$snapshot,$server);
        $C::check(($historicalPlan['supplement_of']??null)===$baseline&&($historicalPlan['supplement_previous']??null)===$previousBaseline
            &&($historicalPlan['supplement_remainder']??null)===$remainderBaseline&&($historicalPlan['supplement_structured']??null)===$structuredBaseline&&$historicalPlan['gestio_index']===$gs['index_sha256'],'COORDINATE_RESIDUAL_BASELINE');
        $historicalDir=$dir($parent.'/sif-dev-transfer/'.$indexes[1]['supplement_historical_run']);
        $historicalStatus=$read($historicalDir.'/compile-status.json');
        $C::check(($historicalStatus['status']??null)==='FINISHED'&&($historicalStatus['index_sha256']??null)===$historicalPlan['sif_dev_index']
            &&MigrationInitialSource::hex($historicalStatus['binding']??null),'COORDINATE_RESIDUAL_BASELINE');
        $historicalIndex=$read($dir($dir($historicalDir.'/compiled').'/'.$historicalStatus['binding']).'/index.json',16777216,$historicalPlan['sif_dev_index']);
        $C::check(($historicalIndex['manifest']??null)===$indexes[1]['supplement_historical']
            &&($historicalIndex['supplement_of']??null)===$indexes[1]['supplement_of']
            &&($historicalIndex['supplement_previous']??null)===$indexes[1]['supplement_previous']
            &&($historicalIndex['supplement_remainder']??null)===$indexes[1]['supplement_remainder']
            &&($historicalIndex['supplement_structured']??null)===$indexes[1]['supplement_structured'],'COORDINATE_RESIDUAL_BASELINE');
        $historicalFingerprints=$read($root.'/plans/'.$historicalPlan['fingerprint_index'],67108864,$historicalPlan['fingerprint_index']);
        $C::check(count($old)+count($historicalFingerprints)<=$C::MAX_KEYS&&!array_filter($historicalFingerprints,fn($h)=>!MigrationInitialSource::hex($h)),'COORDINATE_RESIDUAL_BASELINE');
        $C::supplementDisjoint($old,$historicalFingerprints);$old+=$historicalFingerprints;
    }
    $bindingParts=[$C::FORMAT,$fm['manifest'],$gs['index_sha256'],$ds['index_sha256'],$baseline,'FTP_PROOF_INVENTORY_V1'];
    if($remainder)$bindingParts[]=$previousBaseline;
    if($structured)$bindingParts[]=$remainderBaseline;
    if($historical)$bindingParts[]=$structuredBaseline;
    if($residual)$bindingParts[]=$historicalEmptyManifest===null?$historicalBaseline:['SEALED_EMPTY_FIFTH_V1',$historicalEmptyManifest];
    $binding=MigrationInitialSource::hash($bindingParts);
    $work=$root.'/'.$binding;MigrationPreparation::privateDir($work);$plans=$root.'/plans';MigrationPreparation::privateDir($plans);
    $path=$work.'/state.json';$state=is_file($path)?$read($path,134217728):[
        'binding'=>$binding,'phase'=>'SCAN','cursor'=>0,'stage'=>0,'selected'=>[],'proofs'=>[],'stats'=>['overlap_identical'=>0],
        'manifest_hashes'=>[],'counts'=>[0,0,0,0,0,0],'transfer_proofs'=>[]];
    $C::check($state['binding']===$binding&&in_array($state['phase'],['SCAN','EMIT','FINISHED'],true),'COORDINATE_RESUME');
    $report=static function(string $status,array $extra=[])use($statusRoot,$binding){
        MigrationLiveAnalysis::atomic($statusRoot.'/status.json',['status'=>$status,'go'=>'NO_GO','binding'=>$binding]+$extra);
    };
    $report('IN_PROGRESS',['phase'=>$state['phase'],'cursor'=>$state['cursor']]);
    $load=static function(int $i)use($files,$indexes,$dirs,$read,$C,$snapshot,$server):array{
        [$origin,$sha]=$files[$i];$m=$read($dirs[$origin].'/'.$sha,16777216,$sha);
        prodInitialDocumentManifest($m,['snapshot'=>$snapshot,'pins'=>['gestio'=>['server'=>$server]]]);
        $C::check(count($m['entries'])<=100&&($m['review_sha256']??null)===$indexes[$origin]['review_sha256']
            &&($origin?($m['dev_transfer_manifest']??null)===$indexes[$origin]['manifest']:!isset($m['dev_transfer_manifest'])),'COORDINATE_MANIFEST_BINDING');
        return $m;
    };
    $save=static function(string $sha,array $data)use($plans,$C):void{
        MigrationLiveAnalysis::atomic($plans.'/'.$sha,$data);$C::check(hash_equals($sha,hash_file('sha256',$plans.'/'.$sha)),'COORDINATE_OUTPUT_HASH');
    };
    $start=microtime(true);
    while($state['phase']!=='FINISHED'&&microtime(true)-$start<min(12,$c['budget_seconds'])){
        if($state['cursor']===count($files)){
            if($state['phase']==='SCAN'){$state['phase']='EMIT';$state['cursor']=0;}
            else{$state['stage']++;$state['cursor']=0;if($state['stage']===6)$state['phase']='FINISHED';}
            continue;
        }
        $i=$state['cursor'];$m=$load($i);
        if($state['phase']==='SCAN'){
            $lastProof=null;$recordProof=null;
            foreach($m['entries'] as $n=>$e){
                // No synthetic or missing evidence; the real executor will
                // recheck original bytes again in PROD before applying.
                $proof=$parent.'/evidencies/'.$e['decision']['proof'];MigrationLiveAnalysis::sourceConfigPrivate($proof);
                if($lastProof!==$proof){
                    $C::check(filesize($proof)>0&&hash_equals($e['decision']['proof'],hash_file('sha256',$proof)),'COORDINATE_PROOF_BYTES');
                    $lastProof=$proof;$recordProof=null;
                }
                if(isset($e['record_policy'])){
                    $recordProof??=$read($proof,1048576,$e['decision']['proof']);
                    $C::recordProof($recordProof,$C::recordEvidence($e));
                }
                try{$C::add($state['selected'],$state['stats'],$state['proofs'],$e,$i,$n,(bool)$files[$i][0]);}
                catch(DomainException $ex){
                    // Key and input references stay private; only the fixed
                    // error code is exposed in the aggregate status.
                    MigrationLiveAnalysis::atomic($work.'/conflict.json',['key'=>$C::key($e),'input'=>$files[$i],
                        'entry'=>$n,'code'=>$ex->getMessage()]);throw $ex;
                }
            }
        }else{
            $out=[];foreach($m['entries'] as $n=>$e)if($C::chosen($state['selected'],$e,$i,$n,$state['stage']))$out[]=$e;
            if($out){foreach($out as $e)$state['transfer_proofs'][$e['decision']['proof']]=true;$m['entries']=$out;$sha=hash('sha256',json_encode($m,JSON_THROW_ON_ERROR));$save($sha,$m);
                $state['manifest_hashes'][]=$sha;$state['counts'][$state['stage']]+=count($out);}
        }
        $state['cursor']++;
    }
    MigrationLiveAnalysis::atomic($path,$state);
    if($state['phase']!=='FINISHED'){$report('IN_PROGRESS',['phase'=>$state['phase'],'cursor'=>$state['cursor'],'selected'=>count($state['selected'])]);echo "DOCUMENT_COORDINATE_IN_PROGRESS\n";exit;}
    $C::check(array_sum($state['counts'])===count($state['selected']),'COORDINATE_COUNT');
    // Recheck sealed input indexes after the scan; a concurrent compiler is
    // not allowed to publish different inputs under this binding.
    foreach($dirs as $i=>$p)$C::check(hash_equals([$gs['index_sha256'],$ds['index_sha256']][$i],hash_file('sha256',$p.'/index.json')),'COORDINATE_INPUT_CHANGED');
    foreach([[$gDir,$gs],[$dDir,$ds]] as [$compilerDir,$oldStatus]){
        $nowStatus=$read($compilerDir.'/compile-status.json');
        $C::check(($nowStatus['status']??null)==='FINISHED'&&($nowStatus['index_sha256']??null)===$oldStatus['index_sha256'],'COORDINATE_INPUT_CHANGED');
    }
    $freshFinal=$read($finalBase.'/final-report.json');$C::check($freshFinal['status']==='FINISHED'&&$freshFinal['batch_manifest']===$fm['manifest'],'COORDINATE_INPUT_CHANGED');
    foreach($state['manifest_hashes'] as $h)$C::check(hash_equals($h,hash_file('sha256',$plans.'/'.$h)),'COORDINATE_OUTPUT_HASH');
    $fingerprints=$C::fingerprints($state['selected']);
    if($supplement)$C::supplementDisjoint($old,$fingerprints);
    $delta=$C::delta($old,$fingerprints);
    $fingerprintSha=hash('sha256',json_encode($fingerprints,JSON_THROW_ON_ERROR));$save($fingerprintSha,$fingerprints);
    $plan=['format'=>$C::FORMAT,'status'=>'COMPILED_REQUIRES_PROD_PREFLIGHT','go'=>'NO_GO','source'=>'gestio','environment'=>'production',
        'source_server'=>$server,'snapshot'=>$snapshot,'dev_final_manifest'=>$fm['manifest'],'gestio_index'=>$gs['index_sha256'],'sif_dev_index'=>$ds['index_sha256'],
        'baseline'=>$baseline,'fingerprint_index'=>$fingerprintSha,'manifests'=>$state['manifest_hashes'],'counts'=>$state['counts'],
        'overlap_identical'=>$state['stats']['overlap_identical'],'delta'=>$delta]+($supplement?['supplement_of'=>$baseline]:[])+($remainder?['supplement_previous'=>$previousBaseline]:[])+($structured?['supplement_remainder'=>$remainderBaseline]:[])+($historical?['supplement_structured'=>$structuredBaseline]:[])+($residual?($historicalEmptyManifest===null?['supplement_historical'=>$historicalBaseline]:['supplement_historical_empty_manifest'=>$historicalEmptyManifest]):[]);
    $C::validate($plan,$snapshot,$server);$sha=hash('sha256',json_encode($plan,JSON_THROW_ON_ERROR));$save($sha,$plan);
    if(isset($state['transfer_proofs'])){
        MigrationLiveAnalysis::atomic($statusRoot.'/ftp-files.json',['plan'=>$sha,'snapshot'=>$snapshot,
            'manifests'=>$state['manifest_hashes'],'evidencies'=>array_keys($state['transfer_proofs'])]);
    }
    $report('FINISHED',['plan'=>$sha,'snapshot'=>$snapshot,'counts'=>$state['counts'],'selected'=>count($state['selected']),
        'overlap_identical'=>$state['stats']['overlap_identical'],'delta'=>$delta]+($historicalEmptyManifest!==null?['supplement_historical_empty_manifest'=>$historicalEmptyManifest]:[]));
    echo "DOCUMENT_COORDINATE_FINISHED\n";
}catch(Throwable $e){
    $why=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'COORDINATE_ERROR';
    if($active&&$statusRoot)try{MigrationLiveAnalysis::atomic($statusRoot.'/status.json',['status'=>'ERROR','go'=>'NO_GO','binding'=>$binding,'code'=>$why]);}catch(Throwable){}
    error_log('MIGRATION_DOCUMENT_COORDINATE '.$why);echo 'DOCUMENT_COORDINATE_ERROR '.$why."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
