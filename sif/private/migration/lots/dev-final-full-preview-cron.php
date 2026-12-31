<?php
declare(strict_types=1);
// Bounded full DOC_FIELDS preview. No apply entry point, no PROD, no DML.
require_once __DIR__.'/dev-final-preview-cron.php';
final class MigrationDevFullPreview
{
    const FORMAT='DEV_FINAL_FULL_PREVIEW_V1';
    const SIZE=20;
    const BUDGET_SECONDS=12;
    static function check(bool $ok,string $why):void{MigrationDevFinalPreview::check($ok,$why);}
    static function refs(array $final,array $manifest):array{
        [$plan,$first]=MigrationDevFinalPreview::finalMetadata($final,$manifest);
        $refs=array_values(array_filter($final['pages'],fn($p)=>isset($p['document_job'])));
        self::check(count($refs)===$plan['jobs']&&$refs[0]===$first,'FULL_PREVIEW_REFS');
        return [$plan,$refs];
    }
    static function range(string $dir,string $evidence,array $plan,array $refs,int $start,int $limit):array{
        $file=$dir.'/'.$plan['file'];self::check(is_file($file)&&!is_link($file),'PREVIEW_PLAN_PATH');
        $jobs=verifiedRange($file,$plan['sha256'],$start,$limit);
        self::check(count($jobs)===$limit,'FULL_PREVIEW_RANGE');
        foreach($jobs as $i=>$j){
            $ref=$refs[$i-1]??[];$r=$ref['document_job']??[];
            $saved=MigrationPreparation::read($dir.'/'.$r['file'],16777216,$r['sha256']);
            self::check($j===$saved&&($j['kind']??null)==='DOC_FIELDS'&&($j['clock']??null)==='UTC'
                &&is_array($j['documents']??null)&&array_is_list($j['documents'])&&count($j['documents'])===$r['rows'],'PREVIEW_JOB_BINDING');
            verifyProofs($j,$evidence);$proof=MigrationPreparation::read($evidence.'/'.$j['proof'],16777216,$j['proof']);
            unset($ref['document_job']);self::check(($proof['batch']??null)===$ref,'PREVIEW_PROOF_BATCH');
        }
        return $jobs;
    }
    static function initial(string $run,array $plan,string $binding):array{
        return ['format'=>self::FORMAT,'run'=>$run,'plan_sha256'=>$plan['sha256'],'binding'=>$binding,
            'status'=>'RUNNING','stage'=>'START','go'=>'NO_GO','approved_apply'=>false,'database_writes'=>false,
            'source_frozen'=>false,'range_size'=>self::SIZE,'total_plan_jobs'=>$plan['jobs'],'total_plan_rows'=>$plan['rows'],
            'started'=>gmdate('c'),'ranges'=>[],'jobs_checked'=>0,'rows_checked'=>0,'already_classified'=>0,
            'already_committed_jobs'=>0,'processing_seconds'=>0.0,'executor_elapsed_ms'=>0.0,'next_job'=>1,
            'estimate_preview_only'=>true];
    }
    static function receiptName(string $sha,int $start,int $limit):string{return 'check-'.$sha.'-'.$start.'-'.$limit.'.json';}
    static function progress(array $out,array $expected,array $refs,string $receipts):void{
        foreach(['format','run','plan_sha256','binding','range_size','total_plan_jobs','total_plan_rows','go','approved_apply','database_writes','source_frozen','estimate_preview_only'] as $k)
            self::check(array_key_exists($k,$out)&&$out[$k]===$expected[$k],'FULL_PREVIEW_CHECKPOINT');
        self::check(is_array($out['ranges']??null)&&array_is_list($out['ranges']),'FULL_PREVIEW_CHECKPOINT');
        $pos=1;$rows=0;$already=0;$committed=0;$seconds=0.0;$ms=0.0;
        foreach($out['ranges'] as $r){
            $n=min(self::SIZE,$expected['total_plan_jobs']-$pos+1);
            self::check($n>0&&($r['start']??null)===$pos&&($r['jobs']??null)===$n,'FULL_PREVIEW_CHECKPOINT');
            $count=array_sum(array_column(array_column(array_slice($refs,$pos-1,$n),'document_job'),'rows'));
            self::check(($r['rows']??null)===$count&&is_int($r['already_classified']??null)&&$r['already_classified']>=0&&$r['already_classified']<=$count
                &&is_int($r['already_committed_jobs']??null)&&$r['already_committed_jobs']>=0&&$r['already_committed_jobs']<=$n
                &&is_numeric($r['seconds']??null)&&$r['seconds']>=0&&is_numeric($r['executor_ms']??null)&&$r['executor_ms']>=0,'FULL_PREVIEW_CHECKPOINT');
            $file=$receipts.'/'.self::receiptName($expected['plan_sha256'],$pos,$n);
            self::check(MigrationDevFinalPreview::hex($r['receipt_sha256']??null)&&is_file($file)&&!is_link($file)
                &&hash_equals($r['receipt_sha256'],hash_file('sha256',$file)),'FULL_PREVIEW_RECEIPT_CHANGED');
            $pos+=$n;$rows+=$count;$already+=$r['already_classified'];$committed+=$r['already_committed_jobs'];$seconds+=$r['seconds'];$ms+=$r['executor_ms'];
        }
        self::check(($out['next_job']??null)===$pos&&($out['jobs_checked']??null)===$pos-1&&($out['rows_checked']??null)===$rows
            &&($out['already_classified']??null)===$already&&($out['already_committed_jobs']??null)===$committed
            &&abs(($out['processing_seconds']??-1)-$seconds)<0.0011&&abs(($out['executor_elapsed_ms']??-1)-$ms)<0.0011,'FULL_PREVIEW_CHECKPOINT');
        self::check($pos<=$expected['total_plan_jobs']+1&&($pos!==$expected['total_plan_jobs']+1||$rows===$expected['total_plan_rows']),'FULL_PREVIEW_TOTAL');
    }
    static function record(array &$out,array $jobs,array $counts,array $result,string $receipts,float $seconds):void{
        $start=$out['next_job'];$n=count($jobs);$committed=0;
        self::check($n===min(self::SIZE,$out['total_plan_jobs']-$start+1)&&array_keys($jobs)===range($start,$start+$n-1)
            &&($result['ok']??null)===true&&($result['next']??null)===$start+$n&&count($result['results']??[])===$n
            &&is_numeric($result['elapsed_ms']??null)&&$result['elapsed_ms']>=0,'FULL_PREVIEW_EXECUTOR');
        foreach($result['results'] as $i=>$r){
            $idx=$start+$i;self::check(($r[0]??null)===$idx&&($r[1]??null)===$jobs[$idx]['id']&&($r[3]??null)==='DOC_FIELDS'
                &&in_array($r[2]??null,['CHECKED','ALREADY_COMMITTED'],true),'FULL_PREVIEW_EXECUTOR');
            if($r[2]==='ALREADY_COMMITTED')$committed++;
        }
        $rows=array_sum(array_map(fn($j)=>count($j['documents']),$jobs));
        self::check($counts['rows']===$rows&&$counts['empty_or_consistent_before']+$counts['already_classified']===$rows,'FULL_PREVIEW_COUNTS');
        $file=$receipts.'/'.self::receiptName($out['plan_sha256'],$start,$n);
        self::check(is_file($file)&&!is_link($file),'FULL_PREVIEW_RECEIPT');
        $hash=hash_file('sha256',$file);self::check(is_string($hash)&&hash_equals($hash,hash('sha256',json_encode($result,JSON_THROW_ON_ERROR))),'FULL_PREVIEW_RECEIPT');
        $seconds=round($seconds,3);$ms=round((float)$result['elapsed_ms'],3);
        $out['ranges'][]=['start'=>$start,'jobs'=>$n,'rows'=>$rows,'already_classified'=>$counts['already_classified'],
            'already_committed_jobs'=>$committed,'seconds'=>$seconds,'executor_ms'=>$ms,'receipt_sha256'=>$hash];
        $out['next_job']+=$n;$out['jobs_checked']+=$n;$out['rows_checked']+=$rows;
        $out['already_classified']+=$counts['already_classified'];$out['already_committed_jobs']+=$committed;
        $out['processing_seconds']=round($out['processing_seconds']+$seconds,3);$out['executor_elapsed_ms']=round($out['executor_elapsed_ms']+$ms,3);
        $out['estimated_preview_remaining_seconds']=round($out['processing_seconds']/$out['jobs_checked']*($out['total_plan_jobs']-$out['jobs_checked']),1);
    }
    static function engine(array $cfg,array $map,array $state,string $run,string $root,string $dir,string $evidence,array $plan,array $jobs,array &$counts,callable $stage):array{
        $stage('SOURCE_AND_DEV_READ_ONLY');
        [$db,$pins]=MigrationAnalysisDb::open($cfg);MigrationDevCompletion::utc($db);
        self::check(MigrationDevCompletion::init($map,$pins,$state['structures'],$run)['binding']===$state['binding'],'PREVIEW_PIN_CHANGED');
        MigrationDevCompletion::schema($db,'inscripcions',$map['inscripcions']);
        $counts=['rows'=>0,'empty_or_consistent_before'=>0,'already_classified'=>0];$args=null;
        foreach($jobs as $i=>$job){
            $stage('SOURCE_AND_DEV_READ_ONLY',$i);
            [$current,$a]=MigrationDevFinalPreview::rows($db,$map,$job);$args??=$a;
            foreach($counts as $k=>$v)$counts[$k]+=$current[$k];
        }
        $stage('WEB_EXPLAIN');
        $runtime=(static function($root){return require $root.'/config/sif.php';})($root);
        self::check(($runtime['env']??null)==='development'&&getenv('SIF_ENV')==='development','DEV_ONLY');
        $probe=DevMigrationWebScope::open($runtime,$runtime['legacy_db']);
        try{MigrationDevFinalPreview::explain($probe,$map,$args,$pins['web_dev']);}finally{unset($probe,$args);}
        $stage('EXECUTOR_PINS');$servers=[];
        foreach(['web_dev','gestio_dev','sif_dev'] as $name){
            $r=MigrationDevCompletion::read($db[$name],'SELECT @@server_uuid AS server_uuid');
            self::check(count($r)===1&&is_string($r[0]['server_uuid']??null)&&$r[0]['server_uuid']!=='','PREVIEW_SERVER_UUID');$servers[$name]=$r[0]['server_uuid'];
        }
        $engine=MigrationDevFinalPreview::executorPreviewConfig($root,$dir,$evidence,$plan,$servers,$runtime['legacy_db'],MigrationAnalysisDb::bundle('SIF_LEGACY_HISTORY_DB_'));
        $engine['start']=array_key_first($jobs);$engine['limit']=count($jobs);
        unset($db,$runtime,$pins);return $engine;
    }
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
ini_set('display_errors','0');umask(0077);
$C=MigrationDevFullPreview::class;$P=MigrationDevFinalPreview::class;
$base=dirname(__DIR__,2).'/migration-data/dev-completion';$path=$base.'/full-preview-report.json';$receipts=dirname(__DIR__).'/incremental-dev/panell';
$out=['format'=>$C::FORMAT,'status'=>'RUNNING','stage'=>'START','go'=>'NO_GO','approved_apply'=>false,'database_writes'=>false];
$lock=null;$active=false;$done=false;$start=hrtime(true);
$save=static function(string $stage,string $status='RUNNING')use(&$out,$P,$path):void{
    $out['stage']=$stage;$out['status']=$status;$out['updated']=gmdate('c');$P::save($path,$out);
};
register_shutdown_function(static function()use(&$active,&$done,&$out,$save):void{
    if(!$active||$done)return;$last=error_get_last();$out['error']=['code'=>'FULL_PREVIEW_EARLY_EXIT_OR_TIMEOUT'];
    if(is_array($last)&&in_array($last['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR],true))$out['error']+=['file'=>basename($last['file']),'line'=>(int)$last['line']];
    try{$save($out['stage'],'ERROR');}catch(Throwable){}
});
try{
    $perms=is_dir($base)?fileperms($base):false;
    $C::check(is_int($perms)&&realpath($base)===$base&&($perms&0077)===0&&!is_link($base.'/lock'),'PREVIEW_PRIVATE_PATH');
    $lock=fopen($base.'/lock','c');$C::check(is_resource($lock),'PREVIEW_LOCK');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "DEV_FULL_PREVIEW_BUSY\n";exit;}
    // Preserve completed ranges across cron timeouts and failures.
    if(is_file($path)){
        $C::check(!is_link($path)&&filesize($path)<=1048576,'FULL_PREVIEW_CHECKPOINT');
        $old=json_decode(file_get_contents($path),true,64,JSON_THROW_ON_ERROR);
        $C::check(is_array($old)&&($old['format']??null)===$C::FORMAT,'FULL_PREVIEW_CHECKPOINT');$out=$old;
    }
    $active=true;$save('LOAD_RUNTIME');
    require_once __DIR__.'/dev-completion-review-cron.php';
    require_once $receipts.'/runner.php';
    $C::check(function_exists('migrationDocumentFields')&&function_exists('migrationDocumentFieldValues')&&function_exists('devBatch')&&method_exists($P,'explain'),'UPDATE_EXECUTOR_BEFORE_PREVIEW');
    $save('SEALED_PLAN');
    $final=MigrationPreparation::read($base.'/final-report.json');
    $C::check(MigrationLiveAnalysis::validRun($final['run']??null),'PREVIEW_RUN');
    $run=$final['run'];$runDir=$base.'/'.$run;MigrationPreparation::privateDir($runDir);
    $dir=$runDir.'/final-batches-v1';MigrationPreparation::privateDir($dir);
    $evidence=dirname($base).'/evidencies';MigrationPreparation::privateDir($evidence);
    [$plan,$refs]=$C::refs($final,MigrationPreparation::read($dir.'/manifest.json'));
    $first=MigrationPreparation::read($base.'/first-preview-report.json');
    $C::check(($first['format']??null)===$P::FORMAT&&($first['status']??null)==='PREVIEW_OK'&&($first['probe_revision']??null)==='NATIVE_EXPLAIN_1792_FIX'
        &&($first['run']??null)===$run&&($first['plan_sha256']??null)===$plan['sha256']&&($first['total_plan_jobs']??null)===$plan['jobs']&&($first['total_plan_rows']??null)===$plan['rows']
        &&($first['web_exact_explain']??null)==='OK'&&($first['database_writes']??null)===false,'FIRST_PREVIEW_REQUIRED');
    $expected=$C::initial($run,$plan,$final['binding']);
    if(!isset($out['ranges']))$out=$expected;
    $C::progress($out,$expected,$refs,$receipts);unset($out['error'],$out['current_job']);
    if($out['jobs_checked']===$plan['jobs']){$save('COMPLETE','PREVIEW_OK');$done=true;echo "DEV_FULL_PREVIEW_OK\n";exit;}
    $map=MigrationLiveAnalysis::map();$state=MigrationPreparation::read($runDir.'/state.json');$report=MigrationPreparation::read($base.'/report.json',4194304);
    MigrationDevReviewSummary::verify($report,$state,MigrationPreparation::read($runDir.'/manifest.json'));
    $C::check($report['manifest']===$final['source_manifest']&&MigrationDevCompletion::hash([$report['manifest'],hash_file('sha256',$base.'/review-summary.json'),$final['format']])===$final['binding'],'PREVIEW_SOURCE_BINDING');
    $cfgFile=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfgFile);$cfg=require $cfgFile;MigrationLiveAnalysis::validate($cfg);
    $C::check(($cfg['dev_completion_run']??$cfg['run'])===$run&&MigrationLiveAnalysis::sourceMode($cfg)!=='import','PREVIEW_RUN');
    $root=dirname(__DIR__,3);
    // A complete range is the only checkpoint; if interrupted no completed range is lost.
    // Process as many ranges as fit the soft budget; never start another after it expires.
    do{
        $clock=hrtime(true);$from=$out['next_job'];$limit=min($C::SIZE,$plan['jobs']-$from+1);
        $out['current_job']=$from;$save('SEALED_RANGE');$jobs=$C::range($dir,$evidence,$plan,$refs,$from,$limit);
        $stage=static function(string $s,?int $i=null)use(&$out,$save):void{
            if($i!==null)$out['current_job']=$i;
            // Persist each stage, not personal row data.
            if($out['stage']!==$s||$i!==null)$save($s);
        };
        $counts=[];$engine=$C::engine($cfg,$map,$state,$run,$root,$dir,$evidence,$plan,$jobs,$counts,$stage);
        $out['current_job']=$from;$save('EXECUTOR_PREVIEW');
        $result=devBatch($engine,false); // no apply, no permit, rollback only
        unset($engine);
        $C::record($out,$jobs,$counts,$result,$receipts,(hrtime(true)-$clock)/1e9);unset($jobs,$result,$out['current_job']);
        $save('RANGE_COMPLETE','IN_PROGRESS');
    }while($out['jobs_checked']<$plan['jobs']&&(hrtime(true)-$start)/1e9<$C::BUDGET_SECONDS);
    if($out['jobs_checked']===$plan['jobs']){
        $C::progress($out,$expected,$refs,$receipts);$save('COMPLETE','PREVIEW_OK');echo "DEV_FULL_PREVIEW_OK\n";
    }else{echo "DEV_FULL_PREVIEW_IN_PROGRESS\n";}
    $done=true;
}catch(Throwable $e){
    $details=class_exists('MigrationDevCompletion',false)?MigrationDevCompletion::errorDetails($e):
        ['code'=>$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'FULL_PREVIEW_RUNTIME_ERROR','file'=>basename($e->getFile()),'line'=>$e->getLine()];
    if($active){$out['error']=$details;try{$save($out['stage'],'ERROR');}catch(Throwable){}}
    $done=true;error_log('MIGRATION_DEV_FULL_PREVIEW '.$details['code']);echo 'DEV_FULL_PREVIEW_ERROR '.$details['code']."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
