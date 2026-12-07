<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository {
    final class EnrollmentPaymentFlowLockRepository {
        public function lockInscription(\PDO $db,int $id):void {
            if(!$db->inTransaction() || $id!==42)throw new \LogicException('Invalid grant flow lock');
            ++$GLOBALS['uc090_preflight_calls']['lock'];
        }
    }
}
namespace Prisma\Sif\Service {
    final class DiscountEvidencePrivateStorage {}
    final class LateDiscountPostpaymentRequestEvidenceReader {
        public function inspect(\PDO $db,string $request,int $id,string $payment):array {
            ++$GLOBALS['uc090_preflight_calls']['intake'];
            return $GLOBALS['uc090_preflight_intake'];
        }
    }
    final class LateDiscountPostpaymentCaseAccess {
        public function __construct(private array $roles,private string $code) {}
        public function allowed(\PDO $db,string $who,array $roles,array $intake):bool {
            ++$GLOBALS['uc090_preflight_calls']['grant'];
            if($this->code!=='UC090_APPROVE_POSTPAY'||$who!=='secretaria'
                || !in_array('APPROVER',$roles,true) || $GLOBALS['uc090_preflight_deny']) {
                throw new \DomainException('Missing commercial grant');
            }
            return true;
        }
    }
    final class LateDiscountPostpaymentRuleRegistryReader {
        public function inspect(\PDO $db,array $i):array {return $GLOBALS['uc090_preflight_rule'];}
    }
    final class LateDiscountPostpaymentOriginalInvoiceQuoteReader {
        public function inspect(\PDO $db,array $i):array {return $GLOBALS['uc090_preflight_original'];}
    }
    final class LateDiscountPostpaymentPriceAuthorizationJournal {
        public function __construct(private array $roles) {}
        public function readForPreparation(\PDO $db,array $intake,array $rule,array $original,string $who):array {
            ++$GLOBALS['uc090_preflight_calls']['price'];
            return $GLOBALS['uc090_preflight_price'];
        }
    }
    final class LateDiscountPostpaymentApprovedPriceReader {
        public static function digest(array $a):string {
            return hash('sha256', json_encode($a,JSON_THROW_ON_ERROR));
        }
    }
    final class LateDiscountPostpaymentProofCaseJournal {
        public function __construct(private DiscountEvidencePrivateStorage $storage,
            private array $attach,private array $review,
            private LateDiscountPostpaymentPriceAuthorizationJournal $price) {}
        public function readForPreparation(\PDO $db,array $intake,array $rule,array $binding,
            string $who,array $roles):array {
            ++$GLOBALS['uc090_preflight_calls']['proof'];
            if ($this->attach!==['ATTACH']||$this->review!==['REVIEW']
                || $who!=='secretaria')throw new \DomainException('Wrong documentary rights');
            return $GLOBALS['uc090_preflight_proof'] + [
                'approved_price_hash'=>LateDiscountPostpaymentApprovedPriceReader::digest($binding)
            ];
        }
    }
}
namespace {
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentDocumentaryGrantPreflight.php';
use Prisma\Sif\Service\LateDiscountPostpaymentDocumentaryGrantPreflight as Preflight;
use Prisma\Sif\Service\DiscountEvidencePrivateStorage;
final class Uc090PreviewPDO extends \PDO {
    public bool $active=true;
    public function __construct() {}
    public function inTransaction():bool{return $this->active;}
}
$req='44444444-4444-4444-8444-444444444444';
$payment='11111111-1111-4111-8111-111111111111';
$GLOBALS['uc090_preflight_calls']=['lock'=>0,'intake'=>0,'grant'=>0,'price'=>0,'proof'=>0];
$GLOBALS['uc090_preflight_deny']=false;
$GLOBALS['uc090_preflight_intake']=[
    'request_id'=>$req,'id_insc'=>42,'uuid_payment'=>$payment,
    'source_fingerprint'=>str_repeat('a',64),'requested_discount_type'=>5
];
$GLOBALS['uc090_preflight_rule']=[
    'rule_ref'=>'RULE_5','rule_version'=>'v1','allows_stacking'=>true
];
$GLOBALS['uc090_preflight_original']=[
    'before_net_cents'=>10000,'original_quote_hash'=>str_repeat('b',64)
];
$GLOBALS['uc090_preflight_price']=[
    'origin'=>'AUTHORIZED_CASE_PRICE_DECISION',
    'after_net_cents'=>8000,'original_quote_hash'=>str_repeat('b',64),
    'intake_source_hash'=>str_repeat('a',64), 'approved_at'=>'2026-10-26 14:00:00'
];
$GLOBALS['uc090_preflight_proof']=[
    'origin'=>'AUTHORIZED_PRIVATE_CASE_REVIEW',
    'eligibility_confirmed'=>true,'retroactivity_confirmed'=>true,
    'subject_confirmed'=>true,'fiscal_effect_authorized'=>false,
    'financial_effect_authorized'=>false
];
$db=new Uc090PreviewPDO();
$actor=['actor_id'=>'secretaria','roles'=>['APPROVER','REVIEW']];
$preflight=new Preflight(new DiscountEvidencePrivateStorage(),['APPROVER'],['PRICING'],['ATTACH'],['REVIEW']);
$pass=0;
$ok=static function(bool $x,string $what)use(&$pass):void{
    if(!$x)throw new RuntimeException('UC090 documentary preflight '.$what);++$pass;
};
$reject=static function(callable $fn,string $what)use($ok):void{
    try{$fn();}catch(\LogicException|\DomainException $e){$ok(true,$what);return;}
    throw new RuntimeException('Expected preview denial '.$what);
};
$run=static fn()=>$preflight->inspect($db,$actor,$req,42,$payment);
$result=$run();
$ok($result['status']==='COMMERCIAL_PREVIEW_REVIEW_ONLY','not a commercial grant');
$ok($result['before_net_cents']===10000 && $result['after_net_cents']===8000,'exact source amounts');
$ok($result['candidate_reduction_cents']===2000,'exact candidate only');
$ok($result['private_review_verified']===true,'real proof reader consulted');
$ok($result['fiscal_effect_authorized']===false && $result['financial_effect_authorized']===false,'no fiscal or money effects');
$ok($GLOBALS['uc090_preflight_calls']['lock']===1,'lock before other sources');
$ok($GLOBALS['uc090_preflight_calls']['grant']===1,'live grant before pricing/proof');
$GLOBALS['uc090_preflight_deny']=true;
$previous=$GLOBALS['uc090_preflight_calls']['price'];
$reject($run,'commercial grant denied');
$ok($GLOBALS['uc090_preflight_calls']['price']===$previous,'no price read when grant missing');
$GLOBALS['uc090_preflight_deny']=false;
$old=$GLOBALS['uc090_preflight_rule'];$GLOBALS['uc090_preflight_rule']['allows_stacking']=false;
$reject($run,'no proof of historic stacking');$GLOBALS['uc090_preflight_rule']=$old;
$old=$GLOBALS['uc090_preflight_price'];$GLOBALS['uc090_preflight_price']['after_net_cents']=10000;
$reject($run,'not a price reduction');$GLOBALS['uc090_preflight_price']=$old;
$old=$GLOBALS['uc090_preflight_price'];$GLOBALS['uc090_preflight_price']['original_quote_hash']=str_repeat('0',64);
$reject($run,'wrong frozen F1');$GLOBALS['uc090_preflight_price']=$old;
$old=$GLOBALS['uc090_preflight_proof'];$GLOBALS['uc090_preflight_proof']['subject_confirmed']=false;
$reject($run,'reviewed subject not approved');$GLOBALS['uc090_preflight_proof']=$old;
$old=$GLOBALS['uc090_preflight_proof'];$GLOBALS['uc090_preflight_proof']['financial_effect_authorized']=true;
$reject($run,'forged money authority');$GLOBALS['uc090_preflight_proof']=$old;
$db->active=false;
$reject($run,'transaction mandatory');$db->active=true;
$reject(fn()=>new Preflight(new DiscountEvidencePrivateStorage(),[],['PRICING'],['ATTACH'],['REVIEW']),'no default case approval roles');
$ok($pass===16,'all preview contracts');
echo "$pass PASS / 0 FAIL\n";
}
