<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/IntranetPendingNoticeDeliveryPolicy.php';

$checks=0;
$ok=static function(bool $state,string $message) use (&$checks):void {
    if (!$state) { fwrite(STDERR, 'FAIL '.$message.PHP_EOL); exit(1); }
    $checks++;
    echo 'PASS '.$message.PHP_EOL;
};
$denied=static function(callable $action,string $message) use ($ok):void {
    try { $action(); } catch (RuntimeException $e) {
        $ok(in_array((int)$e->getCode(),[409,422],true),$message);
        return;
    }
    $ok(false,$message);
};
$draft=[
    'student_status'=>'QUEUED','student_attempts'=>0,
    'secretaria_status'=>'WAIT_STUDENT','secretaria_attempts'=>0,
];
$denied(static fn()=>IntranetPendingNoticeDeliveryPolicy::claim($draft,'SECRETARIA'),
    'cannot send resguard before student');
$student=IntranetPendingNoticeDeliveryPolicy::claim($draft,'STUDENT');
$ok($student['student_status']==='CLAIMED','student claim committed before send');
$ok($student['student_attempts']===1,'one durable student attempt');
$denied(static fn()=>IntranetPendingNoticeDeliveryPolicy::claim($student,'STUDENT'),
    'claimed message cannot be claimed twice');
$ok(!IntranetPendingNoticeDeliveryPolicy::mayMarkWebNotified($student),
    'claimed status cannot update WEB flag');

$sent=IntranetPendingNoticeDeliveryPolicy::settle($student,'STUDENT',true);
$ok($sent['student_status']==='SENT','positive student SMTP acceptance');
$ok($sent['secretaria_status']==='QUEUED','resguard queued after student SMTP accepted');
$ok(IntranetPendingNoticeDeliveryPolicy::mayMarkWebNotified($sent),
    'student acceptance permits separate WEB flag projection');
$denied(static fn()=>IntranetPendingNoticeDeliveryPolicy::claim($sent,'STUDENT'),
    'accepted student cannot be resent');
$copy=IntranetPendingNoticeDeliveryPolicy::claim($sent,'SECRETARIA');
$ok($copy['secretaria_attempts']===1 && $copy['secretaria_status']==='CLAIMED',
    'resguard separately claimed once');
$copySent=IntranetPendingNoticeDeliveryPolicy::settle($copy,'SECRETARIA',true);
$ok($copySent['student_status']==='SENT' && $copySent['secretaria_status']==='SENT',
    'both recipients independently confirmed');
$denied(static fn()=>IntranetPendingNoticeDeliveryPolicy::claim($copySent,'SECRETARIA'),
    'resguard cannot be resent');

$ambiguous=IntranetPendingNoticeDeliveryPolicy::settle($student,'STUDENT',false);
$ok($ambiguous['student_status']==='REVIEW','uncertain SMTP needs review');
$ok($ambiguous['secretaria_status']==='WAIT_STUDENT','no resguard on uncertain student');
$ok(!IntranetPendingNoticeDeliveryPolicy::mayMarkWebNotified($ambiguous),
    'uncertain delivery never sets WEB flag');
$denied(static fn()=>IntranetPendingNoticeDeliveryPolicy::claim($ambiguous,'STUDENT'),
    'ambiguous SMTP cannot auto-retry');

$copyUnknown=IntranetPendingNoticeDeliveryPolicy::settle($copy,'SECRETARIA',false);
$ok($copyUnknown['student_status']==='SENT' && $copyUnknown['secretaria_status']==='REVIEW',
    'resguard failure does not change student delivery');
$ok(IntranetPendingNoticeDeliveryPolicy::mayMarkWebNotified($copyUnknown),
    'copy failure must not provoke student resend');
$denied(static fn()=>IntranetPendingNoticeDeliveryPolicy::claim($copyUnknown,'SECRETARIA'),
    'ambiguous copy cannot auto-retry');

$held=$draft; $held['student_status']='HOLD_PAYMENT_LINK';
$denied(static fn()=>IntranetPendingNoticeDeliveryPolicy::claim($held,'STUDENT'),
    'payment link missing: no SMTP');
$denied(static fn()=>IntranetPendingNoticeDeliveryPolicy::settle($draft,'STUDENT',true),
    'ack without claim denied');
$denied(static fn()=>IntranetPendingNoticeDeliveryPolicy::claim($draft,'BOTH'),
    'audience must be explicit');
echo $checks.' delivery-policy checks PASS'.PHP_EOL;
