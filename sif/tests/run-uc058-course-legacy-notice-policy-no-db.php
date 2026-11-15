<?php

declare(strict_types=1);

/** Pure original-TPV role/template verification, no DB/SMTP or Redsys. */
if (PHP_SAPI !== 'cli' || count($argv)!==1) exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\CourseLegacyNoticePolicy as Policy;
use Prisma\Sif\Exception\SifException;

$passed=0;
$assert=static function (bool $condition,string $label) use (&$passed): void {
    if (!$condition) throw new RuntimeException('FAIL: '.$label);
    ++$passed;
    echo 'PASS '.$label."\n";
};
$denied=Policy::forDenied();
$approved=Policy::forAccepted(
    ['inscription'=>['INSC CURS'=>'1','CORREU'=>'alumne@example.test']],
    ['payment_status'=>'PAID','remaining_after'=>'0.00']
);
$assert(count(Policy::codes())===7,'seven independent old-system template identities');
$assert(count($approved)===3
    && $approved===['COURSE_TPV_GESTIO','COURSE_TPV_SUPORT','COURSE_TPV_RESGUARD'],
    'three extra accepted-payment notices, not a duplicate of buyer fiscal mail');
$assert(count($denied)===3
    && $denied===['COURSE_TPV_DENEGAT_GESTIO','COURSE_TPV_DENEGAT_RESGUARD',
        'COURSE_TPV_DENEGAT_COMPRADOR'],
    'three distinct declined-attempt notices');
$morosity=Policy::forAccepted(
    ['inscription'=>['INSC CURS'=>'M']],
    ['payment_status'=>'PAID','remaining_after'=>'0.00']
);
$assert(in_array('COURSE_TPV_MOROSITAT',$morosity,true) && count($morosity)===4,
    'morosity mail only on frozen fully cleared debt');
$assert(count(Policy::forAccepted(
    ['inscription'=>['INSC CURS'=>'M']],
    ['payment_status'=>'PARTIALLY_PAID','remaining_after'=>'10.00']
))===3,'partly unpaid morosity does not notify Secretaria');
$assert(Policy::recipient('COURSE_TPV_RESGUARD',[])===
    ['type'=>'RESGUARD','email'=>'resguard.gestio@formacio.prisma.cat'],
    'internal resguard address matches original');
$assert(Policy::recipient('COURSE_TPV_SUPORT',[])===
    ['type'=>'SUPORT','email'=>'suport.informatic@prisma.cat'],
    'Support copy matches original');
$assert(Policy::recipient('COURSE_TPV_DENEGAT_COMPRADOR',
    ['inscription'=>['CORREU'=>'  Alumne@Example.Test ']])===
    ['type'=>'COMPRADOR','email'=>'alumne@example.test'],
    'denied buyer uses the frozen academic email, no mutable fallback');
$assert(Policy::eventFor('COURSE_TPV_MOROSITAT')==='ACCEPTED'
    && Policy::eventFor('COURSE_TPV_DENEGAT_GESTIO')==='DENIED',
    'decline never becomes a confirmed payment');
$assert(Policy::key('COURSE_TPV_GESTIO','123456789012')
    !== Policy::key('COURSE_TPV_RESGUARD','123456789012'),
    'idempotency keys differ by role, not only order');
$assert(Policy::webRuntimeQaCompatible(false,false,'qa@example.test'),
    'PAY without WEB mail settings still uses existing SIF QA policy');
$assert(Policy::webRuntimeQaCompatible('redirect','QA@EXAMPLE.TEST','qa@example.test'),
    'WEB redirect mode and same QA inbox are compatible');
$assert(!Policy::webRuntimeQaCompatible('mock','qa@example.test','qa@example.test')
    && !Policy::webRuntimeQaCompatible('sink','qa@example.test','qa@example.test'),
    'WEB mock/sink isolation never permits SIF remote SMTP');
$assert(!Policy::webRuntimeQaCompatible('redirect','other@example.test','qa@example.test')
    && !Policy::webRuntimeQaCompatible('redirect','invalid','qa@example.test')
    && !Policy::webRuntimeQaCompatible('unknown','qa@example.test','qa@example.test'),
    'WEB-SIF QA disagreement or invalid settings fail closed');
$assert(Policy::cents('12.30')===1230 && Policy::cents('12')===1200,
    'exact fixed-decimal money without floats');
$assert(Policy::validCutoff('2026-11-11 00:00:00')
    && !Policy::validCutoff('2026-02-30 00:00:00')
    && !Policy::validCutoff('2026-11-11 25:00:00'),
    'rollout cutoff requires a real local calendar timestamp');
$assert(Policy::createdAfterCutoff('2026-11-11 00:00:01.000000','2026-11-11 00:00:00')
    && !Policy::createdAfterCutoff('2026-11-10 23:59:59','2026-11-11 00:00:00')
    && !Policy::createdAfterCutoff('not-a-timestamp','2026-11-11 00:00:00'),
    'frozen event timestamps cannot predate the migration cutoff');
// Only a final signed bank denial is eligible for the denied-email path.
$assert(Policy::isFinalPaymentDenialCode('0190')
    && Policy::isFinalPaymentDenialCode('0101')
    && Policy::isFinalPaymentDenialCode('9754')
    && Policy::isFinalPaymentDenialCode('9915'),
    'Final card/issuer refusal, authentication refusal or holder cancellation qualifies');
$assert(!Policy::isFinalPaymentDenialCode('0000')
    && !Policy::isFinalPaymentDenialCode('9997')
    && !Policy::isFinalPaymentDenialCode('9998')
    && !Policy::isFinalPaymentDenialCode('9999')
    && !Policy::isFinalPaymentDenialCode('8210')
    && !Policy::isFinalPaymentDenialCode('8220')
    && !Policy::isFinalPaymentDenialCode('0904')
    && !Policy::isFinalPaymentDenialCode('0400')
    && !Policy::isFinalPaymentDenialCode('abcd'),
    'No denied mail for accepted, intermediate, technical or non-payment responses');
$blocked=static function (callable $fn,string $label) use ($assert): void {
    try {$fn();} catch(SifException) {$assert(true,$label);return;}
    throw new RuntimeException('Expected refusal: '.$label);
};
$blocked(static fn()=>Policy::recipient('COURSE_TPV_DENEGAT_COMPRADOR',
    ['inscription'=>['CORREU'=>'invalid']]),'malformed buyer email denied');

$blocked(static fn()=>Policy::recipient('UNKNOWN_CODE',[]),
    'unknown role denied');
$blocked(static fn()=>Policy::key('COURSE_TPV_GESTIO','not an order'),
    'invalid payment order denied');
$blocked(static fn()=>Policy::cents(3.10),
    'floating-point amount denied');
$root=dirname(__DIR__);
$planner=(string)file_get_contents($root.'/src/Service/CourseLegacyNoticeOutboxPlanner.php');
$composer=(string)file_get_contents($root.'/src/Service/CourseLegacyNoticeComposer.php');
$worker=(string)file_get_contents($root.'/src/Service/PrivatePaymentNotificationWorker.php');
$general=(string)file_get_contents($root.'/src/Service/NotificationMailComposer.php');
$cmd=(string)file_get_contents($root.'/scripts/comvive-course-legacy-notice-plan.php');
$send=(string)file_get_contents($root.'/scripts/comvive-course-legacy-notice-mail.php');
$deniedEvidence=(string)file_get_contents($root.'/src/Service/RedsysDeniedPaymentNoticeEvidence.php');
$assert(str_contains($planner,"bank.STATUS AS BANK_STATUS")
    && !str_contains($planner,"n.STATUS = 'ERROR' AND n.SIGNATURE_VALID = 1")
    && str_contains($planner,'course_payment_fiscal_link')
    && str_contains($planner,'payment_allocation')
    && str_contains($deniedEvidence, "n.STATUS = 'ERROR' AND n.SIGNATURE_VALID = 1")
    && str_contains($deniedEvidence,'redsys_signed_callback_evidence')
    && str_contains($deniedEvidence,'payment_transaction'),
    'positive course planner and dedicated signed-denial scanner are disjoint');
$assert(str_contains($composer,'CoursePaymentBillingRecipient::resolveFromSif')
    && str_contains($composer, 'RedsysDeniedPaymentNoticeEvidence')
    && str_contains($composer, "'attachments'=>[]"),
    'composer rechecks frozen owners and never attaches a fiscal PDF to staff');
$assert(str_contains($worker,'?array $scopedCodes = null')
    && str_contains($general,'CourseLegacyNoticeComposer')
    && str_contains($send,'CourseLegacyNoticePolicy::acceptedCodes()'),
    'generic mail worker is preserved; separate scope owns legacy notices');
$assert(str_contains($cmd,'SIF_COURSE_LEGACY_NOTICE_ENQUEUE_DEV_ENABLED')
    && str_contains($send,'SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED')
    && str_contains($send,'SIF_DEV_SMTP_TEST_RECIPIENT'),
    'independent DEV-only enqueue and SMTP flags with QA redirection');
$assert(str_contains($cmd,"exit((\$result['ok'] ?? false) === true ? 0 : 1)")
    && str_contains($send,'LEGACY_NOTICES_CUTOFF_REQUIRED')
    && str_contains($worker,'CourseLegacyNoticePolicy::validCutoff'),
    'no green cron on review and no scoped SMTP claim without cutoff');
echo "UC-058 legacy TPV policies: {$passed} checks PASS (pure/offline)\n";
