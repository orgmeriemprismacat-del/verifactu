<?php

declare(strict_types=1);

/**
 * No DB, no SMTP, no network. Ensures supplemental worker ownership cannot
 * overlap with main's existing COURSE worker or WEB gift sender.
 * GRUP is receipt-only; it never attaches individual fiscal invoices.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\PrivatePaymentNotificationWorker;
use Prisma\Sif\Service\NotificationPhpMailerTransport;

$cls = new ReflectionClass(PrivatePaymentNotificationWorker::class);
$codes = $cls->getConstant('APPROVED_CODES');
if ($codes !== [
    'PACK_PAYMENT_CONFIRMED',
    'PACK_RECEIPT_CONFIRMED',
    'GROUP_RECEIPT_CONFIRMED',
    'GIFT_PAYMENT_CONFIRMED',
]) {
    throw new RuntimeException('Supplemental SMTP worker template ownership changed');
}

$base = dirname(__DIR__);
foreach (['Exception.php', 'PHPMailer.php', 'SMTP.php'] as $f) {
    if (!is_file($base . '/vendor/phpmailer/src/' . $f)) {
        throw new RuntimeException('Main SIF vendor PHPMailer is missing: ' . $f);
    }
}
$manifest = json_decode(
    (string) file_get_contents($base . '/config/pay-domain-deployment.json'),
    true,
    512,
    JSON_THROW_ON_ERROR
);
foreach ([
    'src/Service/NotificationMailComposer.php',
    'src/Service/NotificationMailTransportInterface.php',
    'src/Service/NotificationManualAcceptanceReconciliationService.php',
    'src/Service/NotificationPhpMailerTransport.php',
    'src/Service/NotificationPreSendRetryService.php',
    'src/Service/PrivatePaymentNotificationWorker.php',
    'scripts/run-payment-notifications.php',
] as $file) {
    if (count(array_filter($manifest['sifFiles'] ?? [], static fn(string $v): bool =>
        $v === $file)) !== 1) {
        throw new RuntimeException('FTP manifest missing or duplicates runtime file ' . $file);
    }
}
$blocked = false;
try {
    new NotificationPhpMailerTransport([
        'env' => 'development',
        'host' => 'smtp.example.test',
        'username' => 'fake',
        'password' => 'fake',
        'from_email' => 'prisma@example.test',
        // No DEV recipient: constructor must reject BEFORE transport exists.
    ]);
} catch (RuntimeException $ex) {
    $blocked = str_contains($ex->getMessage(), 'DEV SMTP test recipient');
}
if (!$blocked) {
    throw new RuntimeException('DEV SMTP accepted missing QA recipient');
}
$blocked = false;
try {
    new NotificationPhpMailerTransport([
        'env' => 'test',
        'host' => 'smtp.example.test',
        'username' => 'fake',
        'password' => 'fake',
        'from_email' => 'prisma@example.test',
    ]);
} catch (RuntimeException $ex) {
    $blocked = str_contains($ex->getMessage(), 'prohibited');
}
if (!$blocked) {
    throw new RuntimeException('SIF_ENV=test opened real SMTP transport');
}
echo "UC019 ownership/vendor/manifest/DEV QA/test SMTP contract PASS (no DB or mail)\n";
