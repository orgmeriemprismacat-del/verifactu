<?php
declare(strict_types=1);
require __DIR__.'/../src/Service/InvoicePaymentLinkDiagnostic.php';
require __DIR__.'/../src/Service/PostPaymentCronResultRecorder.php';

use Prisma\Sif\Service\InvoicePaymentLinkDiagnostic as D;
use Prisma\Sif\Service\PostPaymentCronResultRecorder as Recorder;

function check(bool $ok,string $label):void{
    if(!$ok)throw new RuntimeException($label);
    echo "PASS $label\n";
}
$d=D::waiting('NOT_CREATED_REVIEW')+['count'=>3];
$observed=['environment'=>'development','status'=>'SUCCEEDED','finished_at_utc'=>'2026-12-30T10:09:01Z',
    'worker_result'=>['selected'=>3,'pending'=>3,'wait_settlement'=>3,'link_waits'=>[$d]]];
$expected=['observed_at_utc'=>'2026-12-30T10:09:01Z','wait_settlement'=>3,'link_waits'=>[$d]];
check(D::lastSettlementWait($observed,null)===$expected,'real latest wait retained');
$idle=['environment'=>'development','status'=>'SUCCEEDED','finished_at_utc'=>'2026-12-30T10:10:01Z',
    'worker_result'=>['selected'=>0,'pending'=>3,'wait_settlement'=>0,'deferred'=>3]];
check(D::lastSettlementWait($idle,$observed)===$expected,'zero-selection deferred batch retains dated observation');
check($idle['worker_result']['wait_settlement']===0&&!isset($idle['worker_result']['link_waits']),'no historical counts substituted for current run');
$started=['environment'=>'development','status'=>'STARTED','started_at_utc'=>'2026-12-30T10:10:00Z'];
check(D::lastSettlementWait($started,$observed)===$expected,'STARTED marker preserves prior result');
check(D::lastSettlementWait($idle,$started+['last_settlement_wait'=>$expected])===$expected,'history survives STARTED replacement');
$next=$observed;$next['finished_at_utc']='2026-12-30T10:11:01Z';$next['worker_result']['link_waits']=[D::waiting('NOT_CREATED')+['count'=>3]];
check(D::lastSettlementWait($next,$idle+['last_settlement_wait'=>$expected])['observed_at_utc']===$next['finished_at_utc'],'new attempt replaces old diagnosis');
$drain=$idle;$drain['worker_result']['pending']=0;
check(D::lastSettlementWait($drain,$observed)===null,'empty queue clears history');
$selected=$idle;$selected['worker_result']['selected']=3;
check(D::lastSettlementWait($selected,$observed)===null,'new nonempty run with no wait clears old diagnosis');
$other=$idle;$other['environment']='production';
check(D::lastSettlementWait($other,$observed)===null,'no cross-environment history');
$old=$observed;$old['finished_at_utc']='2026-12-28T10:09:01Z';
check(D::lastSettlementWait($idle,$old)===null,'historical evidence older than 24h expires');
$future=$observed;$future['finished_at_utc']='2026-12-30T10:11:01Z';
check(D::lastSettlementWait($idle,$future)===null,'future observation rejected');
$bad=$observed;$bad['finished_at_utc']='2026-02-31T10:09:01Z';
check(D::lastSettlementWait($idle,$bad)===null,'invalid calendar date rejected');
$bad=$expected;$bad['secret']='raw-token';$bad['link_waits'][0]['recipient']='private';
check(D::lastSettlementWait($idle,$started+['last_settlement_wait'=>$bad])===$expected,'old arbitrary payload discarded');
$bad=$expected;$bad['link_waits'][0]['source']='/private/path.php';
$last=D::lastSettlementWait($idle,$started+['last_settlement_wait'=>$bad]);
check($last['link_waits']===[D::waiting('DIAGNOSTIC_MISSING')+['count'=>3]],'malformed old evidence cannot invent cause');

// Exercise the actual fixed private report writer with temporary paths only.
$root=sys_get_temp_dir().'/uc004-wait-history-'.bin2hex(random_bytes(8));
mkdir($root,0700);mkdir($root.'/private',0700);
try{
    $store=new ReflectionMethod(Recorder::class,'store');
    $role='MANUAL_INVOICE_SMTP_QA';
    $path=$root.'/private/logs/manual-invoice-mail-last.json';
    check($store->invoke(null,$root,$role,$observed),'observed report written');
    check($store->invoke(null,$root,$role,$started),'STARTED atomically written');
    $report=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
    check($report['status']==='STARTED'&&$report['last_settlement_wait']===$expected,'actual STARTED file preserves wait');
    check($store->invoke(null,$root,$role,$idle),'idle report written');
    $report=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
    check($report['worker_result']===$idle['worker_result']&&$report['last_settlement_wait']===$expected,'actual idle report has separate historical observation');
    check($store->invoke(null,$root,$role,$drain),'drained report written');
    $report=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
    check(!isset($report['last_settlement_wait']),'writer removes stale history on drain');
}finally{
    if(is_file($path))unlink($path);
    if(is_dir($root.'/private/logs'))rmdir($root.'/private/logs');
    rmdir($root.'/private');rmdir($root);
}
echo "UC004 cron historical wait diagnostics: PASS\n";
