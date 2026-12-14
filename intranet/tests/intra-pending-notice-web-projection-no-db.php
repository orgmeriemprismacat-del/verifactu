<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/IntranetPendingNoticeWebProjection.php';

$receipt = [
    'ID_INSC'=>23, 'COURSE_CODE'=>'ABC', 'EDITION_YEAR'=>2027, 'EDITION_MONTH'=>1,
    'IDEMPOTENCY_KEY'=>hash('sha256','PRISMA_INTRA|PENDING_COURSE|INDIVIDUAL|23|2027|01|ABC'),
    'RECIPIENT_SHA256'=>hash('sha256','student@example.test'),
    'STUDENT_STATUS'=>'SENT', 'STUDENT_ATTEMPTS'=>1,
    'STUDENT_ACCEPTED_AT'=>'2026-12-14 20:00:00.000000',
];
$web = ['ID'=>23,'CURS'=>'ABC','ANY'=>2027,'MES'=>1,'CORREU'=>'student@example.test',
    'correu_pendent_inici'=>0];
$checks = 0;
$assert = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) { fwrite(STDERR,"FAIL: ".$label.PHP_EOL); exit(1); }
    ++$checks;
    echo 'PASS: '.$label.PHP_EOL;
};
$reject = static function (array $r, array $w, string $code) use ($assert): void {
    try { IntranetPendingNoticeWebProjection::decision($r,$w); }
    catch (RuntimeException $e) { $assert($e->getMessage()===$code,$code); return; }
    $assert(false,'expected '.$code);
};
$assert(IntranetPendingNoticeWebProjection::decision($receipt,$web)==='MARK_REQUIRED','real accepted');
$assert(IntranetPendingNoticeWebProjection::decision($receipt,array_replace($web,
    ['correu_pendent_inici'=>'1']))==='ALREADY_MARKED','idempotent repeat');
$assert(IntranetPendingNoticeWebProjection::decision($receipt,array_replace($web,
    ['CORREU'=>' STUDENT@example.test ']))==='MARK_REQUIRED','same normalized recipient');
foreach (['QA_SENT','CLAIMED','REVIEW','QUEUED','HOLD_PAYMENT_LINK'] as $status) {
    $reject(array_replace($receipt,['STUDENT_STATUS'=>$status]),$web,'NOTICE_REAL_ACCEPTANCE_REQUIRED');
}
$reject(array_replace($receipt,['STUDENT_ATTEMPTS'=>0]),$web,'NOTICE_REAL_ACCEPTANCE_REQUIRED');
$reject(array_replace($receipt,['STUDENT_ACCEPTED_AT'=>null]),$web,'NOTICE_REAL_ACCEPTANCE_REQUIRED');
foreach (['ID'=>24,'CURS'=>'ABD','ANY'=>2028,'MES'=>2,'CORREU'=>'other@example.test'] as $field=>$value) {
    $reject($receipt,array_replace($web,[$field=>$value]),'NOTICE_WEB_PROJECTION_IDENTITY_CHANGED');
}
$reject(array_replace($receipt,['IDEMPOTENCY_KEY'=>str_repeat('a',64)]),$web,'NOTICE_WEB_PROJECTION_KEY_CHANGED');
$reject($receipt,array_replace($web,['correu_pendent_inici'=>2]),'NOTICE_WEB_PROJECTION_FLAG_UNKNOWN');
$missing=$web; unset($missing['correu_pendent_inici']);
$reject($receipt,$missing,'NOTICE_WEB_PROJECTION_FLAG_MISSING');
echo $checks.' WEB projection policy checks PASS'.PHP_EOL;
