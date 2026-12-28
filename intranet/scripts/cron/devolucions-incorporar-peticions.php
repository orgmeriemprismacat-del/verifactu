<?php
declare(strict_types=1);

// Private Comvive cron candidate; deploy outside DocumentRoot. No task/flag
// is enabled by installing this file. No request parameter or browser access.
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
try {
    $private=dirname(__DIR__,2).'/private';
    if (is_link($private)||!is_dir($private)||realpath($private)!==$private
        ||(fileperms($private)&0022)!==0||preg_match('~/(?:public|public_html|wwwroot)(?:/|$)~i',$private))
        throw new RuntimeException('Private cron directory unavailable');
    $path=$private.'/fac044-intake-cron.lock';
    if (is_link($path)) throw new RuntimeException('Unsafe cron lock');
    $mask=umask(0077);
    try {$lock=fopen($path,'c+b');} finally {umask($mask);}
    if ($lock===false) throw new RuntimeException('Cron lock unavailable');
    $opened=fstat($lock);$current=lstat($path);
    if (!is_array($opened)||!is_array($current)||$opened['ino']!==$current['ino']
        ||$opened['dev']!==$current['dev']||($opened['mode']&0170000)!==0100000
        ||($opened['mode']&0077)!==0||$opened['nlink']!==1)
        throw new RuntimeException('Unsafe cron lock');
    if (!flock($lock,LOCK_EX|LOCK_NB)) {
        echo "{\"status\":\"ALREADY_RUNNING\"}\n";exit(0);
    }
    $state=['schema'=>'FAC044_INTRA_INTAKE_STATUS_V1','run_id'=>bin2hex(random_bytes(16)),
        'started_at'=>gmdate('c'),'status'=>'RUNNING','stage'=>'bootstrap'];
    $fac044IntraReport=static function(string $status,string $stage,array $counts=[])use(&$state,$private):void {
        foreach ($counts as $value)
            if (!is_int($value)&&!is_bool($value)) throw new LogicException('Invalid status count');
        $state['status']=$status;$state['stage']=$stage;$state['updated_at']=gmdate('c');
        if ($counts!==[]) { $state['details']=$counts; $state['details_stage']=$stage; }
        $target=$private.'/fac044-intake-incorporation-status.json';
        if (is_link($target)) throw new RuntimeException('Unsafe FAC044 status target');
        $bytes=json_encode($state,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
        $tmp=$private.'/fac044-status-'.bin2hex(random_bytes(16)).'.tmp';
        $mask=umask(0077);
        try {$f=@fopen($tmp,'x+b');} finally {umask($mask);}
        if ($f===false) throw new RuntimeException('FAC044 status output unavailable');
        try {
            try {
                if (fwrite($f,$bytes)!==strlen($bytes)||!fflush($f)||!fsync($f))
                    throw new RuntimeException('FAC044 status output uncertain');
            } finally {fclose($f);}
            if (!rename($tmp,$target)) throw new RuntimeException('FAC044 status acknowledgement unavailable');
        } finally {if (is_file($tmp)) @unlink($tmp);}
    };
    register_shutdown_function(static function()use(&$state,$fac044IntraReport,$lock):void {
        try {
            if ($state['status']==='RUNNING') {
                $state['error_code']='WORKER_EXIT_BEFORE_ACK';
                $fac044IntraReport('ERROR',$state['stage']);
            }
        } catch (Throwable) {fwrite(STDERR,"FAC044_STATUS_UNAVAILABLE\n");}
        finally {fclose($lock);}
    });
    $fac044IntraReport('RUNNING','runtime_secrets');
    require_once dirname(__DIR__,2).'/app/IntranetRuntimeEnvironment.php';
    IntranetRuntimeEnvironment::load();
    if (getenv('SIF_ENV')!=='development') throw new RuntimeException('Wrong environment');
    if (getenv('INTRA_PENDING_REFUNDS_DEV')!=='1'
        ||getenv('INTRA_PENDING_REFUNDS_WRITE_DEV')!=='1'
        ||getenv('INTRA_PENDING_REFUNDS_DIRECT_INTAKE_DEV')!=='1') {
        $fac044IntraReport('DISABLED','existing_gates',[
            'read_enabled'=>getenv('INTRA_PENDING_REFUNDS_DEV')==='1',
            'write_enabled'=>getenv('INTRA_PENDING_REFUNDS_WRITE_DEV')==='1',
            'intake_enabled'=>getenv('INTRA_PENDING_REFUNDS_DIRECT_INTAKE_DEV')==='1']);
        echo "{\"status\":\"DISABLED\"}\n";exit(0);
    }
    $fac044IntraReport('RUNNING','incorporation');
    // Same private motor and existing gates; no second write implementation.
    $argv=[dirname(__DIR__).'/sync-pending-refund-intake.php','--actor=svc-fac044-intake','--apply'];
    $argc=count($argv);
    require $argv[0];
} catch (Throwable $e) {
    if (isset($state,$fac044IntraReport)) {
        $state['error_code']='INCORPORATION_BOOTSTRAP_EXCEPTION';
        try {$fac044IntraReport('ERROR',$state['stage']);} catch (Throwable) {}
    }
    fwrite(STDERR,"FAC044_CRON_REVIEW_REQUIRED\n");exit(1);
}
