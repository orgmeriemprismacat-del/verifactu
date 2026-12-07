<?php

declare(strict_types=1);

require_once __DIR__.'/../../src/Domain/CreditCompensationReceiptIdentity.php';
require_once __DIR__.'/../../src/Service/LateDiscountCompensationCreditResolver.php';

use Prisma\Sif\Domain\CreditCompensationReceiptIdentity as Receipt;
use Prisma\Sif\Service\LateDiscountCompensationCreditResolver as Resolver;

final class Uc090CompensationDb extends PDO
{
    public bool $active = true;
    public bool $failPrepare = false;
    public bool $failExecute = false;
    public array $payment = [];
    public array $credits = [];
    public array $funds = [];
    public array $applications = [];
    public array $calls = [];
    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $sql, array $options = []): PDOStatement|false
    {
        if (!str_contains($sql, 'FOR UPDATE')) throw new LogicException('Missing lock');
        if (!str_starts_with($sql, 'SELECT ')) throw new LogicException('Read-only resolver wrote data');
        if ($this->failPrepare) return false;
        return new Uc090CompensationStmt($this, $sql);
    }
}
final class Uc090CompensationStmt extends PDOStatement
{
    public function __construct(private Uc090CompensationDb $db, private string $sql) {}
    public function execute(?array $args = null): bool
    {
        $this->db->calls[] = [$this->sql, $args];
        return !$this->db->failExecute;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (str_contains($this->sql, 'FROM payment_transaction p ')) return $this->db->applications;
        if (str_contains($this->sql, 'FROM payment_transaction ')) return $this->db->payment;
        if (str_contains($this->sql, 'FROM credit_balance ')) return $this->db->credits;
        if (str_contains($this->sql, 'FROM enrollment_fund_movement ')) return $this->db->funds;
        throw new LogicException('Unexpected SQL');
    }
}
$n = 0;
$ok = static function (bool $v, string $label) use (&$n): void {
    if (!$v) throw new RuntimeException('UC090 compensation graph FAIL: '.$label);
    ++$n;
};
$deny = static function (Closure $job, string $label) use ($ok): void {
    try { $job(); } catch (DomainException|RuntimeException|LogicException $e) { $ok(true, $label); return; }
    throw new RuntimeException('UC090 expected denial: '.$label);
};
$uuid = static fn(int $n): string => sprintf('%08d-1111-4111-8111-111111111111', $n);
$p = $uuid(1); $c = $uuid(2); $other = $uuid(3); $key = 'APPLY-CREDIT-1';
$db = new Uc090CompensationDb(); $resolver = new Resolver();
$payment = ['UUID_PAYMENT'=>$p,'TIPUS_MOVIMENT'=>'COMPENSATION',
    'PROVIDER_REF'=>Receipt::reference($c,$key),'IDEMPOTENCY_KEY'=>$key];
$fund = ['UUID_PAYMENT'=>$p,'UUID_CREDIT'=>$c,'MOVEMENT_TYPE'=>'COMPENSATION_ALLOCATION'];
$db->payment = [$payment]; $db->credits = [['UUID_CREDIT'=>$c]]; $db->funds = [$fund];
$ok($resolver->creditForPayment($db,$p)===$c, 'modern receipt resolves canonical credit');
$ok(count($db->calls)===3, 'all three sources locked');
$ok($db->calls[1][1]===[$key,$payment['PROVIDER_REF']], 'hash lookup exact parameters');
$db->funds=[];
$ok($resolver->creditForPayment($db,$p)===$c, 'no fund row does not hide canonical application');
$db->payment[0]['PROVIDER_REF']=$c;
$ok($resolver->creditForPayment($db,$p)===$c, 'legacy UUID receipt retained');
$db->payment=[$payment];$db->funds=[$fund];
$db->payment[0]['IDEMPOTENCY_KEY']='CHANGED';
$deny(fn()=>$resolver->creditForPayment($db,$p),'changed canonical key');
$db->payment=[$payment];$db->credits=[['UUID_CREDIT'=>$other]];
$deny(fn()=>$resolver->creditForPayment($db,$p),'wrong funding credit');
$db->credits=[['UUID_CREDIT'=>$c]];$db->funds[0]['UUID_CREDIT']=$other;
$deny(fn()=>$resolver->creditForPayment($db,$p),'fund disagrees with receipt');
$db->funds=[$fund];$db->payment[0]['TIPUS_MOVIMENT']='CHARGE';
$deny(fn()=>$resolver->creditForPayment($db,$p),'wrong payment type');
$db->payment=[$payment];$db->payment[0]['PROVIDER_REF']='COMP|bad';
$deny(fn()=>$resolver->creditForPayment($db,$p),'malformed canonical receipt');
$db->payment=[$payment];$db->payment[0]['IDEMPOTENCY_KEY']='';
$deny(fn()=>$resolver->creditForPayment($db,$p),'missing application key');
$db->payment=[$payment];$db->credits=[];
$deny(fn()=>$resolver->creditForPayment($db,$p),'absent credit');
$db->credits=[['UUID_CREDIT'=>$c],['UUID_CREDIT'=>$other]];
$deny(fn()=>$resolver->creditForPayment($db,$p),'ambiguous funding credit');
$db->credits=[['UUID_CREDIT'=>$c]];$db->active=false;
$deny(fn()=>$resolver->creditForPayment($db,$p),'requires caller transaction');
$deny(fn()=>$resolver->paymentsForCredit($db,$c),'reverse traversal requires transaction');
$db->active=true;$db->failPrepare=true;
$deny(fn()=>$resolver->creditForPayment($db,$p),'prepare failure not empty evidence');
$db->failPrepare=false;$db->failExecute=true;
$deny(fn()=>$resolver->creditForPayment($db,$p),'execute failure not empty evidence');
$db->failExecute=false;
$old=$payment;$old['UUID_PAYMENT']=$other;$old['PROVIDER_REF']=$c;
$db->applications=[$old,$payment];
$ok($resolver->paymentsForCredit($db,$c)===[$p,$other], 'reverse traversal covers old and modern applications');
$db->applications=[];
$ok($resolver->paymentsForCredit($db,$c)===[], 'unused credit has no invented application');
$db->applications=[$payment,$payment];
$deny(fn()=>$resolver->paymentsForCredit($db,$c),'duplicate application rejected');
$bad=$payment;$bad['PROVIDER_REF']=Receipt::reference($other,$key);$db->applications=[$bad];
$deny(fn()=>$resolver->paymentsForCredit($db,$c),'linked fund cannot override wrong canonical identity');
$db->applications=array_fill(0,301,$payment);
$deny(fn()=>$resolver->paymentsForCredit($db,$c),'bounded graph');
$deny(fn()=>$resolver->creditForPayment($db,'not-uuid'),'invalid payment identifier');
$deny(fn()=>$resolver->paymentsForCredit($db,'not-uuid'),'invalid credit identifier');
$ok($db->active,'never commits caller transaction');
echo "$n PASS / 0 FAIL\n";
