<?php
declare(strict_types=1);

/**
 * UC-088 locked first-payment reader: fake PDO with exact query families.
 * Exercises real Repository + pure Planner source without MySQL or Redsys.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\PackRecipientLockedUnbilledScopeRepository;

final class Uc088SplitFakePdo extends PDO
{
    public bool $active = true;
    public array $operation = [];
    public array $lines = [];
    public array $receipt = [];
    public array $intents = [];
    public array $callbacks = [];
    public array $links = [];
    public array $packOrigins = [];
    public array $fiscalLines = [];
    public array $enrollmentOrigins = [];
    public array $queries = [];

    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!$this->active || !str_starts_with(ltrim($query), 'SELECT')
            || !str_contains($query, 'FOR UPDATE')
            || preg_match('/;\s*(?:UPDATE|DELETE|INSERT|REPLACE)\b/i', $query) === 1) {
            throw new RuntimeException('FAIL: unsafe or unlocked first-split query');
        }
        $this->queries[] = $query;
        return new Uc088SplitFakeStatement($this, $query);
    }
}

final class Uc088SplitFakeStatement extends PDOStatement
{
    private array $result = [];

    public function __construct(private Uc088SplitFakePdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $s = $this->sql;
        if (str_contains($s, 'FROM commercial_operation' ) && !str_contains($s, 'commercial_operation_line')) {
            $this->result = $this->db->operation === [] ? [] : [$this->db->operation];
        } elseif (str_contains($s, 'FROM redsys_payment_intent')) {
            $this->result = $this->db->intents;
        } elseif (str_contains($s, 'FROM redsys_notifications')) {
            $this->result = $this->db->callbacks;
        } elseif (str_contains($s, 'FROM payment_transaction')) {
            $this->result = $this->db->receipt;
        } elseif (str_contains($s, 'FROM operation_line_invoice_link')) {
            $this->result = $this->db->links;
        } elseif (str_contains($s, "SOURCE_TYPE = 'PACK'") && str_contains($s, 'FROM fact_rels')) {
            $this->result = $this->db->packOrigins;
        } elseif (str_contains($s, 'FROM commercial_operation_line l')) {
            $this->result = $this->db->lines;
        } elseif (str_contains($s, 'FROM factura_linia')) {
            $this->result = $this->db->fiscalLines[(string) ($params[0] ?? '')] ?? [];
        } elseif (str_contains($s, 'FROM fact_rels') && str_contains($s, "SOURCE_TYPE = 'INSCRIPCIO'")) {
            $this->result = $this->db->enrollmentOrigins[(string) ($params[0] ?? '')] ?? [];
        } else {
            throw new RuntimeException('FAIL: fake PDO encountered unexpected SQL family');
        }
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return array_shift($this->result) ?: false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->result;
    }
}

const OP = '11111111-1111-4111-8111-111111111111';
function splitFixtures(): Uc088SplitFakePdo
{
    $db = new Uc088SplitFakePdo();
    $db->operation = [
        'UUID_OPERATION'=>OP, 'SOURCE_TYPE'=>'PACK_PAYMENT',
        'SOURCE_ID'=>'IDPAG:940|PACK:21', 'NET_AMOUNT'=>'0.80',
        'CURRENCY'=>'EUR', 'CLASSIFICATION'=>'BILLABLE',
        'STATUS'=>'READY_FOR_PAYMENT',
        'UUID_FACTURA'=>null, 'UUID_INTENT'=>null, 'UUID_PAYMENT'=>null,
    ];
    $db->lines = [
        [
            'UUID_LINE'=>'aaaa0001-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'ORDRE'=>1, 'LINE_TYPE'=>'PRODUCT', 'NET_AMOUNT'=>'0.30',
            'GROSS_AMOUNT'=>'0.40', 'DISCOUNT_AMOUNT'=>'0.10',
            'SNAPSHOT_JSON'=>json_encode(['source_type'=>'INSCRIPCIO','source_id'=>701]),
            'TAX_REGIME'=>'EXEMPT', 'EXEMPTION_OR_NON_SUBJECT_REASON'=>'E1',
            'PARTICIPANT_PARTY_KEY'=>'billing:701','PARTY_KEY'=>'billing:701',
            'PARTY_ROLE'=>'BILLING_RECIPIENT', 'NIF_CIF'=>'12345678Z'
        ], [
            'UUID_LINE'=>'aaaa0002-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'ORDRE'=>2, 'LINE_TYPE'=>'PRODUCT', 'NET_AMOUNT'=>'0.50',
            'GROSS_AMOUNT'=>'0.50', 'DISCOUNT_AMOUNT'=>'0.00',
            'SNAPSHOT_JSON'=>json_encode(['source_type'=>'INSCRIPCIO','source_id'=>702]),
            'TAX_REGIME'=>'EXEMPT', 'EXEMPTION_OR_NON_SUBJECT_REASON'=>'E1',
            'PARTICIPANT_PARTY_KEY'=>'billing:702','PARTY_KEY'=>'billing:702',
            'PARTY_ROLE'=>'BILLING_RECIPIENT', 'NIF_CIF'=>'B12345678'
        ],
    ];
    return $db;
}

$checks = 0;
function splitOk(bool $result, string $name): void
{
    global $checks;
    if (!$result) throw new RuntimeException('FAIL: ' . $name);
    $checks++;
}
function splitReject(callable $action, string $label): void
{
    try {
        $action();
    } catch (SifException $error) {
        splitOk($error->getCode() === 409 || $error->getCode() === 422, $label);
        return;
    }
    throw new RuntimeException('FAIL: accepted unsafe case ' . $label);
}

$db = splitFixtures();
$repo = new PackRecipientLockedUnbilledScopeRepository();
$planner = $repo->lockFirstPaymentScope($db, OP, 940);
$recipients = $planner->payableRecipients();
splitOk(count($recipients) === 2, 'two separate fiscal recipients');
splitOk($recipients[0]['pending_amount'] === '0.30', 'receiver A pending');
splitOk($recipients[1]['pending_amount'] === '0.50', 'receiver B pending');
$first = $planner->selectPayment('NIF:12345678Z', '0.20');
$second = $planner->selectPayment('NIF:B12345678', '0.50');
splitOk($first['receipt_amount'] === '0.20', 'first fiscal payment amount');
splitOk($second['receipt_amount'] === '0.50', 'second fiscal payment amount');
splitOk($first['allocations'][0]['id_insc'] === 701
    && $second['allocations'][0]['id_insc'] === 702, 'one recipient cannot consume other enrollment');
splitOk(!array_key_exists('uuid_payment', $first)
    && !array_key_exists('ds_order', $second), 'reader never invents payment identifiers');
splitOk(count($db->queries) === 11, 'locked full unbilled scope and pending bank states inspected');
foreach ($db->queries as $sql) {
    splitOk(str_contains($sql, 'FOR UPDATE'), 'no unlocked reads');
}

// Selected first split: enrollment 701 is confirmed to A, enrollment 702
// is still PAYER/unconfirmed, and must NOT be inferred as receiver B.
$partial = splitFixtures();
$partial->lines[1]['PARTY_ROLE'] = 'PAYER';
$partial->lines[1]['NIF_CIF'] = 'B12345678';
$selected = $repo->lockSelectedFirstPaymentScope($partial, OP, 940, 'NIF:12345678Z', [701]);
$only = $selected->payableRecipients();
splitOk(count($only) === 1 && $only[0]['recipient_key'] === 'NIF:12345678Z',
    'only selected receiver is projected by the locked first-split reader');
splitOk($only[0]['inscription_ids'] === [701]
    && $only[0]['pending_amount'] === '0.30',
    'unselected PAYER line never becomes a fiscal receiver');
splitOk(array_column($selected->selectPayment('NIF:12345678Z','0.30',[701])['allocations'],
    'id_insc') === [701], 'selected first payment allocates exclusively enrollment 701');
splitReject(static fn() => $selected->selectPayment('NIF:B12345678','0.50',[702]),
    'unconfirmed second recipient cannot be paid');
splitReject(static fn() => $repo->lockFirstPaymentScope($partial, OP, 940),
    'original all-receiver reader remains strict and rejects unconfirmed PAYER');
splitReject(static fn() => $repo->lockSelectedFirstPaymentScope(
    $partial, OP, 940, 'NIF:B12345678', [702]
), 'PAYER NIF is not proof of selected fiscal receiver');
splitReject(static fn() => $repo->lockSelectedFirstPaymentScope(
    $partial, OP, 940, 'NIF:12345678Z', [701,702]
), 'cannot claim a PAY unknown receiver under selected A');
splitReject(static fn() => $repo->lockSelectedFirstPaymentScope(
    $partial, OP, 940, 'NIF:12345678Z', [701,701]
), 'selected IDs must not repeat');
$prior = splitFixtures();
$prior->lines[1]['PARTY_ROLE'] = 'PAYER';
$prior->fiscalLines['702'] = [['UUID_FACTURA'=>OP]];
splitReject(static fn() => $repo->lockSelectedFirstPaymentScope(
    $prior, OP, 940, 'NIF:12345678Z', [701]
), 'unselected enrollment with historic invoice blocks first split');
$prior = splitFixtures();
$prior->lines[1]['PARTY_ROLE'] = 'PAYER';
$prior->intents = [['UUID_INTENT'=>OP]];
splitReject(static fn() => $repo->lockSelectedFirstPaymentScope(
    $prior, OP, 940, 'NIF:12345678Z', [701]
), 'bank intent on unselected enrollment blocks first split');

foreach ([
    'not in transaction' => static function (Uc088SplitFakePdo $db): void { $db->active = false; },
    'pending PACK intent' => static function (Uc088SplitFakePdo $db): void { $db->intents = [['UUID_INTENT'=>OP]]; },
    'orphan signed callback' => static function (Uc088SplitFakePdo $db): void { $db->callbacks = [['DS_ORDER'=>'123456789012']]; },
    'existing CHARGE' => static function (Uc088SplitFakePdo $db): void { $db->receipt = [['UUID_PAYMENT'=>OP]]; },
    'existing fiscal materialization' => static function (Uc088SplitFakePdo $db): void { $db->links = [['UUID_LINE'=>OP]]; },
    'legacy PACK invoice' => static function (Uc088SplitFakePdo $db): void { $db->packOrigins = [['UUID_FACTURA'=>OP]]; },
    'legacy enrollment invoice' => static function (Uc088SplitFakePdo $db): void { $db->fiscalLines['701'] = [['UUID_FACTURA'=>OP]]; },
    'legacy fact_rels enrollment' => static function (Uc088SplitFakePdo $db): void { $db->enrollmentOrigins['702'] = [['UUID_FACTURA'=>OP]]; },
    'single PAYER historical' => static function (Uc088SplitFakePdo $db): void { $db->lines[0]['PARTY_ROLE'] = 'PAYER'; },
    'unknown recipient role' => static function (Uc088SplitFakePdo $db): void { $db->lines[1]['PARTY_ROLE'] = null; },
    'missing immutable NIF' => static function (Uc088SplitFakePdo $db): void { $db->lines[1]['NIF_CIF'] = ''; },
    'inconsistent commercial total' => static function (Uc088SplitFakePdo $db): void { $db->operation['NET_AMOUNT']='0.79'; },
    'invalid frozen enrollment' => static function (Uc088SplitFakePdo $db): void { $db->lines[0]['SNAPSHOT_JSON']='{invalid'; },
    'duplicate enrollment' => static function (Uc088SplitFakePdo $db): void { $db->lines[1]['SNAPSHOT_JSON']=$db->lines[0]['SNAPSHOT_JSON']; },
    'duplicate commercial UUID' => static function (Uc088SplitFakePdo $db): void { $db->lines[1]['UUID_LINE']=$db->lines[0]['UUID_LINE']; },
    'tampered net' => static function (Uc088SplitFakePdo $db): void { $db->lines[0]['NET_AMOUNT']='0.31'; },
    'in-flight intent' => static function (Uc088SplitFakePdo $db): void { $db->operation['UUID_INTENT']=OP; },
    'wrong operation row' => static function (Uc088SplitFakePdo $db): void { $db->operation['UUID_OPERATION']='22222222-2222-4222-8222-222222222222'; },
    'noncanonical ordinal' => static function (Uc088SplitFakePdo $db): void { $db->lines[0]['ORDRE']='01'; },
    'unsupported tax classification' => static function (Uc088SplitFakePdo $db): void { $db->lines[0]['EXEMPTION_OR_NON_SUBJECT_REASON']='E2'; },
] as $label => $tamper) {
    $fake = splitFixtures();
    $tamper($fake);
    splitReject(static fn() => $repo->lockFirstPaymentScope($fake, OP, 940), $label);
}
splitReject(static fn() => $repo->lockFirstPaymentScope(splitFixtures(), OP, 941), 'foreign IDPAG');
echo "UC088 SIF locked first PACK split: {$checks} checks PASS (fake PDO, no bank).\n";
