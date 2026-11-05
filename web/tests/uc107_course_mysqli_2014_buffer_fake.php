<?php
declare(strict_types=1);

// No MySQL/server access. A tiny mysqli double records SELECT result buffering.
// With native mysqli loaded, validate against real MySQL separately.
if (extension_loaded('mysqli')) {
    echo "UC107 CURS mysqli buffering fake SKIP: use a real MySQL test\n";
    exit(0);
}
final class mysqli
{
    public array $events = [];
    public bool $held = false;
    public bool $failBuffer = false;

    public function prepare(string $sql): mysqli_stmt
    {
        $op = str_contains($sql, 'SELECT DATABASE()') ? 'scope'
            : (str_contains($sql, 'IS_USED_LOCK') ? 'owner'
            : (str_contains($sql, 'GET_LOCK') ? 'acquire'
            : (str_contains($sql, 'RELEASE_LOCK') ? 'release'
            : 'match')));
        $this->events[] = 'prepare:' . $op;
        return new mysqli_stmt($this, $op);
    }
}
final class mysqli_stmt
{
    public int $num_rows = 1;
    private array $targets = [];
    public function __construct(private mysqli $db, private string $op) {}
    public function bind_param(string $types, mixed &...$values): bool { return true; }
    public function execute(): bool
    {
        $this->db->events[] = 'execute:' . $this->op;
        if ($this->op === 'acquire') $this->db->held = true;
        if ($this->op === 'release') $this->db->held = false;
        return true;
    }
    public function store_result(): bool
    {
        $this->db->events[] = 'store:' . $this->op;
        return !$this->db->failBuffer;
    }
    public function bind_result(mixed &...$vars): bool
    {
        $this->db->events[] = 'bind:' . $this->op;
        foreach ($vars as &$var) $this->targets[] = &$var;
        return true;
    }
    public function fetch(): bool
    {
        $this->db->events[] = 'fetch:' . $this->op;
        $value = match ($this->op) {
            'scope' => 'web_dev',
            'owner' => $this->db->held ? 1 : 0,
            'acquire', 'release' => 1,
            default => 0,
        };
        foreach ($this->targets as &$target) $target = $value;
        return true;
    }
    public function close(): bool
    {
        $this->db->events[] = 'close:' . $this->op;
        return true;
    }
}

require_once __DIR__ . '/../app/inc/Uc107MysqliEnrollmentMutexStore.php';
$assertions = 0;
$check = static function (bool $ok, string $message) use (&$assertions): void {
    ++$assertions;
    if (!$ok) throw new RuntimeException('UC107_MYSQLI_2014_TEST_FAILED: ' . $message);
};
$db = new mysqli();
$lock = 'uc107:reg:' . str_repeat('a', 54);

$course = new Uc107MysqliEnrollmentMutexStore($db, null, [], true);
$check($course->databaseScope() === 'web_dev', 'course schema');
$check($course->acquire($lock, 0), 'course acquires lock');
$course->assertOwned($lock);
$check(true, 'course owns academic mutex');
$course->release($lock);
$check(!$db->held, 'course lock released');

foreach (['scope', 'owner', 'acquire', 'release'] as $operation) {
    $check(in_array('store:' . $operation, $db->events, true), 'buffer ' . $operation);
    $idxStore = array_search('store:' . $operation, $db->events, true);
    $idxFetch = array_search('fetch:' . $operation, $db->events, true);
    $check($idxStore < $idxFetch, 'buffer before fetch ' . $operation);
}
$before = count(array_filter($db->events, static fn(string $e): bool => str_starts_with($e, 'store:')));
$ordinary = new Uc107MysqliEnrollmentMutexStore($db);
$check($ordinary->databaseScope() === 'web_dev', 'default schema');
$db->held = true;
$ordinary->assertOwned($lock);
$check(true, 'default lock proof');
$db->held = false;
$after = count(array_filter($db->events, static fn(string $e): bool => str_starts_with($e, 'store:')));
$check($before === $after, 'default mode does not change PACK/GRUP');
$db->failBuffer = true;
try {
    $course->databaseScope();
    throw new LogicException('Expected fail-closed result-buffer refusal');
} catch (RuntimeException $failure) {
    $check($failure->getMessage() === 'UC107_COURSE_PROOF_BUFFER_FAILED',
        'COURSE refuses unbuffered result');
}
echo "UC107 CURS mysqli opt-in buffering fake PASS ({$assertions} checks; no DB)\n";
