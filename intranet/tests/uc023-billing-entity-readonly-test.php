<?php
declare(strict_types=1);

// Pure mysqli-compatible fakes, no real database/HTTP/payment/fiscal writes.
require dirname(__DIR__) . '/Uc023BillingEntityReadModel.php';

final class Uc023EntityFakeStatement
{
    public int $num_rows;
    private array $bound = [];
    private array $out = [];
    private int $cursor = 0;
    public function __construct(private array $rows, private string $expectedType)
    {
        $this->num_rows = count($rows);
    }
    public function bind_param(string $types, mixed &$a, mixed &$b = null): bool
    {
        $this->bound = $types === 'i' ? [$a] : [$a, $b];
        return $types === $this->expectedType;
    }
    public function execute(): bool
    {
        return $this->bound !== [];
    }
    public function store_result(): bool { return true; }
    public function bind_result(mixed &...$vars): bool
    {
        foreach ($vars as &$v) $this->out[] = &$v;
        unset($v);
        return true;
    }
    public function fetch(): ?bool
    {
        if ($this->cursor >= count($this->rows)) return null;
        $row = $this->rows[$this->cursor++];
        if (count($row) !== count($this->out)) return false;
        foreach ($row as $i => $value) $this->out[$i] = $value;
        return true;
    }
}
final class Uc023EntityFakeDatabase
{
    public array $sql = [];
    public function __construct(private array $responses) {}
    public function prepare(string $sql): Uc023EntityFakeStatement
    {
        if (preg_match('/^\\s*SELECT\\b/i', $sql) !== 1
            || preg_match('/;|\\b(?:INSERT|UPDATE|DELETE|FOR\\s+UPDATE|CALL|REPLACE)\\b/i', $sql)) {
            throw new RuntimeException('Entity read model attempted mutation');
        }
        $this->sql[] = $sql;
        $rows = array_shift($this->responses);
        if (!is_array($rows)) throw new RuntimeException('Unexpected SQL sequence');
        return new Uc023EntityFakeStatement(
            $rows,
            str_contains($sql, 'SELECT DISTINCT') ? 'ss' : 'i'
        );
    }
}
function uc023Assert(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
}
$model = new Uc023BillingEntityReadModel();
$database = new Uc023EntityFakeDatabase([
    [[17, 'Entitat Sintètica', 'B00000000', 'Carrer 1', '08000', 'Barcelona', 7]],
    [[7]],
]);
$row = $model->lookup($database, 17);
uc023Assert($row['entity_id'] === 17, 'entity id');
uc023Assert($row['status'] === 'READ_ONLY_FISCAL_PROPOSAL', 'typed preview');
uc023Assert($row['billing']['address'] === 'Carrer 1', 'real stored address');
uc023Assert($row['billing']['province'] === null && $row['billing']['country'] === 'ES', 'missing province not invented');
uc023Assert($row['responsible_status'] === 'ONE_ACTIVE_RESPONSIBLE', 'active responsible');
uc023Assert($row['sif_snapshot_confirmed'] === false
    && $row['can_issue_invoice'] === false
    && $row['read_only'] === true, 'no fiscal authority or financial mutation');
uc023Assert(count($database->sql) === 2, 'bounded two SELECTs');

$missing = $model->lookup(new Uc023EntityFakeDatabase([
    [[17, 'Entitat Sintètica', '', null, '', 'Barcelona', null]]
]), '17');
uc023Assert(in_array('nif', $missing['missing_fields'], true)
    && in_array('address', $missing['missing_fields'], true), 'incomplete fiscal proposal');

$list = $model->search(new Uc023EntityFakeDatabase([
    [[17, 'Entitat Sintètica', 'B00000000'], [18, 'Entitat Segona', null]],
]), 'Entitat');
uc023Assert(count($list) === 2 && $list[1]['nif'] === null, 'bounded search only');
foreach ([-1, 0, true, '0', '1.5', '99999999999999999999999999999'] as $bad) {
    try {
        $model->lookup(new Uc023EntityFakeDatabase([]), $bad);
        throw new RuntimeException('Invalid entity id was accepted');
    } catch (InvalidArgumentException $exception) {
        uc023Assert($exception->getCode() === 422, 'invalid ID rejects');
    }
}
foreach (['%', '_', 'x', "a\n", str_repeat('X', 81)] as $term) {
    try {
        $model->search(new Uc023EntityFakeDatabase([]), $term);
        throw new RuntimeException('Invalid search accepted');
    } catch (InvalidArgumentException $exception) {
        uc023Assert($exception->getCode() === 422, 'search rejects unsafe term');
    }
}
foreach ([
    [[], 404],
    [[[17, 'A', 'B', 'C', '08000', 'X', 7],
      [17, 'A', 'B', 'C', '08000', 'X', 7]], 409],
] as [$rows, $expectedCode]) {
    try {
        $model->lookup(new Uc023EntityFakeDatabase([$rows]), 17);
        throw new RuntimeException('Invalid entity state accepted');
    } catch (RuntimeException $exception) {
        uc023Assert($exception->getCode() === $expectedCode, 'ambiguous or absent entity');
    }
}
try {
    $model->lookup(new Uc023EntityFakeDatabase([
        [[17, 'A', 'B', 'C', '08000', 'X', 7]], [[7], [7]]
    ]), 17);
    throw new RuntimeException('Ambiguous responsible accepted');
} catch (RuntimeException $exception) {
    uc023Assert($exception->getCode() === 409, 'active responsible ambiguity');
}
echo "UC023 billing entity read-only candidate: pure checks PASS; no MySQL/HTTP/SMTP\n";
