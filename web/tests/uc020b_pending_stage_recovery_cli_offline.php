<?php

declare(strict_types=1);

/** CLI contract only: all cases terminate before opening a real DB. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
$script = dirname(__DIR__) . '/app/scripts/uc020b-recover-pending-stage.php';
if (!is_file($script)) { fwrite(STDERR,"[FAIL] CLI missing\n"); exit(1); }
$passed=0;$failed=0;
function check(bool $condition,string $name):void {
    global $passed,$failed;
    if($condition){++$passed;echo '[PASS] '.$name.PHP_EOL;}
    else{++$failed;fwrite(STDERR,'[FAIL] '.$name.PHP_EOL);}
}
function runCli(array $args, array $environment):array {
    global $script;
    $base=['SIF_ENV'=>'development','WEB_DB_NAME'=>'web_dev',
      'WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED'=>'0',
      'WEB_UC020B_SIF_STAGE_DEV_ENABLED'=>'0'];
    $command=array_merge([PHP_BINARY,$script],$args);
    $pipes=[];
    $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,
      dirname(__DIR__,2),array_merge($base,$environment));
    if(!is_resource($process))throw new RuntimeException('PHP CLI process unavailable');
    fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);
    $err=stream_get_contents($pipes[2]);fclose($pipes[2]);
    return [proc_close($process),$out,$err];
}
foreach([
    ['flags disabled stops --execute',['--execute'],[]],
    ['flags disabled stops --execute after cursor',['--after=1','--execute'],[]],
    ['no PROD execution',[],['SIF_ENV'=>'production','WEB_DB_NAME'=>'gestio']],
    ['no PRE execution',[],['SIF_ENV'=>'preproduction','WEB_DB_NAME'=>'web_pre']],
    ['wrong WEB schema stops execution',['--execute'],['WEB_DB_NAME'=>'gestio']],
    ['no SIF stage alone',['--execute'],['WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED'=>'1']],
    ['no WEB enrollment alone',['--execute'],['WEB_UC020B_SIF_STAGE_DEV_ENABLED'=>'1']],
    ['invalid oversized page',['--limit=51'],[]],
    ['invalid zero page',['--limit=0'],[]],
    ['invalid after overflow',['--after=2147483648'],[]],
] as [$name,$args,$env]) {
    [$status,$out,$err]=runCli($args,$env);
    $answer=json_decode($out,true);
    check($status===1 && is_array($answer) && $answer['ok']===false
        && $answer['payments_enabled']===false && $answer['fiscal_authorized']===false
        && $answer['migrations_applied']===false && !isset($answer['candidate_ids'])
        && ($answer['error']??null)==='RECOVERY_UNAVAILABLE_OR_REQUIRES_RECONCILIATION', $name);
}
foreach([
    ['unsupported option',['--strange']],
    ['duplicate option',['--execute','--execute']],
    ['negative cursor',['--after=-1']],
    ['negative limit',['--limit=-1']],
] as [$name,$args]) {
    [$status,$out,$err]=runCli($args,[]);
    check($status===2 && $out==='' && $err!=='',$name);
}
check(str_contains(file_get_contents($script),'UC020bPendingStageRecovery::replay('),
    'CLI calls only the validated recovery replay');
check(str_contains(file_get_contents($script),'UC020bWebStageClient::fromEnvironment()'),
    'CLI delegates HMAC transport to existing client');
check(!str_contains(file_get_contents($script),'putenv('),
    'CLI never activates or changes runtime flags');
echo "UC020b recovery CLI offline: $passed PASS / $failed FAIL\n";
exit($failed===0?0:1);
