<?php
declare(strict_types=1);
// Sixth supplement: only residual rectifiers from the sealed fourth reader.
// No writes to any database, no live approvals, and no edits to prior runs.
// Standalone deployment probe, before loading shared migration PHP. It only
// observes file metadata and syntax; it never includes config or opens a DB.
final class SifDevFifthDeploymentProbe
{
    static function dir(string $path):array {
        if(is_link($path))return ['status'=>'SYMLINK'];
        if(!is_dir($path))return ['status'=>'MISSING'];
        $mode=fileperms($path);
        return ['status'=>realpath($path)===$path&&($mode&0077)===0?'PRIVATE_OK':'NOT_PRIVATE',
            'mode'=>sprintf('%04o',$mode&0777),'writable'=>is_writable($path)];
    }
    static function file(string $path,?string $expected=null):array {
        if(is_link($path))return ['status'=>'SYMLINK'];
        if(!is_file($path))return ['status'=>'MISSING'];
        if(!is_readable($path))return ['status'=>'UNREADABLE'];
        $out=['status'=>'PRESENT','bytes'=>filesize($path),'modified_utc'=>gmdate('c',filemtime($path))];
        if($expected!==null&&$out['bytes']<=1048576){
            $bytes=file_get_contents($path);
            if(!is_string($bytes))return ['status'=>'UNREADABLE'];
            $out['matches_main_bytes']=hash('sha1','blob '.strlen($bytes)."\0".$bytes)===$expected;
            try{token_get_all($bytes,TOKEN_PARSE);$out['syntax']='OK';}
            catch(ParseError){$out['syntax']='ERROR';}
        }
        return $out;
    }
    static function run(string $lots):void {
        $base=dirname($lots,2).'/migration-data';
        $out=$base.'/sif-dev-residual-rectifications';
        if((self::dir($base)['status']??null)!=='PRIVATE_OK')return;
        if(!is_dir($out)&&!is_link($out))@mkdir($out,0700);
        if((self::dir($out)['status']??null)!=='PRIVATE_OK'||!is_writable($out))return;
        // Exact Git blob IDs at the time of this diagnostic, not execution gates.
        $expected=[
            'sif-dev-historical-links-transfer-cron.php'=>'a7246c7b46f4065e42d2b158215f07807a383f04',
            'sif-dev-relations-transfer-cron.php'=>'4c260df3f770bc6c3837660698b1ce0a7d616618',
            'sif-dev-transfer.php'=>'e3e6ab2954d2bbbec837c4f340f92ce209d5fc78',
            'document-plan.php'=>'9da5ee2ef9ff8e7bd619a6327452f16632253859',
            'pending-issue.php'=>'09459ea49d4b7ce5ce47d160bc8924f873eecd20',
        ];
        $files=[];foreach($expected as $name=>$sha)$files[$name]=self::file($lots.'/'.$name,$sha);
        foreach(['sif-dev-pending-review-cron.php','initial-source.php','initial-evidence.php','preparation.php','analysis-db.php','analysis-core.php','analysis.local.php'] as $name)
            $files[$name]=self::file($lots.'/'.$name);
        $files['produccio/jobs.php']=self::file(dirname($lots).'/produccio/jobs.php');
        $files['incremental-dev/panell/base.php']=self::file(dirname($lots).'/incremental-dev/panell/base.php');
        $fifth=$base.'/sif-dev-historical-links-transfer';$run=$base.'/sif-dev-transfer/sif-registres-20261231-01-vincles-v1';
        // Do not open the config, pages, manifests or reports (potential private data).
        $r=['format'=>'SIF_DEV_FIFTH_DEPLOYMENT_PROBE_V1','go'=>'NO_GO','at_utc'=>gmdate('c'),'php_sapi'=>PHP_SAPI,'php_version'=>PHP_VERSION,
            'files'=>$files,'transfer_root'=>self::dir($base.'/sif-dev-transfer'),
            'fifth_report_root'=>self::dir($fifth),'fifth_run'=>self::dir($run),
            'boot_report'=>self::file($fifth.'/boot-report.json'),'boot_lock'=>self::file($fifth.'/boot.lock'),
            'reader_report'=>self::file($fifth.'/report.json'),'reader_lock'=>self::file($fifth.'/lock'),
            'manifest'=>self::file($run.'/manifest.json'),'checkpoint'=>self::file($run.'/supplement-state.json'),
            'production_writes'=>0,'approvals'=>0];
        $path=$out.'/fifth-reader-preflight.json';if(is_link($path))return;
        $tmp=$out.'/.probe-'.bin2hex(random_bytes(12));$json=json_encode($r,JSON_THROW_ON_ERROR);
        try{
            if(file_put_contents($tmp,$json,LOCK_EX)===strlen($json)&&chmod($tmp,0600))rename($tmp,$path);
        }finally{if(is_file($tmp))@unlink($tmp);}
    }
}
if(PHP_SAPI==='cli'&&realpath($_SERVER['SCRIPT_FILENAME']??'')===realpath(__FILE__)&&$argc===1){
    umask(0077);
    try{SifDevFifthDeploymentProbe::run(__DIR__);}catch(Throwable){error_log('SIF_DEV_FIFTH_DEPLOYMENT_PROBE_FAILED');}
}

require_once __DIR__.'/sif-dev-relations-transfer-cron.php';

final class SifDevResidualRectifications
{
    const FORMAT='SIF_DEV_RESIDUAL_RECTIFICATIONS_V1';
    const EXPECTED_TARGETS=10;
    const TARGET='REMAINDER_RECTIFICATION_PARENT_NOT_IN_PRIOR_PLAN';
    const BRIDGE='SUPPLEMENT_SOURCE_DRIFT_OR_MISSING_INVOICE';
    const FIELDS=['supplement_of','supplement_previous','supplement_remainder','supplement_structured','supplement_historical'];
    const RUN_FIELDS=['supplement_source_run','supplement_previous_run','supplement_remainder_run','supplement_structured_run','supplement_historical_run'];

    static function parents(array $ids):array {
        $ids=array_map([SifDevTransfer::class,'id'],$ids);
        SifDevTransfer::check(count($ids)>0&&count($ids)===count(array_unique($ids)),'RESIDUAL_PARENT_IDS');
        sort($ids,SORT_NUMERIC);return $ids;
    }
    static function targets(array $pages,string $dir):array {
        $targets=[];$bridges=[];
        foreach($pages as $p){
            SifDevTransfer::check(preg_match('/^page-[0-9]{7}\.json$/D',$p['file'])===1,'TRANSFER_PAGE');
            $page=MigrationPreparation::read($dir.'/'.$p['file'],33554432,$p['sha256']);
            SifDevTransfer::check($page['format']===SifDevTransfer::FORMAT&&count($page['entries'])===$p['n'],'TRANSFER_PAGE');
            foreach($page['entries'] as $e){
                if($e['status']===self::TARGET){
                    $id=SifDevTransfer::id($e['review']['source_id']);
                    SifDevTransfer::check($e['key']==='REVIEW_INVOICE:'.$id&&!isset($targets[$id]),'RESIDUAL_TARGET');
                    $targets[$id]=['id'=>$id,'parents'=>self::parents($e['review']['parent_source_ids']),'bridge'=>false];
                }elseif($e['status']===self::BRIDGE){
                    SifDevTransfer::check(preg_match('/^REVIEW_BRIDGE:([1-9][0-9]{0,17})$/D',$e['key'],$m)===1,'RESIDUAL_BRIDGE_TARGET');
                    $id=SifDevTransfer::id($m[1]);SifDevTransfer::check(!isset($bridges[$id]),'RESIDUAL_BRIDGE_TARGET');$bridges[$id]=true;
                }
            }
        }
        foreach($bridges as $id=>$_)if(isset($targets[$id]))$targets[$id]['bridge']=true;
        ksort($targets,SORT_NUMERIC);return ['targets'=>array_values($targets),'bridge_count'=>count($bridges)];
    }
    // Plan 1 also includes original GESTIO entries not present in the DEV
    // transfer manifest. Use its coordinated fingerprint index and actual
    // sealed manifest entry, not a row count, number or current DEV UUID.
    static function originalPlanIndex(array $targets,array $prior,array $plan,array $fingerprints,callable $readManifest):array {
        $needed=[];
        foreach($targets as $t){
            foreach([$t['id'],...$t['parents']] as $id)$needed['INVOICE:'.$id]=true;
            $needed['BRIDGE:'.$t['id']]=true;
        }
        $needed=array_intersect_key(array_diff_key($needed,$prior),$fingerprints);
        $out=[];
        if(!$needed)return $out;
        foreach($plan['manifests'] as $sha){
            $m=$readManifest($sha);
            foreach($m['entries'] as $e){
                $k=MigrationDocumentPlan::key($e);
                if(!isset($needed[$k]))continue;
                SifDevTransfer::check(!isset($out[$k])&&($e['decision']['approved']??null)===true
                    &&MigrationInitialSource::hex($e['source_digest']??null)
                    &&MigrationDocumentPlan::digest($e)===$fingerprints[$k],'RESIDUAL_COORDINATED_PARENT_PROOF');
                $out[$k]=$e['source_digest'];
            }
            if(count($out)===count($needed))break;
        }
        SifDevTransfer::check(count($out)===count($needed),'RESIDUAL_COORDINATED_PARENT_MISSING');
        return $out;
    }
    static function review(array $t,string $status,array $extra=[]):array {
        return ['key'=>'REVIEW_INVOICE:'.$t['id'],'status'=>$status,'review'=>['source_id'=>$t['id'],'parent_source_ids'=>$t['parents']]+$extra];
    }
    static function qualify(array $t,array $entries,array $prior):array {
        $id=$t['id'];$invoice=null;$bridge=null;$reason='RESIDUAL_CURRENT_INVOICE_NOT_ELIGIBLE';
        if(isset($prior['INVOICE:'.$id]))return [self::review($t,'RESIDUAL_ALREADY_SELECTED')];
        foreach($entries as $e){
            if($e['status']!=='CANDIDATE_REVIEW'){
                if(str_starts_with($e['key'],'DEV_INVOICE:'))$reason=$e['status'];
                continue;
            }
            $kind=$e['entry']['kind'];
            SifDevTransfer::check($e['entry']['invoice']===$id&&$e['key']===$kind.':'.$id
                &&in_array($kind,['INVOICE','BRIDGE'],true),'RESIDUAL_UNEXPECTED_CANDIDATE');
            if($kind==='INVOICE'){SifDevTransfer::check($invoice===null,'RESIDUAL_DUPLICATE');$invoice=$e;}
            else{SifDevTransfer::check($bridge===null,'RESIDUAL_DUPLICATE');$bridge=$e;}
        }
        if($invoice===null)return [self::review($t,'RESIDUAL_CURRENT_INVOICE_NOT_ELIGIBLE',['validation'=>$reason])];
        $rels=$invoice['entry']['decision']['rectifies']??[];
        if(!$rels||self::parents(array_column($rels,'invoice'))!==$t['parents'])
            return [self::review($t,'RESIDUAL_PARENT_SET_CHANGED')];
        $missing=[];
        foreach($rels as $r){
            $parent=SifDevTransfer::id($r['invoice']);$digest=$r['parent_source_digest']??null;
            SifDevTransfer::check(MigrationInitialSource::hex($digest),'RESIDUAL_PARENT_DIGEST');
            $known=$prior['INVOICE:'.$parent]??null;
            if($known!==$digest)$missing[]=['source_id'=>$parent,'reason'=>$known===null?'PARENT_NOT_IN_FIVE_PLANS':'PARENT_SOURCE_DRIFT'];
        }
        if($missing)return [self::review($t,'RESIDUAL_PARENT_NOT_ACCREDITED',['parents_pending'=>$missing])];
        $selected=SifDevRelationsSupplement::select([$invoice],$prior,true);
        SifDevTransfer::check(count($selected)===1&&$selected[0]['status']==='CANDIDATE_REVIEW','RESIDUAL_PRIOR_POLICY');
        if($t['bridge']&&!isset($prior['BRIDGE:'.$id])){
            if($bridge!==null&&$bridge['source_digest']===$invoice['source_digest']){
                $selected=SifDevRelationsSupplement::select([$invoice,$bridge],$prior,true);
            }else $selected[]=['key'=>'REVIEW_BRIDGE:'.$id,'status'=>'RESIDUAL_BRIDGE_NOT_ELIGIBLE'];
        }
        return $selected;
    }
}
// Explicit new recovery run. No change to prior-only selection for the
// existing residual reader; F1 and rectifier are paired in this new cohort.
final class SifDevResidualOriginalRecovery
{
    const FORMAT='SIF_DEV_RESIDUAL_ORIGINAL_RECOVERY_V1';
    // The operator provided the sealed v2 pages with these exact pairs.
    const PAIRS=[51664=>51408,52829=>52669,53145=>52983,53146=>52993,53239=>52670,
        55479=>55099,60999=>59783,62230=>62067,62632=>62455,64397=>63610];

    // Never let an old ordinary reader consume a newly configured recovery run.
    static function configuredRun(array $c,string $oldRun,bool $recovery):mixed{
        return $recovery?($c['sif_residual_originals_run']??null):($c['sif_residual_rectifications_run']??($oldRun.'-rectificatives-v1'));
    }

    static function validRecoveryRun(mixed $run,string $oldRun,bool $recovery):bool{
        if(!is_string($run))return false;
        $prefix=$oldRun.'-rectificatives-originals-';
        // Reserve the recovery namespace to its explicit CLI entry point.
        if(!$recovery)return !str_starts_with($run,$prefix);
        return preg_match('/^'.preg_quote($prefix,'/').'v(?:[3-9]|[1-9][0-9])$/D',$run)===1;
    }

    // The source is a sealed prior-only reader for the *same* five-run chain.
    // Keep the legacy default for already-bound recovery runs; never rewrite them.
    static function sourceRun(mixed $configured,string $oldRun,array $priorRuns,string $run):string{
        $source=$configured??($oldRun.'-rectificatives-v2');
        SifDevTransfer::check(MigrationLiveAnalysis::validRun($source)
            &&str_starts_with($source,$oldRun.'-rectificatives-')
            &&self::validRecoveryRun($source,$oldRun,false)
            &&!in_array($source,[...$priorRuns,$run],true),'RECOVERY_SOURCE_RUN');
        return $source;
    }

    static function proveSource(array $m,string $run,array $refs,string $server,string $baseline):string{
        $digest=$m['manifest']??null;unset($m['manifest']);
        SifDevTransfer::check(MigrationInitialSource::hex($digest)&&SifDevTransfer::hash($m)===$digest
            &&($m['format']??null)===SifDevTransfer::FORMAT&&($m['run']??null)===$run
            &&($m['source_server']??null)===$server&&($m['record_policy']??null)===MigrationDocumentPlan::RECORD_POLICY
            &&($m['approved']??null)===false&&($m['residual_original_plan']??null)===$baseline
            &&($m['counts']['factura']['RESIDUAL_PARENT_NOT_ACCREDITED']??0)===count(self::PAIRS)
            &&($m['counts']['parent_reasons']['PARENT_NOT_IN_FIVE_PLANS']??0)===count(self::PAIRS)
            &&($m['counts']['factura']['CANDIDATE_REVIEW']??0)===0
            &&count($m['pages']??[])===count(self::PAIRS),'RECOVERY_SOURCE_MANIFEST');
        foreach($refs as $k=>$v)SifDevTransfer::check(($m[$k]??null)===$v,'RECOVERY_SOURCE_CHAIN');
        return $digest;
    }
    static function proveTargets(array $targets,array $manifest,string $dir):void{
        $actual=[];
        foreach($targets as $t){
            SifDevTransfer::check(count($t['parents'])===1&&!isset($actual[$t['id']]),'RECOVERY_TARGET_SCOPE');
            $actual[$t['id']]=$t['parents'][0];
        }
        ksort($actual,SORT_NUMERIC);SifDevTransfer::check($actual===self::PAIRS,'RECOVERY_TARGET_SCOPE');
        $seen=[];
        foreach($manifest['pages'] as $p){
            SifDevTransfer::check(preg_match('/^page-[0-9]{7}\.json$/D',$p['file'])===1
                &&($p['index']??null)==='index-'.substr($p['file'],5),'RECOVERY_SOURCE_PAGE');
            $page=MigrationPreparation::read($dir.'/'.$p['file'],33554432,$p['sha256']);
            $compact=MigrationPreparation::read($dir.'/'.$p['index'],2097152,$p['index_sha256']);
            SifDevTransfer::check($compact===[]&&($page['format']??null)===SifDevTransfer::FORMAT
                &&($page['table']??null)==='factura'&&count($page['entries']??[])===1&&$p['n']===1,'RECOVERY_SOURCE_PAGE');
            $e=$page['entries'][0];$r=$e['review']??[];$id=$r['source_id']??null;
            SifDevTransfer::check(is_int($id)&&isset(self::PAIRS[$id])&&!isset($seen[$id])&&$e['key']==='REVIEW_INVOICE:'.$id
                &&$e['status']==='RESIDUAL_PARENT_NOT_ACCREDITED'&&($r['parent_source_ids']??null)===[self::PAIRS[$id]]
                &&($r['parents_pending']??null)===[['source_id'=>self::PAIRS[$id],'reason'=>'PARENT_NOT_IN_FIVE_PLANS']],'RECOVERY_SOURCE_PAGE');
            $seen[$id]=true;
        }
        SifDevTransfer::check(count($seen)===count(self::PAIRS),'RECOVERY_TARGET_SCOPE');
    }
    static function current(PDO $dev,PDO $gest,PDO $web,int $id,array $cols,string $vault,bool $historical):array{
        $claims=array_values(array_filter(SifDevTransfer::select($dev,'historical_invoice_legacy_coverage','SOURCE_ID',[$id]),
            fn($r)=>$r['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES'&&(string)$r['SOURCE_ID']===(string)$id));
        $rows=count($claims)===1&&SifDevTransfer::uuid($claims[0]['UUID_FACTURA']??null)
            ?SifDevTransfer::select($dev,'factura','UUID_FACTURA',[$claims[0]['UUID_FACTURA']]):[];
        if(count($rows)!==1)return [['key'=>'DEV_INVOICE:0','status'=>'RESIDUAL_MISSING_OR_AMBIGUOUS_COVERAGE']];
        return SifDevTransfer::stepInvoices($dev,$gest,$web,$rows,$cols,$vault,true,true,true,true,$historical);
    }
    static function pair(array $t,array $parentEntries,array $childEntries,array $prior):array{
        $C=SifDevResidualRectifications::class;$parent=self::PAIRS[$t['id']]??null;
        SifDevTransfer::check($parent!==null&&$t['parents']===[$parent],'RECOVERY_TARGET_SCOPE');
        if(isset($prior['INVOICE:'.$parent]))return $C::qualify($t,$childEntries,$prior);
        $original=null;$bridge=null;$reason='RECOVERY_PARENT_NO_CANDIDATE';
        foreach($parentEntries as $e){
            if($e['status']!=='CANDIDATE_REVIEW'){
                if(str_starts_with($e['key'],'DEV_INVOICE:'))$reason=$e['status'];
                continue;
            }
            $kind=$e['entry']['kind'];
            SifDevTransfer::check($e['entry']['invoice']===$parent&&$e['key']===$kind.':'.$parent
                &&in_array($kind,['INVOICE','BRIDGE'],true),'RECOVERY_PARENT_CANDIDATE');
            if($kind==='INVOICE'){SifDevTransfer::check($original===null,'RECOVERY_PARENT_DUPLICATE');$original=$e;}
            else{SifDevTransfer::check($bridge===null,'RECOVERY_PARENT_DUPLICATE');$bridge=$e;}
        }
        if($original===null)return [$C::review($t,'RECOVERY_PARENT_NOT_ELIGIBLE',['original_id'=>$parent,'validation'=>$reason])];
        $decision=$original['entry']['decision'];
        if(($decision['type']??null)!=='F1'||!empty($decision['rectifies']))
            return [$C::review($t,'RECOVERY_PARENT_NOT_F1',['original_id'=>$parent])];
        SifDevTransfer::check(MigrationInitialSource::hex($original['source_digest']??null)
            &&($original['entry']['source_digest']??null)===$original['source_digest']
            &&($original['entry']['record_policy']??null)===MigrationDocumentPlan::RECORD_POLICY,'RECOVERY_PARENT_PROOF');
        $selected=$C::qualify($t,$childEntries,$prior+['INVOICE:'.$parent=>$original['source_digest']]);
        // All-or-nothing per pair: no new original if the child is still blocked.
        if(($selected[0]['status']??null)!=='CANDIDATE_REVIEW')return $selected;
        $parents=SifDevRelationsSupplement::select([$original],$prior,true);
        SifDevTransfer::check(count($parents)===1&&$parents[0]['status']==='CANDIDATE_REVIEW','RECOVERY_PARENT_POLICY');
        if($bridge!==null&&!isset($prior['BRIDGE:'.$parent])&&$bridge['source_digest']===$original['source_digest'])
            $parents=SifDevRelationsSupplement::select([$original,$bridge],$prior,true);
        return array_merge($parents,$selected);
    }
}

$entryScript=realpath($_SERVER['SCRIPT_FILENAME']??'');
$recovery=$entryScript===__DIR__.'/sif-dev-residual-originals-transfer-cron.php';
if($entryScript!==__FILE__&&!$recovery)return;
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
require_once __DIR__.'/sif-dev-transfer.php';
$C=SifDevResidualRectifications::class;
$root=null;$state=null;$run=null;$lock=null;$active=false;$done=false;$stage='BOOT';$priorRuns=[];
$report=static function(string $status,?string $code=null)use(&$root,&$state,&$run,&$stage,&$priorRuns,$C,$recovery):void{
    MigrationLiveAnalysis::atomic($root.'/report.json',['format'=>$recovery?SifDevResidualOriginalRecovery::FORMAT:$C::FORMAT,'status'=>$status,'go'=>'NO_GO','run'=>$run,
        'prior_runs'=>$priorRuns,'stage'=>$stage,'code'=>$code,'targets_processed'=>$state['cursor']??0,'targets_total'=>$state['total']??null,
        'counts'=>$state['counts']??[],'manifest'=>$state['manifest']??null,'production_writes'=>0,'approvals'=>0]);
};
register_shutdown_function(static function()use(&$active,&$done,$report):void{
    if($active&&!$done)try{$report('ERROR','UNEXPECTED_EXIT');}catch(Throwable){}
});
try{
    $parent=dirname(__DIR__,2).'/migration-data';MigrationPreparation::privateDir($parent);
    $root=$parent.($recovery?'/sif-dev-residual-originals-transfer':'/sif-dev-residual-rectifications');MigrationPreparation::privateDir($root);
    SifDevTransfer::check(!is_link($root.'/lock'),'PATH');$lock=fopen($root.'/lock','c');SifDevTransfer::check(is_resource($lock),'LOCK');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "SIF_DEV_RESIDUAL_BUSY\n";exit;}
    $active=true;$report('IN_PROGRESS');$stage='CONFIG';
    if($recovery)SifDevTransfer::check((new ReflectionMethod(SifDevTransfer::class,'stepInvoices'))->getNumberOfParameters()===11
        &&method_exists(MigrationDocumentPlan::class,'historicalMember')&&method_exists(MigrationDocumentPlan::class,'historicalMemberRelations')
        &&str_contains((string)file_get_contents(dirname(__DIR__).'/produccio/jobs.php'),'MigrationDocumentPlan::historicalMemberRelations'),'RECOVERY_DEPENDENCIES_OUTDATED');
    $pay=dirname(__DIR__,3);require_once $pay.'/config/load-runtime-secrets.php';
    SifDevTransfer::check(getenv('SIF_ENV')==='development','TRANSFER_DEV_ONLY');
    $cfg=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;MigrationLiveAnalysis::validate($c);
    $oldRun=$c['sif_relations_source_run']??null;
    SifDevTransfer::check(MigrationLiveAnalysis::validRun($oldRun),'RESIDUAL_ORIGINAL_RUN_REQUIRED');
    $priorRuns=[$oldRun,$c['sif_relations_run']??($oldRun.'-relacions-v1'),$c['sif_remainder_run']??($oldRun.'-resta-v1'),
        $c['sif_structured_run']??($oldRun.'-estructurats-v1'),$c['sif_historical_links_run']??($oldRun.'-vincles-v1')];
    $run=SifDevResidualOriginalRecovery::configuredRun($c,$oldRun,$recovery);
    SifDevTransfer::check(SifDevResidualOriginalRecovery::validRecoveryRun($run,$oldRun,$recovery),
        $recovery?'RECOVERY_NEW_RUN_REQUIRED':'RECOVERY_RUN_REQUIRES_ORIGINALS_CRON');
    foreach([...$priorRuns,$run] as $r)SifDevTransfer::check(MigrationLiveAnalysis::validRun($r),'TRANSFER_RUN');
    SifDevTransfer::check(count(array_unique([...$priorRuns,$run]))===6,'RESIDUAL_RUN_COLLISION');
    SifDevTransfer::check(in_array(MigrationLiveAnalysis::sourceMode($c),['direct','direct-existing-account'],true),'TRANSFER_SOURCE_MODE');
    $stage='SEALED_INPUT';$base=$parent.'/sif-dev-transfer';$manifests=[];$refs=[];$digests=[];
    foreach($priorRuns as $i=>$r){
        $dir=$base.'/'.$r;
        foreach([$base,$dir] as $p)SifDevTransfer::check(is_dir($p)&&realpath($p)===$p&&!is_link($p)&&(fileperms($p)&0077)===0,'PATH');
        MigrationLiveAnalysis::sourceConfigPrivate($dir.'/manifest.json');$m=MigrationPreparation::read($dir.'/manifest.json');
        $digest=$m['manifest']??null;unset($m['manifest']);
        SifDevTransfer::check(($m['format']??null)===SifDevTransfer::FORMAT&&($m['run']??null)===$r&&($m['approved']??null)===false
            &&($m['record_policy']??null)===MigrationDocumentPlan::RECORD_POLICY&&$digest===SifDevTransfer::hash($m)
            &&(!$i||$m['source_server']===$manifests[0]['source_server']),'RESIDUAL_PRIOR_MANIFEST');
        foreach($C::FIELDS as $j=>$field)SifDevTransfer::check($j<$i?($m[$field]??null)===$digests[$j]&&($m[$C::RUN_FIELDS[$j]]??null)===$priorRuns[$j]
            :!isset($m[$field])&&!isset($m[$C::RUN_FIELDS[$j]]),'RESIDUAL_PRIOR_CHAIN');
        $manifests[]=$m;$digests[]=$digest;$refs[$C::FIELDS[$i]]=$digest;$refs[$C::RUN_FIELDS[$i]]=$r;
    }
    $output=$base.'/'.$run;MigrationPreparation::privateDir($output);
    $statePath=$output.'/supplement-state.json';$priorPath=$output.'/prior-index.json';$targetPath=$output.'/targets.json';
    $baseline=$c['document_coordination_baseline']??null;
    SifDevTransfer::check(MigrationInitialSource::hex($baseline),'RESIDUAL_COORDINATED_BASELINE');
    $recoveryRefs=[];$recoveryManifest=null;$recoveryDir=null;
    if($recovery){
        $stage='RECOVERY_SOURCE';
        $recoveryRun=SifDevResidualOriginalRecovery::sourceRun($c['sif_residual_recovery_source_run']??null,$oldRun,$priorRuns,$run);$recoveryDir=$base.'/'.$recoveryRun;
        SifDevTransfer::check(is_dir($recoveryDir)&&realpath($recoveryDir)===$recoveryDir&&!is_link($recoveryDir)&&(fileperms($recoveryDir)&0077)===0,'RECOVERY_SOURCE_PATH');
        MigrationLiveAnalysis::sourceConfigPrivate($recoveryDir.'/manifest.json');
        $recoveryManifest=MigrationPreparation::read($recoveryDir.'/manifest.json');
        $recoveryDigest=SifDevResidualOriginalRecovery::proveSource($recoveryManifest,$recoveryRun,$refs,$manifests[0]['source_server'],$baseline);
        $recoveryRefs=['residual_recovery_source'=>$recoveryDigest,'residual_recovery_source_run'=>$recoveryRun];
    }
    $binding=SifDevTransfer::hash($recovery?[SifDevResidualOriginalRecovery::FORMAT,$run,$refs,$baseline,$recoveryRefs]:[$C::FORMAT,$run,$refs,$baseline]);$state=is_file($statePath)?MigrationPreparation::read($statePath):null;
    if($state===null){
        SifDevTransfer::check(!file_exists($output.'/manifest.json')&&!file_exists($output.'/state.json'),'SUPPLEMENT_OUTPUT_EXISTS');
        $stage='PRIOR_INDEX';$report('IN_PROGRESS');$prior=[];
        foreach($priorRuns as $i=>$r){
            $idx=SifDevRelationsSupplement::priorIndex($base.'/'.$r,$manifests[$i]['pages']);
            SifDevTransfer::check(count($idx)===($manifests[$i]['counts']['factura']['CANDIDATE_REVIEW']??0),'SUPPLEMENT_PRIOR_COUNT');
            MigrationDocumentPlan::supplementDisjoint($prior,$idx);$prior+=$idx;
        }
        $stage='TARGETS';$report('IN_PROGRESS');$found=$C::targets($manifests[3]['pages'],$base.'/'.$priorRuns[3]);$targets=$found['targets'];
        SifDevTransfer::check(count($targets)===($manifests[3]['counts']['factura'][$C::TARGET]??0)
            &&$found['bridge_count']===($manifests[3]['counts']['factura'][$C::BRIDGE]??0)&&count($targets)===$C::EXPECTED_TARGETS,'RESIDUAL_TARGET_COUNT');
        if($recovery)SifDevResidualOriginalRecovery::proveTargets($targets,$recoveryManifest,$recoveryDir);
        $stage='COORDINATED_ORIGINALS';$report('IN_PROGRESS');
        $planDir=$parent.'/document-coordination/plans';
        SifDevTransfer::check(is_dir($planDir)&&realpath($planDir)===$planDir&&!is_link($planDir)&&(fileperms($planDir)&0077)===0,'PATH');
        $read=static function(string $p,int $max=16777216,?string $sha=null):array{
            MigrationLiveAnalysis::sourceConfigPrivate($p);return MigrationPreparation::read($p,$max,$sha);
        };
        $plan=$read($planDir.'/'.$baseline,16777216,$baseline);
        MigrationDocumentPlan::validate($plan,$plan['snapshot'],$manifests[0]['source_server']);
        SifDevTransfer::check(!isset($plan['supplement_of'])&&(!isset($c['document_snapshot'])||$plan['snapshot']===$c['document_snapshot']),'RESIDUAL_COORDINATED_BASELINE');
        $firstDir=$base.'/'.$oldRun;$firstStatus=$read($firstDir.'/compile-status.json');
        SifDevTransfer::check(($firstStatus['status']??null)==='FINISHED'&&($firstStatus['index_sha256']??null)===$plan['sif_dev_index']
            &&MigrationInitialSource::hex($firstStatus['binding']??null),'RESIDUAL_COORDINATED_BASELINE');
        $firstIndex=$read($firstDir.'/compiled/'.$firstStatus['binding'].'/index.json',16777216,$plan['sif_dev_index']);
        SifDevTransfer::check(($firstIndex['manifest']??null)===$digests[0]&&($firstIndex['snapshot']??null)===$plan['snapshot'],'RESIDUAL_COORDINATED_BASELINE');
        $fingerprints=$read($planDir.'/'.$plan['fingerprint_index'],67108864,$plan['fingerprint_index']);
        $additional=$C::originalPlanIndex($targets,$prior,$plan,$fingerprints,static function(string $sha)use($read,$planDir,$plan):array{
            $m=$read($planDir.'/'.$sha,16777216,$sha);
            prodInitialDocumentManifest($m,['snapshot'=>$plan['snapshot'],'pins'=>['gestio'=>['server'=>$plan['source_server']]]]);
            return $m;
        });
        MigrationDocumentPlan::supplementDisjoint($prior,$additional);$prior+=$additional;
        MigrationLiveAnalysis::atomic($priorPath,$prior);MigrationLiveAnalysis::atomic($targetPath,$targets);
        $state=['binding'=>$binding,'cursor'=>0,'total'=>count($targets),'prior_sha'=>hash_file('sha256',$priorPath),
            'targets_sha'=>hash_file('sha256',$targetPath),'pages'=>[],'counts'=>[],'manifest'=>null];
        MigrationLiveAnalysis::atomic($statePath,$state);
    }else{
        if($recovery)SifDevTransfer::check($state['binding']===$binding,'RECOVERY_RUN_ALREADY_BOUND');
        SifDevTransfer::check($state['binding']===$binding&&is_int($state['cursor'])&&$state['cursor']>=0&&$state['cursor']<=$state['total'],'SUPPLEMENT_RESUME');
        $prior=MigrationPreparation::read($priorPath,33554432,$state['prior_sha']);$targets=MigrationPreparation::read($targetPath,2097152,$state['targets_sha']);
        SifDevTransfer::check(count($targets)===$state['total']&&$state['total']===$C::EXPECTED_TARGETS,'RESIDUAL_TARGET_COUNT');
    }
    if($state['cursor']<$state['total']){
        $stage='READ_ONLY_CONNECTIONS';$report('IN_PROGRESS');[$db,$pins]=MigrationAnalysisDb::open($c);
        $dev=$db['sif_dev'];$gest=$db['gestio'];$web=$db['web_dev'];
        foreach([$dev,$gest,$web] as $d){
            SifDevTransfer::check($d->exec("SET SESSION time_zone='+00:00'")!==false&&$d->query('SELECT @@session.time_zone')->fetchColumn()==='+00:00','TRANSFER_CLOCK');
            if(!$d->inTransaction())SifDevTransfer::check($d->exec('START TRANSACTION READ ONLY')!==false&&$d->inTransaction(),'TRANSFER_READ_ONLY');
        }
        $server=$gest->query('SELECT @@server_uuid')->fetchColumn();$cols=MigrationLiveAnalysis::map()['inscripcions']['cols'];
        $pin=SifDevTransfer::hash([$pins['gestio'],$pins['sif_dev'],$pins['web_dev'],$server,$cols,SifDevTransfer::FORMAT,MigrationDocumentPlan::RECORD_POLICY]);
        SifDevTransfer::check($server===$manifests[0]['source_server']&&$pin===$manifests[0]['binding'],'SUPPLEMENT_SOURCE_PIN');
        $stage='SCAN';$start=microtime(true);
        while($state['cursor']<$state['total']){
            $t=$targets[$state['cursor']];$id=$t['id'];
            $claims=array_values(array_filter(SifDevTransfer::select($dev,'historical_invoice_legacy_coverage','SOURCE_ID',[$id]),
                fn($r)=>$r['SOURCE_TYPE']==='HISTORIC_WEB_FACTURES'&&(string)$r['SOURCE_ID']===(string)$id));
            $rows=count($claims)===1&&SifDevTransfer::uuid($claims[0]['UUID_FACTURA']??null)
                ?SifDevTransfer::select($dev,'factura','UUID_FACTURA',[$claims[0]['UUID_FACTURA']]):[];
            $entries=$recovery?[]:(count($rows)===1?$C::qualify($t,SifDevTransfer::stepInvoices($dev,$gest,$web,$rows,$cols,$pay.'/private/documents',true,true,true,true,false),$prior)
                :[$C::review($t,'RESIDUAL_MISSING_OR_AMBIGUOUS_COVERAGE')]);
            if($recovery){
                $originalId=SifDevResidualOriginalRecovery::PAIRS[$id];
                $parentEntries=isset($prior['INVOICE:'.$originalId])?[]:SifDevResidualOriginalRecovery::current($dev,$gest,$web,$originalId,$cols,$pay.'/private/documents',false);
                if(!isset($prior['INVOICE:'.$originalId])&&!array_filter($parentEntries,fn($e)=>$e['status']==='CANDIDATE_REVIEW'&&$e['entry']['kind']==='INVOICE'))
                    $parentEntries=SifDevResidualOriginalRecovery::current($dev,$gest,$web,$originalId,$cols,$pay.'/private/documents',true);
                $childEntries=count($rows)===1?SifDevTransfer::stepInvoices($dev,$gest,$web,$rows,$cols,$pay.'/private/documents',true,true,true,true,false)
                    :[['key'=>'DEV_INVOICE:0','status'=>'RESIDUAL_MISSING_OR_AMBIGUOUS_COVERAGE']];
                $entries=SifDevResidualOriginalRecovery::pair($t,$parentEntries,$childEntries,$prior);
            }
            $compact=[];$state['counts']['target_status'][$C::TARGET]=($state['counts']['target_status'][$C::TARGET]??0)+1;
            foreach($entries as $e){
                $k=$e['status'];$state['counts']['factura'][$k]=($state['counts']['factura'][$k]??0)+1;
                if($k==='CANDIDATE_REVIEW'){
                    $kind=$e['entry']['kind'];$state['counts']['selected_kind'][$kind]=($state['counts']['selected_kind'][$kind]??0)+1;
                    if($recovery&&$kind==='INVOICE'){
                        $type=$e['entry']['decision']['type']==='F1'?'ORIGINAL_F1':'RECTIFICATION';
                        $state['counts']['selected_invoice_type'][$type]=($state['counts']['selected_invoice_type'][$type]??0)+1;
                    }
                    $compact[]=['key'=>$e['key'],'dev_digest'=>$e['dev_digest'],'source_digest'=>$e['source_digest']];
                }
                if($recovery&&isset($e['review'])){
                    $reason=$e['review']['validation']??$k;
                    $state['counts']['recovery_review'][$reason]=($state['counts']['recovery_review'][$reason]??0)+1;
                }
                foreach($e['review']['parents_pending']??[] as $r){
                    $k=$r['reason'];$state['counts']['parent_reasons'][$k]=($state['counts']['parent_reasons'][$k]??0)+1;
                }
            }
            $name=sprintf('page-%07d.json',$state['cursor']);$idx='index-'.substr($name,5);
            MigrationLiveAnalysis::atomic($output.'/'.$name,['format'=>SifDevTransfer::FORMAT,'table'=>'factura','from'=>$id,'after'=>$id,'entries'=>$entries]);
            MigrationLiveAnalysis::atomic($output.'/'.$idx,$compact);
            $state['pages'][]=['file'=>$name,'sha256'=>hash_file('sha256',$output.'/'.$name),'index'=>$idx,'index_sha256'=>hash_file('sha256',$output.'/'.$idx),'n'=>count($entries)];
            $state['cursor']++;MigrationLiveAnalysis::atomic($statePath,$state);
            if(microtime(true)-$start>=min(12,$c['budget_seconds']))break;
        }
    }
    if($state['cursor']===$state['total']){
        $stage='SEAL';
        SifDevTransfer::check(count($state['pages'])===$state['total']&&($state['counts']['target_status'][$C::TARGET]??0)===$state['total'],'RESIDUAL_TARGET_COUNT');
        foreach($state['pages'] as $p)SifDevTransfer::check(hash_equals($p['sha256'],hash_file('sha256',$output.'/'.$p['file']))
            &&hash_equals($p['index_sha256'],hash_file('sha256',$output.'/'.$p['index'])),'SUPPLEMENT_OUTPUT_HASH');
        $m=['format'=>SifDevTransfer::FORMAT,'run'=>$run,'binding'=>$binding,'source_server'=>$manifests[0]['source_server'],
            'record_policy'=>MigrationDocumentPlan::RECORD_POLICY,'pages'=>$state['pages'],'counts'=>$state['counts'],
            'inventory'=>[],'approved'=>false,'source_frozen'=>false,'residual_original_plan'=>$baseline]+$refs+$recoveryRefs;
        $digest=SifDevTransfer::hash($m);
        if(is_file($output.'/manifest.json')){
            SifDevTransfer::check(MigrationPreparation::read($output.'/manifest.json')===($m+['manifest'=>$digest]),'RESIDUAL_SEALED_OUTPUT_CHANGED');
        }else MigrationLiveAnalysis::atomic($output.'/manifest.json',$m+['manifest'=>$digest]);
        $state['manifest']=$digest;MigrationLiveAnalysis::atomic($statePath,$state);$report('FINISHED');$done=true;echo "SIF_DEV_RESIDUAL_FINISHED\n";
    }else{$done=true;$report('IN_PROGRESS');echo "SIF_DEV_RESIDUAL_IN_PROGRESS\n";}
}catch(Throwable $e){
    $code=SifDevTransfer::reason($e);
    if($active&&$root)try{$report('ERROR',$code);}catch(Throwable){}
    $done=true;error_log('SIF_DEV_RESIDUAL '.$code.' '.$stage);echo "SIF_DEV_RESIDUAL_ERROR ".$code."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
