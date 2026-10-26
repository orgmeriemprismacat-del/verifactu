<?php
declare(strict_types=1);

// UC-024, no MySQL and no external calls. Real canonical classes with SELECT-only PDO stubs.
// The ASCII-only mb_strlen fallback is scoped to this test environment.
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $text, ?string $encoding = null): int
    {
        return strlen($text);
    }
}
require dirname(__DIR__, 2) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\ClaimPaymentExternalReceiptRepository;
use Prisma\Sif\Service\ClaimPaymentPayloadBuilder;
use Prisma\Sif\Service\ClaimPaymentReceiptResolver;

final class Uc024MoneyReadDb extends PDO
{
    public int $queries = 0;

    public function __construct(
        public ?array $payment,
        public string $allocation
    ) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_contains($query, 'FROM payment_transaction')
            && !str_contains($query, 'FROM payment_allocation')
        ) {
            throw new LogicException('Unexpected SQL or attempt to write: ' . $query);
        }
        ++$this->queries;
        return new Uc024MoneyReadStatement(
            $this,
            str_contains($query, 'FROM payment_transaction')
        );
    }
}

final class Uc024MoneyReadStatement extends PDOStatement
{
    public function __construct(
        private Uc024MoneyReadDb $db,
        private bool $paymentQuery
    ) {}

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$fetchModeArgs): array
    {
        return $this->paymentQuery && $this->db->payment !== null
            ? [$this->db->payment]
            : [];
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->db->allocation;
    }
}

$passes = 0;
$failures = [];
$check = static function (string $name, Closure $operation) use (&$passes, &$failures): void {
    try {
        $operation();
        ++$passes;
        echo '[PASS] ', $name, PHP_EOL;
    } catch (Throwable $e) {
        $failures[] = $name . ': ' . $e->getMessage();
    }
};
$same = static function (mixed $want, mixed $actual): void {
    if ($want !== $actual) {
        throw new RuntimeException('Expected ' . var_export($want, true)
            . ', got ' . var_export($actual, true));
    }
};
$rejects = static function (int $code, Closure $operation) use ($same): void {
    try {
        $operation();
    } catch (SifException $e) {
        $same($code, $e->getCode());
        return;
    }
    throw new RuntimeException('Operation accepted an invalid amount');
};
$builder = new ClaimPaymentPayloadBuilder();
$payload = static fn (string $amount): array => $builder->forExistingInvoice(
    '11111111-1111-4111-8111-111111111111',
    [
        'amount' => $amount,
        'movement_date' => '2026-10-15 12:00:00',
        'external_receipt_type' => 'BANK_REFERENCE',
        'external_receipt_id' => 'UC024-MONEY-TEST',
        'created_by' => 'uc024-fixture',
    ]
);

foreach ([
    '0,01' => '0.01',
    '80' => '80.00',
    '1.20' => '1.20',
    '90071992547409.91' => '90071992547409.91',
] as $raw => $expected) {
    $check('builder exact amount ' . $raw, static function () use ($payload, $same, $raw, $expected): void {
        $result = $payload((string) $raw);
        $same($expected, $result['amount']);
        $same($expected, $result['allocations'][0]['amount']);
    });
}
foreach (['1.001', '0.001', '1.999', '-1', '0', '1e3', 'nan', 'abc'] as $raw) {
    $check('builder rejects ' . $raw, static function () use ($payload, $rejects, $raw): void {
        $rejects(422, static fn (): array => $payload($raw));
    });
}

$payment = [
    'ESTAT' => 'CONFIRMED',
    'TIPUS_MOVIMENT' => 'CHARGE',
    'IDPAG' => 123,
    'UUID_PAYMENT' => 'payment-A',
    'IDEMPOTENCY_KEY' => 'TRANSFERENCIA|REF:UC024-MONEY-TEST',
];
$repo = new ClaimPaymentExternalReceiptRepository();
$check('repo preserves cents beyond float precision', static function () use ($repo, $same): void {
    $db = new Uc024MoneyReadDb(null, '90071992547409.91');
    $same('90071992547409.91', $repo->allocatedAmountForInvoice($db, 'payment-A', 'invoice-A'));
    $same(1, $db->queries);
});
$check('repo rejects zero allocation', static function () use ($repo, $rejects): void {
    $db = new Uc024MoneyReadDb(null, '0.00');
    $rejects(409, static fn (): string => $repo->allocatedAmountForInvoice($db, 'payment-A', 'invoice-A'));
});
$check('repo rejects subcent allocation', static function () use ($repo, $rejects): void {
    $db = new Uc024MoneyReadDb(null, '1.001');
    $rejects(422, static fn (): string => $repo->allocatedAmountForInvoice($db, 'payment-A', 'invoice-A'));
});
$resolver = new ClaimPaymentReceiptResolver($repo);
$resolve = static function (Uc024MoneyReadDb $db, string $amount) use ($resolver): ?array {
    return $resolver->resolveExisting($db, 'BANK_REFERENCE', 'UC024-MONEY-TEST', 'invoice-A', $amount, 123);
};
$check('resolver exact match and no SQL writes', static function () use ($payment, $resolve, $same): void {
    $db = new Uc024MoneyReadDb($payment, '25.01');
    $result = $resolve($db, '25.01');
    $same('payment-A', $result['uuid_payment']);
    $same(true, $result['reconciled_existing']);
    $same(2, $db->queries);
});
$check('resolver refuses rounding 25.009 to 25.01', static function () use ($payment, $resolve, $rejects): void {
    $db = new Uc024MoneyReadDb($payment, '25.01');
    $rejects(422, static fn (): ?array => $resolve($db, '25.009'));
});
$check('resolver refuses mismatched cents', static function () use ($payment, $resolve, $rejects): void {
    $db = new Uc024MoneyReadDb($payment, '25.01');
    $rejects(409, static fn (): ?array => $resolve($db, '25.02'));
});
$check('resolver uses exact big values', static function () use ($payment, $resolve, $same): void {
    $db = new Uc024MoneyReadDb($payment, '90071992547409.91');
    $same('payment-A', $resolve($db, '90071992547409.91')['uuid_payment']);
});
foreach ($failures as $failure) {
    fwrite(STDERR, '[FAIL] ' . $failure . PHP_EOL);
}
echo 'UC-024 exact money (no DB): ', $passes, ' passed, ', count($failures), ' failed', PHP_EOL;
exit($failures === [] ? 0 : 1);
