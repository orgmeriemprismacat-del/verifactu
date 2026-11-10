<?php

declare(strict_types=1);

/**
 * Explicit scoped worker SMTP pre-I/O gate, no DB, PHPMailer or transport.
 */
if (PHP_SAPI !== 'cli' || count($argv) !== 1) exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\PrivatePaymentNotificationWorker;

$reflection = new ReflectionClass(PrivatePaymentNotificationWorker::class);
$worker = $reflection->newInstanceWithoutConstructor();
$scope = $reflection->getProperty('legacyCourseScope');
$scope->setValue($worker, true);
$gate = $reflection->getMethod('assertLegacyCourseSmtpEnabled');
$passed = 0;
$assert = static function (bool $expectedAllow, string $label) use ($gate, $worker, &$passed): void {
    $allowed = false;
    try {
        $gate->invoke($worker, true);
        $allowed = true;
    } catch (LogicException) {
        $allowed = false;
    }
    if ($allowed !== $expectedAllow) throw new RuntimeException('FAIL ' . $label);
    ++$passed;
    echo 'PASS ', $label, PHP_EOL;
};

putenv('SIF_ENV=development');
putenv('SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED=1');
putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');
putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@example.test');
putenv('SIF_COURSE_LEGACY_NOTICES_START_AT=2026-11-11 00:00:00');
$assert(true, 'authorized DEV QA scoped worker guard');

putenv('SIF_COURSE_LEGACY_NOTICES_START_AT');
$assert(false, 'missing migration cutoff blocks worker before DB');
putenv('SIF_COURSE_LEGACY_NOTICES_START_AT=2026-02-30 00:00:00');
$assert(false, 'nonexistent cutoff date blocks worker');
putenv('SIF_COURSE_LEGACY_NOTICES_START_AT=2026-11-11 00:00:00');

putenv('SIF_DEV_SMTP_TEST_RECIPIENT=not-an-email');
$assert(false, 'invalid QA recipient blocks worker');
putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@example.test');

putenv('SIF_NOTIFICATION_SMTP_ENABLED=0');
$assert(false, 'global SMTP opt-in is mandatory');
putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');

putenv('SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED=0');
$assert(false, 'scoped course legacy opt-in is mandatory');
putenv('SIF_COURSE_LEGACY_NOTICE_SMTP_DEV_ENABLED=1');

putenv('SIF_ENV=production');
$assert(false, 'scoped worker never sends in production');
putenv('SIF_ENV=development');

echo "UC058 scoped SMTP pre-I/O gate: {$passed}/7 checks PASS, no I/O\n";
