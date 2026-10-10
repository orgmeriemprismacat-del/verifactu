<?php

declare(strict_types=1);

// A MySQLi-compatible fake: num_rows is a PROPERTY, not a method.
// No live database or invoice mutations are performed.
final class Uc007LegacyStatement
{
    public int $num_rows = 0;
    private int $id = 0;
    private mixed $value = null;
    private mixed $binding = null;

    public function __construct(private string $table) {}

    public function bind_param(string $type, int &$id): void
    {
        if ($type !== 'i') throw new RuntimeException('Expected bound integer', 500);
        $this->id = $id;
    }

    public function execute(): void
    {
        ConnexioWeb::$lastId = $this->id;
        $this->value = ConnexioWeb::$data[$this->table][$this->id] ?? null;
        if (ConnexioWeb::$failExecute) throw new RuntimeException('Simulated database error', 503);
    }

    public function store_result(): void
    {
        $this->num_rows = $this->value === null ? 0 : 1;
    }

    public function bind_result(mixed &$relation): void
    {
        $this->binding =& $relation;
    }

    public function fetch(): bool
    {
        if ($this->num_rows < 1 || ConnexioWeb::$failFetch) return false;
        $this->binding = $this->value;
        return true;
    }
}

final class ConnexioWeb
{
    public static array $data = ['factures' => [], 'inscripcions' => []];
    public static bool $failExecute = false;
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
        self::$lastTable = $table;
        return new Uc007LegacyStatement($table);
    }
    public function closeStmt(): void { self::$closed++; }
    public function desconectarBD(): void {}
}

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

ConnexioWeb::$data['factures'][13] = 'abc';
uc007LegacyCheck('malformed historical relation retains existing null contract',
    static fn () => $invoice->invoke($guard, 13), null);

ConnexioWeb::$data['factures'][14] = '-7';
uc007LegacyCheck('negative relation retains existing null contract',
    static fn () => $invoice->invoke($guard, 14), null);

ConnexioWeb::$failExecute = true;
uc007LegacyCheck('database failure never allows by default',
    static fn () => $invoice->invoke($guard, 12), null, 503);
ConnexioWeb::$failExecute = false;

uc007LegacyCheck('normal statement cleanup performed', static fn () =>
    ConnexioWeb::$closed >= 6, true);

foreach ($errors as $error) fwrite(STDERR, "[FAIL] $error\n");
echo sprintf("UC-007 legacy MySQLi relation: %d passed, %d failed\n", $passed, count($errors));
exit($errors === [] ? 0 : 1);
