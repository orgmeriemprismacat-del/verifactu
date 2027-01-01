<?php

declare(strict_types=1);

/**
 * UC-020/UC-021 isolated composition of production payment mutex, payer
 * takeover/revocation and SIF ledger reconciliation. Real PHP source files,
 * synthetic PDO only: the documentary and F1 guards / bank service are NOT
 * exercised. This is not an end-to-end checkout or database concurrency test.
 */
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Service\PaymentLinkSourceBlockGuard;
use Prisma\Sif\Service\RedsysCourseSifBalanceGuard;

final class Uc020PreflightStmt extends PDOStatement
{
    public array $bindings = [];

    public function __construct(private array $data) {}

    public function execute(?array $params = null): bool
    {
        $this->bindings = $params ?? [];
        if (($this->data['execute_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_EXECUTE_DETAILS');
        }
        return ($this->data['execute_false'] ?? false) !== true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (($this->data['fetch_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_FETCH_DETAILS');
        }
        return $this->data['row'] ?? false;
    }

    #[\ReturnTypeWillChange]
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array|false
    {
        if (($this->data['fetch_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_FETCH_DETAILS');
        }
        return $this->data['rows'] ?? [];
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if (($this->data['fetch_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_FETCH_DETAILS');
        }
        return $this->data['scalar'] ?? false;
    }

    public function errorCode(): ?string
    {
        return array_key_exists('state', $this->data) ? $this->data['state'] : '00000';
    }
}

final class Uc020PreflightDb extends PDO
{
    private int $index = 0;
    public array $queries = [];
    public array $statements = [];

    public function __construct(private array $steps, private bool $tx = true) {}
    public function inTransaction(): bool { return $this->tx; }

    private function next(string $sql, bool $viaQuery): PDOStatement|false
    {
        if (!array_key_exists($this->index, $this->steps)) {
            throw new LogicException('Unexpected additional preflight SQL query');
        }
        $step = $this->steps[$this->index++];
        if (($step['viaQuery'] ?? false) !== $viaQuery) {
            throw new LogicException('Wrong SQL method during payment preflight');
        }
        if (!str_contains($sql, (string) $step['sqlContains'])) {
            throw new LogicException('SQL call order changed: ' . $step['sqlContains']);
        }
        $this->queries[] = $sql;
        if (($step['prepare_throw'] ?? false) === true || ($step['query_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_PREPARE_DETAILS');
        }
        if (($step['prepare_false'] ?? false) === true || ($step['query_false'] ?? false) === true) {
            return false;
        }
        $stmt = new Uc020PreflightStmt($step);
        $this->statements[] = $stmt;
        return $stmt;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return $this->next($query, false);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        return $this->next($query, true);
    }
}

/** @return array<int,array<string,mixed>> */
function uc020Sequence(bool $sourceFlag = true): array
{
    $steps = [
        ['sqlContains'=>'INSERT IGNORE INTO enrollment_payment_flow_lock'],
        ['sqlContains'=>'FROM enrollment_payment_flow_lock', 'scalar'=>41],
        ['sqlContains'=>'SELECT DATABASE()', 'viaQuery'=>true, 'scalar'=>'sif_dev'],
        ['sqlContains'=>'information_schema.TABLES','scalar'=>'1'],
        ['sqlContains'=>'FROM group_school_payer_assumption','row'=>false],
    ];
    if (in_array(getenv('SIF_ENV'),['test','dev','development'],true)) {
        $steps[]=['sqlContains'=>'FROM usoc_lifecycle_execution','scalar'=>false];
        $sourceFlag=true;
    }
    if ($sourceFlag) {
        $steps[] = ['sqlContains'=>'FROM payment_link_source_block', 'scalar'=>false];
    }
    return array_merge($steps, [
        ['sqlContains'=>'INSERT IGNORE INTO redsys_course_balance_lock'],
        ['sqlContains'=>'FROM redsys_course_balance_lock','row'=>['IDPAG'=>'700','CONTRACT_TOTAL'=>'90.00']],
        ['sqlContains'=>'FROM redsys_payment_intent','rows'=>[]],
        ['sqlContains'=>'FROM enrollment_fund_movement','rows'=>[]],
        ['sqlContains'=>'FROM payment_transaction','rows'=>[]],
    ]);
}

function uc020Preflight(Uc020PreflightDb $db, int $legacyPaid = 0): array
{
    (new EnrollmentPaymentFlowLockRepository())->lockInscription($db,41);
    // The real checkout runs UC116 evidence before the next guard and invoice
    // coverage before the ledger. This test intentionally excludes both
    // independently-owned consumers; it validates only this subgraph.
    (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($db,41,700);
    return (new RedsysCourseSifBalanceGuard())->reconcile($db,41,700,$legacyPaid,9000);
}

function uc020Flags(bool $sourceFlag): void
{
    putenv('SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED=0');
    putenv('SIF_PAYMENT_LINK_REVOCATION_ENABLED=' . ($sourceFlag ? '1' : '0'));
}

function uc020Error(callable $run, int $status): bool
{
    try { $run(); return false; }
    catch (Throwable $e) {
        return $e instanceof SifException && $e->getCode() === $status
            && !str_contains($e->getMessage(), 'PRIVATE_');
    }
}

$pass=0; $fail=0;
function uc020Check(string $title,bool $ok): void
{
    global $pass,$fail;
    echo ($ok?'PASS ':'FAIL ') . $title . PHP_EOL;
    $ok?++$pass:++$fail;
}

putenv('SIF_ENV=test');
uc020Flags(true);
$steps=uc020Sequence();
$db=new Uc020PreflightDb($steps);
$result=uc020Preflight($db);
uc020Check('full-subgraph-healthy', $result['paid_cents']===0 && $result['pending_cents']===9000
    && count($db->queries)===count($steps) && count($db->queries)===12
    && $db->statements[1]->bindings===['INSCRIPCIO',41]
    && $db->statements[4]->bindings===[700]
    && $db->statements[5]->bindings===[41,700]
    && $db->statements[6]->bindings===['41',700]
    && $db->statements[8]->bindings===[41]
);

uc020Flags(false);
$steps=uc020Sequence(false);
$db=new Uc020PreflightDb($steps);
$result=uc020Preflight($db);
uc020Check('dev-test-flag-off-still-checks-school-source-and-ledger',
    $result['pending_cents']===9000 && count($db->queries)===12
    && array_any($db->queries,static fn($q)=>str_contains($q,'payment_link_source_block')));
putenv('SIF_ENV=test');
uc020Flags(true);

$modifiers=[
    [4,['row'=>['STATUS'=>'COMMITTED','PARTICIPANTS_JSON'=>'[{"id_insc":41}]']],409,'assumed-school'],
    [5,['scalar'=>'1'],409,'usoc-cancellation'],
    [6,['scalar'=>'1'],409,'source-revoked'],
    [6,['scalar'=>false,'state'=>null],503,'revocation-state-unknown'],
    [8,['row'=>['IDPAG'=>'701','CONTRACT_TOTAL'=>'90.00']],409,'balance-owner-changed'],
    [8,['row'=>['IDPAG'=>'700','CONTRACT_TOTAL'=>'100.00']],409,'balance-contract-changed'],
    [8,['row'=>false],503,'balance-lock-not-read'],
];
foreach ($modifiers as [$at,$change,$code,$name]) {
    $steps=uc020Sequence(); $steps[$at]=array_replace($steps[$at],$change);
    $db=new Uc020PreflightDb($steps);
    uc020Check($name.'-halts-before-next-sql',uc020Error(fn()=>uc020Preflight($db),$code)
        && count($db->queries)===$at+1);
}

$stages=[0,1,2,3,4,5,6,7,8,9,10,11];
foreach($stages as $at) {
    $faults=$at===2?['query_false','query_throw','fetch_throw']
        : ['prepare_false','prepare_throw','execute_false','execute_throw'];
    // For the rows where reads exist, a failed fetch is also a technical
    // failure rather than a usable absent debt or empty confirmed ledger.
    if(in_array($at,[1,3,4,5,6,8,9,10,11],true)) $faults[]='fetch_throw';
    if(in_array($at,[9,10,11],true)) $faults[]='fetch_false';
    foreach($faults as $fault) {
        $steps=uc020Sequence();
        if ($fault==='fetch_false') $steps[$at]['rows']=false;
        else $steps[$at][$fault]=true;
        $db=new Uc020PreflightDb($steps);
        uc020Check('stage-'.$at.'-'.$fault.'-503-no-further-sql',uc020Error(fn()=>uc020Preflight($db),503)
            && count($db->queries)===$at+1);
    }
}

// Missing school migration is a documented DEV/TEST-only OFF-state:
// it may pass, but must not weaken the source-block and SIF ledger gates.
$steps=uc020Sequence();
$steps[3]['scalar']='0';
// Omit school-assumption SELECT, but retain source revocation and balance.
array_splice($steps,4,1);
$db=new Uc020PreflightDb($steps);
$result=uc020Preflight($db);
uc020Check('missing-optional-school-table-does-not-skip-source-or-balance',
    $result['pending_cents']===9000 && count($db->queries)===11
    && count(array_filter($db->queries,static fn($q)=>str_contains($q,'payment_link_source_block')))===1);

// Business scenario: after a 30 EUR confirmed payment, only 60 EUR remains.
$steps=uc020Sequence();
$steps[10]['rows']=[['MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','IMPORT'=>'30.00',
    'UUID_PAYMENT'=>'P-1','TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','IDPAG'=>700]];
$steps[11]['rows']=[['UUID_PAYMENT'=>'P-1','DS_ORDER'=>'TEST1','IMPORT'=>'30.00',
    'TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'REDSYS','ESTAT'=>'CONFIRMED',
    'SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'41','ALLOCATED'=>'30.00']];
$db=new Uc020PreflightDb($steps);
$result=uc020Preflight($db,3000);
uc020Check('confirmed-30-eur-sif-amount-leaves-60-eur', $result['paid_cents']===3000
    && $result['pending_cents']===6000 && count($db->queries)===12);

uc020Flags(false);
echo "UC-020 composed payment preflight: $pass PASS / $fail FAIL" . PHP_EOL;
exit($fail===0?0:1);
