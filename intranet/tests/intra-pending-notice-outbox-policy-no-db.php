<?php
declare(strict_types=1);
// Pure, offline lifecycle checks. No PDO, SMTP, SQL writes, WEB or SIF.
require_once dirname(__DIR__) . '/app/IntranetPendingNoticeOutboxPolicy.php';

function fixture(array $overrides = []): array
{
    return array_replace_recursive([
        'id_insc'=>123,
        'source'=>'LEGACY_PENDING_COURSE_WEB',
        'email_sent'=>false,
        'recipient'=>'maria@example.org',
        'course'=>'ABC',
        'edition_year'=>'2026',
        'edition_month'=>'11',
        'mail_ready'=>true,
        'payment'=>[
            'status'=>'COVERED',
            'requires_staff_review'=>false,
            'append_payment_instructions'=>false,
        ],
    ], $overrides);
}

$checks=0;
$yes=static function(bool $condition,string $label) use (&$checks):void {
    if (!$condition) { fwrite(STDERR,'FAIL '.$label.PHP_EOL); exit(1); }
    ++$checks;
    echo 'PASS '.$label.PHP_EOL;
};
$fail=static function(array $draft,string $label) use ($yes):void {
    try { IntranetPendingNoticeOutboxPolicy::plan($draft); }
    catch (RuntimeException $error) {
        $yes((int)$error->getCode()===422,$label);
        return;
    }
    $yes(false,$label);
};

$ready=IntranetPendingNoticeOutboxPolicy::plan(fixture());
$yes($ready['student_status']==='QUEUED','no debt ready for future worker');
$yes($ready['secretaria_status']==='WAIT_STUDENT','copy waits for student');
$yes($ready['email_sent']===false,'intent never means SMTP sent');
$yes(preg_match('/^[a-f0-9]{64}$/D',$ready['idempotency_key'])===1,'sha256 identity');
$yes($ready['recipient_sha256']===hash('sha256','maria@example.org'),'recipient hashed, not stored plaintext');
$yes(!array_key_exists('recipient',$ready),'no recipient PII in intent');
$yes($ready['idempotency_key']===IntranetPendingNoticeOutboxPolicy::plan(fixture())['idempotency_key'],
    'same event gets identical idempotency key');
$yes($ready['idempotency_key']===IntranetPendingNoticeOutboxPolicy::plan(
    fixture(['recipient'=>'another@example.org']))['idempotency_key'],
    'recipient change does not silently create a second notice identity');
$yes($ready['recipient_sha256']!==IntranetPendingNoticeOutboxPolicy::plan(
    fixture(['recipient'=>'another@example.org']))['recipient_sha256'],
    'recipient drift must be detected by repository');
$yes($ready['idempotency_key']!==IntranetPendingNoticeOutboxPolicy::plan(
    fixture(['id_insc'=>124]))['idempotency_key'],
    'different enrollment has different identity');

$pending=IntranetPendingNoticeOutboxPolicy::plan(fixture([
    'mail_ready'=>false,
    'payment'=>[
        'status'=>'PENDING','requires_staff_review'=>false,
        'append_payment_instructions'=>true,
    ]
]));
$yes($pending['student_status']==='HOLD_PAYMENT_LINK','unpaid held pending durable access-code link');
$yes($pending['reason_code']==='DURABLE_EMAIL_PAYMENT_ACCESS_NOT_APPROVED',
    'expired UC106 checkout does not release unpaid reminders');
$yes($pending['has_payment_link']===false,'no invented checkout token');
$yes($pending['secretaria_status']==='WAIT_STUDENT','resguard not before student');
$review=IntranetPendingNoticeOutboxPolicy::plan(fixture([
    'mail_ready'=>false,'payment'=>[
        'status'=>'REVIEW','requires_staff_review'=>true,
        'append_payment_instructions'=>false,
    ],
]));
$yes($review['student_status']==='HOLD_REVIEW','economic review fail closed');

$yes(IntranetPendingNoticeOutboxPolicy::mayAutoClaim('QUEUED',0),'new unsent queued intent claimable');
$yes(!IntranetPendingNoticeOutboxPolicy::mayAutoClaim('QUEUED',1),'attempted queue not automatically resent');
$yes(!IntranetPendingNoticeOutboxPolicy::mayAutoClaim('CLAIMED',0),'claimed not resendable');
$yes(!IntranetPendingNoticeOutboxPolicy::mayAutoClaim('HOLD_PAYMENT_LINK',0),'unverified link never auto sent');
$yes(IntranetPendingNoticeOutboxPolicy::recoveryState('CLAIMED',1)==='REVIEW',
    'unknown in-flight SMTP requires review');
$yes(IntranetPendingNoticeOutboxPolicy::recoveryState('QUEUED',1)==='REVIEW',
    'attempt already started requires review');
$yes(IntranetPendingNoticeOutboxPolicy::recoveryState('SENT',1)==='SENT',
    'confirmed acceptance retained');
$yes(IntranetPendingNoticeOutboxPolicy::recoveryState('QA_SENT',1)==='QA_SENT',
    'QA acceptance retained without claiming real delivery');

$fail(fixture(['id_insc'=>0]),'invalid enrollment');
$fail(fixture(['recipient'=>"maria@example.org\r\nBcc:other@example.org"]),'header injection');
$fail(fixture(['email_sent'=>true]),'already sent draft blocked');
$fail(fixture(['source'=>'SIF_LEDGER']),'wrong producer blocked');
$fail(fixture(['course'=>'ABC0']),'legacy excluded course code');
$fail(fixture(['edition_month'=>'99']),'invalid month');
$fail(fixture(['payment'=>['requires_staff_review'=>'no']]),'uncertain review flag');
$fail(fixture(['payment'=>['append_payment_instructions'=>1]]),'untyped appendix gate');
$fail(fixture(['mail_ready'=>null]),'mail readiness not verified');
echo $checks . ' pure notice-outbox policy checks PASS'.PHP_EOL;
