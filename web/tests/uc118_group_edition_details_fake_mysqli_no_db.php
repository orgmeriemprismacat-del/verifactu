<?php
declare(strict_types=1);
// Synthetic mysqli classes: PHP CLI with -n, no real database or external IO.
if (PHP_SAPI !== 'cli' || extension_loaded('mysqli')) {
    throw new RuntimeException('Requires php -n without mysqli extension');
}
class mysqli
{
    public array $queries = [];
    public ?mysqli_stmt $last = null;
    public function __construct(public array $rows = [], public array $faults = []) {}
    public function prepare(string $query): mysqli_stmt|false
    {
        $this->queries[] = $query;
        if (($this->faults['prepare'] ?? true) === false) return false;
        return $this->last = new mysqli_stmt($this->rows, $this->faults);
    }
}
class mysqli_stmt
{
    public int $errno = 0;
    public bool $closed = false;
    public array $arguments = [];
    private int $index = 0;
    private array $outputs = [];
    public function __construct(private array $rows, private array $faults) {}
    public function bind_param(string $types, mixed &...$params): bool
    {
        $this->arguments = [$types, $params];
        return $this->faults['bind_param'] ?? true;
    }
    public function execute(): bool { return $this->faults['execute'] ?? true; }
    public function bind_result(mixed &...$columns): bool
    {
        if (($this->faults['bind_result'] ?? true) === false) return false;
        foreach ($columns as $index => &$column) $this->outputs[$index] =& $column;
        return true;
    }
    public function fetch(): ?bool
    {
        $at = $this->index++;
        if (($this->faults['false_at'] ?? null) === $at) {
            $this->errno = (int) ($this->faults['false_errno'] ?? 0);
            return false;
        }
        if ($at >= count($this->rows)) {
            $this->errno = (int) ($this->faults['eof_errno'] ?? 0);
            return null;
        }
        foreach ($this->outputs as $index => &$value) $value = $this->rows[$at][$index] ?? null;
        return true;
    }
    public function close(): bool { $this->closed = true; return true; }
}
require_once dirname(__DIR__) . '/app/inc/Uc118GroupEditionDetailsReader.php';
$pass = 0;
$failures = [];
$valid = [['2026-11-01','2027-01-31','30',null]];
$run = static function(string $name, array $rows, array $faults, bool $accepted) use (&$pass, &$failures): void {
    $db = new mysqli($rows, $faults);
    $actual = false;
    try {
        $result = Uc118GroupEditionDetailsReader::read($db, 'CURS-A', 2026, 'B2', 33);
        $actual = $result === ($rows[0] ?? null);
    } catch (RuntimeException|InvalidArgumentException $ignored) {
        $actual = false;
    }
    if ($actual !== $accepted || count($db->queries) !== 1
        || !str_contains($db->queries[0], 'LIMIT 2')
        || !str_contains($db->queries[0], 'ID_PREU = ?')
        || !str_contains($db->queries[0], 'PUBLIC = 1')
        || preg_match('/\b(?:INSERT|UPDATE|DELETE|DROP|ALTER)\b/i', $db->queries[0]) === 1
        || ($db->last !== null && (!$db->last->closed
            || $db->last->arguments !== ['sisi',['CURS-A',2026,'B2',33]]
                && !array_key_exists('bind_param', $faults)))) {
        $failures[] = $name;
    } else ++$pass;
};
$run('valid-course', $valid, [], true);
$run('valid-with-datetime', [['2026-11-01 08:00:00','2027-01-31 21:00:00',30,'2026-10-20']], [], true);
$run('no-rows', [], [], false);
$run('duplicate-edition', [$valid[0], $valid[0]], [], false);
$run('wrong-start-date', [['2026-02-30','2027-01-31','30',null]], [], false);
$run('non-date', [['bad','2027-01-31','30',null]], [], false);
$run('inverted-dates', [['2027-01-31','2026-11-01','30',null]], [], false);
$run('bad-hours', [['2026-11-01','2027-01-31','30X',null]], [], false);
$run('bad-resolution', [['2026-11-01','2027-01-31','30',[]]], [], false);
foreach (['prepare','bind_param','execute','bind_result'] as $fault) {
    $run('failed-'.$fault, $valid, [$fault=>false], false);
}
foreach ([0,1] as $at) {
    $run('false-errno-0-'.$at, $valid, ['false_at'=>$at,'false_errno'=>0], false);
    $run('false-errno-2013-'.$at, $valid, ['false_at'=>$at,'false_errno'=>2013], false);
}
$run('dirty-null-eof', $valid, ['eof_errno'=>2013], false);
foreach ([
    ['CURS-A',2026,'B2',0],
    ['CURS-A',2200,'B2',33],
    ['CURS-A',2026,'XXY',33],
    ['CURS-/BAD',2026,'B2',33],
] as [$course,$year,$edition,$priceId]) {
    $db=new mysqli($valid);
    $reject=false;
    try { Uc118GroupEditionDetailsReader::read($db,$course,$year,$edition,$priceId); }
    catch (InvalidArgumentException $e) { $reject=true; }
    if ($reject && $db->queries === []) ++$pass;
    else $failures[]='invalid-scope-'.json_encode([$course,$year,$edition,$priceId]);
}
// After a first unlocked pre-IDPAG read, the SAME edition must still be
// unchanged under the final transaction's row lock before any COMMIT.
$lockedDb = new mysqli($valid);
try {
    $locked = Uc118GroupEditionDetailsReader::read($lockedDb, 'CURS-A', 2026, 'B2', 33, true);
    if ($locked === $valid[0]
        && count($lockedDb->queries) === 1
        && str_ends_with($lockedDb->queries[0], ' FOR SHARE')
        && $lockedDb->last->closed) ++$pass;
    else $failures[] = 'locked-exact-read';
} catch (Throwable $error) { $failures[] = 'locked-exact-read:' . $error->getMessage(); }
try { Uc118GroupEditionDetailsReader::assertUnchanged($valid[0], $valid[0]); ++$pass; }
catch (Throwable $error) { $failures[] = 'unchanged-accepted'; }
foreach ([
    'date-start' => ['2026-11-02', $valid[0][1], $valid[0][2], $valid[0][3]],
    'date-end' => [$valid[0][0], '2027-02-01', $valid[0][2], $valid[0][3]],
    'hours' => [$valid[0][0], $valid[0][1], '40', $valid[0][3]],
    'resolution' => [$valid[0][0], $valid[0][1], $valid[0][2], '2026-11-20'],
    'truncated' => [$valid[0][0], $valid[0][1]],
    'field-order' => [2 => $valid[0][2], 0 => $valid[0][0], 1 => $valid[0][1], 3 => $valid[0][3]],
    'bad-field-type' => [[], $valid[0][1], $valid[0][2], $valid[0][3]],
] as $scenario => $changed) {
    try {
        Uc118GroupEditionDetailsReader::assertUnchanged($valid[0], $changed);
        $failures[] = 'accepted-mutated-'.$scenario;
    } catch (DomainException $error) {
        if ($error->getMessage() === 'UC118_GROUP_EDITION_DETAILS_CHANGED') ++$pass;
        else $failures[] = 'unexpected-error-'.$scenario;
    }
}
echo 'UC118 edition details strict fake mysqli: '.$pass.' PASS / '.count($failures).' FAIL'.PHP_EOL;
foreach ($failures as $failure) fwrite(STDERR, 'FAIL '.$failure.PHP_EOL);
exit($failures ? 1 : 0);
