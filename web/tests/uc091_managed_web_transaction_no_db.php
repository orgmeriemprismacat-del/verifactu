<?php
declare(strict_types=1);
/**
 * php -n web/tests/uc091_managed_web_transaction_no_db.php
 * Synthetic mysqli only. Never opens a DB socket, sends mail or reserves IDPAG.
 */
if (PHP_SAPI !== 'cli' || extension_loaded('mysqli')) {
    throw new RuntimeException('UC091 test requires php -n without mysqli');
}
class mysqli
{
    public int $thread_id = 100;
    public bool $active = false;
    public bool $closed = false;
    public string $isolation = 'REPEATABLE-READ';
    public array $queries = [];
    public array $faults = [];
    public function begin_transaction(): bool {
        $this->active = true;
        return true;
    }
    public function commit(): bool {
        $this->active = false;
        return true;
    }
    public function rollback(): bool {
        $this->active = false;
        return true;
    }
    public function close(): bool {
        $this->closed = true;
        return true;
    }
    public function prepare(string $sql): Uc091IsolationFakeStmt|false {
        $this->queries[] = $sql;
        if ($sql !== 'SELECT @@SESSION.transaction_isolation') {
            throw new LogicException('UC091 must never touch Performance Schema or arbitrary SQL');
        }
        if ($this->faults['prepare'] ?? false) return false;
        return new Uc091IsolationFakeStmt($this);
    }
}
class Uc091IsolationFakeStmt
{
    public int $errno = 0;
    private int $pos = 0;
    private array $bound = [];
    public function __construct(private mysqli $db) {}
    public function execute(): bool {
        return !($this->db->faults['execute'] ?? false);
    }
    public function bind_result(mixed &...$args): bool {
        if ($this->db->faults['bind'] ?? false) return false;
        foreach ($args as &$arg) $this->bound[] =& $arg;
        return true;
    }
    public function fetch(): ?bool {
        $position=$this->pos++;
        if (($this->db->faults['fetch_false_at'] ?? null) === $position) return false;
        if ($position > 0) return null;
        $this->bound[0] = $this->db->isolation;
        return true;
    }
    public function close(): bool {return true;}
}
require_once dirname(__DIR__) . '/app/ConnexioBBDD_PreparedStatment.php';
$passed = 0; $failures = [];
$check = static function(bool $ok,string $message):void {
    if (!$ok) throw new RuntimeException($message);
};
$case = static function(string $name, callable $run) use (&$passed,&$failures):void {
    try {$run();$passed++;}catch(Throwable $e){$failures[]=$name.': '.$e::class.' '.$e->getMessage();}
};
$reject = static function(callable $run, string $reason):void {
    try {$run();}catch(RuntimeException|DomainException $e){
        if ($e->getMessage() !== $reason) throw $e;
        return;
    }
    throw new RuntimeException('Expected fail-closed '.$reason);
};
$owner = static function(mysqli $db):ConnexioBBDDSTMT {
    // Skip only config constructor; call real transactional PHP methods.
    $wrapper=(new ReflectionClass(ConnexioBBDDSTMT::class))->newInstanceWithoutConstructor();
    $wrapper->connexio=$db;
    return $wrapper;
};
$case('valid-same-managed-connection-no-grant',static function()use($owner,$check):void {
    $db=new mysqli();$tx=$owner($db);
    $tx->beginTransaction();
    $tx->assertActiveGroupTransaction($db);
    $check($db->queries===['SELECT @@SESSION.transaction_isolation'],'Expected session variable only');
    $tx->commitTransaction();
});
$case('reject-not-begun',static function()use($owner,$reject):void {
    $db=new mysqli();$tx=$owner($db);
    $reject(static fn()=>$tx->assertActiveGroupTransaction($db),'UC091_GROUP_TRANSACTION_CONTEXT_INVALID');
});
$case('reject-wrong-connection',static function()use($owner,$reject):void {
    $db=new mysqli();$tx=$owner($db);$tx->beginTransaction();
    $reject(static fn()=>$tx->assertActiveGroupTransaction(new mysqli()),'UC091_GROUP_TRANSACTION_CONTEXT_INVALID');
});
$case('reject-reconnected-thread',static function()use($owner,$reject):void {
    $db=new mysqli();$tx=$owner($db);$tx->beginTransaction();$db->thread_id++;
    $reject(static fn()=>$tx->assertActiveGroupTransaction($db),'UC091_GROUP_TRANSACTION_CONTEXT_INVALID');
});
$case('reject-after-commit',static function()use($owner,$reject):void {
    $db=new mysqli();$tx=$owner($db);$tx->beginTransaction();$tx->commitTransaction();
    $reject(static fn()=>$tx->assertActiveGroupTransaction($db),'UC091_GROUP_TRANSACTION_CONTEXT_INVALID');
});
$case('reject-after-rollback',static function()use($owner,$reject):void {
    $db=new mysqli();$tx=$owner($db);$tx->beginTransaction();$tx->rollbackTransaction();
    $reject(static fn()=>$tx->assertActiveGroupTransaction($db),'UC091_GROUP_TRANSACTION_CONTEXT_INVALID');
});
$case('reject-after-disconnect',static function()use($owner,$reject):void {
    $db=new mysqli();$tx=$owner($db);$tx->beginTransaction();$tx->desconectarBD();
    $reject(static fn()=>$tx->assertActiveGroupTransaction($db),'UC091_GROUP_TRANSACTION_CONTEXT_INVALID');
});
$case('reject-read-committed',static function()use($owner,$reject):void {
    $db=new mysqli();$tx=$owner($db);$tx->beginTransaction();$db->isolation='READ-COMMITTED';
    $reject(static fn()=>$tx->assertActiveGroupTransaction($db),'UC091_GROUP_TRANSACTION_ISOLATION_MISMATCH');
});
foreach(['prepare'=>true,'execute'=>true,'bind'=>true] as $fault=>$set) {
    $case('reject-'.$fault.'-failure',static function()use($owner,$reject,$fault,$set):void {
        $db=new mysqli();$tx=$owner($db);$tx->beginTransaction();$db->faults[$fault]=$set;
        $reject(static fn()=>$tx->assertActiveGroupTransaction($db),'UC091_GROUP_TRANSACTION_ISOLATION_UNAVAILABLE');
    });
}
foreach([0,1] as $position) {
    $case('reject-fetch-false-'.$position,static function()use($owner,$reject,$position):void {
        $db=new mysqli();$tx=$owner($db);$tx->beginTransaction();
        $db->faults['fetch_false_at']=$position;
        $reject(static fn()=>$tx->assertActiveGroupTransaction($db),'UC091_GROUP_TRANSACTION_ISOLATION_UNAVAILABLE');
    });
}
echo json_encode(['scope'=>'UC091_WEB_TRANSACTION_OWNER_NO_DB','passed'=>$passed,
    'failed'=>count($failures),'failures'=>$failures,'mysql'=>'NOT_EXECUTED'],
    JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
exit($failures===[]?0:1);
