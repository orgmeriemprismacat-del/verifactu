<?php
declare(strict_types=1);
require dirname(__DIR__).'/scripts/repair-historical-course-receipt-claim-dev.php';

$checks=0;
function check(bool $ok,string $label):void {
    global $checks;
    if(!$ok) throw new RuntimeException($label);
    $checks++;
}
function deny(callable $fn,string $label):void {
    try {$fn();} catch(Throwable) {check(true,$label);return;}
    throw new RuntimeException('Expected rejection: '.$label);
}
function unlock(mixed &$lock):void {
    if(is_resource($lock)) {flock($lock,LOCK_UN);fclose($lock);}
    $lock=null;
}
$now=1800000000;
$job=['scope'=>'HISTORICAL_REDSYS_CLAIM_101448','job_id'=>'test-claim-101448',
      'manifest_sha256'=>str_repeat('a',64),'maintenance_confirmed'=>true,'expires_at'=>gmdate('Y-m-d\TH:i:s\Z',$now+900)];
$opts=claimCronOptions($job,$now);
check($opts===['id'=>$job['job_id'],'apply'=>$job['manifest_sha256']],'exact approval');
foreach([
    ['scope','HISTORICAL_REDSYS_CLAIM_999'],['job_id','../escape'],['manifest_sha256','wrong'],
    ['maintenance_confirmed',false],['maintenance_confirmed','true'],
    ['expires_at',gmdate('Y-m-d\TH:i:s\Z',$now)],['expires_at',gmdate('Y-m-d\TH:i:s\Z',$now+3601)],
    ['expires_at','invalid']
] as [$key,$val]) deny(fn()=>claimCronOptions(array_replace($job,[$key=>$val]),$now),'reject '.$key);
deny(fn()=>claimCronOptions($job+['enrollment'=>123],$now),'no extra scope fields');
$missing=$job;unset($missing['manifest_sha256']);
deny(fn()=>claimCronOptions($missing,$now),'no missing manifest');
$root=sys_get_temp_dir().'/claim-cron-fixture-'.bin2hex(random_bytes(6));
mkdir($root);mkdir($root.'/config');mkdir($root.'/logs');
$lock=null;$report=null;
try {
    $request=$root.'/config/repair-historical-course-claim-101448.apply.json';
    $opts=claimCronPrepare($root,$now,$lock,$report);
    check($opts===['id'=>null,'apply'=>null],'absence of private approval means preview');
    check(basename($report)==='historical-course-claim-101448-preview-last.json','preview report known');
    claimCronReport($report,['status'=>'PREVIEW_ONLY']);
    check(json_decode(file_get_contents($report),true)===['status'=>'PREVIEW_ONLY'],'private atomic report');
    unlock($lock);
    file_put_contents($request,json_encode($job));
    $opts=claimCronPrepare($root,$now,$lock,$report);
    check($opts['apply']===$job['manifest_sha256'],'private exact apply approval');
    check(!file_exists($request),'apply consumed');
    check(is_file($root.'/config/repair-historical-course-claim-101448.test-claim-101448.claimed.json'),'durable consume marker');
    check(basename($report)==='historical-course-claim-101448-apply-test-claim-101448.json','separate application report');
    claimCronReport($report,['status'=>'CLAIM_REPAIRED']);
    unlock($lock);
    $opts=claimCronPrepare($root,$now,$lock,$report);
    check($opts['apply']===null,'repeat run cannot auto-apply');
    unlock($lock);
    file_put_contents($request,json_encode($job));
    deny(function()use($root,$now,&$lock,&$report){claimCronPrepare($root,$now,$lock,$report);},'duplicate job or report rejected');
    check(file_exists($request),'duplicate request preserved for review');unlock($lock);
    unlink($request);
    file_put_contents($request,json_encode(array_replace($job,['job_id'=>'expired-claim','expires_at'=>gmdate('Y-m-d\TH:i:s\Z',$now-1)])));
    deny(function()use($root,$now,&$lock,&$report){claimCronPrepare($root,$now,$lock,$report);},'expired file rejected; no fallthrough');
    check(file_exists($request),'invalid request not consumed');unlock($lock);
} finally {
    unlock($lock);
    foreach(['config','logs'] as $dir) {foreach(glob($root.'/'.$dir.'/*')?:[] as $p) unlink($p);rmdir($root.'/'.$dir);}
    rmdir($root);
}
echo "PASS $checks private cron approval assertions (fixture only, no MySQL or Redsys)\n";
