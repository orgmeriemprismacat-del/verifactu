<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * Immutable UC090 human N:M fiscal-line allocation. This journal does not
 * classify taxes or emit any invoice; UC074 and UC005 do that separately.
 */
final class LateDiscountFamilyFiscalAllocationJournal
{
    public function __construct(private array $roles) {}

    public function preview(\PDO $db,array $actor,array $intake,string $approvalId,
        array $lines,int $unbilledReduction):array
    {
        [$quote,$grant]=$this->sources($db,$actor,$intake,$approvalId,true);
        return (new LateDiscountFamilyFiscalAllocationPolicy())
            ->plan($quote,$grant,$lines,$unbilledReduction);
    }

    public function capture(\PDO $db,array $actor,array $intake,string $approvalId,
        array $lines,int $unbilledReduction,string $expectedHash):array
    {
        LateDiscountFamilyData::hash($expectedHash);
        $draft=$this->preview($db,$actor,$intake,$approvalId,$lines,$unbilledReduction);
        if (!hash_equals($expectedHash,$draft['plan_fingerprint'])) {
            throw new \DomainException('UC090 human fiscal-line allocation changed after preview.');
        }
        $old=$this->stored($db,$intake['request_id']);
        if($old!==null) {
            $this->assertStored($old,$intake,$approvalId,$actor);
            if (!hash_equals($old['PLAN_HASH'],$expectedHash)) {
                throw new \DomainException('UC090 frozen family fiscal allocation cannot be replaced.');
            }
            return $this->result($draft['plan'],$expectedHash,true);
        }
        $json=LateDiscountFamilyData::json($draft['plan']);
        LateDiscountFamilyData::write($db,
            'INSERT INTO uc090_family_fiscal_allocation '
            .'(REQUEST_ID,APPROVAL_ID,ID_INSC,INTAKE_SOURCE_HASH,FAMILY_QUOTE_HASH,'
            .'GRANT_HASH,PLAN_HASH,PLAN_JSON,APPROVED_BY,STATUS) '
            ."VALUES (?,?,?,?,?,?,?,?,?,'ALLOCATED_FISCAL_REVIEW')",[
                $intake['request_id'],$approvalId,$intake['id_insc'],
                $intake['source_fingerprint'],$draft['plan']['family_quote_hash'],
                $draft['plan']['grant_fingerprint'],$expectedHash,$json,$actor['actor_id'],
            ]);
        (new SifAuditEventRepository())->append($db,[
            'request_id'=>$intake['request_id'],'correlation_id'=>$approvalId,
            'action'=>'UC090_FAMILY_FISCAL_ALLOCATION_RECORDED','result'=>'SUCCEEDED',
            'resource_type'=>'COMMERCIAL_REQUEST','resource_id'=>$intake['request_id'],
            'source_environment'=>'DEVELOPMENT','source_channel'=>'INTERNAL_API',
            'actor_type'=>'INTERNAL_USER','actor_id'=>$actor['actor_id'],
            'actor_role'=>array_values(array_intersect($actor['roles'],$this->roles))[0],
            'reason_code'=>'HUMAN_EXACT_FISCAL_LINE_REDUCTION',
            'after_hash'=>$expectedHash,
            'changeset'=>[
                'source_hash'=>$draft['plan']['family_quote_hash'],
                'grant_hash'=>$draft['plan']['grant_fingerprint'],
                'fiscal_reduction_cents'=>$draft['plan']['fiscal_reduction_cents'],
                'unbilled_reduction_cents'=>$draft['plan']['unbilled_reduction_cents'],
                'invoice_count'=>count($draft['affected_invoice_uuids']),
                'financial_effect_authorized'=>false,
            ],
        ]);
        return $this->result($draft['plan'],$expectedHash,false);
    }

    /** Recovery cannot re-price an original that UC005 has already rectified. */
    public function status(\PDO $db,array $actor,array $intake,string $approvalId):array
    {
        [$quote,$grant]=$this->sources($db,$actor,$intake,$approvalId,false);
        $row=$this->stored($db,$intake['request_id']);
        if($row===null) return ['status'=>'FAMILY_FISCAL_ALLOCATION_NOT_RECORDED',
            'request_id'=>$intake['request_id'],'financial_effect_authorized'=>false];
        $plan=$this->assertStored($row,$intake,$approvalId,$actor);
        if (($plan['family_quote_hash']??null)!==$quote['original_quote_hash']
            || ($plan['grant_fingerprint']??null)!==$grant['snapshot_fingerprint']) {
            throw new \DomainException('UC090 recorded fiscal allocation lost its frozen approval.');
        }
        return $this->result($plan,$row['PLAN_HASH'],true);
    }

    private function sources(\PDO $db,array $actor,array $intake,string $approvalId,bool $requireCurrent):array
    {
        LateDiscountFamilyData::transaction($db);
        $roles=$actor['roles']??null;
        $who=$actor['actor_id']??null;
        if (!is_array($roles) || !array_is_list($roles) || !is_string($who)
            || !in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC090_FAMILY_SCOPE_DEV_ENABLED')!=='1') {
            throw new \DomainException('UC090 family fiscal planning is not authorized in this environment.');
        }
        (new LateDiscountPostpaymentCaseAccess($this->roles,'UC090_AUTHORIZE_FAMILY_FISCAL'))
            ->allowed($db,$who,$roles,$intake);
        $grant=(new LateDiscountPostpaymentApprovalEvidenceReader())
            ->inspectWithIntakeCoverage($db,$intake['request_id'],$approvalId,
                $intake['source_ref'],$intake['uuid_payment'],$intake['id_insc']);
        if (($grant['status']??null)!=='COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW'
            || ($grant['intake_binding']['status']??null)!=='BOUND_PENDING_FISCAL'
            || ($grant['source_snapshot_hash']??null)!==$intake['source_fingerprint']
            || ($grant['financial_effect_authorized']??null)!==false) {
            throw new \DomainException('UC090 family fiscal allocation lacks linked commercial grant.');
        }
        $scope=$grant['sif_coverage']??null;
        if($requireCurrent && (!is_array($scope)
            || ($scope['current_matches_recorded']??null)!==true
            || ($scope['financial_effect_authorized']??null)!==false)) {
            throw new \DomainException('UC090 family fiscal allocation cannot use drifting fund coverage.');
        }
        $journal=new LateDiscountFamilyContractScopeJournal();
        $quote=$requireCurrent ? $journal->findCurrentQuote($db,$intake)
            : $journal->readFrozen($db,$intake);
        if(!is_array($quote)
            || ($grant['line_ref']??null)!==($quote['line_ref']??null)
            || ($grant['before_net_cents']??null)!==($quote['before_net_cents']??null)) {
            throw new \DomainException('UC090 family source and commercial grant do not agree.');
        }
        return [$quote,$grant];
    }

    /**
     * Read a previously frozen N:M plan for the independent UC074/UC005
     * executor. Its caller MUST already own the FLOW and UC090_EXECUTE
     * permission. Do not re-quote originals already rectified by this plan.
     */
    public function lockedForFiscal(\PDO $db,array $intake,string $approvalId):array
    {
        LateDiscountFamilyData::transaction($db);
        $row=$this->stored($db,$intake['request_id']);
        if($row===null)throw new \DomainException('UC090 family fiscal execution has no approved allocation.');
        $by=$row['APPROVED_BY']??null;
        if (!is_string($by)||preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$by)!==1) {
            throw new \DomainException('UC090 fiscal allocation author unavailable.');
        }
        $plan=$this->assertStored($row,$intake,$approvalId,['actor_id'=>$by]);
        $grant=(new LateDiscountPostpaymentApprovalEvidenceReader())
            ->inspect($db,$approvalId,$intake['source_ref'],$intake['uuid_payment'],$intake['id_insc']);
        $quote=(new LateDiscountFamilyContractScopeJournal())->readFrozen($db,$intake);
        if(($grant['status']??null)!=='COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW'
            || ($grant['snapshot_fingerprint']??null)!==$plan['grant_fingerprint']
            || ($grant['line_ref']??null)!==($quote['line_ref']??null)
            || ($plan['family_quote_hash']??null)!==$quote['original_quote_hash']
            || ($plan['before_contract_cents']??null)!==$grant['before_net_cents']
            || ($plan['after_contract_cents']??null)!==$grant['after_net_cents']
            || ($plan['approved_reduction_cents']??null)!==$grant['candidate_reduction_cents']) {
            throw new \DomainException('UC090 fiscal allocation detached from approved family contract.');
        }
        return ['plan'=>$plan,'plan_hash'=>$row['PLAN_HASH'],
            'commercial_grant'=>$grant,'family_quote'=>$quote];
    }

    private function stored(\PDO $db,string $request):?array
    {
        return LateDiscountFamilyData::one($db,
            'SELECT * FROM uc090_family_fiscal_allocation WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',[$request]);
    }
    private function assertStored(array $row,array $intake,string $approvalId,array $actor):array
    {
        $json=$row['PLAN_JSON']??null;
        if (!is_string($json) || strlen($json)>1048576
            || ($row['REQUEST_ID']??null)!==$intake['request_id']
            || ($row['APPROVAL_ID']??null)!==$approvalId
            || (string)($row['ID_INSC']??'')!==(string)$intake['id_insc']
            || ($row['INTAKE_SOURCE_HASH']??null)!==$intake['source_fingerprint']
            || ($row['STATUS']??null)!=='ALLOCATED_FISCAL_REVIEW'
            || ($row['APPROVED_BY']??null)!==($actor['actor_id']??null)
            || LateDiscountFamilyData::hash($row['PLAN_HASH']??null)!==hash('sha256',
                LateDiscountFamilyData::json(LateDiscountFamilyData::canonical(
                    LateDiscountFamilyData::decode($json))))
            || ($row['GRANT_HASH']??null)===null) {
            throw new \DomainException('UC090 family fiscal allocation stored evidence was altered.');
        }
        $plan=LateDiscountFamilyData::decode($json);
        if (($plan['version']??null)!=='UC090_FAMILY_FISCAL_ALLOCATION_V1') {
            throw new \DomainException('UC090 family fiscal allocation contract version invalid.');
        }
        if (($plan['intake_request_id']??null)!==$intake['request_id']
            || ($plan['approval_id']??null)!==$approvalId
            || ($plan['id_insc']??null)!==$intake['id_insc']
            || ($plan['family_quote_hash']??null)!==$row['FAMILY_QUOTE_HASH']
            || ($plan['grant_fingerprint']??null)!==$row['GRANT_HASH']
            || LateDiscountFamilyData::digest($plan)!==$row['PLAN_HASH']) {
            throw new \DomainException('UC090 family fiscal allocation cannot be detached from its approval.');
        }
        return $plan;
    }

    private function result(array $plan,string $hash,bool $reused):array
    {
        $changed=[];
        foreach($plan['invoices'] as $uuid=>$row){
            if($row['fiscal_reduction_cents']>0){
                $changed[]=['invoice_uuid'=>$uuid,
                    'fiscal_reduction_cents'=>$row['fiscal_reduction_cents'],
                    'original_total_cents'=>$row['original_total_cents'],
                    'after_total_cents'=>$row['after_total_cents']];
            }
        }
        return ['status'=>'FAMILY_FISCAL_ALLOCATION_RECORDED',
            'intake_request_id'=>$plan['intake_request_id'],
            'approval_id'=>$plan['approval_id'],
            'plan_fingerprint'=>$hash,'reused'=>$reused,
            'fiscal_invoice_changes'=>$changed,
            'unbilled_reduction_cents'=>$plan['unbilled_reduction_cents'],
            'fiscal_effect_authorized'=>false,'financial_effect_authorized'=>false];
    }
}
