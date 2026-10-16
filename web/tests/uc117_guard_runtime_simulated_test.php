<?php
declare(strict_types=1);
/**
 * Execute the REAL guard with an in-memory mysqli protocol double.
 * Run: php -n web/tests/uc117_guard_runtime_simulated_test.php [checkout-root]
 * NO connection, DDL, SMTP, payment, real SQL evaluation or lock scheduling.
 * Red results are release blockers, not evidence of production incidents.
 */
if (PHP_SAPI !== 'cli' || extension_loaded('mysqli')) {
    fwrite(STDERR, "REFUSED: run CLI with php -n (no native mysqli).\n");
    exit(2);
}
final class mysqli
{
    public array $row;
    public ?array $lockedRow = null;
    public int $rowCount = 1;
    public string $engine = 'InnoDB';
    public int $writes = 0;
    public array $queries = [];
    public function __construct()
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid'));
        $this->row = ['ID'=>1,'CODI_DESCOMPTE'=>'TEST_CODE','DNI'=>'SYNTHETIC-A',
            'MES'=>'10','CURS'=>'CURS','PERCENTATGE'=>20,'USED'=>0,
            'DATAI'=>$now->modify('-1 day')->format('Y-m-d H:i:s'),
            'DATAF'=>$now->modify('+1 day')->format('Y-m-d H:i:s'),
            'TIPUS_CALC'=>0,'PREU'=>'0.00','PREU_FIX'=>'0.00','ACUM'=>0,'VALID_NOW'=>1];
    }
    public function prepare(string $sql): Uc117Statement
    {
        $this->queries[] = $sql;
        return new Uc117Statement($this, $sql);
    }
}
final class Uc117Statement
{
    public int $num_rows = 0;
    public int $affected_rows = 0;
    private array $rows = [];
    private array $refs = [];
    public function __construct(private mysqli $db, private string $sql) {}
    public function bind_param(string $types, mixed &...$values): void {}
    public function execute(): bool
    {
        if (str_contains($this->sql, 'information_schema.TABLES')) {
            $this->rows = [['inscripcions','InnoDB'],['promocions',$this->db->engine],
                ['course_enrollment_pricing_snapshot','InnoDB']];
        } elseif (str_starts_with(ltrim($this->sql), 'SELECT')) {
            $row = str_contains($this->sql, 'FOR UPDATE')
                ? ($this->db->lockedRow ?? $this->db->row) : $this->db->row;
            preg_match('/SELECT\s+(.+?)\s+FROM/s', $this->sql, $m);
            $columns = array_map('trim', explode(',', $m[1]));
            $values = array_map(static fn(string $c) =>
                $row[str_contains($c, ' AS VALID_NOW') ? 'VALID_NOW' : $c] ?? null, $columns);
            $this->rows = array_fill(0, $this->db->rowCount, $values);
        } elseif (str_starts_with($this->sql, 'UPDATE promocions')) {
            $row = $this->db->lockedRow ?? $this->db->row;
            $this->affected_rows = $row['USED'] === 0 && $row['ACUM'] === 0
                && $row['VALID_NOW'] === 1 ? 1 : 0;
            $this->db->writes += $this->affected_rows;
        } else {
            throw new LogicException('Unmodelled SQL; extend fixture explicitly');
        }
        $this->num_rows = count($this->rows);
        return true;
    }
    public function store_result(): void {}
    public function bind_result(mixed &...$values): void { $this->refs = &$values; }
    public function fetch(): ?bool
    {
        if ($this->rows === []) { return null; }
        $row = array_shift($this->rows);
        foreach ($this->refs as $i => &$value) { $value = $row[$i]; }
        return true;
    }
    public function close(): void {}
}
$root = $argv[1] ?? dirname(__DIR__, 2);
require $root . '/web/inc/CourseRegistrationPriceGuard.php';
require $root . '/web/inc/CourseRegistrationPromotionGuard.php';
$passed = $failed = 0;
$check = static function (string $name, callable $test) use (&$passed, &$failed): void {
    try { $test(); $passed++; echo "PASS $name\n"; }
    catch (Throwable $e) { $failed++; echo "FAIL $name: {$e->getMessage()}\n"; }
};
$assert = static function (bool $condition): void {
    if (!$condition) { throw new RuntimeException('contract not satisfied'); }
};
$validate = static fn(mysqli $db) => CourseRegistrationPromotionGuard::validate(
    $db, 'TEST_CODE|99|0', '', 10000, 'CURS', '30', '10', 'SYNTHETIC-A', 0);
$reject = static function (callable $action, string $expected) use ($assert): void {
    try { $action(); }
    catch (RuntimeException $e) { $assert($e->getMessage() === $expected); return; }
    throw new RuntimeException('accepted a forbidden transition');
};
foreach ([[0,'0.00','0.00',8000],[1,'5.25','0.00',9475],[2,'0.00','50.00',5000]]
    as [$mode,$amount,$fixed,$net]) {
    $check('server amount mode '.$mode, static function () use ($mode,$amount,$fixed,$net,$validate,$assert): void {
        $db = new mysqli();
        $db->row = array_replace($db->row,['TIPUS_CALC'=>$mode,'PREU'=>$amount,'PREU_FIX'=>$fixed]);
        $result = $validate($db);
        $assert($result['net_cents'] === $net && $db->writes === 0);
    });
}
foreach ([['DNI','SYNTHETIC-B','SCOPE_INVALID'],['CURS','OTHER','SCOPE_INVALID'],
    ['MES','11','SCOPE_INVALID'],['USED',1,'UNAVAILABLE'],['ACUM',1,'UNAVAILABLE'],
    ['PERCENTATGE',101,'PERCENT_INVALID']] as [$field,$value,$suffix]) {
    $check('reject '.$field, static function () use ($field,$value,$suffix,$validate,$reject,$assert): void {
        $db = new mysqli(); $db->row[$field] = $value;
        $reject(static fn() => $validate($db), 'COURSE_UNIQUE_PROMOTION_'.$suffix);
        $assert($db->writes === 0);
    });
}
$check('reject ambiguous code', static function () use ($validate,$reject): void {
    $db = new mysqli(); $db->rowCount = 2;
    $reject(static fn() => $validate($db), 'COURSE_UNIQUE_PROMOTION_NOT_UNIQUE');
});
$check('reject nontransactional schema', static function () use ($validate,$reject): void {
    $db = new mysqli(); $db->engine = 'MyISAM';
    $reject(static fn() => $validate($db), 'COURSE_PROMOTION_REQUIRES_INNODB');
});
$check('unchanged claim writes once', static function () use ($validate,$assert): void {
    $db = new mysqli(); $promo = $validate($db);
    CourseRegistrationPromotionGuard::claimUnique($db,$promo);
    $assert($db->writes === 1);
});
foreach (['DNI'=>'SYNTHETIC-B','CURS'=>'OTHER','MES'=>'11','PERCENTATGE'=>21,
    'TIPUS_CALC'=>1,'PREU'=>'5.25','PREU_FIX'=>'50.00'] as $field=>$value) {
    $check('claim rejects changed '.$field, static function () use ($field,$value,$validate,$reject,$assert): void {
        $db = new mysqli(); $promo = $validate($db);
        $db->lockedRow = array_replace($db->row,[$field=>$value]);
        $reject(static fn() => CourseRegistrationPromotionGuard::claimUnique($db,$promo),
            'COURSE_PROMOTION_CHANGED_RECONFIRM');
        $assert($db->writes === 0);
    });
}
$check('already claimed rejected', static function () use ($validate,$reject,$assert): void {
    $db = new mysqli(); $promo = $validate($db);
    $db->lockedRow = array_replace($db->row,['USED'=>1]);
    $reject(static fn() => CourseRegistrationPromotionGuard::claimUnique($db,$promo),
        'COURSE_PROMOTION_ALREADY_CLAIMED');
    $assert($db->writes === 0);
});
echo "UC117 runtime with mysqli double: $passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
