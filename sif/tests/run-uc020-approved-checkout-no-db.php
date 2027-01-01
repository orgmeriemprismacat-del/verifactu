<?php
declare(strict_types=1);

require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Domain\PrismaStudentDiscountPolicy;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\LegacyPrismaStudentPriceSnapshotResolver;
use Prisma\Sif\Service\UsocPrismaStudentCheckoutStatePolicy;

final class ApprovedPriceFixtureStatement extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function execute(?array $params = null): bool { return true; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function errorCode(): ?string { return '00000'; }
}
final class ApprovedPriceFixtureDb extends PDO
{
    public function __construct(private array $base, private array $discount) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'FROM preu')) return new ApprovedPriceFixtureStatement($this->base);
        if (str_contains($query, 'FROM descomptes')) return new ApprovedPriceFixtureStatement($this->discount);
        throw new LogicException('Unexpected fixture query: ' . $query);
    }
}
$count = 0;
function check(bool $value): void {
    global $count;
    if (!$value) throw new RuntimeException('Assertion failed: ' . ($count + 1));
    ++$count;
}
function rejects(callable $fn): void {
    try { $fn(); } catch (SifException $e) { check(true); return; }
    check(false);
}
$enrollment = ['ID'=>125549,'IDPAG'=>184712,'TIPUS_DESC'=>1,'VALID_DESC'=>1,
    'DATA_INSC'=>'2026-03-01 10:00:00','CURS'=>'MICRO','MES'=>'05','A_PAGAR'=>'60.00'];
$context = ['inscription'=>$enrollment,'course'=>['ID_PREU'=>5,'HORES'=>30,'NOM_CURS'=>'Course']];
$policy = new PrismaStudentDiscountPolicy();
check($policy->evaluate([])['eligible'] === false);
$decision = $policy->approvedCheckout($enrollment);
check($decision['eligible'] === true && $decision['reason'] === 'PERSISTED_WEB_APPROVAL');
check($decision['evidence']['source_id'] === 125549 && $decision['evidence']['idpag'] === 184712);
foreach ([['VALID_DESC'=>0],['VALID_DESC'=>2],['TIPUS_DESC'=>4],['TIPUS_DESC'=>5],['IDPAG'=>0]] as $bad) {
    rejects(fn() => $policy->approvedCheckout(array_replace($enrollment,$bad)));
}
$prices = new LegacyPrismaStudentPriceSnapshotResolver();
$base = [['IMPORT'=>'80.00']];
foreach ([[['PREU'=>'60.00']], [['PREU'=>'70.00']], [], [['PREU'=>'60.00'],['PREU'=>'70.00']]] as $rows) {
    $price = $prices->resolve(new ApprovedPriceFixtureDb($base,$rows),$context,true);
    check($price['gross_amount']==='80.00' && $price['discount_amount']==='20.00' && $price['net_amount']==='60.00');
    check($price['price_rule_version'] === ($rows === [['PREU'=>'60.00']] ? 'LEGACY_AP_TARIFF_AT_ENROLLMENT_V1' : 'LEGACY_AP_APPROVED_NET_V1'));
    check(UsocPrismaStudentCheckoutStatePolicy::resolve($enrollment,$price['price_rule_version']) === UsocPrismaStudentCheckoutStatePolicy::ORDINARY);
}
rejects(fn() => $prices->resolve(new ApprovedPriceFixtureDb($base,[]),$context));
rejects(fn() => $prices->resolve(new ApprovedPriceFixtureDb($base,[['PREU'=>'70.00']]),$context));
rejects(fn() => $prices->resolve(new ApprovedPriceFixtureDb([],[]),$context,true));
rejects(fn() => $prices->resolve(new ApprovedPriceFixtureDb([['IMPORT'=>'60.00']],[]),$context,true));
rejects(fn() => $prices->resolve(new ApprovedPriceFixtureDb($base,[]),array_replace($context,['discount'=>['origin'=>'PROMO']]),true));
rejects(fn() => $prices->resolve(new ApprovedPriceFixtureDb($base,[]),array_replace($context,['inscription'=>array_replace($enrollment,['VALID_DESC'=>0])]),true));
$checkout = file_get_contents(__DIR__ . '/../src/Service/PrismaStudentCourseCheckoutService.php');
$producer = file_get_contents(__DIR__ . '/../src/Service/RedsysCoursePaymentIntentService.php');
check(str_contains($producer,'$this->prismaStudentPrices->resolve($legacyDb, $context, true)'));
check(str_contains($checkout,'$decision = $this->policy->approvedCheckout($enrollment);'));
check(str_contains($checkout,'$this->policy->approvedCheckout($fresh);'));
check(strpos($checkout,'$this->policy->approvedCheckout($fresh);') < strpos($checkout,'RedsysLocalCheckoutRetry::scope'));
check(str_contains($checkout,'$legacyValidation = $this->discounts->findByIdempotencyKey'));
check(str_contains($checkout,'$this->intents->assertRetiredEnrollmentOrdersStillUnpaid'));
check(str_contains($checkout,'RedsysCourseSifBalanceGuard'));
echo "PASS $count approved checkout checks\n";
