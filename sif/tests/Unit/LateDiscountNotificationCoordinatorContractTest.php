<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    final class LateDiscountChoiceJournal
    {
        public bool $fail = false;
        public function __construct(private array &$calls) {}
        public function openCase(\PDO $db, string $case, string $source, string $payer): array
        {
            $this->calls[] = 'open';
            if ($this->fail) throw new \DomainException('source unavailable');
            return ['case_id'=>$case, 'status'=>'AWAITING_CHOICE'];
        }
        public function choose(\PDO $db, string $case, string $request, string $actor, string $payer, string $choice): array
        {
            $this->calls[] = 'choose';
            if ($this->fail) throw new \DomainException('consent unavailable');
            return ['case_id'=>$case, 'status'=>'CHOICE_RECORDED_PENDING_SETTLEMENT',
                'choice'=>$choice, 'financial_effect_authorized'=>false];
        }
    }
    final class LateDiscountCanonicalOutcomeJournal
    {
        public bool $fail = false;
        public function __construct(private array &$calls) {}
        public function record(\PDO $db, string $case, string $request): array
        {
            $this->calls[] = 'terminal';
            if ($this->fail) throw new \DomainException('bank outcome not verified');
            return ['case_id'=>$case, 'status'=>'CANONICAL_EFFECTS_RECORDED',
                'financial_effect_authorized'=>false];
        }
    }
    final class LateDiscountNotificationOutbox
    {
        public bool $fail = false;
        public function __construct(private array &$calls) {}
        public function enqueue(\PDO $db, string $case, string $kind): array
        {
            $this->calls[] = $kind;
            if ($this->fail) throw new \RuntimeException('outbox unavailable');
            return ['event_key'=>str_repeat('a',64),'status'=>'PENDING','event_type'=>$kind,'reused'=>false];
        }
    }
    require_once __DIR__ . '/../../src/Service/LateDiscountNotificationCoordinator.php';
}

namespace {
    use Prisma\Sif\Service\LateDiscountChoiceJournal;
    use Prisma\Sif\Service\LateDiscountCanonicalOutcomeJournal;
    use Prisma\Sif\Service\LateDiscountNotificationOutbox;
    use Prisma\Sif\Service\LateDiscountNotificationCoordinator;

    final class Uc090CoordinatorPdo extends PDO
    {
        public bool $active=true;
        public function __construct() {}
        public function inTransaction():bool{return $this->active;}
    }
    $passes=0;
    $ok=static function(bool $check,string $label)use(&$passes):void{
        if (!$check)throw new \RuntimeException('UC090 coordinator FAIL '.$label);
        ++$passes;
    };
    $reject=static function(callable $callback,string $label)use($ok):void{
        try{$callback();}catch(\DomainException|\LogicException|\RuntimeException $e){$ok(true,$label);return;}
        throw new \RuntimeException('Expected coordinator rejection '.$label);
    };
    $calls=[];
    $choices=new LateDiscountChoiceJournal($calls);
    $terminal=new LateDiscountCanonicalOutcomeJournal($calls);
    $queue=new LateDiscountNotificationOutbox($calls);
    $sut=new LateDiscountNotificationCoordinator($choices,$terminal,$queue);
    $db=new Uc090CoordinatorPdo();
    $case='UC090-CASE-COORD-1';
    $first=$sut->openAndQueue($db,$case,'ORIGIN-1','PAYER-1');
    $ok($calls===['open','CHOICE_REQUESTED'],'opening writes outbox after journal');
    $ok($first['notification']['status']==='PENDING','opening returns durable pending intent');
    $ok($first['notification_dispatched_by_this_call']===false,'opening cannot claim notification was sent');
    $ok($first['financial_effect_authorized']===false,'opening never authorizes money');
    $calls=[];
    $choice=$sut->chooseAndQueue($db,$case,'REQ-CHOICE-1','ACTOR-1','PAYER-1','CREDIT_BALANCE');
    $ok($calls===['choose','CHOICE_RECORDED'],'choice and event in locked call sequence');
    $ok($choice['journal']['choice']==='CREDIT_BALANCE','preserve verified journal choice');
    $calls=[];
    $result=$sut->recordCanonicalAndQueue($db,$case,'SETTLE-1');
    $ok($calls===['terminal','SETTLEMENT_VERIFIED'],'terminal proof before notification');
    $ok($result['financial_effect_authorized']===false,'notification is not a monetary executor');
    $db->active=false;
    $calls=[];
    $reject(fn()=>$sut->openAndQueue($db,$case,'ORIGIN-1','PAYER-1'),'no caller transaction');
    $ok($calls===[],'outside transaction never invokes journal');
    $db->active=true;
    $choices->fail=true;
    $reject(fn()=>$sut->chooseAndQueue($db,$case,'REQ-2','ACTOR-1','PAYER-1','REFUND'),'consent reader failure');
    $ok($calls===['choose'],'failed choice never triggers notification');
    $choices->fail=false;
    $calls=[];
    $terminal->fail=true;
    $reject(fn()=>$sut->recordCanonicalAndQueue($db,$case,'SETTLE-2'),'unverified terminal');
    $ok($calls===['terminal'],'missing bank ACK cannot enqueue terminal');
    $terminal->fail=false;
    $calls=[];
    $queue->fail=true;
    $reject(fn()=>$sut->openAndQueue($db,$case,'ORIGIN-1','PAYER-1'),'outbox failure propagates rollback obligation');
    $ok($calls===['open','CHOICE_REQUESTED'],'caller must roll back journal if outbox fails');
    echo "$passes PASS / 0 FAIL\n";
}
