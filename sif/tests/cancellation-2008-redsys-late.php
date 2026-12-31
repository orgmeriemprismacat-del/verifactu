<?php

declare(strict_types=1);

require_once __DIR__.'/../src/autoload.php';

use Prisma\Sif\Repository\EditionCancellationManifestRepository as Editions;
const EDITION = ['ANY'=>'2026','MES'=>'04','CURS'=>'GUST'];
const SCOPE = '2026:04:GUST';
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
abstract class CancellationSession extends PDO
{
    public function getAttribute(int $attribute):mixed {
        if ($attribute!==PDO::ATTR_ERRMODE) throw new LogicException('Unexpected attribute');
        return PDO::ERRMODE_EXCEPTION;
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        check($query==='SELECT DATABASE()', 'Unexpected session query');
        return new CancellationFenceStatement(static fn()=>null,$this instanceof CancellationFenceWeb?'web_dev':'sif_dev');
    }
}
final class CancellationFenceWeb extends CancellationSession
{
    public bool $editionHeld = false;
    public string $editionState = '1';
    public bool $held = false;
    public bool $busy = false;
    public array $rows = [EDITION+['ID'=>42,'IDPAG'=>91,'state'=>'1','DATA_BAIXA'=>null]];
    public function __construct() {}
    public function inTransaction(): bool { return false; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query,'FROM curs WHERE')) {
            return new CancellationFenceStatement(function($params){
                check($this->editionHeld && $params===array_values(EDITION),'Edition not protected');
            },[EDITION+['ESTAT'=>$this->editionState]]);
        }
        if (str_contains($query,'FROM inscripcions') && !str_contains($query,'DATA_BAIXA')) {
            return new CancellationFenceStatement(static fn($params)=>check($params===[42],'Wrong membership'),$this->rows);
        }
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
// The SIF case reader is independent of the WEB session and must run under
// the WEB cancellation lock. No fiscal or monetary operation is simulated.
final class CancellationFenceSif extends CancellationSession
{
    public array $applied = [];
    public bool $unavailable = false;
    public bool $transaction = false;
    public function __construct(private CancellationFenceWeb $web) {}
    public function inTransaction(): bool { return $this->transaction; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query,'_LOCK(')) {
            return new CancellationFenceStatement(function($params)use($query){
                check($params===[Editions::editionLock(SCOPE)],'Wrong edition lock');
                if (str_contains($query,'GET_LOCK')) {
                    check(!$this->web->editionHeld,'Edition re-entry');
                    $this->web->editionHeld=true;
                } else {
                    check($this->web->editionHeld,'Missing edition lock');
                    if (str_contains($query,'RELEASE_LOCK')) {
                        check(!$this->web->held,'Wrong release order');
                        $this->web->editionHeld=false;
                    }
                }
            },1);
        }
        if (str_contains($query,'edition_lifecycle_event')) {
            return new CancellationFenceStatement(function($params){
                check($this->web->editionHeld && $params[2]===SCOPE,'Unprotected ledger');
            },[]);
        }
        if (!$this->web->held || !str_contains($query,'enrollment_cancellation_case')
            || !str_contains($query,"'ECONOMIC_FISCAL_APPLIED'")) {
            throw new RuntimeException('SIF cancellation state read outside the WEB fence');
        }
        if ($this->unavailable) throw new PDOException('fixture database unavailable');
        return new CancellationFenceStatement(static function ($params) {
            if ($params !== ['42']) throw new RuntimeException('Wrong SIF enrollment');
        },$this->applied);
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
    $sif = new CancellationFenceSif($web);
    $job = ['SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'42','DS_ORDER'=>'TEST0042',
        'SNAPSHOT_JSON'=>json_encode(['inscription'=>EDITION+['ID'=>42],'payment'=>['idpag'=>91]],JSON_THROW_ON_ERROR)];
    $calls = 0;
    $process = function () use ($web,&$calls): array {
        check($web->editionHeld && $web->held, 'Lost lock while processing');
        $calls++;
        return ['ok'=>true];
    };
    $run = fn () => $fence->run($web,$job,$process,$sif);
    check($run() === ['ok'=>true] && $calls===1 && !$web->held,'Normal callback rejected');
    // A paid decision has committed; WEB is still active after a crash.
    foreach (['ECONOMIC_FISCAL_APPLIED','ACADEMIC_REVIEW_REQUIRED','ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED'] as $state) {
        $sif->applied = [['REQUEST_ID'=>'CANCEL-test','ENROLLMENT_ID'=>42,'STATE'=>$state]];
        reject($run,409);
        check($calls===1 && !$web->held,'Applied cancellation allowed receipt or leaked lock');
    }
    $sif->applied=[];
    $sif->unavailable=true;
    reject($run,503);
    check($calls===1 && !$web->held,'Unreadable SIF case was interpreted as absent');
    $sif->unavailable=false;
    $sif->transaction=true;
    reject($run,503);
    $sif->transaction=false;
    check($calls===1 && !$web->held,'Stale SIF transaction was used');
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
    $web->rows=[EDITION+['ID'=>42,'IDPAG'=>91,'state'=>'1','DATA_BAIXA'=>null]];
    $web->editionState='0';
    reject($run,409);
    $web->editionState='1';
    $web->busy=true;
    reject($run,503);
    check($calls===1 && !$web->held,'Unexpected settlement during WEB lock contention');
    $web->busy=false;
    $web->rows=[EDITION+['ID'=>42,'IDPAG'=>91,'state'=>'1','DATA_BAIXA'=>null]];
    try {
        $fence->run($web,$job,static function (): array { throw new RuntimeException('processor failed'); },$sif);
        throw new LogicException('Expected processor failure');
    } catch (RuntimeException $e) { check($e->getMessage()==='processor failed' && !$web->held,'Lock cleanup failed'); }
    foreach (['PACK','GRUP'] as $source) {
        reject(fn()=>$fence->run($web,array_replace($job,['SOURCE_TYPE'=>$source]),$process,$sif),409);
    }
    $web->rows[0]['state']='X';
    reject(fn()=>$fence->run($web,array_replace($job,['SOURCE_TYPE'=>'USOC_ALUMNE']),$process,$sif),409);
    check(!$web->editionHeld && !$web->held && $calls===1,'Leaked lock or unexpected settlement');
    check($fence->run($web,array_replace($job,['SOURCE_TYPE'=>'WITHDRAWN_COURSE_DEBT']),static fn()=>['bypass'=>true],$sif)
        === ['bypass'=>true] && !$web->held,'Debt callback was changed');
    putenv('SIF_ENV=production');
    check($fence->run($web,$job,static fn()=>['bypass'=>true],$sif) === ['bypass'=>true],'Production behavior changed');
    echo "OK cancellation callback fence\n";
} finally {
    putenv($old===false ? 'SIF_ENV' : 'SIF_ENV='.$old);
}
