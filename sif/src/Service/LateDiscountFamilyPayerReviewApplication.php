<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * Read-only UC090 post-fiscal family review: confirms every UC005 correction
 * and every CHARGE owner before offering any per-owner money allocation.
 * No customer choice or effect is created by this command.
 */
final class LateDiscountFamilyPayerReviewApplication
{
    public function __construct(private \PDO $db,private array $roles) {}

    public function preview(array $actor,array $p):array
    {
        if(array_keys($p)!==['intake_request_id','approval_id','id_insc','uuid_payment']){
            throw new \InvalidArgumentException('UC090 family payer input shape invalid.');
        }
        LateDiscountPayerContext::uuid($p['intake_request_id']);
        LateDiscountPayerContext::uuid($p['uuid_payment']);
        LateDiscountPayerContext::token($p['approval_id'],100);
        $id=LateDiscountFamilyData::id($p['id_insc']??null);
        if($this->db->inTransaction())throw new \LogicException('UC090 family payer review owns its SIF transaction.');
        $discovery=LateDiscountFamilyData::rows($this->db,
            "SELECT DISTINCT fl2.SOURCE_ID FROM factura_linia fl1 JOIN factura f ON f.UUID_FACTURA=fl1.UUID_FACTURA "
            ."JOIN factura_linia fl2 ON fl2.UUID_FACTURA=fl1.UUID_FACTURA "
            ."WHERE fl1.SOURCE_TYPE='INSCRIPCIO' AND fl1.SOURCE_ID=? "
            ."AND f.TIPUS_FACTURA='F1' AND fl2.SOURCE_TYPE='INSCRIPCIO' "
            ."AND fl2.TOTAL>0 ORDER BY fl2.SOURCE_ID LIMIT 301",[(string)$id]);
        $members=[$id=>true];
        foreach($discovery as $row)$members[LateDiscountFamilyData::id($row['SOURCE_ID']??null)]=true;
        ksort($members,SORT_NUMERIC);
        try {
            if($this->db->beginTransaction()!==true||!$this->db->inTransaction()){
                throw new \RuntimeException('UC090 family payer review BEGIN unavailable.');
            }
            foreach(array_keys($members) as $member){
                (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db,$member);
            }
            $intake=(new LateDiscountPostpaymentRequestEvidenceReader())
                ->inspect($this->db,$p['intake_request_id'],$id,$p['uuid_payment']);
            (new LateDiscountPostpaymentCaseAccess($this->roles,'UC090_SETTLE_FAMILY_PAYER'))
                ->allowed($this->db,(string)($actor['actor_id']??''),
                    (array)($actor['roles']??[]),$intake);
            $sealed=(new LateDiscountFamilyFiscalAllocationJournal([]))
                ->lockedForFiscal($this->db,$intake,$p['approval_id']);
            foreach($sealed['family_quote']['affected_enrollment_ids'] as $member){
                if(!isset($members[$member])){
                    throw new \DomainException('UC090 family payer source added an unlocked participant.');
                }
            }
            $candidate=(new LateDiscountFamilyPayerReconciliation())
                ->inspect($this->db,$p['approval_id'],$intake,$sealed);
            if(($candidate['financial_effect_authorized']??null)!==false
                || ($candidate['customer_consent_verified']??null)!==false
                || ($candidate['family_fiscal_complete']??null)!==true) {
                throw new \DomainException('UC090 family candidate cannot create financial entitlement.');
            }
            if($this->db->rollBack()!==true||$this->db->inTransaction()) {
                throw new \RuntimeException('UC090 family payer preview rollback not confirmed.');
            }
            return $candidate;
        }catch(\Throwable $error){
            if($this->db->inTransaction()){
                try {if($this->db->rollBack()!==true||$this->db->inTransaction())
                    throw new \RuntimeException('rollback');}
                catch(\Throwable){throw new \RuntimeException('UC090 payer review connection status uncertain.',0,$error);}
            }
            throw $error;
        }
    }
}
