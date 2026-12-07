<?php
declare(strict_types=1);

// The runner uses php -n: simulate mysqli's *metadata read only* to test
// preflight refusal without a database, DDL, network or business writes.
if (class_exists('mysqli', false)) {
    fwrite(STDERR, "NO EXECUTAT: use php -n without the mysqli extension.\n");
    exit(2);
}
final class Uc020dMetadataStatement
{
    private mixed $out = null;
    public bool $closed = false;
    public function __construct(
        public readonly mixed $engine,
        public int $num_rows,
        public readonly bool $canFetch
    ) {}
    public function execute(): bool { return true; }
    public function store_result(): bool { return true; }
    public function bind_result(mixed &$engine): bool
    {
        $this->out =& $engine;
        return true;
    }
    public function fetch(): bool
    {
        if (!$this->canFetch) return false;
        $this->out = $this->engine;
        return true;
    }
    public function close(): bool
    {
        $this->closed = true;
        return true;
    }
}
class Uc020dFakeMysqli
{
    public ?Uc020dMetadataStatement $stmt = null;
    public function __construct(
        public mixed $engine,
        public int $rows = 1,
        public bool $fetch = true,
        public bool $canPrepare = true
    ) {}
    public function prepare(string $sql): Uc020dMetadataStatement|false
    {
        if (!str_contains($sql, 'information_schema.TABLES')
            || !str_contains($sql, "TABLE_NAME = 'curs'")) {
            throw new RuntimeException('Unexpected SQL: offline test is read-only');
        }
        if (!$this->canPrepare) return false;
        return $this->stmt = new Uc020dMetadataStatement($this->engine, $this->rows, $this->fetch);
    }
}
if (!class_alias(Uc020dFakeMysqli::class, 'mysqli')) {
    throw new RuntimeException('UC020D_METADATA_TEST_ALIAS_FAILED');
}
require dirname(__DIR__) . '/app/inc/CourseRegistrationPromotionGuard.php';

$n = 0;
foreach ([
    'exact InnoDB' => ['InnoDB', 1, true, true, null],
    'lower-case InnoDB' => ['innodb', 1, true, true, null],
    'mixed-case InnoDB' => ['InNoDb', 1, true, true, null],
    'legacy MyISAM' => ['MyISAM', 1, true, true, 'COURSE_PROMOTION_COURSE_REQUIRES_INNODB'],
    'blank engine' => ['', 1, true, true, 'COURSE_PROMOTION_COURSE_REQUIRES_INNODB'],
    'null engine' => [null, 1, true, true, 'COURSE_PROMOTION_COURSE_REQUIRES_INNODB'],
    'table missing' => ['InnoDB', 0, false, true, 'COURSE_PROMOTION_COURSE_REQUIRES_INNODB'],
    'ambiguous metadata' => ['InnoDB', 2, true, true, 'COURSE_PROMOTION_COURSE_REQUIRES_INNODB'],
    'fetch fails' => ['InnoDB', 1, false, true, 'COURSE_PROMOTION_COURSE_REQUIRES_INNODB'],
    'metadata statement unavailable' => ['InnoDB', 1, true, false, 'COURSE_PROMOTION_COURSE_ENGINE_READ_FAILED'],
] as $label => [$engine, $rows, $fetch, $prepare, $error]) {
    $db = new mysqli($engine, $rows, $fetch, $prepare);
    try {
        CourseRegistrationPromotionGuard::assertCourseTransactionalEngine($db);
        if ($error !== null) throw new LogicException('Accepted ' . $label);
    } catch (RuntimeException $failure) {
        if ($failure instanceof LogicException || $failure->getMessage() !== $error) {
            throw new RuntimeException('Wrong failure for ' . $label, 0, $failure);
        }
    }
    ++$n;
    if ($db->stmt !== null) {
        if (!$db->stmt->closed) throw new RuntimeException('Open statement: ' . $label);
        ++$n;
    }
}
echo "UC020dCourseEnginePreflight: {$n} PASS\n";
