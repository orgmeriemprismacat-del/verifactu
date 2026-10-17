<?php
declare(strict_types=1);

// php -n web/tests/uc020c_accumulation_flag_offline.php
// DB-free spy: prove ACUM=1 is necessary and NEVER sufficient to authorize
// a stacked temporal checkout, payment, SMTP, or fiscal invoice.
if (extension_loaded('mysqli')) {
    fwrite(STDERR, "Run without native mysqli: php -n\n");
    exit(2);
}
class mysqli {
    public array $rows = [[17, 'CODE20', '1']];
    public array $queries = [];
    public bool $prepareOk = true;
    public bool $executeOk = true;
    public function prepare(string $sql): mysqli_stmt|false {
        $this->queries[] = $sql;
        return $this->prepareOk ? new mysqli_stmt($this, $this->rows) : false;
    }
}
class mysqli_stmt {
    public int $num_rows;
    private array $refs = [];
    private int $cursor = 0;
    public function __construct(private mysqli $db, private array $rows) {
        $this->num_rows = count($rows);
    }
    public function bind_param(string $types, mixed &...$params): bool {
        if ($types !== 's' || count($params) !== 1) throw new LogicException('Unknown query bind');
        return true;
    }
    public function execute(): bool { return $this->db->executeOk; }
    public function store_result(): bool { return true; }
    public function bind_result(mixed &...$values): bool {
        foreach ($values as $k => &$v) $this->refs[$k] =& $v;
        return true;
    }
    public function fetch(): bool {
        if (!isset($this->rows[$this->cursor])) return false;
        foreach ($this->rows[$this->cursor++] as $i => $value) $this->refs[$i] = $value;
        return true;
    }
    public function close(): bool { return true; }
}
require_once dirname(__DIR__) . '/inc/CourseTemporalPromotionAccumulationPolicy.php';
$checks = 0;
$ok = static function (bool $result, string $case) use (&$checks): void {
    if (!$result) throw new LogicException('UC020c ACUM failed: ' . $case);
    ++$checks;
};
$reject = static function (callable $action, string $code) use (&$checks): void {
    try { $action(); }
    catch (RuntimeException $e) {
        if ($e->getMessage() !== $code) {
            throw new LogicException('Wrong ACUM error ' . $e->getMessage() . ', expected ' . $code);
        }
        ++$checks;
        return;
    }
    throw new LogicException('ACUM incorrectly authorized a combination');
};
foreach ([1, '1'] as $flag) {
    CourseTemporalPromotionAccumulationPolicy::assertAccumulable('promocions', $flag);
    $ok(true, 'only promocions ACUM=1 is candidate');
}
foreach ([0, '0', null, '', 'true', true, 2] as $flag) {
    $reject(static fn()=>CourseTemporalPromotionAccumulationPolicy::assertAccumulable('promocions', $flag),
        'COURSE_TEMPORAL_STACKING_REQUIRES_ACUM_1');
}
$reject(static fn()=>CourseTemporalPromotionAccumulationPolicy::assertAccumulable('trobades', '1'),
    'COURSE_TEMPORAL_STACKING_REQUIRES_ACUM_1');
$reject(static fn()=>CourseTemporalPromotionAccumulationPolicy::assertAccumulable('descomptes', '1'),
    'COURSE_TEMPORAL_STACKING_REQUIRES_ACUM_1');
$db = new mysqli();
$reject(fn()=>CourseTemporalPromotionAccumulationPolicy::rejectIncompleteStack($db,'CODE20',''),
    'COURSE_TEMPORAL_STACKING_SNAPSHOT_NOT_READY');
$ok(count($db->queries) === 1 && str_contains($db->queries[0], 'FROM promocions')
    && str_contains($db->queries[0], 'ACUM'), 'authoritative WEB promocions row queried');
$ok(!preg_match('/\b(?:UPDATE|INSERT|DELETE)\b\s+/i', $db->queries[0]),
    'ACUM preflight never changes the code or claims it');
$db->rows=[[17,'CODE20',0]];
$reject(fn()=>CourseTemporalPromotionAccumulationPolicy::rejectIncompleteStack($db,'CODE20',''),
    'COURSE_TEMPORAL_STACKING_REQUIRES_ACUM_1');
$db->rows=[[17,'CODE20',null]];
$reject(fn()=>CourseTemporalPromotionAccumulationPolicy::rejectIncompleteStack($db,'CODE20',''),
    'COURSE_TEMPORAL_STACKING_REQUIRES_ACUM_1');
$db->rows=[[17,'CODE20',1],[18,'CODE20',1]];
$reject(fn()=>CourseTemporalPromotionAccumulationPolicy::rejectIncompleteStack($db,'CODE20',''),
    'COURSE_TEMPORAL_STACKING_SOURCE_AMBIGUOUS');
$db->rows=[];
$reject(fn()=>CourseTemporalPromotionAccumulationPolicy::rejectIncompleteStack($db,'CODE20',''),
    'COURSE_TEMPORAL_STACKING_SOURCE_AMBIGUOUS');
$db->rows=[[0,'CODE20',1]];
$reject(fn()=>CourseTemporalPromotionAccumulationPolicy::rejectIncompleteStack($db,'CODE20',''),
    'COURSE_TEMPORAL_STACKING_SOURCE_INVALID');
$db->rows=[[17,'code20',1]];
$reject(fn()=>CourseTemporalPromotionAccumulationPolicy::rejectIncompleteStack($db,'CODE20',''),
    'COURSE_TEMPORAL_STACKING_SOURCE_INVALID');
$db->rows=[[17,'CODE20',1]];
$reject(fn()=>CourseTemporalPromotionAccumulationPolicy::rejectIncompleteStack($db,'CODE20|20|0',''),
    'COURSE_TEMPORAL_STACKING_SNAPSHOT_NOT_READY');
$reject(fn()=>CourseTemporalPromotionAccumulationPolicy::rejectIncompleteStack($db,'','MEETING'),
    'COURSE_TEMPORAL_STACKING_REQUIRES_ACUM_1');
$reject(fn()=>CourseTemporalPromotionAccumulationPolicy::rejectIncompleteStack($db,[], ''),
    'COURSE_TEMPORAL_STACKING_INPUT_INVALID');
$reject(fn()=>CourseTemporalPromotionAccumulationPolicy::rejectIncompleteStack($db,'bad code',''),
    'COURSE_TEMPORAL_STACKING_INPUT_INVALID');
$db->prepareOk=false;
$reject(fn()=>CourseTemporalPromotionAccumulationPolicy::rejectIncompleteStack($db,'CODE20',''),
    'COURSE_TEMPORAL_STACKING_ACUM_READ_FAILED');
$db->prepareOk=true;$db->executeOk=false;
$reject(fn()=>CourseTemporalPromotionAccumulationPolicy::rejectIncompleteStack($db,'CODE20',''),
    'COURSE_TEMPORAL_STACKING_ACUM_READ_FAILED');
echo "UC-020c promo accumulation ACUM necessary-only gate: {$checks} PASS (no DB)\n";
