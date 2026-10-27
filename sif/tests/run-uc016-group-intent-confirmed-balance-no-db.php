<?php

declare(strict_types=1);

/**
 * UC-016: the actual GRUP intent service uses the shared confirmed SIF ledger
 * reader and compares immutable payment terms without floats. No MySQL,
 * HTTP, Redsys, fiscal documents, session, SMTP or state changes.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysGroupPaymentIntentService;

final class Uc016IntentLedgerPdo extends PDO
{
    public array $parameters = [];
    public string $query = '';

    public function __construct(public array $rows) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_contains($query, 'FROM payment_allocation')
            || !str_contains($query, 'JOIN payment_transaction')
            || !str_contains($query, 'ORDER BY pa.ID')
            || str_contains($query, 'SUM(')) {
            throw new RuntimeException('Unexpected non-confirmed or aggregate balance query');
        }
        $this->query = $query;
        return new Uc016IntentLedgerStatement($this);
    }
}

final class Uc016IntentLedgerStatement extends PDOStatement
{
    public function __construct(private Uc016IntentLedgerPdo $db) {}
    public function execute(?array $params = null): bool
    {
        $this->db->parameters = $params ?? [];
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->db->rows;
    }
}

$ref = new ReflectionClass(RedsysGroupPaymentIntentService::class);
$service = $ref->newInstanceWithoutConstructor();
$equals = $ref->getMethod('moneyEquals');
$balance = $ref->getMethod('paidTotalForInvoice');

$money = $ref->getMethod('positiveMoney');
foreach (['0.01', '80.00', '1000000000.25'] as $valid) {
    if ($money->invoke($service, $valid, 'group requested amount') !== $valid) {
        throw new RuntimeException('Canonical PAY request money changed before Redsys');
    }
    ++$passed;
}
foreach ([
    '0.00', '-1.00', '1.005', '1e2', '01.00', ' 1.00 ',
    '1', '1.0', '1,00', 1, 1.0, true, false, [], null,
    '99999999999.00'
] as $invalid) {
    try {
        $money->invoke($service, $invalid, 'group requested amount');
        throw new RuntimeException('Noncanonical group request amount accepted');
    } catch (SifException $error) {
        if ($error->getCode() !== 422) {
            throw new RuntimeException('Noncanonical group money returned wrong error');
        }
        ++$passed;
    }
}

$idpag = $ref->getMethod('positiveInt');
foreach ([940, '940', 1, '1'] as $valid) {
    $expected = (int) $valid;
    $checkResult = $idpag->invoke($service, $valid, 'group IDPAG');
    if ($checkResult !== $expected) {
        throw new RuntimeException('Canonical GRUP IDPAG changed on ingress');
    }
    ++$passed;
}
foreach ([
    0, '0', '-1', '0940', ' 940 ', '+940', '1e2',
    true, false, 940.0, [], null, '9223372036854775808',
    '9999999999999999999999999999'
] as $invalid) {
    try {
        $idpag->invoke($service, $invalid, 'group IDPAG');
        throw new RuntimeException('Noncanonical group IDPAG accepted');
    } catch (SifException $error) {
        if ($error->getCode() !== 422) {
            throw new RuntimeException('Noncanonical group IDPAG returned wrong error');
        }
        ++$passed;
    }
}

$passed = 0;
$check = static function (bool $valid, string $label) use (&$passed): void {
    if (!$valid) throw new RuntimeException('UC016_INTENT_LEDGER_FAIL: ' . $label);
    ++$passed;
};

foreach ([
    ['0.01', '0.01', true],
    ['80.00', '80.00', true],
    ['1000000000.25', '1000000000.25', true],
    ['1.005', '1.01', false],
    ['1e2', '100.00', false],
    ['01.00', '1.00', false],
    [' 1.00 ', '1.00', false],
    ['1.0', '1.00', false],
    ['1,00', '1.00', false],
    [1.0, '1.00', false],
    [1, '1.00', false],
    ['-1.00', '-1.00', false],
    [[], '1.00', false],
    [null, '1.00', false],
    ['80.00', '80.01', false],
] as [$left, $right, $expected]) {
    $check($equals->invoke($service, $left, $right) === $expected,
        'exact reuse comparison for ' . json_encode([$left, $right]));
}

$db = new Uc016IntentLedgerPdo([
    ['ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT_ASSIGNAT' => '50.01'],
    ['ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'COMPENSATION', 'IMPORT_ASSIGNAT' => '20.02'],
    ['ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'REFUND', 'IMPORT_ASSIGNAT' => '10.01'],
    ['ESTAT' => 'PENDING', 'TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT_ASSIGNAT' => '999.00'],
    ['ESTAT' => 'REJECTED', 'TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT_ASSIGNAT' => '999.00'],
]);
$check($balance->invoke($service, $db, 'invoice-group-1') === '60.02',
    'net SIF balance excludes pending/rejected and retains cents');
$check($db->parameters === ['invoice-group-1'], 'queries exact invoice UUID');

$check($balance->invoke($service, new Uc016IntentLedgerPdo([]), 'invoice-group-1') === '0.00',
    'no confirmed receipts is zero');
$check($balance->invoke($service, new Uc016IntentLedgerPdo([
    ['ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT_ASSIGNAT' => '0.01'],
]), 'invoice-group-1') === '0.01', 'one cent preserved');

foreach ([
    ['over-refund', [
        ['ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT_ASSIGNAT' => '1.00'],
        ['ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'REFUND', 'IMPORT_ASSIGNAT' => '1.01'],
    ], 409],
    ['subcent', [
        ['ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT_ASSIGNAT' => '1.001'],
    ], 422],
    ['unknown movement', [
        ['ESTAT' => 'CONFIRMED', 'TIPUS_MOVIMENT' => 'WRITE_OFF', 'IMPORT_ASSIGNAT' => '1.00'],
    ], 409],
] as [$label, $rows, $expectedCode]) {
    try {
        $balance->invoke($service, new Uc016IntentLedgerPdo($rows), 'invoice-group-1');
        throw new RuntimeException('Expected ledger exception: ' . $label);
    } catch (SifException $error) {
        $check($error->getCode() === $expectedCode, $label . ' fails closed');
    }
}

echo 'UC016 group intent confirmed SIF balance and exact replay: '
    . $passed . ' PASS / 0 FAIL' . PHP_EOL;
