<?php

declare(strict_types=1);

/**
 * UC-020/020a: execute the actual WEB history readers with synthetic mysqli
 * statement doubles. No database, SOAP, identity data, email or payment.
 *
 * php -n web/tests/uc020a_history_lookup_failclosed_offline_test.php
 */
// Under php -n the mysqli extension is absent; model its strict exception.
if (!class_exists('mysqli_sql_exception')) {
    class mysqli_sql_exception extends RuntimeException {}
}

final class Uc020HistoryStatement
{
    public int $num_rows;
    public array $boundValues = [];
    public array $called = [];

    public function __construct(private int $count, private string $failure)
    {
        $this->num_rows = $count;
    }

    public function bind_param(string $types, mixed &...$values): bool
    {
        if ($this->failure === 'throw-bind') {
            throw new mysqli_sql_exception('SYNTHETIC_SQL_BIND');
        }
        $this->called[] = 'bind';
        $this->boundValues = [$types, ...$values];
        return $this->failure !== 'bind';
    }

    public function execute(): bool
    {
        if ($this->failure === 'throw-execute') {
            $this->called[] = 'execute';
            throw new mysqli_sql_exception('SYNTHETIC_SQL_EXECUTE');
        }
        $this->called[] = 'execute';
        return $this->failure !== 'execute';
    }

    public function store_result(): bool
    {
        if ($this->failure === 'throw-store') {
            $this->called[] = 'store';
            throw new mysqli_sql_exception('SYNTHETIC_SQL_STORE');
        }
        $this->called[] = 'store';
        return $this->failure !== 'store';
    }
}

final class Uc020HistoryConnection
{
    public ?Uc020HistoryStatement $statement = null;
    public int $closes = 0;
    public string $sql = '';

    public function __construct(private int $count, private string $failure) {}

    public function prepare(string $sql): Uc020HistoryStatement|false
    {
        $this->sql = $sql;
        if ($this->failure === 'prepare') {
            return false;
        }
        if ($this->failure === 'throw-prepare') {
            throw new mysqli_sql_exception('SYNTHETIC_SQL_PREPARE');
        }
        $this->statement = new Uc020HistoryStatement($this->count, $this->failure);
        return $this->statement;
    }

    public function closeStmt(): void
    {
        ++$this->closes;
    }
}

/** @return array{value:bool|null,error:Throwable|null,db:Uc020HistoryConnection} */
function uc020RunHistoryReader(string $which, int $count, string $failure): array
{
    $connexio = new Uc020HistoryConnection($count, $failure);
    $doc = '00000000T'; // purely synthetic input, never a real identity
    $codi = 'COURSE-SYNTH';
    $value = null;
    $error = null;
    try {
        if ($which === 'ap') {
            include dirname(__DIR__) . '/app/inc/buscarAlumnePrisMa.php';
            $value = $alumnePrisma;
        } elseif ($which === 'jornada') {
            include dirname(__DIR__) . '/app/inc/buscarAlumneJornada.php';
            $value = $alumneJornada;
        } else {
            throw new LogicException('Unknown reader under test');
        }
    } catch (Throwable $e) {
        $error = $e;
    }
    return ['value' => $value, 'error' => $error, 'db' => $connexio];
}

$checks = 0;
$check = static function (bool $ok, string $description) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException('UC020_HISTORY_FAIL: ' . $description);
    }
    ++$checks;
};

foreach (['ap', 'jornada'] as $which) {
    foreach ([0, 1, 2] as $rows) {
        $out = uc020RunHistoryReader($which, $rows, '');
        $check($out['error'] === null, "$which: successful statement must not throw");
        $check($out['value'] === ($rows > 0), "$which: exactly zero rows is genuine denial");
        $check($out['db']->closes === 1, "$which: closes successful statement");
        $check($out['db']->statement?->called === ['bind', 'execute', 'store'],
            "$which: all statement operations completed");
        $check(str_contains($out['db']->sql, 'FROM inscripcions'), "$which: uses canonical WEB history");
        if ($which === 'ap') {
            $check(str_contains($out['db']->sql, 'GENERAT=1')
                && str_contains($out['db']->sql, "!='M'")
                && str_contains($out['db']->sql, 'PAGAMENT>0'),
                'AP: generated/gift/paid history and D/M exclusions preserved');
            $check(str_contains($out['db']->sql, 'g.USAT = i.ID')
                && str_contains($out['db']->sql, 'g.FACT_REL <=> i.FACTURA_RELACIONADA')
                && str_contains($out['db']->sql, 'COUNT(*) = 1'),
                'AP: provisional or contradictory gift history excluded');
            $check($out['db']->statement?->boundValues === ['sssss', '00000000T', null, null, null, null],
                'AP: legacy caller binds number plus four null classification parameters');
        } else {
            $check(str_contains($out['db']->sql, 'CURS LIKE ?')
                && str_contains($out['db']->sql, 'PAGAMENT>0'),
                'Jornada: prior course pattern and paid history preserved');
            $check($out['db']->statement?->boundValues === ['sss', 'COURSE-SYNTH%0%', '00000000T', 'D'],
                'Jornada: bound pattern/doc/status are correct');
        }
    }
    foreach (['prepare', 'bind', 'execute', 'store'] as $failure) {
        $out = uc020RunHistoryReader($which, 0, $failure);
        $code = $which === 'ap' ? 'COURSE_AP_HISTORY_QUERY_FAILED' : 'COURSE_JORNADA_HISTORY_QUERY_FAILED';
        $check($out['value'] === null,
            "$which/$failure: transport error must never be returned as a denial");
        $check($out['error'] instanceof RuntimeException
            && $out['error']->getMessage() === $code
            && $out['error']->getCode() === 503,
            "$which/$failure: error is explicit and retryable");
        $check($out['db']->closes === ($failure === 'prepare' ? 0 : 1),
            "$which/$failure: prepared statement always closes");
        $expectedSteps = match ($failure) {
            'prepare' => null,
            'bind' => ['bind'],
            'execute' => ['bind', 'execute'],
            'store' => ['bind', 'execute', 'store'],
        };
        $check($out['db']->statement?->called === $expectedSteps,
            "$which/$failure: stops at failed operation");
    }
    // PHP 8.1+ default mysqli mode throws instead of returning false.
    foreach (['prepare', 'bind', 'execute', 'store'] as $stage) {
        $out = uc020RunHistoryReader($which, 0, 'throw-' . $stage);
        $code = $which === 'ap' ? 'COURSE_AP_HISTORY_QUERY_FAILED' : 'COURSE_JORNADA_HISTORY_QUERY_FAILED';
        $check($out['value'] === null, "$which/throw-$stage: cannot be a denial");
        $check($out['error'] instanceof RuntimeException
            && $out['error']->getMessage() === $code
            && $out['error']->getCode() === 503,
            "$which/throw-$stage: normalized error code");
        $check($out['error']?->getPrevious() instanceof mysqli_sql_exception,
            "$which/throw-$stage: preserves SQL cause internally");
        $check(!str_contains((string) $out['error']?->getMessage(), 'SYNTHETIC_SQL'),
            "$which/throw-$stage: SQL details excluded from public message");
        $check($out['db']->closes === ($stage === 'prepare' ? 0 : 1),
            "$which/throw-$stage: prepared statement closes");
    }
}

echo "UC-020 AP/Jornada history readers: {$checks} PASS (actual PHP sources, synthetic statements; no MySQL/HTTP/E2E)\n";
