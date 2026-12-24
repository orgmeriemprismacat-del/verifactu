<?php
declare(strict_types=1);
// Explicitly keep the disabled regression inert even if invoked from a
// developer shell with qualified cutover environment variables set.
putenv('SIF_NOVICE_SECRETARY_DECISION_ENABLED=0');
putenv('SIF_NOVICE_SECRETARY_CUTOVER_QUALIFIED=0');
$passes=0;
ob_start();
foreach (['GET','POST','PUT'] as $method) {
    $_SERVER['REQUEST_METHOD']=$method;
    $_POST=['idInsc'=>'880','verificat'=>'1','requestId'=>'disabled-test'];
    $_SESSION=['uc111_test_sentinel'=>'unchanged'];
    http_response_code(200);
    ob_start();
    include dirname(__DIR__) . '/app/ajax/alumnes/sendMsgValidatProfessorNovell.php';
    $response=json_decode((string) ob_get_clean(),true);
    if (http_response_code()!==503
        || ($response['error_code']??'')!=='UC111_SECRETARY_CUTOVER_PENDING'
        || ($response['mutation_performed']??true)!==false
        || ($response['notification_queued']??true)!==false
        || $_SESSION!==['uc111_test_sentinel'=>'unchanged']
        || session_status()===PHP_SESSION_ACTIVE
    ) throw new RuntimeException('Disabled handler contract failed: '.$method);
    echo "PASS: {$method} blocked before dependencies/session\n"; ++$passes;
}
ob_end_flush();
echo "UC111 disabled secretary handler: {$passes} PASS / 0 FAIL; no DB/SMTP/SIF\n";
