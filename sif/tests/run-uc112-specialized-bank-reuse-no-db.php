<?php

declare(strict_types=1);

/**
 * UC-112: direct CURS and USOC reuse must use the same five-source bank gate.
 * Real RedsysPaymentIntentService + repository, with synthetic PDO only.
 * No MySQL, network, bank, fiscal writes, migrations, secrets or flags.
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysPaymentIntentService;

final class Uc112BankProofPdo extends PDO
{
    public array $intent = [];
    public ?string $presentSource = null;
    public ?string $sqlErrorSource = null;
    public bool $tx = true;
    public array $queries = [];
    public function __construct() {}
    public function inTransaction(): bool { return $this->tx; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        if (!$this->tx) {
            throw new LogicException('Bank evidence SQL was reached outside a transaction');
        }
        return new Uc112BankProofStmt($this, $query);
    }
}

final class Uc112BankProofStmt extends PDOStatement
{
    private array $rows = [];
    public function __construct(private Uc112BankProofPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $params ??= [];
        $query = strtoupper(preg_replace('/\s+/', ' ', trim($this->sql)));
        $this->rows = [];
        if (str_starts_with($query, 'SELECT * FROM REDSYS_PAYMENT_INTENT WHERE DS_ORDER = ?')) {
            if (($params[0] ?? null) === ($this->db->intent['DS_ORDER'] ?? null)) {
                $this->rows = [$this->db->intent];
            }
            return true;
        }

        if (!preg_match('/^SELECT 1 FROM ([A-Z_]+)/', $query, $match)) {
            throw new LogicException('Unexpected bank SQL: ' . $query);
        }
        $table = strtolower($match[1]);
        if ($this->db->sqlErrorSource === $table) {
            throw new PDOException('Synthetic database read failure');
        }
        $expected = match ($table) {
            'payment_external_receipt_claim' =>
                'DS_ORDER|' . ($this->db->intent['DS_ORDER'] ?? ''),
            'redsys_callback_queue' => $this->db->intent['UUID_INTENT'] ?? '',
            default => $this->db->intent['DS_ORDER'] ?? '',
        };
        if ($this->db->presentSource === $table
            && ($params[0] ?? null) === $expected) {
            $this->rows = [[1]];
        }
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return array_shift($this->rows) ?: false;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        $row = array_shift($this->rows);
        return $row === null ? false : array_values($row)[0];
    }
}

$passed = 0;
$failed = 0;
$check = static function (string $name, bool $ok) use (&$passed, &$failed): void {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    if ($ok) ++$passed; else ++$failed;
};
$pdo = new Uc112BankProofPdo();
$guard = new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(), new UuidGenerator());

$base = [
    'UUID_INTENT' => 'uc112-test-uuid',
    'DS_ORDER' => '1234ABCD',
    'IDPAG' => 42,
    'SOURCE_TYPE' => 'CURS',
    'SOURCE_ID' => '7',
    'EXPECTED_AMOUNT' => '30.00',
    'CURRENCY' => 'EUR',
    'TERMINAL' => '1',
    'SNAPSHOT_JSON' => '{"payment":{"amount":"30.00"}}',
    'EXPIRES_AT' => '2099-12-31 23:59:59',
    'STATUS' => 'PENDING',
];
$reject = static function (string $name, array $existing, int|string $expected) use ($check, $guard, $pdo): void {
    $got = 'no-exception';
    try {
        $guard->assertNoBankEvidenceForCourseReuse($pdo, $existing);
    } catch (SifException $e) {
        $got = $e->getCode();
    } catch (PDOException $e) {
        $got = 'PDOException';
    } catch (Throwable $e) {
        $got = 'unexpected:' . get_class($e);
    }
    $check($name, $got === $expected);
};

foreach (['CURS', 'USOC_ALUMNE'] as $sourceType) {
    $pdo->intent = $base;
    $pdo->intent['SOURCE_TYPE'] = $sourceType;
    $pdo->presentSource = null;
    $pdo->sqlErrorSource = null;
    $pdo->queries = [];
    $guard->assertNoBankEvidenceForCourseReuse($pdo, $pdo->intent);
    $check($sourceType . ' clean and locked intent is reusable', count($pdo->queries) === 6);

    foreach ([
        'redsys_signed_callback_evidence',
        'redsys_notifications',
        'payment_transaction',
        'payment_external_receipt_claim',
        'redsys_callback_queue',
    ] as $table) {
        $pdo->presentSource = $table;
        $reject($sourceType . ' forbids ' . $table, $pdo->intent, 409);
        $pdo->presentSource = null;
    }
    $pdo->sqlErrorSource = 'redsys_signed_callback_evidence';
    $reject($sourceType . ' SQL error does not mean no bank evidence', $pdo->intent, 'PDOException');
    $pdo->sqlErrorSource = null;

    $changed = $pdo->intent;
    $changed['IDPAG'] = 99;
    $reject($sourceType . ' rejects mismatched payer', $changed, 409);
    $changed = $pdo->intent;
    $changed['SNAPSHOT_JSON'] = '{}';
    $reject($sourceType . ' rejects altered snapshot', $changed, 409);
    $changed = $pdo->intent;
    $changed['UUID_INTENT'] = 'different-uuid';
    $reject($sourceType . ' rejects switched UUID', $changed, 409);
    $changed = $pdo->intent;
    $changed['STATUS'] = 'REVIEW';
    $reject($sourceType . ' rejects mismatched status', $changed, 409);

    $pdo->tx = false;
    $reject($sourceType . ' forbids reuse outside transaction', $pdo->intent, 409);
    $pdo->tx = true;
    $changed = $pdo->intent;
    $changed['DS_ORDER'] = 'invalid bank order';
    $reject($sourceType . ' rejects malformed bank identity', $changed, 409);
}

// Confirm the real specialized return paths are wired to the shared
// bank-custody gate; this is source verification, not an E2E checkout.
$courseSource = file_get_contents(__DIR__ . '/../src/Service/RedsysCoursePaymentIntentService.php');
if (!is_string($courseSource)) {
    $check('specialized source file is present', false);
} else {
    foreach (['existingIntentResult', 'reuseUsocIntent'] as $method) {
        $start = strpos($courseSource, 'private function ' . $method . '(');
        $end = $start === false ? false : strpos($courseSource, "\n    private function ", $start + 1);
        $body = $start === false ? '' : substr($courseSource, $start, $end === false ? null : $end - $start);
        $guardPos = strpos($body, '$this->intents->assertNoBankEvidenceForCourseReuse($db, $intent);');
        $successPos = strpos($body, "'idempotency_reused' => true");
        $check($method . ' checks five-source guard before reused return',
            $guardPos !== false && $successPos !== false && $guardPos < $successPos);
    }
}

// Direct CURS/USOC reuse compatibility: SQL NULL is genuinely historical,
// but empty/missing/invalid deadline must never authorize another bank order.
$courseService = (new ReflectionClass(\Prisma\Sif\Service\RedsysCoursePaymentIntentService::class))
    ->newInstanceWithoutConstructor();
$expiryGate = new ReflectionMethod(
    \Prisma\Sif\Service\RedsysCoursePaymentIntentService::class,
    'assertSpecializedReuseExpiry'
);
$expiryCases = [
    ['legacy SQL NULL preserved', ['EXPIRES_AT' => null], null],
    ['valid future UTC deadline', ['EXPIRES_AT' => '2099-12-31 23:59:59'], null],
    ['missing deadline denied', [], 409],
    ['explicit empty deadline denied', ['EXPIRES_AT' => ''], 409],
    ['whitespace deadline denied', ['EXPIRES_AT' => '  '], 409],
    ['expired deadline denied', ['EXPIRES_AT' => '2000-01-01 00:00:00'], 409],
    ['malformed calendar denied', ['EXPIRES_AT' => '2099-02-30 12:00:00'], 409],
    ['non-UTC format denied', ['EXPIRES_AT' => '2099-12-31T23:59:59Z'], 409],
    ['boolean deadline denied', ['EXPIRES_AT' => false], 409],
    ['numeric deadline denied', ['EXPIRES_AT' => 2099], 409],
    ['padded deadline denied', ['EXPIRES_AT' => ' 2099-12-31 23:59:59'], 409],
];
foreach ($expiryCases as [$name, $value, $expected]) {
    $actual = null;
    try {
        $expiryGate->invoke($courseService, $value);
    } catch (SifException $error) {
        $actual = $error->getCode();
    } catch (Throwable $error) {
        $actual = get_class($error);
    }
    $check('specialized expiry ' . $name, $actual === $expected);
}

$courseSource = file_get_contents(__DIR__ . '/../src/Service/RedsysCoursePaymentIntentService.php');
if (!is_string($courseSource)) {
    $check('specialized course expiry source exists', false);
} else {
    foreach (['existingIntentResult', 'reuseUsocIntent'] as $methodName) {
        $start = strpos($courseSource, 'private function ' . $methodName . '(');
        $end = $start === false ? false : strpos($courseSource, "\n    private function ", $start + 1);
        $body = $start === false ? '' : substr($courseSource, $start, $end === false ? null : $end - $start);
        $expiryAt = strpos($body, '$this->assertSpecializedReuseExpiry($intent);');
        $reusedAt = strpos($body, "'idempotency_reused' => true");
        $check($methodName . ' checks explicit expiry before reuse',
            $expiryAt !== false && $reusedAt !== false && $expiryAt < $reusedAt);
    }
}

// USOC commercial payment may be confirmed before the fiscal invoice is
// linked. Both independent pointers must deny another checkout.
$unsettledGate = new ReflectionMethod(
    \Prisma\Sif\Service\RedsysCoursePaymentIntentService::class,
    'assertUsocCommercialUnsettled'
);
foreach ([
    ['both absent', [], null],
    ['both SQL NULL', ['UUID_PAYMENT' => null, 'UUID_FACTURA' => null], null],
    ['both empty', ['UUID_PAYMENT' => '', 'UUID_FACTURA' => ''], null],
    ['already paid, invoice pending', ['UUID_PAYMENT' => 'payment-123', 'UUID_FACTURA' => null], 409],
    ['already invoiced', ['UUID_PAYMENT' => null, 'UUID_FACTURA' => 'invoice-123'], 409],
    ['paid and invoiced', ['UUID_PAYMENT' => 'payment-123', 'UUID_FACTURA' => 'invoice-123'], 409],
    ['blank-padded payment', ['UUID_PAYMENT' => ' payment-123 ', 'UUID_FACTURA' => null], 409],
    ['blank-padded invoice', ['UUID_PAYMENT' => null, 'UUID_FACTURA' => ' invoice-123 '], 409],
    ['verified retirement permits READY_FOR_PAYMENT', ['STATUS' => 'READY_FOR_PAYMENT', 'UUID_INTENT' => null], null],
    ['active intent permits INTENT_CREATED', ['STATUS' => 'INTENT_CREATED', 'UUID_INTENT' => 'bank-intent-123'], null],
    ['REVIEW without payment pointer still denied', ['STATUS' => 'REVIEW'], 409],
    ['CANCELLED commercial operation denied', ['STATUS' => 'CANCELLED'], 409],
    ['unknown commercial state denied', ['STATUS' => 'AWAITING_UNKNOWN_STATE'], 409],
    ['INTENT_CREATED with absent pointer denied', ['STATUS' => 'INTENT_CREATED'], 409],
    ['INTENT_CREATED with blank pointer denied', ['STATUS' => 'INTENT_CREATED', 'UUID_INTENT' => ''], 409],
    ['READY_FOR_INVOICE with stale pointer denied', ['STATUS' => 'READY_FOR_INVOICE', 'UUID_INTENT' => 'stale'], 409],
    ['READY_FOR_PAYMENT with stale pointer denied', ['STATUS' => 'READY_FOR_PAYMENT', 'UUID_INTENT' => 'stale'], 409],
] as [$label, $state, $expected]) {
    $actual = null;
    try {
        $unsettledGate->invoke($courseService, $state + ['STATUS' => 'READY_FOR_INVOICE', 'UUID_INTENT' => null]);
    } catch (SifException $error) {
        $actual = $error->getCode();
    } catch (Throwable $error) {
        $actual = get_class($error);
    }
    $check('USOC operation guard ' . $label, $actual === $expected);
}

$source = file_get_contents(__DIR__ . '/../src/Service/RedsysCoursePaymentIntentService.php');
if (!is_string($source)) {
    $check('USOC operation guard source exists', false);
} else {
    $usocStart = strpos($source, 'private function createUsocIntent(');
    $usocEnd = $usocStart === false ? false : strpos($source, "\n    private function ", $usocStart + 1);
    $usocBody = $usocStart === false ? '' : substr($source, $usocStart, $usocEnd === false ? null : $usocEnd - $usocStart);
    $guardAt = strpos($usocBody, '$this->assertUsocCommercialUnsettled($operation);');
    $reuseAt = strpos($usocBody, '$existingIntentUuid =');
    $check('USOC denies confirmed payment before any existing intent reuse',
        $guardAt !== false && $reuseAt !== false && $guardAt < $reuseAt);
}

echo "UC-112 specialized bank custody: {$passed} PASS / {$failed} FAIL (synthetic PDO only)" . PHP_EOL;
exit($failed === 0 ? 0 : 1);
