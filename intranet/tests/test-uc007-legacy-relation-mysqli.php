<?php

declare(strict_types=1);

// A MySQLi-compatible fake: num_rows is a PROPERTY, not a method.
// No live database or invoice mutations are performed.
final class Uc007LegacyStatement
{
    public int $num_rows = 0;
    private int $id = 0;
    private mixed $value = null;
    private bool $hasRow = false;
    private mixed $binding = null;

    public function __construct(private string $table) {}

    public function bind_param(string $type, int &$id): bool
    {
        if ($type !== 'i') throw new RuntimeException('Expected bound integer', 500);
        if (ConnexioWeb::$failBindParam) return false;
        $this->id = $id;
        return true;
    }

    public function execute(): bool
    {
        ConnexioWeb::$lastId = $this->id;
        $this->hasRow = array_key_exists($this->id, ConnexioWeb::$data[$this->table]);
        $this->value = $this->hasRow ? ConnexioWeb::$data[$this->table][$this->id] : null;
        if (ConnexioWeb::$failExecute) throw new RuntimeException('Simulated database error', 503);
        return !ConnexioWeb::$failExecuteFalse;
    }

    public function store_result(): bool
    {
        if (ConnexioWeb::$failStoreResult) return false;
        $this->num_rows = ConnexioWeb::$forcedRows ?? ($this->hasRow ? 1 : 0);
        return true;
    }

    public function bind_result(mixed &$relation): bool
    {
        if (ConnexioWeb::$failBindResult) return false;
        $this->binding =& $relation;
        return true;
    }

    public function fetch(): bool
    {
        if ($this->num_rows < 1 || ConnexioWeb::$failFetch) return false;
        $this->binding = $this->value;
        return true;
    }
}

class ConnexioWeb
{
    public static array $data = ['factures' => [], 'inscripcions' => []];
    public static bool $failExecute = false;
    public static bool $failExecuteFalse = false;
    public static bool $failBindParam = false;
    public static bool $failStoreResult = false;
    public static bool $failBindResult = false;
    public static ?int $forcedRows = null;
    public static bool $failFetch = false;
    public static string $lastTable = '';
    public static int $lastId = 0;
    public static int $closed = 0;
    public ?object $connexio = null;

    public function connectarBD(): void {}
    public function prepare(string $sql): Uc007LegacyStatement
    {
        if (!str_contains($sql, 'WHERE ID = ? LIMIT 1')) {
            throw new RuntimeException('SQL is not a bounded, parameterized read', 500);
        }
        $table = str_contains($sql, 'FROM factures') ? 'factures'
            : (str_contains($sql, 'FROM inscripcions') ? 'inscripcions' : '');
        if ($table === '') throw new RuntimeException('Unexpected table', 500);
        if (($table === 'factures') !== ($this instanceof ConnexioGestio)) {
            throw new RuntimeException('Read attempted on wrong database owner', 500);
        }
        self::$lastTable = $table;
        return new Uc007LegacyStatement($table);
    }
    public function closeStmt(): void { self::$closed++; }
    public function desconectarBD(): void {}
}

final class ConnexioGestio extends ConnexioWeb {}

require_once dirname(__DIR__) . '/SifLegacyInvoiceMutationGuard.php';

$guard = new SifLegacyInvoiceMutationGuard();
$passed = 0;
$errors = [];

function uc007LegacyCheck(string $name, callable $run, mixed $expected, ?int $errorCode = null): void
{
    global $passed, $errors;
    try {
        $actual = $run();
        if ($errorCode !== null) {
            $errors[] = "$name: unexpectedly succeeded";
        } elseif ($actual !== $expected) {
            $errors[] = "$name: expected " . var_export($expected, true)
                . ', got ' . var_export($actual, true);
        } else {
            ++$passed;
        }
    } catch (Throwable $e) {
        if ($errorCode !== null && $e->getCode() === $errorCode) ++$passed;
        else $errors[] = "$name: " . $e::class . ' ' . $e->getMessage();
    }
}

$invoice = new ReflectionMethod($guard, 'legacyInvoiceRelation');
$enrollment = new ReflectionMethod($guard, 'legacyEnrollmentRelation');

uc007LegacyCheck('no invoice relation', static fn () => $invoice->invoke($guard, 10), null);
uc007LegacyCheck('no enrollment relation', static fn () => $enrollment->invoke($guard, 11), null);

ConnexioWeb::$data['factures'][12] = '716';
uc007LegacyCheck('numeric invoice relation', static fn () => $invoice->invoke($guard, 12), 716);
uc007LegacyCheck('invoice bound id and correct table', static fn () =>
    [ConnexioWeb::$lastTable, ConnexioWeb::$lastId], ['factures', 12]);

ConnexioWeb::$data['inscripcions'][19] = '244';
uc007LegacyCheck('numeric enrollment relation', static fn () => $enrollment->invoke($guard, 19), 244);
uc007LegacyCheck('enrollment bound id and correct table', static fn () =>
    [ConnexioWeb::$lastTable, ConnexioWeb::$lastId], ['inscripcions', 19]);


/**
 * DEC-UC001-INSC-FACTREL-2026-10-18-01: the enrollment row exists, but
 * these markers mean NO RELATED INVOICE and UNPAID in the legacy record.
 * Do not confuse present NULL with an absent MySQL row; never return 503.
 */
foreach ([31 => null, 32 => '', 33 => '0', 34 => 0] as $enrollmentId => $marker) {
    ConnexioWeb::$data['inscripcions'][$enrollmentId] = $marker;
    uc007LegacyCheck('valid unpaid enrollment marker ' . $enrollmentId,
        static fn () => $enrollment->invoke($guard, $enrollmentId), null);
}

// Both legacy relation columns have the SAME approved NULL/zero/empty contract.
// Fake mysqli preserves the difference between a present NULL and no row.
foreach (['factures' => $invoice, 'inscripcions' => $enrollment] as $table => $method) {
    foreach ([41 => null, 42 => '', 43 => '0', 44 => 0, 45 => '000'] as $id => $marker) {
        ConnexioWeb::$data[$table][$id] = $marker;
        uc007LegacyCheck("$table legitimate empty relation ($id)",
            static fn () => $method->invoke($guard, $id), null);
    }
    foreach ([
        50 => 'abc',
        51 => '-7',
        52 => -7,
        53 => '1.5',
        54 => ' 0 ',
        55 => str_repeat('9', 30),
        56 => (string) PHP_INT_MAX . '0',
        57 => true,
        58 => 1.5,
        59 => '12xyz',
    ] as $id => $bad) {
        ConnexioWeb::$data[$table][$id] = $bad;
        uc007LegacyCheck("$table rejects corrupt relation ($id)",
            static fn () => $method->invoke($guard, $id), null, 503);
    }
    ConnexioWeb::$data[$table][60] = (string) PHP_INT_MAX;
    uc007LegacyCheck("$table accepts largest supported relation",
        static fn () => $method->invoke($guard, 60), PHP_INT_MAX);
    ConnexioWeb::$data[$table][61] = '00012';
    uc007LegacyCheck("$table accepts positive ID with leading zeros",
        static fn () => $method->invoke($guard, 61), 12);
}


ConnexioWeb::$failExecute = true;
uc007LegacyCheck('database failure never allows by default',
    static fn () => $invoice->invoke($guard, 12), null, 503);
ConnexioWeb::$failExecute = false;

// MySQLi may return false without an exception. Neither invoice nor enrollment
// may interpret such failures as absence of a legacy relation.
$closedBeforeFailures = ConnexioWeb::$closed;
ConnexioWeb::$failBindParam = true;
uc007LegacyCheck('invoice bind_param false fails closed',
    static fn () => $invoice->invoke($guard, 12), null, 503);
uc007LegacyCheck('enrollment bind_param false fails closed',
    static fn () => $enrollment->invoke($guard, 19), null, 503);
ConnexioWeb::$failBindParam = false;

ConnexioWeb::$failExecuteFalse = true;
uc007LegacyCheck('invoice execute false fails closed',
    static fn () => $invoice->invoke($guard, 12), null, 503);
uc007LegacyCheck('enrollment execute false fails closed',
    static fn () => $enrollment->invoke($guard, 19), null, 503);
ConnexioWeb::$failExecuteFalse = false;

ConnexioWeb::$failStoreResult = true;
uc007LegacyCheck('invoice store_result false fails closed',
    static fn () => $invoice->invoke($guard, 12), null, 503);
uc007LegacyCheck('enrollment store_result false fails closed',
    static fn () => $enrollment->invoke($guard, 19), null, 503);
ConnexioWeb::$failStoreResult = false;

ConnexioWeb::$failBindResult = true;
uc007LegacyCheck('invoice bind_result false fails closed',
    static fn () => $invoice->invoke($guard, 12), null, 503);
uc007LegacyCheck('enrollment bind_result false fails closed',
    static fn () => $enrollment->invoke($guard, 19), null, 503);
ConnexioWeb::$failBindResult = false;

uc007LegacyCheck('all false-return statements closed on failure',
    static fn () => ConnexioWeb::$closed - $closedBeforeFailures, 8);

ConnexioWeb::$forcedRows = -1;
uc007LegacyCheck('negative row count is an error',
    static fn () => $invoice->invoke($guard, 12), null, 503);
ConnexioWeb::$forcedRows = 2;
uc007LegacyCheck('more than LIMIT 1 row is an error',
    static fn () => $enrollment->invoke($guard, 19), null, 503);
ConnexioWeb::$forcedRows = null;

// Regression #443: a reported row with a failed fetch is NOT an absent relation.
ConnexioWeb::$failFetch = true;
$closedBeforeFailedFetch = ConnexioWeb::$closed;
uc007LegacyCheck('failed invoice fetch is unavailable, not absent', static fn () =>
    $invoice->invoke($guard, 12), null, 503);
uc007LegacyCheck('failed enrollment fetch is unavailable, not absent', static fn () =>
    $enrollment->invoke($guard, 19), null, 503);
uc007LegacyCheck('failed fetch closes both statements', static fn () =>
    ConnexioWeb::$closed - $closedBeforeFailedFetch >= 2, true);
ConnexioWeb::$failFetch = false;

uc007LegacyCheck('normal statement cleanup performed', static fn () =>
    ConnexioWeb::$closed >= 6, true);

// Full public guard flows with a fake internal SIF client: SQL is exercised only
// after the origin query has produced a complete, authorization-ready response.
final class SifInternalApiClient
{
    public array $calls = [];
    public function __construct(private array $responses) {}
    public function searchInvoices(string $actorId, array $roles, array $criteria, int $limit = 50): array
    {
        $this->calls[] = compact('actorId', 'roles', 'criteria', 'limit');
        return array_shift($this->responses) ?? [
            '_http_status' => 200, 'ok' => true, 'results' => [],
            'count' => 0, 'has_more' => false,
        ];
    }
}
final class Uc007LegacyActor
{
    public function getUsuari(): string { return 'staff-007'; }
    public function getRols(): array { return ['FACTURACIO']; }
}
function uc007Reply(bool $covered = false, int $status = 200): array
{
    return [
        '_http_status' => $status, 'ok' => true,
        'results' => $covered ? [['uuid_factura' => 'fixture']] : [],
        'count' => $covered ? 1 : 0, 'has_more' => false,
    ];
}

$previousGuard = getenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS');
$previousQuery = getenv('SIF_UC007_QUERY_ENABLED');
putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1');
putenv('SIF_UC007_QUERY_ENABLED=1');
try {
    $client = new SifInternalApiClient([uc007Reply(), uc007Reply(true)]);
    uc007LegacyCheck('invoice public guard blocks related SIF invoice', static fn () =>
        (new SifLegacyInvoiceMutationGuard($client))->assertLegacyMutationAllowed(new Uc007LegacyActor(), 12), null, 409);
    uc007LegacyCheck('invoice origin then relation calls', static fn () =>
        array_column($client->calls, 'criteria'), [
            ['source_type' => 'HISTORIC_WEB_FACTURES', 'source_ids' => [12]],
            ['factura_relacionada' => 716],
        ]);

    $client = new SifInternalApiClient([uc007Reply(), uc007Reply(true)]);
    uc007LegacyCheck('enrollment public guard blocks related SIF invoice', static fn () =>
        (new SifLegacyInvoiceMutationGuard($client))->assertLegacyEnrollmentAllowed(new Uc007LegacyActor(), 19), null, 409);
    uc007LegacyCheck('enrollment origin then relation calls', static fn () =>
        array_column($client->calls, 'criteria'), [
            ['source_type' => 'INSCRIPCIO', 'source_ids' => [19]],
            ['factura_relacionada' => 244],
        ]);


    // The valid legacy absence markers skip only the SECOND (relation) SIF
    // lookup. The first SIF query by INSCRIPCIO still protects paid/covered
    // records independently of this old column.
    foreach ([31 => null, 32 => '', 33 => '0', 34 => 0] as $enrollmentId => $marker) {
        $client = new SifInternalApiClient([uc007Reply()]);
        uc007LegacyCheck('no 503/409 for valid legacy unpaid marker ' . $enrollmentId,
            static function () use ($client, $enrollmentId): bool {
                (new SifLegacyInvoiceMutationGuard($client))->assertLegacyEnrollmentAllowed(
                    new Uc007LegacyActor(), $enrollmentId
                );
                return true;
            }, true);
        uc007LegacyCheck('first SIF origin query retained for marker ' . $enrollmentId,
            static fn () => array_column($client->calls, 'criteria'),
            [['source_type' => 'INSCRIPCIO', 'source_ids' => [$enrollmentId]]]);
    }

    $client = new SifInternalApiClient([uc007Reply(true)]);
    uc007LegacyCheck('SIF coverage still blocks with legacy NULL relation',
        static fn () => (new SifLegacyInvoiceMutationGuard($client))
            ->assertLegacyEnrollmentAllowed(new Uc007LegacyActor(), 31), null, 409);
    uc007LegacyCheck('covered origin does not need legacy second query',
        static fn () => count($client->calls), 1);

    $client = new SifInternalApiClient([uc007Reply(true)]);
    uc007LegacyCheck('direct coverage blocks before legacy lookup', static fn () =>
        (new SifLegacyInvoiceMutationGuard($client))->assertLegacyMutationAllowed(new Uc007LegacyActor(), 12), null, 409);
    uc007LegacyCheck('direct coverage requires one query', static fn () => count($client->calls), 1);

    $client = new SifInternalApiClient([uc007Reply(false, 503)]);
    uc007LegacyCheck('internal API failure fails closed', static fn () =>
        (new SifLegacyInvoiceMutationGuard($client))->assertLegacyMutationAllowed(new Uc007LegacyActor(), 12), null, 503);

    // Corrupt stored relations are errors, not absence of an invoice. The
    // first SIF coverage lookup still happens, but no second lookup or
    // legacy write is allowed after the failed MySQL read.
    foreach ([
        'factures' => ['method' => 'assertLegacyMutationAllowed',
                       'criteria' => ['source_type' => 'HISTORIC_WEB_FACTURES', 'source_ids' => [50]]],
        'inscripcions' => ['method' => 'assertLegacyEnrollmentAllowed',
                          'criteria' => ['source_type' => 'INSCRIPCIO', 'source_ids' => [50]]],
    ] as $table => $case) {
        foreach ([50, 51, 55, 56] as $badId) {
            $client = new SifInternalApiClient([uc007Reply()]);
            $instance = new SifLegacyInvoiceMutationGuard($client);
            $method = $case['method'];
            uc007LegacyCheck("$table bad stored relation blocks publicly ($badId)",
                static fn () => $instance->$method(new Uc007LegacyActor(), $badId), null, 503);
            uc007LegacyCheck("$table corrupt relation queries SIF origin once ($badId)",
                static fn () => array_column($client->calls, 'criteria'),
                [[
                    'source_type' => $table === 'factures'
                        ? 'HISTORIC_WEB_FACTURES' : 'INSCRIPCIO',
                    'source_ids' => [$badId],
                ]]);
        }
    }

    // The two legitimate markers at invoice-level also preserve the
    // mandatory SIF origin lookup and allow proceeding only if uncovered.
    foreach ([41, 42, 43, 44, 45] as $invoiceId) {
        $client = new SifInternalApiClient([uc007Reply()]);
        uc007LegacyCheck("invoice legitimate missing relation passes ($invoiceId)",
            static function () use ($client, $invoiceId): bool {
                (new SifLegacyInvoiceMutationGuard($client))
                    ->assertLegacyMutationAllowed(new Uc007LegacyActor(), $invoiceId);
                return true;
            }, true);
        uc007LegacyCheck("invoice legitimate marker checks SIF once ($invoiceId)",
            static fn () => count($client->calls), 1);
    }
    $client = new SifInternalApiClient([uc007Reply(true)]);
    uc007LegacyCheck('SIF invoice coverage still blocks with NULL relation',
        static fn () => (new SifLegacyInvoiceMutationGuard($client))
            ->assertLegacyMutationAllowed(new Uc007LegacyActor(), 41), null, 409);

    // A false MySQLi result must stop the public flow after origin search.
    ConnexioWeb::$failExecuteFalse = true;
    $client = new SifInternalApiClient([uc007Reply()]);
    uc007LegacyCheck('invoice public guard rejects execute false', static fn () =>
        (new SifLegacyInvoiceMutationGuard($client))->assertLegacyMutationAllowed(new Uc007LegacyActor(), 12), null, 503);
    uc007LegacyCheck('execute false never queries SIF relation', static fn () =>
        count($client->calls), 1);
    ConnexioWeb::$failExecuteFalse = false;

    ConnexioWeb::$failStoreResult = true;
    $client = new SifInternalApiClient([uc007Reply()]);
    uc007LegacyCheck('enrollment public guard rejects store_result false', static fn () =>
        (new SifLegacyInvoiceMutationGuard($client))->assertLegacyEnrollmentAllowed(new Uc007LegacyActor(), 19), null, 503);
    uc007LegacyCheck('store_result false never queries SIF relation', static fn () =>
        count($client->calls), 1);
    ConnexioWeb::$failStoreResult = false;

    // With the origin absent in SIF, a failed MySQL fetch MUST fail closed
    // before a second SIF query and before any writer can proceed.
    ConnexioWeb::$failFetch = true;
    $client = new SifInternalApiClient([uc007Reply()]);
    uc007LegacyCheck('invoice public guard refuses failed fetch', static fn () =>
        (new SifLegacyInvoiceMutationGuard($client))->assertLegacyMutationAllowed(new Uc007LegacyActor(), 12), null, 503);
    uc007LegacyCheck('invoice failed fetch makes only origin query', static fn () =>
        count($client->calls), 1);

    $client = new SifInternalApiClient([uc007Reply()]);
    uc007LegacyCheck('enrollment public guard refuses failed fetch', static fn () =>
        (new SifLegacyInvoiceMutationGuard($client))->assertLegacyEnrollmentAllowed(new Uc007LegacyActor(), 19), null, 503);
    uc007LegacyCheck('enrollment failed fetch makes only origin query', static fn () =>
        count($client->calls), 1);
} finally {
    ConnexioWeb::$failFetch = false;
    if ($previousGuard === false) putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS');
    else putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=' . $previousGuard);
    if ($previousQuery === false) putenv('SIF_UC007_QUERY_ENABLED');
    else putenv('SIF_UC007_QUERY_ENABLED=' . $previousQuery);
}

foreach ($errors as $error) fwrite(STDERR, "[FAIL] $error\n");
echo sprintf("UC-007 legacy MySQLi relation: %d passed, %d failed\n", $passed, count($errors));
exit($errors === [] ? 0 : 1);
