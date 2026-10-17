<?php
declare(strict_types=1);

// mysqli is intentionally disabled by the UC020d pure runner (php -n).
// Exercise the actual preflight method without opening a database.
if (class_exists('mysqli', false)) {
    fwrite(STDERR, "NO EXECUTAT: run with php -n and mysqli disabled.\n");
    exit(2);
}
final class Uc020dSnapshotStatement
{
    public int $closeCount = 0;
    public function __construct(
        private readonly bool $executeOk,
        private readonly bool $throwExecute
    ) {}
    public function execute(): bool
    {
        if ($this->throwExecute) throw new RuntimeException('DB_UNAVAILABLE');
        return $this->executeOk;
    }
    public function close(): bool
    {
        ++$this->closeCount;
        return true;
    }
}
final class Uc020dSnapshotMysqli
{
    public ?string $preparedSql = null;
    public ?Uc020dSnapshotStatement $statement = null;
    public function __construct(
        private readonly bool $prepareOk,
        private readonly bool $executeOk = true,
        private readonly bool $throwExecute = false
    ) {}
    public function prepare(string $sql): Uc020dSnapshotStatement|false
    {
        $this->preparedSql = $sql;
        if (!$this->prepareOk) return false;
        return $this->statement = new Uc020dSnapshotStatement(
            $this->executeOk, $this->throwExecute
        );
    }
}
if (!class_alias(Uc020dSnapshotMysqli::class, 'mysqli')) {
    throw new RuntimeException('UC020D_SNAPSHOT_MOCK_ALIAS_FAILED');
}
require dirname(__DIR__) . '/inc/CourseRegistrationPromotionGuard.php';

$checks = 0;
$assert = static function (bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$checks;
};

$ok = new mysqli(true);
CourseRegistrationPromotionGuard::assertSnapshotInsertReadiness($ok);
$assert(true, 'read-only schema proof succeeds');
$sql = (string) $ok->preparedSql;
$assert(preg_match('/^SELECT\s/i', $sql) === 1, 'read-only SELECT');
$assert(str_contains($sql, 'FROM course_enrollment_pricing_snapshot'), 'exact WEB snapshot');
$assert(str_contains($sql, 'LIMIT 0'), 'reads no rows');
$assert(preg_match('/\b(?:INSERT|UPDATE|DELETE|ALTER|CREATE|DROP|REPLACE|TRUNCATE)\s/i', $sql) !== 1, 'no write command');
foreach ([
    'ID_INSC', 'IDPAG', 'BASE_AMOUNT', 'DISCOUNT_AMOUNT', 'NET_AMOUNT',
    'DISCOUNT_KIND', 'DISCOUNT_CODE', 'DISCOUNT_MODE', 'DISCOUNT_PCT',
    'PROMOTION_REF_ID',
] as $column) {
    $assert(str_contains($sql, $column), 'column ' . $column);
}
$assert($ok->statement?->closeCount === 1, 'close successful statement');

$noPrepare = new mysqli(false);
try {
    CourseRegistrationPromotionGuard::assertSnapshotInsertReadiness($noPrepare);
    throw new LogicException('Missing snapshot table/column accepted');
} catch (RuntimeException $error) {
    if ($error instanceof LogicException) throw $error;
    $assert($error->getMessage() === 'COURSE_PROMOTION_SNAPSHOT_SCHEMA_UNREADY', 'prepare fails closed');
}
$assert($noPrepare->statement === null, 'no opened statement on prepare failure');

$noExecute = new mysqli(true, false);
try {
    CourseRegistrationPromotionGuard::assertSnapshotInsertReadiness($noExecute);
    throw new LogicException('Failed SELECT accepted');
} catch (RuntimeException $error) {
    if ($error instanceof LogicException) throw $error;
    $assert($error->getMessage() === 'COURSE_PROMOTION_SNAPSHOT_SCHEMA_UNREADY', 'execute fails closed');
}
$assert($noExecute->statement?->closeCount === 1, 'close failed-execute statement');

$throws = new mysqli(true, true, true);
try {
    CourseRegistrationPromotionGuard::assertSnapshotInsertReadiness($throws);
    throw new LogicException('SQL exception swallowed');
} catch (RuntimeException $error) {
    if ($error instanceof LogicException) throw $error;
    $assert($error->getMessage() === 'DB_UNAVAILABLE', 'driver exception preserved');
}
$assert($throws->statement?->closeCount === 1, 'close after SQL exception');

echo "UC020dSnapshotReadiness: {$checks} PASS\n";
