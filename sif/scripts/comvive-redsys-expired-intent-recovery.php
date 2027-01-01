<?php
declare(strict_types=1);

// Private no-argument Comvive cron. DEV or transitional PAY PROD. No HTTP, no TPV.
// PREFLIGHT is the default; no configuration or flag is enabled by this file.
if(PHP_SAPI!=='cli'){http_response_code(404);exit(1);}
$root=dirname(__DIR__);
$diagnostic=[
    'diagnostic_version'=>'UC112_EXPIRED_RECOVERY_V1',
    'started_at_utc'=>gmdate('Y-m-d\TH:i:s\Z'),
    'environment'=>null,
    'mode'=>null,
    'stage'=>'CONFIG',
    'status'=>'ERROR',
];

// Separate from the bank-proof inbox: creating a log directory must never
// provision a producer, fabricate a manifest or change WAITING_PRIVATE_INBOX.
$persist=static function(array $data)use($root):bool{
    $private=$root.'/private';
    $dir=$private.'/logs';
    if(!is_dir($private)||is_link($private)||realpath($private)!==$private
        ||(!is_dir($dir)&& !@mkdir($dir,0700)&& !is_dir($dir))
        ||is_link($dir)||realpath($dir)!==$dir)return false;

    $latest=$dir.'/redsys-expired-intent-recovery-last.json';
    if(is_link($latest)||(file_exists($latest)&&!is_file($latest)))return false;

    // Exclusive temp creation and atomic publication prevent partial JSON and
    // preserve individual results from concurrent runs. No raw bank evidence.
    $write=static function(string $target,string $bytes)use($dir):bool{
        if(is_link($target)||(file_exists($target)&&!is_file($target)))return false;
        $tmp=$dir.'/.uc112-report-'.bin2hex(random_bytes(16));
        $handle=@fopen($tmp,'x');
        if(!is_resource($handle))return false;
        try{
            try{
                if(!@chmod($tmp,0600))return false;
                $offset=0;
                while($offset<strlen($bytes)){
                    $n=@fwrite($handle,substr($bytes,$offset));
                    if(!is_int($n)||$n<1)return false;
                    $offset+=$n;
                }
                if(!@fflush($handle))return false;
            }finally{fclose($handle);}
            return @rename($tmp,$target);
        }finally{if(is_file($tmp))@unlink($tmp);}
    };
    $bytes=json_encode($data,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
    $archive=$dir.'/redsys-expired-intent-recovery-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(8)).'.json';
    if(file_exists($archive)||is_link($archive))return false;
    return $write($archive,$bytes)&&$write($latest,$bytes);
};

$exitCode=1;
try{
    $config=require $root.'/config/sif.php';
    require_once $root.'/src/autoload.php';
    $policy=\Prisma\Sif\Service\ExpiredRedsysRecoveryPolicy::class;
    $diagnostic['stage']='ENVIRONMENT';
    $environment=$policy::assertConfig($config);
    $diagnostic['environment']=$environment;
    $diagnostic['stage']='MODE';
    $mode=$policy::mode();
    $diagnostic['mode']=$mode;
    $diagnostic['stage']='ACTOR';
    $actor=$policy::actor();
    $diagnostic['stage']='DATABASE';
    $db=\Prisma\Sif\Database\ConnectionFactory::make($config);
    $diagnostic['stage']='INBOX';
    $inbox=\Prisma\Sif\Service\ExpiredRedsysRecoveryInbox::open($root,$environment);
    $diagnostic['stage']='RECOVERY';
    $job=new \Prisma\Sif\Service\ExpiredRedsysRecoveryJob($db,(string)($config['redsys']['merchant_code']??''),$actor);
    $report=$job->run($inbox,(string)getenv('SIF_REDSYS_EXPIRED_RECOVERY_HMAC_KEY'),$mode==='APPLY');
    // Keep the original stdout ABI and exit semantics.
    echo json_encode($report,JSON_THROW_ON_ERROR),PHP_EOL;
    $exitCode=(($report['status']??null)==='ERROR'||($mode==='APPLY'&&in_array($report['status']??null,['WAITING_PRIVATE_INBOX','WAITING_BANK_EVIDENCE'],true)))?1:0;
    $diagnostic['status']=$report['status'];
    // Only the existing aggregate counters; never expand this to row data,
    // a manifest, an actor, a DS_ORDER or raw exception messages.
    if(isset($report['candidates'])&&is_array($report['candidates'])){
        $diagnostic['candidates']=[];
        foreach(['CURS','PACK','GRUP','USOC_ALUMNE','REGAL'] as $source){
            if(isset($report['candidates'][$source])&&is_int($report['candidates'][$source])){
                $diagnostic['candidates'][$source]=$report['candidates'][$source];
            }
        }
    }
    foreach(['requested','proofs','eligible','retired','skipped','review','gated','errors'] as $counter){
        if(isset($report[$counter])&&is_int($report[$counter]))$diagnostic[$counter]=$report[$counter];
    }
    $diagnostic['stage']='FINISHED';
}catch(Throwable $e){
    // Do not write raw exception strings: they may contain SQL values, paths or bank references.
    $reason=$e->getMessage();
    $safe=preg_match('/^RECOVERY_[A-Z_]{1,60}$/D',$reason)===1?$reason:'RECOVERY_UNAVAILABLE';
    $diagnostic['status']='ERROR';
    $diagnostic['error_code']=$safe;
    $exitCode=1;
    fwrite(STDERR,$safe.PHP_EOL);
}
$diagnostic['finished_at_utc']=gmdate('Y-m-d\TH:i:s\Z');
$diagnostic['exit_code']=$exitCode;
try{
    $saved=$persist($diagnostic);
}catch(Throwable){
    $saved=false;
}
if(!$saved){
    fwrite(STDERR,"RECOVERY_PRIVATE_REPORT_WRITE_FAILED".PHP_EOL);
    exit(1);
}
exit($exitCode);
