<?php

declare(strict_types=1);

/**
 * UC-020 deterministic property probes for the actual SIF bank balance guard.
 * No driver connection, bank, fiscal effect or additional source rule.
 */
require dirname(__DIR__) . '/src/Exception/SifException.php';
require dirname(__DIR__) . '/src/Service/RedsysCourseSifBalanceGuard.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysCourseSifBalanceGuard;

final class Uc020BalancePropertyStmt extends PDOStatement
{
    public function __construct(private array $step) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,int $cursorOffset = 0): mixed
    { return $this->step['row'] ?? false; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT,mixed ...$args): array|false
    { return $this->step['rows'] ?? []; }
}

final class Uc020BalancePropertyPdo extends PDO
{
    private int $i=0;
    public int $queries=0;
    public function __construct(private array $steps) {}
    public function inTransaction(): bool { return true; }
    public function prepare(string $query,array $options=[]): PDOStatement|false
    {
        if (!isset($this->steps[$this->i])) throw new LogicException('Unexpected extra SQL');
        $this->queries++;
        return new Uc020BalancePropertyStmt($this->steps[$this->i++]);
    }
}

function uc020Amount(int $cents): string
{
    return intdiv($cents,100).'.'.str_pad((string) ($cents % 100),2,'0',STR_PAD_LEFT);
}
function uc020Fixture(int $total,int $sifPaid,int $opening=0,bool $hasIntent=false): array
{
    $movements=[];
    $payments=[];
    if($sifPaid>0){
        $movements[]=['MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','IMPORT'=>uc020Amount($sifPaid),
            'UUID_PAYMENT'=>'confirmed-P1','TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','IDPAG'=>700];
        $payments[]=['UUID_PAYMENT'=>'confirmed-P1','DS_ORDER'=>'PAYORDER1',
            'IMPORT'=>uc020Amount($sifPaid),'TIPUS_MOVIMENT'=>'CHARGE','METODE'=>'REDSYS',
            'ESTAT'=>'CONFIRMED','SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'41','ALLOCATED'=>uc020Amount($sifPaid)];
    }
    $intents=$hasIntent?[['SNAPSHOT_JSON'=>json_encode(['payment'=>[
        'paid_before'=>uc020Amount($opening),
        'opening_legacy_paid'=>uc020Amount($opening)
    ]],JSON_THROW_ON_ERROR)]]:[];
    return [
        [],['row'=>['IDPAG'=>'700','CONTRACT_TOTAL'=>uc020Amount($total)]],
        ['rows'=>$intents],['rows'=>$movements],['rows'=>$payments]
    ];
}
function uc020Assert(bool $condition,string $name): void
{
    if(!$condition)throw new RuntimeException('UC-020 balance property: '.$name);
}
function uc020Conflicts(callable $run): bool
{
    try{$run();return false;}catch(SifException $e){return $e->getCode()===409;}
}

mt_srand(20261019);
$pass=0;
for($i=0;$i<800;$i++){
    $total=mt_rand(1,200000);
    $sifPaid=mt_rand(0,$total);
    $maxOpening=$total-$sifPaid;
    $opening=mt_rand(0,$maxOpening);
    $legacyPaid=$sifPaid+$opening;

    // Completely migrated or SIF-native receipts conserve their money.
    $db=new Uc020BalancePropertyPdo(uc020Fixture($total,$sifPaid));
    $first=(new RedsysCourseSifBalanceGuard())->reconcile($db,41,700,$sifPaid,$total);
    uc020Assert($first['paid_cents']===$sifPaid
        && $first['pending_cents']===$total-$sifPaid
        && $first['opening_legacy_paid']==='0.00'
        && $db->queries===5,'SIF-only conservation '.$i);
    $pass++;

    // Explicit opt-in for a historical opening remains an exact conservation
    // equation and may not silently ignore SIF-confirmed later receipts.
    $db=new Uc020BalancePropertyPdo(uc020Fixture($total,$sifPaid,$opening));
    $second=(new RedsysCourseSifBalanceGuard(true))->reconcile($db,41,700,$legacyPaid,$total);
    uc020Assert($second['paid_cents']===$legacyPaid
        && $second['pending_cents']===$total-$legacyPaid
        && $second['sif_confirmed_before']===uc020Amount($sifPaid)
        && $second['opening_legacy_paid']===uc020Amount($opening),
        'opening SIF+legacy conservation '.$i);
    $pass++;

    // A persisted opening must not be counted twice when replaying a saved
    // bank intent: it remains frozen while later SIF CHARGEs are added.
    $db=new Uc020BalancePropertyPdo(uc020Fixture($total,$sifPaid,$opening,true));
    $third=(new RedsysCourseSifBalanceGuard(true))->reconcile($db,41,700,$legacyPaid,$total);
    uc020Assert($third['paid_cents']===$legacyPaid
        && $third['pending_cents']===$total-$legacyPaid
        && $third['opening_legacy_paid']===uc020Amount($opening),
        'frozen historical first-intent conservation '.$i);
    $pass++;

    // Without an explicitly authorized historic opening, SIF must reject
    // the same old money instead of staging the next payment against it.
    if($opening>0){
        $db=new Uc020BalancePropertyPdo(uc020Fixture($total,$sifPaid,$opening,true));
        uc020Assert(uc020Conflicts(fn()=>(new RedsysCourseSifBalanceGuard())
            ->reconcile($db,41,700,$legacyPaid,$total)), 'unmigrated opening denied '.$i);
    }else{
        $db=new Uc020BalancePropertyPdo(uc020Fixture($total,$sifPaid,0,true));
        $none=(new RedsysCourseSifBalanceGuard())->reconcile($db,41,700,$sifPaid,$total);
        uc020Assert($none['paid_cents']===$sifPaid,'zero opening normal '.$i);
    }
    $pass++;

    // Any projection amount not attributable to the frozen opening or the
    // confirmed SIF ledger must be rejected for further reconciliation.
    if ($legacyPaid<$total){
        $db=new Uc020BalancePropertyPdo(uc020Fixture($total,$sifPaid,$opening,true));
        uc020Assert(uc020Conflicts(fn()=>(new RedsysCourseSifBalanceGuard(true))
            ->reconcile($db,41,700,$legacyPaid+1,$total)), 'unattributed cent denied '.$i);
        $pass++;
    }
}

echo "UC-020 SIF course balance conservation: {$pass} PASS / 0 FAIL (no DB)".PHP_EOL;
