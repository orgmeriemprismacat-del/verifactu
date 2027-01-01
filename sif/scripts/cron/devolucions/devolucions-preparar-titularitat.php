<?php
declare(strict_types=1);
// Private read-only scope export; no grant, signature, certificate or schedule.
if (PHP_SAPI!=='cli') {http_response_code(404);exit(1);}

// Comvive does not necessarily retain stdout/stderr. Record the execution
// before loading even the autoloader or runtime secrets. The diagnostic is
// independent of the FAC044 input directory; never expose it via HTTP.
$root=dirname(__DIR__, 3).'/private';
$private=null;
foreach ([$root,$root.'/fac044-course-owner'] as $candidate) {
    $mode=is_dir($candidate)?fileperms($candidate):false;
    if ($mode!==false&&realpath($candidate)===$candidate&&!is_link($candidate)
        &&($mode&0022)===0&&is_writable($candidate)
        &&!preg_match('~/(?:public|public_html|wwwroot)(?:/|$)~i',$candidate)) {
        $private=$candidate;break;
    }
}
if ($private===null) {
    fwrite(STDERR,"FAC044_DRAFT_STATUS_CUSTODY_UNAVAILABLE\n");exit(1);
}
$target=$private.'/fac044-course-owner-draft-status.json';
$lockPath=$private.'/fac044-course-owner-draft-status.lock';
$mask=umask(0077);
try {
    if (is_link($lockPath)||is_link($target)) throw new RuntimeException('Unsafe diagnostic custody');
    $lock=@fopen($lockPath,'c+b');
    if ($lock===false) throw new RuntimeException('Diagnostic lock unavailable');
    $opened=fstat($lock);$current=@lstat($lockPath);
    if (!is_array($opened)||!is_array($current)||$opened['ino']!==$current['ino']
        ||$opened['dev']!==$current['dev']||($opened['mode']&0170000)!==0100000
        ||($opened['mode']&0077)!==0||$opened['nlink']!==1)
        throw new RuntimeException('Unsafe diagnostic lock');
    if (!flock($lock,LOCK_EX|LOCK_NB)) {
        echo "ALREADY_RUNNING\n";exit(0);
    }
} catch (Throwable) {
    fwrite(STDERR,"FAC044_DRAFT_STATUS_CUSTODY_UNAVAILABLE\n");exit(1);
} finally {umask($mask);}

$fac044DraftState=[
    'schema'=>'FAC044_COURSE_OWNER_DRAFT_STATUS_V1',
    'run_id'=>bin2hex(random_bytes(16)),
    'started_at'=>gmdate('c'),
    'status'=>'RUNNING',
    'stage'=>'worker_boot',
    'result_written'=>false,
];
$fac044DraftWrite=static function()use(&$fac044DraftState,$target,$private):void {
    $fac044DraftState['updated_at']=gmdate('c');
    $bytes=json_encode($fac044DraftState,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
    $tmp=$private.'/fac044-draft-status-'.bin2hex(random_bytes(16)).'.tmp';
    if (is_link($target)) throw new RuntimeException('Unsafe diagnostic target');
    $mask=umask(0077);
    try {$file=@fopen($tmp,'x+b');}
    finally {umask($mask);}
    if ($file===false) throw new RuntimeException('Diagnostic output unavailable');
    try {
        try {
            if (fwrite($file,$bytes)!==strlen($bytes)||!fflush($file)||!fsync($file))
                throw new RuntimeException('Diagnostic output uncertain');
        } finally {fclose($file);}
        if (!rename($tmp,$target)) throw new RuntimeException('Diagnostic custody failure');
    } finally {if (is_file($tmp)) @unlink($tmp);}
};
// Private in-process callback; never a source of approval or runtime config.
// Details supplied by the worker contain only counts, modes, class/code or
// a digest. No exception messages, stack traces, DSNs, bearer data or receipts.
$fac044DraftReport=static function(string $status,string $stage,array $details=[])use(&$fac044DraftState,$fac044DraftWrite):void {
    $fac044DraftState['status']=$status;
    $fac044DraftState['stage']=$stage;
    $fac044DraftState['details']=$status==='ERROR'
        ?array_replace($fac044DraftState['details']??[],$details):$details;
    if (in_array($status,['COMPLETED','REVIEW_REQUIRED'],true)) $fac044DraftState['result_written']=true;
    $fac044DraftWrite();
};
register_shutdown_function(static function()use(&$fac044DraftState,$fac044DraftWrite,$lock):void {
    try {
        if ($fac044DraftState['status']==='RUNNING') {
            $last=error_get_last();
            $fatal=is_array($last)&&in_array($last['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR,E_RECOVERABLE_ERROR],true);
            $fac044DraftState['status']='ERROR';
            $fac044DraftState['reason']=$fatal?'PHP_FATAL':'WORKER_EXIT_BEFORE_RESULT';
            if ($fatal) $fac044DraftState['php_error_type']=$last['type'];
            $fac044DraftWrite();
        }
    } catch (Throwable) {
        fwrite(STDERR,"FAC044_DRAFT_STATUS_CUSTODY_UNAVAILABLE\n");
    } finally {fclose($lock);}
});
try {
    $fac044DraftReport('RUNNING','worker_boot',['php_version'=>PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION]);
    $argv=[dirname(__DIR__, 2).'/process-fac044-course-owners.php','--prepare-roster'];
    $argc=count($argv);
    require $argv[0];
} catch (Throwable $error) {
    try {
        $fac044DraftReport('ERROR',$fac044DraftState['stage'],['exception_class'=>get_class($error),
            'exception_code'=>preg_match('/^[A-Za-z0-9]{1,10}$/D',(string)$error->getCode())?(string)$error->getCode():'UNSPECIFIED']);
    } catch (Throwable) {fwrite(STDERR,"FAC044_DRAFT_STATUS_CUSTODY_UNAVAILABLE\n");}
    exit(1);
}
