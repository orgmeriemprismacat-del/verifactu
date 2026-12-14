<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Service\PrivatePaymentNotificationWorker as Worker;
use Prisma\Sif\Service\CronWorkerAlertMonitor;
use Prisma\Sif\Service\NotificationPhpMailerTransport as Transport;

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
    'SIF_GIFT_CARD_RECOVERY_ENABLED'=>'0',
];
$before = [];
foreach ($vars as $key => $value) {
    $before[$key] = getenv($key);
    putenv($key . '=' . $value);
}
try {
    expectGiftSmtp(Worker::GIFT_RECEIPT_CODES === ['GIFT_PAYMENT_CONFIRMED', 'GIFT_CARD_RESEND', 'GIFT_PAYMENT_RESGUARD'], 'REGAL exact scope');
    expectGiftSmtp(!array_intersect(Worker::GIFT_RECEIPT_CODES, Worker::PAYMENT_RECEIPT_CODES), 'REGAL excluded from PACK/GRUP scope');
    expectGiftSmtp(Worker::giftSmtpReady(), 'DEV with matching QA recipient and explicit gates');
    expectGiftSmtp(!Worker::legacyGiftReceiptMode(), 'cutover ON cannot fall back to old receipt route');
    putenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED=0');
    putenv('SIF_POSTPAYMENT_GIFT_SMTP_ENABLED=0');
    putenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED=0');
    expectGiftSmtp(Worker::legacyGiftReceiptMode(), 'old DEV receipt route does not require new cutover/drain/cron flags');
    expectGiftSmtp(!Worker::giftSmtpReady(), 'dedicated REGAL cron remains blocked with cutover OFF');
    putenv('SIF_NOTIFICATION_SMTP_ENABLED=0');
    expectGiftSmtp(!Worker::legacyGiftReceiptMode(), 'old route never bypasses global SMTP authorization');
    putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');
    foreach (['preproduction', 'production'] as $env) {
        putenv('SIF_ENV=' . $env);
        expectGiftSmtp(!Worker::legacyGiftReceiptMode(), $env . ' legacy route requires existing explicit authorization');
        putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=1');
        expectGiftSmtp(Worker::legacyGiftReceiptMode(), $env . ' legacy route preserves existing authorization');
        expectGiftSmtp(!Worker::giftSmtpReady(), $env . ' new REGAL scope still disabled');
        putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=0');
    }
    foreach (['test', 'local'] as $env) {
        putenv('SIF_ENV=' . $env);
        expectGiftSmtp(!Worker::legacyGiftReceiptMode(), $env . ' old route blocked');
    }
    putenv('SIF_ENV=development');
    putenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED=invalid');
    expectGiftSmtp(!Worker::legacyGiftReceiptMode(), 'invalid cutover flag cannot authorize legacy route');
    putenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED=1');
    putenv('SIF_POSTPAYMENT_GIFT_SMTP_ENABLED=1');
    putenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED=1');
    // Pure structural guard: the exact same provenance filter must be used
    // both before batch LIMIT and before a UUID claim. MySQL execution is
    // covered separately in deployment QA.
    $source = file_get_contents(__DIR__ . '/../src/Service/PrivatePaymentNotificationWorker.php');
    expectGiftSmtp(is_string($source)
        && substr_count($source, 'self::legacyGiftReceiptPredicate()') === 2,
        'batch and UUID share provenance predicate');
    expectGiftSmtp(str_contains($source, "JSON_CONTAINS_PATH(i.SNAPSHOT_JSON, 'one'")
        && str_contains($source, 'confirmed_gift_scope')
        && str_contains($source, 'fiscal_checkout_evidence'),
        'frozen cutover evidence prevents fallback');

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
    putenv('SIF_ENV=production');
    expectGiftSmtp(Worker::giftSmtpReady(), 'PROD explicitly authorized');
    expectGiftSmtp(\Prisma\Sif\Service\GiftPaymentResguard::smtpAllowed(), 'PROD authorized gift archive');
    foreach (['SIF_NOTIFICATION_ALLOW_PRODUCTION','SIF_POSTPAYMENT_GIFT_SMTP_ENABLED','SIF_REDSYS_GIFT_CUTOVER_ENABLED','SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED','SIF_NOTIFICATION_SMTP_ENABLED'] as $key) {
        putenv($key . '=0');
        expectGiftSmtp(!Worker::giftSmtpReady(), 'PROD ' . $key . ' OFF blocks');
        expectGiftSmtp(!\Prisma\Sif\Service\GiftPaymentResguard::smtpAllowed(), 'PROD archive follows gift gates');
        putenv($key . '=1');
    }
    $purchase = 'NOTIFY|GIFT_PAYMENT_CONFIRMED|ORDER:1234';
    $resguard = 'NOTIFY|GIFT_PAYMENT_RESGUARD|ORDER:1234';
    $resend = 'UC017|GIFT_CARD_RESEND|synthetic';
    expectGiftSmtp(Transport::giftReceiptProductionAllowed($purchase, 'production', true), 'PROD dedicated purchase permitted');
    expectGiftSmtp(Transport::giftReceiptProductionAllowed($resguard, 'production', true), 'PROD dedicated resguard permitted');
    expectGiftSmtp(!Transport::giftReceiptProductionAllowed($resend, 'production', true), 'PROD resend flag OFF blocks');
    putenv('SIF_GIFT_CARD_RECOVERY_ENABLED=1');
    expectGiftSmtp(Transport::giftReceiptProductionAllowed($resend, 'production', true), 'PROD authorized resend permitted');
    foreach ([$purchase, $resguard, $resend] as $messageKey) {
        expectGiftSmtp(!Transport::giftReceiptProductionAllowed($messageKey, 'production', false), 'PROD generic scope blocks new REGAL');
        expectGiftSmtp(!Transport::giftReceiptProductionAllowed($messageKey, 'preproduction', true), 'PROD transport environment mismatch blocks');
        foreach (['SIF_NOTIFICATION_ALLOW_PRODUCTION','SIF_POSTPAYMENT_GIFT_SMTP_ENABLED','SIF_REDSYS_GIFT_CUTOVER_ENABLED','SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED','SIF_NOTIFICATION_SMTP_ENABLED'] as $key) {
            putenv($key . '=0');
            expectGiftSmtp(!Transport::giftReceiptProductionAllowed($messageKey, 'production', true), 'PROD transport ' . $key . ' OFF blocks');
            putenv($key . '=1');
        }
    }
    putenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED=0');
    expectGiftSmtp(Transport::giftReceiptProductionAllowed($purchase, 'production', false), 'PROD historical purchase route preserved subject to worker provenance');
    expectGiftSmtp(!Transport::giftReceiptProductionAllowed($resguard, 'production', false), 'PROD historical route excludes resguard');
    expectGiftSmtp(!Transport::giftReceiptProductionAllowed($resend, 'production', false), 'PROD historical route excludes resend');
    putenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED=1');
    putenv('SIF_ENV=preproduction');
    expectGiftSmtp(!Transport::giftReceiptProductionAllowed($purchase, 'production', true), 'PROD transport cannot use PRE runtime');
    putenv('SIF_ENV=production');
    expectGiftSmtp(Transport::giftReceiptProductionAllowed('NOTIFY|REDSYS_DENIED|OTHER|ORDER:1234', 'production', false), 'KO stays under independent transport policy');
    expectGiftSmtp(!\Prisma\Sif\Service\CourseLegacyNoticePolicy::smtpRecipientPolicyReady(), 'PROD does not enable non-gift QA policy');
    foreach (['test', 'local'] as $env) {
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
