<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\EnrollmentInvoiceNetCapacity;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Service\PaymentEnrollmentFundAllocationService;

$passed = 0;
function netCheck(string $label, callable $fn): void { global $passed; $fn(); ++$passed; echo "PASS $label\n"; }
function netAssert(bool $ok): void { if (!$ok) throw new RuntimeException('Assertion failed'); }
function netReject(callable $fn, int $code): void { try { $fn(); } catch (Throwable $e) { netAssert((int) $e->getCode() === $code); return; } throw new RuntimeException('Expected rejection'); }
$rows = [
    ['ID' => '1', 'ORDRE' => 1, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '10', 'TOTAL' => '100.00'],
    ['ID' => '2', 'ORDRE' => 2, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '10', 'TOTAL' => '-10.00'],
    ['ID' => '3', 'ORDRE' => 3, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '10', 'TOTAL' => '-5.00'],
];
netCheck('one stable gross anchor with exact cumulative net discounts', function () use ($rows): void {
    $r = EnrollmentInvoiceNetCapacity::resolve($rows, 10);
    netAssert($r['ID'] === '1' && $r['TOTAL'] === '85.00' && $r['DISCOUNT_LINE_IDS'] === [2, 3]);
});
netCheck('immutable row order does not alter anchor or capacity', fn () => netAssert(EnrollmentInvoiceNetCapacity::resolve(array_reverse($rows), 10) === EnrollmentInvoiceNetCapacity::resolve($rows, 10)));
netCheck('one-cent net capacity stays exact', function () use ($rows): void { $rows[1]['TOTAL'] = '-99.99'; unset($rows[2]); netAssert(EnrollmentInvoiceNetCapacity::resolve($rows, 10)['TOTAL'] === '0.01'); });
foreach (['two positive', 'zero', 'other enrollment', 'generic discount', 'duplicate', 'bool ID', 'overflow ID', 'negative net', 'missing total', 'float total'] as $case) netCheck($case . ' rejected', function () use ($rows, $case): void {
    match ($case) {
        'two positive' => $rows[1]['TOTAL'] = '10.00',
        'zero' => $rows[1]['TOTAL'] = '0.00',
        'other enrollment' => $rows[1]['SOURCE_ID'] = '11',
        'generic discount' => $rows[1]['SOURCE_TYPE'] = 'DESCOMPTE',
        'duplicate' => $rows[1]['ID'] = '1',
        'bool ID' => $rows[1]['ID'] = true,
        'overflow ID' => $rows[1]['ID'] = '999999999999999999999999',
        'negative net' => $rows[1]['TOTAL'] = '-200.00',
        'missing total' => $rows[1]['TOTAL'] = null,
        'float total' => $rows[1]['TOTAL'] = -10.0,
    };
    netReject(fn () => EnrollmentInvoiceNetCapacity::resolve($rows, 10), 409);
});
netCheck('subcent corruption is not rounded', function () use ($rows): void { $rows[1]['TOTAL'] = '-0.001'; netReject(fn () => EnrollmentInvoiceNetCapacity::resolve($rows, 10), 422); });

class NetCapacityPdo extends PDO {
    public array $queries = [];
    public bool $active = true;
    public bool $reused = false;
    public bool $discountFunded = false;
    public string $fundCurrency = 'EUR';
    public int $fundOrder = 1;
    public function __construct(public array $lines, public string $amount = '90.00') {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        $this->queries[] = $query;
        if (str_starts_with(trim($query), 'INSERT')) throw new RuntimeException('Unexpected write');
        return new NetCapacityStatement($query, $this);
    }
}
class NetCapacityStatement extends PDOStatement {
    private array $params = [];
    public function __construct(private string $query, private NetCapacityPdo $db) {}
    public function execute(?array $params = null): bool { $this->params = $params ?? []; return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
        if (preg_match('/\bFROM\s+factura_linia\s+WHERE\b/i', $this->query) === 1) return $this->db->lines;
        if (str_contains($this->query, 'WHERE UUID_PAYMENT =') && $this->db->reused) return [[
            'UUID_FACTURA' => 'invoice-1', 'ID_INSC_DESTI' => 10, 'IMPORT' => $this->db->amount,
            'ID_FACTURA_LINIA' => 1, 'UUID_MOVEMENT' => 'movement-1',
            'ORDRE' => $this->db->fundOrder, 'CURRENCY' => $this->db->fundCurrency,
        ]];
        if (str_contains($this->query, 'FROM enrollment_fund_movement m') && $this->db->discountFunded && ($this->params[0] ?? null) === 2)
            return [['ID_FACTURA_LINIA' => 2, 'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION', 'IMPORT' => '1.00']];
        return [];
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed {
        return ['UUID_PAYMENT' => 'pay-1', 'TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT' => $this->db->amount, 'ESTAT' => 'CONFIRMED'];
    }
}
netCheck('repository requires transaction before reading discount capacity', function () use ($rows): void {
    $db = new NetCapacityPdo($rows); $db->active = false;
    try { (new EnrollmentFundMovementRepository(new UuidGenerator()))->findNetInvoiceLineForInscription($db, 'invoice-1', 10); }
    catch (RuntimeException $e) { netAssert($db->queries === []); return; }
    throw new RuntimeException('Expected transaction guard');
});
netCheck('repository locks actual source lines and returns net capacity', function () use ($rows): void {
    $db = new NetCapacityPdo($rows);
    $r = (new EnrollmentFundMovementRepository(new UuidGenerator()))->findNetInvoiceLineForInscription($db, 'invoice-1', 10);
    netAssert($r['TOTAL'] === '85.00' && str_contains($db->queries[0], 'FOR UPDATE') && str_contains($db->queries[0], 'SOURCE_ID = ?'));
});
netCheck('real allocation service refuses gross-only capacity before ledger INSERT', function () use ($rows): void {
    $db = new NetCapacityPdo($rows);
    $service = new PaymentEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator()));
    $payload = ['amount' => '90.00', 'allocations' => [['uuid_factura' => 'invoice-1', 'amount' => '90.00']],
        'enrollment_allocations' => [['uuid_factura' => 'invoice-1', 'inscription_id' => 10, 'amount' => '90.00', 'order' => 1]]];
    netReject(fn () => $service->allocate($db, $payload, ['uuid_payment' => 'pay-1'], true), 409);
    netAssert(count($db->queries) >= 2);
    foreach ($db->queries as $query) netAssert(!str_starts_with(trim($query), 'INSERT'));
});
netCheck('confirmed replay with original net plan preserves movement without INSERT', function () use ($rows): void {
    $db = new NetCapacityPdo($rows, '80.00'); $db->reused = true;
    $service = new PaymentEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator()));
    $payload = ['amount' => $db->amount, 'allocations' => [['uuid_factura' => 'invoice-1', 'amount' => '80.00']],
        'enrollment_allocations' => [['uuid_factura' => 'invoice-1', 'inscription_id' => 10, 'amount' => '80.00', 'order' => 1]]];
    $result = $service->allocate($db, $payload, ['uuid_payment' => 'pay-1'], true);
    netAssert($result['idempotency_reused'] === true && $result['movements'][0]['uuid_movement'] === 'movement-1');
});
netCheck('float enrollment share is rejected before SQL and cannot become a rounded fund', function () use ($rows): void {
    $db = new NetCapacityPdo($rows, '80.00');
    $service = new PaymentEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator()));
    $payload = ['amount' => $db->amount, 'allocations' => [['uuid_factura' => 'invoice-1', 'amount' => '80.00']],
        'enrollment_allocations' => [['uuid_factura' => 'invoice-1', 'inscription_id' => 10, 'amount' => 80.0, 'order' => 1]]];
    netReject(fn () => $service->allocate($db, $payload, ['uuid_payment' => 'pay-1'], true), 422);
    netAssert($db->queries === []);
});
netCheck('float invoice allocation is rejected before SQL of any fund', function () use ($rows): void {
    $db = new NetCapacityPdo($rows, '80.00');
    $service = new PaymentEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator()));
    $payload = ['amount' => $db->amount, 'allocations' => [['uuid_factura' => 'invoice-1', 'amount' => 80.0]],
        'enrollment_allocations' => [['uuid_factura' => 'invoice-1', 'inscription_id' => 10, 'amount' => '80.00', 'order' => 1]]];
    netReject(fn () => $service->allocate($db, $payload, ['uuid_payment' => 'pay-1'], true), 422);
    netAssert($db->queries === []);
});
netCheck('integer invoice allocation cannot bypass the textual UC002 contract', function () use ($rows): void {
    $db = new NetCapacityPdo($rows, '80.00');
    $service = new PaymentEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator()));
    $payload = ['amount' => '80.00', 'allocations' => [['uuid_factura' => 'invoice-1', 'amount' => 80]],
        'enrollment_allocations' => [['uuid_factura' => 'invoice-1', 'inscription_id' => 10, 'amount' => '80.00', 'order' => 1]]];
    netReject(fn () => $service->allocate($db, $payload, ['uuid_payment' => 'pay-1'], true), 422);
    netAssert($db->queries === []);
});
netCheck('legacy allocation keeps its existing numeric contract without UC002 opt-in', function () use ($rows): void {
    $db = new NetCapacityPdo([$rows[0]], '80.00'); $db->reused = true;
    $service = new PaymentEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator()));
    $payload = ['amount' => 80.0, 'allocations' => [['uuid_factura' => 'invoice-1', 'amount' => 80.0]],
        'enrollment_allocations' => [['uuid_factura' => 'invoice-1', 'inscription_id' => 10, 'amount' => 80.0, 'order' => 1]]];
    $result = $service->allocate($db, $payload, ['uuid_payment' => 'pay-1', 'idempotency_reused' => true]);
    netAssert($result['idempotency_reused'] === true);
});
netCheck('replayed charge with lost fund lot cannot be backfilled', function () use ($rows): void {
    $db = new NetCapacityPdo($rows, '80.00');
    $service = new PaymentEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator()));
    $payload = ['amount' => $db->amount, 'allocations' => [['uuid_factura' => 'invoice-1', 'amount' => '80.00']],
        'enrollment_allocations' => [['uuid_factura' => 'invoice-1', 'inscription_id' => 10, 'amount' => '80.00', 'order' => 1]]];
    netReject(fn () => $service->allocate($db, $payload, ['uuid_payment' => 'pay-1', 'idempotency_reused' => true], true), 409);
    foreach ($db->queries as $query) netAssert(!str_starts_with(trim($query), 'INSERT'));
});
foreach (['wrong currency' => ['fundCurrency' => 'USD'], 'wrong order' => ['fundOrder' => 2]] as $case => $fields) {
    netCheck('historical lot ' . $case . ' cannot be accepted as replay', function () use ($rows, $fields): void {
        $db = new NetCapacityPdo($rows, '80.00'); $db->reused = true;
        foreach ($fields as $field => $value) $db->$field = $value;
        $service = new PaymentEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator()));
        $payload = ['amount' => $db->amount, 'allocations' => [['uuid_factura' => 'invoice-1', 'amount' => '80.00']],
            'enrollment_allocations' => [['uuid_factura' => 'invoice-1', 'inscription_id' => 10, 'amount' => '80.00', 'order' => 1]]];
        netReject(fn () => $service->allocate($db, $payload, ['uuid_payment' => 'pay-1', 'idempotency_reused' => true], true), 409);
    });
}
netCheck('money attributed directly to a discount line requires review before reuse', function () use ($rows): void {
    $db = new NetCapacityPdo($rows, '80.00'); $db->reused = true; $db->discountFunded = true;
    $service = new PaymentEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator()));
    $payload = ['amount' => $db->amount, 'allocations' => [['uuid_factura' => 'invoice-1', 'amount' => '80.00']],
        'enrollment_allocations' => [['uuid_factura' => 'invoice-1', 'inscription_id' => 10, 'amount' => '80.00', 'order' => 1]]];
    netReject(fn () => $service->allocate($db, $payload, ['uuid_payment' => 'pay-1'], true), 409);
});
echo "UC002 net capacity: $passed passed, 0 failed\n";
