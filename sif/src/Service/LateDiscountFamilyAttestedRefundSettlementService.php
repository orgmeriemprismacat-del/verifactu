<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * UC090 N:M refund: ONLY registry of an independently signed, already
 * completed bank return. Never instructs the bank to pay a beneficiary.
 * Original locked F1 lots are consumed exactly, not by generic FIFO.
 */
final class LateDiscountFamilyAttestedRefundSettlementService
{
    public function __construct(private \PDO $db,
        private DiscountEvidencePrivateStorage $storage,
        private array $roles,private array $bankConfig)
    {
        if($roles===[]||!array_is_list($roles)||in_array('EXTERNAL_CAMPUS',$roles,true)){
            throw new \LogicException('UC090 independent family refund roles missing.');
        }
    }

    public function run(array $actor,array $input):array
    {
        $p=self::parse($input);
        if($this->db->inTransaction()
            ||!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            ||getenv('SIF_UC090_FAMILY_REFUND_SETTLEMENT_DEV_ENABLED')!=='1'
            ||getenv('SIF_UC090_FAMILY_SETTLEMENT_PREVIEW_DEV_ENABLED')!=='1'){
            throw new \LogicException('UC090 family REFUND settlement disabled.');
        }
        $case=$p['case_id'];
        $pre=LateDiscountFamilyData::one($this->db,
            'SELECT CASE_ID,ID_INSC,IDENTITY_BINDING_ID FROM uc090_family_payer_case '
            .'WHERE CASE_ID=? LIMIT 2',[$case]);
        if($pre===null||($pre['CASE_ID']??null)!==$case){
            throw new \DomainException('UC090 family original payer refund case unavailable.');
        }
        $id=LateDiscountFamilyData::id($pre['ID_INSC']??null);
        $identity=LateDiscountPayerIdentity::forAdministration($this->db,
            (string)($pre['IDENTITY_BINDING_ID']??''));
        $linked=LateDiscountFamilyData::rows($this->db,
            "SELECT DISTINCT fl2.SOURCE_ID FROM factura_linia fl1 "
            ."JOIN factura f ON f.UUID_FACTURA=fl1.UUID_FACTURA "
            ."JOIN factura_linia fl2 ON fl2.UUID_FACTURA=fl1.UUID_FACTURA "
            ."WHERE fl1.SOURCE_TYPE='INSCRIPCIO' AND fl1.SOURCE_ID=? "
            ."AND f.TIPUS_FACTURA='F1' AND fl2.SOURCE_TYPE='INSCRIPCIO' "
            ."AND fl2.TOTAL>0 ORDER BY fl2.SOURCE_ID LIMIT 301",[(string)$id]);
        $members=[$id=>true];
        foreach($linked as $row)$members[LateDiscountFamilyData::id($row['SOURCE_ID']??null)]=true;
        ksort($members,SORT_NUMERIC);
        $commitAttempted=false;
        try{
            if($this->db->beginTransaction()!==true||!$this->db->inTransaction()){
                throw new \RuntimeException('UC090 family REFUND BEGIN unknown.');
            }
            foreach(array_keys($members) as $member){
                (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db,$member);
            }
            $caseRow=LateDiscountFamilyData::one($this->db,
                'SELECT * FROM uc090_family_payer_case WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
            if($caseRow===null||(string)($caseRow['ID_INSC']??'')!==(string)$id
                ||($caseRow['IDENTITY_BINDING_ID']??null)!==$identity->bindingId()
                ||($caseRow['STATUS']??null)!=='CHOICE_RECORDED_PENDING_SETTLEMENT'){
                throw new \DomainException('UC090 family refund case changed during locks.');
            }
            $request=LateDiscountFamilyData::uuid($caseRow['REQUEST_ID']??null);
            $anchor=LateDiscountFamilyData::one($this->db,
                'SELECT UUID_PAYMENT FROM uc090_postpayment_request '
                .'WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',[$request]);
            $intake=(new LateDiscountPostpaymentRequestEvidenceReader())->inspect(
                $this->db,$request,$id,LateDiscountFamilyData::uuid($anchor['UUID_PAYMENT']??null));
            (new LateDiscountPostpaymentCaseAccess($this->roles,'UC090_SETTLE_FAMILY_REFUND'))
                ->allowed($this->db,(string)($actor['actor_id']??''),
                    (array)($actor['roles']??[]),$intake);
            $choice=(new LateDiscountFamilyPayerChoiceJournal())->view(
                $this->db,$case,$identity,$this->storage);
            if(($choice['choice']??null)!=='REFUND'
                ||($choice['status']??null)!=='CHOICE_RECORDED_PENDING_SETTLEMENT'
                ||($choice['payer_consent_verified']??null)!==true){
                throw new \DomainException('UC090 payer did not choose REFUND.');
            }
            $terminal=$this->terminal($case);
            if($terminal!==null){
                if($p['action']!=='status'&&$p['action']!=='confirm'){
                    throw new \DomainException('UC090 externally refunded case cannot be previewed again.');
                }
                if($terminal['SETTLEMENT_REQUEST_ID']!==$p['request_id']){
                    throw new \DomainException('UC090 existing bank refund has another immutable request.');
                }
                $result=$this->verifyTerminal($terminal,$case,$choice);
                if($this->db->rollBack()!==true||$this->db->inTransaction()){
                    throw new \RuntimeException('UC090 family REFUND status release unknown.');
                }
                return $result+['reused'=>true];
            }
            if($p['action']==='status'){
                if($this->db->rollBack()!==true||$this->db->inTransaction()){
                    throw new \RuntimeException('UC090 REFUND pending status rollback unknown.');
                }
                return ['case_id'=>$case,'status'=>'REFUND_AWAITING_CANONICAL_LEDGER',
                    'bank_refund_executed_by_this_service'=>false,
                    'financial_effect_authorized'=>false];
            }
            // Preview retrieves the original independent bank REQUEST_ID;
            // neither the browser nor Secretary may invent a bank reference.
            $bankRequest=$p['request_id']??null;
            if($bankRequest===null){
                $original=LateDiscountFamilyData::one($this->db,
                    'SELECT SETTLEMENT_REQUEST_ID FROM uc090_family_refund_attestation '
                    .'WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
                $bankRequest=LateDiscountFamilyData::uuid(
                    $original['SETTLEMENT_REQUEST_ID']??null);
            }
            $external=(new LateDiscountFamilyExternalRefundAttestation())->locked(
                $this->db,$case,$bankRequest,$this->bankConfig);
            $bank=$external['values'];
            $plan=(new LateDiscountFamilyPayerSettlementPreviewApplication(
                $this->db,$this->storage,$this->roles))->inspectLocked(
                    $actor,$case,$identity,$members);
            if(($plan['choice']??null)!=='REFUND'
                ||($plan['status']??null)!=='FAMILY_EXACT_MONEY_PLAN_PENDING_EXECUTION'
                ||($plan['bank_refund_confirmed']??null)!==false
                ||$plan['plan_hash']!==$bank['plan_hash']
                ||LateDiscountFamilyData::cents($bank['amount'])!==$plan['amount_cents']
                ||$bank['case_id']!==$case
                ||$bank['payer_party_key']!==$caseRow['PAYER_PARTY_KEY']){
                throw new \DomainException('UC090 bank refund differs from frozen multi-invoice payer plan.');
            }
            $review=self::fingerprint($case,$plan['plan_hash'],$external['hash']);
            if($p['action']==='preview'){
                if($this->db->rollBack()!==true||$this->db->inTransaction()){
                    throw new \RuntimeException('UC090 bank confirmation preview rollback unknown.');
                }
                return ['case_id'=>$case,'status'=>'FAMILY_REFUND_CONFIRMED_READY_PREVIEW',
                    'amount_cents'=>$plan['amount_cents'],'invoice_count'=>$plan['invoice_count'],
                    'plan_hash'=>$plan['plan_hash'],'bank_attestation_hash'=>$external['hash'],
                    'settlement_request_id'=>$bankRequest,
                    'preview_fingerprint'=>$review,'refund_registered'=>false,
                    'bank_refund_executed_by_this_service'=>false,
                    'financial_effect_authorized'=>false];
            }
            if(!hash_equals($review,$p['expected_fingerprint'])){
                throw new \DomainException('UC090 signed bank refund or approved preview changed.');
            }
            $idempotency='UC090|FAMILY|REFUND|'.hash('sha256',$case);
            $allocations=[];
            foreach($plan['plan']['invoices'] as $invoice){
                $allocations[]=['uuid_factura'=>$invoice['invoice_uuid'],
                    'amount'=>LateDiscountFamilyData::money($invoice['amount_cents']),
                    'allocation_type'=>'INVOICE_REFUND'];
            }
            // Canonical UC028/PaymentService must persist the actual confirmed
            // external return before exact monetary consumption is recorded.
            $payload=[
                'idempotency_key'=>$idempotency,'movement_type'=>'REFUND',
                'method'=>$bank['external_source']==='REDSYS_PROVIDER_VERIFIED'
                    ?'REDSYS':'TRANSFERENCIA',
                'source_channel'=>'INTRANET',
                'amount'=>LateDiscountFamilyData::money($plan['amount_cents']),
                'movement_date'=>LateDiscountBankSettlementClock::localMovementDate(
                    $bank['movement_date']),
                'provider_ref'=>'UC090-'.hash('sha256',$bank['external_reference']),
                'reference'=>$bank['external_reference'],'bank'=>$bank['bank_name'],
                'allocations'=>$allocations,
                'notes'=>'UC090 independently confirmed family bank return',
                'refund_evidence_hash'=>$external['hash'],
                'refund_beneficiary_hash'=>hash('sha256',$bank['payer_party_key']),
                'refund_plan_hash'=>$plan['plan_hash'],
            ];
            $verified=null;
            $payments=new PaymentService(new TransactionRunner($this->db),
                new PaymentPayloadValidator(),
                new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
            $posted=$payments->registerPaymentInTransaction(
                $this->db,$payload,
                function(\PDO $db,array $normalized,array $payment)use($plan,&$verified):void{
                    $uuid=LateDiscountFamilyData::uuid($payment['uuid_payment']??null);
                    $verified=(new LateDiscountFamilyExactFundExitWriter())->persist(
                        $db,$plan['plan'],$uuid,$plan['plan_hash']);
                }
            );
            $uuid=LateDiscountFamilyData::uuid($posted['uuid_payment']??null);
            if(!is_array($verified)
                ||($verified['status']??null)!=='FAMILY_EXACT_CANONICAL_FUND_EFFECT_RECORDED'
                ||$verified['effect_uuid']!==$uuid
                ||$verified['amount_cents']!==$plan['amount_cents']){
                throw new \DomainException('UC090 bank-confirmed refund lacks exact canonical origin exits.');
            }
            $payment=LateDiscountFamilyData::one($this->db,
                'SELECT IDEMPOTENCY_KEY,TIPUS_MOVIMENT,ESTAT,IMPORT,'
                .'DATA_MOVIMENT,PROVIDER_REF,REFERENCIA_BANCARIA,BANK_NAME,METODE '
                .'FROM payment_transaction WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE',[$uuid]);
            if($payment===null||$payment['IDEMPOTENCY_KEY']!==$idempotency
                ||$payment['TIPUS_MOVIMENT']!=='REFUND'
                ||$payment['ESTAT']!=='CONFIRMED'
                ||LateDiscountFamilyData::cents($payment['IMPORT'])!==$plan['amount_cents']
                ||$payment['PROVIDER_REF']!==$payload['provider_ref']
                ||$payment['REFERENCIA_BANCARIA']!==$bank['external_reference']
                ||$payment['BANK_NAME']!==$bank['bank_name']
                ||$payment['METODE']!==$payload['method']){
                throw new \DomainException('UC090 SIF REFUND not bound to independent bank attestation.');
            }
            LateDiscountBankSettlementClock::assertSamePostedTime(
                $payment['DATA_MOVIMENT'],$bank['movement_date']);
            $cert=[
                'version'=>'UC090_FAMILY_REFUND_TERMINAL_V1','case_id'=>$case,
                'settlement_request_id'=>$p['request_id'],'choice'=>'REFUND',
                'amount_cents'=>$plan['amount_cents'],'plan_hash'=>$plan['plan_hash'],
                'plan'=>$plan['plan'],'refund_uuid'=>$uuid,
                'effect_hash'=>$verified['evidence_hash'],
                'bank_attestation_hash'=>$external['hash'],
                'bank_receipt_hash'=>$bank['bank_receipt_sha256'],
                'payer_party_key'=>$caseRow['PAYER_PARTY_KEY'],
                'external_ref_hash'=>hash('sha256',$bank['external_reference']),
            ];
            $json=LateDiscountFamilyData::json($cert);
            LateDiscountFamilyData::write($this->db,
                'INSERT INTO uc090_family_settlement_outcome '
                .'(CASE_ID,SETTLEMENT_REQUEST_ID,CHOICE_OPTION,PLAN_HASH,EFFECT_UUID,'
                .'CERTIFICATE_JSON,CERTIFICATE_HASH,STATUS) '
                ."VALUES (?,?,?,?,?,?,?,'CANONICAL_EFFECTS_RECORDED')",
                [$case,$p['request_id'],'REFUND',$plan['plan_hash'],$uuid,
                    $json,hash('sha256',$json)]);
            $event=hash('sha256','UC090|FAMILY|SETTLEMENT_VERIFIED|'.$case);
            LateDiscountFamilyData::write($this->db,
                'INSERT INTO uc090_family_notification_outbox '
                .'(EVENT_KEY,CASE_ID,EVENT_TYPE,EVIDENCE_HASH,STATUS,ATTEMPTS) '
                ."VALUES (?,?,'SETTLEMENT_VERIFIED',?,'PENDING',0)",
                [$event,$case,hash('sha256',$json)]);
            (new SifAuditEventRepository())->append($this->db,[
                'request_id'=>$p['request_id'],'correlation_id'=>$case,
                'action'=>'UC090_FAMILY_REFUND_REGISTERED','result'=>'SUCCEEDED',
                'resource_type'=>'PAYMENT','resource_id'=>$uuid,
                'source_environment'=>'DEVELOPMENT','source_channel'=>'INTERNAL_API',
                'actor_type'=>'INTERNAL_USER','actor_id'=>$actor['actor_id'],
                'actor_role'=>array_values(array_intersect($actor['roles'],$this->roles))[0],
                'reason_code'=>'POSTPAY_VERIFIED_FAMILY_PAYER_REFUND',
                'after_hash'=>hash('sha256',$json),
                'changeset'=>['case_id'=>$case,'plan_hash'=>$plan['plan_hash'],
                    'refund_uuid_payment'=>$uuid,'amount_cents'=>$plan['amount_cents'],
                    'bank_attestation_hash'=>$external['hash'],
                    'bank_refund_executed_by_this_service'=>false],
            ]);
            $commitAttempted=true;
            if($this->db->commit()!==true||$this->db->inTransaction()){
                throw new \RuntimeException('UC090 family refund COMMIT ACK unknown.');
            }
            return ['case_id'=>$case,'status'=>'CANONICAL_EFFECTS_RECORDED',
                'choice'=>'REFUND','refund_uuid_payment'=>$uuid,
                'amount_cents'=>$plan['amount_cents'],'plan_hash'=>$plan['plan_hash'],
                'notification_queued'=>true,'bank_refund_executed_by_this_service'=>false,
                'financial_effect_authorized'=>false,'reused'=>false];
        }catch(\Throwable $e){
            if($this->db->inTransaction()){
                try{
                    if($this->db->rollBack()!==true||$this->db->inTransaction())throw new \RuntimeException('rollback');
                }catch(\Throwable){
                    throw new \RuntimeException('UC090 refund connection status uncertain.',0,$e);
                }
            }
            if($commitAttempted)throw new \RuntimeException('UC090 refund COMMIT ACK uncertain; status original request.',0,$e);
            throw $e;
        }
    }

    private function terminal(string $case):?array
    {
        return LateDiscountFamilyData::one($this->db,
            'SELECT * FROM uc090_family_settlement_outcome WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
    }

    private function verifyTerminal(array $row,string $case,array $choice):array
    {
        if(($row['CASE_ID']??null)!==$case
            ||($row['STATUS']??null)!=='CANONICAL_EFFECTS_RECORDED'
            ||($row['CHOICE_OPTION']??null)!=='REFUND'
            ||!hash_equals(LateDiscountFamilyData::hash($row['CERTIFICATE_HASH']??null),
                hash('sha256',(string)($row['CERTIFICATE_JSON']??'')))){
            throw new \DomainException('UC090 family bank refund certificate tampered.');
        }
        $cert=LateDiscountFamilyData::decode($row['CERTIFICATE_JSON']??null);
        if(($cert['version']??null)!=='UC090_FAMILY_REFUND_TERMINAL_V1'
            ||($cert['case_id']??null)!==$case
            ||($cert['refund_uuid']??null)!==$row['EFFECT_UUID']
            ||($cert['plan_hash']??null)!==$row['PLAN_HASH']
            ||($cert['settlement_request_id']??null)!==$row['SETTLEMENT_REQUEST_ID']
            ||($cert['payer_party_key']??null)!==$choice['payer_party_key']){
            throw new \DomainException('UC090 family refund result detached from payer.');
        }
        $bank=(new LateDiscountFamilyExternalRefundAttestation())->locked(
            $this->db,$case,$cert['settlement_request_id'],$this->bankConfig);
        if($bank['hash']!==$cert['bank_attestation_hash']
            ||$bank['values']['plan_hash']!==$cert['plan_hash']
            ||LateDiscountFamilyData::cents($bank['values']['amount'])!==$cert['amount_cents']){
            throw new \DomainException('UC090 terminal bank refund proof changed.');
        }
        // A copied terminal certificate cannot substitute a current
        // canonical REFUND with the original bank/provider claims.
        $registered=LateDiscountFamilyData::one($this->db,
            'SELECT UUID_PAYMENT,IDEMPOTENCY_KEY,TIPUS_MOVIMENT,ESTAT,IMPORT,'
            .'DATA_MOVIMENT,PROVIDER_REF,REFERENCIA_BANCARIA,BANK_NAME,METODE '
            .'FROM payment_transaction WHERE UUID_PAYMENT=? LIMIT 2 FOR UPDATE',
            [$cert['refund_uuid']]);
        $bankValues=$bank['values'];
        if($registered===null
            ||($registered['UUID_PAYMENT']??null)!==$cert['refund_uuid']
            ||($registered['IDEMPOTENCY_KEY']??null)!==
                'UC090|FAMILY|REFUND|'.hash('sha256',$case)
            ||($registered['TIPUS_MOVIMENT']??null)!=='REFUND'
            ||($registered['ESTAT']??null)!=='CONFIRMED'
            ||LateDiscountFamilyData::cents($registered['IMPORT']??null)!==$cert['amount_cents']
            ||($registered['PROVIDER_REF']??null)!==
                'UC090-'.hash('sha256',$bankValues['external_reference'])
            ||($registered['REFERENCIA_BANCARIA']??null)!==$bankValues['external_reference']
            ||($registered['BANK_NAME']??null)!==$bankValues['bank_name']
            ||($registered['METODE']??null)!==
                ($bankValues['external_source']==='REDSYS_PROVIDER_VERIFIED'
                    ?'REDSYS':'TRANSFERENCIA')){
            throw new \DomainException('UC090 previously registered bank REFUND changed.');
        }
        LateDiscountBankSettlementClock::assertSamePostedTime(
            $registered['DATA_MOVIMENT'],$bankValues['movement_date']);
        $effect=(new LateDiscountFamilyExactFundExitWriter())->verify(
            $this->db,$cert['plan'],$cert['refund_uuid'],$cert['plan_hash']);
        if($effect['evidence_hash']!==$cert['effect_hash']
            ||$effect['amount_cents']!==$cert['amount_cents']){
            throw new \DomainException('UC090 family recorded refund money lineage inconsistent.');
        }
        $outbox=LateDiscountFamilyData::one($this->db,
            'SELECT EVENT_KEY,EVIDENCE_HASH,STATUS FROM uc090_family_notification_outbox '
            .'WHERE CASE_ID=? AND EVENT_TYPE=? LIMIT 2 FOR UPDATE',
            [$case,'SETTLEMENT_VERIFIED']);
        if($outbox===null
            ||$outbox['EVENT_KEY']!==hash('sha256','UC090|FAMILY|SETTLEMENT_VERIFIED|'.$case)
            ||$outbox['EVIDENCE_HASH']!==$row['CERTIFICATE_HASH']){
            throw new \DomainException('UC090 bank refund terminal outbox missing.');
        }
        return ['case_id'=>$case,'status'=>'CANONICAL_EFFECTS_RECORDED',
            'choice'=>'REFUND','refund_uuid_payment'=>$cert['refund_uuid'],
            'amount_cents'=>$cert['amount_cents'],'plan_hash'=>$cert['plan_hash'],
            'notification_queued'=>true,'notification_status'=>$outbox['STATUS'],
            'bank_refund_executed_by_this_service'=>false,
            'financial_effect_authorized'=>false];
    }

    private static function parse(array $p):array
    {
        if(!in_array($p['action']??null,['preview','confirm','status'],true)){
            throw new \InvalidArgumentException('UC090 family refund action invalid.');
        }
        $keys=['action','case_id'];
        if($p['action']!=='preview')$keys[]='request_id';
        if($p['action']==='confirm')$keys[]='expected_fingerprint';
        $found=array_keys($p);sort($found,SORT_STRING);sort($keys,SORT_STRING);
        if($found!==$keys||!is_string($p['case_id']??null)
            ||preg_match('/^UC090\.FAMILY\.[a-f0-9]{64}$/D',$p['case_id'])!==1){
            throw new \InvalidArgumentException('UC090 family refund input shape invalid.');
        }
        if($p['action']!=='preview')LateDiscountFamilyData::uuid($p['request_id']);
        if($p['action']==='confirm')LateDiscountFamilyData::hash($p['expected_fingerprint']);
        return $p;
    }
    private static function fingerprint(string $case,string $planHash,string $bankHash):string
    {
        return LateDiscountFamilyData::digest([
            'version'=>'UC090_FAMILY_REFUND_REVIEW_V1','case_id'=>$case,
            'plan_hash'=>$planHash,'bank_attestation_hash'=>$bankHash,
            'choice'=>'REFUND',
        ]);
    }
}
