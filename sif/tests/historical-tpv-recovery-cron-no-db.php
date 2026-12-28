<?php
declare(strict_types=1);
require __DIR__.'/../src/Service/HistoricalTpvRecoveryCron.php';
use Prisma\Sif\Service\HistoricalTpvRecoveryCron as C;
function check(bool $ok):void {if(!$ok)throw new RuntimeException('check failed');}
function rejects(callable $f):void {try{$f();}catch(RuntimeException){return;}throw new RuntimeException('expected rejection');}
$token=str_repeat('a',64);
$http=['REQUEST_METHOD'=>'GET','HTTPS'=>'on','HTTP_HOST'=>'pay-dev.prisma.cat','QUERY_STRING'=>'',
    'REQUEST_URI'=>'/maintenance/historical-tpv-recovery/'.$token];
check(C::tokenFromHttp($http)===$token);
$direct=array_replace($http,['REQUEST_URI'=>'/maintenance/historical-tpv-recovery-'.$token.'.php']);
check(C::tokenFromHttp($direct)===$token);
check(C::tokenFromHttp(array_replace($direct,['REQUEST_METHOD'=>'HEAD']))===null);
check(C::tokenFromHttp(array_replace($direct,['HTTP_HOST'=>'pay-pre.prisma.cat']))===null);
check(C::tokenFromHttp(array_replace($direct,['HTTPS'=>'off']))===null);
check(C::tokenFromHttp(array_replace($direct,['QUERY_STRING'=>'foo=bar']))===null);
check(C::tokenFromHttp(array_replace($direct,['REQUEST_URI'=>'/maintenance/historical-tpv-recovery-cron.php']))===null);

foreach (['REQUEST_METHOD'=>'POST','HTTPS'=>'off','HTTP_HOST'=>'pay.prisma.cat','QUERY_STRING'=>'batch=100',
    'REQUEST_URI'=>'/maintenance/historical-tpv-recovery.php'] as $k=>$v)
    check(C::tokenFromHttp(array_replace($http,[$k=>$v]))===null);
$now=time();
$job=['job_id'=>'preview-001','token'=>$token,'action'=>'PREVIEW','expires_at'=>gmdate('Y-m-d\TH:i:s\Z',$now+900)];
check(C::validate($job,$token,$now)['list']&&!C::validate($job,$token,$now)['rectified']);
check(C::validate(array_replace($job,['action'=>'PREVIEW_RECTIFIED']),$token,$now)['rectified']);
rejects(fn()=>C::validate($job,str_repeat('b',64),$now));
rejects(fn()=>C::validate($job,$token,$now+901));
rejects(fn()=>C::validate(array_replace($job,['job_id'=>'../../foo']),$token,$now));
rejects(fn()=>C::validate($job+['manifest_sha256'=>$token],$token,$now));
$a=array_replace($job,['job_id'=>'apply-0001','action'=>'APPLY','manifest_sha256'=>str_repeat('c',64),'maintenance_confirmed'=>true,'batch'=>10,'continue_batches'=>true]);
check(C::validate($a,$token,$now)['batch']===10);
rejects(fn()=>C::validate(array_replace($a,['batch'=>101]),$token,$now));
rejects(fn()=>C::validate(array_replace($a,['maintenance_confirmed'=>false]),$token,$now));
rejects(fn()=>C::validate(array_replace($a,['manifest_sha256'=>'abc']),$token,$now));
$dir=sys_get_temp_dir().'/tpv-cron-'.bin2hex(random_bytes(8));mkdir($dir,0700);
try{
  $calls=0;
  $run=function($apply,$batch,$list,$out)use(&$calls):int{$calls++;$out(['test'=>'runner invocation']);return 0;};
  check(C::tick($dir,$token,$run)===404&&$calls===0);
  file_put_contents($dir.'/request.json',json_encode($job));
  check(C::tick($dir,str_repeat('b',64),$run)===404&&$calls===0&&is_file($dir.'/request.json'));
  check(C::tick($dir,$token,$run)===204&&$calls===1);
  check(!file_exists($dir.'/request.json')&&is_file($dir.'/preview-001.claimed.json'));
  check(str_contains(file_get_contents($dir.'/preview-001.jsonl'),'"status":"FINISHED"'));
  file_put_contents($dir.'/request.json',json_encode($job));
  check(C::tick($dir,$token,$run)===404&&$calls===1);
  file_put_contents($dir.'/request.json',json_encode($a));
  check(C::tick($dir,$token,fn()=>throw new RuntimeException('interrupted'))===500);
  check(is_file($dir.'/apply-0001.claimed.json')&&!file_exists($dir.'/request.json'));
  check(!str_contains(file_get_contents($dir.'/apply-0001.jsonl'),'"status":"FINISHED"'));
  check(C::tick($dir,$token,$run)===404&&$calls===1);
  $a['job_id']='apply-0002';
  file_put_contents($dir.'/request.json',json_encode($a));
  $nextHash=str_repeat('d',64);
  check(C::tick($dir,$token,function($hash,$batch,$list,$out)use($a,$nextHash):int{
    check($hash===$a['manifest_sha256']&&$batch===10&&!$list);
    $out(['ok'=>true,'mode'=>'APPLY','remaining_in_manifest'=>2,'committed'=>10,'next_sha256'=>$nextHash]);
    return 0;
  })===204);
  $next=json_decode(file_get_contents($dir.'/request.json'),true);
  check($next['manifest_sha256']===$nextHash&&$next['expires_at']===$a['expires_at']&&$next['job_id']!==$a['job_id']);
  check(C::tick($dir,$token,function($hash,$batch,$list,$out)use($nextHash):int{
    check($hash===$nextHash);$out(['ok'=>true,'mode'=>'APPLY','remaining_in_manifest'=>0,'committed'=>2]);return 0;
  })===204&&!file_exists($dir.'/request.json'));
  $a['job_id']='apply-rect-0001';$a['action']='APPLY_RECTIFIED';
  file_put_contents($dir.'/request.json',json_encode($a));
  check(C::tick($dir,$token,function($hash,$batch,$list,$out,$rectified)use($nextHash):int{
    check($rectified&&!$list);$out(['ok'=>true,'mode'=>'APPLY','remaining_in_manifest'=>2,'committed'=>10,'next_sha256'=>$nextHash]);return 0;
  })===204);
  $next=json_decode(file_get_contents($dir.'/request.json'),true);
  check($next['action']==='APPLY_RECTIFIED'&&$next['manifest_sha256']===$nextHash);
}finally{foreach(glob($dir.'/*') as $f)unlink($f);rmdir($dir);}
echo "PASS historical TPV HTTPS path, request validation, private report, one-shot consumption and interrupted job\n";

