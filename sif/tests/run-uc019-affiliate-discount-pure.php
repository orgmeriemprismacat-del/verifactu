<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocAffiliateDiscountSnapshotReader;
use Prisma\Sif\Service\UsocCheckoutModelPolicy;

final class Uc019AffiliatePdo extends PDO
{
    public array $sql = [];
    public function __construct(public array $rows, public bool $missingTable = false) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with($query, 'SELECT ')) {
            throw new RuntimeException('Affiliate discount reader performed a write');
        }
        $this->sql[] = $query;
        if ($this->missingTable) {
            throw new PDOException('Missing legacy WEB discount table');
        }
        return new Uc019AffiliateStmt($this->rows);
    }
}
final class Uc019AffiliateStmt extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function execute(?array $params = null): bool
    {
        if ($params !== [42, 'CURS-ALFA', '20', '10']) {
            throw new RuntimeException('Unexpected affiliate price identifier');
        }
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}

$insc = [
    'ID' => 101, 'CURS' => 'CURS-ALFA', 'MES' => '10', 'TIPUS_DESC' => 4, 'VALID_DESC' => 1,
    'USOC_PAYMENT_MODEL' => 'AFFILIATE_DISCOUNT',
    'A_PAGAR' => '80.00',
];
$course = ['ID_PREU' => 42, 'HORES' => 20];
$rows = [['BASE_AMOUNT' => '100.00', 'AFFILIATE_AMOUNT' => '80.00']];
$pass = 0;
$eq = static function (mixed $expected, mixed $actual, string $name) use (&$pass): void {
    if ($expected !== $actual) {
        throw new RuntimeException($name . ': unexpected ' . var_export($actual, true));
    }
    ++$pass;
};
$reject = static function (callable $run) use (&$pass): void {
    try {
        $run();
    } catch (SifException $exception) {
        if ($exception->getCode() !== 409) {
            throw new RuntimeException('Expected 409, got ' . $exception->getCode());
        }
        ++$pass;
        return;
    }
    throw new RuntimeException('Invalid affiliate price accepted');
};
$reader = new UsocAffiliateDiscountSnapshotReader();
$db = new Uc019AffiliatePdo($rows);
$values = $reader->load($db, $insc, $course);
$eq('100.00', $values['base_amount'], 'base');
$eq('20.00', $values['discount_amount'], 'discount');
$eq('80.00', $values['net_amount'], 'affiliate net');
$eq('AFILIACIO_USOC', $values['origin'], 'origin');
$eq(1, count($db->sql), 'one read-only query');
$eq(true, str_contains($db->sql[0], 'd.CURS') && str_contains($db->sql[0], 'd.MES'), 'course-edition scope matches WEB');

$context = [
    'inscription' => $insc + ['IMPORT_BASE' => $values['base_amount'],
        'DESC_IMPORT' => $values['discount_amount']],
    'course' => $course,
];
$policy = new UsocCheckoutModelPolicy();
$eq('AFFILIATE_DISCOUNT', $policy->resolve($context), 'affiliate only');
$eq('20.00', $policy->affiliateDiscount($context)['amount'], 'commercial discount');
foreach ([[], [$rows[0], $rows[0]], [
    ['BASE_AMOUNT' => '100.00', 'AFFILIATE_AMOUNT' => '80.001'],
], [
    ['BASE_AMOUNT' => '100.00', 'AFFILIATE_AMOUNT' => '100.00'],
]] as $bad) {
    $reject(static fn () => $reader->load(new Uc019AffiliatePdo($bad), $insc, $course));
}
$wrong = $insc;
$wrong['A_PAGAR'] = '70.00';
$reject(static fn () => $reader->load(new Uc019AffiliatePdo($rows), $wrong, $course));
$wrong = $insc;
$wrong['USOC_PAYMENT_MODEL'] = 'ENTITY_FINANCING';
$reject(static fn () => $reader->load(new Uc019AffiliatePdo($rows), $wrong, $course));
$reject(static fn () => $reader->load(new Uc019AffiliatePdo([], true), $insc, $course));
echo "UC019 affiliate discount: {$pass} PASS / 0 FAIL\n";
