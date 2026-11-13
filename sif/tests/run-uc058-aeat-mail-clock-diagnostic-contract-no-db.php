<?php

declare(strict_types=1);

// PHP syntax and static release assertions. No MySQL, SMTP, SOAP or side effects.
$root = dirname(__DIR__);
$read = static function (string $path) use ($root): string {
    $text = file_get_contents($root . '/' . $path);
    if (!is_string($text) || $text === '') {
        throw new RuntimeException('Missing diagnostic dependency: ' . $path);
    }
    if (str_ends_with($path, '.php')) token_get_all($text, TOKEN_PARSE);
    return $text;
};

$diagnostic = $read('scripts/comvive-postpayment-aeat-mail-diagnostic.php');
$launcher = $read('scripts/comvive-postpayment-aeat-worker.php');
$recorder = $read('src/Service/PostPaymentCronResultRecorder.php');
$mail = $read('src/Service/CoursePaymentFiscalMailAttachment.php');
$recordFactory = $read('src/Aeat/RecordFactory.php');
$serial = $read('src/Aeat/SerialWorker.php');
$manifest = json_decode($read('config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
$checks = [
    'no-arguments DEV diagnostic only' =>
        str_contains($diagnostic, "PHP_SAPI !== 'cli'")
        && str_contains($diagnostic, "SIF_ENV")
        && str_contains($diagnostic, "'development'")
        && str_contains($diagnostic, "'READ_ONLY'"),
    'the diagnostic does not send or mutate finance/AEAT' =>
        !str_contains($diagnostic, '->send(')
        && !str_contains($diagnostic, '->issueInvoice(')
        && !str_contains($diagnostic, '->registerPayment(')
        && !str_contains($diagnostic, '->runOnce(')
        && !str_contains($diagnostic, 'UPDATE fiscal_queue')
        && !str_contains($diagnostic, 'INSERT INTO fiscal_queue'),
    'private diagnostics avoid fiscal and SMTP PII' =>
        str_contains($diagnostic, 'postpayment-aeat-mail-diagnostic-last.json')
        && str_contains($diagnostic, "'queue_id'")
        && str_contains($diagnostic, "'age_at_attempt_start_seconds'")
        && str_contains($diagnostic, "'php_vs_database_seconds'")
        && !str_contains($diagnostic, "'recipient_email' =>")
        && !str_contains($diagnostic, "'nif' =>")
        && !str_contains($diagnostic, "'ds_order' =>"),
    'diagnostic reports mail flags and outbox counts' =>
        str_contains($diagnostic, 'SIF_POSTPAYMENT_COURSE_SMTP_DEV_ENABLED')
        && str_contains($diagnostic, 'SIF_NOTIFICATION_SMTP_ENABLED')
        && str_contains($diagnostic, 'CoursePaymentLegacySmtpProfile')
        && str_contains($diagnostic, 'notification_outbox'),
    'the existing course mail policy remains the merged PR 1751' =>
        str_contains($mail, 'function isAeatRegistered(')
        && str_contains($mail, "'ACCEPTED_WITH_ERRORS'")
        && str_contains($mail, 'Uc049FiscalAttachmentRecipientGuard')
        && str_contains($mail, 'PrivateDocumentStore'),
    'no impossible timestamp mutation by worker' =>
        str_contains($recordFactory, "FechaHoraHusoGenRegistro")
        && str_contains($recordFactory, 'new RecordHash()')
        && str_contains($serial, '->runOnce('),
    'DEV launcher retains original wrapper before new strict policy' =>
        strpos($launcher, "comvive-postpayment-aeat-test.php")
            < strpos($launcher, "AeatComviveEnvironmentPolicy::resolve(")
        && str_contains($launcher, "config/load-runtime-secrets.php"),
    'cron log separates SMTP SENT and waiting states' =>
        str_contains($recorder, "'smtp_sent'")
        && str_contains($recorder, "'waiting_aeat'")
        && str_contains($recorder, "'waiting_pdf'")
        && str_contains($recorder, "'review'"),
    'private diagnostic is included exactly once in deployment' =>
        count(array_filter($manifest['sifFiles'] ?? [],
            static fn ($path) =>
                $path === 'scripts/comvive-postpayment-aeat-mail-diagnostic.php')) === 1,
];

foreach ($checks as $name => $pass) {
    if (!$pass) throw new RuntimeException('UC058 AEAT/mail diagnostic source FAIL: ' . $name);
    echo '[PASS] ' . $name . PHP_EOL;
}
echo 'UC058 AEAT 2004/mail diagnostic: ' . count($checks)
    . " PASS, 0 FAIL (NO DB / SMTP / SOAP)\n";
