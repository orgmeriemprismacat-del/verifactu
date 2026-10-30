<?php
require_once __DIR__.'/../app/Uc108AtomicEnrollment.php';

final class FakeUc108OutcomeDb {
    public array $events = [];
    public ?string $failure = null;
    public bool $returnFalse = false;
    private function at(string $where): ?bool {
        $this->events[] = $where;
        if ($this->failure === $where) {
            if ($this->returnFalse) return false;
            throw new RuntimeException('injected failure: '.$where);
        }
        return null; // Legacy ConnexioBBDDSTMT methods are void.
    }
    public function reserveNamedLock(string $k, int $t): ?bool { return $this->at('lock'); }
    public function beginTransaction(): ?bool { return $this->at('begin'); }
    public function commitTransaction(): ?bool { return $this->at('commit'); }
    public function rollbackTransaction(): ?bool { return $this->at('rollback'); }
    public function releaseNamedLock(string $k): ?bool { return $this->at('unlock'); }
}
$checks=[];
$check = static function(string $name,bool $pass)use(&$checks){$checks[]=[$name,$pass];};
$run = static function (?string $fail=null, bool $false=false, bool $callbackFail=false): array {
    $db = new FakeUc108OutcomeDb();
    $db->failure=$fail; $db->returnFalse=$false;
    try {
        $r=Uc108AtomicEnrollment::run($db,'TEST','NIF/NIE','12345678Z',
            static function($db)use($callbackFail){$db->events[]='work';if($callbackFail)throw new RuntimeException('work failed');return 'OK';});
        return [$db->events,$r,null];
    }catch(Throwable $e){return [$db->events,null,$e];}
};
[$events,$result,$err]=$run();
$check('success no exception', $err===null && $result==='OK');
$check('success order', $events===['lock','begin','work','commit','unlock']);
[$events,$result,$err]=$run('lock');
$check('lock failure before tx', $err instanceof RuntimeException && $events===['lock']);
[$events,$result,$err]=$run('begin');
$check('begin failure unlock only', $err instanceof RuntimeException && $events===['lock','begin','unlock']);
[$events,$result,$err]=$run(null,false,true);
$check('callback failure rolls back and unlocks', $err instanceof RuntimeException && $err->getMessage()==='work failed' && $events===['lock','begin','work','rollback','unlock']);
[$events,$result,$err]=$run('commit');
$check('commit exception outcome unknown', $err instanceof Uc108AtomicOutcomeException && $err->outcome==='COMMIT_OUTCOME_UNKNOWN' && $events===['lock','begin','work','commit','rollback','unlock']);
$check('commit cause preserved', $err->getPrevious()?->getMessage()==='injected failure: commit');
[$events,$result,$err]=$run('commit',true);
$check('commit false treated as uncertain', $err instanceof Uc108AtomicOutcomeException && $err->outcome==='COMMIT_OUTCOME_UNKNOWN' && $events===['lock','begin','work','commit','rollback','unlock']);
[$events,$result,$err]=$run('rollback',false,true);
$check('rollback exception outcome uncertain', $err instanceof Uc108AtomicOutcomeException && $err->outcome==='ROLLBACK_UNCERTAIN' && $events===['lock','begin','work','rollback','unlock']);
$check('rollback exception keeps root cause', $err->getPrevious()?->getMessage()==='work failed');
[$events,$result,$err]=$run('rollback',true,true);
$check('rollback false outcome uncertain', $err instanceof Uc108AtomicOutcomeException && $err->outcome==='ROLLBACK_UNCERTAIN');
[$events,$result,$err]=$run('unlock');
$check('committed but release exception is distinct', $err instanceof Uc108AtomicOutcomeException && $err->outcome==='COMMITTED_RELEASE_FAILED' && $events===['lock','begin','work','commit','unlock']);
$check('committed release error preserves cause', $err->getPrevious()?->getMessage()==='injected failure: unlock');
[$events,$result,$err]=$run('unlock',true);
$check('committed but release false is distinct', $err instanceof Uc108AtomicOutcomeException && $err->outcome==='COMMITTED_RELEASE_FAILED');
// Both callback and release fail (custom double, including a persistent release error).
$db=new FakeUc108OutcomeDb();$db->failure='unlock';
try{Uc108AtomicEnrollment::run($db,'TEST','NIF/NIE','12345678Z',static function(){throw new RuntimeException('root callback');});$err=null;}catch(Throwable $e){$err=$e;}
$check('original failure not masked by failed release', $err instanceof Uc108AtomicOutcomeException && $err->outcome==='FAILED_RELEASE_FAILED' && $err->getPrevious()?->getMessage()==='root callback');
$db=new FakeUc108OutcomeDb();$db->failure='lock';$db->returnFalse=true;
try{Uc108AtomicEnrollment::run($db,'TEST','NIF/NIE','12345678Z',static fn()=>true);$err=null;}catch(Throwable $e){$err=$e;}
$check('false lock result aborts without callback', $err instanceof RuntimeException && $db->events===['lock']);
$failed=array_filter($checks,static fn($t)=>!$t[1]);
foreach($checks as [$name,$ok])echo ($ok?'PASS ':'FAIL ').$name."\n";
echo 'UC-108 atomic outcomes: '.(count($checks)-count($failed)).'/'.count($checks)." checks\n";
exit($failed?1:0);
