<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    // A fake-only source isolates factory wiring. Production uses the real
    // LateDiscountPostpaymentRequestEvidenceReader under SIF row locks.
    final class LateDiscountPostpaymentRequestEvidenceReader {
        public function inspect(\PDO $db,string $request,int $id,string $payment):array {
            $source=$GLOBALS['uc090Intake'];
            if ($source['request_id']!==$request || $source['id_insc']!==$id
                || $source['uuid_payment']!==$payment)throw new \DomainException('Fake intake mismatch');
            return $source;
        }
    }
}
namespace {
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentCommercialDecisionPolicy.php';
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentVerifiedDecisionReader.php';
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentCaseAccess.php';
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentRuleRegistryReader.php';
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentApprovalSourceFactory.php';

use Prisma\Sif\Service\LateDiscountPostpaymentApprovalSourceFactory;

final class Uc090FactoryPDO extends PDO {
    public bool $active=true;
    public array $case=[];
    public array $grant=[];
    public array $rule=[];
    public function __construct() {}
    public function inTransaction():bool{return $this->active;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        return new Uc090FactoryStmt($this,$query);
    }
}
final class Uc090FactoryStmt extends PDOStatement {
    private array $rows=[];
    public function __construct(private Uc090FactoryPDO $db,private string $sql){}
    public function execute(?array $params=null):bool {
        $this->rows=[];
        if (str_contains($this->sql,'FROM uc090_postpayment_request')) {
            $this->rows=$this->db->case===[]?[]:[$this->db->case];
        } elseif(str_contains($this->sql,'FROM uc090_postpayment_reviewer_grant')) {
            $this->rows=$this->db->grant===[]?[]:[$this->db->grant];
        } elseif(str_contains($this->sql,'FROM uc090_postpayment_rule_registry')) {
            $this->rows=$this->db->rule===[]?[]:[$this->db->rule];
        } else throw new RuntimeException('Unexpected SQL');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
}
$pass=0;
$check=static function(bool $true,string $message)use(&$pass):void{
    if(!$true)throw new RuntimeException('UC090 factory FAIL: '.$message);
    ++$pass;
};
$reject=static function(callable $run,string $message)use($check):void{
    try{$run();}catch(DomainException|InvalidArgumentException|LogicException $e){$check(true,$message);return;}
    throw new RuntimeException('UC090 factory expected failure: '.$message);
};
$req='44444444-4444-4444-8444-444444444444';
$payment='11111111-1111-4111-8111-111111111111';
$source='UC090.REQUEST.'.hash('sha256','42|5');
$hash=str_repeat('a',64);
$quoteHash=str_repeat('b',64);
$GLOBALS['uc090Intake']=[
    'status'=>'PENDING_COMMERCIAL_REVIEW','request_id'=>$req,
    'id_insc'=>42,'idpag'=>27,'uuid_payment'=>$payment,
    'requested_discount_type'=>5,'source_ref'=>$source,
    'source_fingerprint'=>$hash,'commercial_approval_granted'=>false,
    'financial_effect_authorized'=>false,'frozen_payment_cents'=>10000,
    'snapshot'=>['charge_at'=>'2026-10-26 12:00:00',
        'id_insc'=>42,'uuid_payment'=>$payment,'requested_discount_type'=>5],
];
$db=new Uc090FactoryPDO();
$db->case=['REQUEST_ID'=>$req,'SOURCE_REF'=>$source,'SOURCE_HASH'=>$hash,
    'ID_INSC'=>'42','UUID_PAYMENT'=>$payment,'REQUESTED_DISCOUNT_TYPE'=>'5','STATUS'=>'PENDING_COMMERCIAL_REVIEW'];
$db->grant=['REQUEST_ID'=>$req,'ACTOR_ID'=>'secretaria-A','ACTION_CODE'=>'UC090_APPROVE_POSTPAY',
    'GRANTED_BY'=>'director','EXPIRES_AT'=>'2027-12-01 00:00:00'];
$db->rule=['DISCOUNT_TYPE'=>'5','RULE_REF'=>'DOC-RULE-5','RULE_VERSION'=>'v2',
    'VALID_FROM'=>'2026-01-01 00:00:00','VALID_TO'=>'2027-12-31 23:59:59',
    'MAX_RETROACTIVE_DAYS'=>'45','ALLOWS_STACKING'=>'0',
    'APPROVED_BY'=>'director','APPROVED_AT'=>'2026-09-01 00:00:00','STATUS'=>'APPROVED'];
$quoted=0;$proofed=0;
$quote=static function(PDO $db,array $intake,array $rule)use(&$quoted,$hash,$quoteHash,$payment):array {
    ++$quoted;
    return [
        'origin'=>'LOCKED_PRICING_AUTHORITY','confirmed'=>true,'currency'=>'EUR',
        'id_insc'=>42,'uuid_payment'=>$payment,'intake_source_hash'=>$hash,
        'rule_ref'=>'DOC-RULE-5','rule_version'=>'v2',
        'before_net_cents'=>10000,'after_net_cents'=>8000,
        'line_ref'=>'INSCRIPCIO-42-L1','original_quote_hash'=>$quoteHash,
        'applied_discount_codes'=>[],'stacking_compatibility_verified'=>true,
    ];
};
$proof=static function(PDO $db,array $intake,array $rule,array $quote)use(&$proofed,$req,$quoteHash):array{
    ++$proofed;
    return [
        'origin'=>'VERIFIED_PRIVATE_REVIEW','request_id'=>$req,'id_insc'=>42,
        'discount_type'=>5,'rule_ref'=>'DOC-RULE-5','rule_version'=>'v2',
        'original_quote_hash'=>$quoteHash,'reviewer_id'=>'secretaria-A',
        'reason_code'=>'PROVA_DOCUMENTAL','evidence_ref'=>'discount-evidence/receipt-id.bin',
        'evidence_hash'=>str_repeat('d',64),'eligibility_verified'=>true,
        'retroactivity_verified'=>true,'subject_verified'=>true,
    ];
};
$reviewer=['actor_id'=>'secretaria-A','roles'=>['SECRETARIA_APPROVER']];
$sourceReader=LateDiscountPostpaymentApprovalSourceFactory::make(
    $req,$reviewer,['SECRETARIA_APPROVER'],$quote,$proof
);
$call=static fn()=> $sourceReader($db,'UC090-APPROVAL-0001','UC090-APPROVAL-REQUEST-1',$source,42,$payment);
$result=$call();
$check($result['commercial_permission_verified']===true,'grant authorized by locked row');
$check($result['rule_ref']==='DOC-RULE-5','approved rule registry applied');
$check($result['after_net_cents']===8000,'trusted frozen quote applied');
$check($quoted===1 && $proofed===1,'private sources read after grant');
$saved=$db->grant;$db->grant=[];
$reject($call,'missing reviewer grant denied');
$check($quoted===1 && $proofed===1,'no private quote/proof on denied grant');
$db->grant=$saved;
$savedRule=$db->rule;$db->rule=[];
$reject($call,'missing approved rule denied');
$check($quoted===1 && $proofed===1,'no price without approved rule');
$db->rule=$savedRule;
$db->active=false;
$reject($call,'SIF transaction required');
$db->active=true;
$reject(fn()=>LateDiscountPostpaymentApprovalSourceFactory::make(
    $req,$reviewer,[],$quote,$proof),'no default approver roles');
$check($pass===10,'all factory assertions');
echo "$pass PASS / 0 FAIL\n";
}
