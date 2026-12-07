<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/** Source capture is not a price decision, invoice correction or money command. */
final class LateDiscountFamilyScopeApplication
{
    public function __construct(private \PDO $db,private array $roles) {}

    public function run(array $actor,array $command):array
    {
        $p=self::input($command);
        if($this->db->inTransaction())throw new \LogicException('UC090 family scope command owns its transaction.');
        // Discover all enrollments on every affected original before locking.
        // Never acquire an additional FLOW mutex after locking fiscal rows.
        $pre=LateDiscountFamilyData::rows($this->db,
            "SELECT DISTINCT fl2.SOURCE_ID FROM factura_linia fl1 JOIN factura f ON f.UUID_FACTURA=fl1.UUID_FACTURA "
            ."JOIN factura_linia fl2 ON fl2.UUID_FACTURA=fl1.UUID_FACTURA WHERE fl1.SOURCE_TYPE='INSCRIPCIO' AND fl1.SOURCE_ID=? "
            ."AND f.TIPUS_FACTURA='F1' AND fl2.SOURCE_TYPE='INSCRIPCIO' AND fl2.TOTAL>0 ORDER BY fl2.SOURCE_ID LIMIT 301",[(string)$p['id_insc']]);
        $members=[$p['id_insc']=>true];
        foreach($pre as $row)$members[LateDiscountFamilyData::id($row['SOURCE_ID']??null)]=true;
        ksort($members,SORT_NUMERIC);
        $commitAttempted=false;
        try {
            if($this->db->beginTransaction()!==true||!$this->db->inTransaction())throw new \RuntimeException('UC090 family scope BEGIN unknown.');
            foreach(array_keys($members) as $id)(new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db,$id);
            $intake=(new LateDiscountPostpaymentRequestEvidenceReader())->inspect($this->db,$p['intake_request_id'],$p['id_insc'],$p['uuid_payment']);
            (new LateDiscountPostpaymentCaseAccess($this->roles,'UC090_AUTHORIZE_PRICE'))->allowed(
                $this->db,(string)($actor['actor_id']??''),(array)($actor['roles']??[]),$intake);
            $journal=new LateDiscountFamilyContractScopeJournal();
            if($p['action']==='status'){
                $quote=$journal->readFrozen($this->db,$intake);
                $result=$journal->response($quote,true);
            } else {
                $quote=$journal->preview($this->db,$intake);
                foreach($quote['affected_enrollment_ids'] as $id)if(!isset($members[$id]))throw new \DomainException('UC090 shared family membership changed before locking.');
                if($p['action']==='capture'){
                    $result=$journal->capture($this->db,$actor,$this->roles,$intake,$p['expected_quote_hash']);
                }else{
                    $result=$journal->response($quote,false);
                    $result['status']='FAMILY_CONTRACT_PREVIEW';
                }
                $result['invoices']=[];
                foreach($quote['family_source']['invoices'] as $uuid=>$invoice){
                    $result['invoices'][]=['invoice_uuid'=>$uuid,'attributed_net_cents'=>$invoice['target_coverage_cents']];
                }
            }
            if($p['action']==='capture'){
                $commitAttempted=true;
                if($this->db->commit()!==true||$this->db->inTransaction())throw new \RuntimeException('UC090 family scope COMMIT outcome unknown.');
            }else{
                if($this->db->rollBack()!==true||$this->db->inTransaction())throw new \RuntimeException('UC090 family scope read rollback unknown.');
            }
            return $result;
        }catch(\Throwable $error){
            if($this->db->inTransaction()){
                try{if($this->db->rollBack()!==true||$this->db->inTransaction())throw new \RuntimeException('rollback');}
                catch(\Throwable){throw new \RuntimeException('UC090 family scope transaction uncertain; discard connection.',0,$error);}
            }
            if($commitAttempted)throw new \RuntimeException('UC090 family scope commit ACK unknown; query the same intake before repeating.',0,$error);
            throw $error;
        }
    }

    public static function input(array $p):array
    {
        $keys=['action','intake_request_id','id_insc','uuid_payment'];
        if(($p['action']??null)==='capture')$keys[]='expected_quote_hash';
        $actual=array_keys($p);sort($actual);sort($keys);
        if($actual!==$keys||!in_array($p['action']??null,['preview','capture','status'],true))throw new \InvalidArgumentException('UC090 family scope input shape invalid.');
        $p['intake_request_id']=LateDiscountPayerContext::uuid($p['intake_request_id']??null);
        $p['uuid_payment']=LateDiscountPayerContext::uuid($p['uuid_payment']??null);
        if(!is_int($p['id_insc']??null))throw new \InvalidArgumentException('UC090 family enrollment must be an integer.');
        $p['id_insc']=LateDiscountFamilyData::id($p['id_insc']);
        if($p['action']==='capture')LateDiscountFamilyData::hash($p['expected_quote_hash']??null);
        return $p;
    }
}
