<?php
require_once dirname(__DIR__) . '/app/Uc108Validation.php';
require_once dirname(__DIR__) . '/app/Uc108AtomicEnrollment.php';
require_once dirname(__DIR__) . '/app/Uc108LegacyRegistrationReadModel.php';
require_once dirname(__DIR__) . '/app/Uc108EnrollmentReadCoordinator.php';

final class FakeUc108JoinedStatement {
    private array $boundOut = [];
    private int $row = 0;
    public function __construct(private FakeUc108JoinedConnection $db, private array $result, private string $sql) {}
    public function bind_param(string $types, &...$args): bool {
        $this->db->events[] = 'bind:'.$types;
        $this->db->bindings[] = [$types, array_values($args)];
        return true;
    }
    public function execute(): bool { $this->db->events[] = 'execute'; return true; }
    public function store_result(): bool { return true; }
    public function bind_result(&...$args): bool { foreach ($args as &$arg) $this->boundOut[] = &$arg; unset($arg); return true; }
    public function fetch(): ?bool {
        if (!isset($this->result[$this->row])) return null;
        foreach ($this->boundOut as $i=>&$arg) $arg = $this->result[$this->row][$i];
        unset($arg);
        $this->row++;
        return true;
    }
    public function close(): void { $this->db->events[] = 'close'; }
}
final class FakeUc108JoinedConnection {
    public int $phase = 0;
    public array $events = [];
    public array $bindings = [];
    public ?string $lock = null;
    public ?string $failQuery = null;
    public function __construct(private array $snapshots) {}
    public function prepare(string $sql): FakeUc108JoinedStatement {
        if (!str_starts_with($sql, 'SELECT ')) throw new RuntimeException('unexpected DML');
        $table = str_contains($sql, ' FROM amigable ') ? 'route' : (str_contains($sql, ' FROM reptes ') ? 'course' : (str_contains($sql, ' FROM inscripcions_reptes ') ? 'enrollment' : 'unknown'));
        if ($table === 'unknown' || $this->failQuery === $table) throw new RuntimeException('query failed');
        $this->events[] = 'select:'.$this->phase.':'.$table;
        return new FakeUc108JoinedStatement($this, $this->snapshots[$this->phase][$table] ?? [], $sql);
    }
    public function reserveNamedLock(string $key, int $seconds): void { $this->lock=$key; $this->events[]='lock'; }
    public function beginTransaction(): void { $this->events[]='begin'; $this->phase=1; }
    public function commitTransaction(): void { $this->events[]='commit'; }
    public function rollbackTransaction(): void { $this->events[]='rollback'; }
    public function releaseNamedLock(string $key): void { if($key!==$this->lock)throw new LogicException('wrong lock'); $this->events[]='unlock'; }
}
$command = ['tastetRoute'=>'/tastets/neuro', 'documentType'=>'NIF/NIE', 'document'=>'12.345.678-Z', 'claimedCourseCode'=>'T1'];
$normal = ['route'=>[[42]], 'course'=>[['T1','Neuro']], 'enrollment'=>[]];
$snapshot = fn(array $changes=[]): array => array_replace($normal,$changes);
$checks=[];
$check = function(string $title, bool $pass) use (&$checks){$checks[]=[$title,$pass];};
$db=new FakeUc108JoinedConnection([$normal,$normal]);
$r=Uc108EnrollmentReadCoordinator::inspect($db,$command);
$check('full actual class composition returns review-only candidate', $r===['decision'=>'CANDIDATE_UNVERIFIED','phase'=>'UNDER_LOCK','writeAllowed'=>false]);
$selects=array_values(array_filter($db->events,fn($e)=>str_starts_with($e,'select:')));
$check('three real SELECTs before and after lock', $selects===['select:0:route','select:0:course','select:0:enrollment','select:1:route','select:1:course','select:1:enrollment']);
$check('GET_LOCK follows 3rd SELECT and precedes second', array_search('lock',$db->events,true)>array_search('select:0:enrollment',$db->events,true) && array_search('lock',$db->events,true)<array_search('select:1:route',$db->events,true));
$check('BEGIN then COMMIT then unlock', array_search('begin',$db->events,true)<array_search('commit',$db->events,true) && array_search('commit',$db->events,true)<array_search('unlock',$db->events,true));
$check('six statements closed', count(array_filter($db->events,fn($x)=>$x==='close'))===6);
$check('six prepared bindings', count($db->bindings)===6);
$check('both URL bindings original path', $db->bindings[0]===['s',['/tastets/neuro']] && $db->bindings[3]===['s',['/tastets/neuro']]);
$check('both course bindings correct numeric ID', $db->bindings[1]===['i',[42]] && $db->bindings[4]===['i',[42]]);
$check('both normalized document bindings', $db->bindings[2]===['ss',['T1','12345678Z']] && $db->bindings[5]===['ss',['T1','12345678Z']]);
$check('no exposed document in lock name', !str_contains($db->lock??'','12345678'));
$db=new FakeUc108JoinedConnection([$normal,$snapshot(['enrollment'=>[[15,1]]])]);
$r=Uc108EnrollmentReadCoordinator::inspect($db,$command);
$check('active enrollment appearing after first read takes precedence', $r['decision']==='DUPLICATE_ACTIVE' && $r['writeAllowed']===false);
$db=new FakeUc108JoinedConnection([$normal,$snapshot(['enrollment'=>[[15,0]]])]);
$r=Uc108EnrollmentReadCoordinator::inspect($db,$command);
$check('historic state appearing after first read goes to review', $r['decision']==='REVIEW_INACTIVE_REGISTRATION' && $r['writeAllowed']===false);
$db=new FakeUc108JoinedConnection([$normal,$snapshot(['course'=>[['T2','Altre']]])]);
$r=Uc108EnrollmentReadCoordinator::inspect($db,$command);
$check('course switched after preflight goes to review', $r['decision']==='REVIEW_COURSE_CHANGED_UNDER_LOCK');
$db=new FakeUc108JoinedConnection([$snapshot(['enrollment'=>[[15,1]]]),$normal]);
$r=Uc108EnrollmentReadCoordinator::inspect($db,$command);
$check('pre-existing active enrollment avoids unnecessary lock', $r===['decision'=>'DUPLICATE_ACTIVE','phase'=>'PREFLIGHT_ONLY','writeAllowed'=>false] && !in_array('lock',$db->events,true));
$db=new FakeUc108JoinedConnection([$normal,$normal]);
$db->failQuery='enrollment';
$error=false;
try{ Uc108EnrollmentReadCoordinator::inspect($db,$command); } catch(RuntimeException $e){$error=true;}
$check('SQL preflight failure cannot open transaction', $error && !in_array('lock',$db->events,true));
$db=new FakeUc108JoinedConnection([$normal,$snapshot(['route'=>[]])]);
$r=Uc108EnrollmentReadCoordinator::inspect($db,$command);
$check('route revoked under lock becomes review', $r['decision']==='REVIEW_ROUTE_NOT_UNIQUE_OR_MISSING' && $r['writeAllowed']===false);
$error=false;
try{ Uc108EnrollmentReadCoordinator::inspect(new FakeUc108JoinedConnection([$normal,$normal]),array_replace($command,['document'=>'INVALID'])); } catch(InvalidArgumentException $e){$error=true;}
$check('invalid document fails real validator', $error);
$failed=array_filter($checks,fn($x)=>!$x[1]);
foreach($checks as [$name,$passed])echo($passed?'PASS ':'FAIL ').$name."\n";
echo 'UC-108 composed flow: '.(count($checks)-count($failed)).'/'.count($checks)." checks\n";
exit($failed?1:0);
