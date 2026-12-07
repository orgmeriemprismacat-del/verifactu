<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/** HMAC staff entrypoint for the explicit family per-line fiscal split. */
final class LateDiscountFamilyFiscalAllocationApplication
{
    public function __construct(private \PDO $db, private array $roles) {}

    public function run(array $actor,array $input):array
    {
        $p=self::parse($input);
        if ($this->db->inTransaction()) {
            throw new \LogicException('UC090 family fiscal plan must own its SIF transaction.');
        }
        $discovery=LateDiscountFamilyData::rows($this->db,
            "SELECT DISTINCT fl2.SOURCE_ID FROM factura_linia fl1 JOIN factura f ON f.UUID_FACTURA=fl1.UUID_FACTURA "
            ."JOIN factura_linia fl2 ON fl2.UUID_FACTURA=fl1.UUID_FACTURA WHERE fl1.SOURCE_TYPE='INSCRIPCIO' "
            ."AND fl1.SOURCE_ID=? AND f.TIPUS_FACTURA='F1' AND fl2.SOURCE_TYPE='INSCRIPCIO' "
            ."AND fl2.TOTAL>0 ORDER BY fl2.SOURCE_ID LIMIT 301",[(string)$p['id_insc']]);
        $members=[$p['id_insc']=>true];
        foreach($discovery as $item)$members[LateDiscountFamilyData::id($item['SOURCE_ID']??null)]=true;
        ksort($members,SORT_NUMERIC);
        $commitAttempted=false;
        try {
            if($this->db->beginTransaction()!==true||!$this->db->inTransaction()){
                throw new \RuntimeException('UC090 family fiscal plan BEGIN unconfirmed.');
            }
            foreach(array_keys($members) as $id) {
                (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db,$id);
            }
            $intake=(new LateDiscountPostpaymentRequestEvidenceReader())
                ->inspect($this->db,$p['intake_request_id'],$p['id_insc'],$p['uuid_payment']);
            $journal=new LateDiscountFamilyFiscalAllocationJournal($this->roles);
            if ($p['action']==='status') {
                $result=$journal->status($this->db,$actor,$intake,$p['approval_id']);
            } else {
                $result=$journal->preview($this->db,$actor,$intake,$p['approval_id'],
                    $p['allocation'],$p['unbilled_reduction_cents']);
                if ($p['action']==='capture') {
                    if (!hash_equals($p['expected_plan_fingerprint'],$result['plan_fingerprint'])) {
                        throw new \DomainException('UC090 displayed fiscal split changed before confirmation.');
                    }
                    // Before write, ensure no newly-discovered member exists:
                    // a parallel PACK/GRUP change cannot add an unlocked payer.
                    $family=(new LateDiscountFamilyContractScopeJournal())
                        ->findCurrentQuote($this->db,$intake);
                    foreach($family['affected_enrollment_ids'] as $member) {
                        if (!isset($members[$member])) {
                            throw new \DomainException('UC090 family participant entered after FLOW locks.');
                        }
                    }
                    $result=$journal->capture($this->db,$actor,$intake,$p['approval_id'],
                        $p['allocation'],$p['unbilled_reduction_cents'],
                        $p['expected_plan_fingerprint']);
                } else {
                    $result=[
                        'status'=>'FAMILY_FISCAL_ALLOCATION_PREVIEW',
                        'plan_fingerprint'=>$result['plan_fingerprint'],
                        'fiscal_invoice_changes'=>$this->visibleChanges($result['plan']),
                        'unbilled_reduction_cents'=>$result['plan']['unbilled_reduction_cents'],
                        'fiscal_effect_authorized'=>false,'financial_effect_authorized'=>false,
                    ];
                }
            }
            if ($p['action']==='capture') {
                $commitAttempted=true;
                if ($this->db->commit()!==true||$this->db->inTransaction()) {
                    throw new \RuntimeException('UC090 family fiscal allocation commit ACK unknown.');
                }
            } elseif ($this->db->rollBack()!==true||$this->db->inTransaction()) {
                throw new \RuntimeException('UC090 family fiscal allocation preview rollback unknown.');
            }
            return $result;
        } catch(\Throwable $e) {
            if ($this->db->inTransaction()) {
                try {
                    if ($this->db->rollBack()!==true||$this->db->inTransaction()) {
                        throw new \RuntimeException('rollback incomplete');
                    }
                } catch(\Throwable) {
                    throw new \RuntimeException('UC090 family fiscal allocation transaction uncertain.',0,$e);
                }
            }
            if ($commitAttempted) {
                throw new \RuntimeException('UC090 fiscal allocation COMMIT uncertain; query existing REQUEST_ID.',0,$e);
            }
            throw $e;
        }
    }

    private function visibleChanges(array $plan):array
    {
        $result=[];
        foreach($plan['invoices'] as $uuid=>$row){
            if($row['fiscal_reduction_cents']>0){
                $result[]=['invoice_uuid'=>$uuid,
                    'fiscal_reduction_cents'=>$row['fiscal_reduction_cents'],
                    'after_total_cents'=>$row['after_total_cents']];
            }
        }
        return $result;
    }

    public static function parse(array $p):array
    {
        if (!isset($p['action']) || !in_array($p['action'],['preview','capture','status'],true)) {
            throw new \InvalidArgumentException('UC090 family fiscal plan action unavailable.');
        }
        $keys=['action','intake_request_id','approval_id','id_insc','uuid_payment'];
        if ($p['action']!=='status') {
            array_push($keys,'allocation','unbilled_reduction_cents');
            if ($p['action']==='capture') $keys[]='expected_plan_fingerprint';
        }
        $actual=array_keys($p);sort($keys,SORT_STRING);sort($actual,SORT_STRING);
        if($keys!==$actual)throw new \InvalidArgumentException('UC090 family fiscal plan contains unexpected fields.');
        LateDiscountPayerContext::uuid($p['intake_request_id']);
        LateDiscountPayerContext::uuid($p['uuid_payment']);
        LateDiscountPayerContext::token($p['approval_id'],100);
        $p['id_insc']=LateDiscountFamilyData::id($p['id_insc']??null);
        if ($p['action']!=='status') {
            if (!is_array($p['allocation'])||!array_is_list($p['allocation'])
                || count($p['allocation'])>300) {
                throw new \InvalidArgumentException('UC090 family fiscal line allocation must be a bounded list.');
            }
            LateDiscountFamilyData::integer($p['unbilled_reduction_cents']);
        }
        if($p['action']==='capture'){
            LateDiscountFamilyData::hash($p['expected_plan_fingerprint']);
        }
        return $p;
    }
}
