<?php

declare(strict_types=1);

/**
 * UC-016 private PAY->SIF status must match the EXACT intent UUID, not merely
 * DS_ORDER/IDPAG. PDO is simulated: no database, network, bank or fiscal writes.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysGroupPaymentStatusService;

final class Uc016StatusIntentFakeDb extends PDO
{
    public array $queries = [];
    public function __construct(private array $intent) {}
    public function prepare(string $sql, array $options = []): PDOStatement|false
    {
        $this->queries[] = $sql;
        if (str_contains($sql, 'FROM redsys_payment_intent WHERE DS_ORDER = ?')) {
            return new Uc016StatusIntentFakeStatement([$this->intent]);
        }
        if (str_contains($sql, 'FROM redsys_notifications WHERE DS_ORDER = ?')) {
            return new Uc016StatusIntentFakeStatement([], ['2026G001', '2026G001']);
        }
        throw new RuntimeException('Unexpected query: status must not read/issue payments');
    }
}

final class Uc016StatusIntentFakeStatement extends PDOStatement
{
    public function __construct(private array $rows, private array $expectedParams = ['2026G001']) {}
    public function execute(?array $params = null): bool
    {
        // The notification repository binds DS_ORDER twice for its case-exact
        // predicate; intent lookup still uses its single exact order argument.
        if ($params !== $this->expectedParams) {
            throw new RuntimeException('Status query lost exact DS_ORDER');
        }
        return true;
    }
    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return array_shift($this->rows) ?: false;
    }
}

$uuid = '11111111-1111-4111-8111-111111111111';
$intent = [
    'DS_ORDER' => '2026G001', 'IDPAG' => 950,
    'UUID_INTENT' => $uuid, 'SOURCE_TYPE' => 'GRUP',
    'SOURCE_ID' => 'IDPAG:950|PAID_BEFORE:0',
    'EXPECTED_AMOUNT' => '30.00', 'CURRENCY' => 'EUR',
    'STATUS' => 'PENDING', 'EXPIRES_AT' => null,
];
$service = new RedsysGroupPaymentStatusService(
    new RedsysPaymentIntentRepository(),
    new RedsysNotificationRepository(),
    new RedsysCallbackQueueRepository(new UuidGenerator())
);
$passed = 0;
$assert = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('UC016_STATUS_UUID_TEST_FAILED: ' . $label);
    ++$passed;
};
$expectError = static function (callable $action, int $code, string $label) use ($assert): void {
    try {
        $action();
    } catch (SifException $error) {
        $assert($error->getCode() === $code, $label . ' expected HTTP ' . $code);
        return;
    }
    throw new RuntimeException('UC016_STATUS_UUID_TEST_UNSAFE: ' . $label);
};

$db = new Uc016StatusIntentFakeDb($intent);
$valid = $service->status($db, '2026G001', 950, $uuid);
$assert($valid['status'] === 'PENDING', 'same order, IDPAG and UUID allow a pending read');
$assert(count($db->queries) === 2, 'valid pending status does not load CHARGE or invoice');
$db = new Uc016StatusIntentFakeDb($intent);
$valid = $service->status($db, '2026G001', 950, strtoupper($uuid));
$assert($valid['status'] === 'PENDING', 'UUID comparison is case-insensitive');

$db = new Uc016StatusIntentFakeDb($intent);
$expectError(
    static fn() => $service->status(
        $db, '2026G001', 950, '22222222-2222-4222-8222-222222222222'
    ), 404, 'different UUID under same DS_ORDER is not found'
);
$assert(count($db->queries) === 1, 'UUID mismatch stops before notification evidence read');

$db = new Uc016StatusIntentFakeDb($intent);
$expectError(static fn() => $service->status($db, '2026G001', 951, $uuid),
    404, 'different IDPAG cannot read another group receipt');

$db = new Uc016StatusIntentFakeDb($intent);
$expectError(static fn() => $service->status($db, '2026G001', 950, 'bad-uuid'),
    422, 'malformed UUID rejected before any SQL');
$assert($db->queries === [], 'malformed UUID does not query SIF');
$db = new Uc016StatusIntentFakeDb($intent);
$legacy = $service->status($db, '2026G001', 950);
$assert($legacy['status'] === 'PENDING', 'legacy signed two-field internal caller still works');

echo "PASS UC016 GRUP intent-bound SIF status: $passed assertions; no MySQL/network\n";
