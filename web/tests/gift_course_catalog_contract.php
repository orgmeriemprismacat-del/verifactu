<?php
declare(strict_types=1);

require_once __DIR__.'/../app/inc/GiftCourseCatalog.php';

// Query-contract regression test. Does not connect to MySQL or certify SQL execution.
final class CatalogFakeDb
{
    public array $queries = [];
    public array $bindings = [];
    public array $rows = [];
    public int $closed = 0;
    public function prepare(string $sql): CatalogFakeStmt
    {
        $this->queries[] = $sql;
        return new CatalogFakeStmt($this, array_shift($this->rows) ?? []);
    }
    public function closeStmt(): void { ++$this->closed; }
}
final class CatalogFakeStmt
{
    private array $refs = [];
    public function __construct(private CatalogFakeDb $db, private array $rows) {}
    public function bind_param(string $types, &...$args): void
    {
        $this->db->bindings[] = [$types, ...$args];
    }
    public function execute(): bool { return true; }
    public function bind_result(&...$args): void { $this->refs = &$args; }
    public function fetch(): bool
    {
        if (!$this->rows) { return false; }
        $row = array_shift($this->rows);
        foreach ($this->refs as $i => &$ref) { $ref = $row[$i]; }
        return true;
    }
}
function check(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}
$db = new CatalogFakeDb();
$db->rows = [
    [[30], [40]],
    [['AAAA'], ['BBBB']],
    [[40, 'Curs A', 7]],
    [[40, 'Curs A', 7]],
    [['2027-01-01', '2027-02-01', '2027', '01', '1']],
    [['2']],
    [],
    [[40, 'Curs antic']],
    [['0']],
    [[40, '2026/2027', 'GTAF', 7, 0]],
    [[40, '2025/2026', 'OLD', 6, 0]],
    [[1]],
    [],
];
check(GiftCourseCatalog::hours($db) === [30, 40], 'hours');
check(GiftCourseCatalog::courses($db, 40) === ['AAAA', 'BBBB'], 'courses');
check(GiftCourseCatalog::first($db, '40', true) === [40, 'Curs A', 7], 'first by hours');
check(GiftCourseCatalog::first($db, 'AAAA', false) === [40, 'Curs A', 7], 'first by code');
check(count(GiftCourseCatalog::editions($db, 'AAAA', 2)) === 1, 'editions');
check(GiftCourseCatalog::editionLimit($db) === 2, 'limit');
check(GiftCourseCatalog::first($db, 'ZZZZ', false) === null, 'no eligible edition');
check(GiftCourseCatalog::identity($db, 'ZZZZ') === [40, 'Curs antic'], 'historical identity');
try {
    GiftCourseCatalog::editionLimit($db);
    throw new LogicException('invalid limit accepted');
} catch (RuntimeException $e) {
    check($e->getCode() === 714, 'invalid limit error');
}
check(GiftCourseCatalog::presentation($db, 'AAAA') === [40, '2026/2027', 'GTAF', 7, 0], 'eligible card metadata');
check(GiftCourseCatalog::presentation($db, 'ZZZZ', true) === [40, '2025/2026', 'OLD', 6, 0], 'historical card metadata');
check(GiftCourseCatalog::hasEdition($db, 'AAAA', '2027', '01'), 'open edition');
check(!GiftCourseCatalog::hasEdition($db, 'AAAA', '2027', '02'), 'closed edition');
check($db->closed === count($db->queries), 'all statements closed');
foreach ([0, 1, 2, 3, 4, 6, 9, 11, 12] as $idx) {
    $query = $db->queries[$idx];
    foreach (['c.PUBLIC=1', "c.ESTAT NOT IN ('0','T')", 'CURRENT_TIMESTAMP',
              'SUBSTRING_INDEX(p.VALOR', 'COALESCE(', 'r.ACTIU=1',
              'deadline_rule REGEXP', 'DATE_ADD(DATAI'] as $fragment) {
        check(str_contains($query, $fragment), "common filter missing: ".$fragment);
    }
    check(!preg_match('/INTERVAL (8|15) DAY/', $query), 'hard-coded deadline');
    check(strpos($query, 'c.CURS ORDER BY') < strpos($query, 'CAST(c.HORES AS CHAR) ORDER BY'), 'specific rule first');
}
check($db->bindings === [['i',40], ['i',40], ['s','AAAA'], ['si','AAAA',2], ['s','ZZZZ'], ['s','ZZZZ'], ['s','AAAA'], ['s','ZZZZ'], ['sss','AAAA','2027','01'], ['sss','AAAA','2027','02']], 'bind contract');
echo "GiftCourseCatalog query contract OK\n";
