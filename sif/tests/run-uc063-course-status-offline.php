<?php

declare(strict_types=1);

// Full canonical service/repositories, driver-free SELECT doubles only.
// No bootstrap.php, TestDatabase::fresh(), network, credentials or writes.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../src/autoload.php';
require __DIR__ . '/Support/Assert.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysCoursePaymentStatusService;
use Prisma\Sif\Tests\Support\Assert;

final class Uc063StatusReadPdo extends PDO
{
    public array $reads = [];
    public function __construct(public ?array $intent, public ?array $notification, public ?array $job) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        // Reject writes, unexpected lookups and any new SQL silently added to the reader.
        $rows = [
            'SELECT PAYLOAD_HASH, IMPORT, RESPONSE_CODE, STATUS
             FROM redsys_signed_callback_evidence
             WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?
             LIMIT 3' => null,
            'SELECT * FROM redsys_payment_intent WHERE DS_ORDER = ?' => $this->intent === null
                ? null : $this->intent + ['EXPECTED_AMOUNT' => '50.00', 'CURRENCY' => 'EUR', 'TERMINAL' => '1'],
            'SELECT * FROM redsys_notifications WHERE DS_ORDER = ?' => $this->notification === null
                ? null : $this->notification + ['DS_ORDER' => $this->intent['DS_ORDER'] ?? null,
                    'SIGNATURE_VALID' => 1, 'IMPORT' => '50.00',
                    'CURRENCY_CODE' => '978', 'TERMINAL' => '1',
                    'RESPONSE_CODE' => ($this->notification['STATUS'] ?? '') === 'ERROR' ? '0190' : '0000'],
            'SELECT * FROM redsys_callback_queue WHERE NOTIFICATION_ID = ?' => $this->job === null ? null
                : $this->job + ['UUID_INTENT' => $this->intent['UUID_INTENT'] ?? null,
                    'NOTIFICATION_ID' => $this->notification['ID'] ?? null],
        ];
        if (!array_key_exists($query, $rows)) throw new RuntimeException('Unexpected SQL: ' . $query);
        return new Uc063StatusReadStatement($this, $query, $rows[$query]);
    }
}

final class Uc063StatusReadStatement extends PDOStatement
{
    public function __construct(private Uc063StatusReadPdo $db, private string $sql, private ?array $row) {}
    public function execute(?array $params = null): bool
    {
        $this->db->reads[] = [$this->sql, $params];
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->row ?? false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    { return $this->row === null ? [] : [$this->row]; }
}

$service = new RedsysCoursePaymentStatusService(
    new RedsysPaymentIntentRepository(), new RedsysNotificationRepository(),
    new RedsysCallbackQueueRepository(new UuidGenerator())
);
$order = '0630Status01';
$base = ['DS_ORDER' => $order, 'UUID_INTENT' => '11111111-1111-4111-8111-111111111111',
    'SOURCE_TYPE' => 'CURS', 'IDPAG' => 701,
    'STATUS' => 'PENDING', 'EXPIRES_AT' => null];
$processed = ['STATUS' => 'PROCESSED', 'UUID_FACTURA' => 'invoice-anchor', 'UUID_PAYMENT' => 'payment-anchor',
    'RESULT_JSON' => '{"ok":true,"uuid_factura":"invoice-anchor","uuid_payment":"payment-anchor"}'];
$cases = [
    ['legacy-null', [], null, null, 'PENDING'],
    ['future', ['EXPIRES_AT' => '2099-01-01 00:00:00'], null, null, 'PENDING'],
    ['near-future-utc', ['EXPIRES_AT' => gmdate('Y-m-d H:i:s', time() + 3600)], null, null, 'PENDING'],
    ['near-past-utc', ['EXPIRES_AT' => gmdate('Y-m-d H:i:s', time() - 3600)], null, null, 'REVIEW'],
    ['expired', ['EXPIRES_AT' => '2000-01-01 00:00:00'], null, null, 'REVIEW'],
    ['invalid-calendar', ['EXPIRES_AT' => '2099-02-30 00:00:00'], null, null, 'REVIEW'],
    ['malformed-expiry', ['EXPIRES_AT' => 'not-a-date'], null, null, 'REVIEW'],
    ['cancelled', ['STATUS' => 'CANCELLED'], null, null, 'CANCELLED'],
    ['review', ['STATUS' => 'REVIEW'], null, null, 'REVIEW'],
    ['unknown-state', ['STATUS' => 'UNKNOWN'], null, null, 'REVIEW'],
    ['unknown-intent-after-valid-bank-processed', ['STATUS' => 'UNKNOWN'],
        ['ID' => 17, 'STATUS' => 'VALIDATED'], $processed, 'REVIEW'],
    ['unknown-intent-after-valid-bank-rejected', ['STATUS' => 'UNKNOWN'],
        ['ID' => 17, 'STATUS' => 'ERROR'], null, 'REVIEW'],
    ['received-bank-notification', [], ['ID' => 17, 'STATUS' => 'RECEIVED'], null, 'PENDING'],
    ['unknown-bank-notification', [], ['ID' => 17, 'STATUS' => 'SUSPENDED'], null, 'REVIEW'],
    ['blank-bank-notification', [], ['ID' => 17, 'STATUS' => ''], null, 'REVIEW'],
    ['bank-rejected-after-ttl', ['EXPIRES_AT' => '2000-01-01 00:00:00'], ['STATUS' => 'ERROR'], null, 'REJECTED'],
    ['review-notification', [], ['STATUS' => 'REVIEW'], null, 'REVIEW'],
    ['validated-no-job-after-ttl', ['EXPIRES_AT' => '2000-01-01 00:00:00'], ['ID' => 17, 'STATUS' => 'VALIDATED'], null, 'PROCESSING'],
    ['queued-after-ttl', ['EXPIRES_AT' => '2000-01-01 00:00:00'], ['ID' => 17, 'STATUS' => 'VALIDATED'], ['STATUS' => 'QUEUED'], 'PROCESSING'],
    ['confirmed-after-ttl', ['EXPIRES_AT' => '2000-01-01 00:00:00'], ['ID' => 17, 'STATUS' => 'VALIDATED'], $processed, 'CONFIRMED'],
    // A permissive DB collation may hand back a notification for another
    // exact order. Never read its queue job or expose its fiscal UUIDs.
    ['notification-other-case', [], ['ID' => 17, 'STATUS' => 'VALIDATED',
        'DS_ORDER' => '0630status01'], $processed, 'REVIEW'],
    ['notification-other-order', [], ['ID' => 17, 'STATUS' => 'VALIDATED',
        'DS_ORDER' => '0630Status02'], $processed, 'REVIEW'],
    ['notification-missing-order', [], ['ID' => 17, 'STATUS' => 'VALIDATED',
        'DS_ORDER' => null], $processed, 'REVIEW'],
    ['notification-matching-idpag', [], ['ID' => 17, 'STATUS' => 'VALIDATED',
        'IDPAG' => '701'], $processed, 'CONFIRMED'],
    ['notification-other-idpag', [], ['ID' => 17, 'STATUS' => 'VALIDATED',
        'IDPAG' => 702], $processed, 'REVIEW'],
    ['notification-floating-idpag', [], ['ID' => 17, 'STATUS' => 'VALIDATED',
        'IDPAG' => 701.0], $processed, 'REVIEW'],
    ['notification-leading-zero-idpag', [], ['ID' => 17, 'STATUS' => 'VALIDATED',
        'IDPAG' => '0701'], $processed, 'REVIEW'],
    ['notification-unsigned-validated', [], ['ID' => 17, 'STATUS' => 'VALIDATED',
        'SIGNATURE_VALID' => 0], $processed, 'REVIEW'],
    ['notification-missing-signature', [], ['ID' => 17, 'STATUS' => 'VALIDATED',
        'SIGNATURE_VALID' => null], $processed, 'REVIEW'],
    ['notification-unsigned-rejected', [], ['ID' => 17, 'STATUS' => 'ERROR',
        'SIGNATURE_VALID' => 0], null, 'REVIEW'],
    ['notification-valid-string-signature', [], ['ID' => 17, 'STATUS' => 'VALIDATED',
        'SIGNATURE_VALID' => '1'], $processed, 'CONFIRMED'],
    ['notification-bank-amount-mismatch', [], ['ID' => 17, 'STATUS' => 'VALIDATED',
        'IMPORT' => '50.01'], $processed, 'REVIEW'],
    ['notification-bank-amount-float', [], ['ID' => 17, 'STATUS' => 'VALIDATED',
        'IMPORT' => 50.0], $processed, 'REVIEW'],
    ['notification-bank-currency-mismatch', [], ['ID' => 17, 'STATUS' => 'VALIDATED',
        'CURRENCY_CODE' => '840'], $processed, 'REVIEW'],
    ['notification-bank-terminal-mismatch', [], ['ID' => 17, 'STATUS' => 'VALIDATED',
        'TERMINAL' => '2'], $processed, 'REVIEW'],
    ['notification-bank-accepted-with-error-code', [], ['ID' => 17, 'STATUS' => 'VALIDATED',
        'RESPONSE_CODE' => '0190'], $processed, 'REVIEW'],
    ['notification-bank-rejected-with-success-code', [], ['ID' => 17, 'STATUS' => 'ERROR',
        'RESPONSE_CODE' => '0000'], null, 'REVIEW'],
    ['notification-bank-amount-missing', [], ['ID' => 17, 'STATUS' => 'VALIDATED',
        'IMPORT' => null], $processed, 'REVIEW'],
    ['notification-bank-legacy-null-optional', [], ['ID' => 17, 'STATUS' => 'VALIDATED',
        'CURRENCY_CODE' => null, 'TERMINAL' => null, 'RESPONSE_CODE' => null],
        $processed, 'CONFIRMED'],
    ['notification-bank-intent-amount-mismatch', ['EXPECTED_AMOUNT' => '51.00'],
        ['ID' => 17, 'STATUS' => 'VALIDATED'], $processed, 'REVIEW'],
    ['notification-bank-intent-currency-mismatch', ['CURRENCY' => 'USD'],
        ['ID' => 17, 'STATUS' => 'VALIDATED'], $processed, 'REVIEW'],
    ['queue-other-intent', [], ['ID' => 17, 'STATUS' => 'VALIDATED'],
        ['STATUS' => 'PROCESSED', 'UUID_INTENT' => '22222222-2222-4222-8222-222222222222',
        'UUID_FACTURA' => 'invoice-anchor', 'UUID_PAYMENT' => 'payment-anchor'], 'REVIEW'],
    ['queue-other-notification', [], ['ID' => 17, 'STATUS' => 'VALIDATED'],
        ['STATUS' => 'PROCESSED', 'NOTIFICATION_ID' => 18,
        'UUID_FACTURA' => 'invoice-anchor', 'UUID_PAYMENT' => 'payment-anchor'], 'REVIEW'],
    ['queue-missing-intent', [], ['ID' => 17, 'STATUS' => 'VALIDATED'],
        ['STATUS' => 'PROCESSED', 'UUID_INTENT' => null,
        'UUID_FACTURA' => 'invoice-anchor', 'UUID_PAYMENT' => 'payment-anchor'], 'REVIEW'],
    ['queue-missing-result-json', [], ['ID' => 17, 'STATUS' => 'VALIDATED'],
        ['STATUS' => 'PROCESSED', 'UUID_FACTURA' => 'invoice-anchor',
         'UUID_PAYMENT' => 'payment-anchor', 'RESULT_JSON' => null], 'REVIEW'],
    ['queue-false-result-json', [], ['ID' => 17, 'STATUS' => 'VALIDATED'],
        ['STATUS' => 'PROCESSED', 'UUID_FACTURA' => 'invoice-anchor',
         'UUID_PAYMENT' => 'payment-anchor', 'RESULT_JSON' => '{"ok":false}'], 'REVIEW'],
    ['queue-contradictory-result-json', [], ['ID' => 17, 'STATUS' => 'VALIDATED'],
        ['STATUS' => 'PROCESSED', 'UUID_FACTURA' => 'invoice-anchor',
         'UUID_PAYMENT' => 'payment-anchor',
         'RESULT_JSON' => '{"ok":true,"uuid_factura":"invoice-anchor","uuid_payment":"alien-payment"}'], 'REVIEW'],
    ['queue-malformed-result-json', [], ['ID' => 17, 'STATUS' => 'VALIDATED'],
        ['STATUS' => 'PROCESSED', 'UUID_FACTURA' => 'invoice-anchor',
         'UUID_PAYMENT' => 'payment-anchor', 'RESULT_JSON' => '{invalid'], 'REVIEW'],
    ['notification-invalid-row-id', [], ['ID' => '017', 'STATUS' => 'VALIDATED'],
        $processed, 'REVIEW'],
    ['incomplete-processed', [], ['ID' => 17, 'STATUS' => 'VALIDATED'], ['STATUS' => 'PROCESSED'], 'REVIEW'],
    ['incident', [], ['ID' => 17, 'STATUS' => 'VALIDATED'], ['STATUS' => 'INCIDENT'], 'REVIEW'],
    ['queue-unrecognized-status', [], ['ID' => 17, 'STATUS' => 'VALIDATED'],
        ['STATUS' => 'UNKNOWN'], 'REVIEW'],
    ['queue-error-status', [], ['ID' => 17, 'STATUS' => 'VALIDATED'],
        ['STATUS' => 'ERROR'], 'REVIEW'],
    ['queue-retry-status', [], ['ID' => 17, 'STATUS' => 'VALIDATED'],
        ['STATUS' => 'RETRY'], 'PROCESSING'],
    ['queue-processing-status', [], ['ID' => 17, 'STATUS' => 'VALIDATED'],
        ['STATUS' => 'PROCESSING'], 'PROCESSING'],
    ['queue-result-false-terminal-state', [], ['ID' => 17, 'STATUS' => 'VALIDATED'],
        ['STATUS' => 'PROCESSED', 'UUID_FACTURA' => 'invoice-anchor', 'UUID_PAYMENT' => 'payment-anchor',
         'RESULT_JSON' => '{"ok":true,"status":"INCIDENT","uuid_factura":"invoice-anchor","uuid_payment":"payment-anchor"}'],
        'REVIEW'],
    ['queue-result-processed-terminal-state', [], ['ID' => 17, 'STATUS' => 'VALIDATED'],
        ['STATUS' => 'PROCESSED', 'UUID_FACTURA' => 'invoice-anchor', 'UUID_PAYMENT' => 'payment-anchor',
         'RESULT_JSON' => '{"ok":true,"status":"PROCESSED","uuid_factura":"invoice-anchor","uuid_payment":"payment-anchor"}'],
        'CONFIRMED'],
    ['cancelled-with-callback', ['STATUS' => 'CANCELLED'], ['STATUS' => 'VALIDATED'], $processed, 'REVIEW'],
];
$passed = 0;
$failed = 0;
$run = static function (string $name, callable $test) use (&$passed, &$failed): void {
    try { $test(); echo '[PASS] ' . $name . PHP_EOL; $passed++; }
    catch (Throwable $error) { echo '[FAIL] ' . $name . ': ' . $error->getMessage() . PHP_EOL; $failed++; }
};
$sources = ['CURS', 'USOC_ALUMNE'];
foreach ($sources as $source) {
    foreach ($cases as [$name, $changes, $notification, $job, $expected]) {
        $run($source . ':' . $name, static function () use ($service, $base, $source, $order, $changes, $notification, $job, $expected, $name): void {
            $intent = array_replace($base, ['SOURCE_TYPE' => $source], $changes);
            $db = new Uc063StatusReadPdo($intent, $notification, $job);
            $result = $service->status($db, $order, 701);
            Assert::same($expected, $result['status']);
            Assert::same($order, $result['ds_order']);
            Assert::same(701, $result['idpag']);
            Assert::same($intent, $db->intent); // No persisted state or enrollment changes.
            Assert::same($expected === 'CONFIRMED' ? 'invoice-anchor' : null, $result['uuid_factura']);
            Assert::same($expected === 'CONFIRMED' ? 'payment-anchor' : null, $result['uuid_payment']);
            Assert::same([$order], $db->reads[0][1]);
            if (str_starts_with($name, 'notification-') && $expected === 'REVIEW') {
                // Intent, notification and journal only; never read the
                // possibly unrelated PROCESSED queue row.
                Assert::same(3, count($db->reads));
            }
            if (str_starts_with($name, 'queue-')) {
                Assert::same(4, count($db->reads)); // Job row read, then quarantined.
                Assert::same(null, $result['queue_status']);
            }
        });
    }
    $sourceBase = array_replace($base, ['SOURCE_TYPE' => $source]);
    foreach ([
        'case-insensitive-lookup' => array_replace($sourceBase, ['DS_ORDER' => '0630status01']),
        'missing-stored-order' => array_diff_key($sourceBase, ['DS_ORDER' => true]),
        'wrong-idpag' => array_replace($sourceBase, ['IDPAG' => 702]),
        'missing-intent' => null,
    ] as $name => $intent) {
        $run($source . ':' . $name, static function () use ($service, $intent, $order): void {
            $db = new Uc063StatusReadPdo($intent, ['ID' => 17, 'STATUS' => 'VALIDATED'], ['STATUS' => 'PROCESSED']);
            Assert::throws(SifException::class, static fn () => $service->status($db, $order, 701), 404);
            Assert::same(1, count($db->reads)); // Identity failure must precede notification/queue reads.
        });
    }
}
$unsupported = ['PACK', 'GRUP', 'REGAL', 'USOC_ENTITAT', 'WITHDRAWN_COURSE_DEBT', 'UNKNOWN'];
foreach ($unsupported as $source) {
    $run('excluded-source:' . $source, static function () use ($service, $base, $order, $source): void {
        $db = new Uc063StatusReadPdo(array_replace($base, ['SOURCE_TYPE' => $source]), null, null);
        Assert::throws(SifException::class, static fn () => $service->status($db, $order, 701), 404);
        Assert::same(1, count($db->reads));
    });
}
echo $passed . ' passed, ' . $failed . ' failed' . PHP_EOL;
exit($failed === 0 && $passed === count($sources) * (count($cases) + 4) + count($unsupported) ? 0 : 1);
