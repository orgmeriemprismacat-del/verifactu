<?php

declare(strict_types=1);

/** Isolated real session guard; PHP -n, no MySQL credentials or network. */
if (class_exists('mysqli', false)) { fwrite(STDERR, "Use php -n; no test executed\n"); exit(2); }
final class SessionResult {
    public bool $freed=false;
    private int $cursor=0;
    public function __construct(private array $rows=[], private bool $failFetch=false) {}
    public function fetch_assoc(): array|false|null {
        if ($this->failFetch) throw new RuntimeException('simulated private SQL error');
        return $this->rows[$this->cursor++] ?? null;
    }
    public function free(): void { $this->freed=true; }
}
if (!class_exists('mysqli', false)) {
class mysqli {
    public array $queries=[];
    public ?SessionResult $result=null;
    public bool $returnFalse=false;
    public bool $throw=false;
    public function __construct(public array $rows=[]) {}
    public function query(string $sql): SessionResult|false {
        $this->queries[]=$sql;
        if ($this->throw) throw new RuntimeException('database credentials should remain private');
        if ($this->returnFalse) return false;
        return $this->result=new SessionResult($this->rows);
    }
}
}
require dirname(__DIR__) . '/inc/Uc111JasomStageSessionGuard.php';
$pass=0;
function yes(bool $success,string $name):void {global $pass;if (!$success) throw new RuntimeException('FAIL '.$name);$pass++;}
function blocked(mysqli $db,string $name):void {global $pass;
    try { Uc111JasomStageSessionGuard::assertOutsideTransaction($db); }
    catch (RuntimeException $ex) {
        yes($ex->getMessage()==='UC111_STAGE_WEB_SESSION_UNTRUSTED' && $ex->getCode()===503, $name);
        return;
    }
    throw new RuntimeException('Unexpected approval: '.$name);
}
$valid=['autocommit_enabled'=>'1','instrument_ok'=>'1','consumers_ok'=>'3','thread_ok'=>'1','active_transactions'=>'0'];
$db=new mysqli([$valid]);
Uc111JasomStageSessionGuard::assertOutsideTransaction($db);
yes($db->result?->freed===true,'result released');
yes(count($db->queries)===1,'single SQL statement');
yes(str_contains($db->queries[0], 'performance_schema.events_transactions_current'),'reads actual MySQL transaction events');
yes(str_contains($db->queries[0], "e.STATE='ACTIVE'"),'active transaction not ignored');
yes(str_contains($db->queries[0], 'PROCESSLIST_ID=CONNECTION_ID()'),'same connection');
yes(str_contains($db->queries[0], 'performance_schema.setup_consumers'),'instrumentation required');
$integer=['autocommit_enabled'=>1,'instrument_ok'=>1,'consumers_ok'=>3,'thread_ok'=>1,'active_transactions'=>0];
Uc111JasomStageSessionGuard::assertOutsideTransaction(new mysqli([$integer]));$pass++;
foreach ([
    ['autocommit_enabled'=>'0'], ['instrument_ok'=>'0'], ['consumers_ok'=>'2'],
    ['thread_ok'=>'0'], ['active_transactions'=>'1'], ['active_transactions'=>1],
    ['active_transactions'=>null], ['consumers_ok'=>null], ['instrument_ok'=>true],
    ['autocommit_enabled'=>'1.0'], ['active_transactions'=>'00'],
] as $delta) {
    $db=new mysqli([array_replace($valid,$delta)]);
    blocked($db,'untrusted session shape');
    yes($db->result?->freed===true,'failed session result freed');
}
foreach ([[], [$valid,$valid], [['autocommit_enabled'=>1]], [false], ['bad']] as $rows) {
    $db=new mysqli($rows);
    blocked($db,'missing/extra/invalid row');
    yes($db->result?->freed===true,'invalid row freed');
}
$db=new mysqli([$valid]);$db->returnFalse=true;blocked($db,'SQL unavailable');
$db=new mysqli([$valid]);$db->throw=true;blocked($db,'driver error text redacted');
echo "UC111 MySQL8 session guard fake-mysqli: {$pass} PASS / 0 FAIL; NO real MySQL or PAY.\n";
