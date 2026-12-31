<?php
declare(strict_types=1);
// PAY-DEV only. Same private source credential and existing DEV connections.
// No arguments, no apply calls, no database writes or production credentials.
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
ini_set('display_errors','0');umask(0077);
$base=dirname(__DIR__,2).'/migration-data/dev-completion';
$lock=null;$active=false;$stage='BOOTSTRAP';$run=null;
try{
    require_once __DIR__.'/dev-completion.php';
    $parent=dirname($base);MigrationPreparation::privateDir($parent);MigrationPreparation::privateDir($base);
    MigrationDevCompletion::check(!is_link($base.'/lock'),'PATH');
    $lock=fopen($base.'/lock','c');MigrationDevCompletion::check(is_resource($lock),'PATH');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "DEV_COMPLETION_BUSY\n";exit;}
    $active=true;$stage='CONFIGURATION';
    $config=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($config);
    $c=require $config;MigrationLiveAnalysis::validate($c);
    $run=$c['dev_completion_run']??$c['run'];MigrationDevCompletion::check(MigrationLiveAnalysis::validRun($run),'CONFIG');
    MigrationDevCompletion::check(MigrationLiveAnalysis::sourceMode($c)!=='import','SOURCE_CONFIG');
    $dir=$base.'/'.$run;MigrationPreparation::privateDir($dir);
    $stage='CONNECT_READ_ONLY';
    [$db,$pins]=MigrationAnalysisDb::open($c);MigrationDevCompletion::utc($db);
    $map=MigrationLiveAnalysis::map();$structures=MigrationPreparation::structures($db['web_dev']);
    $initial=MigrationDevCompletion::init($map,$pins,$structures,$run);
    $file=$dir.'/state.json';
    $s=is_file($file)?MigrationPreparation::read($file,16777216):$initial;
    MigrationDevCompletion::check(($s['format']??null)===MigrationDevCompletion::FORMAT&&$s['binding']===$initial['binding']&&$s['run']===$run,'PIN_CHANGED');
    $stage='SCAN';$clock=microtime(true);
    $s['projection_tables']??=MigrationDevCompletion::projectionInventory($db['web_dev']);
    do{
        MigrationDevCompletion::advance($s,$db,$map,$dir);
        MigrationLiveAnalysis::atomic($file,$s);
    }while($s['phase']!=='finished'&&microtime(true)-$clock<$c['budget_seconds']);
    $r=MigrationDevCompletion::report($s);
    if($s['phase']==='finished'){
        $stage='SEAL';
        foreach($s['pages'] as $p){
            $path=$dir.'/'.$p['file'];MigrationDevCompletion::check(is_file($path)&&!is_link($path)&&hash_equals($p['sha256'],hash_file('sha256',$path)),'DEV_MANIFEST_HASH');
        }
        MigrationLiveAnalysis::atomic($dir.'/manifest.json',['format'=>MigrationDevCompletion::FORMAT,'run'=>$run,'manifest'=>$r['manifest'],'pages'=>$s['pages'],'approved'=>false,'source_frozen'=>false]);
        // Optional later explicit review. Never write the live panel's plan or
        // change its configuration, permit, flags, or receipts automatically.
        $reviewPath=$dir.'/review.json';
        if(is_file($reviewPath)){
            $stage='COMPILE';MigrationLiveAnalysis::sourceConfigPrivate($reviewPath);
            $review=MigrationPreparation::read($reviewPath,4194304);
            MigrationDevCompletion::check(($review['manifest']??null)===$r['manifest'],'DEV_REVIEW_MANIFEST');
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
            // This output is private; never report payloads, PKs or credentials.
        }
    }
    MigrationLiveAnalysis::atomic($base.'/report.json',$r);
    MigrationLiveAnalysis::atomic($base.'/status.json',['status'=>$r['status'],'stage'=>$stage,'run'=>$run,'updated'=>gmdate('c'),'go'=>'NO_GO']);
    echo 'DEV_COMPLETION_'.$r['status']."\n";
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'DEV_COMPLETION_ERROR';
    if($active)try{MigrationLiveAnalysis::atomic($base.'/status.json',['status'=>'ERROR','stage'=>$stage,'code'=>$code,'run'=>$run,'updated'=>gmdate('c'),'go'=>'NO_GO']);}catch(Throwable){}
    error_log('MIGRATION_DEV_COMPLETION '.$code.' '.$stage);echo 'DEV_COMPLETION_ERROR '.$code."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
