<?php

declare(strict_types=1);

// UC-088: first bank fraction selected from complete immutable SIF commercial
// lines. Synthetic PDO only; there is NO MySQL, Redsys, F1 or AEAT operation.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\SharedPaymentFirstUnbilledScopeRepository;

final class Uc088FirstLockedStatement extends PDOStatement
{
    private array $results = [];
    public function __construct(private Uc088FirstLockedPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->results = $this->db->getRows($this->sql, $params ?? []);
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return array_shift($this->results) ?: false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->results;
    }
}

final class Uc088FirstLockedPdo extends PDO
{
    public int $calls = 0;
    public array $operation;
    public array $lines;
    public array $priorLinks = [];
    public array $directInvoices = [];
    public array $enrollmentOrigins = [];
    public array $packOrigins = [];
    public array $payments = [];
    public array $bankIntents = [];

    public function __construct(public bool $open = true)
    {
        $this->operation = [
            'UUID_OPERATION' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'SOURCE_TYPE' => 'PACK_PAYMENT', 'SOURCE_ID' => 'IDPAG:71|PACK:21',
            'NET_AMOUNT' => '250.00', 'UUID_FACTURA' => null, 'UUID_PAYMENT' => null, 'UUID_INTENT' => null,
            'CURRENCY'=>'EUR','PRODUCT_TYPE'=>'PACK','CLASSIFICATION'=>'BILLABLE','STATUS'=>'READY_FOR_PAYMENT',
        ];
        $this->lines = [
            $this->line('11111111-1111-4111-8111-111111111111', 1, 11, 'A11111111', '100.00'),
            $this->line('22222222-2222-4222-8222-222222222222', 2, 12, 'B22222222', '100.00'),
            $this->line('33333333-3333-4333-8333-333333333333', 3, 13, 'A11111111', '50.00'),
        ];
    }
    public function line(string $uuid, int $ordinal, int $id, string $nif, string $net): array
    {
        return [
            'UUID_LINE'=>$uuid,'ORDRE'=>$ordinal,'LINE_TYPE'=>'PRODUCT',
            'NET_AMOUNT'=>$net,
            'SNAPSHOT_JSON'=>json_encode(['source_type'=>'INSCRIPCIO','source_id'=>$id], JSON_THROW_ON_ERROR),
            'PARTICIPANT_PARTY_KEY'=>'rec:' . $nif,
            'PARTY_KEY'=>'rec:' . $nif,'PARTY_ROLE'=>'BILLING_RECIPIENT','NIF_CIF'=>$nif,
        ];
    }
    public function inTransaction(): bool { return $this->open; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->calls;
        if (!str_contains($query, 'FOR UPDATE')
            || !str_starts_with(ltrim($query), 'SELECT')) {
            throw new RuntimeException('UC-088 fake PDO refused non-locking or mutating query');
        }
        if (str_contains($query, 'FROM commercial_operation WHERE')
            && !str_contains($query, 'UUID_INTENT')) {
            throw new RuntimeException('UC-088 SIF first-payment read did not lock commercial UUID_INTENT');
        }
        return new Uc088FirstLockedStatement($this, $query);
    }
    public function getRows(string $sql, array $params): array
    {
        if (str_contains($sql, 'FROM commercial_operation WHERE')) return [$this->operation];
        if (str_contains($sql, 'FROM commercial_operation_line l')) return $this->lines;
        if (str_contains($sql, 'FROM operation_line_invoice_link')) return $this->priorLinks;
        if (str_contains($sql, 'FROM factura_linia')) return $this->directInvoices[(int) ($params[0] ?? 0)] ?? [];
        if (str_contains($sql, 'FROM fact_rels') && str_contains($sql, "SOURCE_TYPE = 'PACK'")) return $this->packOrigins;
        if (str_contains($sql, 'FROM fact_rels')) return $this->enrollmentOrigins[(int) ($params[0] ?? 0)] ?? [];
        if (str_contains($sql, 'FROM payment_transaction')) return $this->payments;
        if (str_contains($sql, 'FROM redsys_payment_intent')) return $this->bankIntents;
        throw new RuntimeException('Unexpected UC-088 SQL in fake PDO: ' . $sql);
    }
}

$policy = new SharedPaymentFirstUnbilledScopeRepository();
$uuidOp = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$passed = 0;
$check = static function (bool $ok, string $name) use (&$passed): void {
    if (!$ok) throw new RuntimeException('UC-088 first-locked FAIL: ' . $name);
    ++$passed;
};
$deny = static function (Uc088FirstLockedPdo $db, string $name, int $code = 409, array $selected = [11], string $recipient = 'NIF:A11111111', string $amount = '100.00') use ($policy, $uuidOp, $check): void {
    try {
        $policy->planLocked($db, $uuidOp, 71, $recipient, $amount, $selected);
    } catch (SifException $exception) {
        $check($exception->getCode() === $code, $name . ' error code');
        return;
    }
    throw new RuntimeException('UC-088 first-locked FAIL: accepted ' . $name);
};
$plan = static fn (Uc088FirstLockedPdo $db, string $recipient, string $amount, array $selected) =>
    $policy->planLocked($db, $uuidOp, 71, $recipient, $amount, $selected);

$a = new Uc088FirstLockedPdo();
$result = $plan($a, 'NIF:A11111111', '100.00', [11]);
$check($result['idpag'] === 71 && $result['source_type'] === 'PACK_PAYMENT'
    && $result['coverage_status'] === 'FIRST_UNBILLED_SIF_LOCKED'
    && $result['selected_inscription_ids'] === [11], 'first payment exactly selected');
$check($result['line_allocations'] === [[
    'uuid_line'=>'11111111-1111-4111-8111-111111111111',
    'id_insc'=>11, 'amount'=>'100.00',
]], 'locked first bank fraction routed to one fiscal line');
$check($a->calls >= 9, 'complete fiscal and bank history was checked under locks');
$b = new Uc088FirstLockedPdo();
$resultB = $plan($b, 'NIF:B22222222', '100.00', [12]);
$check($resultB['recipient_key'] === 'NIF:B22222222'
    && $resultB['idpag'] === $result['idpag'], 'second recipient may be separately planned on untouched same IDPAG');
$c = new Uc088FirstLockedPdo();
$receipt = $plan($c, 'NIF:A11111111', '120.00', [13, 11]);
$check($receipt['line_allocations'] === [
    ['uuid_line'=>'11111111-1111-4111-8111-111111111111','id_insc'=>11,'amount'=>'100.00'],
    ['uuid_line'=>'33333333-3333-4333-8333-333333333333','id_insc'=>13,'amount'=>'20.00'],
], 'same recipient first payment 100+20 exact allocations');
$deny(new Uc088FirstLockedPdo(), 'one payment cannot span A and B', 409, [11,12], 'NIF:A11111111','200.00');
$deny(new Uc088FirstLockedPdo(), 'wrong fiscal recipient', 409, [11], 'NIF:B22222222');
$deny(new Uc088FirstLockedPdo(), 'amount exceeds selected pending', 409, [11], 'NIF:A11111111','100.01');

$db = new Uc088FirstLockedPdo(false);
$deny($db, 'transaction required');
$check($db->calls === 0, 'no reads outside transaction');
$db = new Uc088FirstLockedPdo();
$db->operation['UUID_INTENT'] = '22222222-2222-4222-8222-222222222222';
$deny($db, 'stale linked commercial bank-intent pointer blocks first split');
$db = new Uc088FirstLockedPdo();
unset($db->operation['UUID_INTENT']);
$deny($db, 'missing selected bank-intent column is incomplete locked operation evidence');
$db = new Uc088FirstLockedPdo();
$db->operation['SOURCE_ID'] = 'IDPAG:72|PACK:21';
$deny($db, 'operation must match IDPAG');
foreach ([
    ['CURRENCY','USD'],
    ['PRODUCT_TYPE','WRONG'],
    ['CLASSIFICATION','NON_BILLABLE'],
    ['STATUS','CANCELLED'],
] as [$field, $value]) {
    $db = new Uc088FirstLockedPdo();
    $db->operation[$field] = $value;
    $deny($db, 'operation fiscal or lifecycle invalid: ' . $field);
}
$db = new Uc088FirstLockedPdo();
$db->lines[0]['PARTY_ROLE'] = 'PAYER';
$deny($db, 'historic whole-IDPAG PAYER cannot be inferred as fiscal owner');
$db = new Uc088FirstLockedPdo();
$db->lines[0]['PARTY_KEY'] = null;
$deny($db, 'orphan fiscal party detected by left join');
$db = new Uc088FirstLockedPdo();
$db->lines[0]['NIF_CIF'] = 'bad';
$deny($db, 'noncanonical fiscal recipient denied');
$db = new Uc088FirstLockedPdo();
$db->lines[0]['NET_AMOUNT'] = '99.99';
$deny($db, 'line totals must match immutable operation total');
$db = new Uc088FirstLockedPdo();
$db->lines[1]['UUID_LINE'] = strtoupper($db->lines[0]['UUID_LINE']);
$deny($db, 'duplicate line UUID even with different casing');
$db = new Uc088FirstLockedPdo();
$db->lines[1]['SNAPSHOT_JSON'] = '{"source_type":"INSCRIPCIO","source_id":11}';
$deny($db, 'contradictory fiscal owner for same enrollment');
$db = new Uc088FirstLockedPdo();
$db->lines[2]['SNAPSHOT_JSON'] = '{"source_type":"INSCRIPCIO","source_id":11}';
$db->lines[2]['PARTICIPANT_PARTY_KEY'] = $db->lines[0]['PARTICIPANT_PARTY_KEY'];
$db->lines[2]['PARTY_KEY'] = $db->lines[0]['PARTY_KEY'];
$db->lines[2]['NIF_CIF'] = $db->lines[0]['NIF_CIF'];
$deny($db, 'duplicate inscription with SAME fiscal NIF must fail before any payment');

$db = new Uc088FirstLockedPdo();
$db->priorLinks = [['UUID_LINE'=>'11111111-1111-4111-8111-111111111111']];
$deny($db, 'prior F1 link needs full historic coverage');
$db = new Uc088FirstLockedPdo();
$db->directInvoices[11] = [['UUID_FACTURA'=>'f']];
$deny($db, 'direct F1 cannot be silently reinvoiced');
$db = new Uc088FirstLockedPdo();
$db->enrollmentOrigins[12] = [['UUID_FACTURA'=>'f']];
$deny($db, 'origin F1 for another enrollment blocks incomplete read');
$db = new Uc088FirstLockedPdo();
$db->packOrigins = [['UUID_FACTURA'=>'f']];
$deny($db, 'PACK-level legacy F1 origin blocks first-only route');
$db = new Uc088FirstLockedPdo();
$db->payments = [['UUID_PAYMENT'=>'payment']];
$deny($db, 'second recipient after real first payment needs ledger-reconciled adapter');
$db = new Uc088FirstLockedPdo();
$db->bankIntents = [['UUID_INTENT'=>'intent']];
$deny($db, 'pending or existing bank intent requires reconciliation');
$db = new Uc088FirstLockedPdo();
$db->lines[0]['SNAPSHOT_JSON'] = 'not-json';
$deny($db, 'invalid frozen enrollment snapshot');
$db = new Uc088FirstLockedPdo();
$db->lines[0]['NET_AMOUNT'] = 100.0;
$deny($db, 'float fiscal line money rejected', 422);
$db = new Uc088FirstLockedPdo();
$db->operation['SOURCE_TYPE'] = 'GRUP_INVOICE';
$db->operation['SOURCE_ID'] = 'IDPAG:71';
$db->operation['PRODUCT_TYPE'] = 'GRUP';
$db->operation['STATUS'] = 'READY_FOR_INVOICE';
$group = $plan($db,'NIF:A11111111','50.00',[13]);
$groupStale = new Uc088FirstLockedPdo();
$groupStale->operation['SOURCE_TYPE'] = 'GRUP_INVOICE';
$groupStale->operation['SOURCE_ID'] = 'IDPAG:71';
$groupStale->operation['PRODUCT_TYPE'] = 'GRUP';
$groupStale->operation['STATUS'] = 'READY_FOR_INVOICE';
$groupStale->operation['UUID_INTENT'] = '22222222-2222-4222-8222-222222222222';
$deny($groupStale, 'GRUP residual UUID_INTENT blocks first split');

$check($group['source_type'] === 'GRUP_INVOICE' && $group['receipt_amount'] === '50.00',
    'GRUP first-payment scope uses same locked fiscal invariant');

echo "UC-088 first-unbilled locked recipient scope: {$passed} PASS, 0 FAIL (fake PDO, no SQL server)\n";
