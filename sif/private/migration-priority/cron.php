<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==1)exit(1);
define('PRISMA_MIGRATION_ANALYSIS',true);
define('PRISMA_BATCH_PRIVATE',true);
ini_set('display_errors','0');umask(0077);
$pay=dirname(__DIR__,2);$private=$pay.'/private';$root=null;$db=[];$lock=null;$s=null;
require_once $private.'/migration-master/workflow.php';
require_once __DIR__.'/priority.php';
function priorityDir(string $p):void{
    MigrationPriority::need(!is_link($p)&&((is_dir($p)||mkdir($p,0700))&&realpath($p)===$p&&(fileperms($p)&0077)===0),'PRIORITY_DIR');
}
function priorityWrite(string $path,array $data):void{
    MigrationPriority::need(!is_link($path)&&(!file_exists($path)||MigrationMasterWorkflow::privateFile($path)),'PRIORITY_FILE');
    $tmp=tempnam(dirname($path),'priority-');MigrationPriority::need(is_string($tmp),'PRIORITY_FILE');
    try{$b=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);MigrationPriority::need(chmod($tmp,0600)&&file_put_contents($tmp,$b,LOCK_EX)===strlen($b)&&rename($tmp,$path),'PRIORITY_FILE');}
    finally{if(is_file($tmp))unlink($tmp);}
}
try{
    $base=$private.'/migration-priority-data';priorityDir($base);
    $p=$base.'/lock';MigrationPriority::need(!is_link($p)&&(!file_exists($p)||MigrationMasterWorkflow::privateFile($p)),'PRIORITY_LOCK');
    $lock=fopen($p,'c');MigrationPriority::need(is_resource($lock),'PRIORITY_LOCK');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "PRIORITY_BUSY\n";exit(0);}
    $old=$private.'/migration';
    require_once $old.'/lots/analysis-db.php';require_once $old.'/lots/initial-source.php';
    require_once $private.'/migration-coverage/audit-support.php';require_once $private.'/migration-coverage/coverage.php';
    require_once $private.'/pack-final-normalization/reader.php';
    $cfgFile=__DIR__.'/priority.local.php';MigrationLiveAnalysis::sourceConfigPrivate($cfgFile);$cfg=require $cfgFile;MigrationPriority::cfg($cfg);
    $root=$base.'/'.$cfg['run'];priorityDir($root);priorityDir($root.'/families');
    $sp=$root.'/state.json';
    $hashes=[];foreach([__FILE__,__DIR__.'/priority.php',$private.'/migration-coverage/audit-support.php',$private.'/migration-coverage/coverage.php',
        $private.'/pack-final-normalization/reader.php',$private.'/pack-final-normalization/plan.php',$old.'/lots/analysis-db.php',$old.'/lots/analysis-core.php',
        $old.'/lots/initial-source.php',$private.'/checkout-release/inc/PackEnrollmentMoneyAllocator.php',$cfgFile] as $f){
        MigrationPriority::need(is_file($f)&&!is_link($f),'PRIORITY_DEPENDENCY');$hashes[]=hash_file('sha256',$f);
    }
    $spec=MigrationCoverageSupport::map(file_get_contents($old.'/incremental-dev/panell/mapa.json'));
    $binding=MigrationCoverage::hash([$hashes,MigrationCoverageSupport::MAP_SHA]);
    MigrationPriority::stage('CHECK_BINDING');
    $saved=MigrationMasterWorkflow::json($sp);
    $s=$saved['value']??['run'=>$cfg['run'],'binding'=>$binding,'cursor'=>0,'pins'=>null,'no_key'=>[],'counts'=>MigrationPriority::counts(),'finished'=>false];
    if(($s['binding']??null)!==$binding||($s['run']??null)!==$cfg['run']){
        // A changed binary/config must not rewrite a previous run's evidence.
        $s=null;throw new DomainException('PRIORITY_NEW_RUN_REQUIRED');
    }
    if(!$s['finished']){
        MigrationPriority::stage('RUNTIME_CONFIG');
        require_once $pay.'/config/load-runtime-secrets.php';require_once $pay.'/src/autoload.php';
        $file=$old.'/produccio/config.php';MigrationLiveAnalysis::sourceConfigPrivate($file);$engine=require $file;$runtime=require $pay.'/config/sif.php';
        MigrationPriority::need(is_array($engine)&&($engine['sif_root']??null)===$pay&&($engine['pins']['web']['schema']??'web')==='web','PRIORITY_PROD_PINS');
        MigrationPriority::stage('PINNED_READ_CONNECTIONS');
        [$db,$pins]=MigrationCoverageSupport::connect($engine,$runtime,$cfg,'UTC');
        $clocks=[];foreach($db as $d)$clocks[]=MigrationPriority::read($d,'SELECT @@session.time_zone AS clock')[0]['clock'];
        $clockMatch=count(array_unique($clocks))===1&&$clocks[0]==='+00:00';
        MigrationPriority::stage('OBSERVE_SCHEMA');
        $observed=MigrationCoverage::observeStructure(['GESTIO'=>$db['gestio'],'WEB'=>$db['web'],'SIF'=>$db['factures']]);
        $identity=[$pins,MigrationCoverage::hash($observed),$clocks];
        MigrationPriority::need($s['pins']===null||$s['pins']===$identity,'PRIORITY_STRUCTURE_OR_PINS_CHANGED');
        $s['pins']=$identity;
        $pendingStatus=MigrationPriority::pendingStatus($observed);
        $s['pending_issue_observation']=$pendingStatus;
        // Census is a rolling read, not a consistent cross-host cutover snapshot.
        MigrationPriority::stage('NO_KEY_COUNTS');
        $noKey=MigrationPriority::noKey($db);
        foreach($noKey as $k=>$n)$s['no_key'][$k]=max($n,$s['no_key'][$k]??0);
        priorityWrite($sp,$s);
        $start=microtime(true);$steps=0;
        while($steps<$cfg['max_steps']&&microtime(true)-$start<$cfg['budget_seconds']){
            $id=MigrationPriority::next($db,$s['cursor']);
            if($id===null){$s['finished']=true;priorityWrite($sp,$s);break;}
            $result=MigrationPriority::reportFamily($db,$id,$spec['cols'],$clockMatch,$pendingStatus);
            // Recover safely if a crash happened between the family report and checkpoint.
            // A committed cursor is never reread; an uncommitted observation can be replaced.
            MigrationPriority::stage('SAVE_FAMILY_REPORT');
            priorityWrite($root.'/families/'.$id.'.json',$result);
            MigrationPriority::countResult($s['counts'],$result);$s['cursor']=$id;priorityWrite($sp,$s);$steps++;
        }
    }
    MigrationPriority::stage('SAVE_SUMMARY');
    priorityWrite($root.'/report.json',MigrationPriority::report($s,$s['finished']?'FINISHED':'IN_PROGRESS'));
    echo $s['finished']?"PRIORITY_FINISHED\n":"PRIORITY_IN_PROGRESS\n";$exit=0;
}catch(Throwable $e){
    $code=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]{2,100}$/D',$e->getMessage())?$e->getMessage():($e instanceof PDOException?'PDO_'.(int)($e->errorInfo[1]??0):'PRIORITY_ERROR');
    if($root&&$s)try{priorityWrite($root.'/report.json',MigrationPriority::report($s,'ERROR',$code));}catch(Throwable){}
    error_log('MIGRATION_PRIORITY '.$code);echo "PRIORITY_ERROR ".$code."\n";$exit=1;
}finally{foreach($db as $d)if($d->inTransaction())$d->rollBack();if(is_resource($lock))fclose($lock);}
exit($exit);
