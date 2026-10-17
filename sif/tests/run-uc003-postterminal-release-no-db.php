<?php
declare(strict_types=1);
namespace Prisma\Sif\Exception {
    final class SifException extends \RuntimeException {
        public static function validation(string $s): self { return new self($s,422); }
        public static function conflict(string $s): self { return new self($s,409); }
    }
    final class StaleRedsysJobClaimException extends \RuntimeException {}
}
namespace Prisma\Sif\Repository {
    use Prisma\Sif\Exception\StaleRedsysJobClaimException;
    final class RedsysCallbackQueueRepository {
        public int $processed = 0;
        public int $retryCalls = 0;
        public int $incidentCalls = 0;
        public bool $stale = false;
        public array $lastResult = [];
        public function assertClaimOwned(\PDO $db,int $id,string $workerId,int $attempts): void {
            if ($this->stale) throw new StaleRedsysJobClaimException('STALE');
        }
        public function markProcessed(\PDO $db,int $id,array $result,\DateTimeImmutable $now,string $worker,int $attempts): void {
            if ($this->stale) throw new StaleRedsysJobClaimException('STALE');
            $this->processed++; $this->lastResult=$result;
        }
        public function markRetry(\PDO $db,int $id,\DateTimeImmutable $available,string $error,string $worker,int $attempts): void {
            $this->retryCalls++;
            if($this->processed>0) throw new StaleRedsysJobClaimException('ALREADY_PROCESSED');
        }
        public function markIncident(\PDO $db,int $id,string $error,string $worker,int $attempts): void {
            $this->incidentCalls++;
            if($this->processed>0) throw new StaleRedsysJobClaimException('ALREADY_PROCESSED');
        }
    }
    final class RedsysSignedCallbackEvidenceRepository {
        public static int $checks=0;
        public function assertWorkerMaySettle(\PDO $db,string $order): void {self::$checks++;}
    }
    final class IncidentRepository {
        public int $opens=0;
        public function openDetailedWithJournal(\PDO $db,array $payload,array $actor): array {
            $this->opens++; return ['incident_id'=>1,'uuid_incident'=>'fixture-incident'];
        }
    }
}
namespace Prisma\Sif\Service {
    interface RedsysJobProcessor { public function process(\PDO $sifDb,array $job): array; }
    final class RedsysOrderCriticalSection {
        public static bool $failRelease=false;
        public static int $acquires=0;
        public static int $releases=0;
        public static function acquire(\PDO $db,string $dsOrder,int $timeout=10):string {
            self::$acquires++; return 'fixture-lock';
        }
        public static function release(\PDO $db,string $lock):void {
            self::$releases++;
            if(self::$failRelease) throw new \RuntimeException('REDSYS_ORDER_LOCK_RELEASE_FAILED');
        }
    }
    final class SensitiveDataRedactor { public function redact(string $message):string {return $message;} }
    final class RedsysWorkerResultClassifier {
        public function classify(array $r):string {
            if(!is_string($r['status']??'') || ($r['status']??'')!=='PROCESSED')
                throw new \UnexpectedValueException('Invalid normalized status');
            return 'PROCESSED';
        }
    }
}
namespace {
    use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
    use Prisma\Sif\Repository\IncidentRepository;
    use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;
    use Prisma\Sif\Service\RedsysCallbackWorker;
    use Prisma\Sif\Service\RedsysJobProcessor;
    use Prisma\Sif\Service\RedsysOrderCriticalSection;
    use Prisma\Sif\Exception\StaleRedsysJobClaimException;
    final class DummyDb extends \PDO {
        public function __construct() {}
        public function inTransaction():bool {return false;}
    }
    final class ProcessorSpy implements RedsysJobProcessor {
        public int $calls=0;
        public bool $fail=false;
        public function process(\PDO $db,array $job): array {
            $this->calls++;
            if($this->fail) throw new \RuntimeException('fixture temporary');
            return ['ok'=>true,'uuid_factura'=>'f-111','uuid_payment'=>'p-222',
                'status'=>['invoice'=>'ISSUED','payment'=>'PAID']];
        }
    }
    require dirname(__DIR__).'/src/Service/RedsysCallbackWorker.php';
    function scenario(bool $failRelease=false,bool $failProcessor=false,bool $stale=false,int $attempts=1): array {
        RedsysOrderCriticalSection::$failRelease=$failRelease;
        RedsysOrderCriticalSection::$acquires=0;
        RedsysOrderCriticalSection::$releases=0;
        RedsysSignedCallbackEvidenceRepository::$checks=0;
        $queue=new RedsysCallbackQueueRepository();$queue->stale=$stale;
        $proc=new ProcessorSpy();$proc->fail=$failProcessor;
        $inc=new IncidentRepository();
        $worker=new RedsysCallbackWorker($queue,$proc,$inc,5);
        $db=new DummyDb();
        $job=['ID'=>17,'DS_ORDER'=>'1234SAFE','LOCKED_BY'=>'worker-a','ATTEMPTS'=>$attempts,'UUID_JOB'=>'job-1'];
        $error=null;$result=null;
        try {$result=(new \ReflectionMethod($worker,'processClaimedJob'))->invoke(
            $worker,$db,$job,new \DateTimeImmutable('2030-06-19T10:00:00+00:00'));
        } catch (\Throwable $e) {$error=$e;}
        return [$queue,$proc,$inc,$error,$result];
    }
    $assert=static function(bool $ok,string $name):void {if(!$ok)throw new \RuntimeException('FAIL '.$name);echo 'PASS '.$name."\n";};
    [$q,$p,$i,$e,$x]=scenario(true);
    $assert($e instanceof \RuntimeException && $e->getMessage()==='REDSYS_ORDER_LOCK_RELEASE_FAILED',
        'post-terminal release error not replaced by stale transition');
    $assert($q->processed===1 && $q->retryCalls===0 && $q->incidentCalls===0,
        'successful terminal never retried or incidented after cleanup');
    $assert($p->calls===1 && $i->opens===0, 'post-terminal no second financial effect');
    $assert(($q->lastResult['status']??null)==='PROCESSED' && ($q->lastResult['fiscal_status']['invoice']??null)==='ISSUED',
        'fiscal projection retained after committed terminal');
    [$q,$p,$i,$e,$x]=scenario(true,false,false,5);
    $assert($e instanceof \RuntimeException && $e->getMessage()==='REDSYS_ORDER_LOCK_RELEASE_FAILED'
        && $q->processed===1 && $q->incidentCalls===0 && $i->opens===0,
        'fifth-attempt cleanup cannot turn PROCESSED into INCIDENT');
    [$q,$p,$i,$e,$x]=scenario(false);
    $assert($e===null && $q->processed===1 && ($x['status']??null)==='PROCESSED',
        'normal release returns committed success');
    [$q,$p,$i,$e,$x]=scenario(true,true);
    $assert($e instanceof \RuntimeException && $e->getMessage()==='REDSYS_ORDER_LOCK_RELEASE_FAILED'
        && $q->processed===0 && $q->retryCalls===0 && $q->incidentCalls===0 && $p->calls===1,
        'failed lock release before terminal leaves PROCESSING for safe recovery');
    [$q,$p,$i,$e,$x]=scenario(true,true,false,5);
    $assert($e instanceof \RuntimeException && $e->getMessage()==='REDSYS_ORDER_LOCK_RELEASE_FAILED'
        && $q->processed===0 && $q->incidentCalls===0 && $i->opens===0,
        'failed lock release at final attempt cannot create unowned incident');
    [$q,$p,$i,$e,$x]=scenario(false,true);
    $assert($e===null && $q->processed===0 && $q->retryCalls===1 && ($x['status']??null)==='RETRY',
        'preterminal technical error keeps retry contract');
    [$q,$p,$i,$e,$x]=scenario(false,false,true);
    $assert($e instanceof StaleRedsysJobClaimException && $q->processed===0 && $q->retryCalls===0 && $p->calls===0,
        'stale claim cannot enter economic processor');
    echo "UC-003 real-worker release boundary: 10 PASS, 0 FAIL; PDO and economic processor simulated\n";
}
