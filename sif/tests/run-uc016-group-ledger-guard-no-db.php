<?php

declare(strict_types=1);

/** UC-016 GRUP ledger-only pre-SMTP guard; no MySQL, network or mail. */
require dirname(__DIR__) . '/src/Domain/DecimalAmount.php';
require dirname(__DIR__) . '/src/Service/GroupReceiptMailPolicy.php';

use Prisma\Sif\Service\GroupReceiptMailPolicy;

final class Uc016LedgerFakePdo extends PDO
{
    public function __construct(private array $rows, private bool $executeOk = true) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_contains($query, 'FROM payment_allocation WHERE UUID_PAYMENT = ?')) {
            throw new RuntimeException('Unexpected query in read-only ledger guard');
        }
        return new Uc016LedgerFakeStatement($this->rows, $this->executeOk);
    }
}

final class Uc016LedgerFakeStatement extends PDOStatement
{
    public function __construct(private array $rows, private bool $executeOk) {}
    public function execute(?array $params = null): bool
    {
        if (count($params ?? []) !== 1 || !is_string($params[0])) {
            throw new RuntimeException('Unexpected payment allocation selector');
        }
        return $this->executeOk;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode !== PDO::FETCH_ASSOC) throw new RuntimeException('Unexpected PDO fetch mode');
        return $this->rows;
    }
}

$invoiceA = '11111111-1111-4111-8111-111111111111';
$invoiceB = '22222222-2222-4222-8222-222222222222';
$paymentUuid = '33333333-3333-4333-8333-333333333333';
$fixture = [
    'payment' => $paymentUuid,
    'receipt' => '80.00',
    'frozen' => [
        ['uuid_factura' => $invoiceA, 'amount' => '50.00'],
        ['uuid_factura' => $invoiceB, 'amount' => '30.00'],
    ],
    'stored' => [
        ['UUID_FACTURA' => $invoiceA, 'IMPORT_ASSIGNAT' => '50.00', 'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT'],
        ['UUID_FACTURA' => $invoiceB, 'IMPORT_ASSIGNAT' => '30.00', 'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT'],
    ],
    'execute_ok' => true,
];

$allowed = [
    'two different invoices' => static function (array &$f): void {},
    'stored physical rows may be reordered' => static function (array &$f): void { $f['stored'] = array_reverse($f['stored']); },
    'two physical rows to one invoice' => static function (array &$f): void {
        $row = $f['stored'][0];
        $f['stored'][0]['IMPORT_ASSIGNAT'] = '25.00';
        $row['IMPORT_ASSIGNAT'] = '25.00';
        $f['stored'][] = $row;
    },
    '101 rows across two invoices' => static function (array &$f): void {
        $first = $f['stored'][0]; $first['IMPORT_ASSIGNAT'] = '0.50';
        $f['stored'] = array_fill(0, 100, $first);
        $f['stored'][] = ['UUID_FACTURA' => $f['frozen'][1]['uuid_factura'], 'IMPORT_ASSIGNAT' => '30.00', 'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT'];
    },
    'uppercase invoice UUID accepted' => static function (array &$f): void {
        $f['stored'][0]['UUID_FACTURA'] = strtoupper($f['stored'][0]['UUID_FACTURA']);
    },
    'single existing invoice' => static function (array &$f): void {
        $f['receipt'] = '50.00'; $f['frozen'] = [$f['frozen'][0]]; $f['stored'] = [$f['stored'][0]];
    },
    'one cent original charge' => static function (array &$f): void {
        $f['receipt'] = '0.01'; $f['frozen'] = [['uuid_factura' => $f['frozen'][0]['uuid_factura'], 'amount' => '0.01']];
        $f['stored'] = [['UUID_FACTURA' => $f['frozen'][0]['uuid_factura'], 'IMPORT_ASSIGNAT' => '0.01', 'TIPUS_ASSIGNACIO' => 'INVOICE_PAYMENT']];
    },
];
$denied = [
    'empty frozen scope' => static function (array &$f): void { $f['frozen'] = []; },
    'invalid payment UUID' => static function (array &$f): void { $f['payment'] = 'wrong'; },
    'missing stored rows' => static function (array &$f): void { $f['stored'] = []; },
    'missing one stored invoice' => static function (array &$f): void { array_pop($f['stored']); },
    'extra stored invoice' => static function (array &$f): void { $f['stored'][] = ['UUID_FACTURA'=>'44444444-4444-4444-8444-444444444444','IMPORT_ASSIGNAT'=>'0.01','TIPUS_ASSIGNACIO'=>'INVOICE_PAYMENT']; },
    'stored amount mismatch' => static function (array &$f): void { $f['stored'][1]['IMPORT_ASSIGNAT'] = '29.99'; },
    'invoice swap mismatch' => static function (array &$f): void { $f['stored'][1]['UUID_FACTURA'] = $f['stored'][0]['UUID_FACTURA']; },
    'foreign allocation type' => static function (array &$f): void { $f['stored'][0]['TIPUS_ASSIGNACIO'] = 'CREDIT'; },
    'missing allocation type' => static function (array &$f): void { unset($f['stored'][0]['TIPUS_ASSIGNACIO']); },
    'missing stored invoice UUID' => static function (array &$f): void { unset($f['stored'][1]['UUID_FACTURA']); },
    'nonnumeric stored amount' => static function (array &$f): void { $f['stored'][1]['IMPORT_ASSIGNAT'] = '8e1'; },
    'subcent stored amount' => static function (array &$f): void { $f['stored'][1]['IMPORT_ASSIGNAT'] = '30.001'; },
    'float stored amount' => static function (array &$f): void { $f['stored'][1]['IMPORT_ASSIGNAT'] = 30.0; },
    'negative stored amount' => static function (array &$f): void { $f['stored'][1]['IMPORT_ASSIGNAT'] = '-30.00'; },
    'zero stored amount' => static function (array &$f): void { $f['stored'][1]['IMPORT_ASSIGNAT'] = '0.00'; },
    'duplicate frozen invoice' => static function (array &$f): void { $f['frozen'][1]['uuid_factura'] = $f['frozen'][0]['uuid_factura']; },
    'invalid frozen invoice UUID' => static function (array &$f): void { $f['frozen'][0]['uuid_factura'] = 'AAAA'; },
    'float frozen amount' => static function (array &$f): void { $f['frozen'][0]['amount'] = 50.0; },
    'negative frozen amount' => static function (array &$f): void { $f['frozen'][0]['amount'] = '-50.00'; },
    'over-covered frozen amount' => static function (array &$f): void { $f['frozen'][0]['amount'] = '50.01'; },
    'over-covered receipt' => static function (array &$f): void { $f['receipt'] = '80.01'; },
    'noncanonical receipt' => static function (array &$f): void { $f['receipt'] = '080.00'; },
    'receipt subcents' => static function (array &$f): void { $f['receipt'] = '80.005'; },
    'receipt float' => static function (array &$f): void { $f['receipt'] = 80.0; },
    'fake SQL execute rejected' => static function (array &$f): void { $f['execute_ok'] = false; },
];
$ok = 0; $failed = 0;
foreach (['accept' => $allowed, 'reject' => $denied] as $mode => $cases) {
    foreach ($cases as $name => $mutate) {
        $f = $fixture;
        $mutate($f);
        try {
            (new GroupReceiptMailPolicy())->assertCommittedAllocations(
                new Uc016LedgerFakePdo($f['stored'], $f['execute_ok']),
                $f['payment'], $f['receipt'], $f['frozen']
            );
            if ($mode === 'reject') throw new LogicException('invalid receipt accepted');
            $ok++;
        } catch (Throwable $error) {
            if ($mode === 'reject' && !($error instanceof LogicException)) $ok++;
            else { $failed++; fwrite(STDERR, "FAIL $mode $name: {$error->getMessage()}\n"); }
        }
    }
}
printf("UC-016 persisted GRUP ledger guard: PASS %d / FAIL %d\n", $ok, $failed);
exit($failed === 0 ? 0 : 1);
