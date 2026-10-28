<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository {
    final class EnrollmentPaymentFlowLockRepository {
        public function lockInscription(\PDO $db,int $id):void {
            if ($id!==42) throw new \DomainException('Bad enrollment lock');
            ++$GLOBALS['uc090_readiness_count']['locks'];
        }
    }
}
namespace Prisma\Sif\Service {
    final class DiscountEvidencePrivateStorage {
        public function verifyPrivate(string $ref,string $hash,int $size):array {
            ++$GLOBALS['uc090_readiness_count']['bytes'];
            return ['storage_ref'=>$ref,'content_hash'=>$hash,'size_bytes'=>$size,'mime_type'=>'image/png'];
        }
    }
    final class LateDiscountPostpaymentRequestEvidenceReader {
        public function inspect(\PDO $db,string $request,int $id,string $payment):array {
            ++$GLOBALS['uc090_readiness_count']['intake'];
            return ['request_id'=>$request,'id_insc'=>$id,'uuid_payment'=>$payment];
        }
    }
    final class LateDiscountPostpaymentCaseAccess {
        public function __construct(private array $roles) {}
        public function allowed(\PDO $db,string $actor,array $roles,array $intake):bool {
            ++$GLOBALS['uc090_readiness_count']['authorization'];
            if ($actor!=='secretaria' || array_intersect($roles,$this->roles)===[]
                || $GLOBALS['uc090_readiness_stage']==='deny') {
                throw new \DomainException('Case access denied');
            }
            return true;
        }
    }
    final class LateDiscountPostpaymentRuleRegistryReader {
        public function inspect(\PDO $db,array $intake):array {
            ++$GLOBALS['uc090_readiness_count']['rule'];
            if ($GLOBALS['uc090_readiness_stage']==='rule') throw new \DomainException('Rule missing');
            if ($GLOBALS['uc090_readiness_stage']==='db') throw new \RuntimeException('DB unavailable');
            return ['rule_ref'=>'RULE1'];
        }
    }
    final class LateDiscountPostpaymentOriginalInvoiceQuoteReader {
        public function inspect(\PDO $db,array $intake):array {
            ++$GLOBALS['uc090_readiness_count']['fiscal'];
            if ($GLOBALS['uc090_readiness_stage']==='fiscal') throw new \DomainException('Mixed invoice');
            return ['before_net_cents'=>10000];
        }
    }
    final class LateDiscountPostpaymentApprovedPriceReader {
        public function inspect(\PDO $db,array $intake,array $rule,string $actor):array {
            ++$GLOBALS['uc090_readiness_count']['price'];
            if ($GLOBALS['uc090_readiness_stage']==='price') throw new \DomainException('Price missing');
            return ['after_net_cents'=>8000];
        }
    }
    final class LateDiscountPostpaymentReviewedProofReader {
        public function __construct(private \Closure $verifyPrivate) {}
        public function inspect(\PDO $db,array $intake,array $rule,array $price,string $actor):array {
            ++$GLOBALS['uc090_readiness_count']['proof'];
            if ($GLOBALS['uc090_readiness_stage']==='proof') throw new \DomainException('Review missing');
            ($this->verifyPrivate)('discount-evidence/a.bin',str_repeat('a',64),42);
            return ['review_verified'=>true];
        }
    }
}
namespace {
    require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentApprovalReadinessService.php';
    $GLOBALS['uc090_readiness_count']=array_fill_keys(['locks','intake','authorization','rule','fiscal','price','proof','bytes'],0);
    $GLOBALS['uc090_readiness_stage']='none';
    final class Uc090ReadyPDO extends \PDO {
        public bool $active=true;
        public function __construct() {}
        public function inTransaction():bool{return $this->active;}
    }
    $db=new Uc090ReadyPDO();
    $service=new \Prisma\Sif\Service\LateDiscountPostpaymentApprovalReadinessService(
        ['UC090_APPROVER'],new \Prisma\Sif\Service\DiscountEvidencePrivateStorage()
    );
    $actor=['actor_id'=>'secretaria','roles'=>['UC090_APPROVER']];
    $req='44444444-4444-4444-8444-444444444444';
    $payment='11111111-1111-4111-8111-111111111111';
    $pass=0;
    $ok=static function(bool $condition,string $label)use(&$pass):void{
        if(!$condition)throw new \RuntimeException('UC090 readiness test FAIL '.$label);
        ++$pass;
    };
    $reject=static function(callable $run,string $label)use($ok):void{
        try{$run();}catch(\DomainException|\LogicException $e){$ok(true,$label);return;}
        throw new \RuntimeException('Expected UC090 denial '.$label);
    };
    $run=static fn()=>$service->inspect($db,$actor,$req,42,$payment);
    foreach(['rule'=>'RULE_REVIEW_REQUIRED','fiscal'=>'FISCAL_SOURCE_REVIEW_REQUIRED',
        'price'=>'PRICE_REVIEW_REQUIRED','proof'=>'PRIVATE_EVIDENCE_REVIEW_REQUIRED',
        'none'=>'SOURCES_VERIFIED_NOT_GRANTED'] as $stage=>$status){
        $GLOBALS['uc090_readiness_stage']=$stage;
        $result=$run();
        $ok($result['status']===$status,'step '.$stage);
        $ok($result['commercial_grant_recorded']===false
            && $result['fiscal_effect_authorized']===false
            && $result['financial_effect_authorized']===false,'no authority '.$stage);
        $ok(!isset($result['before_net_cents']) && !isset($result['evidence_ref']), 'no sensitive output '.$stage);
    }
    $GLOBALS['uc090_readiness_stage']='deny';
    $before=$GLOBALS['uc090_readiness_count']['rule'];
    $reject($run,'no case grant cannot inspect readiness');
    $ok($GLOBALS['uc090_readiness_count']['rule']===$before,'no rule access before live grant');
    $GLOBALS['uc090_readiness_stage']='db';
    try{$run();throw new \RuntimeException('Expected DB exception');}
    catch(\RuntimeException $e){$ok($e->getMessage()==='DB unavailable','infrastructure faults not hidden');}
    $GLOBALS['uc090_readiness_stage']='none';
    $db->active=false;
    $reject($run,'SIF transaction mandatory');
    $db->active=true;
    $reject(fn()=>$service->inspect($db,['actor_id'=>'unknown','roles'=>[]],$req,42,$payment),
        'no anonymous actor');
    $ok($GLOBALS['uc090_readiness_count']['bytes']>=1,'physical proof verifier reached');
    echo "$pass PASS / 0 FAIL\n";
}
