<?php
declare(strict_types=1);

// Real service + real repositories, PDO fixtures only. No MySQL, HTTP or writes.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/bootstrap.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysCoursePaymentStatusService;

final class Uc106StatusPdo extends PDO
{
    public array $queries = [];
    public function __construct(public ?array $intent, public ?array $notification, public ?array $job) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!preg_match('/^SELECT\b/', $query)) {
            throw new RuntimeException('Status must be read-only');
        }
        $this->queries[] = $query;
        return new Uc106StatusStatement($this, $query);
    }
}

final class Uc106StatusStatement extends PDOStatement
{
    private array|false $row = false;
    public function __construct(private Uc106StatusPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->row = match ($this->sql) {
            'SELECT PAYLOAD_HASH, IMPORT, RESPONSE_CODE, STATUS
             FROM redsys_signed_callback_evidence
             WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?
             LIMIT 3' => false,
            'SELECT * FROM redsys_payment_intent WHERE DS_ORDER = ?' =>
                ($params === ['106000000001'] && $this->db->intent !== null
                    ? $this->db->intent + ['EXPECTED_AMOUNT' => '50.00',
                        'CURRENCY' => 'EUR', 'TERMINAL' => '1'] : false),
            'SELECT * FROM redsys_notifications WHERE DS_ORDER = ?' =>
                ($params === ['106000000001'] && $this->db->notification !== null
                    ? $this->db->notification + ['DS_ORDER' => '106000000001',
                        'SIGNATURE_VALID' => 1, 'IMPORT' => '50.00',
                        'CURRENCY_CODE' => '978', 'TERMINAL' => '1',
                        'RESPONSE_CODE' => ($this->db->notification['STATUS'] ?? '') === 'ERROR' ? '0190' : '0000']
                    : false),
            'SELECT * FROM redsys_callback_queue WHERE NOTIFICATION_ID = ?' =>
                ($params === [51] && $this->db->job !== null
                    ? $this->db->job + ['NOTIFICATION_ID' => 51,
                        'UUID_INTENT' => $this->db->intent['UUID_INTENT'] ?? null] : false),
            default => throw new RuntimeException('Unexpected status query'),
        };
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0): mixed
    {
        $row = $this->row;
        $this->row = false;
        return $row;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    { return $this->row === false ? [] : [$this->row]; }
}

$service = new RedsysCoursePaymentStatusService(new RedsysPaymentIntentRepository(),
    new RedsysNotificationRepository(), new RedsysCallbackQueueRepository(new UuidGenerator()));
$now = new DateTimeImmutable('2026-10-16 12:00:00', new DateTimeZone('UTC'));
$base = ['DS_ORDER' => '106000000001', 'UUID_INTENT' => '11111111-1111-4111-8111-111111111111',
    'IDPAG' => 700, 'SOURCE_TYPE' => 'CURS', 'STATUS' => 'PENDING',
    'EXPIRES_AT' => '2026-10-16 12:00:01'];
$notification = ['ID' => 51, 'STATUS' => 'VALIDATED'];
$completed = ['STATUS' => 'PROCESSED', 'UUID_FACTURA' => 'invoice-test', 'UUID_PAYMENT' => 'payment-test',
    'RESULT_JSON' => '{"ok":true,"uuid_factura":"invoice-test","uuid_payment":"payment-test"}'];
$cases = [
    ['future', [], null, null, 'PENDING'],
    ['past', ['EXPIRES_AT' => '2026-10-16 11:59:59'], null, null, 'REVIEW'],
    ['equal boundary', ['EXPIRES_AT' => '2026-10-16 12:00:00'], null, null, 'REVIEW'],
    ['null historical', ['EXPIRES_AT' => null], null, null, 'PENDING'],
    ['empty', ['EXPIRES_AT' => ''], null, null, 'REVIEW'],
    ['invalid calendar', ['EXPIRES_AT' => '2026-02-30 12:00:00'], null, null, 'REVIEW'],
    ['whitespace', ['EXPIRES_AT' => '2026-10-16 12:00:01 '], null, null, 'REVIEW'],
    ['timezone suffix', ['EXPIRES_AT' => '2026-10-16T12:00:01Z'], null, null, 'REVIEW'],
    ['nul byte', ['EXPIRES_AT' => "2026-10-16 12:00:01\0"], null, null, 'REVIEW'],
    ['non-string', ['EXPIRES_AT' => 123], null, null, 'REVIEW'],
    ['received future', [], ['ID' => 51, 'STATUS' => 'RECEIVED'], null, 'PENDING'],
    ['received expired', ['EXPIRES_AT' => '2020-01-01 00:00:00'], ['ID' => 51, 'STATUS' => 'RECEIVED'], null, 'REVIEW'],
    ['cancelled', ['STATUS' => 'CANCELLED'], null, null, 'CANCELLED'],
    ['cancelled notified', ['STATUS' => 'CANCELLED'], $notification, $completed, 'REVIEW'],
    ['review', ['STATUS' => 'REVIEW'], null, null, 'REVIEW'],
    ['notification review', [], ['ID' => 51, 'STATUS' => 'REVIEW'], $completed, 'REVIEW'],
    ['unknown intent', ['STATUS' => 'UNEXPECTED'], null, null, 'REVIEW'],
    ['error authoritative after expiry', ['EXPIRES_AT' => '2020-01-01 00:00:00'], ['ID' => 51, 'STATUS' => 'ERROR'], null, 'REJECTED'],
    ['validated without job after expiry', ['EXPIRES_AT' => '2020-01-01 00:00:00'], $notification, null, 'PROCESSING'],
    ['queued after expiry', ['EXPIRES_AT' => '2020-01-01 00:00:00'], $notification, ['STATUS' => 'QUEUED'], 'PROCESSING'],
    ['confirmed after expiry', ['EXPIRES_AT' => '2020-01-01 00:00:00'], $notification, $completed, 'CONFIRMED'],
    ['incomplete receipt', [], $notification, ['STATUS' => 'PROCESSED', 'UUID_FACTURA' => 'invoice-test'], 'REVIEW'],
    ['incident', [], $notification, ['STATUS' => 'INCIDENT'], 'REVIEW'],
];
$passed = 0;
$failed = 0;
$originalZone = date_default_timezone_get();
try {
    foreach (['UTC', 'Europe/Madrid', 'Asia/Tokyo'] as $zone) {
        date_default_timezone_set($zone);
        foreach ($cases as [$name, $overrides, $notice, $job, $expected]) {
            try {
                $intent = array_replace($base, $overrides);
                $db = new Uc106StatusPdo($intent, $notice, $job);
                $result = $service->status($db, '106000000001', 700, $now);
                if ($result['status'] !== $expected || $result['idpag'] !== 700
                    || $result['ds_order'] !== '106000000001'
                    || $db->intent !== $intent || $db->notification !== $notice || $db->job !== $job
                    || ($expected !== 'CONFIRMED' && ($result['uuid_factura'] !== null || $result['uuid_payment'] !== null))
                    || ($expected === 'CONFIRMED' && ($result['uuid_factura'] !== 'invoice-test' || $result['uuid_payment'] !== 'payment-test'))
                    || count($db->queries) !== ($notice !== null && $notice['STATUS'] === 'VALIDATED' && $intent['STATUS'] !== 'CANCELLED' ? 4 : 3)
                ) {
                    throw new RuntimeException('Unexpected status, identity, reads or mutation: ' . json_encode($result));
                }
                ++$passed;
            } catch (Throwable $error) {
                ++$failed;
                echo "FAIL $zone / $name: {$error->getMessage()}\n";
            }
        }
        foreach ([['IDPAG' => 999], ['SOURCE_TYPE' => 'PACK']] as $overrides) {
            try {
                $db = new Uc106StatusPdo(array_replace($base, $overrides), null, null);
                try {
                    $service->status($db, '106000000001', 700, $now);
                    throw new RuntimeException('Cross-intent identity accepted');
                } catch (SifException $error) {
                    if ($error->getCode() !== 404 || count($db->queries) !== 1) {
                        throw new RuntimeException('Identity failure leaked beyond intent read');
                    }
                }
                ++$passed;
            } catch (Throwable $error) {
                ++$failed;
                echo "FAIL identity / $zone: {$error->getMessage()}\n";
            }
        }
        foreach (['2000-01-01 00:00:00' => 'REVIEW', '2999-01-01 00:00:00' => 'PENDING'] as $expiry => $expected) {
            try {
                $db = new Uc106StatusPdo(array_replace($base, ['EXPIRES_AT' => $expiry]), null, null);
                // Existing entry points use three arguments, with the real UTC clock.
                if ($service->status($db, '106000000001', 700)['status'] !== $expected) {
                    throw new RuntimeException('Default clock is not applied');
                }
                ++$passed;
            } catch (Throwable $error) {
                ++$failed;
                echo "FAIL default clock / $zone: {$error->getMessage()}\n";
            }
        }
    }
} finally {
    date_default_timezone_set($originalZone);
}
echo "$passed PASS / $failed FAIL (real service; PDO fixtures, no MySQL)\n";
exit($failed === 0 ? 0 : 1);
