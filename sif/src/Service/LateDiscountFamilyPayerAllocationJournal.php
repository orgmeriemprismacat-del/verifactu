<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * UC090 independently reviewed assignment of all externally verified cash
 * lots to each legitimate original payer. This is NOT payer consent and does
 * not create a bank refund or a credit balance.
 */
final class LateDiscountFamilyPayerAllocationJournal
{
    public function __construct(private array $roles) {}

    public function preview(\PDO $db,array $actor,array $intake,string $approvalId,
        array $assignments):array
    {
        $this->authorize($db,$actor,$intake);
        $review=(new LateDiscountFamilyPayerReconciliation())->inspect($db,$approvalId,
            $intake,(new LateDiscountFamilyFiscalAllocationJournal([]))
                ->lockedForFiscal($db,$intake,$approvalId));
        return (new LateDiscountFamilyPayerLotAllocationPolicy())->preview($review,$assignments);
    }

    public function capture(\PDO $db,array $actor,array $intake,string $approvalId,
        array $assignments,string $expectedFingerprint):array
    {
        LateDiscountFamilyData::hash($expectedFingerprint);
        // After the first payer has been refunded/credited, a fresh preview
        // legitimately sees consumed funds. Replaying the SAME captured case
        // must instead verify the immutable source, never mint a new right.
        $this->authorize($db,$actor,$intake);
        $old=$this->stored($db,$intake['request_id']);
        if($old!==null) {
            $frozen=$this->assertStored($old,$intake,$approvalId);
            LateDiscountFamilyPayerCapturedReplay::assertSame(
                $frozen,$assignments,$expectedFingerprint);
            (new LateDiscountFamilyPayerLotReservationJournal())
                ->verify($db,$intake,$approvalId,$frozen);
            return $this->result($frozen,true);
        }
        $draft=$this->preview($db,$actor,$intake,$approvalId,$assignments);
        if(!hash_equals($expectedFingerprint,$draft['allocation_fingerprint'])) {
            throw new \DomainException('UC090 reviewed original-payer cash split changed after preview.');
        }
        if(($draft['status']??null)!=='FAMILY_OWNER_ALLOCATION_PRIVATE_REVIEW_REQUIRED'
            || ($draft['total_candidate_surplus_cents']??0)<=0
            || ($draft['financial_effect_authorized']??null)!==false
            || ($draft['payer_consent_verified']??null)!==false) {
            throw new \DomainException('UC090 owner allocation must not mint funds or imply a payer choice.');
        }
        $json=LateDiscountFamilyData::json($draft);
        LateDiscountFamilyData::write($db,
            'INSERT INTO uc090_family_payer_allocation '
            .'(REQUEST_ID,APPROVAL_ID,ID_INSC,FISCAL_PLAN_HASH,SOURCE_FINGERPRINT,'
            .'ALLOCATION_HASH,ALLOCATION_JSON,CUSTODY_HASH,REVIEWED_BY,STATUS) '
            ."VALUES (?,?,?,?,?,?,?,?,?,'FAMILY_OWNER_REVIEW_REQUIRED')",[
                $intake['request_id'],$approvalId,$intake['id_insc'],
                $this->fiscalPlanHash($db,$intake,$approvalId),
                $draft['source_fingerprint'],$draft['allocation_fingerprint'],
                $json,hash('sha256',$json),$actor['actor_id'],
            ]);
        // The parent and every original movement are inserted in the same
        // transaction; a duplicate movement across cases aborts both.
        (new LateDiscountFamilyPayerLotReservationJournal())
            ->reserve($db,$intake,$approvalId,$draft);
        (new SifAuditEventRepository())->append($db,[
            'request_id'=>$intake['request_id'],'correlation_id'=>$approvalId,
            'action'=>'UC090_FAMILY_PAYER_ALLOCATION_CAPTURED','result'=>'SUCCEEDED',
            'resource_type'=>'COMMERCIAL_REQUEST','resource_id'=>$intake['request_id'],
            'source_environment'=>'DEVELOPMENT','source_channel'=>'INTERNAL_API',
            'actor_type'=>'INTERNAL_USER','actor_id'=>$actor['actor_id'],
            'actor_role'=>array_values(array_intersect($actor['roles'],$this->roles))[0],
            'reason_code'=>'HUMAN_BANK_OWNER_CASH_LOTS_CANDIDATE',
            'after_hash'=>$draft['allocation_fingerprint'],
            'changeset'=>[
                'total_candidate_surplus_cents'=>$draft['total_candidate_surplus_cents'],
                'payer_count'=>count($draft['by_payer_candidate_cents']),
                'selected_fund_lot_count'=>count($draft['selected_fund_lots']),
                'payer_consent_verified'=>false,'financial_effect_authorized'=>false,
            ],
        ]);
        return $this->result($draft,false);
    }

    /**
     * Bounded read for one original receipt payer. Caller must be an
     * independently case-authorized staff user; no settlement rights follow.
     */
    public function payerPreview(\PDO $db,array $actor,array $intake,
        string $approvalId,string $payerPartyKey):array
    {
        $this->authorize($db,$actor,$intake);
        $old=$this->stored($db,$intake['request_id']);
        if($old===null)throw new \DomainException('UC090 family payer allocation missing.');
        $frozen=$this->assertStored($old,$intake,$approvalId);
        (new LateDiscountFamilyPayerLotReservationJournal())
            ->verify($db,$intake,$approvalId,$frozen);
        return (new LateDiscountFamilyPayerSlicePolicy())
            ->preview($frozen,$payerPartyKey);
    }

    public function status(\PDO $db,array $actor,array $intake,string $approvalId):array
    {
        $this->authorize($db,$actor,$intake);
        $old=$this->stored($db,$intake['request_id']);
        if($old===null) {
            return ['status'=>'FAMILY_PAYER_ALLOCATION_NOT_RECORDED',
                'request_id'=>$intake['request_id'],'financial_effect_authorized'=>false];
        }
        $frozen=$this->assertStored($old,$intake,$approvalId);
        (new LateDiscountFamilyPayerLotReservationJournal())
            ->verify($db,$intake,$approvalId,$frozen);
        return $this->result($frozen,true);
    }

    /** No transitive grant to refund, credit or consent. */
    private function authorize(\PDO $db,array $actor,array $intake):void
    {
        LateDiscountFamilyData::transaction($db);
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC090_FAMILY_OWNER_ALLOCATION_DEV_ENABLED')!=='1'
            || !is_array($actor['roles']??null)
            || !array_is_list($actor['roles'])
            || $this->roles===[]) {
            throw new \DomainException('UC090 independent owner-allocation review disabled.');
        }
        (new LateDiscountPostpaymentCaseAccess($this->roles,'UC090_SETTLE_FAMILY_PAYER'))
            ->allowed($db,(string)($actor['actor_id']??''),$actor['roles'],$intake);
    }

    private function fiscalPlanHash(\PDO $db,array $intake,string $approvalId):string
    {
        $sealed=(new LateDiscountFamilyFiscalAllocationJournal([]))
            ->lockedForFiscal($db,$intake,$approvalId);
        return LateDiscountFamilyData::hash($sealed['plan_hash']??null);
    }

    private function stored(\PDO $db,string $request):?array
    {
        return LateDiscountFamilyData::one($db,
            'SELECT * FROM uc090_family_payer_allocation WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',
            [$request]);
    }

    private function assertStored(array $row,array $intake,string $approvalId):array
    {
        if (($row['REQUEST_ID']??null)!==$intake['request_id']
            || ($row['APPROVAL_ID']??null)!==$approvalId
            || (string)($row['ID_INSC']??'')!==(string)$intake['id_insc']
            || ($row['STATUS']??null)!=='FAMILY_OWNER_REVIEW_REQUIRED'
            || !is_string($row['ALLOCATION_JSON']??null)
            || strlen($row['ALLOCATION_JSON'])>1048576
            || !hash_equals(LateDiscountFamilyData::hash($row['FISCAL_PLAN_HASH']??null),
                $this->fiscalPlanHash($db,$intake,$approvalId))
            || !hash_equals(LateDiscountFamilyData::hash($row['CUSTODY_HASH']??null),
                hash('sha256',$row['ALLOCATION_JSON']))) {
            throw new \DomainException('UC090 owner-allocation custody or fiscal parent changed.');
        }
        $v=LateDiscountFamilyData::decode($row['ALLOCATION_JSON']);
        if (($v['status']??null)!=='FAMILY_OWNER_ALLOCATION_PRIVATE_REVIEW_REQUIRED'
            || ($v['case_id']??null)!==$approvalId
            || ($v['source_fingerprint']??null)!==$row['SOURCE_FINGERPRINT']
            || ($v['allocation_fingerprint']??null)!==$row['ALLOCATION_HASH']
            || ($v['financial_effect_authorized']??null)!==false
            || ($v['payer_consent_verified']??null)!==false
            || ($v['owner_legal_review_confirmed']??null)!==false
            || !is_array($v['by_payer_candidate_cents']??null)
            || !is_array($v['selected_fund_lots']??null)) {
            throw new \DomainException('UC090 stored owner allocation has no safe business status.');
        }
        // No other form of caller can alter the frozen allocation bytes
        // without breaking either the DB hash or this canonical JSON check.
        $hash=LateDiscountFamilyData::digest([
            'source'=>$v['source_fingerprint'],'lots'=>$v['selected_fund_lots'],
        ]);
        if(!hash_equals($v['allocation_fingerprint'],$hash)) {
            throw new \DomainException('UC090 selected fund lots differ from approved owner fingerprint.');
        }
        return $v;
    }

    private function result(array $plan,bool $reused):array
    {
        return [
            'status'=>'FAMILY_OWNER_ALLOCATION_CAPTURED_REVIEW_REQUIRED',
            'case_id'=>$plan['case_id'],
            'source_fingerprint'=>$plan['source_fingerprint'],
            'allocation_fingerprint'=>$plan['allocation_fingerprint'],
            'total_candidate_surplus_cents'=>$plan['total_candidate_surplus_cents'],
            'by_payer_candidate_cents'=>$plan['by_payer_candidate_cents'],
            'selected_fund_lot_count'=>count($plan['selected_fund_lots']),
            'reused'=>$reused,'owner_legal_review_confirmed'=>false,
            'payer_consent_verified'=>false,'financial_effect_authorized'=>false,
        ];
    }
}
