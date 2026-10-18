<?php

declare(strict_types=1);

// Offline PDO doubles. No MySQL, HTTP, payment, invoice or fund writer.
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc023GenericInstallmentReplayGate;

final class Uc023ReplayStatement extends PDOStatement
{
    public function __construct(private array $rows, private Uc023ReplayPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool {
        $key = $params[0] ?? null;
        if (str_contains($this->sql, 'FROM payment_transaction') && $key !== $this->db->paymentKey) {
            $this->rows = [];
        }
        if ((str_contains($this->sql, 'FROM payment_allocation')
            || str_contains($this->sql, 'FROM enrollment_fund_movement'))
            && $key !== UC023_PAYMENT) {
            $this->rows = [];
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array {
        return $this->rows;
    }
}

final class Uc023ReplayPdo extends PDO
{
    public bool $active = true;
    public int $queries = 0;
    public string $paymentKey = 'INTRANET|PAGAMENT|COMMAND:33333333-3333-4333-8333-333333333333';
    public array $payments = [], $allocations = [], $funds = [];
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        ++$this->queries;
        if (str_contains($query, 'FROM payment_transaction')) return new Uc023ReplayStatement($this->payments, $this, $query);
        if (str_contains($query, 'FROM payment_allocation')) return new Uc023ReplayStatement($this->allocations, $this, $query);
        if (str_contains($query, 'FROM enrollment_fund_movement')) return new Uc023ReplayStatement($this->funds, $this, $query);
        throw new RuntimeException('Unexpected query in the UC023 replay-only test');
    }
}

const UC023_PAYMENT = '11111111-1111-4111-8111-111111111111';
const UC023_INVOICE = '22222222-2222-4222-8222-222222222222';
function uc023ReplayFixture(): array {
    $db = new Uc023ReplayPdo();
    $db->payments = [['UUID_PAYMENT'=>UC023_PAYMENT,'ESTAT'=>'CONFIRMED','TIPUS_MOVIMENT'=>'CHARGE']];
    $db->allocations = [['UUID_FACTURA'=>UC023_INVOICE,'IMPORT_ASSIGNAT'=>'40.00',
        'TIPUS_ASSIGNACIO'=>'INSTALLMENT_PAYMENT']];
    $db->funds = [['UUID_FACTURA'=>UC023_INVOICE,'ID_INSC_DESTI'=>'10','IMPORT'=>'40.00',
        'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION','CURRENCY'=>'EUR']];
    $payload = [
        'idempotency_key'=>'INTRANET|PAGAMENT|COMMAND:33333333-3333-4333-8333-333333333333',
        'movement_type'=>'CHARGE','method'=>'TRANSFERENCIA','source_channel'=>'INTRANET',
        'inscription_id'=>10,'amount'=>'40.00',
        'allocations'=>[['uuid_factura'=>UC023_INVOICE,'amount'=>'40.00',
            'allocation_type'=>'INSTALLMENT_PAYMENT']],
    ];
    return [$db,$payload];
}
$passed = 0; $failed = 0;
function uc023ReplayCheck(string $label, callable $test): void {
    global $passed,$failed;
    try {$test(); ++$passed; echo "PASS $label\n";}
    catch(Throwable $error) {++$failed; fwrite(STDERR,"FAIL $label: {$error->getMessage()}\n");}
}
function uc023ExpectReject(callable $mutate, int $status = 409): void {
    [$db,$payload] = uc023ReplayFixture();
    $mutate($db,$payload);
    try {(new Uc023GenericInstallmentReplayGate())->assertReplayOnly($db,$payload);}
    catch (SifException $e) {
        if ($e->getCode() !== $status) throw $e;
        return;
    }
    throw new RuntimeException('Unverified or new generic UC023 receipt was accepted');
}
uc023ReplayCheck('ordinary UC002 payment is unchanged and zero queries', static function (): void {
    [$db,$payload]=uc023ReplayFixture();
    $payload['allocations'][0]['allocation_type']='INVOICE_PAYMENT';
    (new Uc023GenericInstallmentReplayGate())->assertReplayOnly($db,$payload);
    if($db->queries!==0)throw new RuntimeException('Ordinary money was queried');
});
uc023ReplayCheck('confirmed historic installment with exact lot replays only', static function (): void {
    [$db,$payload]=uc023ReplayFixture();
    (new Uc023GenericInstallmentReplayGate())->assertReplayOnly($db,$payload);
    if($db->queries!==3)throw new RuntimeException('Expected locked receipt/allocations/lot');
});
$bad = [
    'new generic installment with no existing payment'=>static function(&$d,&$p){$d->payments=[];},
    'two duplicate confirmed payment keys'=>static function(&$d,&$p){$d->payments[]=$d->payments[0];},
    'unconfirmed existing payment'=>static function(&$d,&$p){$d->payments[0]['ESTAT']='PENDING';},
    'historic refund is not a CHARGE'=>static function(&$d,&$p){$d->payments[0]['TIPUS_MOVIMENT']='REFUND';},
    'missing saved invoice allocation'=>static function(&$d,&$p){$d->allocations=[];},
    'missing historical fund lot'=>static function(&$d,&$p){$d->funds=[];},
    'duplicate fund rows'=>static function(&$d,&$p){$d->funds[]=$d->funds[0];},
    'wrong enrollment fund owner'=>static function(&$d,&$p){$d->funds[0]['ID_INSC_DESTI']='11';},
    'wrong fund invoice'=>static function(&$d,&$p){$d->funds[0]['UUID_FACTURA']='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';},
    'wrong fund amount'=>static function(&$d,&$p){$d->funds[0]['IMPORT']='39.99';},
    'fund compensation not external money'=>static function(&$d,&$p){$d->funds[0]['MOVEMENT_TYPE']='COMPENSATION_ALLOCATION';},
    'foreign currency fund'=>static function(&$d,&$p){$d->funds[0]['CURRENCY']='USD';},
    'wrong allocation fiscal type'=>static function(&$d,&$p){$d->allocations[0]['TIPUS_ASSIGNACIO']='INVOICE_PAYMENT';},
    'wrong allocation invoice'=>static function(&$d,&$p){$d->allocations[0]['UUID_FACTURA']='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';},
    'wrong allocation amount'=>static function(&$d,&$p){$d->allocations[0]['IMPORT_ASSIGNAT']='41.00';},
    'input amount differs from immutable payment'=>static function(&$d,&$p){$p['amount']='40.01';},
    'two new generic invoice targets'=>static function(&$d,&$p){$p['allocations'][]=$p['allocations'][0];},
    'generic refund pretending to be installment'=>static function(&$d,&$p){$p['movement_type']='REFUND';},
    'foreign payment method'=>static function(&$d,&$p){$p['method']='REDSYS';},
    'empty original idempotency key'=>static function(&$d,&$p){$p['idempotency_key']='';},
    'unrelated confirmed receipt with another idempotency key'=>static function(&$d,&$p){$p['idempotency_key']='OTHER|EVENT:456';},
    'orphaned foreign payment UUID does not authorize existing funds'=>static function(&$d,&$p){$d->payments[0]['UUID_PAYMENT']='44444444-4444-4444-8444-444444444444';},
];
foreach ($bad as $label=>$mutator) {
    uc023ReplayCheck('reject '.$label,static fn()=>uc023ExpectReject($mutator, $label==='empty original idempotency key'?422:409));
}
uc023ReplayCheck('requires an existing SIF transaction', static function():void{
    [$db,$p]=uc023ReplayFixture();$db->active=false;
    try{(new Uc023GenericInstallmentReplayGate())->assertReplayOnly($db,$p);}
    catch(LogicException){if($db->queries===0)return;throw new RuntimeException('Wrong query count');}
    throw new RuntimeException('Expected fail closed');
});
printf("UC023 generic replay-only PDO doubles: %d PASS / %d FAIL\n",$passed,$failed);
exit($failed===0 && $passed===25?0:1);
