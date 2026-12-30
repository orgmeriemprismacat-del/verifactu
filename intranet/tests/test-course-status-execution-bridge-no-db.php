<?php
declare(strict_types=1);
// No database or live HTTP: this verifies the browser bridge contract only.
require __DIR__.'/../app/CourseStatusExecutionBridge.php';
require __DIR__.'/../app/IntranetCourseStateManager.php';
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
    check(strpos($src,'::canonicalEdition($web')<strpos($src,'$scope=[\'edition_id\''),'canonical WEB edition before any lock');
    $input=['any'=>'2027','mes'=>'01','curs'=>'aco'];$actual=['ANY'=>2027,'MES'=>'01','CURS'=>'ACO'];
    check(IntranetCourseStateManager::canonicalEditionRow($input,[$actual])===['any'=>'2027','mes'=>'01','curs'=>'ACO'],'original DB spelling recovered');
    check(IntranetCourseStateManager::canonicalEditionRow($input,[array_replace($actual,['CURS'=>'Aco'])])['curs']==='Aco','never rewrite stored spelling');
    foreach ([[],[$actual,$actual],[array_replace($actual,['CURS'=>'XYZ'])],[array_replace($actual,['MES'=>'02'])]] as $rows) {
        try {IntranetCourseStateManager::canonicalEditionRow($input,$rows);throw new LogicException('ambiguous edition accepted');}
        catch(RuntimeException $e){check($e->getMessage()==='CUR010_EDITION_IDENTITY_UNVERIFIED','unknown/ambiguous edition refused');}
    }
    Cur010CommandDiagnostics::actor('operator');
    check(Cur010CommandDiagnostics::developerDiagnostic(new DomainException('CUR010_ROOT_IDENTITY_UNVERIFIED',409),str_repeat('a',16))===[],'ordinary operator never receives Developer diagnostic');
    Cur010CommandDiagnostics::actor('meriem_developer');
    $d=Cur010CommandDiagnostics::developerDiagnostic(new DomainException('CUR010_ROOT_IDENTITY_UNVERIFIED',409),str_repeat('a',16));
    check($d['developer_diagnostic']['reason']==='CUR010_ROOT_IDENTITY_UNVERIFIED','Developer sees safe outer exception reason');
    $port=file_get_contents(__DIR__.'/../app/Cur010IntranetEconomicPort.php');
    check(str_contains($port,"stage('ROOT_INGRESS')")&&str_contains($port,"'CUR010_ORIGINAL_ROOT_MISSING',409,$"."e"),'reject foreign root reference before mutation');
    check(!str_contains(substr($port,strpos($port,'public function admitted()'),strpos($port,'public function cancellation(')-strpos($port,'public function admitted()')),"$"."this->call("),'local transaction guard does not send HMAC');

    // No network: inspect the actual scope and validate its private envelope boundary.
    $badKeys=['SIF_INTERNAL_API_URL','SIF_PAYMENT_API_URL','SIF_RECTIFICATION_API_URL','SIF_ENROLLMENT_CANCELLATION_API_URL','SIF_STUDENT_ECONOMIC_API_URL'];
    foreach($badKeys as $k){$old[$k]=getenv($k);putenv($k.'=http://unrelated.invalid/wrong');}
    $client=SifInternalApiClient::forCourseStatus();$ref=new ReflectionClass($client);
    $get=static fn(string $p)=>$ref->getProperty($p)->getValue($client);
    check($get('cancellationUrl')==='https://pay-dev.prisma.cat/api/enrollment-cancellations/manage.php','UC006 canonical URL, not query fallback');
    check($get('studentEconomicsUrl')==='https://pay-dev.prisma.cat/api/students/economics.php','scoped read URL');
    $scope=$ref->getMethod('assertScopedRequest');
    foreach ([
        ['/api/courses/course-status.php',['action'=>'readiness','server'=>'test-server']],
        ['/api/courses/course-status.php',['action'=>'cancellation_readiness','server'=>'test-server']],
        ['/api/courses/course-status.php',['action'=>'admission_readiness','scope'=>['edition_id'=>'2027:01:ACO','request_id'=>str_repeat('a',32),'actor'=>'operator'],'lease'=>['server'=>'test-server','connection'=>'42'],'args'=>[]]],
        ['/api/courses/course-status.php',['action'=>'edition_ack']],
        ['/api/enrollment-cancellations/manage.php',['action'=>'course_cancellation_child']],
        ['/api/enrollment-cancellations/manage.php',['action'=>'execute']],
        ['/api/students/economics.php',['action'=>'payment_method_search','enrollment_ids'=>[1]]],
        ['/api/students/economics.php',['action'=>'payment_method_search','context'=>'CUR010','method'=>'AL012_ALL','after'=>0,'enrollment_ids'=>[1]]],
        ['/api/enrollment-cancellations/manage.php',['action'=>'link_block','source_type'=>'CURS','reason_code'=>'WITHDRAWAL','cur010_context'=>[]]],
    ] as [$path,$payload]) $scope->invoke($client,'https://pay-dev.prisma.cat'.$path,$path,$payload);
    foreach ([
        ['/api/redsys/payment-link/block.php',['action'=>'block_original_course_link','source_type'=>'CURS','reason_code'=>'WITHDRAWAL'],'https://pay-dev.prisma.cat'],
        ['/api/enrollment-cancellations/manage.php',['action'=>'link_block','source_type'=>'CURS','reason_code'=>'WITHDRAWAL'],'https://pay-dev.prisma.cat'],
        ['/api/factures/query.php',['action'=>'query'],'https://pay-dev.prisma.cat'],
        ['/api/courses/course-status.php',['action'=>'execute'],'https://pay-dev.prisma.cat'],
        ['/api/students/economics.php',['action'=>'payment_method_search','enrollment_ids'=>[1,2]],'https://pay-dev.prisma.cat'],
        ['/api/students/economics.php',['action'=>'payment_method_search','context'=>'CUR010','method'=>'AL012_ALL','after'=>0,'enrollment_ids'=>[1,2]],'https://pay-dev.prisma.cat'],
        ['/api/students/economics.php',['action'=>'payment_method_search','context'=>'AL-012','method'=>'AL012_ALL','after'=>0,'enrollment_ids'=>[1]],'https://pay-dev.prisma.cat'],
        ['/api/students/economics.php',['action'=>'payment_method_search','context'=>'CUR010','method'=>'TPV','after'=>0,'enrollment_ids'=>[1]],'https://pay-dev.prisma.cat'],
        ['/api/enrollment-cancellations/manage.php',['action'=>'specialist_preview'],'https://pay-dev.prisma.cat'],
        ['/api/courses/course-status.php',['action'=>'readiness'],'https://pay.prisma.cat'],
        ['/api/courses/course-status.php',['action'=>'cancellation_readiness'],'https://pay.prisma.cat'],
        ['/api/courses/course-status.php',['action'=>'admission_readiness'],'https://pay.prisma.cat'],
    ] as [$path,$payload,$origin]) {
        $blocked=false;try {$scope->invoke($client,$origin.$path,$path,$payload);}catch(RuntimeException $e){$blocked=$e->getCode()===403;}
        check($blocked,'out-of-scope operation rejected');
    }
    // The historical regression was rejected locally, before any HTTP request.
    $blocked=false;
    try {$client->searchEnrollmentPaymentMethods('operator',[],'TPV',0,[1],true);}
    catch(RuntimeException $e){$blocked=$e->getCode()===403;}
    check($blocked,'CUR010 rejects the Consulta alumne action at the real transport boundary');
    $reader=file_get_contents(__DIR__.'/../app/IntranetEnrollmentPaymentReader.php');
    check(str_contains($reader,'[$id], $scopedClient === null)'),'the one-enrollment caller chooses the supplied scope');
    check(str_contains($reader,'$client->withdrawalPaymentMethods($actor,$roles,$id)'),'independent AL012 transport preserved');
    $search=$ref->getMethod('searchEnrollmentPaymentMethods');
    $lines=file($search->getFileName());
    $method=implode('',array_slice($lines,$search->getStartLine()-1,$search->getEndLine()-$search->getStartLine()+1));
    check(!str_contains($method,'$withdrawal'),'no undefined context variable in canonical search');
    // Real client allowlist must also accept every literal action used by the INTRA port/owner.
    foreach (['Cur010IntranetEconomicPort.php','Cur010IntranetBatchOwner.php'] as $file) {
        $code=file_get_contents(__DIR__.'/../app/'.$file);
        preg_match_all("/->call\\('([a-z_]+)'/",$code,$matches);
        foreach (array_unique($matches[1]) as $action)
            $scope->invoke($client,'https://pay-dev.prisma.cat/api/courses/course-status.php','/api/courses/course-status.php',['action'=>$action]);
    }
    $response=new ReflectionMethod(Cur010IntranetEconomicPort::class,'cancellationResponse');
    check($response->invoke(null,['ok'=>true,'_http_status'=>200,'result'=>['ready'=>true,'diagnostic'=>'RUNTIME_READY']],'meriem_developer')['ready']===true,'current PAY readiness accepted');
    $markerMissing=$response->invoke(null,['ok'=>true,'_http_status'=>200,'result'=>['ready'=>false,'diagnostic'=>'CUR010_WEB_TABLE_MISSING_INTRA_CUR010_EDITION_ADMISSION']],'meriem_developer');
    check($markerMissing['ready']===false&&str_contains($markerMissing['diagnostic'],'intra_cur010_edition_admission'),'specific physical blocker visible');
    $oldProtocol=$response->invoke(null,['ok'=>true,'_http_status'=>200,'result'=>['qualified'=>false]],'meriem_developer');
    check($oldProtocol['ready']===false&&str_contains($oldProtocol['diagnostic'],'contracte antic'),'old PAY contract explicitly identified');
    $denied=$response->invoke(null,['ok'=>false,'_http_status'=>403,'code'=>'CUR010_PAY_ACL','secret'=>'not for display'],'meriem_developer');
    check($denied['ready']===false&&str_contains($denied['diagnostic'],'HTTP 403')&&!str_contains($denied['diagnostic'],'not for display'),'safe upstream reason');
    putenv('SIF_ENV=production');$blocked=false;
    try{SifInternalApiClient::forCourseStatus();}catch(RuntimeException){$blocked=true;}
    check($blocked,'production construction rejected');putenv('SIF_ENV=development');
    echo "CUR010 HMAC browser bridge and scoped transport contract PASS (no DB or HTTP)\n";
} finally {foreach($old as $k=>$v)putenv($v===false?$k:$k.'='.$v);}
