<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CreditBalanceRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\ManualPaymentInvoiceRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * UC090 family payer CREDIT_BALANCE. Produces canonical UC029 credit and
 * exact per-F1 CREDIT_CREATE fund exits in the same SIF transaction, followed
 * by immutable certificate, audit and pending notification. Never refunds.
 * A returned 503 after COMMIT must be recovered by STATUS with the same ID.
 */
final class LateDiscountFamilyCreditSettlementService
{
    public function __construct(
        private \PDO $db,
        private DiscountEvidencePrivateStorage $storage,
        private array $roles
    ) {
        if ($roles === [] || !array_is_list($roles) || in_array('EXTERNAL_CAMPUS',$roles,true)) {
            throw new \LogicException('UC090 independent family credit policy missing.');
        }
    }

    public function run(array $actor,array $input):array
    {
        $p=self::parse($input);
        if ($this->db->inTransaction() || !in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC090_FAMILY_CREDIT_SETTLEMENT_DEV_ENABLED')!=='1'
            || getenv('SIF_UC090_FAMILY_SETTLEMENT_PREVIEW_DEV_ENABLED')!=='1') {
            throw new \LogicException('UC090 family credit settlement disabled.');
        }
        $case=$p['case_id'];
        if ($p['action']==='preview') {
            $plan=(new LateDiscountFamilyPayerSettlementPreviewApplication(
                $this->db,$this->storage,$this->roles))->preview($actor,
                ['action'=>'preview','case_id'=>$case]);
            if(($plan['choice']??null)!=='CREDIT_BALANCE') {
                throw new \DomainException('UC090 customer did not choose credit.');
            }
            $fp=self::fingerprint($case,$plan['plan_hash'],$p['holder_name']);
            return ['case_id'=>$case,'status'=>'FAMILY_CREDIT_READY_PREVIEW',
                'amount_cents'=>$plan['amount_cents'],'invoice_count'=>$plan['invoice_count'],
                'plan_hash'=>$plan['plan_hash'],'preview_fingerprint'=>$fp,
                'credit_recorded'=>false,'financial_effect_authorized'=>false];
        }
        // Principal resolution must remain outside the SIF transaction.
        $pre=LateDiscountFamilyData::one($this->db,
            'SELECT CASE_ID,ID_INSC,IDENTITY_BINDING_ID FROM uc090_family_payer_case '
            .'WHERE CASE_ID=? LIMIT 2',[$case]);
        if($pre===null||($pre['CASE_ID']??null)!==$case) {
            throw new \DomainException('UC090 family credit case unavailable.');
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
        foreach($linked as $row) $members[LateDiscountFamilyData::id($row['SOURCE_ID']??null)]=true;
        ksort($members,SORT_NUMERIC);
        $commitAttempted=false;
        try {
            if($this->db->beginTransaction()!==true||!$this->db->inTransaction()){
                throw new \RuntimeException('UC090 family credit BEGIN unknown.');
            }
            foreach(array_keys($members) as $member){
                (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db,$member);
            }
            $caseRow=LateDiscountFamilyData::one($this->db,
                'SELECT * FROM uc090_family_payer_case WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
            if($caseRow===null || (string)($caseRow['ID_INSC']??'')!==(string)$id
                ||($caseRow['IDENTITY_BINDING_ID']??null)!==$identity->bindingId()
                ||($caseRow['STATUS']??null)!=='CHOICE_RECORDED_PENDING_SETTLEMENT'){
                throw new \DomainException('UC090 family credit case changed.');
            }
            $request=LateDiscountFamilyData::uuid($caseRow['REQUEST_ID']??null);
            $payment=LateDiscountFamilyData::one($this->db,
                'SELECT UUID_PAYMENT FROM uc090_postpayment_request WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',
                [$request]);
            $intake=(new LateDiscountPostpaymentRequestEvidenceReader())->inspect(
                $this->db,$request,$id,LateDiscountFamilyData::uuid($payment['UUID_PAYMENT']??null));
            (new LateDiscountPostpaymentCaseAccess($this->roles,'UC090_SETTLE_FAMILY_CREDIT'))
                ->allowed($this->db,(string)($actor['actor_id']??''),
                    (array)($actor['roles']??[]),$intake);
            // Live identity/representation and original byte-identical private
            // consent are rechecked, never a staff-supplied consent boolean.
            $choice=(new LateDiscountFamilyPayerChoiceJournal())
                ->view($this->db,$case,$identity,$this->storage);
            if(($choice['choice']??null)!=='CREDIT_BALANCE'
                ||($choice['status']??null)!=='CHOICE_RECORDED_PENDING_SETTLEMENT'
                ||($choice['payer_consent_verified']??null)!==true){
                throw new \DomainException('UC090 family payer did not authorize credit.');
            }
            $terminal=$this->terminal($case);
            if($terminal!==null){
                if($p['request_id']!==($terminal['SETTLEMENT_REQUEST_ID']??null)){
                    throw new \DomainException('UC090 family credit already belongs to another request.');
                }
                $res=$this->verifyTerminal($terminal,$case,$choice);
                if($this->db->rollBack()!==true||$this->db->inTransaction()){
                    throw new \RuntimeException('UC090 read-only credit terminal release unknown.');
                }
                return $res+['reused'=>true];
            }
            if($p['action']==='status'){
                if($this->db->rollBack()!==true||$this->db->inTransaction()){
                    throw new \RuntimeException('UC090 credit status rollback unknown.');
                }
                return ['case_id'=>$case,'status'=>'CHOICE_RECORDED_PENDING_SETTLEMENT',
                    'credit_recorded'=>false,'financial_effect_authorized'=>false];
            }
            $principal=$identity->lockCurrent($this->db);
            [$kind,$nif]=self::holder($principal);
            $plan=(new LateDiscountFamilyPayerSettlementPreviewApplication(
                $this->db,$this->storage,$this->roles))->inspectLocked(
                    $actor,$case,$identity,$members);
            if(($plan['status']??null)!=='FAMILY_EXACT_MONEY_PLAN_PENDING_EXECUTION'
                ||($plan['choice']??null)!=='CREDIT_BALANCE'
                ||!hash_equals(self::fingerprint(
                    $case,$plan['plan_hash'],$p['holder_name']
                ),$p['expected_fingerprint'])){
                throw new \DomainException('UC090 family credit approved preview changed.');
            }
            $creditIdempotency='UC090|FAMILY|CREDIT|'.hash('sha256',$case);
            // Reuse canonical UC029 writer to enforce its money precision,
            // holder payload and idempotency; omit source_enrollment_id so
            // its generic FIFO hook NEVER creates an uncontrolled fund exit.
            $credit=new CreditBalanceService(
                new TransactionRunner($this->db),
                new CreditBalanceRepository(new UuidGenerator()),
                new ManualPaymentInvoiceRepository(),new CreditBalancePayloadBuilder(),
                new PaymentPayloadValidator(),
                new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator())
            );
            $created=$credit->createCreditInTransaction($this->db,[
                'holder_type'=>$kind,'holder_name'=>$p['holder_name'],
                'holder_nif_cif'=>$nif,
                'amount'=>LateDiscountFamilyData::money($plan['amount_cents']),
                'source_type'=>'UC090_FAMILY','source_id'=>$id,
                'idempotency_key'=>$creditIdempotency,
                'correlation_id'=>hash('sha256','UC090|FAMILY|'.$case),
            ]);
            $uuid=LateDiscountFamilyData::uuid($created['uuid_credit']??null);
            $verified=(new LateDiscountFamilyExactFundExitWriter())->persist(
                $this->db,$plan['plan'],$uuid,$plan['plan_hash']);
            if(($verified['status']??null)!=='FAMILY_EXACT_CANONICAL_FUND_EFFECT_RECORDED'
                ||$verified['amount_cents']!==$plan['amount_cents']
                ||$verified['effect_uuid']!==$uuid) {
                throw new \DomainException('UC090 canonical UC029 family funds incomplete.');
            }
            $cert=[
                'version'=>'UC090_FAMILY_CREDIT_TERMINAL_V1','case_id'=>$case,
                'settlement_request_id'=>$p['request_id'],'choice'=>'CREDIT_BALANCE',
                'amount_cents'=>$plan['amount_cents'],
                'plan_hash'=>$plan['plan_hash'],'plan'=>$plan['plan'],
                'credit_uuid'=>$uuid,'effect_hash'=>$verified['evidence_hash'],
                'payer_party_key'=>$caseRow['PAYER_PARTY_KEY'],
                'holder_type'=>$kind,'holder_tax_fingerprint'=>hash('sha256',$nif),
                'holder_name_fingerprint'=>hash('sha256',$p['holder_name']),
            ];
            $certJson=LateDiscountFamilyData::json($cert);
            LateDiscountFamilyData::write($this->db,
                'INSERT INTO uc090_family_settlement_outcome '
                .'(CASE_ID,SETTLEMENT_REQUEST_ID,CHOICE_OPTION,PLAN_HASH,EFFECT_UUID,'
                .'CERTIFICATE_JSON,CERTIFICATE_HASH,STATUS) '
                ."VALUES (?,?,?,?,?,?,?,'CANONICAL_EFFECTS_RECORDED')",
                [$case,$p['request_id'],'CREDIT_BALANCE',$plan['plan_hash'],
                    $uuid,$certJson,hash('sha256',$certJson)]);
            $event=hash('sha256','UC090|FAMILY|SETTLEMENT_VERIFIED|'.$case);
            LateDiscountFamilyData::write($this->db,
                'INSERT INTO uc090_family_notification_outbox '
                .'(EVENT_KEY,CASE_ID,EVENT_TYPE,EVIDENCE_HASH,STATUS,ATTEMPTS) '
                ."VALUES (?,?,'SETTLEMENT_VERIFIED',?,'PENDING',0)",
                [$event,$case,hash('sha256',$certJson)]);
            (new SifAuditEventRepository())->append($this->db,[
                'request_id'=>$p['request_id'],'correlation_id'=>$case,
                'action'=>'UC090_FAMILY_CREDIT_SETTLED','result'=>'SUCCEEDED',
                'resource_type'=>'CREDIT_BALANCE','resource_id'=>$uuid,
                'source_environment'=>'DEVELOPMENT','source_channel'=>'INTERNAL_API',
                'actor_type'=>'INTERNAL_USER','actor_id'=>$actor['actor_id'],
                'actor_role'=>array_values(array_intersect($actor['roles'],$this->roles))[0],
                'reason_code'=>'POSTPAY_VERIFIED_FAMILY_PAYER_CREDIT',
                'after_hash'=>hash('sha256',$certJson),
                'changeset'=>[
                    'case_id'=>$case,'plan_hash'=>$plan['plan_hash'],
                    'effect_uuid'=>$uuid,'invoice_count'=>$plan['invoice_count'],
                    'amount_cents'=>$plan['amount_cents'],
                    'customer_choice'=>'CREDIT_BALANCE',
                ],
            ]);
            $commitAttempted=true;
            if($this->db->commit()!==true||$this->db->inTransaction()){
                throw new \RuntimeException('UC090 family credit COMMIT ACK unknown.');
            }
            return ['case_id'=>$case,'status'=>'CANONICAL_EFFECTS_RECORDED',
                'choice'=>'CREDIT_BALANCE','uuid_credit'=>$uuid,
                'amount_cents'=>$plan['amount_cents'],'plan_hash'=>$plan['plan_hash'],
                'notification_queued'=>true,'financial_effect_authorized'=>false,
                'reused'=>false];
        }catch(\Throwable $e){
            if($this->db->inTransaction()){
                try{
                    if($this->db->rollBack()!==true||$this->db->inTransaction()){
                        throw new \RuntimeException('rollback');
                    }
                }catch(\Throwable){
                    throw new \RuntimeException('UC090 family credit connection outcome unknown.',0,$e);
                }
            }
            if($commitAttempted){
                throw new \RuntimeException('UC090 family credit COMMIT uncertain; use original case/request status.',0,$e);
            }
            throw $e;
        }
    }

    private function terminal(string $case):?array
    {
        return LateDiscountFamilyData::one($this->db,
            'SELECT * FROM uc090_family_settlement_outcome WHERE CASE_ID=? LIMIT 2 FOR UPDATE',
            [$case]);
    }

    private function verifyTerminal(array $row,string $case,array $choice):array
    {
        if(($row['CASE_ID']??null)!==$case
            ||($row['STATUS']??null)!=='CANONICAL_EFFECTS_RECORDED'
            ||($row['CHOICE_OPTION']??null)!=='CREDIT_BALANCE'
            ||!hash_equals(LateDiscountFamilyData::hash($row['CERTIFICATE_HASH']??null),
                hash('sha256',(string)($row['CERTIFICATE_JSON']??'')))){
            throw new \DomainException('UC090 family terminal credit certificate invalid.');
        }
        $cert=LateDiscountFamilyData::decode($row['CERTIFICATE_JSON']??null);
        if(($cert['version']??null)!=='UC090_FAMILY_CREDIT_TERMINAL_V1'
            ||($cert['case_id']??null)!==$case
            ||($cert['credit_uuid']??null)!==$row['EFFECT_UUID']
            ||($cert['plan_hash']??null)!==$row['PLAN_HASH']
            ||($cert['settlement_request_id']??null)!==$row['SETTLEMENT_REQUEST_ID']
            ||($cert['payer_party_key']??null)!==$choice['payer_party_key']
            ||($cert['choice']??null)!=='CREDIT_BALANCE'){
            throw new \DomainException('UC090 family terminal certificate detached from owner.');
        }
        // A stored certificate is NOT enough if the canonical UC029 holder
        // changed after issuance. Credit use may reduce IMPORT_DISPONIBLE,
        // but the original owner and amount must remain immutable.
        $credit=LateDiscountFamilyData::one($this->db,
            'SELECT UUID_CREDIT,HOLDER_TYPE,HOLDER_NIF_CIF,HOLDER_NOM_RAO,'
            .'IMPORT_ORIGINAL,SOURCE_TYPE,IDEMPOTENCY_KEY FROM credit_balance '
            .'WHERE UUID_CREDIT=? LIMIT 2 FOR UPDATE',[$cert['credit_uuid']]);
        if($credit===null
            ||($credit['UUID_CREDIT']??null)!==$cert['credit_uuid']
            ||($credit['HOLDER_TYPE']??null)!==$cert['holder_type']
            ||hash('sha256',strtoupper((string)($credit['HOLDER_NIF_CIF']??'')))!==
                ($cert['holder_tax_fingerprint']??null)
            ||hash('sha256',(string)($credit['HOLDER_NOM_RAO']??''))!==
                ($cert['holder_name_fingerprint']??null)
            ||($credit['SOURCE_TYPE']??null)!=='UC090_FAMILY'
            ||($credit['IDEMPOTENCY_KEY']??null)!==
                'UC090|FAMILY|CREDIT|'.hash('sha256',$case)
            ||LateDiscountFamilyData::cents($credit['IMPORT_ORIGINAL']??null)!==
                ($cert['amount_cents']??null)){
            throw new \DomainException('UC090 original payer credit owner or amount changed.');
        }
        $effect=(new LateDiscountFamilyExactFundExitWriter())->verify(
            $this->db,$cert['plan'],$cert['credit_uuid'],$cert['plan_hash']);
        if($effect['evidence_hash']!==$cert['effect_hash']
            ||$effect['amount_cents']!==$cert['amount_cents']){
            throw new \DomainException('UC090 family stored credit lost original money backing.');
        }
        $outbox=LateDiscountFamilyData::one($this->db,
            'SELECT EVENT_KEY,EVIDENCE_HASH,STATUS FROM uc090_family_notification_outbox '
            .'WHERE CASE_ID=? AND EVENT_TYPE=? LIMIT 2 FOR UPDATE',
            [$case,'SETTLEMENT_VERIFIED']);
        if($outbox===null
            ||$outbox['EVENT_KEY']!==hash('sha256','UC090|FAMILY|SETTLEMENT_VERIFIED|'.$case)
            ||$outbox['EVIDENCE_HASH']!==$row['CERTIFICATE_HASH']){
            throw new \DomainException('UC090 family terminal notification intent missing.');
        }
        return ['case_id'=>$case,'status'=>'CANONICAL_EFFECTS_RECORDED',
            'choice'=>'CREDIT_BALANCE','uuid_credit'=>$cert['credit_uuid'],
            'amount_cents'=>$cert['amount_cents'],'plan_hash'=>$cert['plan_hash'],
            'notification_queued'=>true,'notification_status'=>$outbox['STATUS'],
            'financial_effect_authorized'=>false];
    }

    private static function parse(array $p):array
    {
        if(!in_array($p['action']??null,['preview','confirm','status'],true)) {
            throw new \InvalidArgumentException('UC090 family credit action invalid.');
        }
        $keys=['action','case_id'];
        if($p['action']!=='status')$keys[]='holder_name';
        if($p['action']!=='preview')$keys[]='request_id';
        if($p['action']==='confirm')$keys[]='expected_fingerprint';
        $found=array_keys($p);sort($found,SORT_STRING);sort($keys,SORT_STRING);
        if($keys!==$found||!is_string($p['case_id']??null)
            ||preg_match('/^UC090\.FAMILY\.[a-f0-9]{64}$/D',$p['case_id'])!==1){
            throw new \InvalidArgumentException('UC090 credit command has unexpected fields or case.');
        }
        if($p['action']!=='status'){
            if(!is_string($p['holder_name'])||strlen($p['holder_name'])<3
                ||strlen($p['holder_name'])>180||trim($p['holder_name'])!==$p['holder_name']
                ||preg_match('/[\x00-\x1f\x7f]/',$p['holder_name'])){
                throw new \InvalidArgumentException('UC090 credit needs a verified legal holder name.');
            }
        }
        if($p['action']!=='preview')LateDiscountFamilyData::uuid($p['request_id']);
        if($p['action']==='confirm')LateDiscountFamilyData::hash($p['expected_fingerprint']);
        return $p;
    }

    private static function fingerprint(string $case,string $planHash,string $holderName):string
    {
        return LateDiscountFamilyData::digest([
            'version'=>'UC090_FAMILY_CREDIT_REVIEW_V1',
            'case_id'=>$case,'plan_hash'=>$planHash,
            'choice'=>'CREDIT_BALANCE','holder_name'=>$holderName,
        ]);
    }

    private static function holder(array $principal):array
    {
        if(($principal['identity_verified']??null)!==true
            ||($principal['identity_binding_current']??null)!==true){
            throw new \DomainException('UC090 family credit holder identity not current.');
        }
        if(($principal['subject_type']??null)==='PERSON'){
            $kind='PERSON';$nif=$principal['verified_recipient_nif']??null;
        }elseif(($principal['subject_type']??null)==='ENTITY_REPRESENTATIVE'
            &&($principal['representation_verified']??null)===true
            &&($principal['representation_current']??null)===true){
            $kind='ENTITY';$nif=$principal['verified_represented_entity_nif']??null;
        }else{
            throw new \DomainException('UC090 family credit lacks original payer representation.');
        }
        if(!is_string($nif)||preg_match('/^[A-Za-z0-9-]{5,20}$/D',$nif)!==1){
            throw new \DomainException('UC090 payer lacks verified legal NIF.');
        }
        return [$kind,strtoupper($nif)];
    }
}
