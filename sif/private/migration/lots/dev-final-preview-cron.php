<?php
declare(strict_types=1);
// Only one sealed DOC_FIELDS job, on PAY-DEV. No apply entry point, flag,
// production connection, alternate password, configuration write or migration.
final class MigrationDevFinalPreview
{
    const FORMAT='DEV_FINAL_FIRST_PREVIEW_V1';
    const SQL='UPDATE `inscripcions` SET `TIPUS_DOCUMENT`=?,`PAIS_EMISSOR_DOCUMENT`=?,`antibug`=? WHERE `ID`=?';
    static function check(bool $ok,string $why):void{if(!$ok)throw new DomainException($why);}
    static function hex(mixed $v):bool{return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
    // Publish even a missing or obsolete runtime dependency, before including it.
    static function save(string $path,array $out):void{
        self::check(!is_link($path),'PREVIEW_PATH');
        $tmp=$path.'.tmp.'.bin2hex(random_bytes(6));$bytes=json_encode($out,JSON_THROW_ON_ERROR);
        try{
            self::check(file_put_contents($tmp,$bytes,LOCK_EX)===strlen($bytes)&&chmod($tmp,0600)&&rename($tmp,$path),'PREVIEW_REPORT');
        }finally{if(is_file($tmp))unlink($tmp);}
    }
    static function finalMetadata(array $r,array $m):array{
        self::check(($r['format']??null)==='DEV_FINAL_BATCH_PROPOSALS_V1'&&($r['status']??null)==='FINISHED'
            &&($r['go']??null)==='NO_GO'&&($r['scope']??null)===['inscripcions','factures']
            &&($r['pages_processed']??null)===($r['pages_total']??-1)&&is_array($r['pages']??null)
            &&self::hex($r['binding']??null)&&self::hex($r['batch_manifest']??null)&&self::hex($r['source_manifest']??null),'PREVIEW_FINAL_REQUIRED');
        self::check(($m['format']??null)===$r['format']&&($m['binding']??null)===$r['binding']
            &&($m['manifest']??null)===$r['batch_manifest']&&($m['pages']??null)===$r['pages']
            &&($m['approved']??null)===false&&($m['go']??null)==='NO_GO'
            &&MigrationDevCompletion::hash([$r['binding'],$r['pages']])===$r['batch_manifest'],'PREVIEW_MANIFEST');
        $p=$r['document_plan']??[];
        self::check(is_array($p)&&self::hex($p['sha256']??null)&&($p['file']??null)==='document-plan-'.$p['sha256'].'.jsonl'
            &&($p['status']??null)==='PREVIEW_AND_PERMIT_REQUIRED'&&($p['approved_apply']??null)===false
            &&is_int($p['jobs']??null)&&$p['jobs']>0&&is_int($p['rows']??null)&&$p['rows']>0,'PREVIEW_PLAN');
        $first=null;$n=0;$rows=0;
        foreach($r['pages'] as $b){
            $j=$b['document_job']??null;if(!$j)continue;
            self::check(($b['table']??null)==='inscripcions'&&preg_match('/^batch-[0-9]{7}\.json$/D',$b['file']??'')===1
                &&self::hex($b['sha256']??null)&&($j['file']??null)===str_replace('batch-','document-job-',$b['file'])
                &&self::hex($j['sha256']??null)&&is_int($j['rows']??null)&&$j['rows']>=1&&$j['rows']<=200,'PREVIEW_JOB_REF');
            $first??=$b;$n++;$rows+=$j['rows'];
        }
        self::check($first!==null&&$n===$p['jobs']&&$rows===$p['rows'],'PREVIEW_PLAN_COUNT');
        return [$p,$first];
    }
    static function firstJob(string $dir,string $evidence,array $p,array $ref):array{
        $file=$dir.'/'.$p['file'];self::check(is_file($file)&&!is_link($file),'PREVIEW_PLAN_PATH');
        $j=verifiedRange($file,$p['sha256'],1,1)[1];
        $saved=MigrationPreparation::read($dir.'/'.$ref['document_job']['file'],16777216,$ref['document_job']['sha256']);
        self::check($j===$saved&&($j['kind']??null)==='DOC_FIELDS'&&($j['clock']??null)==='UTC'
            &&is_array($j['documents']??null)&&array_is_list($j['documents'])&&count($j['documents'])===$ref['document_job']['rows'],'PREVIEW_JOB_BINDING');
        verifyProofs($j,$evidence);$proof=MigrationPreparation::read($evidence.'/'.$j['proof'],16777216,$j['proof']);
        $batch=$ref;unset($batch['document_job']);
        self::check(($proof['batch']??null)===$batch,'PREVIEW_PROOF_BATCH');
        return $j;
    }
    static function rows(array $db,array $map,array $job):array{
        $m=$map['inscripcions'];$keys=[];$seen=[];
        foreach($job['documents'] as $x){
            $k=$x['key']??null;
            self::check(is_array($k)&&array_is_list($k)&&count($k)===1&&is_string($k[0])&&preg_match('/^[1-9][0-9]{0,9}$/D',$k[0])===1
                &&!isset($seen[$k[0]])&&self::hex($x['source_hash']??null),'PREVIEW_DOCUMENT_KEY');
            $seen[$k[0]]=true;$keys[]=$k;
        }
        $a=MigrationDevCompletion::lookup($db['gestio'],'inscripcions',$m,$keys);
        $b=MigrationDevCompletion::lookup($db['web_dev'],'inscripcions',$m,$keys);
        $extra=MigrationDevReviewSummary::extraRows($db['web_dev'],$keys,['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT']);
        self::check(count($a)===count($keys)&&count($b)===count($keys)&&count($extra)===count($keys),'PREVIEW_ROW_MISSING');
        $before=0;$already=0;$args=null;
        foreach($job['documents'] as $x){
            $k=json_encode($x['key'],JSON_THROW_ON_ERROR);
            self::check(isset($a[$k],$b[$k],$extra[$k])
                &&MigrationDevCompletion::digest($a[$k],$m)===$x['source_hash']&&MigrationDevCompletion::digest($b[$k],$m)===$x['source_hash'],'PREVIEW_LIVE_DRIFT');
            $after=migrationDocumentFieldValues($a[$k],$x['before']);
            self::check($after===$x['after'],'PREVIEW_DOCUMENT_CALCULATION');
            if(matches($extra[$k],$after))$already++;
            else{self::check(matches($extra[$k],$x['before']),'PREVIEW_DOCUMENT_DRIFT');$before++;}
            $args??=[$after['TIPUS_DOCUMENT'],$after['PAIS_EMISSOR_DOCUMENT'],$b[$k]['antibug'],$x['key'][0]];
        }
        return [['rows'=>count($keys),'empty_or_consistent_before'=>$before,'already_classified'=>$already],$args];
    }
    // MySQL rejects native preparation of EXPLAIN UPDATE in a READ ONLY
    // session (1792). Only this fresh, pinned, nonpersistent DEV probe is
    // switched temporarily; its entire SQL path is fixed to EXPLAIN, never DML.
    static function explain(PDO $probe,array $map,array $args,string $pin):void{
        self::check(!$probe->inTransaction(),'PREVIEW_EXPLAIN_TRANSACTION');
        DevMigrationWebScope::assertWriteShape(DevMigrationWebScope::catalog($map),self::SQL,$args);
        self::check(MigrationAnalysisDb::prepareRead($probe,'web_dev')===$pin,'PREVIEW_PIN_CHANGED');
        self::check($probe->exec('SET SESSION lock_wait_timeout=2')!==false,'PREVIEW_EXPLAIN_TIMEOUT');
        $q=null;
        try{
            self::check($probe->exec('SET SESSION TRANSACTION READ WRITE')!==false,'PREVIEW_EXPLAIN_SESSION');
            // No EXPLAIN ANALYZE, arbitrary SQL, transaction, DML or commit.
            $q=$probe->prepare('EXPLAIN '.self::SQL);
            self::check($q&&$q->execute($args),'PREVIEW_EXPLAIN');
        }finally{
            try{if($q)$q->closeCursor();}
            finally{self::check($probe->exec('SET SESSION TRANSACTION READ ONLY')!==false,'PREVIEW_EXPLAIN_SESSION');}
        }
    }
    static function executorPreviewConfig(string $root,string $dir,string $evidence,array $plan,array $servers,array $web,array $history):array{
        foreach(['web_dev','gestio_dev','sif_dev'] as $s)
            self::check(is_string($servers[$s]??null)&&$servers[$s]!=='','PREVIEW_SERVER_UUID');
        return ['sif_root'=>$root,'evidence'=>$evidence,'vault'=>$root.'/private/documents',
            'plan'=>$dir.'/'.$plan['file'],'sha256'=>$plan['sha256'],'servers'=>$servers,
            'web_dev'=>$web,'gestio_dev'=>$history,'start'=>1,'limit'=>1,'apply_digest'=>null];
    }
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
ini_set('display_errors','0');umask(0077);
$C=MigrationDevFinalPreview::class;$base=dirname(__DIR__,2).'/migration-data/dev-completion';$path=$base.'/first-preview-report.json';
$out=['format'=>$C::FORMAT,'probe_revision'=>'NATIVE_EXPLAIN_1792_FIX','status'=>'RUNNING','stage'=>'START','go'=>'NO_GO','approved_apply'=>false,'database_writes'=>false];
$lock=null;$active=false;$done=false;$start=hrtime(true);
$save=static function(string $stage,string $status='RUNNING')use(&$out,$C,$path,$start):void{
    $out['stage']=$stage;$out['status']=$status;$out['updated']=gmdate('c');$out['elapsed_seconds']=round((hrtime(true)-$start)/1e9,3);$C::save($path,$out);
};
register_shutdown_function(static function()use(&$active,&$done,&$out,$save):void{
    if(!$active||$done)return;
    $last=error_get_last();$out['error']=['code'=>'PREVIEW_EARLY_EXIT_OR_TIMEOUT'];
    if(is_array($last)&&in_array($last['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR],true))
        $out['error']+=['file'=>basename($last['file']),'line'=>(int)$last['line']];
    try{$save($out['stage'],'ERROR');}catch(Throwable){}
});
try{
    $perms=is_dir($base)?fileperms($base):false;
    $C::check(is_int($perms)&&realpath($base)===$base&&($perms&0077)===0&&!is_link($base.'/lock'),'PREVIEW_PRIVATE_PATH');
    $lock=fopen($base.'/lock','c');$C::check(is_resource($lock),'PREVIEW_LOCK');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "DEV_FINAL_PREVIEW_BUSY\n";exit;}
    $active=true;$save('LOAD_RUNTIME');
    require_once __DIR__.'/dev-completion-review-cron.php';
    require_once dirname(__DIR__).'/incremental-dev/panell/runner.php';
    $C::check(function_exists('migrationDocumentType')&&function_exists('migrationDocumentFieldValues')
        &&function_exists('migrationDocumentFields')&&function_exists('devBatch'),'UPDATE_EXECUTOR_BEFORE_PREVIEW');
    $save('SEALED_PLAN');
    $final=MigrationPreparation::read($base.'/final-report.json');
    $C::check(MigrationLiveAnalysis::validRun($final['run']??null),'PREVIEW_RUN');
    $run=$final['run'];$out['run']=$run;$runDir=$base.'/'.$run;MigrationPreparation::privateDir($runDir);
    $dir=$runDir.'/final-batches-v1';MigrationPreparation::privateDir($dir);
    $evidence=dirname($base).'/evidencies';MigrationPreparation::privateDir($evidence);
    [$plan,$ref]=$C::finalMetadata($final,MigrationPreparation::read($dir.'/manifest.json'));
    $out['plan_sha256']=$plan['sha256'];$out['total_plan_jobs']=$plan['jobs'];$out['total_plan_rows']=$plan['rows'];
    $job=$C::firstJob($dir,$evidence,$plan,$ref);
    $out['first_job_rows']=count($job['documents']);
    $map=MigrationLiveAnalysis::map();$state=MigrationPreparation::read($runDir.'/state.json');$report=MigrationPreparation::read($base.'/report.json',4194304);
    MigrationDevReviewSummary::verify($report,$state,MigrationPreparation::read($runDir.'/manifest.json'));
    $C::check($report['manifest']===$final['source_manifest']
        &&MigrationDevCompletion::hash([$report['manifest'],hash_file('sha256',$base.'/review-summary.json'),$final['format']])===$final['binding'],'PREVIEW_SOURCE_BINDING');
    $save('SOURCE_AND_DEV_READ_ONLY');
    $cfg=__DIR__.'/analysis.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfg);$c=require $cfg;MigrationLiveAnalysis::validate($c);
    $C::check(($c['dev_completion_run']??$c['run'])===$run&&MigrationLiveAnalysis::sourceMode($c)!=='import','PREVIEW_RUN');
    [$db,$pins]=MigrationAnalysisDb::open($c);MigrationDevCompletion::utc($db);
    $C::check(MigrationDevCompletion::init($map,$pins,$state['structures'],$run)['binding']===$state['binding'],'PREVIEW_PIN_CHANGED');
    MigrationDevCompletion::schema($db,'inscripcions',$map['inscripcions']);
    [$out['source_dev_comparison'],$args]=$C::rows($db,$map,$job);
    // Exact proposed shape, only a native EXPLAIN: never execute the UPDATE.
    $save('WEB_EXPLAIN');
    $root=dirname(__DIR__,3);$runtime=(static function($root){return require $root.'/config/sif.php';})($root);
    $C::check(($runtime['env']??null)==='development'&&getenv('SIF_ENV')==='development','DEV_ONLY');
    $probe=DevMigrationWebScope::open($runtime,$runtime['legacy_db']);
    try{$C::explain($probe,$map,$args,$pins['web_dev']);}finally{unset($probe,$args);}
    $out['web_exact_explain']='OK';
    // Raw executor pins come from these exact reader connections AFTER matching
    // the sealed source/server/account binding. They exist only in this preview
    // invocation; no future authorization or private config is created.
    $save('EXECUTOR_PINS');
    $servers=[];
    foreach(['web_dev','gestio_dev','sif_dev'] as $name){
        $r=MigrationDevCompletion::read($db[$name],'SELECT @@server_uuid AS server_uuid');
        $C::check(count($r)===1&&is_string($r[0]['server_uuid']??null)&&$r[0]['server_uuid']!=='','PREVIEW_SERVER_UUID');
        $servers[$name]=$r[0]['server_uuid'];
    }
    $engine=$C::executorPreviewConfig($root,$dir,$evidence,$plan,$servers,$runtime['legacy_db'],MigrationAnalysisDb::bundle('SIF_LEGACY_HISTORY_DB_'));
    // Close all read-only snapshots before the canonical rollback-only preview.
    unset($db,$runtime,$c,$pins);
    $save('EXECUTOR_PREVIEW');
    $result=devBatch($engine,false); // never pass true or an apply digest
    $C::check(($result['ok']??null)===true&&count($result['results']??[])===1&&($result['results'][0][3]??null)==='DOC_FIELDS'
        &&in_array($result['results'][0][2]??null,['CHECKED','ALREADY_COMMITTED'],true),'PREVIEW_EXECUTOR_RESULT');
    $out['executor_preview']=$result['results'][0][2];$out['executor_elapsed_ms']=$result['elapsed_ms'];
    $out['receipt']='check-'.$plan['sha256'].'-1-1.json';
    $out['estimate_preview_only']=true;$save('COMPLETE','PREVIEW_OK');$done=true;
    echo "DEV_FINAL_PREVIEW_OK\n";
}catch(Throwable $e){
    $details=class_exists('MigrationDevCompletion',false)?MigrationDevCompletion::errorDetails($e):
        ['code'=>$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'PREVIEW_RUNTIME_ERROR','file'=>basename($e->getFile()),'line'=>$e->getLine()];
    if($active){$out['error']=$details;try{$save($out['stage'],'ERROR');}catch(Throwable){}}
    $done=true;error_log('MIGRATION_DEV_FINAL_PREVIEW '.$details['code']);echo 'DEV_FINAL_PREVIEW_ERROR '.$details['code']."\n";exit(1);
}finally{if(is_resource($lock)){flock($lock,LOCK_UN);fclose($lock);}}
