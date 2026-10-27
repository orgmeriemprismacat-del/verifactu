<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    final class LateDiscountPostFiscalReconciliation {
        public array $value=[];
        public int $calls=0;
        public function inspect(string $case,string $invoice):array {
            ++$this->calls;
            return $this->value;
        }
    }
    final class LateDiscountCustomerChoicePolicy {
        public function plan(int $amount,string $choice,bool $verified):array {
            return ['status'=>'CHOICE_RECORDED_PENDING_SETTLEMENT'];
        }
    }
    final class LateDiscountPayerConsentProofPolicy {
        public function assertBound(array $proof,array $binding):array {
            if (($proof['verified']??null)!==true)throw new \DomainException('unverified');
            foreach ($binding as $k=>$v)if(($proof[$k]??null)!==$v)throw new \DomainException('wrong binding');
            return ['evidence_ref'=>'private/uc090/consent','evidence_hash'=>str_repeat('e',64)];
        }
    }
    final class LateDiscountChoiceJournal {
        public function __construct(private \Closure $financial,private \Closure $consent,
            private LateDiscountCustomerChoicePolicy $policy,private LateDiscountPayerConsentProofPolicy $guard) {}
        public function choose(\PDO $db,string $case,string $request,string $actor,string $payer,string $choice):array {
            $snapshot=($this->financial)($db,$case,'UC090.POSTFISCAL.REF',$payer);
            $proof=($this->consent)($db,$case,$actor,$payer);
            $this->guard->assertBound($proof,[
                'case_id'=>$case,'request_id'=>$request,'actor_id'=>$actor,
                'payer_party_key'=>$payer,'choice'=>$choice,
                'source_fingerprint'=>$snapshot['source_fingerprint'],
                'available_surplus_cents'=>$snapshot['available_surplus_cents'],
            ]);
            return ['case_id'=>$case,'status'=>'CHOICE_RECORDED_PENDING_SETTLEMENT',
                'choice'=>$choice,'reused'=>false,'financial_effect_authorized'=>false];
        }
    }
    final class LateDiscountCanonicalOutcomePolicy {}
    final class LateDiscountCanonicalOutcomeJournal {
        public function __construct(\Closure $a,\Closure $b,\Closure $c,LateDiscountCanonicalOutcomePolicy $policy){}
    }
    final class LateDiscountNotificationOutbox {
        public bool $fail=false;
        public function enqueue(\PDO $db,string $case,string $event):array {
            return ['event_type'=>$event,'status'=>'PENDING','event_key'=>str_repeat('a',64)];
        }
    }
    final class LateDiscountNotificationCoordinator {
        public function __construct(private LateDiscountChoiceJournal $choice,
            private LateDiscountCanonicalOutcomeJournal $outcome,private LateDiscountNotificationOutbox $outbox){}
        public function chooseAndQueue(\PDO $db,string $case,string $request,string $actor,string $payer,string $option):array {
            $ack=$this->choice->choose($db,$case,$request,$actor,$payer,$option);
            return ['journal'=>$ack,'notification'=>$this->outbox->enqueue($db,$case,'CHOICE_RECORDED'),
                'notification_dispatched_by_this_call'=>false,'financial_effect_authorized'=>false];
        }
    }
    require_once __DIR__.'/../../src/Service/LateDiscountVerifiedPayerChoiceApplication.php';
}
namespace {
    use Prisma\Sif\Service\LateDiscountPostFiscalReconciliation;
    use Prisma\Sif\Service\LateDiscountVerifiedPayerChoiceApplication;
    final class Uc090PayerFakeDb extends \PDO {
        public bool $active=false;
        public bool $failCommit=false;
        public bool $failStart=false;
        public bool $failRollback=false;
        public array $choice=[];
        public int $commits=0;
        public int $rollbacks=0;
        public function __construct(){}
        public function inTransaction():bool{return $this->active;}
        public function beginTransaction():bool{if($this->failStart)return false;$this->active=true;return true;}
        public function commit():bool{if($this->failCommit)return false;$this->active=false;++$this->commits;return true;}
        public function rollBack():bool{if($this->failRollback)return false;$this->active=false;++$this->rollbacks;return true;}
        public function prepare(string $query,array $options=[]):\PDOStatement|false {
            return new Uc090PayerFakeStmt($this);
        }
    }
    final class Uc090PayerFakeStmt extends \PDOStatement {
        public function __construct(private Uc090PayerFakeDb $db){}
        public function execute(?array $params=null):bool{return true;}
        public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array{return [$this->db->choice];}
    }
    $count=0;
    $check=static function(bool $ok,string $label)use(&$count):void {
        if(!$ok)throw new \RuntimeException('UC090 '.$label);
        ++$count;
    };
    $reject=static function(callable $job,string $label)use($check):void {
        try {$job();} catch (\DomainException|\LogicException|\RuntimeException $e) {$check(true,$label);return;}
        throw new \RuntimeException('Expected rejection '.$label);
    };
    $db=new Uc090PayerFakeDb();
    $case='UC090-CASE-EXAMPLE';$invoice='11111111-1111-4111-8111-111111111111';
    $hash=str_repeat('b',64);$payer='verified-receipt-abcd';
    $source=new LateDiscountPostFiscalReconciliation();
    $source->value=['case_id'=>$case,'status'=>'POST_FISCAL_RECONCILED',
        'reconciliation_complete'=>true,'payer_ownership_verified'=>true,
        'financial_effect_authorized'=>false,'available_surplus_cents'=>2000,
        'payer_party_key'=>$payer,'source_ref'=>'UC090.POSTFISCAL.REF','source_fingerprint'=>$hash];
    $db->choice=['CASE_ID'=>$case,'SOURCE_REF'=>'UC090.POSTFISCAL.REF',
        'PAYER_PARTY_KEY'=>$payer,'SOURCE_FINGERPRINT'=>$hash,
        'AVAILABLE_SURPLUS_CENTS'=>'2000','STATUS'=>'AWAITING_CHOICE'];
    $principal=['actor_id'=>'PAYER-12345','authenticated'=>true,'principal_type'=>'PERSON'];
    $reader=static function(\PDO $db,array $request):array {
        return $request+['verified'=>true,'authenticated_principal_id'=>$request['actor_id'],
            'principal_authorized_for_payer'=>true];
    };
    $app=new LateDiscountVerifiedPayerChoiceApplication($db,$source,$reader);
    $result=$app->record($case,$invoice,'REQ-123456',$principal,'CREDIT_BALANCE');
    $check($result['status']==='CHOICE_RECORDED_PENDING_SETTLEMENT','verified selection recorded');
    $check($result['financial_effect_authorized']===false,'no money authorized');
    $check($result['notification_dispatched']===false,'no email sent');
    $check($db->commits===1,'one commit');
    $reject(fn()=>$app->record($case,$invoice,'REQ-123456',$principal,'OTHER'),'unknown selection');
    $reject(fn()=>$app->record($case,$invoice,'REQ-123456',['actor_id'=>'PAYER-12345',
        'authenticated'=>false,'principal_type'=>'PERSON'],'REFUND'),'unauthenticated principal');
    $reject(fn()=>$app->record($case,$invoice,'REQ-123456',['actor_id'=>'PAYER-12345',
        'authenticated'=>true,'principal_type'=>'ADMIN'],'REFUND'),'staff cannot impersonate payer');
    $source->value['payer_ownership_verified']=false;
    $reject(fn()=>$app->record($case,$invoice,'REQ-123456',$principal,'REFUND'),'no proved bank owner');
    $source->value['payer_ownership_verified']=true;
    $source->value['available_surplus_cents']=0;
    $reject(fn()=>$app->record($case,$invoice,'REQ-123456',$principal,'REFUND'),'no surplus');
    $source->value['available_surplus_cents']=2000;
    $noConsent=new LateDiscountVerifiedPayerChoiceApplication($db,$source,
        static fn(\PDO $db,array $ctx):array=>$ctx+['verified'=>true,'authenticated_principal_id'=>'other',
            'principal_authorized_for_payer'=>true]);
    $reject(fn()=>$noConsent->record($case,$invoice,'REQ-123456',$principal,'REFUND'),
        'consent another actor denied');
    $check($db->rollbacks>=3,'failures rolled back');
    $db->failCommit=true;
    $reject(fn()=>$app->record($case,$invoice,'REQ-123456',$principal,'CREDIT_BALANCE'),
        'unknown commit not success');
    $db->failCommit=false;
    $check($db->inTransaction()===false,'unknown commit cleaned up transaction');
    echo "$count PASS / 0 FAIL\n";
}
