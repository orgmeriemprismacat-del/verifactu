<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * Once-only family terminal SMTP. Commit SENDING before talking to a remote
 * provider. Unknown SMTP / lost ACK MUST NOT trigger automatic replay.
 * DEV transport forcibly redirects to a configured QA mailbox.
 */
final class LateDiscountFamilyNotificationWorker
{
    public function __construct(private \PDO $db,
        private DiscountEvidencePrivateStorage $storage,
        private ?NotificationMailTransportInterface $transport=null) {}

    public function process(string $case,bool $send=false):array
    {
        if(!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            ||getenv('SIF_UC090_FAMILY_NOTIFICATION_WORKER_DEV_ENABLED')!=='1'
            ||($send && ($this->transport===null
                ||getenv('SIF_UC090_FAMILY_NOTIFICATION_REAL_SEND_ENABLED')!=='1'))
            ||$this->db->inTransaction()
            ||preg_match('/^UC090\.FAMILY\.[a-f0-9]{64}$/D',$case)!==1){
            throw new \LogicException('UC090 family one-shot SMTP unavailable.');
        }
        $pre=LateDiscountFamilyData::one($this->db,
            'SELECT CASE_ID,ID_INSC,IDENTITY_BINDING_ID,PAYER_PARTY_KEY '
            .'FROM uc090_family_payer_case WHERE CASE_ID=? LIMIT 2',[$case]);
        if($pre===null||$pre['CASE_ID']!==$case){
            throw new \DomainException('UC090 notification payer case absent.');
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
        foreach($linked as $m)$members[LateDiscountFamilyData::id($m['SOURCE_ID']??null)]=true;
        ksort($members,SORT_NUMERIC);
        $token=bin2hex(random_bytes(16));
        $claim=null;$email=null;
        $this->begin();
        try{
            $this->locks($members);
            $recipient=$this->recipient($case,$pre,$identity);
            $email=$recipient['email'];
            $terminal=$this->terminal($case);
            $key=hash('sha256','UC090|FAMILY|SETTLEMENT_VERIFIED|'.$case);
            $row=LateDiscountFamilyData::one($this->db,
                'SELECT * FROM uc090_family_notification_outbox '
                .'WHERE EVENT_KEY=? LIMIT 2 FOR UPDATE',[$key]);
            if($row===null||$row['CASE_ID']!==$case
                ||$row['EVENT_TYPE']!=='SETTLEMENT_VERIFIED'
                ||$row['EVIDENCE_HASH']!==$terminal['hash']){
                throw new \DomainException('UC090 family notification lacks frozen canonical outcome.');
            }
            if($row['STATUS']!=='PENDING'){
                if(!in_array($row['STATUS'],['SENDING','SENT','REVIEW_REQUIRED'],true)){
                    throw new \DomainException('UC090 notification status corrupted.');
                }
                if($send)$this->commit();else $this->rollback();
                return ['case_id'=>$case,'status'=>$row['STATUS'],
                    'sent'=>false,'dry_run'=>!$send,'automatic_retry'=>false];
            }
            if((int)$row['ATTEMPTS']!==0||$row['LEASE_TOKEN']!==null
                ||$row['PROVIDER_ACK_HASH']!==null){
                throw new \DomainException('UC090 family notification previous attempt is ambiguous.');
            }
            $auth=hash('sha256',implode('|',[$key,$terminal['hash'],
                $recipient['recipient_hash'],$recipient['identity_hash'],
                $recipient['proof_hash']]));
            $update=$this->db->prepare(
                "UPDATE uc090_family_notification_outbox SET STATUS='SENDING',"
                ."ATTEMPTS=ATTEMPTS+1,LEASE_TOKEN=?,RECIPIENT_HASH=?,"
                ."AUTHORIZATION_HASH=?,CLAIMED_AT=UTC_TIMESTAMP(6) "
                ."WHERE EVENT_KEY=? AND STATUS='PENDING' AND ATTEMPTS=0");
            if(!$update instanceof \PDOStatement
                ||$update->execute([$token,$recipient['recipient_hash'],$auth,$key])!==true
                ||$update->rowCount()!==1){
                throw new \RuntimeException('UC090 family SMTP one-shot claim unavailable.');
            }
            $claim=['key'=>$key,'recipient_hash'=>$recipient['recipient_hash'],
                'authorization_hash'=>$auth,'token'=>$token];
            if(!$send){
                $this->rollback();
                return ['case_id'=>$case,'status'=>'READY_DRY_RUN',
                    'sent'=>false,'dry_run'=>true];
            }
            // The ONLY automatic send follows a confirmed claim COMMIT.
            $this->commit();
        }catch(\Throwable $error){
            if($this->db->inTransaction()){
                try{$this->rollback();}
                catch(\Throwable){throw new \RuntimeException('UC090 SMTP transaction uncertain.',0,$error);}
            }
            throw $error;
        }

        try{
            $message=LateDiscountNotificationMessage::compose('SETTLEMENT_VERIFIED',$email);
            $receipt=$this->transport->send($message,$claim['key']);
            if(!is_string($receipt)||$receipt===''||strlen($receipt)>120){
                throw new \RuntimeException('UC090 SMTP provider acceptance unavailable.');
            }
        }catch(\Throwable){
            // SMTP might have accepted before timing out. Never resend.
            return ['case_id'=>$case,'status'=>'SENDING_REVIEW_REQUIRED',
                'sent'=>null,'automatic_retry'=>false];
        }
        try{
            $this->begin();
            $this->locks($members);
            $recipientNow=$this->recipient($case,$pre,$identity);
            $terminalNow=$this->terminal($case);
            if($recipientNow['recipient_hash']!==$claim['recipient_hash']){
                throw new \DomainException('UC090 SMTP payer recipient changed before ACK.');
            }
            $row=LateDiscountFamilyData::one($this->db,
                'SELECT STATUS,ATTEMPTS,LEASE_TOKEN,EVIDENCE_HASH,RECIPIENT_HASH,'
                .'AUTHORIZATION_HASH,PROVIDER_ACK_HASH FROM uc090_family_notification_outbox '
                .'WHERE EVENT_KEY=? LIMIT 2 FOR UPDATE',[$claim['key']]);
            if($row===null||$row['STATUS']!=='SENDING'
                ||(int)$row['ATTEMPTS']!==1
                ||$row['LEASE_TOKEN']!==$claim['token']
                ||$row['EVIDENCE_HASH']!==$terminalNow['hash']
                ||$row['RECIPIENT_HASH']!==$claim['recipient_hash']
                ||$row['AUTHORIZATION_HASH']!==$claim['authorization_hash']
                ||$row['PROVIDER_ACK_HASH']!==null){
                throw new \DomainException('UC090 family SMTP claim changed before ACK.');
            }
            $providerHash=hash('sha256',implode('|',[$claim['key'],
                $claim['recipient_hash'],$claim['authorization_hash'],$receipt]));
            $stmt=$this->db->prepare(
                "UPDATE uc090_family_notification_outbox SET STATUS='SENT',"
                ."PROVIDER_ACK_HASH=?,SENT_AT=UTC_TIMESTAMP(6),LEASE_TOKEN=NULL "
                ."WHERE EVENT_KEY=? AND STATUS='SENDING' AND LEASE_TOKEN=?");
            if(!$stmt instanceof \PDOStatement
                ||$stmt->execute([$providerHash,$claim['key'],$claim['token']])!==true
                ||$stmt->rowCount()!==1){
                throw new \RuntimeException('UC090 SMTP provider ACK not committed.');
            }
            $this->commit();
            return ['case_id'=>$case,'status'=>'SENT','sent'=>true,'dry_run'=>false];
        }catch(\Throwable){
            if($this->db->inTransaction()){
                try{$this->rollback();}catch(\Throwable){}
            }
            return ['case_id'=>$case,'status'=>'SENDING_REVIEW_REQUIRED',
                'sent'=>null,'automatic_retry'=>false];
        }
    }

    private function recipient(string $case,array $pre,LateDiscountPayerIdentity $identity):array
    {
        LateDiscountFamilyData::transaction($this->db);
        $locked=LateDiscountFamilyData::one($this->db,
            'SELECT CASE_ID,ID_INSC,IDENTITY_BINDING_ID,PAYER_PARTY_KEY '
            .'FROM uc090_family_payer_case WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
        if($locked===null||$locked!==$pre){
            throw new \DomainException('UC090 original payer changed during notification.');
        }
        $principal=$identity->lockCurrent($this->db);
        $identity->assertControlsPayerKey($locked['PAYER_PARTY_KEY']);
        $choice=(new LateDiscountFamilyPayerChoiceJournal())->view(
            $this->db,$case,$identity,$this->storage);
        if(($choice['payer_consent_verified']??null)!==true
            ||($choice['status']??null)!=='CHOICE_RECORDED_PENDING_SETTLEMENT'){
            throw new \DomainException('UC090 family notification cannot precede payer consent.');
        }
        $contact=LateDiscountFamilyData::one($this->db,
            'SELECT * FROM uc090_family_notification_contact '
            .'WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
        if($contact===null||$contact['STATUS']!=='ACTIVE'
            ||$contact['IDENTITY_BINDING_ID']!==$identity->bindingId()
            ||$contact['IDENTITY_HASH']!==$identity->fingerprint()
            ||$contact['PAYER_PARTY_KEY']!==$locked['PAYER_PARTY_KEY']){
            throw new \DomainException('UC090 family SMTP destination lacks verified owner.');
        }
        $this->storage->verifyPrivate($contact['EVIDENCE_REF'],
            $contact['EVIDENCE_HASH'],(int)$contact['EVIDENCE_SIZE']);
        $email=LateDiscountPayerAuthority::email($contact['VERIFIED_EMAIL']);
        if($contact['RECIPIENT_HASH']!==hash('sha256',$email)){
            throw new \DomainException('UC090 recipient proof/email changed.');
        }
        return ['email'=>$email,'recipient_hash'=>$contact['RECIPIENT_HASH'],
            'identity_hash'=>$identity->fingerprint(),'proof_hash'=>$contact['EVIDENCE_HASH']];
    }

    private function terminal(string $case):array
    {
        $row=LateDiscountFamilyData::one($this->db,
            'SELECT * FROM uc090_family_settlement_outcome '
            .'WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
        if($row===null||$row['CASE_ID']!==$case
            ||$row['STATUS']!=='CANONICAL_EFFECTS_RECORDED'
            ||!hash_equals(LateDiscountFamilyData::hash($row['CERTIFICATE_HASH']??null),
                hash('sha256',(string)($row['CERTIFICATE_JSON']??'')))){
            throw new \DomainException('UC090 family terminal unavailable for notice.');
        }
        $cert=LateDiscountFamilyData::decode($row['CERTIFICATE_JSON']);
        if(($cert['case_id']??null)!==$case
            ||($cert['choice']??null)!==$row['CHOICE_OPTION']
            ||($cert['plan_hash']??null)!==$row['PLAN_HASH']
            ||!is_array($cert['plan']??null)){
            throw new \DomainException('UC090 family money certificate changed.');
        }
        $effect=(new LateDiscountFamilyExactFundExitWriter())->verify(
            $this->db,$cert['plan'],$row['EFFECT_UUID'],$row['PLAN_HASH']);
        if($effect['evidence_hash']!==($cert['effect_hash']??null)){
            throw new \DomainException('UC090 family notice would certify missing canonical funds.');
        }
        return ['hash'=>$row['CERTIFICATE_HASH'],'cert'=>$cert];
    }

    private function locks(array $members):void
    {
        foreach(array_keys($members) as $member){
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db,$member);
        }
    }
    private function begin():void
    {
        if($this->db->inTransaction()||$this->db->beginTransaction()!==true
            ||!$this->db->inTransaction())throw new \RuntimeException('UC090 family SMTP BEGIN unknown.');
    }
    private function commit():void
    {
        if($this->db->commit()!==true||$this->db->inTransaction())
            throw new \RuntimeException('UC090 family SMTP COMMIT outcome uncertain.');
    }
    private function rollback():void
    {
        if($this->db->rollBack()!==true||$this->db->inTransaction())
            throw new \RuntimeException('UC090 family SMTP ROLLBACK outcome uncertain.');
    }
}
