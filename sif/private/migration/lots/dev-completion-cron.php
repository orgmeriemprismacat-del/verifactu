<?php
declare(strict_types=1);
// PAY-DEV only. Same private source credential and existing DEV connections.
// No arguments, no apply calls, no database writes or production credentials.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
// Internal CLI/private include marker, identical to the existing analysis
// and preparation readers. It does NOT grant database writes or enable
// any fiscal/business feature. connection-check.php otherwise exits(1).
define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
$base=dirname(__DIR__,2).'/migration-data/dev-completion';
$lock=null;$active=false;$done=false;$stage='BOOTSTRAP';$run=null;$checkpoint=null;$started=microtime(true);
$reserve=str_repeat(' ',65536);
$heartbeat=static function(string $state,string $next,array $details=[])use($base,&$stage,&$run,&$checkpoint,$started):void{
    $stage=$next;
    $progress=class_exists('MigrationDevCompletion',false)?MigrationDevCompletion::progress($checkpoint):[];
    MigrationLiveAnalysis::atomic($base.'/status.json',[
        'format'=>'DEV_COMPLETION_STATUS_V2','status'=>$state,'stage'=>$stage,'run'=>$run,'updated'=>gmdate('c'),
        'elapsed_seconds'=>round(microtime(true)-$started,2),'progress'=>$progress,'go'=>'NO_GO'
    ]+$details);
};
$publish=static function(string $state,array $details=[])use($base,&$run,&$checkpoint):void{
    $path=$base.'/report.json';
    if($checkpoint!==null)$r=MigrationDevCompletion::report($checkpoint);
    else{
        // Keep a previous aggregate for this run if the new connection has not
        // yet been opened. It is explicitly marked as a preserved checkpoint.
        $r=null;
        if(is_file($path)&&!is_link($path))try{
            $prior=MigrationPreparation::read($path,4194304);
            if($run!==null&&($prior['run']??null)===$run&&($prior['format']??null)==='DEV_COMPLETION_V1')
                $r=$prior+['checkpoint_preserved'=>true];
        }catch(Throwable){}
        $r??=['format'=>'DEV_COMPLETION_V1','run'=>$run,'tables'=>[],'projections'=>[],'projection_tables'=>[],
            'fiscal'=>[],'pages'=>0,'manifest'=>null,'source_frozen'=>false,'approved_jobs'=>0,'prod_export_authorized'=>false,'go'=>'NO_GO'];
    }
    $r['status']=$state;$r['updated']=gmdate('c');
    if($state!=='FINISHED'){$r['manifest']=null;$r['approved_jobs']=0;unset($r['compiled_plan_sha256'],$r['compiled_plan_status']);}
    MigrationLiveAnalysis::atomic($path,array_replace($r,$details));
};
register_shutdown_function(static function()use(&$reserve,&$active,&$done,&$stage,$heartbeat,$publish):void{
    if(!$active||$done)return;
    $reserve=null;$last=error_get_last();
    if(is_array($last)&&in_array($last['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR],true))
        $details=['code'=>'PHP_FATAL_OR_TIMEOUT','file'=>basename((string)$last['file']),'line'=>(int)$last['line']];
    else
        // Explicit exit/die from an included dependency bypasses catch/finally.
        // Leave an error rather than an indefinitely RUNNING heartbeat.
        $details=['code'=>'UNEXPECTED_EARLY_EXIT'];
    try{$heartbeat('ERROR',$stage,$details);}catch(Throwable){}
    try{$publish('ERROR',$details);}catch(Throwable){}
    error_log('MIGRATION_DEV_COMPLETION '.$details['code'].' '.$stage);
});
try{
    // Private storage and heartbeat precede the expensive dependency/config/DB
    // stages. A killed hosting process leaves a readable last checkpoint.
    require_once __DIR__.'/preparation.php';
    $parent=dirname($base);MigrationPreparation::privateDir($parent);MigrationPreparation::privateDir($base);
    MigrationPreparation::check(!is_link($base.'/lock'),'PATH');
    $lock=fopen($base.'/lock','c');MigrationPreparation::check(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "DEV_COMPLETION_BUSY\n";exit;}
    $active=true;$heartbeat('RUNNING','LOAD_LIBRARY');
    if(!is_file($base.'/report.json'))$publish('IN_PROGRESS');
    require_once __DIR__.'/dev-completion.php';
    $heartbeat('RUNNING','CONFIGURATION');
    $config=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($config);
    $c=require $config;MigrationLiveAnalysis::validate($c);
    $run=$c['dev_completion_run']??$c['run'];MigrationDevCompletion::check(MigrationLiveAnalysis::validRun($run),'CONFIG');
    MigrationDevCompletion::check(MigrationLiveAnalysis::sourceMode($c)!=='import','SOURCE_CONFIG');
    $dir=$base.'/'.$run;MigrationPreparation::privateDir($dir);
    $publish('IN_PROGRESS');
    $heartbeat('RUNNING','CONNECT_READ_ONLY');
    [$db,$pins]=MigrationAnalysisDb::open($c);
    $heartbeat('RUNNING','SESSION_UTC');MigrationDevCompletion::utc($db);
    $heartbeat('RUNNING','LOAD_STATE');
    $map=MigrationLiveAnalysis::map();$structures=MigrationPreparation::structures($db['web_dev']);
    $initial=MigrationDevCompletion::init($map,$pins,$structures,$run);
    $file=$dir.'/state.json';
    $s=is_file($file)?MigrationPreparation::read($file,16777216):$initial;
    MigrationDevCompletion::check(($s['format']??null)===MigrationDevCompletion::FORMAT&&$s['binding']===$initial['binding']&&$s['run']===$run,'PIN_CHANGED');
    // Persist even an empty initialized scan; no initial long COUNT(*) sweep.
    MigrationLiveAnalysis::atomic($file,$s);$checkpoint=$s;
    $publish('IN_PROGRESS');
    // The total budget includes connection/bootstrap, not only the scan.
    // Always allow one small unit to avoid starvation on a slow connection.
    do{
        if($s['phase']==='finished')break;
        if($s['phase']==='seal'){
            $heartbeat('RUNNING','SEAL');
            $i=$s['seal_index']??0;$end=min($i+50,count($s['pages']));
            for(;$i<$end;$i++){
                $p=$s['pages'][$i];$path=$dir.'/'.$p['file'];
                MigrationDevCompletion::check(is_file($path)&&!is_link($path)&&hash_equals($p['sha256'],hash_file('sha256',$path)),'DEV_MANIFEST_HASH');
            }
            $s['seal_index']=$i;
            if($i===count($s['pages'])){
                $s['phase']='finished';$r=MigrationDevCompletion::report($s);
                MigrationLiveAnalysis::atomic($dir.'/manifest.json',['format'=>MigrationDevCompletion::FORMAT,'run'=>$run,'manifest'=>$r['manifest'],'pages'=>$s['pages'],'approved'=>false,'source_frozen'=>false]);
            }
        }else{
            $heartbeat('RUNNING','SCAN');
            MigrationDevCompletion::advance($s,$db,$map,$dir,static function(string $stage)use($heartbeat):void{$heartbeat('RUNNING',$stage);});
        }
        MigrationLiveAnalysis::atomic($file,$s);$checkpoint=$s;
        $publish($s['phase']==='finished'?'FINISHED':'IN_PROGRESS');
    }while($s['phase']!=='finished'&&microtime(true)-$started<$c['budget_seconds']);
    $r=MigrationDevCompletion::report($s);
    if($s['phase']==='finished'){
        $heartbeat('RUNNING','COMPLETE');
        // Optional later explicit review. Never write the live panel's plan or
        // change its configuration, permit, flags, or receipts automatically.
        $reviewPath=$dir.'/review.json';
        if(is_file($reviewPath)){
            $heartbeat('RUNNING','COMPILE');MigrationLiveAnalysis::sourceConfigPrivate($reviewPath);
            $review=MigrationPreparation::read($reviewPath,4194304);
            MigrationDevCompletion::check(($review['manifest']??null)===$r['manifest'],'DEV_REVIEW_MANIFEST');
            // Revalidate all sealed pages again at explicit compilation.
            foreach($s['pages'] as $p){
                $path=$dir.'/'.$p['file'];MigrationDevCompletion::check(is_file($path)&&!is_link($path)&&hash_equals($p['sha256'],hash_file('sha256',$path)),'DEV_MANIFEST_HASH');
            }
            $evidence=$parent.'/evidencies';MigrationPreparation::privateDir($evidence);
            $jobs=MigrationDevCompletion::compile($db,$map,$review,$evidence);
            $bytes='';foreach($jobs as $j)$bytes.=json_encode($j,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)."\n";
            $hash=hash('sha256',$bytes);$compiled=$dir.'/compiled';MigrationPreparation::privateDir($compiled);
            $path=$compiled.'/'.$hash.'.jsonl';$tmp=$path.'.tmp.'.bin2hex(random_bytes(6));
            MigrationDevCompletion::check(!is_link($path),'PATH');
            try{MigrationDevCompletion::check(file_put_contents($tmp,$bytes,LOCK_EX)===strlen($bytes)&&chmod($tmp,0600)&&rename($tmp,$path),'STATE_WRITE');}
            finally{if(is_file($tmp))unlink($tmp);}
            $r['approved_jobs']=count($jobs);$r['compiled_plan_sha256']=$hash;
            $r['compiled_plan_status']='REQUIRES_EXISTING_DEV_PREVIEW_AUTHORIZATION';
        }
    }
    MigrationLiveAnalysis::atomic($base.'/report.json',$r);
    $heartbeat($r['status'],$s['phase']==='finished'?'COMPLETE':$stage);
    $done=true;echo 'DEV_COMPLETION_'.$r['status']."\n";
}catch(Throwable $e){
    $details=class_exists('MigrationDevCompletion',false)?MigrationDevCompletion::errorDetails($e):
        ['code'=>$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'DEV_COMPLETION_ERROR',
        'file'=>basename($e->getFile()),'line'=>$e->getLine()];
    if($active){try{$heartbeat('ERROR',$stage,$details);}catch(Throwable){}try{$publish('ERROR',$details);}catch(Throwable){}}
    $done=true;error_log('MIGRATION_DEV_COMPLETION '.$details['code'].' '.$stage);echo 'DEV_COMPLETION_ERROR '.$details['code']."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
