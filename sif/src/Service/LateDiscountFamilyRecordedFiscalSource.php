<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;

/**
 * UC090 N:M invoice-level UC074 authority for the EXISTING UC005 handoff.
 * The global commercial reduction and the exact per-F1 reduction are distinct.
 * Each original invoice needs its own independent human UC074 event.
 */
final class LateDiscountFamilyRecordedFiscalSource
{
    public function __construct(
        private \PDO $db,
        private array $actor,
        private array $fiscalRoles,
        private string $requestId,
        private string $approvalId,
        private string $decisionEventUuid,
        private array $correction,
        private FiscalCorrectionDecisionResolver $decisions,
        private string $environment
    ) {}

    public function __invoke(string $caseId,string $invoiceUuid):array
    {
        if ($this->db->inTransaction()
            || $caseId!==$this->approvalId
            || !in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC090_FAMILY_FISCAL_DEV_ENABLED')!=='1'
            || $this->environment!== (getenv('SIF_ENV') === 'preproduction' ? 'preproduction' : 'development')) {
            throw new \LogicException('UC090 family fiscal source requires separate enabled DEV command.');
        }
        $invoice=LateDiscountFamilyData::uuid($invoiceUuid);
        LateDiscountFamilyData::uuid($this->requestId);
        LateDiscountFamilyData::uuid($this->decisionEventUuid);
        $locate=LateDiscountFamilyData::one($this->db,
            'SELECT REQUEST_ID,ID_INSC,UUID_PAYMENT FROM uc090_postpayment_request WHERE REQUEST_ID=? LIMIT 2',
            [$this->requestId]);
        if($locate===null || ($locate['REQUEST_ID']??null)!==$this->requestId) {
            throw new \DomainException('UC090 family fiscal request unavailable.');
        }
        $id=LateDiscountFamilyData::id($locate['ID_INSC']??null);
        $payment=LateDiscountFamilyData::uuid($locate['UUID_PAYMENT']??null);
        // Discover participant mutexes before any invoice row lock. A shared
        // F1 can contain other members whose prices must not change.
        $members=[$id=>true];
        $discovery=LateDiscountFamilyData::rows($this->db,
            "SELECT DISTINCT fl2.SOURCE_ID FROM factura_linia fl1 "
            ."JOIN factura_linia fl2 ON fl2.UUID_FACTURA=fl1.UUID_FACTURA "
            ."JOIN factura f ON f.UUID_FACTURA=fl1.UUID_FACTURA "
            ."WHERE fl1.SOURCE_TYPE='INSCRIPCIO' AND fl1.SOURCE_ID=? "
            ."AND f.TIPUS_FACTURA='F1' AND fl2.SOURCE_TYPE='INSCRIPCIO' "
            ."AND fl2.TOTAL>0 ORDER BY fl2.SOURCE_ID LIMIT 301",[(string)$id]);
        foreach($discovery as $row)$members[LateDiscountFamilyData::id($row['SOURCE_ID']??null)]=true;
        ksort($members,SORT_NUMERIC);
        $started=false;
        try {
            if($this->db->beginTransaction()!==true||!$this->db->inTransaction()) {
                throw new \RuntimeException('UC090 family fiscal source BEGIN unknown.');
            }
            $started=true;
            foreach(array_keys($members) as $member) {
                (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db,$member);
            }
            $intake=(new LateDiscountPostpaymentRequestEvidenceReader())
                ->inspect($this->db,$this->requestId,$id,$payment);
            (new LateDiscountPostpaymentCaseAccess($this->fiscalRoles,'UC090_EXECUTE_FAMILY_FISCAL'))
                ->allowed($this->db,$this->actor['actor_id']??'',
                    (array)($this->actor['roles']??[]),$intake);
            $sealed=(new LateDiscountFamilyFiscalAllocationJournal([]))
                ->lockedForFiscal($this->db,$intake,$this->approvalId);
            $plan=$sealed['plan'];
            $target=$plan['invoices'][$invoice]??null;
            if(!is_array($target) || !is_int($target['fiscal_reduction_cents']??null)
                || $target['fiscal_reduction_cents']<1) {
                throw new \DomainException('UC090 family fiscal original is not allocated for correction.');
            }
            $source=$sealed['family_quote']['family_source']['invoices'][$invoice]??null;
            if(!is_array($source) || $target['original_total_cents']!==
                LateDiscountFamilyData::cents($source['header']['TOTAL']??null)) {
                throw new \DomainException('UC090 family fiscal original changed after allocation.');
            }
            // All affected original F1s must belong to the locked membership.
            $familyMembers=$sealed['family_quote']['affected_enrollment_ids'];
            foreach($familyMembers as $member) {
                if (!isset($members[$member])) {
                    throw new \DomainException('UC090 newly discovered shared invoice member is not locked.');
                }
            }
            $repo=new ManualPaymentInvoiceRepository();
            $original=$repo->findByUuid($this->db,$invoice,true);
            $originalRecord=$repo->findLatestFiscalRecordByUuid($this->db,$invoice,true);
            if(!is_array($original) || !is_array($originalRecord)
                || ($original['ESTAT_FACTURA']??null)!=='ISSUED'
                || ($original['TIPUS_FACTURA']??null)!=='F1'
                || LateDiscountFamilyData::cents($original['TOTAL']??null)!==$target['original_total_cents']) {
                throw new \DomainException('UC090 original F1 unavailable for approved family correction.');
            }
            (new FiscalCorrectionSourceGuard())->assertUsable($original,$originalRecord);
            $row=LateDiscountFamilyData::one($this->db,
                'SELECT UUID_EVENT,ACTION,RESULT,RESOURCE_TYPE,RESOURCE_ID,SOURCE_ENVIRONMENT,'
                .'ACTOR_TYPE,CHANGESET_JSON FROM sif_audit_event WHERE UUID_EVENT=? LIMIT 2 FOR UPDATE',
                [$this->decisionEventUuid]);
            $change=LateDiscountFamilyData::decode($row['CHANGESET_JSON']??null,65536);
            $approvalEvidence=$change['approval_evidence']??null;
            if ($row===null || ($row['UUID_EVENT']??null)!==$this->decisionEventUuid
                || ($row['ACTION']??null)!=='FISCAL_CORRECTION_CLASSIFIED'
                || ($row['RESULT']??null)!=='SUCCEEDED'
                || ($row['RESOURCE_TYPE']??null)!=='FACTURA'
                || ($row['RESOURCE_ID']??null)!==$invoice
                || strtoupper((string)($row['SOURCE_ENVIRONMENT']??''))!=='DEVELOPMENT'
                || ($row['ACTOR_TYPE']??null)!=='INTERNAL_USER'
                || !is_array($approvalEvidence)
                || strlen(trim((string)($approvalEvidence['legal_basis']??'')))<12
                || strlen(trim((string)($approvalEvidence['business_facts']??'')))<12
                || !LateDiscountFamilyData::hash($change['source_fingerprint']??null)
                || !LateDiscountFamilyData::hash($change['correction_fingerprint']??null)
                || $change['correction_fingerprint']!==
                    (new RectificationDecisionFingerprint())->calculate($this->correction)) {
                throw new \DomainException('UC090 family invoice lacks its own recorded UC074 classification.');
            }
            $class=$this->decisions->resolve($this->db,$this->decisionEventUuid,
                $invoice,$this->correction);
            if (($class['decision']??null)!=='RECTIFICATION'
                || ($class['source_uc']??null)!=='UC-74'
                || !in_array($class['invoice_type']??null,['R1','R3','R4'],true)
                || !in_array($class['rectification_mode']??null,['DIFERENCIES','SUBSTITUCIO'],true)
                || ($this->correction['mode']??null)!==$class['rectification_mode']
                || ($class['source_fingerprint']??null)!==
                    (new FiscalCorrectionSourceFingerprint())->calculate($original,$originalRecord)) {
                throw new \DomainException('UC090 family fiscal classification is not bound to the correct F1.');
            }
            $result=[
                'status'=>'HUMAN_FISCAL_CLASSIFICATION_APPROVED',
                'case_id'=>$this->approvalId,
                'invoice_uuid'=>$invoice,
                'commercial_grant_status'=>'COMMERCIAL_APPROVAL_RECORDED_FISCAL_REVIEW',
                'approved_reduction_cents'=>$target['fiscal_reduction_cents'],
                'grant_fingerprint'=>hash('sha256',$sealed['plan_hash'].'|'.$plan['grant_fingerprint']),
                'fiscal_approval_fingerprint'=>hash('sha256',$this->decisionEventUuid.'|'
                    .$change['source_fingerprint'].'|'.$change['correction_fingerprint']),
                'human_fiscal_approval_verified'=>true,
                'fiscal_effect_authorized'=>true,'financial_effect_authorized'=>false,
                'correction'=>$this->correction,'classification'=>$class,
            ];
            if($this->db->commit()!==true||$this->db->inTransaction()) {
                throw new \RuntimeException('UC090 family fiscal source commit ACK unknown.');
            }
            return $result;
        }catch(\Throwable $error){
            if($started&&$this->db->inTransaction()){
                try {if($this->db->rollBack()!==true||$this->db->inTransaction())
                    throw new \RuntimeException('rollback');}
                catch(\Throwable){throw new \RuntimeException('UC090 family fiscal source rollback unknown.',0,$error);}
            }
            throw $error;
        }
    }
}
