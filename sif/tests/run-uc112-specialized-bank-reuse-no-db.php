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
    public array $retirements = [];
    /** Unnotified, not verified-retired rows exposed by the enrollment query. */
    public array $unnotifiedBySource = [];
    /** AP cross-channel bank rows from the joined, enrollment-locked query. */
    public array $apBankRows = [];
    public array $historicalIntents = [];
    public string $retiredOperationUuid = 'usoc-operation';
    public ?string $presentSource = null;
    public ?string $presentOnOrder = null;
    public ?string $sqlErrorSource = null;
    // Simulate PDO::ERRMODE_SILENT and throwing modes for the AP bank query.
    public ?string $apReadFailurePhase = null;
    public ?string $retirementReadFailurePhase = null;
    public ?string $bankReadFailureSource = null;
    public ?string $bankReadFailurePhase = null;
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
        if (str_contains($query, 'SELECT i.DS_ORDER, i.IDPAG, i.SOURCE_TYPE')) {
            if ($this->apReadFailurePhase === 'prepare_false') return false;
            if ($this->apReadFailurePhase === 'prepare_throw') {
                throw new PDOException('Synthetic AP prepare exception');
            }
        }
        if ($this->retirementReadFailurePhase !== null
            && stripos($query, 'redsys_verified_intent_retirement') !== false) {
            if ($this->retirementReadFailurePhase === 'prepare_false') return false;
            if ($this->retirementReadFailurePhase === 'prepare_throw') {
                throw new PDOException('Synthetic retirement prepare failure');
            }
        }
        if ($this->bankReadFailureSource !== null
            && stripos($query, 'FROM ' . $this->bankReadFailureSource) !== false) {
            if ($this->bankReadFailurePhase === 'prepare_false') return false;
            if ($this->bankReadFailurePhase === 'prepare_throw') {
                throw new PDOException('Synthetic signed-bank prepare failure');
            }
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
        if ($this->bankReadFaultApplies()) {
            if ($this->db->bankReadFailurePhase === 'execute_false') return false;
            if ($this->db->bankReadFailurePhase === 'execute_throw') {
                throw new PDOException('Synthetic signed-bank execute failure');
            }
        }
        if ($this->db->retirementReadFailurePhase !== null
            && str_contains($query, 'REDSYS_VERIFIED_INTENT_RETIREMENT')) {
            if ($this->db->retirementReadFailurePhase === 'execute_false') return false;
            if ($this->db->retirementReadFailurePhase === 'execute_throw') {
                throw new PDOException('Synthetic retirement execute failure');
            }
        }
        if (str_starts_with($query, 'SELECT I.DS_ORDER, I.IDPAG, I.SOURCE_TYPE, I.STATUS AS INTENT_STATUS')
            && str_contains($query, "I.SOURCE_TYPE IN ('CURS', 'USOC_ALUMNE')")
            && str_contains($query, 'LEFT JOIN REDSYS_VERIFIED_INTENT_RETIREMENT R')) {
            if ($this->db->apReadFailurePhase === 'execute_false') return false;
            if ($this->db->apReadFailurePhase === 'execute_throw') {
                throw new PDOException('Synthetic AP execute exception');
            }
            if (in_array($this->db->sqlErrorSource, [
                'redsys_payment_intent', 'redsys_verified_intent_retirement',
                'redsys_notifications', 'payment_transaction',
            ], true)) {
                throw new PDOException('Synthetic AP course bank scope query failed');
            }
            $this->rows = $this->db->apBankRows;
            return true;
        }
        if (str_starts_with($query, 'SELECT I.* FROM REDSYS_PAYMENT_INTENT I')
            && str_contains($query, 'LEFT JOIN REDSYS_NOTIFICATIONS N')) {
            if ($this->db->sqlErrorSource === 'redsys_payment_intent'
                || $this->db->sqlErrorSource === 'redsys_verified_intent_retirement') {
                throw new PDOException('Synthetic unsettled enrollment query failure');
            }
            $type = (string) ($params[0] ?? '');
            $sourceId = (string) ($params[1] ?? '');
            $this->rows = array_slice(array_values(array_filter(
                $this->db->unnotifiedBySource[$type] ?? [],
                static fn (array $row): bool =>
                    (string) ($row['SOURCE_ID'] ?? '') === $sourceId
            )), 0, 2);
            return true;
        }
        if (str_starts_with($query, 'SELECT * FROM REDSYS_PAYMENT_INTENT WHERE DS_ORDER = ?')) {
            if (($params[0] ?? null) === ($this->db->intent['DS_ORDER'] ?? null)) {
                $this->rows = [$this->db->intent];
            }else{foreach($this->db->historicalIntents as $historical){if(($historical['DS_ORDER']??null)===($params[0]??null))$this->rows=[$historical];}}
            return true;
        }

        if (str_contains($query, 'INNER JOIN REDSYS_VERIFIED_INTENT_RETIREMENT R')
            && str_contains($query, 'FROM REDSYS_PAYMENT_INTENT I')) {
            if ($this->db->sqlErrorSource === 'redsys_verified_intent_retirement') {
                throw new PDOException('Synthetic retirement scope read failure');
            }
            if (($params[0] ?? null) === '7') {
                $this->rows = array_map(
                    static function (array $proof) use ($params): array {
                        return [
                            'UUID_OPERATION' => $proof['UUID_OPERATION'],
                            'SOURCE_TYPE' => $proof['SOURCE_TYPE'],
                            'INTENT_SOURCE_TYPE' => $proof['SOURCE_TYPE'],
                        ];
                    },
                    array_values(array_filter(
                        $this->db->retirements,
                        static fn (array $proof): bool =>
                            in_array($proof['SOURCE_TYPE'] ?? null, ['CURS', 'USOC_ALUMNE'], true)
                    ))
                );
            }
            return true;
        }
        if (str_starts_with($query, 'SELECT UUID_INTENT, DS_ORDER, IDPAG, SOURCE_ID, SOURCE_TYPE, SNAPSHOT_SHA256, BANK_REFERENCE, BANK_EVIDENCE_SHA256, BANK_VERIFIED_AT, VERIFIED_BY FROM REDSYS_VERIFIED_INTENT_RETIREMENT')) {
            if ($this->db->sqlErrorSource === 'redsys_verified_intent_retirement') {
                throw new PDOException('Synthetic retirement ledger read failure');
            }
            if (($params[0] ?? null) === $this->db->retiredOperationUuid) {
                $this->rows = array_values(array_filter(
                    $this->db->retirements,
                    static fn (array $proof): bool =>
                        ($proof['SOURCE_TYPE'] ?? null) === ($params[1] ?? null)
                ));
            }
            return true;
        }
        if (str_starts_with($query, 'SELECT * FROM REDSYS_PAYMENT_INTENT WHERE UUID_INTENT = ?')) {
            $uuid = (string) ($params[0] ?? '');
            if (isset($this->db->historicalIntents[$uuid])) {
                $this->db->intent = $this->db->historicalIntents[$uuid];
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
            && ($this->db->presentOnOrder === null
                || $this->db->presentOnOrder === ($this->db->intent['DS_ORDER'] ?? null))
            && ($params[0] ?? null) === $expected) {
            $this->rows = [[1]];
        }
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return array_shift($this->rows) ?: false;
    }
    // Real PDOStatement::fetchAll() can report false under silent SQL errors.
    #[\ReturnTypeWillChange]
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args)
    {
        if ($this->db->retirementReadFailurePhase !== null
            && stripos($this->sql, 'redsys_verified_intent_retirement') !== false) {
            if ($this->db->retirementReadFailurePhase === 'fetch_false') return false;
            if ($this->db->retirementReadFailurePhase === 'fetch_throw') {
                throw new PDOException('Synthetic retirement fetch failure');
            }
        }
        if ($this->db->apReadFailurePhase === 'fetch_false') return false;
        if ($this->db->apReadFailurePhase === 'fetch_throw') {
            throw new PDOException('Synthetic AP fetch exception');
        }
        $rows = $this->rows;
        $this->rows = [];
        return $rows;
    }
    private function bankReadFaultApplies(): bool
    {
        return $this->db->bankReadFailureSource !== null
            && stripos($this->sql, 'FROM ' . $this->db->bankReadFailureSource) !== false;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        if ($this->bankReadFaultApplies()) {
            if ($this->db->bankReadFailurePhase === 'fetch_false'
                || $this->db->bankReadFailurePhase === 'fetch_missing_state'
                || $this->db->bankReadFailurePhase === 'errorcode_throw') return false;
            if ($this->db->bankReadFailurePhase === 'fetch_null') return null;
            if ($this->db->bankReadFailurePhase === 'fetch_throw') {
                throw new PDOException('Synthetic signed-bank fetch failure');
            }
        }
        $row = array_shift($this->rows);
        return $row === null ? false : array_values($row)[0];
    }
    // PDOStatement::errorCode() cannot be inherited by a constructor-only fake:
    // the internal PDOStatement is uninitialized. The promoted #976 repository
    // needs an explicit successful SQLSTATE when fetch() returns false.
    public function errorCode(): ?string
    {
        if ($this->bankReadFaultApplies()) {
            if ($this->db->bankReadFailurePhase === 'errorcode_throw') {
                throw new PDOException('Synthetic SQLSTATE reader failed');
            }
            if ($this->db->bankReadFailurePhase === 'fetch_missing_state') {
                return null;
            }
            if ($this->db->bankReadFailurePhase === 'fetch_false') {
                return 'HY000';
            }
        }
        return '00000';
    }
}

$passed = 0;
$failed = 0;
$check = static function (string $name, bool $ok) use (&$passed, &$failed): void {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    if ($ok) ++$passed; else ++$failed;
};
$pdo = new Uc112BankProofPdo();
$check('synthetic PDOStatement has initialized success SQLSTATE for new owner repository',
    (new Uc112BankProofStmt($pdo, 'SELECT 1'))->errorCode() === '00000');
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
    $reject($sourceType . ' SQL error does not mean no bank evidence', $pdo->intent, 503);
    $pdo->sqlErrorSource = null;

    // Five sources × six silent/throwing PDO faults, on both bank channels.
    // A false execute/fetch or SQL exception is NEVER a new payable order.
    foreach ([
        'redsys_signed_callback_evidence',
        'redsys_notifications',
        'payment_transaction',
        'payment_external_receipt_claim',
        'redsys_callback_queue',
    ] as $table) {
        foreach ([
            'prepare_false', 'prepare_throw',
            'execute_false', 'execute_throw',
            'fetch_false', 'fetch_throw', 'fetch_null',
            'fetch_missing_state', 'errorcode_throw',
        ] as $phase) {
            $pdo->bankReadFailureSource = $table;
            $pdo->bankReadFailurePhase = $phase;
            $reject($sourceType . ' fail-closed ' . $table . '/' . $phase,
                $pdo->intent, 503);
        }
    }
    $pdo->bankReadFailureSource = null;
    $pdo->bankReadFailurePhase = null;
    $guard->assertNoBankEvidenceForCourseReuse($pdo, $pdo->intent);
    $check($sourceType . ' five-source bank gate recovers after PDO failures', true);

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

// A READY_FOR_PAYMENT row alone never proves a verified unpaid retirement.
// Re-read every immutable retired order under locks and reject late evidence.
$courseProps = new ReflectionClass(\Prisma\Sif\Service\RedsysCoursePaymentIntentService::class);
$courseProps->getProperty('intentRecords')->setValue(
    $courseService, new RedsysPaymentIntentRepository()
);
$courseProps->getProperty('intents')->setValue($courseService, $guard);

// The public direct create() path bypasses the outer PAY named preflight.
// An unrelated unnotified CURS/USOC order must block a new DS_ORDER under
// the enrollment transaction, while a matching linked PENDING replay stays
// eligible for the separate five-source bank-custody guard.
$unnotifiedGate = new ReflectionMethod(
    \Prisma\Sif\Service\RedsysCoursePaymentIntentService::class,
    'assertNoCompetingUnnotifiedCourseIntent'
);
$unnotified = static function (
    string $label, int|string|null $expected, string $channel = 'CURS',
    ?string $allowedUuid = null
) use ($unnotifiedGate, $courseService, $pdo, $check): void {
    $actual = null;
    try {
        $unnotifiedGate->invoke($courseService, $pdo, 42, 7, $channel, $allowedUuid);
    } catch (SifException $error) {
        $actual = $error->getCode();
    } catch (PDOException $error) {
        $actual = 'PDOException';
    } catch (Throwable $error) {
        $actual = get_class($error);
    }
    $check($label, $actual === $expected);
};
$pending = $base;
$pending['STATUS'] = 'PENDING';
$pdo->unnotifiedBySource = [];
$unnotified('no unsettled course bank order permits first checkout', null);
$pdo->unnotifiedBySource = ['CURS' => [$pending]];
$unnotified('matching CURS pending order may reach custody replay guard',
    null, 'CURS', $pending['UUID_INTENT']);
$unnotified('new CURS event cannot bypass a prior unnotified CURS order', 409);
$unnotified('another linked CURS UUID cannot be substituted', 409, 'CURS', 'different-intent');
$pendingUsoc = $pending;
$pendingUsoc['SOURCE_TYPE'] = 'USOC_ALUMNE';
$pdo->unnotifiedBySource = ['USOC_ALUMNE' => [$pendingUsoc]];
$unnotified('matching USOC pending order may reach custody replay guard',
    null, 'USOC_ALUMNE', $pendingUsoc['UUID_INTENT']);
$unnotified('new CURS event cannot bypass an unnotified USOC order', 409);
$pendingWrongPayer = $pending;
$pendingWrongPayer['IDPAG'] = 43;
$pdo->unnotifiedBySource = ['CURS' => [$pendingWrongPayer]];
$unnotified('PENDING matching UUID of a different payer is denied',
    409, 'CURS', $pendingWrongPayer['UUID_INTENT']);
$pendingReview = $pending;
$pendingReview['STATUS'] = 'REVIEW';
$pdo->unnotifiedBySource = ['CURS' => [$pendingReview]];
$unnotified('REVIEW must be reconciled, not silently reused',
    409, 'CURS', $pendingReview['UUID_INTENT']);
$pendingUnretired = $pending;
$pendingUnretired['STATUS'] = 'CANCELLED';
$pdo->unnotifiedBySource = ['CURS' => [$pendingUnretired]];
$unnotified('CANCELLED without verified retirement cannot be reused',
    409, 'CURS', $pendingUnretired['UUID_INTENT']);
$pdo->unnotifiedBySource = ['CURS' => [$pending], 'USOC_ALUMNE' => [$pendingUsoc]];
$unnotified('two cross-channel unnotified attempts require reconciliation',
    409, 'CURS', $pending['UUID_INTENT']);
$pdo->unnotifiedBySource = [];
$unnotified('already notified old receipt is left for SIF balance reconciliation', null);
$pdo->tx = false;
$queriesBefore = count($pdo->queries);
$unnotified('unnotified lookup requires an active enrollment transaction', 409);
$check('no bank SQL outside the transaction', count($pdo->queries) === $queriesBefore);
$pdo->tx = true;
$unnotified('empty caller UUID is rejected', 409, 'CURS', '');
$pdo->sqlErrorSource = 'redsys_payment_intent';
$unnotified('unnotified enrollment SQL error is normalized to 503', 503);
$pdo->sqlErrorSource = null;
$pdo->unnotifiedBySource = [];

$renewalGate = new ReflectionMethod(
    \Prisma\Sif\Service\RedsysCoursePaymentIntentService::class,
    'assertVerifiedIndividualRetirementStillUnpaid'
);
$operation = ['UUID_OPERATION' => 'usoc-operation', 'STATUS' => 'READY_FOR_PAYMENT',
    'UUID_INTENT' => null, 'UUID_PAYMENT' => null, 'UUID_FACTURA' => null];
$historical = $base;
$historical['SOURCE_TYPE'] = 'USOC_ALUMNE';
$historical['STATUS'] = 'CANCELLED';
$historical['EXPIRES_AT'] = '2026-01-01 00:00:00';
$ledgerProof = [
    'UUID_OPERATION' => 'usoc-operation',
    'UUID_INTENT' => $historical['UUID_INTENT'],
    'DS_ORDER' => $historical['DS_ORDER'],
    'IDPAG' => 42,
    'SOURCE_ID' => '7',
    'SOURCE_TYPE' => 'USOC_ALUMNE',
    'SNAPSHOT_SHA256' => hash('sha256', $historical['SNAPSHOT_JSON']),
    'BANK_REFERENCE' => 'verified-unpaid-bank-reference',
    'BANK_EVIDENCE_SHA256' => str_repeat('a', 64),
    'BANK_VERIFIED_AT' => '2026-02-01 00:00:00',
    'VERIFIED_BY' => 'synthetic-reviewer',
];
$pdo->intent = $historical;
$pdo->retirements = [$ledgerProof];
$pdo->historicalIntents = [$historical['UUID_INTENT'] => $historical];
$pdo->sqlErrorSource = null;
$pdo->presentSource = null;
$pdo->tx = true;
$renew = static function (
    string $label, int|string|null $expected, string $sourceType = 'USOC_ALUMNE'
) use (
    $renewalGate, $courseService, $pdo, $operation, $check
): void {
    $actual = null;
    try {
        $renewalGate->invoke($courseService, $pdo, $operation, 42, 7, $sourceType);
    } catch (SifException $e) {
        $actual = $e->getCode();
    } catch (PDOException $e) {
        $actual = 'PDOException';
    } catch (Throwable $e) {
        $actual = 'unexpected:' . get_class($e);
    }
    $check($label, $actual === $expected);
};
$renew('verified retired USOC with five empty bank sources can reopen', null);
$pdo->retirements = [];
$renew('READY_FOR_PAYMENT without verified retirement is denied', 409);
$pdo->retirements = [$ledgerProof];
foreach ([
    'redsys_signed_callback_evidence', 'redsys_notifications',
    'payment_transaction', 'payment_external_receipt_claim',
    'redsys_callback_queue',
] as $evidenceTable) {
    $pdo->presentSource = $evidenceTable;
    $renew('verified retired USOC denies late ' . $evidenceTable, 409);
    $pdo->presentSource = null;
}
$pdo->sqlErrorSource = 'redsys_verified_intent_retirement';
$renew('retirement ledger SQL failure is 503', 503);
$pdo->sqlErrorSource = 'payment_transaction';
$renew('historical bank payment read SQL failure is 503', 503);
$pdo->sqlErrorSource = null;
foreach ([
    ['IDPAG', 43], ['SOURCE_ID', '8'], ['DS_ORDER', '5678WXYZ'],
    ['SOURCE_TYPE', 'CURS'], ['UUID_INTENT', 'another-uuid'],
] as [$field, $badValue]) {
    $bad = $ledgerProof;
    $bad[$field] = $badValue;
    $pdo->retirements = [$bad];
    $renew('retirement proof refuses mismatched ' . $field, 409);
}
$pdo->retirements = [$ledgerProof];
foreach ([
    ['SNAPSHOT_SHA256', str_repeat('0', 64)],
    ['BANK_EVIDENCE_SHA256', 'malformed-bank-digest'],
    ['BANK_REFERENCE', '  '],
    ['VERIFIED_BY', ''],
    ['BANK_VERIFIED_AT', '2025-12-31 23:59:59'],
    ['BANK_VERIFIED_AT', '2099-01-01 00:00:00'],
    ['BANK_VERIFIED_AT', 'invalid'],
] as [$field, $badValue]) {
    $bad = $ledgerProof;
    $bad[$field] = $badValue;
    $pdo->retirements = [$bad];
    $renew('retirement evidence denies invalid ' . $field . '=' . $badValue, 409);
}
$pdo->retirements = [$ledgerProof];
$pdo->historicalIntents[$historical['UUID_INTENT']]['STATUS'] = 'PENDING';
$renew('retired intent must still be CANCELLED', 409);
$pdo->historicalIntents[$historical['UUID_INTENT']] = $historical;
$pdo->tx = false;
$renew('verified retired order requires transaction', 409);
$pdo->tx = true;

$historical2 = $historical;
$historical2['UUID_INTENT'] = 'second-old-intent';
$historical2['DS_ORDER'] = '5678WXYZ';
$ledgerProof2 = $ledgerProof;
$ledgerProof2['UUID_INTENT'] = $historical2['UUID_INTENT'];
$ledgerProof2['DS_ORDER'] = $historical2['DS_ORDER'];
$pdo->retirements = [$ledgerProof, $ledgerProof2];
$pdo->historicalIntents[$historical2['UUID_INTENT']] = $historical2;
$pdo->presentSource = 'payment_external_receipt_claim';
$pdo->presentOnOrder = $historical2['DS_ORDER'];
$renew('one late receipt claim in second retired order blocks all renewal', 409);
$pdo->presentOnOrder = null;
$pdo->presentSource = null;
$pdo->retirements = [$ledgerProof];
unset($pdo->historicalIntents[$historical2['UUID_INTENT']]);
$pdo->intent = $historical;
$renew('reconciled retired order remains eligible after clean replay', null);

// CURS reuses this same immutable retirement verifier. A first commercial
// operation is different: it never consults a retirement ledger.
$curIntent = $historical;
$curIntent['SOURCE_TYPE'] = 'CURS';
$curProof = $ledgerProof;
$curProof['SOURCE_TYPE'] = 'CURS';
$pdo->retirements = [$curProof];
$pdo->historicalIntents[$curIntent['UUID_INTENT']] = $curIntent;
$pdo->intent = $curIntent;
$renew('verified retired CURS order with no evidence can reopen', null, 'CURS');
$pdo->presentSource = 'redsys_signed_callback_evidence';
$renew('late signed CURS callback prevents reissue', 409, 'CURS');
$pdo->presentSource = 'payment_transaction';
$renew('late CURS payment prevents reissue', 409, 'CURS');
$pdo->presentSource = null;
$pdo->retirements = [];
$renew('CURS state alone without verified retirement is insufficient', 409, 'CURS');
$pdo->retirements = [$curProof];
$curBad = $curProof;
$curBad['SNAPSHOT_SHA256'] = str_repeat('0', 64);
$pdo->retirements = [$curBad];
$renew('CURS retirement must bind original snapshot digest', 409, 'CURS');
$pdo->retirements = [$curProof];
$renew('verified retired CURS remains eligible after clean recheck', null, 'CURS');

// This source-scoped verifier is required even if a price/offer change
// stages a DIFFERENT operation UUID for the same enrollment. It also blocks
// crossing CURS to USOC after a late callback on the retired order.
$scopeGate = new ReflectionMethod(
    \Prisma\Sif\Service\RedsysCoursePaymentIntentService::class,
    'assertRetiredEnrollmentOrdersStillUnpaid'
);
$scope = static function (string $label, int|string|null $expected) use (
    $scopeGate, $courseService, $pdo, $check, $curIntent, $historical
): void {
    // Each scenario has one persisted order. Earlier CURS/USOC cases reused
    // placeholder UUID/order bytes; reset its authoritative row with the
    // selected proof instead of retaining the prior scenario's other source.
    if($pdo->retirements!==[]){
        $pdo->intent=($pdo->retirements[0]['SOURCE_TYPE']??null)==='CURS'?$curIntent:$historical;
        $pdo->historicalIntents[$pdo->intent['UUID_INTENT']]=$pdo->intent;
    }
    $actual = null;$diagnostic='';
    try {
        $scopeGate->invoke($courseService, $pdo, 42, 7);
    } catch (SifException $error) {
        $actual = $error->getCode();$diagnostic=$error->getMessage();
    } catch (PDOException $error) {
        $actual = 'PDOException';
    } catch (Throwable $error) {
        $actual = get_class($error);
    }
    $check($label.($actual!==$expected?' [actual='.json_encode($actual).', expected='.json_encode($expected).'; '.$diagnostic.']':''), $actual === $expected);
};
$pdo->retirements = [];
$scope('new enrollment without historical retirement is allowed', null);
$pdo->retirements = [$curProof];
$scope('same enrollment with verified retired CURS order is allowed', null);
$pdo->presentSource = 'payment_transaction';
$scope('late CURS payment blocks different operation or USOC checkout', 409);
$pdo->presentSource = null;
$pdo->retirements = [$ledgerProof];
$pdo->historicalIntents[$historical['UUID_INTENT']] = $historical;
$scope('scope detects prior USOC retirement when checkout switches to CURS', null);
$pdo->presentSource = 'redsys_callback_queue';
$scope('USOC late queued callback prevents different CURS checkout', 409);
$pdo->presentSource = null;
$pdo->retirements = [$curProof, $curProof];
$scope('multiple retirement records for same operation still safe', null);
$pdo->sqlErrorSource = 'redsys_verified_intent_retirement';
$scope('retirement scope SQL failure is 503', 503);
$pdo->sqlErrorSource = null;
$pdo->tx = false;
$scope('retirement source scan requires enrollment transaction', 409);
$pdo->tx = true;

// Both immutable retirement queries must return 503 rather than treating a
// silent or throwing SQL failure as zero historical attempts. No new bank order
// or fiscal payment may be authorized by an empty result after SQL failure.
$pdo->sqlErrorSource = null;
$pdo->presentSource = null;
$pdo->retirements = [$ledgerProof];
$pdo->historicalIntents[$historical['UUID_INTENT']] = $historical;
$pdo->intent = $historical;
foreach ([
    'prepare_false', 'execute_false', 'fetch_false',
    'prepare_throw', 'execute_throw', 'fetch_throw',
] as $phase) {
    $pdo->retirementReadFailurePhase = $phase;
    $scope('retirement enrollment ' . $phase . ' fails closed as 503', 503);
    $renew('retirement proof ' . $phase . ' fails closed as 503', 503);
}
$pdo->retirementReadFailurePhase = null;
$scope('retirement enrollment clean after SQL failure recovery', null);
$renew('retirement proof clean after SQL failure recovery', null);

$source = file_get_contents(__DIR__ . '/../src/Service/RedsysCoursePaymentIntentService.php');
if (!is_string($source)) {
    $check('verified renewal source exists', false);
} else {
    $usocStart = strpos($source, 'private function createUsocIntent(');
    $usocEnd = $usocStart === false ? false : strpos($source, "\n    private function ", $usocStart + 1);
    $body = $usocStart === false ? '' : substr($source, $usocStart,
        $usocEnd === false ? null : $usocEnd - $usocStart);
    $statusAt = strpos($body, '$this->assertUsocCommercialUnsettled($operation);');
    $ledgerAt = strpos($body, '$this->assertVerifiedIndividualRetirementStillUnpaid(');
    $reuseAt = strpos($body, '$existingIntentUuid =');
    $check('verified retirement checked after state and before bank reuse',
        $statusAt !== false && $ledgerAt !== false && $reuseAt !== false
        && $statusAt < $ledgerAt && $ledgerAt < $reuseAt);
    $courseStart = strpos($source, 'private function createUsingTrustedContext(');
    $courseEnd = $courseStart === false ? false
        : strpos($source, "\n    private function ", $courseStart + 1);
    $courseBody = $courseStart === false ? ''
        : substr($source, $courseStart,
            $courseEnd === false ? null : $courseEnd - $courseStart);
    $stageAt = strpos($courseBody, '$staged = $this->commercialStager->stage(');
    $checkAt = strpos($courseBody, '$this->assertVerifiedIndividualRetirementStillUnpaid(');
    $existingAt = strpos($courseBody, 'if ($staged[\'uuid_intent\'] !== null)');
    $check('CURS checks verified bank retirement before reuse or new order',
        $stageAt !== false && $checkAt !== false && $existingAt !== false
        && $stageAt < $checkAt && $checkAt < $existingAt);
    $curEnrollmentAt = strpos($courseBody, '$this->assertRetiredEnrollmentOrdersStillUnpaid(');
    $curStageAt = strpos($courseBody, '$staged = $this->commercialStager->stage(');
    $check('CURS audits all retired enrollment orders before commercial staging',
        $curEnrollmentAt !== false && $curStageAt !== false && $curEnrollmentAt < $curStageAt);
    $usocEnrollmentAt = strpos($body, '$this->assertRetiredEnrollmentOrdersStillUnpaid(');
    $usocStageAt = strpos($body, '$this->usocCommercialStager->stageStudent(');
    $check('USOC audits all retired enrollment orders before commercial staging',
        $usocEnrollmentAt !== false && $usocStageAt !== false && $usocEnrollmentAt < $usocStageAt);

    $curOutstandingAt = strpos($courseBody, '$this->assertNoCompetingUnnotifiedCourseIntent(');
    $curReuseAt = strpos($courseBody, 'if ($staged[\'uuid_intent\'] !== null)');
    $check('direct CURS checks unnotified enrollment intent before reusing or creating DS_ORDER',
        $curOutstandingAt !== false && $curStageAt !== false && $curReuseAt !== false
        && $curStageAt < $curOutstandingAt && $curOutstandingAt < $curReuseAt);
    $usocOutstandingAt = strpos($body, '$this->assertNoCompetingUnnotifiedCourseIntent(');
    $usocReuseAt = strpos($body, '$existingIntentUuid !==');
    $check('direct USOC checks unnotified enrollment intent before reusing or creating DS_ORDER',
        $usocOutstandingAt !== false && $usocStageAt !== false
        && $usocReuseAt !== false && $usocStageAt < $usocOutstandingAt
        && $usocOutstandingAt < $usocReuseAt);
    $genericSource = file_get_contents(__DIR__ . '/../src/Service/RedsysPaymentIntentService.php');
    $scanStart = is_string($genericSource)
        ? strpos($genericSource, 'public function assertNoCompetingUnnotifiedCourseIntent(') : false;
    $scanEnd = $scanStart === false ? false
        : strpos($genericSource, "\n    public function ", $scanStart + 1);
    $scan = $scanStart === false ? '' : substr($genericSource, $scanStart,
        $scanEnd === false ? null : $scanEnd - $scanStart);
    $check('unnotified scope locks both source channels and excludes only verified retirements',
        substr_count($scan, '->findUnnotifiedBySource(') === 2
        && str_contains($scan, "'CURS'")
        && str_contains($scan, "'USOC_ALUMNE'")
        && substr_count($scan, 'true, null, true') === 2
        && str_contains($scan, '($intent[\'STATUS\'] ?? null) !== \'PENDING\''));
}

// Real AP private-query method, with only the PDO connection replaced.
// It must not treat absence of callback/number of invoices as bank clearance.
$apClass = new ReflectionClass(\Prisma\Sif\Service\PrismaStudentCourseCheckoutService::class);
$apService = $apClass->newInstanceWithoutConstructor();
$apBankGate = new ReflectionMethod(
    \Prisma\Sif\Service\PrismaStudentCourseCheckoutService::class,
    'assertNoUnsettledIntent'
);
$apOrder = [
    'DS_ORDER' => '1234ABCD', 'IDPAG' => 42, 'SOURCE_TYPE' => 'CURS',
    'INTENT_STATUS' => 'PENDING', 'NOTIFICATION_STATUS' => null,
    'NOTIFICATION_ID' => null, 'CONFIRMED_RECEIPTS' => 0,
    'NOTIFICATION_SIGNATURE_VALID' => null, 'NOTIFICATION_IDPAG' => null,
    'VERIFIED_RETIRED_UUID' => null,
];
$apCases = [
    ['first AP checkout with no previous order', [], null],
    ['matching CURS PENDING retry', [$apOrder], null],
    ['different CURS PENDING requires reconciliation', [
        $apOrder + []
    ], 409, '9999DIFFERENT'],
    ['previous CURS confirmed receipt allows next installment', [
        array_replace($apOrder, [
            'DS_ORDER' => '9999OLD', 'NOTIFICATION_ID' => 10,
            'NOTIFICATION_STATUS' => 'VALIDATED', 'CONFIRMED_RECEIPTS' => 1,
            'NOTIFICATION_SIGNATURE_VALID' => 1, 'NOTIFICATION_IDPAG' => 42,
        ]),
    ], null],
    ['USOC pending blocks AP', [
        array_replace($apOrder, ['SOURCE_TYPE' => 'USOC_ALUMNE']),
    ], 409],
    ['USOC validated but invoice REVIEW blocks AP', [
        array_replace($apOrder, [
            'SOURCE_TYPE' => 'USOC_ALUMNE',
            'NOTIFICATION_ID' => 11, 'NOTIFICATION_STATUS' => 'VALIDATED',
            'CONFIRMED_RECEIPTS' => 1,
        ]),
    ], 409],
    ['unverified cancelled USOC blocks AP', [
        array_replace($apOrder, [
            'SOURCE_TYPE' => 'USOC_ALUMNE', 'INTENT_STATUS' => 'CANCELLED',
        ]),
    ], 409],
    ['verified cancelled USOC with no later bank evidence permits AP preflight', [
        array_replace($apOrder, [
            'SOURCE_TYPE' => 'USOC_ALUMNE', 'INTENT_STATUS' => 'CANCELLED',
            'VERIFIED_RETIRED_UUID' => 'old-usoc-intent',
        ]),
    ], null],
    ['verified cancelled USOC with late notification still blocks AP', [
        array_replace($apOrder, [
            'SOURCE_TYPE' => 'USOC_ALUMNE', 'INTENT_STATUS' => 'CANCELLED',
            'VERIFIED_RETIRED_UUID' => 'old-usoc-intent',
            'NOTIFICATION_ID' => 19,
        ]),
    ], 409],
    ['verified cancelled USOC with late CHARGE still blocks AP', [
        array_replace($apOrder, [
            'SOURCE_TYPE' => 'USOC_ALUMNE', 'INTENT_STATUS' => 'CANCELLED',
            'VERIFIED_RETIRED_UUID' => 'old-usoc-intent',
            'CONFIRMED_RECEIPTS' => 1,
        ]),
    ], 409],
    ['verified cancelled CURS is distinguished from unverified', [
        array_replace($apOrder, [
            'DS_ORDER' => '9999OLD', 'INTENT_STATUS' => 'CANCELLED',
            'VERIFIED_RETIRED_UUID' => 'old-course-intent',
        ]),
    ], null],
    ['cancelled unverified CURS blocks a different bank order', [
        array_replace($apOrder, [
            'DS_ORDER' => '9999OLD', 'INTENT_STATUS' => 'CANCELLED',
        ]),
    ], 409],
    // A same-order retry or an older paid fraction must never bypass
    // administrative REVIEW or an unverified CANCELLED state.
    ['same DS_ORDER with unverified CANCELLED status is denied', [
        array_replace($apOrder, ['INTENT_STATUS' => 'CANCELLED']),
    ], 409],
    ['same DS_ORDER with REVIEW status is denied', [
        array_replace($apOrder, ['INTENT_STATUS' => 'REVIEW']),
    ], 409],
    ['older CURS REVIEW with confirmed CHARGE is still denied', [
        array_replace($apOrder, [
            'DS_ORDER' => '9999OLD', 'INTENT_STATUS' => 'REVIEW',
            'NOTIFICATION_ID' => 21, 'NOTIFICATION_STATUS' => 'VALIDATED',
            'CONFIRMED_RECEIPTS' => 1,
        ]),
    ], 409],
    ['older unverified CANCELLED with confirmed CHARGE is denied', [
        array_replace($apOrder, [
            'DS_ORDER' => '9999OLD', 'INTENT_STATUS' => 'CANCELLED',
            'NOTIFICATION_ID' => 22, 'NOTIFICATION_STATUS' => 'VALIDATED',
            'CONFIRMED_RECEIPTS' => 1,
        ]),
    ], 409],
    ['old confirmed signed CURS charge with NULL legacy notification IDPAG is allowed', [
        array_replace($apOrder, [
            'DS_ORDER' => '9999OLD', 'NOTIFICATION_ID' => 20,
            'NOTIFICATION_STATUS' => 'VALIDATED', 'CONFIRMED_RECEIPTS' => 1,
            'NOTIFICATION_SIGNATURE_VALID' => '1', 'NOTIFICATION_IDPAG' => null,
        ]),
    ], null],
    ['old confirmed CURS charge with invalid callback signature is rejected', [
        array_replace($apOrder, [
            'DS_ORDER' => '9999OLD', 'NOTIFICATION_ID' => 23,
            'NOTIFICATION_STATUS' => 'VALIDATED', 'CONFIRMED_RECEIPTS' => 1,
            'NOTIFICATION_SIGNATURE_VALID' => 0, 'NOTIFICATION_IDPAG' => 42,
        ]),
    ], 409],
    ['old confirmed CURS charge with missing callback signature is rejected', [
        array_replace($apOrder, [
            'DS_ORDER' => '9999OLD', 'NOTIFICATION_ID' => 24,
            'NOTIFICATION_STATUS' => 'VALIDATED', 'CONFIRMED_RECEIPTS' => 1,
            'NOTIFICATION_IDPAG' => 42,
        ]),
    ], 409],
    ['old confirmed CURS charge with different callback payer is rejected', [
        array_replace($apOrder, [
            'DS_ORDER' => '9999OLD', 'NOTIFICATION_ID' => 25,
            'NOTIFICATION_STATUS' => 'VALIDATED', 'CONFIRMED_RECEIPTS' => 1,
            'NOTIFICATION_SIGNATURE_VALID' => 1, 'NOTIFICATION_IDPAG' => 99,
        ]),
    ], 409],
    ['old confirmed CURS charge with noncanonical callback payer is rejected', [
        array_replace($apOrder, [
            'DS_ORDER' => '9999OLD', 'NOTIFICATION_ID' => 26,
            'NOTIFICATION_STATUS' => 'VALIDATED', 'CONFIRMED_RECEIPTS' => 1,
            'NOTIFICATION_SIGNATURE_VALID' => 1, 'NOTIFICATION_IDPAG' => '042',
        ]),
    ], 409],
    ['foreign payer bank attempt is blocked', [
        array_replace($apOrder, [
            'DS_ORDER' => '9999OLD', 'IDPAG' => 99,
        ]),
    ], 409],
    ['unknown bank source fails closed', [
        array_replace($apOrder, ['SOURCE_TYPE' => 'UNKNOWN']),
    ], 409],
];
$pdo->sqlErrorSource = null;
$pdo->tx = true;
foreach ($apCases as $case) {
    [$label, $rows, $expected] = $case;
    $requestedOverride = $case[3] ?? '1234ABCD';
    $pdo->apBankRows = $rows;
    $actual = null;
    try {
        $apBankGate->invoke($apService, $pdo, 7, 42, $requestedOverride ?? '1234ABCD');
    } catch (SifException $e) {
        $actual = $e->getCode();
    } catch (Throwable $e) {
        $actual = 'unexpected:' . get_class($e);
    }
    $check('AP native method ' . $label, $actual === $expected);
}
$pdo->apBankRows = [];
$pdo->sqlErrorSource = 'redsys_verified_intent_retirement';
$actual = null;
try {
    $apBankGate->invoke($apService, $pdo, 7, 42, '1234ABCD');
} catch (SifException $e) {
    $actual = $e->getCode();
} catch (PDOException $e) {
    $actual = 'PDOException';
} catch (Throwable $e) {
    $actual = 'unexpected:' . get_class($e);
}
$check('AP bank scope SQL failure must not mean empty ledger', $actual === 503);
$pdo->sqlErrorSource = null;

// PDO::ERRMODE_SILENT: false at prepare/execute/fetchAll can no longer
// masquerade as an empty bank ledger and authorize a second DS_ORDER.
// Thrown PDOExceptions follow the same 503 contract, without SQL leakage.
$pdo->apBankRows = [];
foreach ([
    'prepare_false', 'execute_false', 'fetch_false',
    'prepare_throw', 'execute_throw', 'fetch_throw',
] as $phase) {
    $pdo->apReadFailurePhase = $phase;
    $actual = null;
    try {
        $apBankGate->invoke($apService, $pdo, 7, 42, '1234ABCD');
    } catch (SifException $error) {
        $actual = $error->getCode();
    } catch (\Throwable $error) {
        $actual = get_class($error);
    }
    $check('AP bank scope ' . $phase . ' fails closed as 503', $actual === 503);
}
$pdo->apReadFailurePhase = null;

// AP's own transaction must share the checked CURS/USOC retirement guard.
// This is a source-level wiring check; native fake-PDO checks above execute
// the same generic methods through the CURS wrappers.
$apSource = file_get_contents(__DIR__ . '/../src/Service/PrismaStudentCourseCheckoutService.php');
$genericSource = file_get_contents(__DIR__ . '/../src/Service/RedsysPaymentIntentService.php');
$apLockAt = is_string($apSource) ? strpos($apSource, '->lockInscription($sifDb, $enrollmentId)') : false;
$apRetiredAt = is_string($apSource) ? strpos($apSource, '$this->intents->assertRetiredEnrollmentOrdersStillUnpaid(') : false;
$apOutstandingAt = is_string($apSource) ? strpos($apSource, '$this->intents->assertNoCompetingUnnotifiedCourseIntent(') : false;
$apFiscalWriteAt = is_string($apSource) ? strpos($apSource, '$this->operations->insert(') : false;
$check('AP audits retired CURS/USOC bank orders inside the enrollment lock before staging',
    $apLockAt !== false && $apRetiredAt !== false && $apFiscalWriteAt !== false
    && $apLockAt < $apRetiredAt && $apRetiredAt < $apFiscalWriteAt);
$check('AP checks unresolved cross-channel orders before staging',
    $apOutstandingAt !== false && $apFiscalWriteAt !== false
    && $apRetiredAt < $apOutstandingAt && $apOutstandingAt < $apFiscalWriteAt);
$check('AP reconciles USOC notifications and terminal retired records under lock',
    is_string($apSource)
    && str_contains($apSource, "i.SOURCE_TYPE IN ('CURS', 'USOC_ALUMNE')")
    && str_contains($apSource, 'LEFT JOIN redsys_verified_intent_retirement r')
    && str_contains($apSource, "sourceType === 'USOC_ALUMNE'"));
$check('AP only accepts signed byte-exact bank identity and canonical payer on settled fraction',
    is_string($apSource)
    && str_contains($apSource, 'BINARY n.DS_ORDER = BINARY i.DS_ORDER')
    && str_contains($apSource, 'BINARY p.DS_ORDER = BINARY i.DS_ORDER')
    && str_contains($apSource, 'n.SIGNATURE_VALID AS NOTIFICATION_SIGNATURE_VALID')
    && str_contains($apSource, 'n.IDPAG AS NOTIFICATION_IDPAG')
    && str_contains($apSource, '&& $notificationPayerMatches')
    && str_contains($apSource, '($intent[\'INTENT_STATUS\'] ?? null) !== \'PENDING\''));
$check('canonical generic service owns the one shared immutable retirement guard',
    is_string($genericSource)
    && str_contains($genericSource, 'public function assertRetiredEnrollmentOrdersStillUnpaid(')
    && str_contains($genericSource, 'public function assertVerifiedIndividualRetirementStillUnpaid(')
    && str_contains($genericSource, 'public function assertNoCompetingUnnotifiedCourseIntent('));

// End-to-end public checkout, real MySQL concurrency and real bank evidence
// remain separately gated; no assertion below claims that coverage.

echo "UC-112 specialized bank custody: {$passed} PASS / {$failed} FAIL (synthetic PDO only)" . PHP_EOL;
exit($failed === 0 ? 0 : 1);
