<?php

declare(strict_types=1);

/** PHP -n: actual guard with simulated MySQL observations, no DB/network. */
if (class_exists('mysqli', false)) { fwrite(STDERR, "Use php -n; no test executed\n"); exit(2); }
final class SessionResult {
    public bool $freed=false;
    private int $cursor=0;
    public function __construct(private array $rows=[]) {}
    public function fetch_assoc(): mixed { return $this->rows[$this->cursor++] ?? null; }
    public function free(): void { $this->freed=true; }
}
if (!class_exists('mysqli', false)) {
class mysqli {
    public array $queries=[];
    public array $results=[];
    public int $faultAt=0;
    public bool $throw=false;
    public function __construct(public array $plans=[]) {}
    public function query(string $sql): SessionResult|false {
        $this->queries[]=$sql;
        if (count($this->queries)===$this->faultAt) {
            if ($this->throw) throw new RuntimeException('private SQL/credentials');
            return false;
        }
        return $this->results[]=new SessionResult(array_shift($this->plans) ?? []);
    }
}
}
require dirname(__DIR__) . '/app/inc/Uc111JasomStageSessionGuard.php';
$pass=0;
function yes(bool $ok,string $name):void {global $pass;if(!$ok)throw new RuntimeException('FAIL '.$name);++$pass;}
function blocked(mysqli $db,string $name):void {
    try { Uc111JasomStageSessionGuard::assertOutsideTransaction($db); }
    catch (RuntimeException $ex) {
        yes($ex->getMessage()==='UC111_STAGE_WEB_SESSION_UNTRUSTED' && $ex->getCode()===503,$name);
        yes(array_reduce($db->results,static fn($ok,$r)=>$ok&&$r->freed,true),'all failure results freed');
        return;
    }
    throw new RuntimeException('Unexpected approval: '.$name);
}
function event(array $delta=[]):array {
    return array_replace([
        'autocommit_enabled'=>'1','instrument_ok'=>'1','consumers_ok'=>'3',
        'thread_id'=>'71','thread_instrumented'=>'YES','transaction_event_id'=>'10',
        'transaction_state'=>'COMMITTED','transaction_autocommit'=>'YES',
    ],$delta);
}
function clean(?array $before=null,?array $after=null):mysqli {
    return new mysqli([[$before??event()],[],[$after??event(['transaction_event_id'=>11])]]);
}
$db=clean();Uc111JasomStageSessionGuard::assertOutsideTransaction($db);
yes(count($db->queries)===3,'observe/probe/observe');
yes(array_reduce($db->results,static fn($ok,$r)=>$ok&&$r->freed,true),'success results freed');
yes(str_contains($db->queries[0],'performance_schema.events_transactions_current'),'observes actual transaction events');
yes(str_contains($db->queries[0],'t.PROCESSLIST_ID=CONNECTION_ID()'),'same session');
yes($db->queries[1]==='SELECT 1 FROM web_sif_integration_outbox LIMIT 1','bounded existing queue read');
yes(!preg_match('/\b(?:COMMIT|ROLLBACK|SET|UPDATE|INSERT|DELETE|CREATE|ALTER)\b/i',implode(' ',$db->queries)),
    'guard never ends caller transaction or enables instrumentation');
// Fresh session: NULL baseline alone is not evidence; newer completed event is.
Uc111JasomStageSessionGuard::assertOutsideTransaction(clean(event([
    'transaction_event_id'=>null,'transaction_state'=>null,'transaction_autocommit'=>null,
])));++$pass;
Uc111JasomStageSessionGuard::assertOutsideTransaction(clean(event([
    'autocommit_enabled'=>1,'instrument_ok'=>1,'consumers_ok'=>3,'thread_id'=>71,
    'transaction_event_id'=>10,'transaction_state'=>'ROLLED BACK','transaction_autocommit'=>'NO',
])));++$pass;
foreach ([
    ['autocommit_enabled'=>0],['instrument_ok'=>0],['consumers_ok'=>2],
    ['thread_instrumented'=>'NO'],['thread_id'=>null],['thread_id'=>true],
    ['transaction_state'=>'ACTIVE'],['transaction_state'=>'INVALID'],
    ['transaction_event_id'=>null],['transaction_event_id'=>'01'],
    ['transaction_event_id'=>true],['transaction_event_id'=>'999999999999999999999999'],
    ['autocommit_enabled'=>true],['autocommit_enabled'=>'1.0'],
    ['transaction_autocommit'=>null],
] as $delta) {
    $db=clean(event($delta));blocked($db,'bad baseline rejected');
    yes(count($db->queries)===1,'no probe under known active/untrusted session');
}
foreach ([
    ['transaction_event_id'=>10], // old COMMITTED event: previously invisible active transaction
    ['transaction_event_id'=>9],['transaction_event_id'=>null,'transaction_state'=>null,'transaction_autocommit'=>null],
    ['thread_id'=>72],['transaction_state'=>'ACTIVE'],['transaction_state'=>'ROLLED BACK'],
    ['transaction_autocommit'=>'NO'],['instrument_ok'=>0],['consumers_ok'=>0],
    ['autocommit_enabled'=>0],['thread_instrumented'=>'NO'],
] as $delta) {
    blocked(clean(null,event(array_replace(['transaction_event_id'=>11],$delta))),
        'probe must finish a new autocommit event on the same instrumented thread');
}
foreach ([[],[event(),event()],[['autocommit_enabled'=>1]],[false],['bad']] as $rows) {
    blocked(new mysqli([$rows]),'missing/ambiguous baseline');
    blocked(new mysqli([[event()],[],$rows]),'missing/ambiguous final evidence');
}
foreach (['transaction_event_id','transaction_state','transaction_autocommit'] as $key) {
    $missing=event();unset($missing[$key]);blocked(clean($missing),'missing event column');
}
for($at=1;$at<=3;++$at) {
    foreach([false,true] as $throws) {
        $db=clean();$db->faultAt=$at;$db->throw=$throws;
        blocked($db,'permissions/probe/observation errors redacted');
    }
}
echo "UC111 MySQL8 session guard fake-mysqli: {$pass} PASS / 0 FAIL; NO real MySQL or PAY.\n";
