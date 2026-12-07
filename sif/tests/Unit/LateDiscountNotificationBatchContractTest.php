<?php

declare(strict_types=1);
namespace Prisma\Sif\Service {
    final class LateDiscountNotificationWorker {
        public array $calls=[];
        public function process(string $case,string $event,bool $real):array {
            $this->calls[]=[$case,$event,$real];
            if($case==='UC090-BROKEN-CASE')throw new \DomainException('source invalid');
            return ['case_id'=>$case,'event_type'=>$event,'sent'=>false,'status'=>'READY_DRY_RUN'];
        }
    }
    require_once __DIR__.'/../../src/Service/LateDiscountNotificationBatch.php';
}
namespace {
    use Prisma\Sif\Service\LateDiscountNotificationWorker;
    use Prisma\Sif\Service\LateDiscountNotificationBatch;
    final class Uc090BatchDb extends \PDO {
        public bool $active=false;
        public bool $fail=false;
        public array $events=[];
        public function __construct() {}
        public function inTransaction():bool {return $this->active;}
        public function prepare(string $query,array $options=[]):\PDOStatement|false {
            if(!str_contains($query,"STATUS='PENDING'")||!str_contains($query,'ORDER BY EVENT_KEY LIMIT '))
                throw new \DomainException('UC090 selection should be bounded and pending-only.');
            return new Uc090BatchStatement($this);
        }
    }
    final class Uc090BatchStatement extends \PDOStatement {
        public function __construct(private Uc090BatchDb $db) {}
        public function execute(?array $args=null):bool {return !$this->db->fail;}
        public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->db->events;}
    }
    $n=0;
    $pass=static function(bool $ok,string $reason)use(&$n):void {if(!$ok)throw new \RuntimeException('UC090 '.$reason);++$n;};
    $deny=static function(callable $job,string $reason)use($pass):void {
        try{$job();}catch(\Throwable){$pass(true,$reason);return;}
        throw new \RuntimeException('UC090 expected rejection: '.$reason);
    };
    putenv('SIF_ENV=development');putenv('SIF_UC090_NOTIFICATION_WORKER_DEV_ENABLED=1');
    $db=new Uc090BatchDb();$worker=new LateDiscountNotificationWorker();
    $batch=new LateDiscountNotificationBatch($db,$worker);
    $pass($batch->run(3)===['checked'=>0,'send_real'=>false,'results'=>[]],'empty batch read-only');
    $db->events=[
        ['CASE_ID'=>'UC090-VALID-CASE','EVENT_TYPE'=>'CHOICE_REQUESTED'],
        ['CASE_ID'=>'UC090-BROKEN-CASE','EVENT_TYPE'=>'CHOICE_RECORDED'],
    ];
    $result=$batch->run(3,true);
    $pass($result['checked']===2,'bounded count');
    $pass($worker->calls===[['UC090-VALID-CASE','CHOICE_REQUESTED',true],
        ['UC090-BROKEN-CASE','CHOICE_RECORDED',true]],'event scope passed unchanged');
    $pass($result['results'][1]['status']==='REVIEW_REQUIRED'
        && $result['results'][1]['sent']===null,'one unknown isolated as review');
    $deny(fn()=>$batch->run(0),'limit zero rejected');
    $deny(fn()=>$batch->run(101),'limit over maximum rejected');
    $db->fail=true;$deny(fn()=>$batch->run(3),'silent SQL failure not empty batch');$db->fail=false;
    $db->events=[['CASE_ID'=>null,'EVENT_TYPE'=>'CHOICE_REQUESTED']];
    $deny(fn()=>$batch->run(3),'malformed event rejected');
    $db->events=[];$db->active=true;
    $deny(fn()=>$batch->run(3),'nested transaction rejected');$db->active=false;
    putenv('SIF_UC090_NOTIFICATION_WORKER_DEV_ENABLED=0');
    $deny(fn()=>$batch->run(3),'worker disabled');
    putenv('SIF_UC090_NOTIFICATION_WORKER_DEV_ENABLED=1');
    putenv('SIF_ENV=production');
    $deny(fn()=>$batch->run(3),'production disabled');
    echo "$n PASS / 0 FAIL\n";
}
