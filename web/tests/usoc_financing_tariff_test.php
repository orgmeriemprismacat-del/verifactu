<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/inc/UsocFinancingTariff.php';
$passed = 0;
function check(bool $condition, string $name): void {
    global $passed;
    if (!$condition) throw new RuntimeException($name);
    ++$passed;
}
function rejects(callable $fn, string $expected): void {
    try { $fn(); } catch (RuntimeException $e) {
        check($e->getMessage() === $expected, $expected);
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $expected);
}
final class TariffFakeDb {
    public array $queries = [];
    public array $bound = [];
    public array $row = ['100', '80.00', 123, 'CONV-TEST', 'APP-TEST', 'secretaria-test', 1704067200, null];
    public int $count = 1;
    public bool $writeFails = false;
    public array $engines = [['inscripcions', 'InnoDB'], ['usoc_enrollment_contract_quote', 'InnoDB']];
    public function prepare(string $sql): TariffFakeStmt {
        $this->queries[] = $sql;
        return new TariffFakeStmt($this, $sql);
    }
}
final class TariffFakeStmt {
    private array $refs = [];
    private int $cursor = 0;
    public int $num_rows;
    public int $affected_rows = 1;
    public function __construct(private TariffFakeDb $db, private string $sql) { $this->num_rows = $db->count; }
    public function bind_param(string $types, mixed &...$params): bool {
        check(strlen($types) === count($params), 'binding arity');
        $this->db->bound[] = $params;
        return true;
    }
    public function execute(): bool { return !($this->db->writeFails && str_contains($this->sql, 'INSERT')); }
    public function store_result(): void {}
    public function bind_result(mixed &...$refs): void { $this->refs = &$refs; }
    public function fetch(): ?bool {
        $rows = str_contains($this->sql, 'information_schema') ? $this->db->engines : [$this->db->row];
        if (!isset($rows[$this->cursor])) return null;
        foreach ($rows[$this->cursor++] as $i => $v) $this->refs[$i] = $v;
        return true;
    }
    public function close(): void {}
}
$split = UsocFinancingTariff::split('100', '80.00', '10.00');
check($split === ['base_amount'=>'100.00', 'discount_amount'=>'20.00', 'contract_amount'=>'80.00', 'student_amount'=>'10.00', 'entity_amount'=>'70.00'], '100 - 20 = 10 + 70');
check(UsocFinancingTariff::split('12345678.91','12345555.46','10')['discount_amount'] === '123.45', 'large exact cents');
foreach (['1e2', '80.001', '-1', 80.0, null] as $bad) rejects(fn()=>UsocFinancingTariff::split('100',$bad,'10'), 'USOC_TARIFF_INVALID_MONEY');
foreach ([['100','100','10'], ['100','10','10'], ['100','80','11']] as $args) rejects(fn()=>UsocFinancingTariff::split(...$args), 'USOC_TARIFF_INVALID_SPLIT');
$db = new TariffFakeDb();
$q = UsocFinancingTariff::load($db, 20, 2026, '10', 'TEST', '10');
check($q['entity_amount'] === '70.00', 'entity obligation');
check($q['approval_ref'] === 'descomptes:123|APP-TEST', 'tariff lineage');
check($q['approved_at'] === '2024-01-01 00:00:00' && $q['valid_until'] === null, 'UTC epoch conversion');
check($db->bound[0] === [20,2026,'10','TEST'], 'exact scope');
check(str_contains($db->queries[0], "d.TIPUS = 0") && str_contains($db->queries[0], "'ENTITY_FINANCING'"), 'distinct private financing tariff');
foreach ([0,2] as $n) { $db->count=$n; rejects(fn()=>UsocFinancingTariff::load($db,20,2026,'10','TEST','10'), 'USOC_TARIFF_MISSING_OR_AMBIGUOUS'); }
$db->count=1; $db->row[4]='';
rejects(fn()=>UsocFinancingTariff::load($db,20,2026,'10','TEST','10'), 'USOC_TARIFF_APPROVAL_MISSING');
$db=new TariffFakeDb();
UsocFinancingTariff::assertTransactional($db);
$db->engines[0][1]='MyISAM';
rejects(fn()=>UsocFinancingTariff::assertTransactional($db), 'USOC_QUOTE_REQUIRES_INNODB');
$db->engines=[];
rejects(fn()=>UsocFinancingTariff::assertTransactional($db), 'USOC_QUOTE_REQUIRES_INNODB');
UsocFinancingTariff::freeze($db, 101, 201, $q);
$values = end($db->bound);
check(array_slice($values,0,6) === [101,201,20,2026,'10','TEST'], 'quote identity');
check(array_slice($values,-5) === ['100.00','20.00','80.00','10.00','70.00'], 'frozen amounts');
check(!str_contains(end($db->queries),'UPDATE'), 'append only quote');
$db->writeFails=true;
rejects(fn()=>UsocFinancingTariff::freeze($db,101,201,$q), 'USOC_QUOTE_WRITE_FAILED');
rejects(fn()=>UsocFinancingTariff::freeze($db,0,201,$q), 'USOC_QUOTE_INVALID_IDENTITY');
echo "PASS {$passed} tariff checks (fake DB, no MySQL)\n";
