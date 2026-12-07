<?php

declare(strict_types=1);

require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualFirstFractionRuntimeDatabaseGuard;

final class Uc023TargetStatement extends PDOStatement
{
    public function __construct(private mixed $databaseName) {}
    public function fetchColumn(int $column = 0): mixed { return $this->databaseName; }
}
final class Uc023TargetFakePdo extends PDO
{
    public int $reads = 0;
    public function __construct(
        public string $driver = 'mysql',
        public mixed $databaseName = 'sif_dev',
        public bool $active = false,
        public bool $fault = false
    ) {}
    public function inTransaction(): bool { return $this->active; }
    public function getAttribute(int $attribute): mixed
    {
        if ($attribute !== PDO::ATTR_DRIVER_NAME) throw new RuntimeException('Wrong attribute');
        return $this->driver;
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if ($query !== 'SELECT DATABASE()') throw new RuntimeException('Unapproved fiscal SQL');
        ++$this->reads;
        if ($this->fault) throw new PDOException('private fiscal DB diagnostics');
        return new Uc023TargetStatement($this->databaseName);
    }
}
$pass = $fail = 0;
function targetCase(string $title, callable $test): void
{
    global $pass, $fail;
    try { $test(); echo "PASS $title\n"; ++$pass; }
    catch (Throwable $e) { echo "FAIL $title: {$e->getMessage()}\n"; ++$fail; }
}
function targetReject(Uc023TargetFakePdo $db, string $env, int $code): void
{
    try { (new ManualFirstFractionRuntimeDatabaseGuard())->assertSafeTarget($db, $env); }
    catch (SifException $e) {
        if ($e->getCode() !== $code || str_contains($e->getMessage(), 'private')) throw $e;
        return;
    }
    throw new RuntimeException('Unsafe fiscal database target was approved');
}
foreach (['development'=>'sif_dev', 'test'=>'sif_test', 'preproduction'=>'sif_pre'] as $env=>$name) {
    targetCase('accept exact '.$env.' SIF MySQL database',static function()use($env,$name):void {
        $db=new Uc023TargetFakePdo(databaseName:$name);
        (new ManualFirstFractionRuntimeDatabaseGuard())->assertSafeTarget($db,$env);
        if($db->reads!==1)throw new RuntimeException('Target not inspected exactly once');
    });
}
targetCase('matching target may be rechecked inside owned transaction', static function():void {
    $db=new Uc023TargetFakePdo(databaseName:'sif_test',active:true);
    (new ManualFirstFractionRuntimeDatabaseGuard())->assertStillSafeTarget($db,'test');
    if($db->reads!==1)throw new RuntimeException('No in-transaction target check');
});
targetCase('in-transaction schema change is rejected', static function():void {
    $db=new Uc023TargetFakePdo(databaseName:'factures',active:true);
    try{(new ManualFirstFractionRuntimeDatabaseGuard())->assertStillSafeTarget($db,'test');}
    catch(SifException $e){if($e->getCode()===409)return;throw $e;}
    throw new RuntimeException('Cross-environment database accepted during fiscal transaction');
});
targetCase('in-transaction recheck without active transaction is rejected', static function():void {
    $db=new Uc023TargetFakePdo(databaseName:'sif_test');
    try{(new ManualFirstFractionRuntimeDatabaseGuard())->assertStillSafeTarget($db,'test');}
    catch(SifException $e){if($e->getCode()===503 && $db->reads===0)return;throw $e;}
    throw new RuntimeException('Transaction lineage not enforced');
});
targetCase('prod is never accepted', static fn()=>targetReject(new Uc023TargetFakePdo(databaseName:'factures'),'production',503));
targetCase('unknown environment fails closed', static fn()=>targetReject(new Uc023TargetFakePdo(),'local',503));
targetCase('development cannot use production DB', static fn()=>targetReject(new Uc023TargetFakePdo(databaseName:'factures'),'development',409));
targetCase('test cannot use preproduction DB', static fn()=>targetReject(new Uc023TargetFakePdo(databaseName:'sif_pre'),'test',409));
targetCase('non-MySQL driver refused', static function():void {
    $db=new Uc023TargetFakePdo(driver:'sqlite');
    targetReject($db,'development',409);
    if($db->reads!==0)throw new RuntimeException('Queried wrong driver');
});
targetCase('open transaction refused before database query', static function():void {
    $db=new Uc023TargetFakePdo(active:true);
    targetReject($db,'development',409);
    if($db->reads!==0)throw new RuntimeException('Target inspected after BEGIN');
});
targetCase('PDO query failure sanitized', static fn()=>targetReject(new Uc023TargetFakePdo(fault:true),'development',503));
targetCase('missing selected database fails closed', static fn()=>targetReject(new Uc023TargetFakePdo(databaseName:false),'development',409));
targetCase('case altered MySQL name refused', static fn()=>targetReject(new Uc023TargetFakePdo(databaseName:'SIF_DEV'),'development',409));
printf("UC023 first manual isolated database target: %d PASS / %d FAIL\n", $pass, $fail);
exit($pass===15 && $fail===0 ? 0 : 1);
