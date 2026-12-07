<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    final class LateDiscountCommercialPayerEvidenceReader {
        public function inspect(\PDO $db,string $payment,string $operation):array {
            ++$GLOBALS['uc090_owner_reader_calls'];
            if ($operation!==$GLOBALS['uc090_operation']) throw new \DomainException('Operation not frozen');
            return $GLOBALS['uc090_owner_evidence'];
        }
    }
}
namespace {
require_once __DIR__.'/../../src/Service/LateDiscountChargeDeclaredPayerSource.php';
use Prisma\Sif\Service\LateDiscountChargeDeclaredPayerSource;

final class UC090DeclaredPDO extends PDO {
    public bool $active=true;
    public array $charge=[];
    public array $intent=[];
    public int $queries=0;
    public function __construct() {}
    public function inTransaction():bool{return $this->active;}
    public function prepare(string $query,array $options=[]):PDOStatement|false {
        return new UC090DeclaredStmt($this,$query);
    }
}
final class UC090DeclaredStmt extends PDOStatement {
    private array $rows=[];
    public function __construct(private UC090DeclaredPDO $db,private string $sql){}
    public function execute(?array $params=null):bool {
        ++$this->db->queries;
        $this->rows=[];
        if (str_contains($this->sql,'FROM payment_transaction')){
            if (($params[0]??null)===$this->db->charge['UUID_PAYMENT'])
                $this->rows=[$this->db->charge];
        }elseif (str_contains($this->sql,'FROM redsys_payment_intent')){
            if (($params[0]??null)===($this->db->intent['DS_ORDER']??null))
                $this->rows=[$this->db->intent];
        }elseif (str_contains($this->sql,'FROM commercial_operation')){
            throw new RuntimeException('Unsafe mutable operation shortcut used');
        }else throw new RuntimeException('Unexpected query');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return $this->rows;}
}
$pass=0;
$ok=static function(bool $v,string $m)use(&$pass):void{if(!$v)throw new RuntimeException('UC090 payer source '.$m);++$pass;};
$reject=static function(callable $run,string $m)use($ok):void{
    try{$run();}catch(DomainException|LogicException $e){$ok(true,$m);return;}
    throw new RuntimeException('Expected rejection '.$m);
};
$payment='11111111-1111-4111-8111-111111111111';
$operation='22222222-2222-4222-8222-222222222222';
$GLOBALS['uc090_operation']=$operation;$GLOBALS['uc090_owner_reader_calls']=0;
$db=new UC090DeclaredPDO();
$db->charge=['UUID_PAYMENT'=>$payment,'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED','DS_ORDER'=>'1234567890'];
$db->intent=['DS_ORDER'=>'1234567890','SNAPSHOT_JSON'=>json_encode(['operation'=>['uuid'=>$operation]])];
$GLOBALS['uc090_owner_evidence']=[
  'status'=>'DECLARED_PAYER_FOUND_BANK_IDENTITY_UNVERIFIED',
  'uuid_payment'=>$payment,'uuid_operation'=>$operation,
  'bank_payer_verified'=>false,'financial_effect_authorized'=>false,
  'declared_payer_party_key'=>'company-42',
  'snapshot_fingerprint'=>str_repeat('a',64),
];
$reader=new LateDiscountChargeDeclaredPayerSource();
$run=static fn()=>$reader->inspect($db,$payment);
$out=$run();
$ok($out['party_key']==='company-42','declared company payer');
$ok($out['origin']==='PAY_CHECKOUT_DECLARED','origin only frozen intent');
$ok($out['bank_payer_verified']===false,'declared is not bank owner');
$ok($out['payer_consent_verified']===false && $out['financial_effect_authorized']===false,'no financial entitlement');
$ok($out['uuid_operation']===$operation,'frozen operation bound to DS_ORDER');
$ok($GLOBALS['uc090_owner_reader_calls']===1,'canonical payer reader reused');
$saved=$db->charge;$db->charge['ESTAT']='PENDING';
$reject($run,'unconfirmed charge');$db->charge=$saved;
$db->charge['TIPUS_MOVIMENT']='REFUND';
$reject($run,'refund is not an original charge');$db->charge=$saved;
$db->charge['DS_ORDER']='';
$reject($run,'manual payer cannot be inferred from mutable commercial operation');$db->charge=$saved;
$db->charge['DS_ORDER']='123+INVALID';
$reject($run,'invalid frozen order denied');$db->charge=$saved;
$savedIntent=$db->intent;$db->intent=[];
$reject($run,'missing intent');$db->intent=$savedIntent;
$db->intent['SNAPSHOT_JSON']='{}';
$reject($run,'missing frozen operation');$db->intent=$savedIntent;
$db->intent['SNAPSHOT_JSON']='broken JSON';
$reject($run,'corrupt frozen intent');$db->intent=$savedIntent;
$originalEvidence=$GLOBALS['uc090_owner_evidence'];
$GLOBALS['uc090_owner_evidence']['status']='COMMERCIAL_PAYER_REVIEW';
$reject($run,'unverified declared party');$GLOBALS['uc090_owner_evidence']=$originalEvidence;
$GLOBALS['uc090_owner_evidence']['bank_payer_verified']=true;
$reject($run,'claimed bank proof cannot come from commercial reader');$GLOBALS['uc090_owner_evidence']=$originalEvidence;
$GLOBALS['uc090_owner_evidence']['declared_payer_party_key']='';
$reject($run,'empty payer key');$GLOBALS['uc090_owner_evidence']=$originalEvidence;
$GLOBALS['uc090_owner_evidence']['uuid_operation']='33333333-3333-4333-8333-333333333333';
$reject($run,'source operation mismatch');$GLOBALS['uc090_owner_evidence']=$originalEvidence;
$db->active=false;
$reject($run,'caller transaction mandatory');
$ok($pass===18,'all SIF receipt identity checks');
echo "$pass PASS / 0 FAIL\n";
}
