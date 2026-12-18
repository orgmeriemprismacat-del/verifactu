<?php

declare(strict_types=1);

require_once __DIR__.'/../src/Exception/SifException.php';
require_once __DIR__.'/../src/Service/RedsysCancellationCallbackFence.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysCancellationCallbackFence;

// Deterministic WEB/session stub; no MySQL or real receipt execution.
final class CancellationFenceStatement extends PDOStatement
{
    public function __construct(private Closure $executeFn, private mixed $value) {}
    public function execute(?array $params = null): bool
    {
        ($this->executeFn)($params);
        return true;
    }
    public function fetchColumn(int $column = 0): mixed { return $this->value; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->value; }
}
final class CancellationFenceWeb extends PDO
{
    public bool $held = false;
    public bool $busy = false;
    public array $rows = [['ID'=>42,'IDPAG'=>91,'state'=>'1','DATA_BAIXA'=>null]];
    public function __construct() {}
    public function inTransaction(): bool { return false; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query,'GET_LOCK')) {
            return new CancellationFenceStatement(function ($params) {
                if ($params !== ['intra-cancel-2008:42']) throw new RuntimeException('Wrong lock');
                $this->held = !$this->busy;
            }, $this->busy ? 0 : 1);
        }
        if (str_contains($query,'RELEASE_LOCK')) {
            return new CancellationFenceStatement(function ($params) {
                if (!$this->held || $params !== ['intra-cancel-2008:42']) throw new RuntimeException('Wrong unlock');
                $this->held = false;
            },1);
        }
        return new CancellationFenceStatement(function ($params) {
            if (!$this->held || $params !== ['42']) throw new RuntimeException('Unfenced read');
        },$this->rows);
    }
}
function check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}
function reject(callable $fn, int $code): void
{
    try { $fn(); } catch (SifException $e) {
        check($e->getCode()===$code, 'Unexpected failure status: '.$e->getCode());
        return;
    }
    throw new RuntimeException('Expected callback rejection');
}
$old = getenv('SIF_ENV');
putenv('SIF_ENV=development');
try {
    $fence = new RedsysCancellationCallbackFence();
    $web = new CancellationFenceWeb();
    $job = ['SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'42','DS_ORDER'=>'TEST0042',
        'SNAPSHOT_JSON'=>json_encode(['inscription'=>['ID'=>42],'payment'=>['idpag'=>91]],JSON_THROW_ON_ERROR)];
    $calls = 0;
    $process = function () use ($web,&$calls): array {
        check($web->held, 'Lost lock while processing');
        $calls++;
        return ['ok'=>true];
    };
    $run = fn () => $fence->run($web,$job,$process);
    check($run() === ['ok'=>true] && $calls===1 && !$web->held,'Normal callback rejected');
    $web->rows[0]['state']='X';
    reject($run,409);
    reject($run,409); // same queued order replay: no processor, no money mutation
    check($calls===1 && !$web->held,'Withdrawn callback processed or lock leaked');
    $web->rows[0]['state']='1';
    $web->rows[0]['DATA_BAIXA']='2026-12-18 12:00:00';
    reject($run,409); // inconsistent academic state is still unsafe
    $web->rows[0]['DATA_BAIXA']=null;
    $web->rows[0]['IDPAG']=92;
    reject($run,409);
    $web->rows=[];
    reject($run,409);
    $web->busy=true;
    reject($run,503);
    check($calls===1 && !$web->held,'Unexpected settlement during WEB lock contention');
    $web->busy=false;
    $web->rows=[['ID'=>42,'IDPAG'=>91,'state'=>'1','DATA_BAIXA'=>null]];
    try {
        $fence->run($web,$job,static function (): array { throw new RuntimeException('processor failed'); });
        throw new LogicException('Expected processor failure');
    } catch (RuntimeException $e) { check($e->getMessage()==='processor failed' && !$web->held,'Lock cleanup failed'); }
    foreach (['PACK','GRUP','USOC_ALUMNE','WITHDRAWN_COURSE_DEBT'] as $source) {
        check($fence->run($web,array_replace($job,['SOURCE_TYPE'=>$source]),static fn()=>['bypass'=>true])
            === ['bypass'=>true] && !$web->held,'Other source was changed');
    }
    putenv('SIF_ENV=production');
    check($fence->run($web,$job,static fn()=>['bypass'=>true]) === ['bypass'=>true],'Production behavior changed');
    echo "OK cancellation callback fence\n";
} finally {
    putenv($old===false ? 'SIF_ENV' : 'SIF_ENV='.$old);
}
