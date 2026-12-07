<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/** Isolated HMAC CAMPUS front for the already approved UC090 family payer case. */
final class LateDiscountFamilyPayerChoiceApplication
{
    public function __construct(private \PDO $db,
        private DiscountEvidencePrivateStorage $storage) {}

    public function identityForCase(string $case,array $claims):LateDiscountPayerIdentity
    {
        LateDiscountPayerContext::token($case,100);
        if (!str_starts_with($case,'UC090.FAMILY.')
            || array_keys($claims)!==['provider','origin','provider_subject_id']
            || ($claims['provider']??null)!=='MOODLE') {
            throw new \DomainException('UC090 family case requires an authenticated campus payer.');
        }
        $row=LateDiscountFamilyData::one($this->db,
            'SELECT c.IDENTITY_BINDING_ID FROM uc090_family_payer_case c '
            .'JOIN fiscal_document_identity_binding i ON i.IDENTITY_BINDING_ID=c.IDENTITY_BINDING_ID '
            .'WHERE c.CASE_ID=? AND i.PROVIDER=? AND i.PROVIDER_ORIGIN=? '
            .'AND i.PROVIDER_SUBJECT_ID=? AND i.STATUS=\'VERIFIED\' '
            .'AND i.REVOKED_AT IS NULL AND i.VALID_UNTIL>UTC_TIMESTAMP(6) LIMIT 2',
            [$case,$claims['provider'],$claims['origin'],$claims['provider_subject_id']]);
        if ($row===null || !is_string($row['IDENTITY_BINDING_ID']??null)) {
            throw new \DomainException('UC090 family payer has no verified campus identity.');
        }
        return LateDiscountPayerIdentity::fromCampus($this->db,
            ['identity_binding_id'=>$row['IDENTITY_BINDING_ID']]+$claims);
    }

    public function run(array $command,LateDiscountPayerIdentity $identity,
        string $transportRequest):array
    {
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC090_FAMILY_PAYER_CONSENT_DEV_ENABLED')!=='1'
            || $this->db->inTransaction()) {
            throw new \LogicException('UC090 family payer portal disabled or transaction already held.');
        }
        LateDiscountPayerContext::uuid($transportRequest);
        $case=$command['case_id']??null;
        if(!is_string($case)||!str_starts_with($case,'UC090.FAMILY.')) {
            throw new \InvalidArgumentException('UC090 portal requires a family payer case.');
        }
        $row=LateDiscountFamilyData::one($this->db,
            'SELECT ID_INSC FROM uc090_family_payer_case WHERE CASE_ID=? LIMIT 2',[$case]);
        $id=LateDiscountFamilyData::id($row['ID_INSC']??null);
        $linked=LateDiscountFamilyData::rows($this->db,
            "SELECT DISTINCT fl2.SOURCE_ID FROM factura_linia fl1 "
            ."JOIN factura f ON f.UUID_FACTURA=fl1.UUID_FACTURA "
            ."JOIN factura_linia fl2 ON fl2.UUID_FACTURA=fl1.UUID_FACTURA "
            ."WHERE fl1.SOURCE_TYPE='INSCRIPCIO' AND fl1.SOURCE_ID=? "
            ."AND f.TIPUS_FACTURA='F1' AND fl2.SOURCE_TYPE='INSCRIPCIO' "
            ."AND fl2.TOTAL>0 ORDER BY fl2.SOURCE_ID LIMIT 301",[(string)$id]);
        $members=[$id=>true];
        foreach($linked as $member)$members[LateDiscountFamilyData::id($member['SOURCE_ID']??null)]=true;
        ksort($members,SORT_NUMERIC);
        $commitAttempted=false;
        try {
            if ($this->db->beginTransaction()!==true||!$this->db->inTransaction()) {
                throw new \RuntimeException('UC090 family payer BEGIN failed.');
            }
            foreach(array_keys($members) as $member) {
                (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db,$member);
            }
            $j=new LateDiscountFamilyPayerChoiceJournal();
            if (($command['action']??null)==='view') {
                $result=$j->view($this->db,$case,$identity,$this->storage);
            } elseif (($command['action']??null)==='choose') {
                $j->choose($this->db,$case,$identity,$this->storage,
                    $command['request_id'],$command['choice'],
                    $command['expected_fingerprint'],$command['terms_version'],
                    $transportRequest);
                $result=$j->view($this->db,$case,$identity,$this->storage);
            } else {
                throw new \InvalidArgumentException('UC090 unsupported family payer command.');
            }
            if (($result['settlement_ready']??null)!==false
                || ($result['financial_effect_authorized']??null)!==false
                || !in_array($result['status']??null,
                    ['AWAITING_CHOICE','CHOICE_RECORDED_PENDING_SETTLEMENT'],true)) {
                throw new \DomainException('UC090 family customer choice produced unsupported effect.');
            }
            if ($command['action']==='choose') {
                $commitAttempted=true;
                if ($this->db->commit()!==true||$this->db->inTransaction()) {
                    throw new \RuntimeException('UC090 family choice COMMIT ACK unknown.');
                }
            }elseif($this->db->rollBack()!==true||$this->db->inTransaction()){
                throw new \RuntimeException('UC090 family choice read release unknown.');
            }
            // Only expose the same minimal contract as the existing portal.
            return ['case_id'=>$case,'status'=>$result['status'],
                'amount_cents'=>$result['candidate_cents'],'currency'=>'EUR',
                'terms_version'=>$result['terms_version'],'terms'=>$result['terms'],
                'view_fingerprint'=>$result['view_fingerprint'],
                'choice'=>$result['choice'],'reused'=>$result['reused'],
                'financial_effect_authorized'=>false,
                'notification_dispatched_by_this_call'=>false];
        }catch(\Throwable $error){
            if($this->db->inTransaction()){
                try {
                    if($this->db->rollBack()!==true||$this->db->inTransaction()){
                        throw new \RuntimeException('rollback');
                    }
                }catch(\Throwable){
                    throw new \RuntimeException('UC090 family payer transaction uncertain; discard connection.',0,$error);
                }
            }
            if($commitAttempted){
                throw new \RuntimeException('UC090 family consent ACK unknown; view the original case, never submit a new choice.',0,$error);
            }
            throw $error;
        }
    }
}
