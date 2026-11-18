<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * Recover an ambiguous ONE-SHOT family SMTP acceptance. Independently
 * reviewed, private provider evidence is required. This service NEVER
 * constructs a mail transport and NEVER resends an uncertain message.
 */
final class LateDiscountFamilyNotificationReconciliationService
{
    public function __construct(private \PDO $db,
        private DiscountEvidencePrivateStorage $storage,private array $roles)
    {
        if($roles===[]||!array_is_list($roles)||in_array('EXTERNAL_CAMPUS',$roles,true)){
            throw new \LogicException('UC090 family SMTP recovery roles missing.');
        }
    }

    public function run(array $actor,array $input):array
    {
        $p=self::parse($input);
        if($this->db->inTransaction()
            ||!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            ||getenv('SIF_UC090_FAMILY_NOTIFICATION_RECONCILIATION_DEV_ENABLED')!=='1'){
            throw new \LogicException('UC090 family SMTP recovery unavailable.');
        }
        $case=$p['case_id'];
        $pre=LateDiscountFamilyData::one($this->db,
            'SELECT CASE_ID,ID_INSC,IDENTITY_BINDING_ID,PAYER_PARTY_KEY,REQUEST_ID '
            .'FROM uc090_family_payer_case WHERE CASE_ID=? LIMIT 2',[$case]);
        if($pre===null||$pre['CASE_ID']!==$case){
            throw new \DomainException('UC090 family notification case missing.');
        }
        $identity=LateDiscountPayerIdentity::forAdministration(
            $this->db,(string)($pre['IDENTITY_BINDING_ID']??''));
        $id=LateDiscountFamilyData::id($pre['ID_INSC']??null);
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
        try{
            if($this->db->beginTransaction()!==true||!$this->db->inTransaction()){
                throw new \RuntimeException('UC090 family SMTP recovery BEGIN unknown.');
            }
            foreach(array_keys($members) as $member){
                (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db,$member);
            }
            $row=LateDiscountFamilyData::one($this->db,
                'SELECT CASE_ID,ID_INSC,IDENTITY_BINDING_ID,PAYER_PARTY_KEY,REQUEST_ID '
                .'FROM uc090_family_payer_case WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
            if($row!==$pre)throw new \DomainException('UC090 family notification case changed under FLOW.');
            $identity->lockCurrent($this->db);
            $identity->assertControlsPayerKey($row['PAYER_PARTY_KEY']);
            $request=LateDiscountFamilyData::uuid($row['REQUEST_ID']);
            $source=LateDiscountFamilyData::one($this->db,
                'SELECT UUID_PAYMENT FROM uc090_postpayment_request '
                .'WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',[$request]);
            $intake=(new LateDiscountPostpaymentRequestEvidenceReader())->inspect(
                $this->db,$request,$id,LateDiscountFamilyData::uuid($source['UUID_PAYMENT']??null));
            (new LateDiscountPostpaymentCaseAccess($this->roles,'UC090_RECONCILE_FAMILY_NOTIFICATION'))
                ->allowed($this->db,(string)($actor['actor_id']??''),
                    (array)($actor['roles']??[]),$intake);
            $contact=LateDiscountFamilyData::one($this->db,
                'SELECT * FROM uc090_family_notification_contact WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
            if($contact===null||$contact['STATUS']!=='ACTIVE'
                ||$contact['IDENTITY_BINDING_ID']!==$identity->bindingId()
                ||$contact['IDENTITY_HASH']!==$identity->fingerprint()
                ||$contact['PAYER_PARTY_KEY']!==$row['PAYER_PARTY_KEY']){
                throw new \DomainException('UC090 family SMTP recipient has no immutable verified owner.');
            }
            $this->storage->verifyPrivate($contact['EVIDENCE_REF'],$contact['EVIDENCE_HASH'],
                (int)$contact['EVIDENCE_SIZE']);
            $recipient=LateDiscountPayerAuthority::email($contact['VERIFIED_EMAIL']);
            if($contact['RECIPIENT_HASH']!==hash('sha256',$recipient)){
                throw new \DomainException('UC090 family contact hash mismatch.');
            }
            $terminal=LateDiscountFamilyData::one($this->db,
                'SELECT * FROM uc090_family_settlement_outcome '
                .'WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
            if($terminal===null||$terminal['STATUS']!=='CANONICAL_EFFECTS_RECORDED'
                ||!hash_equals(LateDiscountFamilyData::hash($terminal['CERTIFICATE_HASH']??null),
                    hash('sha256',(string)($terminal['CERTIFICATE_JSON']??'')))){
                throw new \DomainException('UC090 family SMTP requires canonical terminal certificate.');
            }
            $certificate=LateDiscountFamilyData::decode($terminal['CERTIFICATE_JSON']);
            if(($certificate['case_id']??null)!==$case
                ||($certificate['payer_party_key']??null)!==$row['PAYER_PARTY_KEY']
                ||($certificate['plan_hash']??null)!==$terminal['PLAN_HASH']){
                throw new \DomainException('UC090 family SMTP terminal belongs to another payer.');
            }
            $funds=(new LateDiscountFamilyExactFundExitWriter())->verify(
                $this->db,$certificate['plan'],$terminal['EFFECT_UUID'],$terminal['PLAN_HASH']);
            if(($funds['evidence_hash']??null)!==$certificate['effect_hash']){
                throw new \DomainException('UC090 family SMTP underlying canonical money differs.');
            }
            $event=hash('sha256','UC090|FAMILY|SETTLEMENT_VERIFIED|'.$case);
            $outbox=LateDiscountFamilyData::one($this->db,
                'SELECT EVENT_KEY,CASE_ID,EVENT_TYPE,EVIDENCE_HASH,STATUS,ATTEMPTS,'
                .'LEASE_TOKEN,RECIPIENT_HASH,AUTHORIZATION_HASH,PROVIDER_ACK_HASH,CLAIMED_AT '
                .'FROM uc090_family_notification_outbox WHERE EVENT_KEY=? LIMIT 2 FOR UPDATE',[$event]);
            if($outbox===null||$outbox['CASE_ID']!==$case
                ||$outbox['EVENT_TYPE']!=='SETTLEMENT_VERIFIED'
                ||$outbox['EVIDENCE_HASH']!==$terminal['CERTIFICATE_HASH']){
                throw new \DomainException('UC090 family SMTP pending event is not canonical.');
            }
            $safe=['case_id'=>$case,'event_key'=>$event,'status'=>$outbox['STATUS'],
                'another_email_sent'=>false,'financial_effect_authorized'=>false];
            if($p['action']==='inspect'){
                $this->rollback();
                return $safe;
            }
            $this->storage->verifyPrivate($p['evidence_ref'],$p['evidence_hash'],$p['evidence_size']);
            $binding=[
                'version'=>'UC090_FAMILY_SMTP_RECOVERY_V1','case_id'=>$case,
                'event_key'=>$event,'request_id'=>$p['request_id'],
                'actor_id'=>$actor['actor_id'],
                'provider_ref_hash'=>hash('sha256',$p['provider_ref']),
                'evidence_ref'=>$p['evidence_ref'],'evidence_hash'=>$p['evidence_hash'],
                'evidence_size'=>$p['evidence_size'],
                'review_statement_hash'=>hash('sha256',$p['review_statement']),
                'terminal_hash'=>$terminal['CERTIFICATE_HASH'],
                'recipient_hash'=>$contact['RECIPIENT_HASH'],
                'identity_hash'=>$contact['IDENTITY_HASH'],
                'authorization_hash'=>$outbox['AUTHORIZATION_HASH'],
                // This survives the canonical ACK, which clears LEASE_TOKEN.
                // Original CLAIMED_AT is immutable, unlike a live lease.
                'claimed_at'=>$outbox['CLAIMED_AT']
            ];
            $fingerprint=LateDiscountFamilyData::digest($binding);
            $ackHash=hash('sha256',implode('|',[$event,$outbox['RECIPIENT_HASH'],
                $outbox['AUTHORIZATION_HASH'],$p['provider_ref']]));
            $stored=LateDiscountFamilyData::one($this->db,
                'SELECT * FROM uc090_family_notification_reconciliation '
                .'WHERE EVENT_KEY=? LIMIT 2 FOR UPDATE',[$event]);
            if($stored!==null){
                if($outbox['STATUS']!=='SENT'
                    ||$stored['REQUEST_ID']!==$p['request_id']
                    ||$stored['REVIEWED_BY']!==$actor['actor_id']
                    ||$stored['FINGERPRINT']!==$fingerprint
                    ||$stored['PROVIDER_ACK_HASH']!==$ackHash
                    ||$outbox['PROVIDER_ACK_HASH']!==$ackHash){
                    throw new \DomainException('UC090 family SMTP recovery replay contradicts the original ACK.');
                }
                $this->rollback();
                return $safe+['status'=>'SENT','reused'=>true,
                    'provider_acceptance_reconciled'=>true];
            }
            if($outbox['STATUS']!=='SENDING'
                ||(string)$outbox['ATTEMPTS']!=='1'
                ||!is_string($outbox['LEASE_TOKEN']??null)
                ||preg_match('/^[a-f0-9]{32}$/D',$outbox['LEASE_TOKEN'])!==1
                ||($outbox['RECIPIENT_HASH']??null)!==$contact['RECIPIENT_HASH']
                ||!LateDiscountPayerContext::sha($outbox['AUTHORIZATION_HASH']??null)
                ||$outbox['PROVIDER_ACK_HASH']!==null){
                throw new \DomainException('UC090 family SMTP source not a single unknown delivery attempt.');
            }
            $clock=LateDiscountFamilyData::one($this->db,
                'SELECT (UTC_TIMESTAMP(6)>DATE_ADD(?,INTERVAL 120 SECOND)) AS STALE',
                [$outbox['CLAIMED_AT']]);
            if((string)($clock['STALE']??'0')!=='1'){
                throw new \DomainException('UC090 family SMTP not yet eligible for manual review.');
            }
            if($p['action']==='preview'){
                $this->rollback();
                return $safe+['status'=>'SENDING_REVIEW_REQUIRED',
                    'preview_fingerprint'=>$fingerprint,'recovery_ready'=>true];
            }
            if(!hash_equals($fingerprint,$p['expected_fingerprint'])){
                throw new \DomainException('UC090 family SMTP provider evidence changed since review.');
            }
            LateDiscountFamilyData::write($this->db,
                'INSERT INTO uc090_family_notification_reconciliation '
                .'(EVENT_KEY,CASE_ID,REQUEST_ID,FINGERPRINT,PROVIDER_REF_HASH,'
                .'PROVIDER_ACK_HASH,EVIDENCE_REF,EVIDENCE_HASH,EVIDENCE_SIZE,REVIEWED_BY) '
                .'VALUES (?,?,?,?,?,?,?,?,?,?)',[
                    $event,$case,$p['request_id'],$fingerprint,
                    hash('sha256',$p['provider_ref']),$ackHash,
                    $p['evidence_ref'],$p['evidence_hash'],$p['evidence_size'],
                    $actor['actor_id']
                ]);
            $stmt=$this->db->prepare(
                "UPDATE uc090_family_notification_outbox SET STATUS='SENT',"
                ."PROVIDER_ACK_HASH=?,SENT_AT=UTC_TIMESTAMP(6),LEASE_TOKEN=NULL "
                ."WHERE EVENT_KEY=? AND STATUS='SENDING' AND ATTEMPTS=1 AND LEASE_TOKEN=?");
            if(!$stmt instanceof \PDOStatement
                ||$stmt->execute([$ackHash,$event,$outbox['LEASE_TOKEN']])!==true
                ||$stmt->rowCount()!==1){
                throw new \RuntimeException('UC090 SMTP manual provider ACK could not be recorded.');
            }
            (new SifAuditEventRepository())->append($this->db,[
                'request_id'=>$p['request_id'],'correlation_id'=>$case,
                'action'=>'UC090_FAMILY_NOTIFICATION_ACCEPTANCE_RECONCILED',
                'result'=>'SUCCEEDED','resource_type'=>'NOTIFICATION','resource_id'=>$event,
                'source_environment'=>'DEVELOPMENT','source_channel'=>'INTERNAL_API',
                'actor_type'=>'INTERNAL_USER','actor_id'=>$actor['actor_id'],
                'actor_role'=>array_values(array_intersect($actor['roles'],$this->roles))[0],
                'reason_code'=>'INDEPENDENT_PROVIDER_ACCEPTANCE_REVIEWED',
                'after_hash'=>$ackHash,
                'changeset'=>['fingerprint'=>$fingerprint,
                    'evidence_hash'=>$p['evidence_hash'],'event_key'=>$event,
                    'another_email_sent'=>false,'financial_effect_authorized'=>false],
            ]);
            $commitAttempted=true;
            if($this->db->commit()!==true||$this->db->inTransaction()){
                throw new \RuntimeException('UC090 family SMTP recovery COMMIT unknown.');
            }
            return $safe+['status'=>'SENT','reused'=>false,
                'provider_acceptance_reconciled'=>true];
        }catch(\Throwable $error){
            if($this->db->inTransaction()){
                try{$this->rollback();}
                catch(\Throwable){throw new \RuntimeException('UC090 SMTP recovery rollback unknown.',0,$error);}
            }
            if($commitAttempted){
                throw new \RuntimeException('UC090 family SMTP recovery ACK uncertain; inspect original event.',0,$error);
            }
            throw $error;
        }
    }

    private function rollback():void
    {
        if($this->db->rollBack()!==true||$this->db->inTransaction()){
            throw new \RuntimeException('UC090 SMTP recovery read transaction outcome unknown.');
        }
    }

    public static function parse(array $p):array
    {
        $action=$p['action']??null;
        if(!in_array($action,['inspect','preview','confirm'],true)){
            throw new \InvalidArgumentException('UC090 SMTP recovery action invalid.');
        }
        $keys=['action','case_id'];
        if($action!=='inspect'){
            array_push($keys,'request_id','provider_ref','evidence_ref',
                'evidence_hash','evidence_size','review_statement');
        }
        if($action==='confirm')$keys[]='expected_fingerprint';
        $found=array_keys($p);sort($found,SORT_STRING);sort($keys,SORT_STRING);
        if($found!==$keys||!is_string($p['case_id']??null)
            ||preg_match('/^UC090\.FAMILY\.[a-f0-9]{64}$/D',$p['case_id'])!==1){
            throw new \InvalidArgumentException('UC090 family SMTP recovery shape invalid.');
        }
        if($action!=='inspect'){
            LateDiscountFamilyData::uuid($p['request_id']??null);
            LateDiscountFamilyData::hash($p['evidence_hash']??null);
            if(!is_string($p['provider_ref']??null)
                ||preg_match('/^[A-Za-z0-9._@<>:-]{6,120}$/D',$p['provider_ref'])!==1
                ||!is_string($p['evidence_ref']??null)
                ||preg_match('~^discount-evidence/[a-f0-9-]{36}\.bin$~D',$p['evidence_ref'])!==1
                ||!is_int($p['evidence_size']??null)
                ||$p['evidence_size']<1||$p['evidence_size']>2097152
                ||!is_string($p['review_statement']??null)
                ||strlen(trim($p['review_statement']))<60
                ||strlen($p['review_statement'])>2000){
                throw new \InvalidArgumentException('UC090 SMTP provider acceptance needs independently reviewed private bytes.');
            }
        }
        if($action==='confirm')LateDiscountFamilyData::hash($p['expected_fingerprint']??null);
        return $p;
    }
}
