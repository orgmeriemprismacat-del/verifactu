<?php
declare(strict_types=1);

/**
 * Regression for the consolidated status/journal integration.
 * No real DB, signature verification or fiscal operation. No automatic recovery, bank lookup or payment writes.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../src/autoload.php';
require __DIR__ . '/Support/Assert.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysCoursePaymentStatusService;
use Prisma\Sif\Tests\Support\Assert;

final class Uc063JournalStatusPdo extends PDO
{
    public int $reads = 0;
    public function __construct(public array $intent, public ?array $notification, public ?array $job, public array $evidence) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!preg_match('/^\s*SELECT\b/i', $query)) throw new RuntimeException('Only SELECT allowed');
        foreach ([
            'redsys_signed_callback_evidence' => $this->evidence,
            'redsys_payment_intent' => [$this->intent],
            'redsys_notifications' => $this->notification === null ? [] : [
                $this->notification + ['DS_ORDER' => $this->intent['DS_ORDER'] ?? null]
            ],
            'redsys_callback_queue' => $this->job === null ? [] : [
                $this->job + ['NOTIFICATION_ID' => $this->notification['ID'] ?? null,
                    'UUID_INTENT' => $this->intent['UUID_INTENT'] ?? null]
            ],
        ] as $table => $rows) {
            if (preg_match('/\bFROM\s+' . $table . '\b/i', $query)) {
                return new Uc063JournalStatusStatement($this, $rows);
            }
        }
        throw new RuntimeException('Unexpected SELECT in journal probe');
    }
}
final class Uc063JournalStatusStatement extends PDOStatement
{
    public function __construct(private Uc063JournalStatusPdo $db, private array $rows) {}
    public function execute(?array $params = null): bool { $this->db->reads++; return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    { return $this->rows[0] ?? false; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function fetchColumn(int $column = 0): mixed
    { return isset($this->rows[0]) ? (array_values($this->rows[0])[$column] ?? false) : false; }
}
$service = new RedsysCoursePaymentStatusService(new RedsysPaymentIntentRepository(),
    new RedsysNotificationRepository(), new RedsysCallbackQueueRepository(new UuidGenerator()));
$order = '0630Journal1';
$intent = ['DS_ORDER' => $order, 'UUID_INTENT' => '11111111-1111-4111-8111-111111111111',
    'SOURCE_TYPE' => 'CURS', 'IDPAG' => 701,
    'EXPECTED_AMOUNT' => '12.30', 'CURRENCY' => 'EUR', 'TERMINAL' => '1',
    'STATUS' => 'PENDING', 'EXPIRES_AT' => '2099-01-01 00:00:00'];
$notification = ['ID' => 17, 'DS_ORDER' => $order, 'STATUS' => 'VALIDATED',
    'IMPORT' => '12.30', 'RESPONSE_CODE' => '0000', 'SIGNATURE_VALID' => 1,
    'PAYLOAD_HASH' => str_repeat('a', 64)];
$job = ['STATUS' => 'PROCESSED', 'UUID_FACTURA' => '11111111-1111-4111-8111-111111111111',
    'UUID_PAYMENT' => '22222222-2222-4222-8222-222222222222',
    'RESULT_JSON' => '{"ok":true,"uuid_factura":"11111111-1111-4111-8111-111111111111","uuid_payment":"22222222-2222-4222-8222-222222222222"}'];
$captured = ['STATUS' => 'CAPTURED', 'PAYLOAD_HASH' => str_repeat('a', 64),
    'IMPORT' => '12.30', 'RESPONSE_CODE' => '0000'];
$review = array_replace($captured, ['STATUS' => 'REVIEW_REQUIRED']);
$rejected = array_replace($notification, ['STATUS' => 'ERROR', 'RESPONSE_CODE' => '0190']);
$cases = [
    ['captured-confirmed-coherent', $notification, $job, [$captured], 'CONFIRMED'],
    ['captured-unrecognized-intent', $notification, $job, [$captured], 'REVIEW', 'UNKNOWN'],
    ['captured-unrecognized-bank-notification',
        array_replace($notification, ['STATUS' => 'GARBAGE']), $job, [], 'REVIEW'],
    ['captured-unrecognized-queue-status', $notification,
        array_replace($job, ['STATUS' => 'GARBAGE']), [$captured], 'REVIEW'],
    ['captured-queue-retry', $notification,
        array_replace($job, ['STATUS' => 'RETRY']), [$captured], 'PROCESSING'],
    ['captured-queue-result-contradictory-status', $notification,
        array_replace($job, ['RESULT_JSON' => '{"ok":true,"status":"INCIDENT","uuid_factura":"11111111-1111-4111-8111-111111111111","uuid_payment":"22222222-2222-4222-8222-222222222222"}']),
        [$captured], 'REVIEW'],
    ['captured-queue-other-intent', $notification,
        array_replace($job, ['UUID_INTENT' => '22222222-2222-4222-8222-222222222222']),
        [$captured], 'REVIEW'],
    ['captured-queue-other-notification', $notification,
        array_replace($job, ['NOTIFICATION_ID' => 18]), [$captured], 'REVIEW'],
    ['captured-queue-false-result', $notification,
        array_replace($job, ['RESULT_JSON' => '{"ok":false}']), [$captured], 'REVIEW'],
    ['captured-queue-result-payment-mismatch', $notification,
        array_replace($job, ['RESULT_JSON' => '{"ok":true,"uuid_factura":"11111111-1111-4111-8111-111111111111","uuid_payment":"33333333-3333-4333-8333-333333333333"}']),
        [$captured], 'REVIEW'],
    ['captured-queue-result-missing', $notification,
        array_replace($job, ['RESULT_JSON' => null]), [$captured], 'REVIEW'],
    ['captured-case-alias-in-notification',
        array_replace($notification, ['DS_ORDER' => '0630journal1']),
        $job, [$captured], 'REVIEW'],
    ['captured-contradictory-notification-order',
        array_replace($notification, ['DS_ORDER' => '0630Journal2']),
        $job, [$captured], 'REVIEW'],
    ['captured-missing-notification-order',
        array_replace($notification, ['DS_ORDER' => null]),
        $job, [$captured], 'REVIEW'],
    ['captured-matching-notification-idpag',
        array_replace($notification, ['IDPAG' => 701]),
        $job, [$captured], 'CONFIRMED'],
    ['captured-contradictory-notification-idpag',
        array_replace($notification, ['IDPAG' => 702]),
        $job, [$captured], 'REVIEW'],
    ['captured-floating-notification-idpag',
        array_replace($notification, ['IDPAG' => 701.0]),
        $job, [$captured], 'REVIEW'],
    ['captured-leading-zero-notification-idpag',
        array_replace($notification, ['IDPAG' => '0701']),
        $job, [$captured], 'REVIEW'],
    ['captured-ko-coherent', $rejected, null, [array_replace($captured, ['RESPONSE_CODE' => '0190'])], 'REJECTED'],
    ['captured-without-notification', null, null, [$captured], 'REVIEW'],
    ['captured-hash-mismatch', $notification, $job, [array_replace($captured, ['PAYLOAD_HASH' => str_repeat('b', 64)])], 'REVIEW'],
    ['captured-amount-mismatch', $notification, $job, [array_replace($captured, ['IMPORT' => '12.31'])], 'REVIEW'],
    ['captured-response-mismatch', $notification, $job, [array_replace($captured, ['RESPONSE_CODE' => '0190'])], 'REVIEW'],
    ['captured-invalid-hash', $notification, $job, [array_replace($captured, ['PAYLOAD_HASH' => 'bad'])], 'REVIEW'],
    ['captured-unsigned-notification', array_replace($notification, ['SIGNATURE_VALID' => 0]), $job, [$captured], 'REVIEW'],
    ['unknown-custody-state', $notification, $job, [array_replace($captured, ['STATUS' => 'UNKNOWN'])], 'REVIEW'],
    ['captured-invalid-amount', $notification, $job, [array_replace($captured, ['IMPORT' => 'bad'])], 'REVIEW'],
    ['legacy-pending-without-journal', null, null, [], 'PENDING'],
    ['legacy-confirmed-without-journal', $notification, $job, [], 'CONFIRMED'],
    ['legacy-wrong-bank-amount-no-journal', array_replace($notification, ['IMPORT' => '12.31']),
        $job, [], 'REVIEW'],
    ['legacy-floating-bank-amount-no-journal', array_replace($notification, ['IMPORT' => 12.3]),
        $job, [], 'REVIEW'],
    ['legacy-wrong-bank-currency-no-journal', array_replace($notification, ['CURRENCY_CODE' => '840']),
        $job, [], 'REVIEW'],
    ['legacy-wrong-bank-terminal-no-journal', array_replace($notification, ['TERMINAL' => '2']),
        $job, [], 'REVIEW'],
    ['legacy-wrong-bank-response-no-journal', array_replace($notification, ['RESPONSE_CODE' => '0190']),
        $job, [], 'REVIEW'],
    ['legacy-wrong-bank-rejected-no-journal', array_replace($rejected, ['RESPONSE_CODE' => '0000']),
        null, [], 'REVIEW'],
    ['legacy-optional-bank-identity-null-no-journal',
        array_replace($notification, ['CURRENCY_CODE' => null, 'TERMINAL' => null, 'RESPONSE_CODE' => null]),
        $job, [], 'CONFIRMED'],
    ['legacy-rejected-without-journal', $rejected, null, [], 'REJECTED'],
    ['legacy-unsigned-confirmed-without-journal',
        array_replace($notification, ['SIGNATURE_VALID' => 0]), $job, [], 'REVIEW'],
    ['legacy-no-signature-confirmed-without-journal',
        array_replace($notification, ['SIGNATURE_VALID' => null]), $job, [], 'REVIEW'],
    ['legacy-unsigned-ko-without-journal',
        array_replace($rejected, ['SIGNATURE_VALID' => 0]), null, [], 'REVIEW'],
    ['legacy-signed-string-flag-without-journal',
        array_replace($notification, ['SIGNATURE_VALID' => '1']), $job, [], 'CONFIRMED'],
    ['quarantine-before-notification', null, null, [$review], 'REVIEW'],
    ['quarantine-after-confirmed', $notification, $job, [$review], 'REVIEW'],
    ['quarantine-after-rejected', $rejected, null, [$review], 'REVIEW'],
    ['conflicting-captured-receipts', $notification, $job,
        [$captured, array_replace($captured, ['PAYLOAD_HASH' => str_repeat('b', 64)])], 'REVIEW'],
];
$passed = 0; $failed = 0;
foreach (['CURS', 'USOC_ALUMNE'] as $source) {
    foreach ($cases as $case) {
        [$label, $n, $q, $rows, $expected] = $case;
        $intentStatus = $case[5] ?? 'PENDING';
        try {
            $db = new Uc063JournalStatusPdo(array_replace($intent, ['SOURCE_TYPE' => $source, 'STATUS' => $intentStatus]), $n, $q, $rows);
            $result = $service->status($db, $order, 701);
            Assert::same($expected, $result['status']);
            if (in_array($label, [
                'captured-queue-other-intent',
                'captured-queue-other-notification',
                'captured-queue-false-result',
                'captured-queue-result-payment-mismatch',
                'captured-queue-result-missing',
                'captured-queue-result-contradictory-status',
                'legacy-wrong-bank-amount-no-journal',
                'legacy-floating-bank-amount-no-journal',
                'legacy-wrong-bank-currency-no-journal',
                'legacy-wrong-bank-terminal-no-journal',
                'legacy-wrong-bank-response-no-journal',
                'legacy-wrong-bank-rejected-no-journal',
                'captured-case-alias-in-notification',
                'captured-contradictory-notification-order',
                'captured-missing-notification-order',
                'captured-contradictory-notification-idpag',
                'captured-floating-notification-idpag',
                'captured-leading-zero-notification-idpag',
            ], true)) {
                // A corrupted notification must not permit access to
                // another callback's processed queue/job.
                Assert::same(str_starts_with($label, 'captured-queue-') ? 4 : 3, $db->reads);
                Assert::same(null, $result['uuid_factura']);
                Assert::same(null, $result['uuid_payment']);
            }
            echo '[PASS] ' . $source . ':' . $label . PHP_EOL; $passed++;
        } catch (Throwable $error) {
            echo '[FAIL] ' . $source . ':' . $label . ': ' . $error->getMessage() . PHP_EOL; $failed++;
        }
    }
    try {
        $db = new Uc063JournalStatusPdo(array_replace($intent, ['SOURCE_TYPE' => $source]), $notification, $job, [$review]);
        Assert::throws(SifException::class, static fn () => $service->status($db, $order, 999), 404);
        Assert::same(1, $db->reads); // Identity failure must not inspect unrelated bank evidence.
        echo '[PASS] ' . $source . ':wrong-idpag-before-evidence' . PHP_EOL; $passed++;
    } catch (Throwable $error) {
        echo '[FAIL] ' . $source . ':wrong-idpag-before-evidence: ' . $error->getMessage() . PHP_EOL; $failed++;
    }
}
echo $passed . ' passed, ' . $failed . ' failed' . PHP_EOL;
exit($failed === 0 && $passed === count($cases) * 2 + 2 ? 0 : 1);
