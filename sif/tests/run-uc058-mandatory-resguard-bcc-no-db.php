<?php

declare(strict_types=1);

/** Offline UC058: the SAME SMTP delivery carries the mandatory Resguard BCC. */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) {
    exit(2);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\PaymentResguardCopyPolicy as Copy;

$checks = 0;
$ok = static function (bool $passed, string $label) use (&$checks): void {
    if (!$passed) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
};

$codes = [
    'COURSE_PAYMENT_CONFIRMED',
    'PACK_PAYMENT_CONFIRMED',
    'PACK_RECEIPT_CONFIRMED',
    'GROUP_RECEIPT_CONFIRMED',
    'RECIPIENT_SCOPED_RECEIPT_CONFIRMED',
    'GIFT_PAYMENT_CONFIRMED',
];
foreach ($codes as $code) {
    $ok(Copy::requiresCopy($code), 'mandatory BCC for ' . $code);
}
foreach (['COURSE_TPV_RESGUARD', 'COURSE_TPV_MOROSITAT',
          'COURSE_TPV_DENEGAT_RESGUARD', 'UC049_FISCAL_INVOICE',
          'COURSE_CHANGE_CONFIRMED', 'PAYMENT_RESGUARD_RECEIPT',
          '', 'NOT_A_PAYMENT'] as $code) {
    $ok(!Copy::requiresCopy($code), 'no second automatic archive email for ' . $code);
}
$ok(Copy::EMAIL === 'resguard.gestio@formacio.prisma.cat', 'fixed mandatory internal address');
Copy::assertMandatoryAddress(Copy::EMAIL);
$ok(true, 'fixed address accepted');
try {
    Copy::assertMandatoryAddress('other@example.test');
    throw new RuntimeException('Wrong internal BCC was accepted');
} catch (InvalidArgumentException) {
    $ok(true, 'arbitrary BCC refused');
}
$ok(Copy::bccForEnvironment('student@example.test', 'production') === Copy::EMAIL,
    'live SMTP includes archive address');
$ok(Copy::bccForEnvironment('student@example.test', 'preproduction') === Copy::EMAIL,
    'preproduction envelope also includes archive address');
$ok(Copy::bccForEnvironment('student@example.test', 'development') === null,
    'DEV cannot contact real internal archive directly');
$ok(Copy::bccForEnvironment(Copy::EMAIL, 'production') === null,
    'recipient already is archive: never duplicate');
try {
    Copy::bccForEnvironment('wrong', 'production');
    throw new RuntimeException('Invalid original email was allowed');
} catch (InvalidArgumentException) {
    $ok(true, 'invalid payment email refused');
}
try {
    Copy::bccForEnvironment('student@example.test', 'local');
    throw new RuntimeException('Local process was allowed to send');
} catch (InvalidArgumentException) {
    $ok(true, 'local mail environment refused');
}

$root = dirname(__DIR__);
$get = static fn (string $file): string => (string) file_get_contents($root . '/' . $file);
$course = $get('scripts/process-course-notification-outbox.php');
$worker = $get('src/Service/PrivatePaymentNotificationWorker.php');
$transport = $get('src/Service/NotificationPhpMailerTransport.php');
$policy = $get('src/Service/CourseLegacyNoticePolicy.php');
$planner = $get('src/Service/CourseLegacyNoticeOutboxPlanner.php');
$pack = $get('src/Service/PackPaymentNotificationService.php');
$group = $get('src/Service/GroupPaymentNotificationService.php');
$scoped = $get('src/Service/RecipientScopedReceiptNotificationService.php');
$invoicePack = $get('src/Service/RedsysPackInvoiceService.php');
$ok(str_contains($course, 'PaymentResguardCopyPolicy::bccForEnvironment(')
    && str_contains($course, '$mail->addBCC($archiveCopy);')
    && str_contains($course, '$mail->send();'),
    'course buyer and archive BCC share ONE PHPMailer send');
$ok(str_contains($worker, "PaymentResguardCopyPolicy::requiresCopy((string) \$row['TEMPLATE_CODE'])")
    && str_contains($worker, "['mandatory_internal_bcc']")
    && str_contains($worker, '$this->transport->send('),
    'private receipt worker adds mandatory fixed copy to the existing message');
$ok(str_contains($transport, 'PaymentResguardCopyPolicy::assertMandatoryAddress(')
    && str_contains($transport, 'PaymentResguardCopyPolicy::bccForEnvironment(')
    && str_contains($transport, '$mail->addBCC($archiveCopy);')
    && substr_count($transport, '$mail->send()') === 1,
    'receipt transport uses one SMTP envelope and no arbitrary BCC');
$ok(str_contains($course, 'strtolower($devRecipient) === PaymentResguardCopyPolicy::EMAIL')
    && str_contains($transport, 'strtolower($qa) === PaymentResguardCopyPolicy::EMAIL'),
    'DEV QA mailbox cannot accidentally equal the live Resguard mailbox');
$ok(!str_contains($pack, 'new PaymentResguardReceiptNotice')
    && !str_contains($group, 'new PaymentResguardReceiptNotice')
    && !str_contains($scoped, 'new PaymentResguardReceiptNotice')
    && !str_contains($worker, 'PaymentResguardReceiptNotice::CODE'),
    'no redundant receipt Resguard outbox producer or worker');
$ok(str_contains($invoicePack, '&$notificationResult')
    && str_contains($invoicePack, '$notificationResult = $this->packNotifications->enqueue('),
    'legacy PACK original mail remains inside the fiscal transaction');
$ok(str_contains($policy, 'private const ACCEPTED = [];')
    && !str_contains($planner, 'COURSE_TPV_RESGUARD|ORDER'),
    'legacy course planner cannot independently resend a successful-payment Resguard copy');

$manifest = json_decode($get('config/pay-domain-deployment.json'), true, 512, JSON_THROW_ON_ERROR);
$ok(in_array('src/Service/PaymentResguardCopyPolicy.php', $manifest['sifFiles'] ?? [], true)
    && !in_array('src/Service/PaymentResguardReceiptNotice.php', $manifest['sifFiles'] ?? [], true)
    && !in_array('src/Service/PaymentResguardReceiptComposer.php', $manifest['sifFiles'] ?? [], true),
    'PAY deployment includes the BCC policy, not obsolete staff mailers');

// Check real source syntax offline, without DB, HTTP, SMTP or filesystem mutation.
foreach ([
    'src/Service/PaymentResguardCopyPolicy.php',
    'src/Service/PrivatePaymentNotificationWorker.php',
    'src/Service/NotificationPhpMailerTransport.php',
    'src/Service/CourseLegacyNoticePolicy.php',
    'src/Service/CourseLegacyNoticeOutboxPlanner.php',
    'src/Service/RedsysPackInvoiceService.php',
    'scripts/process-course-notification-outbox.php',
] as $file) {
    token_get_all($get($file), TOKEN_PARSE);
    ++$checks;
}

echo "UC058 mandatory same-worker BCC: {$checks} PASS; no MySQL/SMTP\n";
