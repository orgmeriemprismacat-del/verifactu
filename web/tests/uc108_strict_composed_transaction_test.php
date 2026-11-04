<?php
/** Integration of the five real UC-108 classes with only native mysqli emulated. */
require_once dirname(__DIR__) . '/app/Uc108Validation.php';
require_once dirname(__DIR__) . '/app/Uc108AtomicEnrollment.php';
require_once dirname(__DIR__) . '/app/Uc108LegacyRegistrationReadModel.php';
require_once dirname(__DIR__) . '/app/Uc108EnrollmentReadCoordinator.php';
require_once dirname(__DIR__) . '/app/Uc108StrictReadSession.php';

final class Uc108ComposedNativeStmt
{
    public array $params = [];
    public bool $closed = false;
    private array $bound = [];
    private int $index = 0;
    private array $rows = [];
    public function __construct(private Uc108ComposedNativeDb $db, public readonly string $sql) {}
    public function bind_param(string $types, &...$args): bool
    {
        $this->params = [$types, array_values($args)];
        return true;
    }
    public function execute(): bool
    {
        $this->db->events[] = 'execute:' . $this->db->phase . ':' . $this->db->kind($this->sql);
        $this->rows = $this->db->rowsFor($this->sql, $this->params[1]);
        return true;
    }
    public function store_result(): bool { return true; }
    public function bind_result(&...$args): bool
    {
        foreach ($args as &$arg) { $this->bound[] = &$arg; }
        unset($arg);
        return true;
    }
    public function fetch(): ?bool
    {
        if (!isset($this->rows[$this->index])) return null;
        foreach ($this->bound as $i => &$ref) { $ref = $this->rows[$this->index][$i]; }
        unset($ref);
        $this->index++;
        return true;
    }
    public function close(): void { $this->closed = true; $this->db->events[] = 'close'; }
}
final class Uc108ComposedNativeDb
{
    public array $events = [];
    public array $stmts = [];
    public int $phase = 0;
    public bool $commitOk = true;
    public bool $rollbackOk = true;
    public string $lockOutcome = '1';
    public string $releaseOutcome = '1';
    public ?string $throwQueryPhase = null;
    public ?string $failQueryType = null;
    public function __construct(public array $snapshots) {}
    public function kind(string $sql): string
    {
        if ($sql === 'SELECT GET_LOCK(?, ?)') return 'lock';
        if ($sql === 'SELECT RELEASE_LOCK(?)') return 'release';
        if (str_contains($sql, ' FROM amigable ')) return 'route';
        if (str_contains($sql, ' FROM reptes ')) return 'course';
        if (str_contains($sql, ' FROM inscripcions_reptes ')) return 'enrollment';
        throw new LogicException('Unexpected query');
    }
    public function prepare(string $sql): Uc108ComposedNativeStmt
    {
        $this->events[] = 'prepare:' . $this->phase . ':' . $this->kind($sql);
        $s = new Uc108ComposedNativeStmt($this, $sql);
        $this->stmts[] = $s;
        return $s;
    }
    public function rowsFor(string $sql, array $params): array
    {
        $kind = $this->kind($sql);
        if ($this->throwQueryPhase === (string)$this->phase && $this->failQueryType === $kind) {
            throw new RuntimeException('synthetic SQL failure');
        }
        if ($kind === 'lock') return [[$this->lockOutcome]];
        if ($kind === 'release') return [[$this->releaseOutcome]];
        return $this->snapshots[$this->phase][$kind] ?? [];
    }
    public function begin_transaction(): bool { $this->events[] = 'begin'; $this->phase = 1; return true; }
    public function commit(): bool { $this->events[] = 'commit'; return $this->commitOk; }
    public function rollback(): bool { $this->events[] = 'rollback'; return $this->rollbackOk; }
}

$command = ['tastetRoute'=>'/tastets/neuro', 'documentType'=>'NIF/NIE', 'document'=>'12.345.678-Z', 'claimedCourseCode'=>'TN1'];
$base = ['route'=>[[43]], 'course'=>[['TN1', 'Neuro']], 'enrollment'=>[]];
$run = static function(array $before, array $after, array $options = []) use ($command): array {
    $native = new Uc108ComposedNativeDb([$before, $after]);
    foreach ($options as $key => $value) $native->{$key} = $value;
    $session = new Uc108StrictReadSession($native);
    try { $result = Uc108EnrollmentReadCoordinator::inspect($session, $command); $error = null; }
    catch (Throwable $e) { $result = null; $error = $e; }
    return [$native, $session, $result, $error];
};
$checks = [];
$check = static function(string $label, bool $condition) use (&$checks): void { $checks[] = [$label, $condition]; };
[$native, $session, $result, $error] = $run($base, $base);
$check('five real PHP classes compose without adapter changes', $error === null && $result === ['decision'=>'CANDIDATE_UNVERIFIED', 'phase'=>'UNDER_LOCK', 'writeAllowed'=>false]);
$kinds = array_map(fn($s) => $native->kind($s->sql), $native->stmts);
$check('exact 8 queries (3+lock+3+release)', $kinds === ['route','course','enrollment','lock','route','course','enrollment','release']);
$check('preflight URL/curs/DNI binds are strict', $native->stmts[0]->params === ['s',['/tastets/neuro']] && $native->stmts[1]->params === ['i',[43]] && $native->stmts[2]->params === ['ss',['TN1','12345678Z']]);
$check('locked recheck uses same values', $native->stmts[4]->params === ['s',['/tastets/neuro']] && $native->stmts[5]->params === ['i',[43]] && $native->stmts[6]->params === ['ss',['TN1','12345678Z']]);
$check('GET_LOCK uses opaque key and ten-second timeout', $native->stmts[3]->params[0] === 'si' && $native->stmts[3]->params[1][1] === 10 && !str_contains($native->stmts[3]->params[1][0], '12345678'));
$check('RELEASE_LOCK exact same key', $native->stmts[7]->params === ['s',[$native->stmts[3]->params[1][0]]]);
$check('all eight statements closed', count(array_filter($native->stmts,fn($s)=>$s->closed)) === 8);
$begin = array_search('begin',$native->events,true);
$commit = array_search('commit',$native->events,true);
$check('begin after GET_LOCK and before locked SELECT', $begin !== false && $begin > array_search('close',$native->events,true) && $begin < array_search('prepare:1:route',$native->events,true));
$check('commit before RELEASE_LOCK', $commit !== false && $commit < array_search('prepare:1:release',$native->events,true));
$check('no DML issued', count(array_filter($native->stmts,fn($s)=>!str_starts_with($s->sql,'SELECT ')))===0);
[$native,,$result,$error] = $run($base, array_replace($base,['enrollment'=>[[14,1]]]));
$check('active enrollment appeared under lock', $error===null && $result['decision']==='DUPLICATE_ACTIVE' && $result['writeAllowed']===false);
[$native,,$result,$error] = $run($base, array_replace($base,['enrollment'=>[[14,0]]]));
$check('historic state appeared under lock', $error===null && $result['decision']==='REVIEW_INACTIVE_REGISTRATION');
[$native,,$result,$error] = $run($base, array_replace($base,['course'=>[['TN2','Altres']]]));
$check('course changed between reads', $error===null && $result['decision']==='REVIEW_COURSE_CHANGED_UNDER_LOCK');
[$native,,$result,$error] = $run($base, array_replace($base,['route'=>[]]));
$check('route revoked between reads', $error===null && $result['decision']==='REVIEW_ROUTE_NOT_UNIQUE_OR_MISSING');
[$native,,$result,$error] = $run(array_replace($base,['enrollment'=>[[14,1]]]),$base);
$check('preflight duplicate avoids named lock', $error===null && $result['phase']==='PREFLIGHT_ONLY' && count($native->stmts)===3);
[$native,,$result,$error] = $run($base, $base, ['lockOutcome'=>'0']);
$check('named lock contention aborts before begin', $result===null && $error instanceof RuntimeException && !in_array('begin',$native->events,true));
[$native,,$result,$error] = $run($base, $base, ['releaseOutcome'=>'0']);
$check('release returned zero reported as committed failure', $result===null && $error instanceof Uc108AtomicOutcomeException && $error->outcome==='COMMITTED_RELEASE_FAILED' && in_array('commit',$native->events,true));
[$native,,$result,$error] = $run($base, $base, ['commitOk'=>false]);
$check('failed COMMIT classified as unknown and rollback attempted', $error instanceof Uc108AtomicOutcomeException && $error->outcome==='COMMIT_OUTCOME_UNKNOWN' && in_array('rollback',$native->events,true));
[$native,,$result,$error] = $run($base, $base, ['commitOk'=>false,'rollbackOk'=>false]);
$check('failed COMMIT and ROLLBACK still unknown', $error instanceof Uc108AtomicOutcomeException && $error->outcome==='COMMIT_OUTCOME_UNKNOWN');
[$native,,$result,$error] = $run($base, $base, ['throwQueryPhase'=>'1', 'failQueryType'=>'enrollment']);
$check('SQL failure under lock rolls back', $error instanceof RuntimeException && in_array('rollback',$native->events,true) && !in_array('commit',$native->events,true));
$check('SQL failure under lock releases named lock', in_array('prepare:1:release',$native->events,true));
$check('every created statement closes after injected error', count(array_filter($native->stmts,fn($s)=>$s->closed))===count($native->stmts));
[$native,,$result,$error] = $run($base, $base, ['throwQueryPhase'=>'1', 'failQueryType'=>'enrollment','rollbackOk'=>false]);
$check('failed rollback on SQL error classified as uncertain', $error instanceof Uc108AtomicOutcomeException && $error->outcome==='ROLLBACK_UNCERTAIN');
[$native,,$result,$error] = $run($base, $base, ['throwQueryPhase'=>'1', 'failQueryType'=>'enrollment','rollbackOk'=>false,'releaseOutcome'=>'0']);
$check('rollback and release both fail with preserved primary cause', $error instanceof Uc108AtomicOutcomeException && $error->outcome==='FAILED_RELEASE_FAILED' && $error->getPrevious() instanceof Uc108AtomicOutcomeException && $error->getPrevious()->outcome==='ROLLBACK_UNCERTAIN');
[$native,$session,$result,$error] = $run($base,$base);
$forbidden = false;
try { $session->prepare('SELECT LOAD_FILE(\'/etc/passwd\')'); } catch (LogicException $e) { $forbidden = true; }
$check('unexpected SELECT blocked even after normal inspect', $forbidden);
$failures=array_filter($checks,fn($test)=>!$test[1]);
foreach($checks as [$label,$pass]) echo ($pass?'PASS ':'FAIL ').$label."\n";
echo 'UC-108 strict composed: '.(count($checks)-count($failures)).'/'.count($checks)." checks\n";
exit($failures?1:0);
