<?php
declare(strict_types=1);
// Run with php -n only. No MySQL, DDL, IDPAG, SMTP or enrollment.
if (PHP_SAPI !== 'cli' || extension_loaded('mysqli')) {
    throw new RuntimeException('UC118 storage preflight fake requires php -n CLI');
}
class mysqli
{
    public array $queries = [];
    public function __construct(public mysqli_result|bool $reply) {}
    public function query(string $sql): mysqli_result|bool
    {
        $this->queries[] = $sql;
        return $this->reply;
    }
}
class mysqli_result
{
    public int $index = 0;
    public int $freeCount = 0;
    public function __construct(
        public array $rows,
        public ?int $falseAt = null,
        public ?int $throwAt = null
    ) {}
    public function fetch_assoc(): array|null|false
    {
        if ($this->throwAt === $this->index) throw new RuntimeException('synthetic lost connection');
        if ($this->falseAt === $this->index) return false;
        return $this->rows[$this->index++] ?? null;
    }
    public function free(): void { ++$this->freeCount; }
}
require_once __DIR__ . '/../app/inc/Uc118GroupStorageEngineGuard.php';

$names = [
    'respGrups', 'inscripcions', 'poblacions_validar',
    'group_enrollment_attempts', 'curs', 'preu',
    'descomptes_grup', 'uc091_group_quote_snapshot',
];
$rows = array_map(static fn(string $name): array => ['TABLE_NAME'=>$name,'ENGINE'=>'InnoDB'], $names);
$pass = 0;
$failures = [];
$check = static function(string $name, mysqli_result|bool $reply, bool $shouldPass) use (&$pass, &$failures): void {
    $db = new mysqli($reply);
    $rejected = false;
    try {
        Uc118GroupStorageEngineGuard::assertReady($db);
    } catch (Throwable $error) {
        $rejected = true;
    }
    if (($rejected !== !$shouldPass)
        || count($db->queries) !== 1
        || !str_contains($db->queries[0], 'information_schema.TABLES')
        || preg_match('/\\b(?:INSERT|UPDATE|DELETE|ALTER|DROP)\\b/i', $db->queries[0]) === 1
        || ($reply instanceof mysqli_result && $reply->freeCount !== 1)) {
        $failures[] = $name;
    } else {
        ++$pass;
    }
};
$check('all-eight-InnoDB', new mysqli_result($rows), true);
$lowercase = $rows; $lowercase[0]['ENGINE'] = 'innodb';
$check('case-insensitive-engine', new mysqli_result($lowercase), true);
$check('query-failure', false, false);
$check('boolean-query-not-result', true, false);
$check('empty-clean-EOF', new mysqli_result([]), false);
$check('missing-last-table', new mysqli_result(array_slice($rows, 0, 7)), false);
$check('false-at-first-even-errno-zero', new mysqli_result($rows, 0), false);
$check('false-after-seven-rows', new mysqli_result($rows, 7), false);
$check('false-after-all-eight', new mysqli_result($rows, 8), false);
$check('exception-after-eight', new mysqli_result($rows, null, 8), false);
$wrong = $rows; $wrong[5]['ENGINE']='MyISAM';
$check('wrong-engine', new mysqli_result($wrong), false);
$duplicate = $rows; $duplicate[7]=$rows[0];
$check('duplicate-table-name', new mysqli_result($duplicate), false);
$extra = [...$rows, ['TABLE_NAME'=>'intruder','ENGINE'=>'InnoDB']];
$check('unexpected-table', new mysqli_result($extra), false);
$badName = $rows; unset($badName[3]['TABLE_NAME']);
$check('missing-row-name', new mysqli_result($badName), false);
$badEngine = $rows; unset($badEngine[2]['ENGINE']);
$check('missing-row-engine', new mysqli_result($badEngine), false);
echo 'UC118 InnoDB strict fake mysqli: '.$pass.' PASS / '.count($failures).' FAIL'.PHP_EOL;
foreach ($failures as $failure) fwrite(STDERR, 'FAIL '.$failure.PHP_EOL);
exit($failures ? 1 : 0);
