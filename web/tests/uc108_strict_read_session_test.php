<?php
require_once __DIR__ . '/../app/Uc108StrictReadSession.php';

final class FakeStrictStmt {
    public array $args = [];
    public bool $closed = false;
    public bool $executeOk = true;
    public bool $bindOk = true;
    public bool $resultOk = true;
    public bool $fetchOk = true;
    public ?int $value = 1;
    private array $references = [];
    public function __construct(public readonly string $sql) {}
    public function bind_param(string $types, &...$args): bool {
        $this->args = [$types, array_values($args)];
        return $this->bindOk;
    }
    public function execute(): bool { return $this->executeOk; }
    public function bind_result(&...$args): bool {
        foreach ($args as &$arg) { $this->references[] = &$arg; }
        unset($arg);
        return $this->resultOk;
    }
    public function fetch(): bool {
        if (!$this->fetchOk) return false;
        foreach ($this->references as &$reference) { $reference = $this->value; }
        unset($reference);
        return true;
    }
    public function close(): void { $this->closed = true; }
}
final class FakeStrictNative {
    public array $queries = [];
    public array $stmts = [];
    public ?string $bad = null;
    public bool $returnFalse = false;
    public ?int $result = 1;
    public bool $fetchOk = true;
    public array $events = [];
    public function prepare(string $sql): FakeStrictStmt|false {
        $this->queries[] = $sql;
        $this->events[] = 'prepare';
        if ($this->bad === 'prepare') return false;
        $s = new FakeStrictStmt($sql);
        $s->value = $this->result;
        $s->fetchOk = $this->fetchOk;
        if ($this->bad === 'bind') $s->bindOk = false;
        if ($this->bad === 'execute') $s->executeOk = false;
        if ($this->bad === 'bind_result') $s->resultOk = false;
        $this->stmts[] = $s;
        return $s;
    }
    public function begin_transaction(): bool { $this->events[]='begin'; return $this->bad !== 'begin'; }
    public function commit(): bool { $this->events[]='commit'; return $this->bad !== 'commit'; }
    public function rollback(): bool { $this->events[]='rollback'; return $this->bad !== 'rollback'; }
}
$checks=[];
$check=static function(string $name, bool $ok) use (&$checks): void {$checks[]=[$name,$ok];};
$key='UC108:'.str_repeat('a',58);
$db=new FakeStrictNative();$s=new Uc108StrictReadSession($db);
$s->reserveNamedLock($key,5);
$check('native GET_LOCK prepared', $db->queries===['SELECT GET_LOCK(?, ?)']);
$check('GET_LOCK exact arguments', $db->stmts[0]->args===['si',[$key,5]]);
$check('GET_LOCK stmt closed', $db->stmts[0]->closed);
$thrown=false;try{$s->reserveNamedLock($key);}catch(LogicException $e){$thrown=true;}
$check('nested same-key acquisition forbidden', $thrown);
$s->beginTransaction();$s->commitTransaction();$s->releaseNamedLock($key);
$check('transaction uses same native connection', $db->events===['prepare','begin','commit','prepare']);
$check('RELEASE_LOCK prepared with key', $db->stmts[1]->sql==='SELECT RELEASE_LOCK(?)' && $db->stmts[1]->args===['s',[$key]]);
$check('RELEASE_LOCK stmt closed', $db->stmts[1]->closed);
$thrown=false;try{$s->releaseNamedLock($key);}catch(LogicException $e){$thrown=true;}
$check('double release forbidden', $thrown);
$s->rollbackTransaction();
$check('rollback uses same native connection', $db->events[count($db->events)-1]==='rollback');
$stmt=$s->prepare('SELECT ID FROM amigable WHERE URL=? LIMIT 2');
$check('allowlisted read-model query accepted', $stmt instanceof FakeStrictStmt);
$thrown=false;try{$s->prepare('SELECT 1 INTO OUTFILE "/tmp/unsafe"');}catch(LogicException $e){$thrown=true;}
$check('SELECT INTO OUTFILE blocked', $thrown);
$thrown=false;try{$s->prepare('SELECT ID FROM users');}catch(LogicException $e){$thrown=true;}
$check('unapproved SELECT blocked', $thrown);
foreach ([
    'SELECT CODI_CURS, TITOL FROM reptes WHERE ID_URL=? AND ESTAT=1 LIMIT 2',
    'SELECT ID, INSC_CURS FROM inscripcions_reptes WHERE CURS=? AND DNI=? LIMIT 2',
    "SELECT ID, INSC_CURS FROM inscripcions_reptes WHERE CURS=? AND REPLACE(REPLACE(REPLACE(UPPER(DNI),' ',''),'.',''),'-','')=? LIMIT 2",
] as $known) { $check('read-model SELECT allowlisted', $s->prepare($known) instanceof FakeStrictStmt); }
$thrown=false;try{$s->prepare('INSERT INTO inscripcions_reptes VALUES (1)');}catch(LogicException $e){$thrown=true;}
$check('INSERT explicitly blocked', $thrown);
$thrown=false;try{$s->prepare('  UPDATE inscripcions_reptes SET ID=1');}catch(LogicException $e){$thrown=true;}
$check('UPDATE explicitly blocked', $thrown);
$thrown=false;try{$s->prepare('DELETE FROM inscripcions_reptes');}catch(LogicException $e){$thrown=true;}
$check('DELETE explicitly blocked', $thrown);
$thrown=false;try{$s->prepare('WITH c AS (DELETE FROM t RETURNING *) SELECT * FROM c');}catch(LogicException $e){$thrown=true;}
$check('CTE outside SELECT blocked', $thrown);
foreach (['UC108:'.str_repeat('z',58), 'UC108:abc', 'OTHER:'.str_repeat('a',58)] as $invalid){$thrown=false;try{$s->reserveNamedLock($invalid);}catch(InvalidArgumentException $e){$thrown=true;}$check('invalid lock key denied '.$invalid, $thrown);}
foreach([-1,31] as $timeout){$thrown=false;try{$s->reserveNamedLock($key,$timeout);}catch(InvalidArgumentException $e){$thrown=true;}$check('invalid timeout '.$timeout, $thrown);}
foreach (['reserveNamedLock','releaseNamedLock'] as $method) {
    foreach([0,null] as $value){$db=new FakeStrictNative();$db->result=$value;$s=new Uc108StrictReadSession($db);$thrown=false;
        if($method==='releaseNamedLock') { $db->result=1; $s->reserveNamedLock($key); $db->result=$value; }
        try{$method==='reserveNamedLock'?$s->reserveNamedLock($key):$s->releaseNamedLock($key);}catch(RuntimeException $e){$thrown=true;}
        $check($method.' rejects '.var_export($value,true), $thrown);
        $check($method.' closes statement on rejected result', count($db->stmts)===($method==='reserveNamedLock'?1:2) && $db->stmts[count($db->stmts)-1]->closed);
    }
}
foreach(['prepare','bind','execute','bind_result','fetch'] as $bad){$db=new FakeStrictNative();$db->bad=$bad;if($bad==='fetch')$db->fetchOk=false;$s=new Uc108StrictReadSession($db);$raised=false;
    try{$s->reserveNamedLock($key);}catch(RuntimeException $e){$raised=true;}
    $check('GET_LOCK '.$bad.' fails closed', $raised);
    $check('GET_LOCK '.$bad.' closes stmt when created', $bad==='prepare' ? count($db->stmts)===0 : $db->stmts[0]->closed);
}
foreach(['begin','commit','rollback'] as $bad){$db=new FakeStrictNative();$db->bad=$bad;$s=new Uc108StrictReadSession($db);$raised=false;
    try{match($bad){'begin'=>$s->beginTransaction(),'commit'=>$s->commitTransaction(),'rollback'=>$s->rollbackTransaction()};}catch(RuntimeException $e){$raised=true;}
    $check('native '.$bad.' false propagates', $raised);
}
$raised=false;try{Uc108StrictReadSession::fromLegacy(new stdClass());}catch(InvalidArgumentException $e){$raised=true;}
$check('fromLegacy rejects missing mysqli', $raised);
$db=new FakeStrictNative();$s=new Uc108StrictReadSession($db);$thrown=false;try{$s->releaseNamedLock($key);}catch(LogicException $e){$thrown=true;}
$check('release without acquisition forbidden', $thrown);
$raised=false;try{new Uc108StrictReadSession(new stdClass());}catch(InvalidArgumentException $e){$raised=true;}
$check('constructor rejects invalid native interface', $raised);
$failed=array_filter($checks,static fn($x)=>!$x[1]);
foreach($checks as [$name,$pass])echo($pass?'PASS ':'FAIL ').$name."\n";
echo 'UC-108 strict read session: '.(count($checks)-count($failed)).'/'.count($checks)." checks\n";
exit($failed?1:0);
