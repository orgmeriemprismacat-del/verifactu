<?php

declare(strict_types=1);

// UC-020: exercise the actual Redsys course ledger guard without MySQL.
// Technical SQL errors must never be mistaken for an empty payment ledger.
require __DIR__ . '/../src/Exception/SifException.php';
require __DIR__ . '/../src/Service/RedsysCourseSifBalanceGuard.php';
require __DIR__ . '/../src/Service/TransitionalCourseChangeCollectionEvidence.php';
require __DIR__ . '/../src/Service/Uc130CourseReceiptScope.php';
require __DIR__ . '/../src/Service/Uc130CourseCheckoutContext.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysCourseSifBalanceGuard;

final class Uc020BalanceStmt extends PDOStatement
{
    public array $params = [];
    public function __construct(private array $step)
    {
    }
    public function execute(?array $params = null): bool
    {
        $this->params = $params ?? [];
        if (($this->step['execute_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_SQL_EXECUTE_ERROR');
        }
        return ($this->step['execute_false'] ?? false) !== true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0): mixed
    {
        if (($this->step['fetch_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_SQL_FETCH_ERROR');
        }
        return $this->step['row'] ?? false;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array|false
    {
        if (($this->step['fetch_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_SQL_FETCH_ERROR');
        }
        return $this->step['rows'] ?? [];
    }
}

final class Uc020BalanceDb extends PDO
{
    public array $queries = [];
    public array $statements = [];
    private int $at = 0;
    public function __construct(private array $steps, private bool $transaction = true)
    {
    }
    public function inTransaction(): bool
    {
        return $this->transaction;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        if (!array_key_exists($this->at, $this->steps)) {
            throw new LogicException('Unexpected extra course balance query');
        }
        $step = $this->steps[$this->at++];
        if (($step['prepare_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_SQL_PREPARE_ERROR');
        }
        if (($step['prepare_false'] ?? false) === true) {
            return false;
        }
        return $this->statements[] = new Uc020BalanceStmt($step);
    }
}

function steps(array $changes = []): array
{
    $all = [
        [],
        ['row' => ['IDPAG' => '700', 'CONTRACT_TOTAL' => '90.00']],
        ['rows' => []],
        ['rows' => []],
        ['rows' => []],
    ];
    foreach ($changes as $index => $step) {
        $all[$index] = array_replace($all[$index], $step);
    }
    return $all;
}
function checkThrows(callable $action, string $class, int $code): bool
{
    try {
        $action();
        return false;
    } catch (Throwable $e) {
        return $e instanceof $class && $e->getCode() === $code
            && !str_contains($e->getMessage(), 'PRIVATE_SQL_');
    }
}
$passed = 0;
$failed = 0;
function checkCase(string $name, bool $condition): void
{
    global $passed, $failed;
    echo ($condition ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $condition ? ++$passed : ++$failed;
}
function reconcile(Uc020BalanceDb $db, int $paid = 0, bool $legacyOpeningAllowed = false): array
{
    return (new RedsysCourseSifBalanceGuard($legacyOpeningAllowed))
        ->reconcile($db, 41, 700, $paid, 9000);
}

$db = new Uc020BalanceDb(steps());
$empty = reconcile($db);
checkCase('first-checkout-zero-ledger', $empty['paid_cents'] === 0
    && $empty['pending_cents'] === 9000
    && $empty['sif_confirmed_before'] === '0.00'
    && $empty['historical_opening_unmigrated'] === false);
checkCase('first-checkout-exact-queries', count($db->queries) === 5
    && str_contains($db->queries[0], 'INSERT IGNORE INTO redsys_course_balance_lock')
    && str_contains($db->queries[1], 'FOR UPDATE')
    && $db->statements[0]->params === [41, 700, '90.00']
    && $db->statements[1]->params === [41]
    && $db->statements[2]->params === ['41', 700]
    && $db->statements[3]->params === [41, 41]
    && $db->statements[4]->params === [41, 700]);

// For each query, silence/exception mode must stop before the next SQL.
foreach (range(0, 4) as $index) {
    foreach (['prepare_false', 'execute_false', 'prepare_throw', 'execute_throw'] as $failure) {
        $db = new Uc020BalanceDb(steps([$index => [$failure => true]]));
        checkCase('sql-' . $index . '-' . $failure . '-503',
            checkThrows(fn() => reconcile($db), SifException::class, 503)
            && count($db->queries) === $index + 1);
    }
}
foreach ([2, 3, 4] as $index) {
    foreach ([['rows' => false], ['fetch_throw' => true]] as $failure) {
        $db = new Uc020BalanceDb(steps([$index => $failure]));
        checkCase('fetch-all-' . $index . '-' . implode(',', array_keys($failure)) . '-503',
            checkThrows(fn() => reconcile($db), SifException::class, 503)
            && count($db->queries) === $index + 1);
    }
}
foreach ([['row' => false], ['fetch_throw' => true]] as $failure) {
    $db = new Uc020BalanceDb(steps([1 => $failure]));
    checkCase('frozen-row-missing-or-failed-503',
        checkThrows(fn() => reconcile($db), SifException::class, 503)
        && count($db->queries) === 2);
}
$db = new Uc020BalanceDb(steps([1 => ['row' => ['IDPAG' => 800, 'CONTRACT_TOTAL' => '90.00']]]));
checkCase('different-frozen-idpag-409', checkThrows(fn() => reconcile($db), SifException::class, 409));
$db = new Uc020BalanceDb(steps([1 => ['row' => ['IDPAG' => 700, 'CONTRACT_TOTAL' => '80.00']]]));
checkCase('different-frozen-contract-409', checkThrows(fn() => reconcile($db), SifException::class, 409));
$db = new Uc020BalanceDb(steps([1 => ['row' => ['IDPAG' => '700', 'CONTRACT_TOTAL' => '90.00']]]));
checkCase('frozen-idpag-normal-string', reconcile($db)['pending_cents'] === 9000);

$movement = [
    'MOVEMENT_TYPE' => 'EXTERNAL_ALLOCATION', 'IMPORT' => '30.00',
    'UUID_PAYMENT' => 'payment-1', 'TIPUS_MOVIMENT' => 'CHARGE',
    'ESTAT' => 'CONFIRMED', 'IDPAG' => '700',
];
$receipt = [
    'UUID_PAYMENT' => 'payment-1', 'DS_ORDER' => 'ORDER-1',
    'IMPORT' => '30.00', 'TIPUS_MOVIMENT' => 'CHARGE',
    'METODE' => 'REDSYS', 'ESTAT' => 'CONFIRMED',
    'SOURCE_TYPE' => 'CURS', 'SOURCE_ID' => '41',
    'ALLOCATED' => '30.00',
];
$db = new Uc020BalanceDb(steps([3 => ['rows' => [$movement]], 4 => ['rows' => [$receipt]]]));
$paid = reconcile($db, 3000);
checkCase('reconciled-real-sif-payment', $paid['paid_cents'] === 3000
    && $paid['pending_cents'] === 6000 && $paid['sif_confirmed_before'] === '30.00');
$db = new Uc020BalanceDb(steps([3 => ['rows' => [$movement]], 4 => ['rows' => [$receipt]],
    2 => ['rows' => [['SNAPSHOT_JSON' => '{"payment":{"paid_before":"0.00","opening_legacy_paid":"0.00"}}', 'DS_ORDER'=>'ORDER-1']]]
]));
checkCase('first-intent-frozen-zero-opening', reconcile($db, 3000)['pending_cents'] === 6000);
$db = new Uc020BalanceDb(steps([3 => ['rows' => [$movement]], 4 => ['rows' => [$receipt]]]));
checkCase('projection-lags-confirmed-payment-409', checkThrows(fn() => reconcile($db, 0), SifException::class, 409));
$db = new Uc020BalanceDb(steps());
checkCase('unmigrated-opening-default-denied', checkThrows(fn() => reconcile($db, 1000), SifException::class, 409));
$db = new Uc020BalanceDb(steps());
$opening = reconcile($db, 1000, true);
checkCase('explicit-unmigrated-opening-contract', $opening['paid_cents'] === 1000
    && $opening['opening_legacy_paid'] === '10.00'
    && $opening['historical_opening_unmigrated'] === true);
$db = new Uc020BalanceDb(steps([3 => ['rows' => [array_replace($movement, ['MOVEMENT_TYPE' => 'REFUND'])]]]));
checkCase('refund-movement-blocked', checkThrows(fn() => reconcile($db), SifException::class, 409));
$db = new Uc020BalanceDb(steps([4 => ['rows' => [array_replace($receipt, ['ALLOCATED' => '0.00'])]]]));
checkCase('unallocated-bank-charge-blocked', checkThrows(fn() => reconcile($db), SifException::class, 409));
$db = new Uc020BalanceDb(steps([4 => ['rows' => [array_replace($receipt, ['SOURCE_ID' => '42'])]]]));
checkCase('wrong-enrollment-bank-charge-blocked', checkThrows(fn() => reconcile($db), SifException::class, 409));
$db = new Uc020BalanceDb([], false);
checkCase('requires-transaction', checkThrows(fn() => reconcile($db), LogicException::class, 0)
    && count($db->queries) === 0);
foreach ([[-1, 700, 0, 9000], [41, 0, 0, 9000], [41, 700, -1, 9000],
    [41, 700, 9001, 9000], [41, 700, 0, 0]] as $bad) {
    $db = new Uc020BalanceDb([]);
    checkCase('bad-scope-422-' . json_encode($bad),
        checkThrows(fn() => (new RedsysCourseSifBalanceGuard())->reconcile($db, ...$bad), SifException::class, 422)
        && count($db->queries) === 0);
}

// Compose main's UC130 existing-lock and sibling-receipt behavior with the
// checked PDO boundary. No queries may be silently bypassed on an SQL error.
$withoutInsert=array_slice(steps(),1);
$db=new Uc020BalanceDb($withoutInsert);
$r=(new RedsysCourseSifBalanceGuard())->reconcile($db,41,700,0,9000,null,false);
checkCase('uc130-existing-lock-no-insert',count($db->queries)===4&&!array_filter($db->queries,fn($q)=>str_contains($q,'INSERT'))&&$r['pending_cents']===9000);
foreach(range(0,3) as $i){foreach(['prepare_false','execute_false','prepare_throw','execute_throw'] as $fault){
    $input=$withoutInsert;$input[$i][$fault]=true;$db=new Uc020BalanceDb($input);
    checkCase('uc130-existing-lock-pdo-'.$i.'-'.$fault,checkThrows(fn()=>(new RedsysCourseSifBalanceGuard())->reconcile($db,41,700,0,9000,null,false),SifException::class,503));
}}
$context=['uc130_handoff'=>['handoff_id'=>'11111111-1111-4111-8111-111111111111','payload_hash'=>str_repeat('a',64),'enrollment_ids'=>[41,42]],
 'uc130_commercial_snapshot'=>['group_id'=>12,'commercial_version'=>2,'company_reference'=>'EXAMPLE','recipient'=>['name'=>'Synthetic']],
 'confirmed_billing'=>['name'=>'Synthetic']];
$frozen=['inscription'=>['ID'=>42,'IDPAG'=>700,'A_PAGAR'=>'90.00'],
 'uc130_handoff'=>['handoff_id'=>'22222222-2222-4222-8222-222222222222','payload_hash'=>str_repeat('b',64),'enrollment_ids'=>[42]],
 'uc130_commercial_snapshot'=>$context['uc130_commercial_snapshot']+['enrollment_ids'=>[42],'total_cents'=>9000,
 'lines'=>[['id_insc'=>42,'origin_idpag_reference'=>'700','commercial_cents'=>9000]]],
 'confirmed_billing'=>$context['confirmed_billing'],'payment'=>['amount'=>'30.00','contract_total'=>'90.00']];
$owner=['IDPAG'=>700,'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'42','CURRENCY'=>'EUR','EXPECTED_AMOUNT'=>'30.00','SNAPSHOT_JSON'=>json_encode($frozen)];
$sibling=array_replace($receipt,['IDPAG'=>700,'SOURCE_ID'=>'42','ALLOCATED'=>'0.00']);
$allocation=['ID_INSC_ORIGEN'=>null,'ID_INSC_DESTI'=>42,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','IMPORT'=>'30.00'];
$input=steps([4=>['rows'=>[$sibling]]]);$input[]=['rows'=>[$owner]];$input[]=['rows'=>[$allocation]];
$db=new Uc020BalanceDb($input);$r=(new RedsysCourseSifBalanceGuard())->reconcile($db,41,700,0,9000,$context);
checkCase('uc130-verified-sibling-excluded',$r['paid_cents']===0&&$r['pending_cents']===9000&&count($db->queries)===7);
$bad=$input;$bad[6]['rows'][0]['IMPORT']='29.00';$db=new Uc020BalanceDb($bad);
checkCase('uc130-incomplete-sibling-blocked',checkThrows(fn()=>(new RedsysCourseSifBalanceGuard())->reconcile($db,41,700,0,9000,$context),SifException::class,409));
$db=new Uc020BalanceDb(steps([4=>['rows'=>[array_replace($receipt,['IDPAG'=>700,'ALLOCATED'=>'0.00'])]]]));
checkCase('uc130-current-unallocated-not-excluded',checkThrows(fn()=>(new RedsysCourseSifBalanceGuard())->reconcile($db,41,700,0,9000,$context),SifException::class,409));

echo "UC-020 SIF payment balance PDO: {$passed} PASS / {$failed} FAIL" . PHP_EOL;
exit($failed === 0 ? 0 : 1);
