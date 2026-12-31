<?php
declare(strict_types=1);
// DEC-MIG-PROD-VERSION-RECOVERY-2027-01-01-01. CLI only; outside lotVersion() globs.
// This helper never loads lotEngine(), executes a lot or changes DB/config/flags.
const IVR_RUN='prod-sif-relacions-20261231-02';
const IVR_PLAN='750a0968e72687f158a2b5f9726f7150fe87322e2fb6bdfd33a3c118c6fb527d';
const IVR_MIN_COMPLETED=85;
const IVR_MIN_DONE=1430;

function ivrAssert(bool $ok,string $code):void{
    if(!$ok)throw new DomainException($code);
}
function ivrSha($v):bool{return is_string($v)&&preg_match('/\A[a-f0-9]{64}\z/D',$v)===1;}

/** A bounded list of independently invoked readers, not engine dependencies.
 * null means absent from the previous deployment; literal hashes are verified
 * GitHub file bytes. Never omit or substitute a shared library, model, adapter,
 * bulk.php, jobs.php, document-plan.php, map, front controller or config.
 * Only the final audit's distinctly named private configuration may be absent;
 * its bytes are hashed but never read as PHP or reported.
 */
function ivrReviewed():array{
    return [
        'final-sif-audit.php'=>['now'=>['45cd539dabf8e842e91a92c4d75968f9528375b50f20c45d7d9729dbf0a6a8a8'],'before'=>[null]],
        'final-sif-audit-cron.php'=>['now'=>['adea496b9bf215e3ade462137ec75ca9d201967689646d4ed03e1354a355f71d'],'before'=>[null]],
        'final-sif-audit.local.example.php'=>['now'=>['db2f6b5202bae52a85e2c706d7919a967c4765a179bc378b53f2ae256e38c12a'],'before'=>[null]],
        'final-sif-audit.local.php'=>['now'=>null,'before'=>[null]],
        'document-coordinate-cron.php'=>['now'=>['2a71a709bf93f4c431ea8a757e6656fc1f4c1790f0e448a47869ccf753c6bc16'],'before'=>['fdae51ac5c43ac89ed4d2893cb99a91d97349ccae5fc48b687a2808fe010dca8']],
        'sif-dev-residual-rectifications-cron.php'=>['now'=>['fecb325cc0276b6d1edcb3e3dd7f37cf98a38f2de6a6f6a208ade3024c739825','ccc3f08489b2c65a7a61bcd4cc22c950b8b8d5da59e08f5cdc1ccc86c4092776'],'before'=>[null,'fecb325cc0276b6d1edcb3e3dd7f37cf98a38f2de6a6f6a208ade3024c739825']],
        'sif-dev-historical-links-transfer-cron.php'=>['now'=>['9f08a050a4d7416ea13781c62f2768bb1038e87de2e478b1bc5d7c3d4013d19e','038b8409b296576e7b6e3830f3d94f9a7800ac5d4b386fa340319b06a31d10ec'],'before'=>[null,'9f08a050a4d7416ea13781c62f2768bb1038e87de2e478b1bc5d7c3d4013d19e']],
    ];
}

/** Reproduce the deployed lotVersion() byte for byte, including absolute
 * filenames, serialized array order, map and effective configuration. */
function ivrInputs(string $root,array $c):array{
    $lots=$root.'/private/migration/lots';
    $front=$root.'/public/migracio.php';
    $files=[];
    $add=static function(string $p)use(&$files):void{
        ivrAssert(is_file($p)&&!is_link($p),'FINGERPRINT_FILE');
        $hash=hash_file('sha256',$p);ivrAssert(ivrSha($hash),'FINGERPRINT_READ');$files[$p]=$hash;
    };
    $add($front);
    foreach([$lots,$root.'/private/migration/incremental-dev/panell',$root.'/private/migration/produccio'] as $dir){
        ivrAssert(is_dir($dir)&&realpath($dir)===$dir,'FINGERPRINT_LAYOUT');
        $paths=glob($dir.'/*.php');ivrAssert(is_array($paths),'FINGERPRINT_GLOB');
        foreach($paths as $f)if(!in_array(basename($f),['local.php','local.example.php','config.example.php'],true))$add($f);
    }
    $map=$root.'/private/migration/incremental-dev/panell/mapa.json';
    ivrAssert(is_file($map)&&!is_link($map),'FINGERPRINT_MAP');
    $hash=hash_file('sha256',$map);ivrAssert(ivrSha($hash),'FINGERPRINT_MAP');
    return [$files,$hash,$c['environment'],$c['scope'],$c['size'],$c['run'],$c['tables'],$c['manifests'],$c['initial_manifest']??null,$c['document_plan']??null,$c['config']];
}

/** Find an exact old digest, permitting ONLY known independent reader changes.
 * Keep file ordering, including when a candidate was not present previously.
 * No guessing of an old hash and no acceptance of a merely similar digest. */
function ivrProve(array $input,string $lots,string $old,array &$report):?array{
    $choices=[];$report['reviewed_candidates']=[];
    foreach(ivrReviewed() as $name=>$rule){
        $path=$lots.'/'.$name;
        if(!isset($input[0][$path]))continue;
        $actual=$input[0][$path];
        $eligible=$rule['now']===null||in_array($actual,$rule['now'],true);
        $report['reviewed_candidates'][$name]=$eligible?'REVIEWED':'UNKNOWN_BYTES';
        if(!$eligible)continue;
        // Unchanged always remains an option; historical bytes are fixed SHA-256 values.
        $alternatives=[];
        foreach($rule['before'] as $v)if($v!==$actual){ivrAssert($v===null||ivrSha($v),'REVIEWED_DIGEST');$alternatives[]=$v;}
        if($alternatives)$choices[]=['path'=>$path,'name'=>$name,'alternatives'=>$alternatives];
    }
    $match=null;$tried=0;$matches=0;
    $walk=static function(int $i,array $files,array $changes)use(&$walk,&$match,&$tried,&$matches,$choices,$input,$old):void{
        if($i===count($choices)){
            ivrAssert(++$tried<=1024,'PROOF_LIMIT');
            $candidate=$input;$candidate[0]=$files;
            if(hash_equals($old,lotId($candidate))){$match=$changes;$matches++;}
            return;
        }
        $v=$choices[$i];$path=$v['path'];
        $walk($i+1,$files,$changes);
        foreach($v['alternatives'] as $prior){
            $copy=$files;$diff=$changes;
            if($prior===null)unset($copy[$path]);else $copy[$path]=$prior;
            $diff[$v['name']]=$prior===null?'ADDED_INDEPENDENT':'CHANGED_INDEPENDENT';
            $walk($i+1,$copy,$diff);
        }
    };
    $walk(0,$input[0],[]);
    $report['candidates_checked']=$tried;
    ivrAssert($matches<=1,'AMBIGUOUS_PROOF');
    return $matches===1&&$match!==[]?$match:null;
}

/** Validate the original plan identity and the exact durable cursor. */
function ivrValidateCheckpoint(array $c,array $s,string $expectedPlan=IVR_PLAN):void{
    ivrAssert(($c['environment']??null)==='production'&&($c['scope']??null)==='INITIAL_DOCUMENTS'&&($c['run']??null)===IVR_RUN,'WRONG_RUN');
    ivrAssert(($s['plan']??null)===$expectedPlan&&ivrSha($s['version']??null),'WRONG_PLAN');
    ivrAssert(($s['busy']??null)===false,'UNCERTAIN_STEP');
    ivrAssert(in_array($s['phase']??null,['preview','apply'],true),'CHECKPOINT_PHASE');
    ivrAssert(!isset($s['version_recovery']),'RECOVERY_ALREADY_USED');
    ivrAssert(is_array($s['groups']??null)&&array_is_list($s['groups'])&&count($s['groups'])>0,'CHECKPOINT_GROUPS');
    ivrAssert(hash_equals($s['plan'],lotId([$s['version'],$c['environment'],$c['run'],$c['scope'],$c['size'],$s['groups']])),'PLAN_INTEGRITY');
    foreach(['index','offset','completed','done','total','batches','rev'] as $k)ivrAssert(is_int($s[$k]??null)&&$s[$k]>=0,'CHECKPOINT_COUNTERS');
    ivrAssert($s['rev']<PHP_INT_MAX&&$s['index']<count($s['groups'])&&$s['completed']>=IVR_MIN_COMPLETED&&$s['done']>=IVR_MIN_DONE,'CHECKPOINT_RANGE');
    ivrAssert(is_array($s['after']??null)&&is_array($s['stats']??null)&&is_bool($s['armed']??null)&&is_bool($s['auto']??null),'CHECKPOINT_STATE');
    $total=0;$batches=0;$done=0;$completed=0;$size=$c['size'];
    foreach($s['groups'] as $i=>$g){
        ivrAssert(is_array($g)&&is_int($g['n']??null)&&$g['n']>0,'CHECKPOINT_GROUP');
        $total+=$g['n'];$batches+=(int)ceil($g['n']/$size);
        if($i<$s['index']){$done+=$g['n'];$completed+=(int)ceil($g['n']/$size);}
        elseif($i===$s['index']){
            ivrAssert($s['offset']<$g['n']&&$s['offset']%$size===0,'CHECKPOINT_OFFSET');
            $done+=$s['offset'];$completed+=intdiv($s['offset'],$size);
        }
    }
    ivrAssert($total===$s['total']&&$batches===$s['batches']&&$done===$s['done']&&$completed===$s['completed']&&$done<$total,'CHECKPOINT_COUNTER_MISMATCH');
}

/** The active plan identity (including its original version) is preserved.
 * Record lineage; revoke the old receipt/ticket/arming, and force a preview.
 * Every other field, including groups, cursor, progress, and stats stays intact. */
function ivrRebind(array $s,string $new,array $changes,string $backup):array{
    $old=$s['version'];$s['version']=$new;
    $s['version_recovery']=['previous_version'=>$old,'new_version'=>$new,'plan_origin_version'=>$old,
        'recovered_at_utc'=>gmdate('c'),'independent_changes'=>$changes,'backup_sha256'=>$backup];
    $s['rev']++;$s['armed']=false;$s['auto']=false;$s['phase']='preview';$s['receipt']=null;$s['until']=0;
    unset($s['approval'],$s['error'],$s['survey']);
    return $s;
}

function ivrPrivateFile(string $p):void{
    ivrAssert(is_file($p)&&!is_link($p)&&!(fileperms($p)&0077),'PRIVATE_FILE');
}
function ivrBackup(string $p,string $bytes):void{
    $f=fopen($p,'xb');ivrAssert(is_resource($f),'BACKUP_CREATE');
    try{
        ivrAssert(chmod($p,0600),'BACKUP_PERMISSIONS');clearstatcache(true,$p);ivrPrivateFile($p);
        ivrAssert(fwrite($f,$bytes)===strlen($bytes)&&fflush($f),'BACKUP_WRITE');
        if(function_exists('fsync'))ivrAssert(fsync($f),'BACKUP_SYNC');
    }finally{fclose($f);}
    ivrPrivateFile($p);ivrAssert(hash_file('sha256',$p)===hash('sha256',$bytes),'BACKUP_VERIFY');
}

/** The actual recovery uses the same exclusive lock as browser/cron. The
 * original bytes are preserved before any state replacement. */
function ivrRecover(array $c,string $root,array &$report,string $expectedPlan=IVR_PLAN):void{
    ivrAssert(($c['environment']??null)==='production'&&($c['scope']??null)==='INITIAL_DOCUMENTS'&&($c['run']??null)===IVR_RUN,'WRONG_RUN');
    $dir=realpath($c['state']);
    ivrAssert(is_string($dir)&&$dir===$c['state']&&is_dir($dir)&&!(fileperms($dir)&0077),'PRIVATE_STATE');
    $lockPath=$dir.'/migration.lock';
    ivrAssert(!is_link($lockPath)&&(!file_exists($lockPath)||is_file($lockPath)),'PRIVATE_LOCK');
    $lock=fopen($lockPath,'c');ivrAssert(is_resource($lock),'LOCKED');
    try{
        ivrAssert(flock($lock,LOCK_EX|LOCK_NB),'LOCKED');
        $file=$dir.'/'.lotId([$c['environment'],$c['run']]).'.json';
        ivrPrivateFile($file);$raw=file_get_contents($file);ivrAssert(is_string($raw),'STATE_READ');
        $s=json_decode($raw,true,128,JSON_THROW_ON_ERROR);
        ivrAssert(is_array($s)&&($s['plan']??null)===$expectedPlan&&ivrSha($s['version']??null),'WRONG_PLAN');
        $input=ivrInputs($root,$c);$version=lotVersion($c);
        ivrAssert(ivrSha($version)&&hash_equals($version,lotId($input)),'VERSION_ALGORITHM_MISMATCH');
        $report+=['plan'=>$s['plan'],'previous_version'=>$s['version'],'current_version'=>$version,
            'completed'=>$s['completed']??null,'done'=>$s['done']??null,'total'=>$s['total']??null,'batches'=>$s['batches']??null,
            'busy'=>$s['busy']??null,'phase'=>$s['phase']??null];
        if(hash_equals($s['version'],$version)){
            ivrAssert(($s['busy']??null)===false,'UNCERTAIN_STEP');
            $report['status']='ALREADY_COMPATIBLE';
            $report['recovery_previously_recorded']=isset($s['version_recovery']);
            return;
        }
        ivrValidateCheckpoint($c,$s,$expectedPlan);
        $changes=ivrProve($input,$root.'/private/migration/lots',$s['version'],$report);
        if(!is_array($changes)){
            // Old aggregate alone cannot identify unreviewed changes. Provide
            // only recent relative filenames/times (never content or config hashes).
            $latest=[];foreach(array_keys($input[0]) as $path){
                $mtime=filemtime($path);if(is_int($mtime))$latest[substr($path,strlen($root)+1)]=$mtime;
            }
            arsort($latest,SORT_NUMERIC);$report['latest_fingerprinted_files_utc']=array_map(static fn($t)=>gmdate('c',$t),array_slice($latest,0,20,true));
            throw new DomainException('NO_SAFE_MATCH');
        }
        // Re-read the complete current footprint and the state under lock immediately
        // before backing up; no FTP/deploys are allowed during this operation.
        ivrAssert(hash_equals($version,lotVersion($c))&&hash_equals($version,lotId(ivrInputs($root,$c))),'VERSION_CHANGED_DURING_RECOVERY');
        ivrAssert(file_get_contents($file)===$raw,'STATE_CHANGED_DURING_RECOVERY');
        $digest=hash('sha256',$raw);
        $backup=basename($file,'.json').'.before-version-recovery-'.$digest.'.bak';
        $backupPath=$dir.'/'.$backup;
        if(file_exists($backupPath)){ivrPrivateFile($backupPath);ivrAssert(hash_file('sha256',$backupPath)===$digest,'BACKUP_VERIFY');}
        else ivrBackup($backupPath,$raw);
        $report['backup']=$backup;$report['backup_sha256']=$digest;
        $next=ivrRebind($s,$version,$changes,$digest);
        ivrAssert(file_get_contents($file)===$raw&&hash_equals($version,lotVersion($c)),'CHANGED_BEFORE_SAVE');
        lotSave($file,$next);
        ivrPrivateFile($file);
        ivrAssert(file_get_contents($file)===json_encode($next,JSON_THROW_ON_ERROR),'STATE_VERIFY');
        $report['status']='RECOVERED';$report['independent_changes']=$changes;
        $report['phase']='preview';$report['armed']=false;$report['auto']=false;
    }finally{fclose($lock);}
}

function ivrMain():int{
    umask(0077);ini_set('display_errors','0');
    $report=['tool'=>'INITIAL_DOCUMENTS_VERSION_RECOVERY_V1','run'=>IVR_RUN,'time_utc'=>gmdate('c'),'status'=>'BLOCKED','database_writes'=>false];
    $dir=null;$exit=1;
    try{
        define('PRISMA_BATCH_PRIVATE',true);
        $root=realpath(dirname(__DIR__,3));ivrAssert(is_string($root),'LAYOUT');
        require $root.'/private/migration/lots/bootstrap.php';
        $c=lotConfig();
        ivrAssert($c['environment']==='production'&&$c['scope']==='INITIAL_DOCUMENTS'&&$c['run']===IVR_RUN,'WRONG_RUN');
        $dir=realpath($c['state']);ivrAssert(is_string($dir)&&$dir===$c['state']&&!(fileperms($dir)&0077),'PRIVATE_STATE');
        ivrRecover($c,$root,$report);$exit=0;
    }catch(Throwable $e){
        $report['status']='BLOCKED';$report['code']=$e instanceof DomainException&&preg_match('/\A[A-Z0-9_]{1,80}\z/D',$e->getMessage())?$e->getMessage():'RECOVERY_ERROR';
    }
    if(is_string($dir)&&is_dir($dir)&&!(fileperms($dir)&0077)){
        try{lotSave($dir.'/version-recovery-report.json',$report);}
        catch(Throwable){$report['report_file_error']=true;$exit=1;}
    }
    echo json_encode($report,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n";
    return $exit;
}

// Inclusion is allowed only for private CLI tests; an HTTP request never executes.
if(PHP_SAPI!=='cli')exit(1);
if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){
    if(($argc??0)!==1)exit(1);
    exit(ivrMain());
}
