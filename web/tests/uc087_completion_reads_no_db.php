<?php
declare(strict_types=1);
// PREPARED ONLY; native PHP execution remains expressly deferred.
// Run later: php -n web/tests/uc087_completion_reads_no_db.php
// Real read helpers/renderer with in-memory driver doubles; no SQL engine,
// connection, HTTP, SMTP, enrollment, payment or DDL can run.
if (class_exists('mysqli', false) || class_exists('mysqli_stmt', false)) {
    throw new RuntimeException('Use php -n without mysqli for this synthetic fixture');
}
class mysqli_sql_exception extends RuntimeException {}
class mysqli_stmt
{
    public int|string $num_rows;
    public int $errno = 0, $closes = 0, $rowErrno = 0, $eofErrno = 0;
    public bool $bindOk = true, $executeOk = true, $storeOk = true, $resultOk = true;
    public bool $closeThrows = false, $fetchThrows = false;
    private int $cursor = 0;
    private array $bindings = [];
    public function __construct(private array $steps, int|string|null $expected = null)
    { $this->num_rows = $expected ?? count(array_filter($steps, 'is_array')); }
    public function bind_param(string $types, mixed &...$values): bool { return $this->bindOk; }
    public function execute(): bool { return $this->executeOk; }
    public function store_result(): bool { return $this->storeOk; }
    public function bind_result(mixed &...$values): bool
    {
        foreach ($values as &$value) $this->bindings[] = &$value;
        return $this->resultOk;
    }
    public function fetch(): ?bool
    {
        if ($this->fetchThrows) throw new RuntimeException('SYNTHETIC_READ_FAILURE', 503);
        $step = $this->steps[$this->cursor++] ?? null;
        if ($step === null || $step === false) { $this->errno = $this->eofErrno; return $step; }
        if (!is_array($step) || count($step) !== count($this->bindings)) {
            throw new LogicException('Malformed synthetic row');
        }
        foreach ($step as $index => $value) $this->bindings[$index] = $value;
        $this->errno = $this->rowErrno;
        return true;
    }
    public function close(): bool
    {
        ++$this->closes;
        if ($this->closeThrows) throw new RuntimeException('SYNTHETIC_STATEMENT_CLOSE_FAILURE');
        return true;
    }
}
class mysqli
{
    public function __construct(private mysqli_stmt $statement) {}
    public function prepare(string $sql): mysqli_stmt
    {
        if (!str_starts_with($sql, 'SELECT ')) throw new LogicException('Writes forbidden');
        return $this->statement;
    }
}
final class ConnexioBBDDSTMT
{
    public static array $plan = [], $instances = [];
    public static bool $closeThrows = false, $connectThrows = false;
    public int $closes = 0;
    private array $statements;
    public function __construct() { $this->statements = self::$plan; self::$instances[] = $this; }
    public function connectarBD(): void
    { if (self::$connectThrows) throw new RuntimeException('SYNTHETIC_CONNECT_FAILURE', 503); }
    public function prepare(string $sql): mysqli_stmt|false
    {
        if (!str_starts_with($sql, 'SELECT ')) throw new LogicException('Writes forbidden');
        if ($this->statements === []) throw new LogicException('Unexpected extra query');
        $next = array_shift($this->statements);
        if ($next instanceof Throwable) throw $next;
        return $next;
    }
    public function closeStmt(): void { throw new LogicException('Renderer must close its owned statement directly'); }
    public function desconectarBD(): void
    {
        ++$this->closes;
        if (self::$closeThrows) throw new RuntimeException('SYNTHETIC_CONNECTION_CLOSE_FAILURE');
    }
}
require_once dirname(__DIR__) . '/app/inc/Uc107EnrollmentReceipt.php';
require_once dirname(__DIR__) . '/app/inc/Uc087LegacyStudentAccount.php';
$checks = 0;
$check = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL '.$label);
    ++$checks;
};
// Invoke only the real private SELECT helper; no receipt constructor, journal
// mutation, token generation or application route is evaluated.
$receiptClass = new ReflectionClass(Uc107EnrollmentReceipt::class);
$read = $receiptClass->getMethod('rows');
$dbProperty = $receiptClass->getProperty('db');
$runRead = static function (mysqli_stmt $statement) use ($receiptClass,$read,$dbProperty): array {
    $receipt = $receiptClass->newInstanceWithoutConstructor();
    $dbProperty->setValue($receipt, new mysqli($statement));
    try { return ['rows'=>$read->invoke($receipt,'SELECT SYNTHETIC_READ','',[],['id']), 'error'=>null]; }
    catch (Throwable $error) { return ['rows'=>null,'error'=>$error]; }
};
foreach ([
    [[],0,0,true], [[[11]],1,0,true], [[[11],[12],[13]],3,0,true],
    [[false],1,0,false], [[[11],false],2,0,false], [[[11]],2,0,false],
    [[[11],[12]],1,0,false], [[],0,1064,false], [[[11]],1,1064,false],
    [[[11]],1,0,false,1064],
    [[[11]],'1',0,false], [[], -1,0,false],
] as $index => $case) {
    [$steps,$expected,$errno,$accept] = $case;
    $statement = new mysqli_stmt($steps,$expected); $statement->eofErrno = $errno;
    $statement->rowErrno = $case[4] ?? 0;
    $answer = $runRead($statement);
    $check(($answer['error'] === null) === $accept, 'receipt complete SELECT '.$index);
    $check($statement->closes === 1, 'receipt statement closed once '.$index);
}
foreach (['executeOk','storeOk','resultOk'] as $flag) {
    $statement = new mysqli_stmt([[11]]); $statement->$flag = false;
    $answer = $runRead($statement);
    $check($answer['error'] instanceof RuntimeException && $statement->closes === 1, 'receipt '.$flag.' refusal');
}
$metadata = ['int','int(11)','NO',''];
foreach ([
    [[$metadata],0,0,true], [[$metadata],1064,0,false], [[$metadata],0,1064,false],
    [[],0,0,false], [[false],0,0,false], [[$metadata,false],0,0,false],
    [[$metadata,$metadata],0,0,false],
] as $index => [$steps,$rowErrno,$eofErrno,$accept]) {
    $statement = new mysqli_stmt($steps); $statement->rowErrno = $rowErrno; $statement->eofErrno = $eofErrno;
    $error = null;
    try { Uc087LegacyStudentAccount::assertStorageReady(new mysqli($statement)); }
    catch (Throwable $failure) { $error = $failure; }
    $check(($error === null) === $accept && $statement->closes === 1, 'account clean metadata/EOF '.$index);
    if (!$accept) $check($error instanceof Uc087LegacyStudentAccountStorageException && $error->getCode() === 503,
        'account controlled storage exception '.$index);
}
$previousDirectory = getcwd();
chdir(dirname(__DIR__));
try {
    require_once 'PagamentCursAutomatic.php';
    $row = [11,2026,'10','SYNTH','90','0',0,'student@example.invalid',str_repeat('A',30),'17',0,1];
    $edition = ['Synthetic course',20,'2026-11-01','2026-11-30'];
    $runRenderer = static function (array $plan, ?int $expected = 11, bool $closeThrows = false, bool $connectThrows = false): ?Throwable {
        ConnexioBBDDSTMT::$plan = $plan; ConnexioBBDDSTMT::$instances = [];
        ConnexioBBDDSTMT::$closeThrows = $closeThrows; ConnexioBBDDSTMT::$connectThrows = $connectThrows;
        try { new PagamentCursAutomatic('17',$expected); return null; }
        catch (Throwable $error) { return $error; }
    };
    foreach ([false,true] as $cleanupThrows) {
        $first = new mysqli_stmt([$row]); $second = new mysqli_stmt([$edition]);
        $first->closeThrows = $cleanupThrows; $second->closeThrows = $cleanupThrows;
        $error = $runRenderer([$first,$second],11,$cleanupThrows);
        $check($error === null && $first->closes === 1 && $second->closes === 1
            && ConnexioBBDDSTMT::$instances[0]->closes === 1, 'renderer success cleanup once');
        $first = new mysqli_stmt([false],1); $first->closeThrows = $cleanupThrows;
        $error = $runRenderer([$first],11,$cleanupThrows);
        $check($error?->getMessage() === 'UC107_COURSE_CONFIRMATION_UNAVAILABLE' && $error->getCode() === 503
            && $first->closes === 1 && ConnexioBBDDSTMT::$instances[0]->closes === 1,
            'renderer cleanup preserves original controlled exception');
    }
    foreach (['bindOk','executeOk','storeOk','resultOk'] as $flag) {
        $first = new mysqli_stmt([$row]); $first->$flag = false;
        $error = $runRenderer([$first]);
        $check($error?->getMessage() === 'UC107_COURSE_CONFIRMATION_UNAVAILABLE'
            && $first->closes === 1 && ConnexioBBDDSTMT::$instances[0]->closes === 1, 'renderer '.$flag.' cleanup');
    }
    foreach ([
        [[$row],1,1064,0], [[$row],1,0,1064], [[$row,false],1,0,0],
        [[$row,$row],1,0,0], [[],1,0,0], [[],0,0,0], [[$row,$row],2,0,0],
    ] as $index => [$steps,$expectedRows,$rowErrno,$eofErrno]) {
        $first = new mysqli_stmt($steps,$expectedRows); $first->rowErrno = $rowErrno; $first->eofErrno = $eofErrno;
        $error = $runRenderer([$first]);
        $check($error?->getMessage() === 'UC107_COURSE_CONFIRMATION_UNAVAILABLE' && $error->getCode() === 503
            && $first->closes === 1 && ConnexioBBDDSTMT::$instances[0]->closes === 1,
            'renderer enrollment cursor failure cleanup '.$index);
    }
    foreach (['bindOk','executeOk','storeOk','resultOk'] as $flag) {
        $first = new mysqli_stmt([$row]); $second = new mysqli_stmt([$edition]); $second->$flag = false;
        $error = $runRenderer([$first,$second]);
        $check($error?->getMessage() === 'UC107_COURSE_CONFIRMATION_UNAVAILABLE' && $error->getCode() === 503
            && $first->closes === 1 && $second->closes === 1 && ConnexioBBDDSTMT::$instances[0]->closes === 1,
            'renderer edition '.$flag.' failure cleanup');
    }
    foreach ([
        [[$edition],1,1064,0], [[$edition],1,0,1064], [[$edition,false],1,0,0],
        [[$edition,$edition],1,0,0], [[],1,0,0], [[],0,0,0], [[$edition,$edition],2,0,0],
    ] as $index => [$steps,$expectedRows,$rowErrno,$eofErrno]) {
        $first = new mysqli_stmt([$row]); $second = new mysqli_stmt($steps,$expectedRows);
        $second->rowErrno = $rowErrno; $second->eofErrno = $eofErrno;
        $error = $runRenderer([$first,$second]);
        $check($error?->getMessage() === 'UC107_COURSE_CONFIRMATION_UNAVAILABLE' && $error->getCode() === 503
            && $first->closes === 1 && $second->closes === 1 && ConnexioBBDDSTMT::$instances[0]->closes === 1,
            'renderer edition cursor failure cleanup '.$index);
    }
    $first = new mysqli_stmt([$row]);
    $error = $runRenderer([$first,false]);
    $check($error?->getCode() === 503 && $first->closes === 1
        && ConnexioBBDDSTMT::$instances[0]->closes === 1, 'renderer edition prepare failure cleanup');
    foreach ([false,true] as $editionFailure) {
        $driverFailure = new mysqli_sql_exception('PRIVATE_SYNTHETIC_DATABASE_DETAIL');
        $first = new mysqli_stmt([$row]);
        $error = $runRenderer($editionFailure ? [$first,$driverFailure] : [$driverFailure]);
        $check($error?->getMessage() === 'UC107_COURSE_CONFIRMATION_UNAVAILABLE' && $error->getCode() === 503
            && $error->getPrevious() === $driverFailure && $first->closes === (int) $editionFailure
            && ConnexioBBDDSTMT::$instances[0]->closes === 1, 'renderer strict driver exception controlled cleanup');
    }
    $error = $runRenderer([false]);
    $check($error?->getCode() === 503 && ConnexioBBDDSTMT::$instances[0]->closes === 1, 'renderer prepare failure cleanup');
    $error = $runRenderer([],11,true,true);
    $check($error?->getMessage() === 'SYNTHETIC_CONNECT_FAILURE'
        && ConnexioBBDDSTMT::$instances[0]->closes === 1, 'renderer connect failure survives cleanup failure');
    $first = new mysqli_stmt([$row]); $second = new mysqli_stmt([$edition]); $second->fetchThrows = true;
    $error = $runRenderer([$first,$second]);
    $check($error?->getMessage() === 'SYNTHETIC_READ_FAILURE' && $first->closes === 1 && $second->closes === 1
        && ConnexioBBDDSTMT::$instances[0]->closes === 1, 'renderer edition exception cleanup');
    $first = new mysqli_stmt([array_replace($row,[1=>null,2=>null,3=>null])]);
    $error = $runRenderer([$first]);
    $check($error === null && $first->closes === 1 && ConnexioBBDDSTMT::$instances[0]->closes === 1,
        'renderer missing edition closes first statement once');
    $error = $runRenderer([],0);
    $check($error?->getCode() === 409 && ConnexioBBDDSTMT::$instances === [], 'invalid authenticated ID opens no connection');
} finally { chdir($previousDirectory); }
echo 'UC087 completion reads: '.$checks." PASS; in-memory only, native execution deferred.\n";
