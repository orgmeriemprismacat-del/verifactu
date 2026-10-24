<?php

declare(strict_types=1);

// Real UC-016/020 school payer guard with synthetic PDO only. Feature remains OFF.
require __DIR__ . '/../src/Exception/SifException.php';
require __DIR__ . '/../src/Service/GroupSchoolPayerTakeoverGuard.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupSchoolPayerTakeoverGuard;

final class Uc020SchoolStmt extends PDOStatement
{
    public array $parameters = [];
    public function __construct(private array $spec)
    {
    }
    public function execute(?array $params = null): bool
    {
        $this->parameters = $params ?? [];
        if (($this->spec['execute_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_SCHOOL_EXECUTE');
        }
        return ($this->spec['execute_false'] ?? false) !== true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $orientation = PDO::FETCH_ORI_NEXT,
        int $offset = 0): mixed
    {
        if (($this->spec['fetch_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_SCHOOL_FETCH');
        }
        return $this->spec['row'] ?? false;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        if (($this->spec['fetch_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_SCHOOL_FETCH_COLUMN');
        }
        return $this->spec['column'] ?? false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array|false
    {
        if (($this->spec['fetch_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_SCHOOL_FETCH_ALL');
        }
        return $this->spec['rows'] ?? [];
    }
    public function errorCode(): ?string
    {
        return array_key_exists('sqlstate', $this->spec) ? $this->spec['sqlstate'] : '00000';
    }
}

final class Uc020SchoolDb extends PDO
{
    private int $at = 0;
    public array $queries = [];
    public array $statements = [];
    public function __construct(private array $specs, private bool $transaction = true)
    {
    }
    public function inTransaction(): bool
    {
        return $this->transaction;
    }
    private function step(string $sql, string $method): PDOStatement|false
    {
        $this->queries[] = ['sql' => $sql, 'method' => $method];
        if (!array_key_exists($this->at, $this->specs)) {
            throw new LogicException('Unexpected extra school takeover lookup');
        }
        $spec = $this->specs[$this->at++];
        if (($spec[$method . '_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_SCHOOL_' . strtoupper($method));
        }
        if (($spec[$method . '_false'] ?? false) === true) {
            return false;
        }
        return $this->statements[] = new Uc020SchoolStmt($spec);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        return $this->step($query, 'query');
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return $this->step($query, 'prepare');
    }
}

function schoolDb(array $changes = [], bool $transaction = true): Uc020SchoolDb
{
    $steps = [
        ['column' => 'sif_dev'],
        ['column' => '1'],
        ['column' => false, 'row' => false],
        ['rows' => ['payment-uuid']],
    ];
    foreach ($changes as $index => $fields) {
        $steps[$index] = array_replace($steps[$index], $fields);
    }
    return new Uc020SchoolDb($steps, $transaction);
}
function groupApply(Uc020SchoolDb $db): void
{
    (new GroupSchoolPayerTakeoverGuard())->assertOriginalGroupCheckoutAllowed($db, 700);
}
function individualApply(Uc020SchoolDb $db): void
{
    (new GroupSchoolPayerTakeoverGuard())->assertOriginalIndividualCheckoutAllowed($db, 41, 700);
}
function receiptApply(Uc020SchoolDb $db): void
{
    (new GroupSchoolPayerTakeoverGuard())->assertOriginalGroupReceiptReplayOnly($db, 700, 'ORDER-1');
}
function isError(callable $fn, string $class, int $status): bool
{
    try {
        $fn();
        return false;
    } catch (Throwable $e) {
        return $e instanceof $class && $e->getCode() === $status
            && !str_contains($e->getMessage(), 'PRIVATE_SCHOOL');
    }
}
$pass=0; $fail=0;
function assertCase(string $name, bool $ok): void
{
    global $pass, $fail;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $ok ? ++$pass : ++$fail;
}
function assertCompletes(callable $run): bool
{
    try {$run(); return true;} catch (Throwable $e) {return false;}
}

putenv('SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED=0');
foreach ([
    ['badgroup', fn($g,$db) => $g->assertOriginalGroupCheckoutAllowed($db, 0)],
    ['badindividual', fn($g,$db) => $g->assertOriginalIndividualCheckoutAllowed($db, 0, 700)],
    ['badreceipt', fn($g,$db) => $g->assertOriginalGroupReceiptReplayOnly($db, 700, '')],
] as [$name,$fn]) {
    $db=schoolDb();
    assertCase($name.'-422', isError(fn()=>$fn(new GroupSchoolPayerTakeoverGuard(),$db), SifException::class, 422)
        && count($db->queries) === 0);
}
$db=schoolDb([0=>['column'=>'factures']]);
assertCase('production-without-flag-safely-no-takeover',assertCompletes(fn()=>individualApply($db))
    && count($db->queries)===1);
putenv('SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED=1');
$db=schoolDb([0=>['column'=>'factures']]);
assertCase('production-with-enabled-takeover-denied',isError(fn()=>individualApply($db),SifException::class,409));
putenv('SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED=0');
$db=schoolDb([1=>['column'=>'0']]);
assertCase('dev-no-table-flag-off', assertCompletes(fn()=>individualApply($db)) && count($db->queries)===2);
putenv('SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED=1');
$db=schoolDb([1=>['column'=>'0']]);
assertCase('dev-no-table-flag-on-denied', isError(fn()=>individualApply($db),SifException::class,409));
putenv('SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED=0');
$db=schoolDb();
assertCase('group-with-no-assumption', assertCompletes(fn()=>groupApply($db)) && count($db->queries)===3);
$db=schoolDb([2=>['column'=>'COMMITTED']]);
assertCase('group-committed-blocked',isError(fn()=>groupApply($db),SifException::class,409));
$db=schoolDb([2=>['column'=>'PENDING']]);
assertCase('group-unrecognised-state-blocked',isError(fn()=>groupApply($db),SifException::class,409));
$db=schoolDb();
assertCase('individual-with-no-assumption', assertCompletes(fn()=>individualApply($db)) && count($db->queries)===3);
$valid=['STATUS'=>'COMMITTED','PARTICIPANTS_JSON'=>'[{"id_insc":41}]'];
$db=schoolDb([2=>['row'=>$valid]]);
assertCase('individual-committed-revocation',isError(fn()=>individualApply($db),SifException::class,409));
$db=schoolDb([2=>['row'=>array_replace($valid,['PARTICIPANTS_JSON'=>'[{"id_insc":42}]'])]]);
assertCase('individual-different-student-blocked',isError(fn()=>individualApply($db),SifException::class,409));
$db=schoolDb([2=>['row'=>array_replace($valid,['PARTICIPANTS_JSON'=>'invalid JSON'])]]);
assertCase('individual-invalid-scope-blocked',isError(fn()=>individualApply($db),SifException::class,409));
$db=schoolDb([2=>['row'=>array_replace($valid,['STATUS'=>'PENDING'])]]);
assertCase('individual-unexpected-state-blocked',isError(fn()=>individualApply($db),SifException::class,409));
$db=schoolDb([2=>['column'=>'COMMITTED'],3=>['rows'=>['confirmed-payment']]]);
assertCase('late-confirmed-replay-allowed', assertCompletes(fn()=>receiptApply($db)) && count($db->queries)===4);
foreach ([[],['a','b']] as $payments) {
    $db=schoolDb([2=>['column'=>'COMMITTED'],3=>['rows'=>$payments]]);
    assertCase('late-ambiguous-replay-blocked',isError(fn()=>receiptApply($db),SifException::class,409));
}
foreach ([['query_false'=>true],['query_throw'=>true],['fetch_throw'=>true],['column'=>false]] as $fault) {
    $db=schoolDb([0=>$fault]);
    assertCase('database-name-failure-503-'.implode(',',array_keys($fault)),
        isError(fn()=>individualApply($db),SifException::class,503) && count($db->queries)===1);
}
foreach (['prepare_false','prepare_throw','execute_false','execute_throw','fetch_throw'] as $fault) {
    $db=schoolDb([1=>[$fault=>true]]);
    assertCase('table-discovery-'.$fault.'-503',isError(fn()=>individualApply($db),SifException::class,503)
        && count($db->queries)===2);
}
$db=schoolDb([1=>['column'=>false]]);
assertCase('ambiguous-table-count-no-silent-bypass', isError(fn()=>individualApply($db),SifException::class,503));
foreach (['prepare_false','prepare_throw','execute_false','execute_throw','fetch_throw'] as $fault) {
    $db=schoolDb([2=>[$fault=>true]]);
    assertCase('group-status-'.$fault.'-503',isError(fn()=>groupApply($db),SifException::class,503)
        && count($db->queries)===3);
}
$db=schoolDb([2=>['column'=>false,'sqlstate'=>'HY000']]);
assertCase('group-status-fetch-error-not-empty',isError(fn()=>groupApply($db),SifException::class,503));
foreach (['prepare_false','prepare_throw','execute_false','execute_throw','fetch_throw'] as $fault) {
    $db=schoolDb([2=>[$fault=>true]]);
    assertCase('individual-status-'.$fault.'-503',isError(fn()=>individualApply($db),SifException::class,503)
        && count($db->queries)===3);
}
$db=schoolDb([2=>['row'=>false,'sqlstate'=>'HY000']]);
assertCase('individual-status-fetch-error-not-empty',isError(fn()=>individualApply($db),SifException::class,503));
foreach (['prepare_false','prepare_throw','execute_false','execute_throw','fetch_throw'] as $fault) {
    $db=schoolDb([2=>['column'=>'COMMITTED'],3=>[$fault=>true]]);
    assertCase('late-payment-'.$fault.'-503',isError(fn()=>receiptApply($db),SifException::class,503)
        && count($db->queries)===4);
}
$db=schoolDb([2=>['column'=>'COMMITTED'],3=>['rows'=>false]]);
assertCase('late-payment-false-not-a-legitimate-missing-charge',isError(fn()=>receiptApply($db),SifException::class,503));
putenv('SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED=0');
echo "UC-020 school takeover PDO: {$pass} PASS / {$fail} FAIL" . PHP_EOL;
exit($fail===0 ? 0 : 1);
