<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PaymentService;
use Prisma\Sif\Service\PaymentSingleRecipientGuard;

final class Uc088RecipientDb extends PDO
{
    public bool $transaction = true;
    public array $reads = [];
    public array $writes = [];
    public ?array $existing = null;
    public array $existingAllocations = [];
    public function __construct(public array $invoices) {}
    public function inTransaction(): bool { return $this->transaction; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with(ltrim($query), 'SELECT ')) {
            $this->writes[] = $query;
            throw new LogicException('Unexpected business write');
        }
        return new Uc088RecipientStatement($this, $query);
    }
    public function exec(string $statement): int|false
    {
        if (preg_match('/^(?:SAVEPOINT|RELEASE SAVEPOINT|ROLLBACK TO SAVEPOINT) /', $statement) !== 1) {
            $this->writes[] = $statement;
            throw new LogicException('Unexpected write');
        }
        return 0;
    }
}

final class Uc088RecipientStatement extends PDOStatement
{
    public function errorCode(): ?string { return '00000'; }
    private mixed $value = false;
    public function __construct(private Uc088RecipientDb $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $id = (string) ($params[0] ?? '');
        $this->db->reads[] = [$this->sql, $id];
        if (str_contains($this->sql, "SELECT DISTINCT SOURCE_ID FROM fact_rels WHERE SOURCE_TYPE='INSCRIPCIO'")) {
            // This isolated recipient fixture has no sensitive-discount enrollments.
            $this->value = [];
        } elseif (str_contains($this->sql, 'payment_transaction WHERE IDEMPOTENCY_KEY')) {
            $this->value = $this->db->existing ?? false;
        } elseif (str_contains($this->sql, 'FROM payment_allocation')) {
            $this->value = $this->db->existingAllocations;
        } elseif (str_contains($this->sql, 'SELECT IDEMPOTENCY_KEY FROM factura WHERE')) {
            // The test invoices are ordinary, not UC004 multiline roots.
            $this->value = isset($this->db->invoices[$id]) ? [['IDEMPOTENCY_KEY'=>'UC088-TEST-F1']] : [];
        } elseif (str_contains($this->sql, 'FROM factura WHERE')) {
            $this->value = isset($this->db->invoices[$id])
                ? ['BILLING_NIF_CIF' => $this->db->invoices[$id]['header']] : false;
        } elseif (str_contains($this->sql, 'FROM factura_registres')) {
            $invoice = $this->db->invoices[$id] ?? [];
            $this->value = array_key_exists('raw', $invoice) ? $invoice['raw']
                : (isset($invoice['billing']) ? json_encode(['billing' => $invoice['billing']]) : false);
        } else {
            throw new LogicException('Unexpected query: ' . $this->sql);
        }
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0): mixed { return $this->value; }
    public function fetchColumn(int $column = 0): mixed { return $this->value; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->value; }
}

$a = '11111111-1111-4111-8111-111111111111';
$b = '22222222-2222-4222-8222-222222222222';
$payload = [
    'idempotency_key' => 'UC088|RECIPIENT', 'movement_type' => 'CHARGE',
    'method' => 'MANUAL', 'source_channel' => 'INTRANET', 'amount' => '2.00',
    'movement_date' => '2026-10-01',
    'allocations' => [
        ['uuid_factura' => $b, 'amount' => '1.00', 'allocation_type' => 'INVOICE_PAYMENT'],
        ['uuid_factura' => $a, 'amount' => '1.00', 'allocation_type' => 'INVOICE_PAYMENT'],
    ],
];
$invoices = [
    $a => ['header' => '12345678Z', 'billing' => ['nif' => '12345678Z', 'country' => 'ES']],
    $b => ['header' => '12345678Z', 'billing' => ['nif' => '12345678Z', 'country' => 'ES']],
];
$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException($label);
    ++$passed;
    echo "[PASS] {$label}\n";
};
$reject = static function (callable $action, string $label) use ($check): void {
    try { $action(); } catch (SifException $e) {
        $check($e->getCode() === 409, $label);
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $label);
};
$guard = new PaymentSingleRecipientGuard();
$db = new Uc088RecipientDb($invoices);
$guard->assertLocked($db, $payload);
$check(array_column(array_filter($db->reads, static fn($r) => str_contains($r[0], 'FROM factura WHERE')), 1)
    === [$a, $b], 'Same recipient in several invoices is allowed with deterministic lock order');
$check($db->writes === [], 'Recipient comparison is read-only');

$different = $invoices;
$different[$b] = ['header' => '87654321X', 'billing' => ['nif' => '87654321X', 'country' => 'ES']];
$db = new Uc088RecipientDb($different);
$reject(fn() => $guard->assertLocked($db, $payload), 'Different recipients cannot share a CHARGE');
$check($db->writes === [], 'Rejected mixed CHARGE has no writes');
$repo = new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator());
$reject(fn() => $repo->createPayment($db, $payload), 'Direct repository writer enforces recipient separation');
$check($db->writes === [], 'Repository refuses before INSERT or receipt claims');
$caseInsensitive = $payload;
$caseInsensitive['movement_type'] = 'charge';
$reject(fn() => $repo->createPayment($db, $caseInsensitive), 'MySQL case-insensitive CHARGE cannot bypass repository guard');
$caseInsensitive['movement_type'] = ' CHARGE ';
$reject(fn() => $repo->createPayment($db, $caseInsensitive), 'Whitespace CHARGE cannot bypass repository guard');

$normalized = $invoices;
$normalized[$b] = ['header' => '12.345.678-z', 'billing' => ['nif' => '12345678Z', 'id_type' => 'NIF', 'country' => 'FR']];
$guard->assertLocked(new Uc088RecipientDb($normalized), $payload);
$check(true, 'Postal country and NIF presentation do not change recipient');

foreach (['missing', 'malformed', 'mismatch', 'unclassified'] as $case) {
    $bad = $invoices;
    if ($case === 'missing') unset($bad[$b]['billing']);
    if ($case === 'malformed') $bad[$b]['raw'] = '{';
    if ($case === 'mismatch') $bad[$b]['header'] = '87654321X';
    if ($case === 'unclassified') $bad[$b]['billing']['country'] = 'FR';
    $reject(fn() => $guard->assertLocked(new Uc088RecipientDb($bad), $payload),
        'Incomplete or ambiguous fiscal evidence is closed: ' . $case);
}
$foreign = [];
foreach ([$a, $b] as $uuid) $foreign[$uuid] = [
    'header' => 'DOC123', 'billing' => ['nif' => 'DOC123', 'country' => 'FR', 'id_type' => '03', 'id_country' => 'FR'],
];
$guard->assertLocked(new Uc088RecipientDb($foreign), $payload);
$check(true, 'Existing foreign identity compares full frozen tuple without an issuance flag');
$foreign[$b]['billing']['id_country'] = 'DE';
$reject(fn() => $guard->assertLocked(new Uc088RecipientDb($foreign), $payload),
    'Equal foreign document numbers from different countries are different recipients');

$db = new Uc088RecipientDb($different);
$db->transaction = false;
$reject(fn() => $guard->assertLocked($db, $payload), 'Plural recipient check requires transaction');
$single = $payload;
$single['allocations'] = [$single['allocations'][0]];
$guard->assertLocked($db, $single);
$check($db->reads === [], 'Single invoice keeps its existing recipient contract');
foreach (['recipient_payment_scope', 'confirmed_recipient_payment_scope', 'selected_inscription_ids', 'recipient_key'] as $field) {
    $scoped = $single;
    $scoped[$field] = null;
    $reject(fn() => $guard->assertLocked($db, $scoped), 'Unexecuted explicit root payment scope is rejected: ' . $field);
    $scoped = $single;
    $scoped['allocations'][0][$field] = null;
    $reject(fn() => $guard->assertLocked($db, $scoped), 'Unexecuted allocation payment scope is rejected: ' . $field);
}
foreach (['REFUND', 'COMPENSATION'] as $movement) {
    $other = $payload;
    $other['movement_type'] = $movement;
    $guard->assertLocked($db, $other);
    $check($db->reads === [], $movement . ' retains its separate contract');
}

$db = new Uc088RecipientDb($different);
$db->existing = [
    'PAYLOAD_HASH_VERSION' => 2,
    'PAYLOAD_HASH' => (new PayloadIdempotencyValidator())->calculateHash($payload),
    'UUID_PAYMENT' => '33333333-3333-4333-8333-333333333333',
    'TIPUS_MOVIMENT' => 'CHARGE', 'ESTAT' => 'CONFIRMED', 'IMPORT' => '2.00',
];
$db->existingAllocations = array_map(static fn(array $a): array => [
    'UUID_FACTURA' => $a['uuid_factura'], 'IMPORT_ASSIGNAT' => $a['amount'],
    'TIPUS_ASSIGNACIO' => $a['allocation_type'],
], $payload['allocations']);
$service = new PaymentService(new TransactionRunner($db), new PaymentPayloadValidator(), $repo);
$called = false;
$reject(function () use ($service, $db, $payload, &$called): void {
    $service->registerPaymentInTransaction($db, $payload, function () use (&$called): void { $called = true; });
}, 'Idempotent replay cannot certify an old mixed-recipient CHARGE');
$check(!$called && $db->writes === [], 'Mixed replay neither repairs aliases nor invokes callback');
$scopedReplay = $payload;
$scopedReplay['allocations'][0]['recipient_payment_scope'] = null;
$db->existing['PAYLOAD_HASH'] = (new PayloadIdempotencyValidator())->calculateHash($scopedReplay);
$previousReadCount = count($db->reads);
$reject(fn() => $service->registerPaymentInTransaction($db, $scopedReplay),
    'Replay cannot ignore an allocation-level selected recipient scope');
$check(count($db->reads) === $previousReadCount, 'Unsupported replay scope is rejected before lookup');
$substituted = $payload;
$substituted['allocations'] = [$substituted['allocations'][0]];
$substituted['allocations'][0]['amount'] = '2.00';
$db->existing['PAYLOAD_HASH'] = (new PayloadIdempotencyValidator())->calculateHash($substituted);
$reject(fn() => $service->registerPaymentInTransaction($db, $substituted),
    'Even matching fingerprint cannot hide a second stored invoice allocation');
$empty = $payload;
$empty['allocations'] = [];
$db->existing['PAYLOAD_HASH'] = (new PayloadIdempotencyValidator())->calculateHash($empty);
$reject(fn() => $service->registerPaymentInTransaction($db, $empty),
    'Empty replay allocation family cannot hide stored recipient assignments');
// Only the privately held exact command may cross the recipient boundary.
$privateDb=new Uc088RecipientDb($different);
$privateCmd=array_replace($payload,[
    'idempotency_key'=>'PAYMENT|EXTERNAL_TPV_INVOICE|12345678',
    'movement_type'=>'CHARGE','method'=>'REDSYS','source_channel'=>'RECONCILIATION',
    'ds_order'=>'12345678','provider_ref'=>'12345678','reference'=>'bank-proof',
    'idpag'=>3000001,'movement_date'=>'2026-01-10','amount'=>'2.00',
]);
$active=new ReflectionProperty(\Prisma\Sif\Service\ManualExternalTpvInvoiceReceipt::class,'active');
$active->setValue(null,['db'=>$privateDb,'key'=>$privateCmd['idempotency_key'],'order'=>$privateCmd['ds_order'],
    'plan'=>['idpag'=>$privateCmd['idpag'],'allocations'=>$privateCmd['allocations'],
        'multifiscal_recipients'=>[$a=>'12345678Z',$b=>'87654321X']],'command'=>$privateCmd]);
try{
    $guard->assertLocked($privateDb,$privateCmd);
    $check(true,'Exact private historical mixed receipt is accepted');
    $reject(fn()=>$guard->assertLocked($privateDb,array_replace($privateCmd,['amount'=>'3.00'])),'Private grant cannot substitute amount');
    $reject(fn()=>$guard->assertLocked($privateDb,array_replace($privateCmd,['allocations'=>[$privateCmd['allocations'][0]]])),'Private grant cannot omit an invoice');
    $reject(fn()=>$guard->assertLocked(new Uc088RecipientDb($different),$privateCmd),'Private grant does not cross transaction connection');
}finally{$active->setValue(null,null);}
echo "\n{$passed} passed, 0 failed\n";
