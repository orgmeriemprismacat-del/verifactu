<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit(2); }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\CommitOutcomeUnknownException;

final class Uc086CommitPdo extends PDO
{
    public bool $active = false;
    public bool $rolledBack = false;
    public bool $commitCalled = false;
    public bool $beginFalse = false;
    public string $commitMode = 'ok';
    public function __construct() {}
    public function beginTransaction(): bool
    {
        if ($this->beginFalse) { return false; }
        $this->active = true;
        return true;
    }
    public function commit(): bool
    {
        $this->commitCalled = true;
        if ($this->commitMode === 'false_after_close') { $this->active = false; return false; }
        if ($this->commitMode === 'false_active') { return false; }
        if ($this->commitMode === 'throw') { throw new PDOException('connection lost'); }
        $this->active = false;
        return true;
    }
    public function rollBack(): bool
    {
        $this->rolledBack = true; $this->active = false; return true;
    }
    public function inTransaction(): bool { return $this->active; }
}
function uc086Check(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}
function uc086Catch(callable $action, string $expected): Throwable
{
    try { $action(); } catch (Throwable $error) {
        uc086Check($error instanceof $expected, 'Unexpected exception: '.get_class($error));
        return $error;
    }
    throw new RuntimeException('Expected exception: '.$expected);
}
$cases = [
    'success and before/after hooks order' => static function (): void {
        $db = new Uc086CommitPdo(); $order=[];
        $runner=(new TransactionRunner($db))
            ->withBeforeCommit(static function(PDO $db, mixed $res) use (&$order): void {$order[]='before';})
            ->withAfterCommit(static function(PDO $db, mixed $res) use (&$order): void {$order[]='after';});
        $out=$runner->run(static function(PDO $db) use (&$order): string {$order[]='operation';return 'ok';});
        uc086Check($out==='ok' && $order===['operation','before','after'] && $db->commitCalled,'Hook ordering failed');
    },
    'failed BEGIN has no effect' => static function (): void {
        $db=new Uc086CommitPdo(); $db->beginFalse=true; $called=false;
        uc086Catch(static fn()=> (new TransactionRunner($db))->run(static function()use(&$called):void{$called=true;}),RuntimeException::class);
        uc086Check(!$called && !$db->commitCalled,'Operation ran after failed BEGIN');
    },
    'business error rolls back and stays exact' => static function (): void {
        $db=new Uc086CommitPdo(); $error=new DomainException('business refused');
        $caught=uc086Catch(static fn()=>(new TransactionRunner($db))->run(static fn()=>throw $error),DomainException::class);
        uc086Check($caught===$error && $db->rolledBack && !$db->commitCalled,'Business error altered');
    },
    'before commit error is not ambiguous' => static function (): void {
        $db=new Uc086CommitPdo(); $error=new DomainException('audit failed before COMMIT');
        $tx=new TransactionRunner($db, static fn()=>throw $error);
        $caught=uc086Catch(static fn()=> $tx->run(static fn()=>[]),DomainException::class);
        uc086Check($caught===$error && $db->rolledBack && !$db->commitCalled,'Precommit error changed');
    },
    'false commit with live transaction is UNKNOWN' => static function (): void {
        $db=new Uc086CommitPdo(); $db->commitMode='false_active';
        $e=uc086Catch(static fn()=>(new TransactionRunner($db))->run(static fn()=>[]),CommitOutcomeUnknownException::class);
        uc086Check($db->commitCalled && $db->rolledBack && $e->getPrevious()!==null,'False COMMIT misclassified');
    },
    'false commit after physical close is UNKNOWN' => static function (): void {
        $db=new Uc086CommitPdo(); $db->commitMode='false_after_close';
        uc086Catch(static fn()=>(new TransactionRunner($db))->run(static fn()=>[]),CommitOutcomeUnknownException::class);
        uc086Check($db->commitCalled && !$db->rolledBack,'Unknown COMMIT masked as rollback');
    },
    'thrown commit error is UNKNOWN with cause' => static function (): void {
        $db=new Uc086CommitPdo(); $db->commitMode='throw';
        $e=uc086Catch(static fn()=>(new TransactionRunner($db))->run(static fn()=>[]),CommitOutcomeUnknownException::class);
        uc086Check($e->getPrevious() instanceof PDOException,'Commit error cause missing');
    },
    'confirmed commit does not rollback a later independent transaction' => static function (): void {
        $db=new Uc086CommitPdo(); $error=new DomainException('postcommit operation opened its own transaction');
        $tx=(new TransactionRunner($db))->withAfterCommit(static function(PDO $pdo) use ($error): never {
            $pdo->beginTransaction();
            throw $error;
        });
        $caught=uc086Catch(static fn()=> $tx->run(static fn()=>[]),DomainException::class);
        uc086Check($caught===$error && $db->commitCalled && !$db->rolledBack && $db->active,
            'Postcommit hook transaction unexpectedly rolled back');
    },
    'confirmed commit followed by hook failure is not UNKNOWN' => static function (): void {
        $db=new Uc086CommitPdo(); $error=new DomainException('postcommit delivery failed');
        $tx=(new TransactionRunner($db))->withAfterCommit(static fn()=>throw $error);
        $caught=uc086Catch(static fn()=> $tx->run(static fn()=>[]),DomainException::class);
        uc086Check($caught===$error && $db->commitCalled && !$db->rolledBack,'Postcommit error falsely uncertain');
    },
];
$passed=$failed=0;
foreach($cases as $name=>$run){
    try{$run();echo "[PASS] $name\n";$passed++;}
    catch(Throwable $e){echo "[FAIL] $name: {$e->getMessage()}\n";$failed++;}
}
echo "$passed passed, $failed failed\n";
exit($passed>0 && $failed===0 ? 0:1);
