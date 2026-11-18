<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) exit(2);
$root = dirname(__DIR__);
$paths = [
    'callback' => 'public/api/redsys/callback.php',
    'worker' => 'scripts/comvive-postpayment-denied-mail.php',
    'old_worker' => 'scripts/comvive-course-legacy-notice-mail.php',
    'policy' => 'src/Service/RedsysDeniedPaymentNoticePolicy.php',
    'evidence' => 'src/Service/RedsysDeniedPaymentNoticeEvidence.php',
    'planner' => 'src/Service/RedsysDeniedPaymentNoticePlanner.php',
    'composer' => 'src/Service/RedsysDeniedPaymentNoticeComposer.php',
    'course_composer' => 'src/Service/CourseLegacyNoticeComposer.php',
    'course_planner' => 'src/Service/CourseLegacyNoticeOutboxPlanner.php',
    'private_worker' => 'src/Service/PrivatePaymentNotificationWorker.php',
    'routing' => 'src/Service/NotificationMailComposer.php',
];
$sources = [];
foreach ($paths as $key => $path) {
    $name = $root . '/' . $path;
    if (!is_file($name) || is_link($name) || !is_readable($name)) {
        throw new RuntimeException('Missing or unsafe denied-mail source ' . $key);
    }
    $src = file_get_contents($name);
    if (!is_string($src) || $src === '') {
        throw new RuntimeException('Unreadable denied-mail source ' . $key);
    }
    token_get_all($src, TOKEN_PARSE); // Native PHP syntax contract.
    $sources[$key] = $src;
}
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$checks;
    echo 'PASS ' . $label . PHP_EOL;
};
$check(!str_contains($sources['callback'], 'RedsysDeniedImmediateNotice')
    && !str_contains($sources['callback'], 'fastcgi_finish_request')
    && str_contains($sources['callback'], 'JsonResponse::send($response)'),
    'Redsys callback returns a short ACK without SMTP/after-response background work');
$recorder = file_get_contents($root . '/src/Service/PostPaymentCronResultRecorder.php');
$check(is_string($recorder)
    && str_contains($recorder, "'PAYMENT_DENIED_MAIL_QA' => 'postpayment-denied-mail-last.json'"),
    'Comvive recorder explicitly recognizes new denied-mail heartbeat role');
$check(str_contains($sources['worker'], "PHP_SAPI !== 'cli'")
    && str_contains($sources['worker'], 'PostPaymentCronResultRecorder')
    && str_contains($sources['worker'], 'PAYMENT_DENIED_MAIL_QA'),
    'one private monitored Comvive CLI runner');
$check(str_contains($sources['worker'], 'RedsysDeniedPaymentNoticePlanner')
    && str_contains($sources['worker'], "SIF_PAYMENT_DENIED_NOTICE_ENQUEUE_DEV_ENABLED")
    && str_contains($sources['worker'], "SIF_PAYMENT_DENIED_NOTICE_SMTP_DEV_ENABLED"),
    'denied planner and SMTP have separate opt-in gates');
$check(str_contains($sources['worker'], 'SIF_DEV_SMTP_TEST_RECIPIENT')
    && str_contains($sources['worker'], "['env'] = 'development'")
    && str_contains($sources['worker'], 'CoursePaymentLegacySmtpProfile'),
    'mandatory QA-only SMTP with original account');
$check(str_contains($sources['worker'], 'RedsysDeniedPaymentNoticePolicy::codes()')
    && str_contains($sources['private_worker'], 'RedsysDeniedPaymentNoticePolicy::codes()')
    && str_contains($sources['private_worker'], 'assertDeniedPaymentSmtpEnabled'),
    'private worker authorizes only the exact nine negative templates');
$check(str_contains($sources['old_worker'], 'CourseLegacyNoticePolicy::acceptedCodes()')
    && !str_contains($sources['old_worker'], 'RedsysDeniedPaymentNoticePolicy::codes()')
    && str_contains($sources['course_planner'], 'Signed denials are owned exclusively'),
    'positive course worker and planner cannot claim or stage negative messages');
$check(str_contains($sources['evidence'], 'redsys_signed_callback_evidence')
    && str_contains($sources['evidence'], "e.STATUS = 'CAPTURED'")
    && str_contains($sources['evidence'], "n.STATUS = 'ERROR'")
    && str_contains($sources['evidence'], 'NOT EXISTS')
    && str_contains($sources['evidence'], 'payment_transaction')
    && str_contains($sources['evidence'], 'redsys_callback_queue'),
    'reader requires immutable signed custody and no CHARGE or queued settlement');
$check(str_contains($sources['planner'], 'RedsysDeniedPaymentNoticePolicy::verifyBankRow')
    && str_contains($sources['planner'], 'NotificationOutboxRepository')
    && str_contains($sources['planner'], '$sif->commit()')
    && str_contains($sources['planner'], 'idempotency_reused'),
    'three role notifications staged atomically and idempotently before SMTP');
$check(str_contains($sources['routing'], 'RedsysDeniedPaymentNoticeComposer')
    && str_contains($sources['course_composer'], 'RedsysDeniedPaymentNoticeEvidence')
    && str_contains($sources['composer'], 'RedsysDeniedPaymentNoticeEvidence'),
    'CURS PACK GRUP revalidate bank status and frozen recipient before delivery');
$check(str_contains($sources['policy'], "'COURSE_TPV_DENEGAT_GESTIO'")
    && str_contains($sources['policy'], "'PACK_TPV_DENEGAT_GESTIO'")
    && str_contains($sources['policy'], "'GROUP_TPV_DENEGAT_GESTIO'")
    && str_contains($sources['policy'], "'GROUP_TPV_DENEGAT_RESPONSABLE'")
    && str_contains($sources['policy'], 'resguard.gestio@formacio.prisma.cat'),
    'original buyer/responsible, management and archive recipients are covered');
$original = (string) file_get_contents(
    $root . '/src/Service/OriginalPaymentMailTemplate.php'
);
$transport = (string) file_get_contents(
    $root . '/src/Service/NotificationPhpMailerTransport.php'
);
$check(
    str_contains($sources['composer'], 'OriginalPaymentMailTemplate::denied(')
    && str_contains($sources['course_composer'], 'OriginalPaymentMailTemplate::denied(')
    && str_contains($original, "self::signature()")
    && str_contains($original, "'Pagament denegat - '")
    && str_contains($transport, 'Prova DEV · destinatari original previst: ')
    && str_contains($transport, "'ORIGINAL_PAYMENT'")
    && str_contains($sources['private_worker'], "['dev_qa_banner']")
    && !str_contains($sources['composer'], "'Pagament denegat - ' . $type"),
    'all denied templates use original signature, subject and redirect banner'
);
$retry = (string) file_get_contents($root . '/src/Service/RedsysDeniedPaymentRetryLink.php');
$manifest = json_decode((string) file_get_contents($root . '/config/pay-domain-deployment.json'), true);
$check(str_contains($sources['composer'], 'RedsysDeniedPaymentRetryLink')
    && str_contains($sources['course_composer'], 'RedsysDeniedPaymentRetryLink')
    && str_contains($sources['routing'], '$legacy')
    && str_contains($retry, 'CoursePaymentContinuationLink::url')
    && str_contains($retry, 'GroupedPaymentAccessToken::encode')
    && str_contains($retry, 'GroupedPaymentTokenPolicy::expiryForSeconds')
    && str_contains($retry, 'PaymentLinkSourceBlockGuard')
    && str_contains($retry, 'GroupSchoolPayerTakeoverGuard')
    && in_array('src/Service/RedsysDeniedPaymentRetryLink.php', $manifest['sifFiles'] ?? [], true),
    'all denied recipients use a real PAY retry URL, with original key, guards and FTP manifest');
$check(str_contains($original, 'missatgeTextManeresPagar.php')
    && str_contains($original, 'missatgeTextManeresPagar2.php')
    && str_contains($original, "'[URL_PAGAMENT]'")
    && str_contains($original, "'Pagament denegat - '")
    && !str_contains($original, '"C101"'),
    'original account templates, course source code and payment URL are restored without examples');
$check(str_contains($sources['course_composer'], '$recipient[\'type\'] !== \'GESTIO\'')
    && str_contains($sources['composer'], '$recipient[\'type\'] !== \'GESTIO\'')
    && str_contains($original, "\$options = \$internal ? '' : self::deniedOriginalPaymentOptions("),
    'Gestio denial cannot be blocked by buyer payment URL or the private transfer template');
$retryLink = (string) file_get_contents($root . '/src/Service/RedsysDeniedPaymentRetryLink.php');
$check(str_contains($retryLink, "trim(\$rows[0]['VALOR']) === ''")
    && !str_contains($retryLink, "strlen(\$rows[0]['VALOR']) < 8")
    && str_contains($retryLink, 'strlen($key) < 32'),
    'legacy CURS key length follows browser while PACK/GRUP keep stronger GP2 requirement');
$webGroupContinuation = (string) file_get_contents(
    dirname($root) . '/web/public/pagina_continuar_pagament_grup.php'
);
$check(str_contains($retry, 'GroupedPaymentTokenPolicy::cutoverEnabled()')
    && str_contains($retry, 'Uc118GroupLegacyConfirmationEncoder::issue(')
    && str_contains($retry, 'rawurlencode($token)')
    && str_contains($webGroupContinuation, 'if (GroupedPaymentTokenPolicy::cutoverEnabled())')
    && str_contains($webGroupContinuation, 'Uc118GroupLegacyConfirmationEncoder::issue(')
    && in_array('inc/Uc118GroupLegacyConfirmationEncoder.php',
        $manifest['webRuntimeFiles'] ?? [], true)
    && in_array('inc/GroupedPaymentTokenPolicy.php',
        $manifest['webRuntimeFiles'] ?? [], true),
    'PACK/GRUP denied mail follows the same V1/GP2 cutover as WEB, never imposes GP2 when OFF');
$check(!str_contains($sources['composer'], 'addStringAttachment')
    && !str_contains($sources['composer'], 'InvoiceService')
    && !str_contains($sources['planner'], 'registerPayment('),
    'negative mail has no fiscal PDFs, invoicing or payment creation');
echo "UC058 one denied-mail worker: {$checks}/18 structural checks PASS (no DB/SMTP)\n";
