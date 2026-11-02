<?php
declare(strict_types=1);
// Synthetic mysqli only. Run with php -n (no real DB, SMTP or IDPAG).
if (PHP_SAPI !== 'cli' || extension_loaded('mysqli')) {
    throw new RuntimeException('This fake requires php -n CLI');
}
class mysqli
{
    public array $queries = [];
    public ?mysqli_stmt $last = null;
    public function __construct(public array $rows = [], public array $faults = []) {}
    public function prepare(string $sql): mysqli_stmt|false
    {
        $this->queries[] = $sql;
        if (($this->faults['prepare'] ?? true) === false) return false;
        return $this->last = new mysqli_stmt($this->rows, $this->faults);
    }
}
class mysqli_stmt
{
    public int $errno = 0;
    public bool $closed = false;
    public array $arguments = [];
    private int $at = 0;
    private array $outputs = [];
    public function __construct(private array $rows, private array $faults) {}
    public function bind_param(string $types, mixed &...$values): bool
    {
        $this->arguments = [$types, $values];
        return $this->faults['bind_param'] ?? true;
    }
    public function execute(): bool { return $this->faults['execute'] ?? true; }
    public function bind_result(mixed &...$values): bool
    {
        if (($this->faults['bind_result'] ?? true) === false) return false;
        foreach ($values as $i => &$value) $this->outputs[$i] =& $value;
        return true;
    }
    public function fetch(): ?bool
    {
        $at = $this->at++;
        if (($this->faults['false_at'] ?? null) === $at) {
            $this->errno = (int) ($this->faults['false_errno'] ?? 0);
            return false;
        }
        if ($at >= count($this->rows)) {
            $this->errno = (int) ($this->faults['eof_errno'] ?? 0);
            return null;
        }
        foreach ($this->outputs as $i => &$value) $value = $this->rows[$at][$i] ?? null;
        return true;
    }
    public function close(): bool { $this->closed = true; return true; }
}
require_once dirname(__DIR__) . '/app/inc/Uc118GroupConfirmationKeyReader.php';
$passed = 0;
$failures = [];
$try = static function(string $name, array $rows, array $faults, bool $accept) use (&$passed, &$failures): void {
    $db = new mysqli($rows, $faults);
    try {
        $actual = Uc118GroupConfirmationKeyReader::read($db);
        $accepted = $actual === 'test-only-existing-key';
    } catch (RuntimeException $error) {
        $accepted = false;
    }
    if ($accept !== $accepted || count($db->queries) !== 1
        || !str_contains($db->queries[0], 'LIMIT 2')
        || !str_contains($db->queries[0], 'CURRENT_TIMESTAMP')
        || preg_match('/\b(?:INSERT|UPDATE|DELETE|DROP|ALTER)\b/i', $db->queries[0]) === 1
        || ($db->last !== null && (!$db->last->closed
            || ($db->last->arguments !== ['s',['keyEncriptar']]
                && !array_key_exists('bind_param', $faults))))) {
        $failures[] = $name;
    } else ++$passed;
};
$valid = [['test-only-existing-key']];
$try('unique-active-key', $valid, [], true);
$try('empty', [], [], false);
$try('null', [[null]], [], false);
$try('empty-string', [['']], [], false);
$try('bad-value-type', [[[]]], [], false);
$try('too-long', [[str_repeat('X',4097)]], [], false);
$try('duplicate', [$valid[0],$valid[0]], [], false);
$try('query-prepare-fails', $valid, ['prepare'=>false], false);
$try('bind-param-fails', $valid, ['bind_param'=>false], false);
$try('query-execute-fails', $valid, ['execute'=>false], false);
$try('bind-result-fails', $valid, ['bind_result'=>false], false);
$try('first-false-errno-zero', $valid, ['false_at'=>0,'false_errno'=>0], false);
$try('first-false-connection-err', $valid, ['false_at'=>0,'false_errno'=>2013], false);
$try('partial-false-errno-zero', $valid, ['false_at'=>1,'false_errno'=>0], false);
$try('partial-false-connection-err', $valid, ['false_at'=>1,'false_errno'=>2013], false);
$try('dirty-null-eof', $valid, ['eof_errno'=>2013], false);
echo 'UC118 group confirmation key fake mysqli: '.$passed.' PASS / '.count($failures).' FAIL'.PHP_EOL;
foreach ($failures as $error) fwrite(STDERR, 'FAIL '.$error.PHP_EOL);
exit($failures ? 1 : 0);
