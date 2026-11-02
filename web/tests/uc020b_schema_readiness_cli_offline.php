<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404);exit(2); }
$script=dirname(__DIR__).'/app/scripts/preflight-uc020b-pending-readonly.php';
$pass=0;$fail=0;
function check(bool $x,string $label):void {global $pass,$fail;if($x){++$pass;echo "[PASS] $label\n";}else{++$fail;fwrite(STDERR,"[FAIL] $label\n");}}
function runOffline(array $env, array $options=[]): array
{
    global $script;
    $base=[
        'SIF_ENV'=>'development','WEB_DB_NAME'=>'web_dev',
        'WEB_DB_HOST'=>'','WEB_DB_USER'=>'', 'WEB_DB_PASSWORD'=>'',
    ];
    $p=proc_open(array_merge([PHP_BINARY,$script],$options),
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,
        dirname(__DIR__,2),array_merge($base,$env));
    if (!is_resource($p)) throw new RuntimeException('CLI not available');
    fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);
    $err=stream_get_contents($pipes[2]);fclose($pipes[2]);
    return [proc_close($p),$out,$err];
}
foreach ([
    ['production refused',['SIF_ENV'=>'production','WEB_DB_NAME'=>'gestio']],
    ['preproduction refused',['SIF_ENV'=>'preproduction','WEB_DB_NAME'=>'web_pre']],
    ['test refused',['SIF_ENV'=>'test','WEB_DB_NAME'=>'sif_legacy_test']],
    ['wrong WEB schema refused',['WEB_DB_NAME'=>'gestio']],
    ['unconfigured DEV DB refused',[]],
] as [$label,$env]) {
    [$code,$raw,$stderr]=runOffline($env);
    $result=json_decode($raw,true);
    check($code===1 && is_array($result) && $result['ok']===false
        && ($result['authorization']['migrate']??null)===false
        && ($result['authorization']['activate_flags']??null)===false
        && ($result['authorization']['create_enrollment']??null)===false
        && ($result['authorization']['pay_or_invoice']??null)===false
        && ($result['authorization']['deploy']??null)===false
        && !isset($result['metadata']) && !str_contains($raw,'password'),$label);
}
[$code,$raw,$stderr]=runOffline([],['--execute']);
check($code===2 && $raw==='' && str_contains($stderr,'Usage'),'no --execute option or hidden mode');
[$code,$raw,$stderr]=runOffline([],['--fix']);
check($code===2 && $raw==='' && str_contains($stderr,'Usage'),'no auto-repair option');
$source=file_get_contents($script);
check(is_string($source)&&str_contains($source,'UC020bPendingSchemaReadiness')&&str_contains($source,'->inspect()'),'script invokes dedicated read-only inspector');
check(!str_contains($source,'putenv(')&&!str_contains($source,'--execute'),'script never sets flags or accepts mutation mode');
$policy=file_get_contents(dirname(__DIR__).'/app/inc/UC020bPendingSchemaReadiness.php');
check(is_string($policy)&&!preg_match('/\b(?:INSERT|UPDATE|DELETE|ALTER|CREATE|DROP|TRUNCATE|REPLACE|LOCK\s+TABLES)\s+(?:INTO\s+|TABLE\s+)?(?!.*\/\*)/i',$policy),'no executable mutation SQL in inspector');
echo "UC020b schema CLI offline: $pass PASS / $fail FAIL\n";
exit($fail===0?0:1);
