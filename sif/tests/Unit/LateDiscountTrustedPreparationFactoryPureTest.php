<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    final class DiscountEvidencePrivateStorage {}
    final class LateDiscountPostpaymentPriceAuthorizationJournal {
        public function __construct(private array $priceRoles) {}
        public function readForPreparation(\PDO $db,array $intake,array $rule,array $original,string $actor):array {
            if($this->priceRoles!==['PRICING_ROLE'] || $actor!=='secretaria')
                throw new \DomainException('Unknown price authorizer');
            return ['origin'=>'AUTHORIZED_CASE_PRICE_DECISION','after_net_cents'=>8000];
        }
    }
    final class LateDiscountPostpaymentEvidencePreparationService {
        public function __construct(
            public array $reviewer, public array $roles,
            public \Closure $price, public \Closure $proof,
            public DiscountEvidencePrivateStorage $storage
        ) {}
    }
}
namespace {
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentTrustedPreparationFactory.php';

use Prisma\Sif\Service\DiscountEvidencePrivateStorage;
use Prisma\Sif\Service\LateDiscountPostpaymentTrustedPreparationFactory;

final class TestPDO extends PDO { public function __construct() {} }
$pass=0;
$check=static function(bool $test,string $label)use(&$pass):void{
    if(!$test)throw new RuntimeException('UC090 preparation factory '.$label);
    ++$pass;
};
$deny=static function(callable $fn,string $label)use($check):void {
    try{$fn();}catch(DomainException $e){$check(true,$label);return;}
    throw new RuntimeException('Expected rejection: '.$label);
};
$actor=['actor_id'=>'secretaria','roles'=>['APPROVER']];
$proof=static fn(PDO $db,array $intake,array $rule,array $price,string $actor):array=>['origin'=>'REVIEWED_PRIVATE_DOCUMENT'];
$service=LateDiscountPostpaymentTrustedPreparationFactory::make(
    $actor,['APPROVER'],['PRICING_ROLE'],$proof,new DiscountEvidencePrivateStorage());
$check($service->reviewer===$actor,'authenticated reviewer preserved');
$check($service->roles===['APPROVER'],'explicit approval roles preserved');
$price=($service->price)(new TestPDO(),[],[],[],'secretaria');
$check(($price['origin']??null)==='AUTHORIZED_CASE_PRICE_DECISION','price comes from historical journal');
$check(($price['after_net_cents']??null)===8000,'no browser price inserted');
$review=($service->proof)(new TestPDO(),[],[],[],'secretaria');
$check(($review['origin']??null)==='REVIEWED_PRIVATE_DOCUMENT','proof is separate callback');
$deny(fn()=>LateDiscountPostpaymentTrustedPreparationFactory::make(
    ['roles'=>['APPROVER']],['APPROVER'],['PRICING_ROLE'],$proof,new DiscountEvidencePrivateStorage()),'missing HMAC actor');
$deny(fn()=>LateDiscountPostpaymentTrustedPreparationFactory::make(
    $actor,[],['PRICING_ROLE'],$proof,new DiscountEvidencePrivateStorage()),'missing approval role policy');
$deny(fn()=>LateDiscountPostpaymentTrustedPreparationFactory::make(
    $actor,['APPROVER'],[],$proof,new DiscountEvidencePrivateStorage()),'missing price role policy');
$check($pass===8,'all cases');
echo "$pass PASS / 0 FAIL\n";
}
