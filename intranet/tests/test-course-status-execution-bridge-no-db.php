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
    check(str_contains($src,'SifInternalApiClient::forCourseStatus()'),'CUR010 scoped client');
    // No network: inspect the actual scope and validate its private envelope boundary.
    $badKeys=['SIF_INTERNAL_API_URL','SIF_PAYMENT_API_URL','SIF_RECTIFICATION_API_URL','SIF_ENROLLMENT_CANCELLATION_API_URL','SIF_STUDENT_ECONOMIC_API_URL'];
    foreach($badKeys as $k){$old[$k]=getenv($k);putenv($k.'=http://unrelated.invalid/wrong');}
    $client=SifInternalApiClient::forCourseStatus();$ref=new ReflectionClass($client);
    $get=static fn(string $p)=>$ref->getProperty($p)->getValue($client);
    check($get('cancellationUrl')==='https://pay-dev.prisma.cat/api/enrollment-cancellations/manage.php','UC006 canonical URL, not query fallback');
    check($get('studentEconomicsUrl')==='https://pay-dev.prisma.cat/api/students/economics.php','scoped read URL');
    $scope=$ref->getMethod('assertScopedRequest');
    foreach ([
        ['/api/courses/course-status.php',['action'=>'readiness']],
        ['/api/courses/course-status.php',['action'=>'edition_ack']],
        ['/api/enrollment-cancellations/manage.php',['action'=>'course_cancellation_child']],
        ['/api/enrollment-cancellations/manage.php',['action'=>'execute']],
        ['/api/students/economics.php',['action'=>'payment_method_search','enrollment_ids'=>[1]]],
        ['/api/redsys/payment-link/block.php',['action'=>'block_original_course_link','source_type'=>'CURS','reason_code'=>'WITHDRAWAL']],
    ] as [$path,$payload]) $scope->invoke($client,'https://pay-dev.prisma.cat'.$path,$path,$payload);
    foreach ([
        ['/api/factures/query.php',['action'=>'query'],'https://pay-dev.prisma.cat'],
        ['/api/courses/course-status.php',['action'=>'execute'],'https://pay-dev.prisma.cat'],
        ['/api/students/economics.php',['action'=>'payment_method_search','enrollment_ids'=>[1,2]],'https://pay-dev.prisma.cat'],
        ['/api/enrollment-cancellations/manage.php',['action'=>'specialist_preview'],'https://pay-dev.prisma.cat'],
        ['/api/courses/course-status.php',['action'=>'readiness'],'https://pay.prisma.cat'],
    ] as [$path,$payload,$origin]) {
        $blocked=false;try {$scope->invoke($client,$origin.$path,$path,$payload);}catch(RuntimeException $e){$blocked=$e->getCode()===403;}
        check($blocked,'out-of-scope operation rejected');
    }
    putenv('SIF_ENV=production');$blocked=false;
    try{SifInternalApiClient::forCourseStatus();}catch(RuntimeException){$blocked=true;}
    check($blocked,'production construction rejected');putenv('SIF_ENV=development');
    echo "CUR010 HMAC browser bridge and scoped transport contract PASS (no DB or HTTP)\n";
} finally {foreach($old as $k=>$v)putenv($v===false?$k:$k.'='.$v);}
