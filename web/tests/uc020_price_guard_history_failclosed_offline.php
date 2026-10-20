<?php

declare(strict_types=1);

// MySQLi unavailable/absent history is not a definitive AP/Jornada denial.
// Run under php -n with synthetic mysqli classes; no database is opened.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (!class_exists('mysqli')) { class mysqli {} }
if (!class_exists('mysqli_stmt')) { class mysqli_stmt {} }
if (!class_exists('mysqli_sql_exception')) { class mysqli_sql_exception extends RuntimeException {} }

require dirname(__DIR__) . '/inc/CourseRegistrationPriceGuard.php';

final class Uc020PriceStmt extends mysqli_stmt
{
    public int $num_rows;
    public array $params = [];
    public int $closed = 0;
    private array $refs = [];
    public function __construct(public array $step)
    {
        $this->num_rows = $step['num_rows'] ?? 1;
    }
    public function bind_param(string $types, mixed &...$variables): bool
    {
        $this->params = [$types, ...$variables];
        if (($this->step['bind_throws'] ?? false) === true) throw new mysqli_sql_exception('SECRET_SQL_BIND');
        return ($this->step['bind_false'] ?? false) !== true;
    }
    public function execute(?array $params = null): bool
    {
        if (($this->step['execute_throws'] ?? false) === true) throw new mysqli_sql_exception('SECRET_SQL_EXECUTE');
        return ($this->step['execute_false'] ?? false) !== true;
    }
    public function store_result(): bool
    {
        if (($this->step['store_throws'] ?? false) === true) throw new mysqli_sql_exception('SECRET_SQL_STORE');
        return ($this->step['store_false'] ?? false) !== true;
    }
    public function bind_result(mixed &...$variables): bool
    {
        $this->refs = [];
        foreach ($variables as &$value) $this->refs[] = &$value;
        if (($this->step['result_throws'] ?? false) === true) throw new mysqli_sql_exception('SECRET_SQL_RESULT');
        return ($this->step['result_false'] ?? false) !== true;
    }
    public function fetch(): ?bool
    {
        if (($this->step['fetch_throws'] ?? false) === true) throw new mysqli_sql_exception('SECRET_SQL_FETCH');
        if (($this->step['fetch_false'] ?? false) === true) return false;
        foreach ($this->step['values'] ?? [] as $n => $value) $this->refs[$n] = $value;
        return true;
    }
    public function close(): bool { ++$this->closed; return true; }
}

final class Uc020PriceDb extends mysqli
{
    public array $sql = [];
    public array $stmts = [];
    private int $next = 0;
    public function __construct(public array $steps) {}
    public function prepare(string $query): mysqli_stmt|false
    {
        $this->sql[] = $query;
        if (!array_key_exists($this->next, $this->steps)) throw new LogicException('Unexpected SQL query');
        $step = $this->steps[$this->next++];
        if (($step['prepare_throws'] ?? false) === true) throw new mysqli_sql_exception('SECRET_SQL_PREPARE');
        if (($step['prepare_false'] ?? false) === true) return false;
        return $this->stmts[] = new Uc020PriceStmt($step);
    }
}

function uc020Entitlement(mysqli $db, int $type, string $document = 'DOC_TEST'): void
{
    (new ReflectionMethod(CourseRegistrationPriceGuard::class, 'assertEntitlement'))
        ->invoke(null, $db, $type, 'COURSE', $document, []);
}
function uc020Error(callable $action, string $message, int $code): bool
{
    try { $action(); return false; }
    catch (Throwable $error) {
        return $error instanceof RuntimeException && $error->getMessage() === $message
            && $error->getCode() === $code && !str_contains($error->getMessage(), 'SECRET_SQL_');
    }
}
$pass = $fail = 0;
function uc020Check(string $name, bool $ok): void
{
    global $pass, $fail;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? ++$pass : ++$fail;
}

foreach ([1, 3] as $type) {
    $db = new Uc020PriceDb([['num_rows' => 1]]);
    uc020Entitlement($db, $type);
    uc020Check('eligible-type-' . $type, count($db->stmts) === 1
        && $db->stmts[0]->closed === 1
        && ($type === 1 ? $db->stmts[0]->params === ['s', 'DOC_TEST']
                       : $db->stmts[0]->params === ['ss', 'COURSE%0%', 'DOC_TEST']));
    uc020Check('no-eligible-history-type-' . $type,
        uc020Error(fn() => uc020Entitlement(new Uc020PriceDb([['num_rows' => 0]]), $type),
            'COURSE_DISCOUNT_NOT_ELIGIBLE', 0));
    foreach (['prepare_false', 'prepare_throws', 'bind_false', 'bind_throws', 'execute_false', 'execute_throws', 'store_false', 'store_throws'] as $fault) {
        $db = new Uc020PriceDb([[$fault => true]]);
        uc020Check('history-' . $type . '-' . $fault . '-503',
            uc020Error(fn() => uc020Entitlement($db, $type), 'COURSE_DISCOUNT_HISTORY_QUERY_FAILED', 503)
            && ($fault === 'prepare_false' || $fault === 'prepare_throws'
                ? count($db->stmts) === 0 : $db->stmts[0]->closed === 1));
    }
}
uc020Check('empty-document-denied-before-sql',
    uc020Error(fn() => uc020Entitlement(new Uc020PriceDb([]), 1, ''), 'COURSE_DISCOUNT_DOCUMENT_REQUIRED', 0));
putenv('WEB_CARNET_JOVE_ENABLED=0');
uc020Check('carnet-jove-still-unavailable',
    uc020Error(fn() => uc020Entitlement(new Uc020PriceDb([]), 2), 'COURSE_DISCOUNT_OPTION_NOT_SELECTED', 0));

// The full owner class also contains validate(), where the base and discount
// tariff mysqli checks live. Execute those paths when the full file is present
// (e.g. Actions). Local method-excerpt runs explicitly skip this extra scope.
if (method_exists(CourseRegistrationPriceGuard::class, 'validate')) {
    $posted = [
        'tipusDescompte' => '1', 'preuCar' => '100.00', 'preuDescompte' => '80.00',
        'promocioAplicada' => '', 'promocioATrobadaplicada' => '',
    ];
    $valid = [
        ['num_rows' => 1, 'values' => ['100.00', '2026-10-01 00:00:00', null]],
        ['num_rows' => 1],
        ['num_rows' => 1, 'values' => ['80.00']],
    ];
    $db = new Uc020PriceDb($valid);
    $result = CourseRegistrationPriceGuard::validate($db, 5, 'COURSE', '30', '10', 'DOC_TEST', 'N', $posted);
    uc020Check('full-validate-ap-price', $result['base'] === '100.00' && $result['net'] === '80.00');
    foreach ([0, 2] as $step) {
        $message = $step === 0 ? 'COURSE_BASE_PRICE_QUERY_FAILED' : 'COURSE_DISCOUNT_QUERY_FAILED';
        foreach (['prepare_false','prepare_throws','bind_false','bind_throws','execute_false','execute_throws','store_false','store_throws','result_false','result_throws','fetch_false','fetch_throws'] as $fault) {
            $steps = $valid;
            $steps[$step] = [$fault => true, 'num_rows' => 1, 'values' => $valid[$step]['values'] ?? []];
            uc020Check('tariff-' . $step . '-' . $fault . '-503', uc020Error(
                fn() => CourseRegistrationPriceGuard::validate(new Uc020PriceDb($steps), 5, 'COURSE', '30', '10', 'DOC_TEST', 'N', $posted),
                $message, 503
            ));
        }
    }
}

printf('UC020 WEB guard mysqli: %d PASS / %d FAIL' . PHP_EOL, $pass, $fail);
exit($fail === 0 && $pass >= 22 ? 0 : 1);
