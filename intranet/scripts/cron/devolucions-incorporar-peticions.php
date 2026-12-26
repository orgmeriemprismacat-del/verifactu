<?php
declare(strict_types=1);

// Private Comvive cron candidate; deploy outside DocumentRoot. No task/flag
// is enabled by installing this file. No request parameter or browser access.
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once dirname(__DIR__,2).'/app/IntranetRuntimeEnvironment.php';
try {
    IntranetRuntimeEnvironment::load();
    if (getenv('SIF_ENV')!=='development') throw new RuntimeException('Wrong environment');
    if (getenv('INTRA_PENDING_REFUNDS_DEV')!=='1'
        || getenv('INTRA_PENDING_REFUNDS_WRITE_DEV')!=='1'
        || getenv('INTRA_PENDING_REFUNDS_DIRECT_INTAKE_DEV')!=='1') {
        echo "{\"status\":\"DISABLED\"}\n";exit(0);
    }
    $private=dirname(__DIR__,2).'/private';
    if (is_link($private)||!is_dir($private)||realpath($private)!==$private)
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
    // Same private motor and existing gates; no second write implementation.
    $argv=[dirname(__DIR__).'/sync-pending-refund-intake.php','--actor=svc-fac044-intake','--apply'];
    $argc=count($argv);
    require $argv[0];
} catch (Throwable) {
    fwrite(STDERR,"FAC044_CRON_REVIEW_REQUIRED\n");exit(1);
}
