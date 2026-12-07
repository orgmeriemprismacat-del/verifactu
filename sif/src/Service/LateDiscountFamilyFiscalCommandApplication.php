<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * Recoverable UC090 multi-F1 fiscal command. Each UC005 invoice is committed
 * separately; an interrupted family stays PARTIAL and CANNOT unlock money.
 * No generic multi-invoice SQL transaction is falsely claimed to be atomic.
 */
final class LateDiscountFamilyFiscalCommandApplication
{
    public function __construct(
        private \PDO $db,private array $config,private array $roles
    ) {}

    public function run(array $actor,array $input):array
    {
        $p=self::parse($input);
        if($this->db->inTransaction())throw new \LogicException('UC090 family UC005 command owns transactions.');
        $status=$this->status($actor,$p);
        if($p['action']==='status')return $status;
        if($status['status']==='FISCAL_CORRECTION_RECORDED') {
            if($p['action']==='confirm'
                && $status['fingerprint']===$p['expected_fingerprint']
                && $status['uc090_binding_fingerprint']===$p['expected_binding_fingerprint']) {
                $status['reused']=true;
                return $status;
            }
            if($p['action']==='preview')return $status;
            throw new \DomainException('UC090 family fiscal replay differs from the existing UC005 ACK.');
        }
        $handoff=LateDiscountFamilyFiscalRuntime::make(
            $this->db,$this->config,$actor,$this->roles,$p);
        // Preserve the authenticated transport request ID per invoice;
        // the deterministic UC005 correlation identifies case+invoice.
        if($p['action']==='preview') {
            $prepared=$handoff->preview($actor,$p['approval_id'],$p['invoice_uuid']);
            if(($prepared['financial_effect_authorized']??null)!==false
                || !is_string($prepared['fingerprint']??null)
                || !is_string($prepared['uc090_binding_fingerprint']??null)) {
                throw new \DomainException('UC090 family UC005 preview not certified.');
            }
            return [
                'status'=>'FAMILY_FISCAL_PREVIEW',
                'case_id'=>$p['approval_id'],'invoice_uuid'=>$p['invoice_uuid'],
                'fingerprint'=>$prepared['fingerprint'],
                'uc090_binding_fingerprint'=>$prepared['uc090_binding_fingerprint'],
                'approved_reduction_cents'=>$prepared['approved_reduction_cents'],
                'financial_effect_authorized'=>false,'fiscal_effect_authorized'=>false,
            ];
        }
        $issued=$handoff->confirm($actor,$p['approval_id'],$p['invoice_uuid'],
            $p['expected_fingerprint'],$p['expected_binding_fingerprint']);
        if(($issued['financial_effect_authorized']??null)!==false) {
            throw new \DomainException('UC090 UC005 confirmation must never create money.');
        }
        $done=$this->status($actor,$p);
        if(($done['status']??null)!=='FISCAL_CORRECTION_RECORDED'
            || ($done['fingerprint']??null)!==$p['expected_fingerprint']
            || ($done['uc090_binding_fingerprint']??null)!==$p['expected_binding_fingerprint']) {
            throw new \RuntimeException('UC090 canonical UC005 family ACK unknown; inspect status before retry.');
        }
        $done['reused']=false;
        return $done;
    }

    private function status(array $actor,array $p):array
    {
        $locate=LateDiscountFamilyData::one($this->db,
            'SELECT REQUEST_ID,ID_INSC,UUID_PAYMENT FROM uc090_postpayment_request WHERE REQUEST_ID=? LIMIT 2',
            [$p['intake_request_id']]);
        if($locate===null || ($locate['REQUEST_ID']??null)!==$p['intake_request_id']
            || LateDiscountFamilyData::id($locate['ID_INSC']??null)!==$p['id_insc']
            || LateDiscountFamilyData::uuid($locate['UUID_PAYMENT']??null)!==$p['uuid_payment']) {
            throw new \DomainException('UC090 fiscal status is not part of this immutable intake.');
        }
        $members=[$p['id_insc']=>true];
        $discovery=LateDiscountFamilyData::rows($this->db,
            "SELECT DISTINCT fl2.SOURCE_ID FROM factura_linia fl1 JOIN factura f "
            ."ON f.UUID_FACTURA=fl1.UUID_FACTURA JOIN factura_linia fl2 "
            ."ON fl2.UUID_FACTURA=fl1.UUID_FACTURA WHERE fl1.SOURCE_TYPE='INSCRIPCIO' "
            ."AND fl1.SOURCE_ID=? AND f.TIPUS_FACTURA='F1' "
            ."AND fl2.SOURCE_TYPE='INSCRIPCIO' AND fl2.TOTAL>0 "
            ."ORDER BY fl2.SOURCE_ID LIMIT 301",[(string)$p['id_insc']]);
        foreach($discovery as $row)$members[LateDiscountFamilyData::id($row['SOURCE_ID']??null)]=true;
        ksort($members,SORT_NUMERIC);
        try {
            if($this->db->beginTransaction()!==true||!$this->db->inTransaction()){
                throw new \RuntimeException('UC090 fiscal recovery BEGIN unknown.');
            }
            foreach(array_keys($members) as $member){
                (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db,$member);
            }
            $intake=(new LateDiscountPostpaymentRequestEvidenceReader())
                ->inspect($this->db,$p['intake_request_id'],$p['id_insc'],$p['uuid_payment']);
            (new LateDiscountPostpaymentCaseAccess($this->roles,'UC090_EXECUTE_FAMILY_FISCAL'))
                ->allowed($this->db,(string)($actor['actor_id']??''),
                    (array)($actor['roles']??[]),$intake);
            $sealed=(new LateDiscountFamilyFiscalAllocationJournal([]))
                ->lockedForFiscal($this->db,$intake,$p['approval_id']);
            foreach($sealed['family_quote']['affected_enrollment_ids'] as $member){
                if(!isset($members[$member])){
                    throw new \DomainException('UC090 shared participant entered the fiscal family without FLOW mutex.');
                }
            }
            $reader=new LateDiscountFamilyFiscalAckReader();
            $states=[];$complete=0;$required=0;
            foreach($sealed['plan']['invoices'] as $invoice=>$row){
                if($row['fiscal_reduction_cents']<=0)continue;
                ++$required;
                $result=$reader->inspect($this->db,$p['approval_id'],$invoice,$sealed);
                if($result['status']==='FISCAL_CORRECTION_RECORDED')++$complete;
                $states[$invoice]=$result;
            }
            $current=$states[$p['invoice_uuid']]??null;
            if(!is_array($current))throw new \DomainException('UC090 fiscal request does not target an approved invoice.');
            $current['family_status']=$complete===$required
                ? 'FAMILY_FISCAL_CORRECTIONS_COMPLETE'
                : ($complete===0?'FAMILY_FISCAL_NOT_STARTED':'FAMILY_FISCAL_PARTIAL_REVIEW');
            $current['family_invoice_required']=$required;
            $current['family_invoice_completed']=$complete;
            $current['all_fiscal_corrections_recorded']=$complete===$required;
            $current['financial_effect_authorized']=false;
            if($this->db->rollBack()!==true||$this->db->inTransaction()){
                throw new \RuntimeException('UC090 family fiscal status rollback unknown.');
            }
            return $current;
        }catch(\Throwable $error){
            if($this->db->inTransaction()){
                try{if($this->db->rollBack()!==true||$this->db->inTransaction())
                    throw new \RuntimeException('rollback');}
                catch(\Throwable){throw new \RuntimeException('UC090 family fiscal recovery uncertain.',0,$error);}
            }
            throw $error;
        }
    }

    public static function parse(array $p):array
    {
        if(!in_array($p['action']??null,['preview','confirm','status'],true)){
            throw new \InvalidArgumentException('UC090 family fiscal action unsupported.');
        }
        $keys=['action','intake_request_id','approval_id','id_insc','uuid_payment','invoice_uuid'];
        if($p['action']!=='status'){
            array_push($keys,'classification_event_uuid','correction');
            if($p['action']==='confirm'){
                array_push($keys,'expected_fingerprint','expected_binding_fingerprint');
            }
        }
        $actual=array_keys($p);sort($actual,SORT_STRING);sort($keys,SORT_STRING);
        if($actual!==$keys)throw new \InvalidArgumentException('UC090 family fiscal request fields are incomplete.');
        LateDiscountPayerContext::uuid($p['intake_request_id']);
        LateDiscountPayerContext::uuid($p['uuid_payment']);
        LateDiscountPayerContext::token($p['approval_id'],100);
        $p['id_insc']=LateDiscountFamilyData::id($p['id_insc']??null);
        $p['invoice_uuid']=LateDiscountFamilyData::uuid($p['invoice_uuid']);
        if($p['action']!=='status'){
            $p['classification_event_uuid']=LateDiscountFamilyData::uuid($p['classification_event_uuid']);
            if(!is_array($p['correction'])||$p['correction']===[]||array_is_list($p['correction'])){
                throw new \InvalidArgumentException('UC090 family correction must be recorded with UC074 evidence.');
            }
            if($p['action']==='confirm'){
                LateDiscountFamilyData::hash($p['expected_fingerprint']);
                LateDiscountFamilyData::hash($p['expected_binding_fingerprint']);
            }
        }
        return $p;
    }
}
