<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    final class DiscountEvidencePrivateStorage {}
    final class LateDiscountPostpaymentPriceAuthorizationJournal {
        public function __construct(private array $roles) {}
        public function readForPreparation(\PDO $db,array $intake,array $rule,array $original,string $actor):array {
            if ($this->roles!==['PRICING_ROLE'] || $actor!=='reviewer')
                throw new \DomainException('Unexpected price actor');
            return ['origin'=>'AUTHORIZED_CASE_PRICE_DECISION','after_net_cents'=>8000];
        }
    }
    final class LateDiscountPostpaymentProofCaseJournal {
        public function __construct(private DiscountEvidencePrivateStorage $storage,
            private array $attach,private array $review,
            private LateDiscountPostpaymentPriceAuthorizationJournal $price) {}
        public function readForPreparation(\PDO $db,array $intake,array $rule,array $price,
            string $actor,array $roles):array {
            if ($this->attach!==['ATTACH_ROLE'] || $this->review!==['REVIEW_ROLE']
                || $roles!==['REVIEW_ROLE','APPROVAL_ROLE'] || $actor!=='reviewer')
                throw new \DomainException('Signed review roles not forwarded correctly');
            return ['origin'=>'AUTHORIZED_PRIVATE_CASE_REVIEW','eligibility_confirmed'=>true];
        }
    }
    final class LateDiscountPostpaymentEvidencePreparationService {
        public function __construct(public array $identity,public array $roles,
            public \Closure $price,public \Closure $proof,
            public DiscountEvidencePrivateStorage $storage) {}
    }
}
namespace {
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentTrustedPreparationFactory.php';
use Prisma\Sif\Service\LateDiscountPostpaymentTrustedPreparationFactory;
use Prisma\Sif\Service\DiscountEvidencePrivateStorage;
final class TestPDO extends \PDO {public function __construct(){}}
$pass=0;
$ok=static function(bool $valid,string $name)use(&$pass):void{
    if(!$valid)throw new \RuntimeException('UC090 stored review factory '.$name);++$pass;
};
$reject=static function(callable $fn,string $name)use($ok):void {
    try{$fn();}catch(\DomainException $e){$ok(true,$name);return;}
    throw new \RuntimeException('Expected denial '.$name);
};
$actor=['actor_id'=>'reviewer','roles'=>['REVIEW_ROLE','APPROVAL_ROLE']];
$storage=new DiscountEvidencePrivateStorage();
$created=LateDiscountPostpaymentTrustedPreparationFactory::withStoredHumanReview(
    $actor,['APPROVAL_ROLE'],['PRICING_ROLE'],['ATTACH_ROLE'],['REVIEW_ROLE'],$storage);
$ok($created->identity===$actor,'signed reviewer preserved');
$ok($created->roles===['APPROVAL_ROLE'],'grant policy preserved');
$ok($created->storage===$storage,'same canonical private storage shared');
$reader=($created->price)(new TestPDO(),[],[],[],'reviewer');
$ok($reader['after_net_cents']===8000,'price from authorized journal');
$proof=($created->proof)(new TestPDO(),[],[],[],'reviewer');
$ok($proof['origin']==='AUTHORIZED_PRIVATE_CASE_REVIEW','review from persisted human journal');
$reject(fn()=>LateDiscountPostpaymentTrustedPreparationFactory::withStoredHumanReview(
    ['actor_id'=>'reviewer','roles'=>[]],['APPROVAL_ROLE'],['PRICING_ROLE'],[],['REVIEW_ROLE'],$storage),
    'no attach permission policy');
$reject(fn()=>LateDiscountPostpaymentTrustedPreparationFactory::withStoredHumanReview(
    ['actor_id'=>'reviewer','roles'=>[]],['APPROVAL_ROLE'],['PRICING_ROLE'],['ATTACH_ROLE'],[],$storage),
    'no review permission policy');
$reject(fn()=>LateDiscountPostpaymentTrustedPreparationFactory::withStoredHumanReview(
    ['actor_id'=>'reviewer','roles'=>'UNTRUSTED'],['APPROVAL_ROLE'],['PRICING_ROLE'],
    ['ATTACH_ROLE'],['REVIEW_ROLE'],$storage),'signed role list required');
$ok($pass===8,'all stored review composition cases');
echo "$pass PASS / 0 FAIL\n";
}
