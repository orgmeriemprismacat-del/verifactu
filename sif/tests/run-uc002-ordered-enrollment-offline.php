<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\OrderedEnrollmentPaymentPlan;
$passed = 0;
function orderedCheck(string $name, callable $fn): void { global $passed; $fn(); ++$passed; echo "PASS $name\n"; }
function orderedAssert(bool $v): void { if (!$v) throw new RuntimeException('Assertion failed'); }
function orderedReject(callable $fn, int $code): void { try { $fn(); } catch (Throwable $e) { orderedAssert((int) $e->getCode() === $code); return; } throw new RuntimeException('Expected failure'); }
class OrderedPdo extends PDO {
    public array $queries = [];
    public array $funded = [11 => '0.00', 12 => '0.00'];
    public string $ledger = '0.00';
    public bool $replay = false;
    public bool $originalMissing = false;
    public array $relations = [];
    public bool $active = true;
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        if (!str_starts_with(ltrim($query), 'SELECT')) throw new RuntimeException('Unexpected writer');
        $this->queries[] = $query; return new OrderedStatement($query, $this);
    }
}
class OrderedStatement extends PDOStatement {
    private array $params = [];
    public function __construct(private string $sql, private OrderedPdo $db) {}
    public function execute(?array $params = null): bool { $this->params = $params ?? []; return true; }
    public function fetchColumn(int $column = 0): mixed { return str_contains($this->sql, 'SELECT TOTAL') ? '110.00' : $this->db->ledger; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return $this->db->replay ? ['UUID_PAYMENT' => 'original-payment'] : false; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
        if (str_contains($this->sql, 'FROM fact_rels')) return $this->db->relations;
        if (str_contains($this->sql, 'SELECT SOURCE_ID FROM factura_linia')) return [['SOURCE_ID' => '12'], ['SOURCE_ID' => '11']];
        if (str_contains($this->sql, 'SELECT ID, ORDRE, TOTAL, SOURCE_TYPE')) {
            $id = $this->params[1];
            return [['ID' => $id, 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => $id, 'ORDRE' => $id, 'TOTAL' => $id === 11 ? '60.00' : '50.00']];
        }
        if (str_contains($this->sql, 'FROM enrollment_fund_movement m')) {
            $amount = $this->db->funded[$this->params[0]];
            return $amount === '0.00' ? [] : [['MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION', 'IMPORT' => $amount]];
        }
        if (str_contains($this->sql, 'WHERE UUID_PAYMENT =') && $this->db->replay && !$this->db->originalMissing)
            return [['UUID_FACTURA' => 'invoice-1', 'ID_INSC_DESTI' => 11, 'IMPORT' => '60.00', 'ORDRE' => 1], ['UUID_FACTURA' => 'invoice-1', 'ID_INSC_DESTI' => 12, 'IMPORT' => '20.00', 'ORDRE' => 2]];
        return [];
    }
}
function orderedService(): OrderedEnrollmentPaymentPlan { return new OrderedEnrollmentPaymentPlan(new EnrollmentFundMovementRepository(new UuidGenerator()), new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator())); }
function orderedPayload(string $amount = '80.00'): array { return ['source_channel' => 'INTRANET', 'movement_type' => 'CHARGE', 'method' => 'MANUAL', 'amount' => $amount, 'idempotency_key' => 'COMMAND-1', 'allocations' => [['uuid_factura' => 'invoice-1', 'allocation_type' => 'INVOICE_PAYMENT', 'amount' => $amount]]]; }
orderedCheck('receipt 80 consumes 60 then 20 by numeric enrollment order', function (): void {
    $db = new OrderedPdo(); $r = orderedService()->derive($db, orderedPayload());
    orderedAssert(array_column($r['enrollment_allocations'], 'amount') === ['60.00','20.00']);
    orderedAssert(array_column($r['enrollment_allocations'], 'inscription_id') === [11,12]);
    orderedAssert(str_contains($db->queries[0], 'FOR UPDATE'));
    $aggregate = end($db->queries);
    orderedAssert(str_contains($aggregate, 'pa.IMPORT_ASSIGNAT') && str_contains($aggregate, "pt.ESTAT = 'CONFIRMED'") && !preg_match('/pa\.IMPORT\b/', $aggregate));
});
orderedCheck('next receipt uses only remaining 30 on second enrollment', function (): void {
    $db = new OrderedPdo(); $db->funded = [11=>'60.00',12=>'20.00']; $db->ledger='80.00';
    $r = orderedService()->derive($db, orderedPayload('30.00'));
    orderedAssert(count($r['enrollment_allocations']) === 1 && $r['enrollment_allocations'][0]['inscription_id'] === 12 && $r['enrollment_allocations'][0]['amount'] === '30.00');
});
orderedCheck('replay preserves original 60+20 rather than current pending balances', function (): void {
    $db = new OrderedPdo(); $db->replay = true; $db->funded=[11=>'60.00',12=>'50.00']; $db->ledger='110.00';
    $r = orderedService()->derive($db, orderedPayload());
    orderedAssert(array_column($r['enrollment_allocations'], 'amount') === ['60.00','20.00']);
    foreach ($db->queries as $q) orderedAssert(!str_contains($q, 'SELECT SOURCE_ID FROM factura_linia'));
});
orderedCheck('historical receipt without original funds is not reconstructed', function (): void {
    $db = new OrderedPdo(); $db->replay = true; $db->originalMissing = true;
    orderedReject(fn () => orderedService()->derive($db, orderedPayload()), 409);
});
orderedCheck('invoice-wide payment totals cannot hide missing enrollment funds', function (): void {
    $db = new OrderedPdo(); $db->ledger='20.00';
    orderedReject(fn () => orderedService()->derive($db, orderedPayload()), 409);
});
orderedCheck('overpayment is rejected without a payment writer', function (): void { orderedReject(fn () => orderedService()->derive(new OrderedPdo(), orderedPayload('110.01')), 409); });
orderedCheck('PACK relation requires dedicated shared route', function (): void {
    $db = new OrderedPdo(); $db->relations=[['SOURCE_TYPE'=>'PACK']];
    orderedReject(fn () => orderedService()->derive($db, orderedPayload()), 409);
});
foreach ([['method'=>'REDSYS'], ['source_channel'=>'WEB'], ['movement_type'=>'REFUND'], ['enrollment_allocations'=>[['amount'=>'80.00']]]] as $change) orderedCheck('special route or browser split cannot use ordinary derivation', fn () => orderedReject(fn () => orderedService()->derive(new OrderedPdo(), array_replace(orderedPayload(), $change)), 422));
orderedCheck('one cent is preserved and zero-balance enrollment skipped', function (): void {
    $plan = OrderedEnrollmentPaymentPlan::distribute('invoice-1', [['id'=>12,'pending'=>1],['id'=>11,'pending'=>0]],1);
    orderedAssert($plan === [['uuid_factura'=>'invoice-1','inscription_id'=>12,'amount'=>'0.01','order'=>1]]);
});
foreach ([[['id'=>11,'pending'=>1],['id'=>11,'pending'=>1]], [['id'=>11,'pending'=>-1]], [['id'=>'11','pending'=>1]]] as $bad) orderedCheck('malformed locked balances fail closed', fn () => orderedReject(fn () => OrderedEnrollmentPaymentPlan::distribute('invoice-1', $bad,1),409));
orderedCheck('actual workspace payload passes canonical validation before and after SIF derivation', function (): void {
    require_once dirname(__DIR__, 2) . '/intranet/SifPaymentWorkspace.php';
    $uuid = '11111111-1111-4111-8111-111111111111';
    $view = ['invoice'=>['uuid_factura'=>$uuid,'totals'=>['total'=>'110.00']],
        'lines'=>[['ID'=>11,'ORDRE'=>1,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>11,'TOTAL'=>'60.00'],['ID'=>12,'ORDRE'=>2,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>12,'TOTAL'=>'50.00']],
        'relations'=>[['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>11,'RELATION_TYPE'=>'ORIGIN','ID_FACTURA_LINIA'=>11],['SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>12,'RELATION_TYPE'=>'ORIGIN','ID_FACTURA_LINIA'=>12]], 'payments'=>[]];
    $payload = \SifPaymentWorkspace::buildPaymentPayload(\SifPaymentWorkspace::projectInvoiceView($view),
        ['amount'=>'80.00','method'=>'MANUAL','reference'=>'MANUAL-RECEIPT-1','command_id'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','movement_date'=>date('Y-m-d'),'is_claim'=>false,'is_installment'=>false], 'operator-7');
    $validator = new \Prisma\Sif\Service\PaymentPayloadValidator();
    $payload = $validator->validate($payload);
    orderedAssert($payload['derive_enrollment_order'] === true && !isset($payload['enrollment_allocations']));
    $db = new OrderedPdo();
    $payload = $validator->validate(orderedService()->derive($db, $payload));
    (new \Prisma\Sif\Service\PaymentEnrollmentFundAllocationService(new EnrollmentFundMovementRepository(new UuidGenerator())))->assertAttributionContract($payload, $db);
    orderedAssert(array_column($payload['enrollment_allocations'],'amount') === ['60.00','20.00']);
});
echo "UC002 ordered enrollment: $passed passed, 0 failed\n";
