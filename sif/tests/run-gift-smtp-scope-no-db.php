<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Service\PrivatePaymentNotificationWorker as Worker;
use Prisma\Sif\Service\CronWorkerAlertMonitor;

function expectGiftSmtp(bool $condition, string $label): void {
    if (!$condition) throw new RuntimeException($label);
    echo "PASS: $label\n";
}

$vars = [
    'SIF_ENV'=>'development',
    'SIF_POSTPAYMENT_GIFT_SMTP_ENABLED'=>'1',
    'SIF_REDSYS_GIFT_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED'=>'1',
    'SIF_NOTIFICATION_SMTP_ENABLED'=>'1',
    'SIF_DEV_SMTP_TEST_RECIPIENT'=>'qa@example.test',
    'WEB_DEV_SMTP_MODE'=>'redirect',
    'WEB_DEV_SMTP_TEST_RECIPIENT'=>'qa@example.test',
    'SIF_NOTIFICATION_ALLOW_PRODUCTION'=>'0',
];
$before = [];
foreach ($vars as $key => $value) {
    $before[$key] = getenv($key);
    putenv($key . '=' . $value);
}
try {
    expectGiftSmtp(Worker::GIFT_RECEIPT_CODES === ['GIFT_PAYMENT_CONFIRMED', 'GIFT_CARD_RESEND'], 'REGAL exact scope');
    expectGiftSmtp(!array_intersect(Worker::GIFT_RECEIPT_CODES, Worker::PAYMENT_RECEIPT_CODES), 'REGAL excluded from PACK/GRUP scope');
    expectGiftSmtp(Worker::giftSmtpReady(), 'DEV with matching QA recipient and explicit gates');
    foreach (['SIF_POSTPAYMENT_GIFT_SMTP_ENABLED','SIF_REDSYS_GIFT_CUTOVER_ENABLED','SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED','SIF_NOTIFICATION_SMTP_ENABLED'] as $key) {
        putenv($key . '=0');
        expectGiftSmtp(!Worker::giftSmtpReady(), $key . ' OFF blocks');
        putenv($key . '=1');
    }
    putenv('WEB_DEV_SMTP_TEST_RECIPIENT=other@example.test');
    expectGiftSmtp(!Worker::giftSmtpReady(), 'DEV QA mismatch blocks');
    putenv('WEB_DEV_SMTP_TEST_RECIPIENT=qa@example.test');
    putenv('SIF_ENV=preproduction');
    expectGiftSmtp(!Worker::giftSmtpReady(), 'PRE requires real delivery authorization');
    putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=1');
    expectGiftSmtp(Worker::giftSmtpReady(), 'PRE explicitly authorized');
    foreach (['production', 'test', 'local'] as $env) {
        putenv('SIF_ENV=' . $env);
        expectGiftSmtp(!Worker::giftSmtpReady(), $env . ' blocked');
    }
    expectGiftSmtp(CronWorkerAlertMonitor::parseExpected('correus-confirmacio-pagament-regal:20')
        === ['correus-confirmacio-pagament-regal-last.json'=>1200], 'REGAL heartbeat registered');
} finally {
    foreach ($before as $key => $value) {
        putenv($value === false ? $key : $key . '=' . $value);
    }
}
