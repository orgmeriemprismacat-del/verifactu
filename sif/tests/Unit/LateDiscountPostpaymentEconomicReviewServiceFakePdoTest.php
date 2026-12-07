<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository {
    final class EnrollmentPaymentFlowLockRepository {
        public function lockInscription(\PDO $db,int $id):void {
            ++$GLOBALS['uc090_locks'];
            if (!$db->inTransaction() || $id!==42) throw new \DomainException('Bad enrollment lock');
        }
    }
}
namespace Prisma\Sif\Service {
    final class LateDiscountPostpaymentRequestEvidenceReader {
        public function inspect(\PDO $db,string $id,int $enrollment,string $charge):array {
            ++$GLOBALS['uc090_intake_reads'];
            if ($id!=='44444444-4444-4444-8444-444444444444' || $enrollment!==42)
                throw new \DomainException('Wrong intake');
            return $GLOBALS['uc090_intake'];
        }
    }
    final class LateDiscountPostpaymentApprovalEvidenceReader {
        public function inspectWithIntakeCoverage(\PDO $db,string $intake,string $approval,
            string $source,string $payment,int $enrollment):array {
            ++$GLOBALS['uc090_approval_reads'];
            if ($approval!=='UC090-APPROVAL-42' || $source!==$GLOBALS['uc090_intake']['source_ref'])
                throw new \DomainException('Unbound commercial grant');
            return $GLOBALS['uc090_approval'];
        }
    }
    final class LateDiscountPostpaymentOriginalInvoiceQuoteReader {
        public function inspect(\PDO $db,array $intake):array {
            ++$GLOBALS['uc090_invoice_reads'];
            if ($GLOBALS['uc090_bad_f1']) throw new \DomainException('Shared invoice review');
            return $GLOBALS['uc090_f1'];
        }
    }
    final class LateDiscountPostpaymentCoverageJournal {
        public function inspectFrozenEvidenceForPreview(\PDO $db,array $approval):array {
            ++$GLOBALS['uc090_coverage_reads'];
            return $GLOBALS['uc090_coverage'];
        }
    }
    final class LateDiscountFrozenLotPreviewAdapter {
        public function inspect(array $coverage,array $quotes,array $owners,int $reduction):array {
            ++$GLOBALS['uc090_adapter_reads'];
            if (count($quotes)!==1 || $quotes[0]['net_after_cents']!==8000 || $reduction!==2000)
                throw new \DomainException('Non-frozen price into adapter');
            if (count($owners)!==count($GLOBALS['uc090_expected_charges']))
                throw new \DomainException('Unbounded payer lookup');
            foreach ($GLOBALS['uc090_expected_charges'] as $id) {
                if (!isset($owners[$id])) throw new \DomainException('Unbound lot payer');
            }
            $paid=$GLOBALS['uc090_paid'];
            return [
                'status'=>count($owners)>1?'SHARED_LINE_PAYER_ALLOCATION_REVIEW':'CANDIDATE_ONLY_REVIEW',
                'approved_reduction_cents'=>2000,
                'remaining_debt_cents'=>max(0,8000-$paid),
                'candidate_surplus_cents'=>max(0,$paid-8000),
                'unallocated_shared_surplus_cents'=>count($owners)>1?max(0,$paid-8000):0,
                'preview_input_fingerprint'=>str_repeat('d',64),
                'reconciliation_complete'=>false,
                'payer_verified'=>false,
                'financial_effect_authorized'=>false,
                'fiscal_effect_authorized'=>false,
            ];
        }
    }
}
namespace {
require_once __DIR__.'/../../src/Service/LateDiscountPostpaymentEconomicReviewService.php';
use Prisma\Sif\Service\LateDiscountPostpaymentEconomicReviewService;

final class UC090EconomicDb extends \PDO {
    public bool $active=true;
    public function __construct() {}
    public function inTransaction():bool{return $this->active;}
}
$pass=0;
$ok=static function(bool $test,string $why)use(&$pass):void {
    if(!$test)throw new \RuntimeException('UC090 economic review '.$why);
    ++$pass;
};
$deny=static function(callable $fn,string $why)use($ok):void {
    try{$fn();}catch(\DomainException|\LogicException $e){$ok(true,$why);return;}
    throw new \RuntimeException('Expected rejection '.$why);
};
$db=new UC090EconomicDb();
$payment='11111111-1111-4111-8111-111111111111';
$other='22222222-2222-4222-8222-222222222222';
$invoice='33333333-3333-4333-8333-333333333333';
$sourceHash=str_repeat('a',64);
$GLOBALS['uc090_locks']=$GLOBALS['uc090_intake_reads']=$GLOBALS['uc090_approval_reads']=0;
$GLOBALS['uc090_invoice_reads']=$GLOBALS['uc090_coverage_reads']=$GLOBALS['uc090_adapter_reads']=0;
$GLOBALS['uc090_bad_f1']=false;
$GLOBALS['uc090_paid']=10000;
$GLOBALS['uc090_expected_charges']=[$payment];
$GLOBALS['uc090_intake']=[
    'source_ref'=>'UC090.REQUEST.'.str_repeat('b',64),
    'source_fingerprint'=>$sourceHash,
];
$GLOBALS['uc090_approval']=[
    'status'=>'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW',
    'intake_binding'=>['status'=>'BOUND_PENDING_FISCAL'],
    'fiscal_effect_authorized'=>false,'financial_effect_authorized'=>false,
    'before_net_cents'=>10000,'after_net_cents'=>8000,'candidate_reduction_cents'=>2000,
    'line_ref'=>'UC090.LINIA.77', 'source_snapshot_hash'=>$sourceHash,
];
$GLOBALS['uc090_f1']=[
    'status'=>'ORIGINAL_PRICE_FROZEN_ONLY','before_net_cents'=>10000,
    'line_ref'=>'UC090.LINIA.77','invoice_uuid'=>$invoice,'invoice_line_id'=>77,
];
$fund=static function(string $payment,int $id)use($invoice):array {
    return ['UUID_PAYMENT'=>$payment,'MOVEMENT_TYPE'=>'EXTERNAL_ALLOCATION',
        'UUID_FACTURA'=>$invoice,'ID_FACTURA_LINIA'=>'77','ID_INSC_DESTI'=>'42',
        'UUID_MOVEMENT'=>sprintf('%08d-1111-4111-8111-111111111111',$id),'IMPORT'=>'100.00'];
};
$GLOBALS['uc090_coverage']=[
    'status'=>'FROZEN_EVIDENCE_PREVIEW_ONLY',
    'reconciliation_complete'=>false,'financial_effect_authorized'=>false,
    'fiscal_effect_authorized'=>false,'source_fingerprint'=>str_repeat('c',64),
    'recorded_evidence_hash'=>str_repeat('e',64),
    'evidence'=>['fund_movements'=>['one'=>$fund($payment,1)]],
];
$owners=[$payment=>['party_key'=>'payer-company','origin'=>'PAY_CHECKOUT_DECLARED']];
$calls=0;
$service=new LateDiscountPostpaymentEconomicReviewService(
    static function(\PDO $db,string $pay,array $coverage)use(&$calls,&$owners):array {
        ++$calls;
        return $owners[$pay]??[];
    }
);
$run=static fn()=>$service->inspect($db,'44444444-4444-4444-8444-444444444444',
    'UC090-APPROVAL-42',42,$payment);
$verified=$run();
$ok($verified['status']==='PAYER_AND_FISCAL_REVIEW_REQUIRED','not entitlement');
$ok($verified['approved_reduction_cents']===2000,'original discounted 20 EUR');
$ok($verified['candidate_surplus_cents']===2000,'full paid candidate 20 EUR');
$ok($verified['remaining_debt_cents']===0,'no remaining debt when fully paid');
$ok($verified['reconciliation_complete']===false,'ledger never conclusively reconciles bank payer');
$ok($verified['financial_effect_authorized']===false && $verified['customer_choice_authorized']===false,
    'customer choice not opened by candidate');
$ok($verified['bank_payer_verified']===false && $verified['fiscal_effect_authorized']===false,
    'bank and tax must be verified separately');
$ok($calls===1 && $GLOBALS['uc090_adapter_reads']===1,'single bounded charge proof');
$ok($GLOBALS['uc090_locks']>=1 && $GLOBALS['uc090_intake_reads']===1,
    'enrollment lock before intake');
$GLOBALS['uc090_paid']=5000;
$partial=$run();
$ok($partial['candidate_surplus_cents']===0,'partial paid has no cash surplus');
$ok($partial['remaining_debt_cents']===3000,'partial paid has 30 EUR debt');
$GLOBALS['uc090_paid']=10000;
$before=$GLOBALS['uc090_approval'];
$GLOBALS['uc090_approval']['after_net_cents']=8500;
$deny($run,'frozen grant after-price cannot differ from recorded reduction');
$GLOBALS['uc090_approval']=$before;
$GLOBALS['uc090_approval']['fiscal_effect_authorized']=true;
$deny($run,'grant cannot be interpreted as fiscal approval');
$GLOBALS['uc090_approval']=$before;
$GLOBALS['uc090_bad_f1']=true;
$deny($run,'shared or already rectified F1 rejected');
$GLOBALS['uc090_bad_f1']=false;
$GLOBALS['uc090_coverage']['source_fingerprint']='bad';
$deny($run,'raw coverage cannot authorize candidate');
$GLOBALS['uc090_coverage']['source_fingerprint']=str_repeat('c',64);
$GLOBALS['uc090_coverage']['financial_effect_authorized']=true;
$deny($run,'wrong money authorization in frozen coverage');
$GLOBALS['uc090_coverage']['financial_effect_authorized']=false;
$owners=[];
$deny($run,'missing payer provenance rejected');
$owners=[$payment=>['party_key'=>'student','origin'=>'UNTRUSTED_FORM']];
$deny($run,'browser payer cannot be trusted');
$owners=[$payment=>['party_key'=>'payer-company','origin'=>'PAY_CHECKOUT_DECLARED']];
$GLOBALS['uc090_expected_charges']=[$payment,$other];
$GLOBALS['uc090_coverage']['evidence']['fund_movements']['two']=$fund($other,2);
$deny($run,'second lot requires distinct payer provenance');
$owners[$other]=['party_key'=>'payer-school','origin'=>'PAY_CHECKOUT_DECLARED'];
$shared=$run();
$ok($shared['candidate_status']==='SHARED_LINE_PAYER_ALLOCATION_REVIEW','shared payer candidate withheld');
$ok($shared['shared_line_surplus_cents']===2000,'shared line surplus not payer-allocated');
$ok($shared['bank_payer_verified']===false,'company and school cannot be inferred as bank owner');
$db->active=false;
$deny($run,'caller must own SIF transaction');
$ok($pass===23,'all economic integration contract checks');
echo "$pass PASS / 0 FAIL\n";
}
