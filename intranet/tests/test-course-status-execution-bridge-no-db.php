<?php
declare(strict_types=1);
// No database or live HTTP: this verifies the browser bridge contract only.
require __DIR__.'/../app/CourseStatusExecutionBridge.php';
function check(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
$settings=['SIF_ENV'=>'development','SIF_AEAT_ENABLED'=>'0','SIF_FISCAL_QR_ENABLED'=>'0',
    'SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV'=>'1','INTRA_COURSE_STATUS_EXECUTION_DEV'=>'0',
    'SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1',
    'SIF_INTERNAL_API_KEY_ID'=>'fixture','SIF_INTERNAL_API_SECRET'=>'fixture-secret',
    'INTRA_COURSE_STATUS_SIF_ROOT'=>'/unreadable-other-vhost'];
$old=[];foreach($settings as $k=>$v){$old[$k]=getenv($k);putenv($k.'='.$v);}
try {
    check(!CourseStatusExecutionBridge::configured(),'default OFF');
    check(CourseStatusExecutionBridge::missingRequirements()===['INTRA_COURSE_STATUS_EXECUTION_DEV=1'],'exact missing flag');
    putenv('INTRA_COURSE_STATUS_EXECUTION_DEV=1');
    check(CourseStatusExecutionBridge::configured(),'HMAC configuration independent of PAY filesystem');
    putenv('INTRA_COURSE_STATUS_SIF_ROOT');
    check(CourseStatusExecutionBridge::configured(),'no root key required');
    putenv('SIF_INTERNAL_API_SECRET');check(!CourseStatusExecutionBridge::configured(),'missing HMAC refused');
    putenv('SIF_INTERNAL_API_SECRET=fixture-secret');
    foreach ($settings as $k=>$v) {
        if (!in_array($k,['SIF_ENV','SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED','SIF_TRANSITIONAL_PAYMENT_PROJECTION_FENCE_DEV',
            'SIF_REDSYS_COURSE_CUTOVER_ENABLED','SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'],true)) continue;
        putenv($k.'=invalid');check(!CourseStatusExecutionBridge::configured(),'gate refused '.$k);putenv($k.'='.$v);
    }
    $src=file_get_contents(__DIR__.'/../app/CourseStatusExecutionBridge.php');
    check(!str_contains($src,'CourseStatusCentralConnection')&&!str_contains($src,'SIF_ROOT')&&!str_contains($src,'new PDO'),'no old owner');
    check(strpos($src,'IntranetCourseStateCommand::authorize')<strpos($src,'$pay->run'),'browser ACL/CSRF before command');
    check(str_contains($src,'Cur010IntranetEconomicPort::readiness')&&str_contains($src,'session_write_close()'),'economic readiness and session release');
    check(str_contains($src,'IntranetCourseStateManager::withSignedPaymentClient')&&str_contains($src,'Cur010IntranetBatchOwner'),'academic coordinator remains INTRA');
    check(!str_contains($src,'courseStatusRemote')&&!str_contains($src,"'action'=>'execute'"),'no whole remote browser command');
    echo "CUR010 HMAC browser bridge contract PASS (no DB or HTTP)\n";
} finally {foreach($old as $k=>$v)putenv($v===false?$k:$k.'='.$v);}
