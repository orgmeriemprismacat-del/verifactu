<?php
declare(strict_types=1);
// No database/network. Use the actual UC118 handoff, UC091 reader/policy and
// cents checks with a SELECT-only fixture of the read-session contract.
final class WebReadOnlySession {
    public array $queries = [];
    public function prepare(string $sql): GroupFixtureStatement {
        if (!str_starts_with(trim($sql), 'SELECT') || str_contains($sql, 'FOR SHARE')) {
            throw new RuntimeException('Unexpected non-read-only quote query');
        }
        $this->queries[] = $sql;
        if (str_contains($sql, 'DATE_FORMAT')) return new GroupFixtureStatement([['2026-12-30 11:00:00']]);
        if (str_contains($sql, 'INNER JOIN preu')) return new GroupFixtureStatement([[1, 30, '70.00', '2026-01-01', null]]);
        if (str_contains($sql, 'FROM descomptes_grup')) return new GroupFixtureStatement([[1,'TOTS','TOTS',3,4,'57.00','2026-01-01',null]]);
        throw new RuntimeException('Unexpected fixture query');
    }
}
final class GroupFixtureStatement {
    public int $errno = 0;
    private array $bound = [];
    private int $index = 0;
    public function __construct(private array $rows) {}
    public function bind_param(string $types, mixed &...$vars): bool { return true; }
    public function execute(): bool { return true; }
    public function bind_result(mixed &...$vars): bool {
        foreach ($vars as $i => &$v) $this->bound[$i] =& $v;
        return true;
    }
    public function fetch(): ?bool {
        if (!isset($this->rows[$this->index])) return null;
        $row = $this->rows[$this->index++];
        foreach ($this->bound as $i => &$v) $v = $row[$i];
        return true;
    }
    public function close(): bool { return true; }
}
require_once __DIR__ . '/../app/inc/Uc118Uc091GroupHandoff.php';
function checkGroup(bool $ok, string $msg): void { if (!$ok) throw new RuntimeException($msg); }
$ctx = ['request_key'=>str_repeat('a',32), 'commercial_sha256'=>str_repeat('b',64),
    'course'=>'ACO','year'=>2027,'month'=>'01','price_id'=>1,'member_count'=>3,
    'unit_base'=>'70.00','unit_group'=>'57.00'];
$reader = new WebReadOnlySession();
$quote = Uc118Uc091GroupHandoff::readCurrentQuote($reader, $ctx);
checkGroup($quote['group_total'] === '171.00', 'Wrong tariff total');
checkGroup($quote['group_quoted_snapshot_sha256'] === $ctx['commercial_sha256'], 'Commercial digest not retained');
checkGroup(count($reader->queries) === 3, 'Unexpected number of reads');
$ctx['unit_group'] = '56.00';
try {
    Uc118Uc091GroupHandoff::readCurrentQuote(new WebReadOnlySession(), $ctx);
    throw new LogicException('Mismatch wrongly accepted');
} catch (DomainException $e) {
    checkGroup($e->getMessage() === 'UC118_UC091_COMMERCIAL_MISMATCH', 'Wrong mismatch code');
}
$param = (new ReflectionMethod(Uc118Uc091GroupHandoff::class, 'stageBeforeCommit'))->getParameters()[0];
checkGroup((string)$param->getType() === 'mysqli', 'Write boundary widened');
echo "PASS group read-only quote: 3 SELECT reads, 171 EUR, mismatch rejected, writer still mysqli\n";
