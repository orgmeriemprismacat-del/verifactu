<?php

declare(strict_types=1);

// No SQL, credentials, HTTP, external payment services or mbstring required.
if (PHP_SAPI !== 'cli') { exit(2); }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\CommitOutcomeUnknownException;
use Prisma\Sif\Repository\PaymentActionEventWriter;
use Prisma\Sif\Service\PaymentActionGateway;

final class Uc086SingleUsePdo extends PDO
{
    public int $balance = 0, $begins = 0, $commits = 0, $rollbacks = 0;
    public bool $commitFalse = false;
    private bool $active = false;
    private int $snapshot = 0;
    public function __construct() {}
    public function beginTransaction(): bool
    {
        $this->begins++;
        if ($this->active) { throw new RuntimeException('Nested BEGIN'); }
        $this->active = true;
        $this->snapshot = $this->balance;
        return true;
    }
    public function commit(): bool
    {
        $this->commits++;
        if ($this->commitFalse) { return false; }
        $this->active = false;
        return true;
    }
    public function rollBack(): bool
    {
        $this->rollbacks++;
        $this->balance = $this->snapshot;
        $this->active = false;
        return true;
    }
    public function inTransaction(): bool { return $this->active; }
}
final class Uc086SingleUseEvents implements PaymentActionEventWriter
{
    public array $rows = [];
    public bool $failSuccess = false;
    public function append(PDO $db, array $event): string
    {
        if ($this->failSuccess && ($event['result'] ?? '') === 'SUCCEEDED') {
            throw new RuntimeException('Audit terminal unavailable');
        }
        $this->rows[] = $event;
        return 'audit-' . count($this->rows);
    }
}
function uc086SingleAssert(bool $value, string $why): void
{
    if (!$value) { throw new RuntimeException($why); }
}
function uc086SingleThrows(callable $action, string $class): void
{
    try { $action(); }
    catch (Throwable $error) {
        uc086SingleAssert($error instanceof $class, 'Unexpected exception ' . $error::class);
        return;
    }
    throw new RuntimeException('Expected ' . $class);
}
function uc086SingleContext(): array
{
    return ['action'=>'RECONCILE','request_id'=>'req','correlation_id'=>'corr'];
}
$cases = [
    'second transaction denied before BEGIN and callback' => static function (): void {
        $db=new Uc086SingleUsePdo(); $events=new Uc086SingleUseEvents();
        $gateway=new PaymentActionGateway($db,new TransactionRunner($db),$events);
        $second=false;
        uc086SingleThrows(static function() use ($gateway, &$second): void {
            $gateway->runService(uc086SingleContext(),
            static function(TransactionRunner $tx) use (&$second): array {
                $tx->run(static function(PDO $db): array { $db->balance=74; return ['uuid_run'=>'first']; });
                return $tx->run(static function(PDO $db) use (&$second): array {
                    $second=true; $db->balance=999; return ['uuid_run'=>'second'];
                });
            });
        }, LogicException::class);
        uc086SingleAssert(!$second && $db->begins===1 && $db->balance===74, 'Second operation executed');
        uc086SingleAssert(array_column($events->rows,'result')===['REQUESTED','SUCCEEDED'], 'Contradictory terminal');
        uc086SingleAssert($events->rows[1]['causation_id']==='audit-1', 'Causation lost');
    },
    'single audited transaction still succeeds' => static function (): void {
        $db=new Uc086SingleUsePdo(); $events=new Uc086SingleUseEvents();
        $gateway=new PaymentActionGateway($db,new TransactionRunner($db),$events);
        $gateway->runService(uc086SingleContext(),static fn(TransactionRunner $tx): array =>
            $tx->run(static function(PDO $db): array {$db->balance=20;return []; }));
        uc086SingleAssert($db->balance===20 && $db->commits===1, 'Single commit broken');
        uc086SingleAssert(array_column($events->rows,'result')===['REQUESTED','SUCCEEDED'], 'Missing terminal');
    },
    'failed terminal rolls back' => static function (): void {
        $db=new Uc086SingleUsePdo(); $events=new Uc086SingleUseEvents(); $events->failSuccess=true;
        $gateway=new PaymentActionGateway($db,new TransactionRunner($db),$events);
        uc086SingleThrows(static fn()=>$gateway->runService(uc086SingleContext(),
            static fn(TransactionRunner $tx): array=>$tx->run(static function(PDO $db): array {
                $db->balance=90; return [];
            })), RuntimeException::class);
        uc086SingleAssert($db->balance===0 && $db->rollbacks===1, 'Uncommitted balance remained');
        uc086SingleAssert(array_column($events->rows,'result')===['REQUESTED','FAILED'], 'Failure not audited');
    },
    'unknown COMMIT never writes false FAILED' => static function (): void {
        $db=new Uc086SingleUsePdo(); $db->commitFalse=true; $events=new Uc086SingleUseEvents();
        $gateway=new PaymentActionGateway($db,new TransactionRunner($db),$events);
        uc086SingleThrows(static fn()=>$gateway->runService(uc086SingleContext(),
            static fn(TransactionRunner $tx): array=>$tx->run(static function(PDO $db): array {
                $db->balance=100; return [];
            })), CommitOutcomeUnknownException::class);
        uc086SingleAssert($db->commits===1 && $db->rollbacks===1, 'Fixture not reverted');
        uc086SingleAssert(array_column($events->rows,'result')===['REQUESTED','SUCCEEDED'], 'Unknown commit falsely failed');
    },
];
$passed=$failed=0;
foreach ($cases as $name=>$fn) {
    try { $fn(); echo "[PASS] $name\n"; ++$passed; }
    catch (Throwable $error) { echo "[FAIL] $name: {$error->getMessage()}\n"; ++$failed; }
}
echo "$passed PASS / $failed FAIL (exact classes; synthetic PDO/writer)\n";
exit($passed===count($cases) && $failed===0 ? 0 : 1);
