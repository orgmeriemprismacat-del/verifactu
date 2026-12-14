<?php
declare(strict_types=1);
// No PHPMailer, PDO, HTTP, database, SMTP or WEB writes.
require_once dirname(__DIR__) . '/app/IntranetPendingNoticeQaEnvelope.php';

function validQaDraft(array $changes=[]): array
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
        'subject'=>'Curs de <formació> pendent de començar (12/2026)',
        'body_html'=>'<p>Benvolgut/da alumne, recorda el curs.</p>',
        'body_text'=>'Benvolgut/da alumne, recorda el curs.'
    ], $changes);
}
$checks=0;
$expectedRecipientSha256='';
$pass=static function(bool $condition,string $label)use(&$checks):void {
    if (!$condition) {fwrite(STDERR,'FAIL '.$label.PHP_EOL);exit(1);}
    $checks++;echo 'PASS '.$label.PHP_EOL;
};
$denied=static function(
    array $draft,string $audience,string $key,string $qa,string $label
)use($pass,&$expectedRecipientSha256):void {
    try {IntranetPendingNoticeQaEnvelope::build(
        $draft,$audience,$key,$qa,$expectedRecipientSha256
    );}
    catch (RuntimeException $e) {
        $pass(in_array((int)$e->getCode(),[409,422,503],true),$label);
        return;
    }
    $pass(false,$label);
};
$draft=validQaDraft();
$plan=IntranetPendingNoticeOutboxPolicy::plan($draft);
$key=$plan['idempotency_key'];
$expectedRecipientSha256=$plan['recipient_sha256'];
$qa='qa@example.org';
$student=IntranetPendingNoticeQaEnvelope::build($draft,'STUDENT',$key,$qa,$expectedRecipientSha256);
$secretaria=IntranetPendingNoticeQaEnvelope::build($draft,'SECRETARIA',$key,$qa,$expectedRecipientSha256);

$pass($student['to']===$qa && $student['reply_to']===$qa,'student QA headers isolated');
$pass($secretaria['to']===$qa && $secretaria['reply_to']===$qa,'Secretaria QA headers isolated');
$pass($student['is_real_delivery']===false && $secretaria['is_real_delivery']===false,
    'neither QA recipient is a real delivery');
$pass(str_contains($student['subject'],'[INTRA DEV QA · STUDENT] '),
    'student QA subject labelled');
$pass(str_contains($secretaria['subject'],'[INTRA DEV QA · SECRETARIA] '),
    'staff QA subject labelled');
$pass(str_contains($student['html'],$draft['body_html'])
    && str_contains($secretaria['html'],$draft['body_html']),
    'student and Secretaria copy preserve exactly original academic text');
$pass(str_contains($secretaria['html'],'Resguard intern: còpia'),
    'staff copy unambiguously marked as resguard');
$pass(!str_contains($student['html'],'Resguard intern: còpia'),
    'student draft never labelled as staff copy');
$pass(str_contains($secretaria['html'],'Resposta original prevista: alumne@example.org'),
    'staff original Reply-To shown in QA-only body');
$pass(str_contains($student['html'],
    'Resposta original prevista: compte de Secretaria (pendent de verificar)'),
    'student Reply-To identifies unverified Secretaria SMTP account');
$pass(!str_contains($student['html'],
    'Resposta original prevista: resguard.secretaria@prisma.cat'),
    'staff archive mailbox never misreported as student Reply-To');
$pass($student['message_id']!==$secretaria['message_id'],
    'student and staff QA attempts use different stable Message-ID');
$pass($student['message_id']===IntranetPendingNoticeQaEnvelope::build(
    $draft,'STUDENT',$key,$qa,$expectedRecipientSha256)['message_id'],'same intent keeps stable Message-ID');
$pass(!str_contains($student['html'],'[URL_PAGAMENT]'),
    'QA student body has no payment credential');
$pass(str_contains($student['text'],'SIMULACIÓ DEV'),
    'QA alt text carries non-delivery warning');

$denied($draft,'BOTH',$key,$qa,'unknown audience rejected');
$denied($draft,'STUDENT',str_repeat('a',64),$qa,'wrong idempotency key rejected');
try {
    IntranetPendingNoticeQaEnvelope::build(
        $draft,'STUDENT',$key,$qa,str_repeat('a',64)
    );
    $pass(false,'persisted recipient hash mismatch rejected');
} catch (RuntimeException $e) {
    $pass($e->getCode()===409,'persisted recipient hash mismatch rejected');
}
$denied($draft,'STUDENT',$key,'alumne@example.org','real student as QA mailbox denied');
$denied($draft,'SECRETARIA',$key,'resguard.secretaria@prisma.cat',
    'real Secretaria as QA mailbox denied');
$denied($draft,'STUDENT',$key,'not-an-email','invalid QA mailbox denied');
$denied($draft,'STUDENT',$key,"qa@example.org\r\nBcc:other@example.org",
    'QA header injection rejected');
$denied(validQaDraft(['email_sent'=>true]),'STUDENT',$key,$qa,
    'already-sent intent rejected');
$denied(validQaDraft(['recipient'=>'other@example.org']),'STUDENT',$key,$qa,
    'recipient change rejected against stored hash');
$denied(validQaDraft(['mail_ready'=>false,'payment'=>[
    'status'=>'PENDING','append_payment_instructions'=>true
]]),'STUDENT',$key,$qa,'unpaid enrollment bypass rejected at transport');
$denied(validQaDraft(['payment'=>[
    'status'=>'REVIEW','requires_staff_review'=>true
]]),'STUDENT',$key,$qa,'economic review blocked by transport');
$denied(validQaDraft(['subject'=>"Hello\r\nBcc:other@example.org"]),
    'STUDENT',$key,$qa,'subject header injection rejected');
$denied(validQaDraft(['body_html'=>'']),
    'STUDENT',$key,$qa,'empty mail body rejected');

echo $checks.' QA envelope tests PASS (no SMTP/SQL)'.PHP_EOL;
