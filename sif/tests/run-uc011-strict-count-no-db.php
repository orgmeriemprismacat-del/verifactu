<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\HistoricalInvoiceStrictCount as Count;

if (PHP_SAPI !== 'cli') exit(2);

final class UC011FakeCountPDOStatement extends PDOStatement
{
    public array $seenParameters = [];

    public function __construct(private mixed $value, private bool $executeOk = true) {}

    public function execute(?array $params = null): bool
    {
        $this->seenParameters = $params ?? [];
        return $this->executeOk;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        return $this->value;
    }
}

$passed = 0;
$failed = 0;
$check = static function (string $label, callable $fn) use (&$passed, &$failed): void {
    try {$fn(); $passed++; echo "PASS {$label}\n";}
    catch (Throwable $e) {$failed++; echo "FAIL {$label}: {$e->getMessage()}\n";}
};
$eq = static function (mixed $a, mixed $b): void {
    if ($a !== $b) throw new RuntimeException('WRONG_COUNT');
};
$deny = static function (mixed $value): void {
    try {Count::fromValue($value);}
    catch (RuntimeException $e) {
        if ($e->getMessage() === 'UC011_SQL_COUNT_UNAVAILABLE') return;
        throw $e;
    }
    throw new RuntimeException('INVALID_COUNT_ACCEPTED');
};

$check('mysql-string-zero-accepted', static fn () => $eq(Count::fromValue('0'), 0));
$check('pdo-integer-zero-accepted', static fn () => $eq(Count::fromValue(0), 0));
$check('positive-count-string-accepted', static fn () => $eq(Count::fromValue('12056'), 12056));
$check('leading-zero-decimal-count-exact', static fn () => $eq(Count::fromValue('00099'), 99));
$check('php-int-max-exact', static fn () => $eq(Count::fromValue((string)PHP_INT_MAX), PHP_INT_MAX));
$check('false-fetch-column-rejected', static fn () => $deny(false));
$check('null-fetch-column-rejected', static fn () => $deny(null));
$check('true-fetch-column-rejected', static fn () => $deny(true));
$check('negative-int-rejected', static fn () => $deny(-1));
$check('negative-string-rejected', static fn () => $deny('-1'));
$check('fractional-string-rejected', static fn () => $deny('0.00'));
$check('non-numeric-string-rejected', static fn () => $deny('no rows'));
$check('spaces-and-exponent-rejected', static function() use($deny):void {
    $deny(' 0 '); $deny('1e2');
});
$check('overflow-rejected', static fn () => $deny((string)PHP_INT_MAX.'0'));
$check('floating-point-rejected', static fn () => $deny(0.0));
$check('zero-count-query-from-fake-pdo', static function() use($eq):void {
    $stmt=new UC011FakeCountPDOStatement('0');
    $eq(Count::query($stmt,['uuid-1']),0);
    $eq($stmt->seenParameters,['uuid-1']);
});
$check('positive-count-query-from-fake-pdo', static function() use($eq):void {
    $eq(Count::query(new UC011FakeCountPDOStatement('2'),[17]),2);
});
$check('execute-false-is-never-zero', static function() use($eq):void {
    try {Count::query(new UC011FakeCountPDOStatement('0',false),[17]);}
    catch(RuntimeException $e){$eq($e->getMessage(),'UC011_SQL_COUNT_UNAVAILABLE');return;}
    throw new RuntimeException('FAILED_QUERY_ACCEPTED');
});
$check('fetch-false-is-never-zero', static function() use($eq):void {
    try {Count::query(new UC011FakeCountPDOStatement(false,true),[17]);}
    catch(RuntimeException $e){$eq($e->getMessage(),'UC011_SQL_COUNT_UNAVAILABLE');return;}
    throw new RuntimeException('FAILED_FETCH_ACCEPTED');
});
$check('missing-statement-never-zero', static function() use($eq):void {
    try {Count::query(false,[17]);}
    catch(RuntimeException $e){$eq($e->getMessage(),'UC011_SQL_COUNT_UNAVAILABLE');return;}
    throw new RuntimeException('MISSING_QUERY_ACCEPTED');
});
$check('array-value-never-zero', static fn () => $deny([]));

echo json_encode(['suite'=>'UC011_STRICT_SQL_COUNT','passed'=>$passed,'failed'=>$failed,
    'mysql8'=>'NOT_EXECUTED','fixture'=>'PDOStatement subclass, no DB'],JSON_THROW_ON_ERROR),"\n";
exit($passed===21 && $failed===0 ? 0 : 1);
