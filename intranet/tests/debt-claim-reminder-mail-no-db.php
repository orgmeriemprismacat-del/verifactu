<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/IntranetDebtClaimReminderMail.php';
function verifyClaimReminder(bool $condition): void {
    if (!$condition) throw new RuntimeException('Unexpected debt claim communication');
}
putenv('SIF_ENV=development');
$composer=new IntranetDebtClaimReminderMail();
$payer=str_repeat('a',64);
$case=['UUID_CASE'=>'11111111-1111-4111-8111-111111111111','STATE'=>'OPEN','PAYER_KEY_HASH'=>$payer,
    'PAYER_TYPE'=>'INDIVIDUAL','CORRELATION_ID'=>'case-42','SOURCE_ID'=>'42','SOURCE_TYPE'=>'LEGACY_INSCRIPTION'];
foreach (['FIRST','COURSE_END'] as $stage) {
    $payload=['stage'=>$stage,'uuid_case'=>$case['UUID_CASE'],'uuid_event'=>'22222222-2222-4222-8222-222222222222',
        'source_id'=>'42','source_type'=>'LEGACY_INSCRIPTION'];
    $event=['UUID_CASE'=>$case['UUID_CASE'],'UUID_EVENT'=>$payload['uuid_event'],'STAGE'=>$stage,'RESULT'=>'REQUESTED','EVENT_TYPE'=>'NOTICE',
        'PAYLOAD_JSON'=>json_encode($payload+['extension_active'=>false,'enrollment_state'=>'1','course_start_at'=>'2026-12-01',
            'course_end_at'=>'2026-12-01','pending_amount'=>'12.34'])];
    $row=['PAYLOAD_JSON'=>json_encode($payload),'STATUS'=>'SENDING','TEMPLATE_CODE'=>'UC012_DEBT_CLAIM_'.$stage,
        'TEMPLATE_VERSION'=>'v1','IDEMPOTENCY_KEY'=>'NOTIFY|UC012|'.$payload['uuid_event'],'RECIPIENT_HASH'=>$payer,
        'RECIPIENT_TYPE'=>'INDIVIDUAL','CORRELATION_ID'=>'case-42'];
    $facts=['payer_key_hash'=>$payer,'source_id'=>'42','source_type'=>'LEGACY_INSCRIPTION','active_debt_verified'=>true,
        'recipient_verified'=>true,'name'=>'Marta','course'=>'Art & educació','email'=>'payer@example.org',
        'pending_decimal'=>'12.34','course_date'=>'2026-12-01','third_payer'=>false];
    $preview=$composer->preview($stage,$facts);
    $url='https://pay-dev.prisma.cat/pagament/#ci2.42.'.str_repeat('a',64);
    $message=$composer->prepare($row,$case,$event,$facts,$url);
    $committedPreview=$composer->previewCommitted(['STATUS'=>'PENDING']+$row,$case,$event,$facts);
    verifyClaimReminder($committedPreview===$preview && !str_contains($committedPreview['text'],$url));
    try { $composer->previewCommitted($row,$case,$event,$facts); throw new LogicException('Claim presented as pending'); }
    catch (DomainException $ok) {}
    foreach (['https://www.prisma.cat/pagament/#ci2.test','https://pay-dev.prisma.cat/pagament/#legacy'] as $badUrl) {
        try { $composer->prepare($row,$case,$event,$facts,$badUrl); throw new LogicException('Unsafe payment invitation'); }
        catch (DomainException $ok) {}
    }

    verifyClaimReminder($preview['preview'] && !str_contains($preview['text'],$url));
    verifyClaimReminder(!$message['preview'] && $preview['subject']===$message['subject'] && $message['to']===$facts['email']);
    verifyClaimReminder(str_contains($message['text'],'12,34 €') && str_contains($message['text'],$url)
        && str_contains($message['html'],'Art &amp; educació'));
    foreach ([['STATUS'=>'PENDING'],['RECIPIENT_HASH'=>str_repeat('b',64)],['TEMPLATE_CODE'=>'UC012_DEBT_CLAIM_FINAL']] as $bad) {
        try { $composer->prepare($bad+$row,$case,$event,$facts,$url); throw new LogicException('Unsafe claim accepted'); }
        catch (DomainException $ok) {}
    }
    foreach ([['active_debt_verified'=>false],['recipient_verified'=>false],['pending_decimal'=>'99.99'],['course_date'=>'2026-12-02']] as $bad) {
        try { $composer->prepare($row,$case,$event,$bad+$facts,$url); throw new LogicException('Unverified facts accepted'); }
        catch (DomainException $ok) {}
    }
}
echo "PASS UC012 reminder preview and claimed message\n";
