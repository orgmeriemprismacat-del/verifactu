<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/** Owner-reviewed, draft-only N:M cash-lot custody; never an executable payout. */
final class LateDiscountFamilyPayerAllocationApplication
{
    public function __construct(private \PDO $db,private array $roles) {}

    public function run(array $actor,array $input):array
    {
        $p=self::parse($input);
        if($this->db->inTransaction())throw new \LogicException('UC090 owner allocation must own transaction.');
        $openIdentity=null;$privateProof=null;
        if($p['action']==='mandate-open'){
            if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
                ||getenv('SIF_UC090_FAMILY_PAYER_CONSENT_DEV_ENABLED')!=='1'){
                throw new \DomainException('UC090 family mandate disabled.');
            }
            $mandateRoles=array_values(array_filter(array_map('trim',explode(',',
                (string)(getenv('SIF_UC090_FAMILY_PAYER_MANDATE_ROLES')?:'')))));
            if($mandateRoles===[]||array_intersect($mandateRoles,(array)($actor['roles']??[]))===[]){
                throw new \DomainException('UC090 separate mandate administrator role denied.');
            }
            $openIdentity=LateDiscountPayerIdentity::forAdministration($this->db,
                $p['identity_binding_id']);
            $openIdentity->assertControlsPayerKey($p['payer_party_key']);
            $config=require dirname(__DIR__,2).'/config/discount-evidence.php';
            $privateProof=(new LateDiscountFamilyPayerPrivateMandateStaging(
                LateDiscountPayerRuntime::storage(),(string)($config['private_root']??'')))
                ->publish($p['mandate_id'],$p['evidence_base64']);
            $privateProof['ttl_seconds']=$p['ttl_seconds'];
            $privateProof['review_statement']=$p['review_statement'];
        }
        $discovered=LateDiscountFamilyData::rows($this->db,
            "SELECT DISTINCT fl2.SOURCE_ID FROM factura_linia fl1 JOIN factura f ON f.UUID_FACTURA=fl1.UUID_FACTURA "
            ."JOIN factura_linia fl2 ON fl2.UUID_FACTURA=fl1.UUID_FACTURA "
            ."WHERE fl1.SOURCE_TYPE='INSCRIPCIO' AND fl1.SOURCE_ID=? "
            ."AND f.TIPUS_FACTURA='F1' AND fl2.SOURCE_TYPE='INSCRIPCIO' "
            ."AND fl2.TOTAL>0 ORDER BY fl2.SOURCE_ID LIMIT 301",[(string)$p['id_insc']]);
        $members=[$p['id_insc']=>true];
        foreach($discovered as $row)$members[LateDiscountFamilyData::id($row['SOURCE_ID']??null)]=true;
        ksort($members,SORT_NUMERIC);
        $commitAttempted=false;
        try {
            if($this->db->beginTransaction()!==true||!$this->db->inTransaction()){
                throw new \RuntimeException('UC090 owner allocation BEGIN unknown.');
            }
            foreach(array_keys($members) as $member){
                (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db,$member);
            }
            $intake=(new LateDiscountPostpaymentRequestEvidenceReader())
                ->inspect($this->db,$p['intake_request_id'],$p['id_insc'],$p['uuid_payment']);
            $journal=new LateDiscountFamilyPayerAllocationJournal($this->roles);
            if($p['action']==='status'){
                $result=$journal->status($this->db,$actor,$intake,$p['approval_id']);
            }elseif($p['action']==='payer-preview'){
                $result=$journal->payerPreview($this->db,$actor,$intake,
                    $p['approval_id'],$p['payer_party_key']);
            }elseif(in_array($p['action'],['mandate-open','mandate-status'],true)){
                if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
                    ||getenv('SIF_UC090_FAMILY_PAYER_CONSENT_DEV_ENABLED')!=='1'){
                    throw new \DomainException('UC090 family mandate status disabled.');
                }
                $roleNames=array_values(array_filter(array_map('trim',explode(',',
                    (string)(getenv('SIF_UC090_FAMILY_PAYER_MANDATE_ROLES')?:'')))));
                (new LateDiscountPostpaymentCaseAccess($roleNames,'UC090_AUTHORIZE_PAYER'))
                    ->allowed($this->db,(string)($actor['actor_id']??''),
                        (array)($actor['roles']??[]),$intake);
                $choiceJournal=new LateDiscountFamilyPayerChoiceJournal();
                if($p['action']==='mandate-status'){
                    $result=$choiceJournal->staffStatus($this->db,$intake,
                        $p['approval_id'],$p['payer_party_key'],
                        LateDiscountPayerRuntime::storage());
                }else{
                    $slice=$journal->payerPreview($this->db,$actor,$intake,
                        $p['approval_id'],$p['payer_party_key']);
                    $result=$choiceJournal->open($this->db,$intake,$p['approval_id'],
                        $slice,$openIdentity,LateDiscountPayerRuntime::storage(),
                        $privateProof,(string)$actor['actor_id']);
                }
            }else{
                $sealed=(new LateDiscountFamilyFiscalAllocationJournal([]))
                    ->lockedForFiscal($this->db,$intake,$p['approval_id']);
                foreach($sealed['family_quote']['affected_enrollment_ids'] as $member){
                    if(!isset($members[$member])){
                        throw new \DomainException('UC090 newly bound participant cannot escape FLOW lock.');
                    }
                }
                if($p['action']==='preview'){
                    $draft=$journal->preview($this->db,$actor,$intake,
                        $p['approval_id'],$p['assignments']);
                    $result=[
                        'status'=>'FAMILY_PAYER_ALLOCATION_PREVIEW',
                        'case_id'=>$p['approval_id'],
                        'allocation_fingerprint'=>$draft['allocation_fingerprint'],
                        'source_fingerprint'=>$draft['source_fingerprint'],
                        'total_candidate_surplus_cents'=>$draft['total_candidate_surplus_cents'],
                        'by_payer_candidate_cents'=>$draft['by_payer_candidate_cents'],
                        'selected_fund_lot_count'=>count($draft['selected_fund_lots']),
                        'financial_effect_authorized'=>false,
                    ];
                }else{
                    $result=$journal->capture($this->db,$actor,$intake,
                        $p['approval_id'],$p['assignments'],
                        $p['expected_allocation_fingerprint']);
                }
            }
            if(in_array($p['action'],['capture','mandate-open'],true)){
                $commitAttempted=true;
                if($this->db->commit()!==true||$this->db->inTransaction()){
                    throw new \RuntimeException('UC090 owner allocation COMMIT outcome unknown.');
                }
            }elseif($this->db->rollBack()!==true||$this->db->inTransaction()){
                throw new \RuntimeException('UC090 owner allocation preview rollback unknown.');
            }
            return $result;
        }catch(\Throwable $error){
            if($this->db->inTransaction()){
                try{
                    if($this->db->rollBack()!==true||$this->db->inTransaction())throw new \RuntimeException('rollback');
                }catch(\Throwable){
                    throw new \RuntimeException('UC090 owner allocation transaction uncertain.',0,$error);
                }
            }
            if($commitAttempted)throw new \RuntimeException('UC090 owner allocation COMMIT uncertain; query original request.',0,$error);
            throw $error;
        }
    }

    public static function parse(array $input):array
    {
        if(!in_array($input['action']??null,['preview','capture','status','payer-preview','mandate-open','mandate-status'],true)){
            throw new \InvalidArgumentException('UC090 owner allocation action unsupported.');
        }
        $keys=['action','intake_request_id','approval_id','id_insc','uuid_payment'];
        if(in_array($input['action'],['payer-preview','mandate-open','mandate-status'],true)){
            $keys[]='payer_party_key';
            if($input['action']==='mandate-open'){
                array_push($keys,'identity_binding_id','mandate_id',
                    'ttl_seconds','evidence_base64','review_statement');
            }
        }elseif($input['action']!=='status'){
            $keys[]='assignments';
            if($input['action']==='capture')$keys[]='expected_allocation_fingerprint';
        }
        $found=array_keys($input);sort($keys,SORT_STRING);sort($found,SORT_STRING);
        if($keys!==$found)throw new \InvalidArgumentException('UC090 owner allocation unexpected fields.');
        LateDiscountPayerContext::uuid($input['intake_request_id']);
        LateDiscountPayerContext::uuid($input['uuid_payment']);
        LateDiscountPayerContext::token($input['approval_id'],100);
        $input['id_insc']=LateDiscountFamilyData::id($input['id_insc']);
        if(in_array($input['action'],['payer-preview','mandate-open','mandate-status'],true)){
            if(!is_string($input['payer_party_key'])
                || preg_match('/^verified-receipt-[a-f0-9]{64}$/D',$input['payer_party_key'])!==1){
                throw new \InvalidArgumentException('UC090 exact original-payer key required.');
            }
            if($input['action']==='mandate-open'){
                if(!is_string($input['identity_binding_id'])
                    ||preg_match('/^[A-Za-z0-9._:-]{1,120}$/D',$input['identity_binding_id'])!==1
                    ||!is_string($input['mandate_id'])
                    ||!is_string($input['evidence_base64'])
                    ||strlen($input['evidence_base64'])>2796204
                    ||!is_int($input['ttl_seconds'])
                    ||$input['ttl_seconds']<60||$input['ttl_seconds']>604800
                    ||!is_string($input['review_statement'])
                    ||strlen(trim($input['review_statement']))<30
                    ||strlen($input['review_statement'])>2000){
                    throw new \InvalidArgumentException('UC090 family mandate requires complete private proof and review.');
                }
                LateDiscountPayerContext::uuid($input['mandate_id']);
            }
        }elseif($input['action']!=='status'){
            if(!is_array($input['assignments'])||!array_is_list($input['assignments'])
                ||count($input['assignments'])>300)throw new \InvalidArgumentException('UC090 owner allocation requires bounded list.');
            foreach($input['assignments'] as $row){
                if(!is_array($row)||array_keys($row)!==['uuid_movement','return_cents']
                    ||!is_string($row['uuid_movement'])
                    ||!is_int($row['return_cents'])||$row['return_cents']<1){
                    throw new \InvalidArgumentException('UC090 owner allocation requires exact payer-source and integer cents.');
                }
                LateDiscountFamilyData::uuid($row['uuid_movement']);
            }
        }
        if($input['action']==='capture')LateDiscountFamilyData::hash($input['expected_allocation_fingerprint']);
        return $input;
    }
}
