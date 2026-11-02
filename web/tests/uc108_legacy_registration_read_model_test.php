<?php
require_once dirname(__DIR__) . '/app/Uc108Validation.php';
require_once dirname(__DIR__) . '/app/Uc108LegacyRegistrationReadModel.php';
// Lightweight contract double: no DB connectivity and no side effects.
final class FakeUc108Statement
{
    public array $bindings = [];
    public bool $closed = false;
    private array $out = [];
    private int $index = 0;
    public function __construct(public string $sql, private array $rows, private string $fail = '') {}
    public function bind_param(string $types, &...$arguments): bool {
        $this->bindings = [$types, array_values($arguments)];
        return $this->fail !== 'bind';
    }
    public function execute(): bool { return $this->fail !== 'execute'; }
    public function store_result(): bool { return $this->fail !== 'store'; }
    public function bind_result(&...$cells): bool {
        foreach ($cells as &$cell) { $this->out[] = &$cell; }
        unset($cell);
        return $this->fail !== 'result-bind';
    }
    public function fetch(): ?bool {
        if ($this->fail === 'fetch') { return false; }
        if ($this->index >= count($this->rows)) { return null; }
        foreach ($this->out as $i => &$cell) { $cell = $this->rows[$this->index][$i]; }
        unset($cell);
        $this->index++;
        return true;
    }
    public function close(): void { $this->closed = true; }
}
final class FakeUc108Connection
{
    public array $statements = [];
    public bool $failPrepare = false;
    public function __construct(public array $plans) {}
    public function prepare(string $sql): object|false {
        if ($this->failPrepare) { return false; }
        if (!str_starts_with($sql, 'SELECT ')) { throw new RuntimeException('unsafe non-SELECT attempted'); }
        $plan = array_shift($this->plans);
        if ($plan === null) { throw new RuntimeException('unexpected extra query'); }
        $s = new FakeUc108Statement($sql, $plan['rows'], $plan['fail'] ?? '');
        $this->statements[] = $s;
        return $s;
    }
}
$command = [
    'tastetRoute' => '/tastets/neuro',
    'documentType' => 'NIF/NIE', 'document' => '12.345.678-Z',
    'claimedCourseCode' => 'TN1'
];
$plans = fn(array $urls = [[8]], array $courses = [['TN1', 'Neuro']], array $enrollments = [], string $fail = ''): array => [
    ['rows' => $urls], ['rows' => $courses], ['rows' => $enrollments, 'fail' => $fail],
];
$tests = [];
$check = function(string $name, bool $ok) use (&$tests): void { $tests[] = [$name, $ok]; };
$db = new FakeUc108Connection($plans());
$r = Uc108LegacyRegistrationReadModel::inspect($db, $command);
$check('no match is NOT approval to insert', $r['decision'] === 'CANDIDATE_UNVERIFIED');
$check('course code resolved by DB', $r['courseCode'] === 'TN1');
$check('three read queries only', count($db->statements) === 3 && count($db->plans) === 0);
$check('every statement closed', count(array_filter($db->statements, fn($s) => $s->closed)) === 3);
$check('all query texts select-only', count(array_filter($db->statements, fn($s) => str_starts_with($s->sql, 'SELECT '))) === 3);
$check('route bound not interpolated', !str_contains($db->statements[0]->sql, '/tastets/neuro') && $db->statements[0]->bindings === ['s', ['/tastets/neuro']]);
$check('URL ID integer bound', $db->statements[1]->bindings === ['i', [8]]);
$check('NIF normalized and bound as string', $db->statements[2]->bindings === ['ss', ['TN1', '12345678Z']]);
$check('normalization in query consistent with legacy', str_contains($db->statements[2]->sql, 'REPLACE(REPLACE(REPLACE(UPPER(DNI)'));
$check('original command unchanged', $command['document'] === '12.345.678-Z');

foreach ([
    ['missing amigable entry', $plans([]), 'REVIEW_ROUTE_NOT_UNIQUE_OR_MISSING'],
    ['two matching amigable entries', $plans([[8],[9]]), 'REVIEW_ROUTE_NOT_UNIQUE_OR_MISSING'],
    ['no active course', $plans([[8]], []), 'REVIEW_COURSE_NOT_UNIQUE_OR_INACTIVE'],
    ['ambiguous active course', $plans([[8]], [['TN1','Neuro'],['TN2','Altres']]), 'REVIEW_COURSE_NOT_UNIQUE_OR_INACTIVE'],
    ['active existing enrollment', $plans([[8]], [['TN1','Neuro']], [[10,1]]), 'DUPLICATE_ACTIVE'],
    ['inactive historical enrollment', $plans([[8]], [['TN1','Neuro']], [[10,0]]), 'REVIEW_INACTIVE_REGISTRATION'],
    ['unexpected enrollment state', $plans([[8]], [['TN1','Neuro']], [[10,2]]), 'REVIEW_UNKNOWN_ENROLLMENT_STATE'],
    ['multiple historical rows', $plans([[8]], [['TN1','Neuro']], [[10,0],[11,1]]), 'REVIEW_MULTIPLE_REGISTRATIONS'],
] as [$label, $plansCase, $expected]) {
    $check($label, Uc108LegacyRegistrationReadModel::inspect(new FakeUc108Connection($plansCase), $command)['decision'] === $expected);
}
$check('wrong browser-claimed course rejected', Uc108LegacyRegistrationReadModel::inspect(new FakeUc108Connection($plans()), array_replace($command, ['claimedCourseCode' => 'TN-ALIEN']))['decision'] === 'REJECT_COURSE_MISMATCH');
$check('omitted claimed course permitted for DB resolution', Uc108LegacyRegistrationReadModel::inspect(new FakeUc108Connection($plans()), array_diff_key($command, ['claimedCourseCode'=>true]))['decision'] === 'CANDIDATE_UNVERIFIED');
$alt = array_replace($command, ['documentType'=>'Altres', 'document'=>' AB123 ']);
$db = new FakeUc108Connection($plans());
$check('alternate ID permits read-only lookup', Uc108LegacyRegistrationReadModel::inspect($db, $alt)['decision'] === 'CANDIDATE_UNVERIFIED');
$check('alternate ID query is exact-match', str_contains($db->statements[2]->sql,'AND DNI=?') && $db->statements[2]->bindings === ['ss', ['TN1', 'AB123']]);
$invalid = false;
try { Uc108LegacyRegistrationReadModel::inspect(new FakeUc108Connection($plans()), array_replace($command, ['tastetRoute'=>'/tastets/../admin'])); } catch (InvalidArgumentException $e) { $invalid = true; }
$check('untrusted route fails before SQL', $invalid);
$invalid = false;
try { Uc108LegacyRegistrationReadModel::inspect(new FakeUc108Connection($plans()), array_replace($command, ['documentType'=>'OTHER'])); } catch (InvalidArgumentException $e) { $invalid = true; }
$check('unknown document type fails before SQL', $invalid);
foreach (['bind', 'execute', 'store', 'result-bind', 'fetch'] as $fail) {
    $db = new FakeUc108Connection($plans([[8]], [['TN1','Neuro']], [], $fail));
    $raised = false;
    try { Uc108LegacyRegistrationReadModel::inspect($db, $command); }
    catch (RuntimeException $e) { $raised = true; }
    $check('SQL '.$fail.' failure propagates', $raised);
    $check('statement closed after '.$fail.' failure', $db->statements[2]->closed);
}
$err = array_values(array_filter($tests, fn($x)=>!$x[1]));
foreach ($tests as [$name,$passed]) { echo ($passed ? 'PASS ' : 'FAIL ').$name."\n"; }
echo 'UC-108 legacy registration read model: '.(count($tests)-count($err)).'/'.count($tests)." checks\n";
exit($err ? 1 : 0);
