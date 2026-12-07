<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * Staff HMAC read-only boundary. Reconstructs the authenticated per-payer
 * choice, all UC005 invoice ACKs and live locked exact source movements.
 * Never creates a credit, REFUND, bank order, terminal or outbox event.
 */
final class LateDiscountFamilyPayerSettlementPreviewApplication
{
    public function __construct(
        private \PDO $db,
        private DiscountEvidencePrivateStorage $privateStorage,
        private array $roles
    ) {
        if ($roles === [] || !array_is_list($roles)) {
            throw new \LogicException('UC090 family settlement roles not configured.');
        }
    }

    public function preview(array $actor, array $payload): array
    {
        $keys=array_keys($payload);sort($keys,SORT_STRING);
        if ($keys !== ['action','case_id']
            || ($payload['action'] ?? null) !== 'preview'
            || !is_string($payload['case_id'] ?? null)
            || preg_match('/^UC090\.FAMILY\.[a-f0-9]{64}$/D',$payload['case_id']) !== 1) {
            throw new \InvalidArgumentException('UC090 family settlement preview requires only a frozen payer case.');
        }
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC090_FAMILY_SETTLEMENT_PREVIEW_DEV_ENABLED') !== '1'
            || $this->db->inTransaction()) {
            throw new \LogicException('UC090 family settlement preview disabled or caller transaction held.');
        }
        $case=$payload['case_id'];
        $pre=LateDiscountFamilyData::one($this->db,
            'SELECT CASE_ID,REQUEST_ID,APPROVAL_ID,ID_INSC,PAYER_PARTY_KEY,IDENTITY_BINDING_ID '
            .'FROM uc090_family_payer_case WHERE CASE_ID=? LIMIT 2',[$case]);
        if ($pre===null || ($pre['CASE_ID'] ?? null)!==$case) {
            throw new \DomainException('UC090 family payer case unavailable.');
        }
        $id=LateDiscountFamilyData::id($pre['ID_INSC'] ?? null);
        // UC102 principal resolution must run outside any SIF transaction.
        $identity=LateDiscountPayerIdentity::forAdministration(
            $this->db,(string)($pre['IDENTITY_BINDING_ID'] ?? ''));
        $linked=LateDiscountFamilyData::rows($this->db,
            "SELECT DISTINCT fl2.SOURCE_ID FROM factura_linia fl1 "
            ."JOIN factura f ON f.UUID_FACTURA=fl1.UUID_FACTURA "
            ."JOIN factura_linia fl2 ON fl2.UUID_FACTURA=fl1.UUID_FACTURA "
            ."WHERE fl1.SOURCE_TYPE='INSCRIPCIO' AND fl1.SOURCE_ID=? "
            ."AND f.TIPUS_FACTURA='F1' AND fl2.SOURCE_TYPE='INSCRIPCIO' "
            ."AND fl2.TOTAL>0 ORDER BY fl2.SOURCE_ID LIMIT 301",[(string)$id]);
        $members=[$id=>true];
        foreach($linked as $item){
            $members[LateDiscountFamilyData::id($item['SOURCE_ID'] ?? null)]=true;
        }
        ksort($members,SORT_NUMERIC);
        try {
            if ($this->db->beginTransaction()!==true || !$this->db->inTransaction()) {
                throw new \RuntimeException('UC090 family preview BEGIN unknown.');
            }
            foreach(array_keys($members) as $member){
                (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db,$member);
            }
            $result=$this->lockedPlan($actor,$case,$pre,$identity,$members);
            if($this->db->rollBack()!==true || $this->db->inTransaction()){
                throw new \RuntimeException('UC090 read-only preview rollback unacknowledged.');
            }
            return $result;
        }catch(\Throwable $e){
            if($this->db->inTransaction()){
                try{
                    if($this->db->rollBack()!==true || $this->db->inTransaction()){
                        throw new \RuntimeException('rollback');
                    }
                }catch(\Throwable){
                    throw new \RuntimeException('UC090 preview connection uncertain.',0,$e);
                }
            }
            throw $e;
        }
    }
    /**
     * For a separately authorized monetary executor. The caller has already
     * opened a SIF transaction and locked every shared FLOW participant.
     * This reader never commits, issues money or reports a bank settlement.
     */
    public function inspectLocked(array $actor,string $case,
        LateDiscountPayerIdentity $identity,array $members):array
    {
        LateDiscountFamilyData::transaction($this->db);
        if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            ||getenv('SIF_UC090_FAMILY_SETTLEMENT_PREVIEW_DEV_ENABLED')!=='1'
            ||!is_array($members)||$members===[]){
            throw new \LogicException('UC090 locked family monetary source unavailable.');
        }
        LateDiscountPayerContext::token($case,100);
        $pre=LateDiscountFamilyData::one($this->db,
            'SELECT CASE_ID,REQUEST_ID,APPROVAL_ID,ID_INSC,PAYER_PARTY_KEY,IDENTITY_BINDING_ID '
            .'FROM uc090_family_payer_case WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
        if($pre===null||($pre['CASE_ID']??null)!==$case
            ||!isset($members[LateDiscountFamilyData::id($pre['ID_INSC']??null)])){
            throw new \DomainException('UC090 locked payer identity or FLOW scope invalid.');
        }
        return $this->lockedPlan($actor,$case,$pre,$identity,$members);
    }

    private function lockedPlan(array $actor,string $case,array $pre,
        LateDiscountPayerIdentity $identity,array $members):array
    {
        $id=LateDiscountFamilyData::id($pre['ID_INSC']??null);
            $current=LateDiscountFamilyData::one($this->db,
                'SELECT * FROM uc090_family_payer_case WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
            if($current===null)throw new \DomainException('UC090 payer case changed during locking.');
            foreach($pre as $key=>$value) {
                if((string)($current[$key] ?? '')!==(string)$value){
                    throw new \DomainException('UC090 payer case identity changed during locking.');
                }
            }
            if(($current['STATUS'] ?? null)!=='CHOICE_RECORDED_PENDING_SETTLEMENT'
                ||!is_string($current['SNAPSHOT_JSON'] ?? null)
                ||!hash_equals(LateDiscountFamilyData::hash($current['SNAPSHOT_HASH'] ?? null),
                    hash('sha256',$current['SNAPSHOT_JSON']))){
                throw new \DomainException('UC090 needs immutable family consent.');
            }
            $mandate=LateDiscountFamilyData::decode($current['SNAPSHOT_JSON'],65536);
            $mandate['mandate_snapshot_hash']=$current['SNAPSHOT_HASH'];
            if(($mandate['case_id'] ?? null)!==$case
                ||($mandate['payer_party_key'] ?? null)!==$pre['PAYER_PARTY_KEY']
                ||($mandate['request_id'] ?? null)!==$pre['REQUEST_ID']){
                throw new \DomainException('UC090 mandate source has changed.');
            }
            $anchor=LateDiscountFamilyData::one($this->db,
                'SELECT UUID_PAYMENT FROM uc090_postpayment_request WHERE REQUEST_ID=? '
                .'LIMIT 2 FOR UPDATE',[$mandate['request_id']]);
            $intake=(new LateDiscountPostpaymentRequestEvidenceReader())->inspect(
                $this->db,$mandate['request_id'],$id,
                LateDiscountFamilyData::uuid($anchor['UUID_PAYMENT'] ?? null));
            (new LateDiscountPostpaymentCaseAccess($this->roles,'UC090_SETTLE_FAMILY_PAYER'))
                ->allowed($this->db,(string)($actor['actor_id'] ?? ''),
                    (array)($actor['roles'] ?? []),$intake);
            // This call checks the original private consent, identity and the
            // exact immutable mandate; a status bit alone has no authority.
            $choice=(new LateDiscountFamilyPayerChoiceJournal())->view(
                $this->db,$case,$identity,$this->privateStorage);
            if(($choice['status'] ?? null)!=='CHOICE_RECORDED_PENDING_SETTLEMENT'
                ||!in_array($choice['choice'] ?? null,['REFUND','CREDIT_BALANCE'],true)
                ||($choice['settlement_ready'] ?? null)!==false
                ||($choice['financial_effect_authorized'] ?? null)!==false) {
                throw new \DomainException('UC090 payer has not made a verified private choice.');
            }
            $consentRow=LateDiscountFamilyData::one($this->db,
                'SELECT CASE_ID,CHOICE_OPTION,EVIDENCE_HASH,AMOUNT_CENTS '
                .'FROM uc090_family_payer_consent WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
            if($consentRow===null || $consentRow['CHOICE_OPTION']!==$choice['choice']
                ||(string)$consentRow['AMOUNT_CENTS']!==(string)$mandate['candidate_cents']) {
                throw new \DomainException('UC090 recorded consent changed.');
            }
            $payer=(new LateDiscountFamilyPayerAllocationJournal($this->roles))
                ->payerPreview($this->db,$actor,$intake,$mandate['approval_id'],
                    $mandate['payer_party_key']);
            if($payer['payer_slice_fingerprint']!==$mandate['payer_slice_fingerprint']) {
                throw new \DomainException('UC090 payer source changed.');
            }
            $fiscal=(new LateDiscountFamilyFiscalAllocationJournal([]))
                ->lockedForFiscal($this->db,$intake,$mandate['approval_id']);
            // Reconcile ALL fiscal corrections, not the historic aggregate
            // unspent cash. Another original payer may already have received
            // a canonical settlement while this payer still owns unused lots.
            $fiscalEffect=0;
            foreach($fiscal['plan']['invoices'] as $uuid=>$entry){
                if(($entry['fiscal_reduction_cents']??0)<1)continue;
                $ack=(new LateDiscountFamilyFiscalAckReader())->inspect(
                    $this->db,$mandate['approval_id'],$uuid,$fiscal);
                if(($ack['status']??null)!=='FISCAL_CORRECTION_RECORDED'
                    ||($ack['fiscal_effect_cents']??null)!==-$entry['fiscal_reduction_cents']
                    ||($ack['financial_effect_authorized']??null)!==false){
                    throw new \DomainException('UC090 all family UC005 corrections must be confirmed.');
                }
                $fiscalEffect+=$entry['fiscal_reduction_cents'];
            }
            if($fiscalEffect!==($fiscal['plan']['fiscal_reduction_cents']??null)
                ||$fiscalEffect<1){
                throw new \DomainException('UC090 fiscal family reduction incomplete.');
            }
            foreach($fiscal['family_quote']['affected_enrollment_ids'] as $member){
                if(!isset($members[$member])){
                    throw new \DomainException('UC090 new shared participant discovered after FLOW locks.');
                }
            }
            $live=(new LateDiscountFamilyPayerLiveSourceGuard())->inspect($this->db,$id,$payer);
            $verified=[
                'status'=>$choice['status'],'verified_private_consent'=>true,
                'case_id'=>$case,'payer_party_key'=>$mandate['payer_party_key'],
                'amount_cents'=>$mandate['candidate_cents'],
                'payer_slice_fingerprint'=>$mandate['payer_slice_fingerprint'],
                'locked_fund_scope_hash'=>$mandate['locked_fund_scope_hash'],
                'proof_hash'=>$consentRow['EVIDENCE_HASH'],'choice'=>$choice['choice'],
            ];
            $result=(new LateDiscountFamilySettlementPartsPolicy())
                ->build($mandate,$verified,$live,$fiscal);
        return $result;
    }

}
