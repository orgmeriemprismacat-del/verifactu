<?php

declare(strict_types=1);

/**
 * DEV PACK/GRUP Comvive receipt SMTP: scope + disabled/invalid-config tests.
 * No real MySQL, WEB, SMTP, PHPMailer send, bank or fiscal mutations.
 *
 * php sif/tests/run-uc058-comvive-receipt-mail-scope-no-db.php
 */
if (PHP_SAPI !== 'cli' || !function_exists('proc_open')) {
    fwrite(STDERR, "UC058_RECEIPT_TEST_REQUIRES_CLI\n");
    exit(1);
}

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\{
    PrivatePaymentNotificationWorker,
    NotificationOutboxDeliveryService,
    NotificationMailComposer,
    CourseLegacyNoticePolicy
};

final class Uc058ReceiptPdo extends PDO
{
    public array $queries = [];
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        return new Uc058ReceiptStatement();
    }
}
final class Uc058ReceiptStatement extends PDOStatement
{
    public function __construct() {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
    public function errorCode(): ?string { return '00000'; }
}

$passed = 0;
$worker = static fn (?array $scope): PrivatePaymentNotificationWorker =>
    new PrivatePaymentNotificationWorker(
        new NotificationOutboxDeliveryService(new UuidGenerator()),
        new NotificationMailComposer(), null, $scope
    );

$receipt = $worker(PrivatePaymentNotificationWorker::PAYMENT_RECEIPT_CODES);
$db = new Uc058ReceiptPdo();
if ($receipt->runBatch($db, $db, '', 20, false) !== [] || count($db->queries) !== 1) {
    throw new RuntimeException('Receipt worker tried to do more than an empty scope query');
}
$query = $db->queries[0];
foreach (PrivatePaymentNotificationWorker::PAYMENT_RECEIPT_CODES as $code) {
    if (!str_contains($query, "'" . $code . "'")) {
        throw new RuntimeException('Missing receipt type ' . $code);
    }
}
foreach ([
    'COURSE_PAYMENT_CONFIRMED', 'COURSE_TPV_GESTIO', 'GIFT_PAYMENT_CONFIRMED',
    'COURSE_CHANGE_CONFIRMED', 'UC049_FISCAL_INVOICE',
    'UC049_DEV_INVOICE_QA'
] as $forbidden) {
    if (str_contains($query, "'" . $forbidden . "'")) {
        throw new RuntimeException('Wrong SMTP worker scope includes ' . $forbidden);
    }
}
echo "[PASS] only committed PACK/GRUP receipt types can be claimed\n";
$passed++;

$worker(CourseLegacyNoticePolicy::acceptedCodes()); // Compatibility with existing worker.
echo "[PASS] existing CURS-legacy scope remains allowed\n";
$passed++;

try {
    $worker(['COURSE_PAYMENT_CONFIRMED']);
    throw new RuntimeException('Unapproved COURSE scope was allowed');
} catch (InvalidArgumentException) {
    echo "[PASS] caller cannot select an unapproved arbitrary scope\n";
    $passed++;
}

$wrapper = (string) file_get_contents(
    dirname(__DIR__) . '/scripts/comvive-postpayment-receipt-mail.php'
);
$recorder = (string) file_get_contents(
    dirname(__DIR__) . '/src/Service/PostPaymentCronResultRecorder.php'
);
$manifest = json_decode((string) file_get_contents(
    dirname(__DIR__) . '/config/pay-domain-deployment.json'
), true, 512, JSON_THROW_ON_ERROR);
token_get_all($wrapper, TOKEN_PARSE);
if (!str_contains($wrapper, 'CoursePaymentLegacySmtpProfile')
    || !str_contains($wrapper, "'development'")
    || !str_contains($wrapper, 'PAYMENT_RECEIPT_CODES')
    || !str_contains($wrapper, 'SIF_POSTPAYMENT_RECEIPT_SMTP_DEV_ENABLED')
    || !str_contains($wrapper, 'SIF_DEV_SMTP_TEST_RECIPIENT')
    || !str_contains($wrapper, "'RECEIPT_SMTP_QA'")
    || str_contains($wrapper, 'SIF_SMTP_PASSWORD')
    || !str_contains($recorder, "'RECEIPT_SMTP_QA' => 'postpayment-receipt-mail-last.json'")
    || count(array_filter($manifest['sifFiles'] ?? [],
        static fn ($s) => $s === 'scripts/comvive-postpayment-receipt-mail.php')) !== 1
) {
    throw new RuntimeException('Receipt CLI/manifest/SMTP source wiring invalid');
}
echo "[PASS] original WEB params + QA-only release wiring\n";
$passed++;

$fixture = sys_get_temp_dir() . '/uc058-receipt-cron-' . bin2hex(random_bytes(8));
try {
    foreach (['', '/scripts', '/src', '/src/Service', '/config', '/private'] as $dir) {
        if (!is_dir($fixture . $dir) && !mkdir($fixture . $dir, 0700)) {
            throw new RuntimeException('Unable to make isolated fixture');
        }
    }
    if (!copy(dirname(__DIR__) . '/scripts/comvive-postpayment-receipt-mail.php',
        $fixture . '/scripts/comvive-postpayment-receipt-mail.php')
        || !copy(dirname(__DIR__) . '/src/Service/PostPaymentCronResultRecorder.php',
            $fixture . '/src/Service/PostPaymentCronResultRecorder.php')
        || !copy(dirname(__DIR__) . '/src/Service/CronLogFileNamer.php',
            $fixture . '/src/Service/CronLogFileNamer.php')
        || !copy(dirname(__DIR__) . '/src/autoload.php',
            $fixture . '/src/autoload.php')
        || !copy(dirname(__DIR__) . '/src/Service/CourseLegacyNoticePolicy.php',
            $fixture . '/src/Service/CourseLegacyNoticePolicy.php')) {
        throw new RuntimeException('Receipt fixture missing wrapper/recorder');
    }
    file_put_contents($fixture . '/config/sif.php',
        "<?php\nputenv('SIF_ENV=development');"
        . "\nreturn ['env'=>'development'];\n");
    foreach ([
        ['off', '0', '', 'RECEIPT_SMTP_DEV_DISABLED', 0],
        ['missing_qa', '1', '', 'RECEIPT_SMTP_QA_NOT_READY', 1],
        // Forces the PHP autoloader to resolve CourseLegacyNoticePolicy before SMTP.
        ['web_mock', '1', 'qa@example.test', 'RECEIPT_SMTP_QA_NOT_READY', 1],
    ] as [$name, $flag, $qa, $error, $expectedExit]) {
        $environment = getenv();
        if (!is_array($environment)) throw new RuntimeException('Missing environment');
        $environment['SIF_POSTPAYMENT_RECEIPT_SMTP_DEV_ENABLED'] = $flag;
        $environment['SIF_DEV_SMTP_TEST_RECIPIENT'] = $qa;
        $environment['SIF_NOTIFICATION_SMTP_ENABLED'] = $name === 'web_mock' ? '1' : '0';
        $environment['WEB_DEV_SMTP_MODE'] = $name === 'web_mock' ? 'mock' : '';
        $environment['WEB_DEV_SMTP_TEST_RECIPIENT'] = 'qa@example.test';

        $process = proc_open([
            PHP_BINARY, $fixture . '/scripts/comvive-postpayment-receipt-mail.php',
        ], [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
        ], $pipes, $fixture, $environment);
        if (!is_resource($process)) throw new RuntimeException('Cannot execute fixture');
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($process);

        $report = json_decode((string) file_get_contents(
            $fixture . '/private/logs/postpayment-receipt-mail-last.json'
        ), true, 512, JSON_THROW_ON_ERROR);
        if ($exit !== $expectedExit
            || ($report['status'] ?? null) !== 'BLOCKED'
            || ($report['error_code'] ?? null) !== $error
            || $stdout !== '' || $stderr !== ''
        ) throw new RuntimeException('Receipt cron unarmed protection failed: ' . $name);
        echo '[PASS] ' . $name . " cannot send or claim\n";
        $passed++;
    }
} finally {
    if (is_dir($fixture)) {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($fixture, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($fixture);
    }
}
echo "UC058 receipt Comvive CLI: {$passed} PASS / 0 FAIL (NO DB / NO SMTP)\n";
