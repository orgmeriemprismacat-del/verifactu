<?php
declare(strict_types=1);
/** Pure QA and producer-drift checks; no PDO connection, no SMTP. */
require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaDeliveryPolicy.php';
require_once dirname(__DIR__) . '/app/IntranetPendingNoticeOutboxPolicy.php';
require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaWorker.php';

function demoDraft(array $replace=[]): array
{
    return array_replace_recursive([
        'id_insc'=>123,
        'source'=>'LEGACY_PENDING_COURSE_WEB',
        'email_sent'=>false,
        'recipient'=>'alumne@example.org',
        'course'=>'ABC',
        'edition_year'=>'2026',
        'edition_month'=>'12',
        'mail_ready'=>true,
        'payment'=>[
            'status'=>'COVERED',
            'requires_staff_review'=>false,
            'append_payment_instructions'=>false
        ],
    ],$replace);
}
$checks=0;
$pass=static function(bool $valid,string $name) use (&$checks): void {
    if (!$valid) { fwrite(STDERR,'FAIL '.$name.PHP_EOL); exit(1); }
    ++$checks; echo 'PASS '.$name.PHP_EOL;
};
$reject=static function(callable $fn,string $name) use ($pass):void {
    try { $fn(); }
    catch (RuntimeException $e) {
        $pass(in_array((int)$e->getCode(),[409,422],true),$name);
        return;
    }
    $pass(false,$name);
};
$draft=demoDraft();
$plan=IntranetPendingNoticeOutboxPolicy::plan($draft);
$job=[
    'ID_INSC'=>$plan['id_insc'],
    'COURSE_CODE'=>$plan['course_code'],
    'EDITION_YEAR'=>$plan['edition_year'],
    'EDITION_MONTH'=>$plan['edition_month'],
    'RECIPIENT_SHA256'=>$plan['recipient_sha256'],
    'IDEMPOTENCY_KEY'=>$plan['idempotency_key'],
];
IntranetPendingNoticeQaWorker::assertCurrentDraft($job,$draft);
$pass(true,'same WEB intent accepted before QA');
$reject(static fn()=>IntranetPendingNoticeQaWorker::assertCurrentDraft($job,
    demoDraft(['recipient'=>'nou@example.org'])),'changed recipient blocks send');
$reject(static fn()=>IntranetPendingNoticeQaWorker::assertCurrentDraft($job,
    demoDraft(['course'=>'DEF'])),'course drift blocks send');
$reject(static fn()=>IntranetPendingNoticeQaWorker::assertCurrentDraft($job,
    demoDraft(['edition_month'=>'11'])),'edition drift blocks send');
$reject(static fn()=>IntranetPendingNoticeQaWorker::assertCurrentDraft($job,
    demoDraft(['id_insc'=>124])),'inscription drift blocks send');
$reject(static fn()=>IntranetPendingNoticeQaWorker::assertCurrentDraft($job,
    demoDraft(['mail_ready'=>false,'payment'=>[
        'status'=>'PENDING','append_payment_instructions'=>true]])),
    'newly unpaid student cannot receive automatic email');
$reject(static fn()=>IntranetPendingNoticeQaWorker::assertCurrentDraft($job,
    demoDraft(['mail_ready'=>false,'payment'=>[
        'status'=>'REVIEW','requires_staff_review'=>true]])),
    'economic review blocks QA sending');
$broken=$job; $broken['IDEMPOTENCY_KEY']=str_repeat('a',64);
$reject(static fn()=>IntranetPendingNoticeQaWorker::assertCurrentDraft($broken,$draft),
    'outbox key mismatch blocks QA sending');

$state=[
    'student_status'=>'QUEUED', 'student_attempts'=>0,
    'secretaria_status'=>'WAIT_STUDENT','secretaria_attempts'=>0,
];
$reject(static fn()=>IntranetPendingNoticeQaDeliveryPolicy::claim($state,'SECRETARIA'),
    'QA copy must wait for QA student message');
$claimed=IntranetPendingNoticeQaDeliveryPolicy::claim($state,'STUDENT');
$pass($claimed['student_status']==='CLAIMED' && $claimed['student_attempts']===1,
    'QA student claim persisted before SMTP');
$reject(static fn()=>IntranetPendingNoticeQaDeliveryPolicy::claim($claimed,'STUDENT'),
    'QA student cannot be claimed twice');
$passed=IntranetPendingNoticeQaDeliveryPolicy::complete($claimed,'STUDENT',true);
$pass($passed['student_status']==='QA_SENT' &&
    $passed['secretaria_status']==='QA_QUEUED','QA receipt queues only QA copy');
$pass(!IntranetPendingNoticeQaDeliveryPolicy::mayMarkWebNotified($passed),
    'QA receipt never marks real WEB notification');
$copyClaim=IntranetPendingNoticeQaDeliveryPolicy::claim($passed,'SECRETARIA');
$pass($copyClaim['secretaria_status']==='QA_CLAIMED' &&
    $copyClaim['secretaria_attempts']===1,'separate QA Secretaria claim');
$copyDone=IntranetPendingNoticeQaDeliveryPolicy::complete($copyClaim,'SECRETARIA',true);
$pass($copyDone['secretaria_status']==='QA_SENT','QA Secretaria delivered');
$pass(!IntranetPendingNoticeQaDeliveryPolicy::mayMarkWebNotified($copyDone),
    'two QA receipts do not count as real mail');
$reject(static fn()=>IntranetPendingNoticeQaDeliveryPolicy::claim($copyDone,'SECRETARIA'),
    'QA copy cannot be sent twice');
$failed=IntranetPendingNoticeQaDeliveryPolicy::complete($claimed,'STUDENT',false);
$pass($failed['student_status']==='REVIEW' &&
    $failed['secretaria_status']==='WAIT_STUDENT',
    'uncertain student SMTP goes to review, copy withheld');
$reject(static fn()=>IntranetPendingNoticeQaDeliveryPolicy::claim($failed,'STUDENT'),
    'SMTP ambiguity never automatically retried');
$copyFailed=IntranetPendingNoticeQaDeliveryPolicy::complete($copyClaim,'SECRETARIA',false);
$pass($copyFailed['student_status']==='QA_SENT' &&
    $copyFailed['secretaria_status']==='REVIEW',
    'uncertain QA copy does not roll back student receipt');
$reject(static fn()=>IntranetPendingNoticeQaDeliveryPolicy::claim($copyFailed,'SECRETARIA'),
    'copy ambiguity never automatically retried');
$reject(static fn()=>IntranetPendingNoticeQaDeliveryPolicy::claim($state,'BOTH'),
    'unknown audience rejected');
echo $checks.' QA lifecycle checks PASS'.PHP_EOL;
