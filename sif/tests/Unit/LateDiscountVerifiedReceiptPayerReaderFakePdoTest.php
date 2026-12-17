<?php

declare(strict_types=1);

namespace Prisma\Sif\Service {
    final class LateDiscountPaymentScopeReader {
        public function inspect(\PDO $db,string $payment):array {
            if($payment!==$GLOBALS['uc090_payment'])throw new \DomainException('Foreign CHARGE');
            return $GLOBALS['uc090_global'];
        }
    }
    final class LateDiscountChargeDeclaredPayerSource {
        public function inspect(\PDO $db,string $payment):array {
            ++$GLOBALS['uc090_commercial_reads'];
            return $GLOBALS['uc090_declared'];
        }
    }
    final class SharedReceiptVerifiedOwnerResolver {
        public function resolve(\PDO $db,array $route,array $coverage,bool $includeEvidenceSource=false):array {
            ++$GLOBALS['uc090_owner_reads'];
            if (($route['receipt_reference']??null)!=='RDS123456'
                ||($route['uuid_operation']??null)!==$GLOBALS['uc090_operation']
                ||($route['idpag']??null)!==27
                ||$coverage!==($includeEvidenceSource?[['id_insc'=>42]]:[['id_insc'=>42],['id_insc'=>43]])) {
                throw new \DomainException('Receipt ownership not bound to global group');
            }
            return $GLOBALS['uc090_verified'];
        }
    }
}
namespace Prisma\Sif\Repository {
    final class RedsysPaymentIntentRepository {
        public function findByDsOrder(\PDO $db,string $order,bool $lock=false):?array {
            if (!$lock || $order!=='RDS123456') throw new \LogicException('Unbound intent');
            return $GLOBALS['uc090_intent'];
        }
    }
}
namespace {
require_once __DIR__.'/../../src/Service/LateDiscountVerifiedReceiptPayerReader.php';
use Prisma\Sif\Service\LateDiscountVerifiedReceiptPayerReader;
final class UC090OwnerDb extends PDO {
    public bool $active=true;
    public array $payment=[];
    public function __construct(){}
    public function inTransaction():bool{return $this->active;}
    public function prepare(string $sql,array $options=[]):PDOStatement|false{return new UC090OwnerStmt($this,$sql);}
}
final class UC090OwnerStmt extends PDOStatement {
    public function __construct(private UC090OwnerDb $db,private string $sql){}
    public function execute(?array $args=null):bool{return str_contains($this->sql,'FROM payment_transaction');}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return [$this->db->payment];}
}
$pass=0;
$ok=static function(bool $yes,string $why)use(&$pass):void{
    if(!$yes)throw new RuntimeException('UC090 verified payer FAIL '.$why);++$pass;
};
$deny=static function(callable $job,string $why)use($ok):void{
    try{$job();}catch(DomainException|LogicException $e){$ok(true,$why);return;}
    throw new RuntimeException('Expected verified payer rejection '.$why);
};
$pay='11111111-1111-4111-8111-111111111111';
$operation='22222222-2222-4222-8222-222222222222';
$GLOBALS['uc090_payment']=$pay;
$GLOBALS['uc090_operation']=$operation;
$GLOBALS['uc090_owner_reads']=$GLOBALS['uc090_commercial_reads']=0;
$GLOBALS['uc090_global']=[
  'uuid_payment'=>$pay,'has_attribution_gaps'=>false,
  'has_unreviewed_allocation_type'=>false,'reversal_count'=>0,
  'idpag'=>27,'by_enrollment_recorded'=>[42=>5000,43=>5000],
];
$GLOBALS['uc090_declared']=[
 'uuid_operation'=>$operation,'uuid_payment'=>$pay,'bank_payer_verified'=>false,
];
$GLOBALS['uc090_verified']=[
 'payer'=>['type'=>'ENTITY','ref'=>'school-CIF-1234'],
 'owners'=>[42=>['type'=>'PERSON','ref'=>'student-42'],43=>['type'=>'PERSON','ref'=>'student-43']],
];
$db=new UC090OwnerDb();
$db->payment=['UUID_PAYMENT'=>$pay,'DS_ORDER'=>'RDS123456',
 'TIPUS_MOVIMENT'=>'CHARGE','ESTAT'=>'CONFIRMED'];
$service=new LateDiscountVerifiedReceiptPayerReader();
$run=static fn()=>$service->inspect($db,$pay,42);
$a=$run();
$ok($a['status']==='RECEIPT_PAYER_PROVIDER_OR_ACCOUNTING_VERIFIED','only independent certified provider/accounting evidence');
$ok($a['bank_payer_verified']===true,'provider/accounting payer proof is separate');
$ok($a['payer_type']==='ENTITY','company can be true external payer');
$ok(count($a['verified_enrollment_ids'])===2,'entire shared receipt scope verified');
$ok($a['fund_owner_for_inscription_verified']===true,'selected group enrollment owner known');
$ok(strlen($a['payer_party_key'])===81 && str_starts_with($a['payer_party_key'],'verified-receipt-'),'no raw CIF in public key');
$ok($a['payer_consent_verified']===false,'payer identity does not imply consent');
$ok($a['refund_execution_authorized']===false && $a['credit_creation_authorized']===false,'no money movement authorization');
$ok($GLOBALS['uc090_owner_reads']===1 && $GLOBALS['uc090_commercial_reads']===1,'both commercial and provider proofs checked');
$saved=$GLOBALS['uc090_global'];$GLOBALS['uc090_global']['has_attribution_gaps']=true;
$deny($run,'payment allocation with gaps cannot certify payer');$GLOBALS['uc090_global']=$saved;
$GLOBALS['uc090_global']['reversal_count']=1;
$deny($run,'reversed receipt cannot silently certify payer');$GLOBALS['uc090_global']=$saved;
$GLOBALS['uc090_global']['by_enrollment_recorded']=[43=>5000];
$deny($run,'foreign enrollment not in funded group');$GLOBALS['uc090_global']=$saved;
$savedCommercial=$GLOBALS['uc090_declared'];$GLOBALS['uc090_declared']['bank_payer_verified']=true;
$deny($run,'commercial actor cannot self-attest bank proof');$GLOBALS['uc090_declared']=$savedCommercial;
$savedProof=$GLOBALS['uc090_verified'];unset($GLOBALS['uc090_verified']['owners'][42]);
$deny($run,'missing enrollment owner in independent proof');$GLOBALS['uc090_verified']=$savedProof;
$GLOBALS['uc090_verified']['payer']['type']='UNKNOWN';
$deny($run,'untyped payer cannot own refund');$GLOBALS['uc090_verified']=$savedProof;
$savedPayment=$db->payment;$db->payment['DS_ORDER']='';
$deny($run,'manual receipt without verified DS_ORDER not accepted');$db->payment=$savedPayment;
$db->payment['ESTAT']='PENDING';
$deny($run,'pending payment not eligible');$db->payment=$savedPayment;
$db->active=false;
$deny($run,'transaction and locks required');
$ok($pass===18,'all third-party shared owner checks');
echo "$pass PASS / 0 FAIL\n";

$before=$pass;
$db->active=true;
putenv('SIF_ENV=development');
$GLOBALS['uc090_global']['by_enrollment_recorded']=[42=>10000];
$GLOBALS['uc090_global']['confirmed_charge_cents']=10000;
$GLOBALS['uc090_global']['invoice_allocated_cents']=10000;
$GLOBALS['uc090_global']['enrollment_attributed_cents']=10000;
$GLOBALS['uc090_global']['snapshot_fingerprint']=str_repeat('c',64);
$GLOBALS['uc090_verified']['owners']=[42=>['type'=>'PERSON','ref'=>'student-42',
    'evidence_source'=>'ACCOUNTING_APPROVED','evidence_ref'=>'accounting:42',
    'certificate_fingerprint'=>str_repeat('b',64)]];
$GLOBALS['uc090_intent']=['DS_ORDER'=>'RDS123456','SOURCE_TYPE'=>'CURS','SOURCE_ID'=>'42','IDPAG'=>'27'];
$individual=static fn()=>$service->inspect($db,$pay,42,true);
$r=$individual();
$ok($r['economic_owner']['owner_key']===hash('sha256','PERSON|student-42'),'owner comes from certified OWNER not PAYER');
$ok($r['economic_owner']['owner_key']!==substr($r['payer_party_key'],strlen('verified-receipt-')),'school payer does not become owner');
$ok($r['economic_owner']['evidence_source']==='ACCOUNTING_APPROVED'&&$r['economic_owner']['evidence_ref']==='accounting:42','original source preserved');
$ok($r['economic_owner']['original_idpag']===27&&$r['economic_owner']['confirmed_charge_cents']===10000,'original amount and order');
$ok(!isset($r['economic_owner']['ref'])&&$r['payer_consent_verified']===false&&$r['refund_execution_authorized']===false,'opaque evidence and no disposition');
$ok($r['economic_owner']['receipt_reference']==='RDS123456'&&$r['economic_owner']['uuid_operation']===$operation,'exact original receipt route');
$ok($r['economic_owner']['certificate_fingerprint']===str_repeat('b',64)&&$r['economic_owner']['coverage_fingerprint']===str_repeat('c',64),'immutable certificate and coverage anchors');
$old=$GLOBALS['uc090_global']['snapshot_fingerprint'];
$GLOBALS['uc090_global']['snapshot_fingerprint']='invalid';
$deny($individual,'missing exact coverage fingerprint');$GLOBALS['uc090_global']['snapshot_fingerprint']=$old;
foreach (['SOURCE_TYPE'=>'PACK','SOURCE_ID'=>'43','IDPAG'=>'28'] as $k=>$v) {
    $old=$GLOBALS['uc090_intent'];
    $GLOBALS['uc090_intent']=[$k=>$v]+$old;
    $deny($individual,'foreign intent '.$k);$GLOBALS['uc090_intent']=$old;
}
foreach (['invoice_allocated_cents'=>9999,'enrollment_attributed_cents'=>9999,'confirmed_charge_cents'=>10001,
    'by_enrollment_recorded'=>[42=>5000,43=>5000]] as $k=>$v) {
    $old=$GLOBALS['uc090_global'];
    $GLOBALS['uc090_global']=[$k=>$v]+$old;
    $deny($individual,'incomplete original charge '.$k);$GLOBALS['uc090_global']=$old;
}
foreach (['evidence_source'=>'PAY_DECLARED','evidence_ref'=>'','type'=>'UNKNOWN','ref'=>'',
    'certificate_fingerprint'=>'invalid'] as $k=>$v) {
    $old=$GLOBALS['uc090_verified']['owners'][42];
    $GLOBALS['uc090_verified']['owners'][42]=[$k=>$v]+$old;
    $deny($individual,'invalid owner '.$k);$GLOBALS['uc090_verified']['owners'][42]=$old;
}
putenv('SIF_ENV=production');
$deny($individual,'individual proof DEV only');
echo 'Individual owner contract: '.($pass-$before)." PASS / 0 FAIL\n";

}
