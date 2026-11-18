<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * Staff HMAC contact attestation. The email needs separately reviewed private
 * evidence and a live payer/representative binding. This does NOT choose money.
 */
final class LateDiscountFamilyNotificationContactService
{
    public function __construct(private \PDO $db,
        private DiscountEvidencePrivateStorage $storage,
        private array $roles,
        private string $stagingRoot)
    {
        if($roles===[]||!array_is_list($roles))throw new \LogicException('UC090 family notification roles absent.');
    }
    public function run(array $actor,array $p):array
    {
        $action=$p['action']??null;
        if(!in_array($action,['authorize','status'],true)){
            throw new \InvalidArgumentException('UC090 family contact action unsupported.');
        }
        $keys=['action','case_id'];
        if($action==='authorize')array_push($keys,'identity_binding_id','verified_email',
            'proof_id','evidence_base64','review_statement');
        $actual=array_keys($p);sort($actual);sort($keys);
        if($keys!==$actual||!is_string($p['case_id']??null)
            ||preg_match('/^UC090\.FAMILY\.[a-f0-9]{64}$/D',$p['case_id'])!==1
            ||!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            ||getenv('SIF_UC090_FAMILY_NOTIFICATION_CONTACT_DEV_ENABLED')!=='1'
            ||$this->db->inTransaction()){
            throw new \LogicException('UC090 family contact source disabled or malformed.');
        }
        $case=$p['case_id'];
        $pre=LateDiscountFamilyData::one($this->db,
            'SELECT CASE_ID,ID_INSC,IDENTITY_BINDING_ID,PAYER_PARTY_KEY FROM uc090_family_payer_case '
            .'WHERE CASE_ID=? LIMIT 2',[$case]);
        if($pre===null||$pre['CASE_ID']!==$case){
            throw new \DomainException('UC090 family payer contact case unknown.');
        }
        $id=LateDiscountFamilyData::id($pre['ID_INSC']??null);
        $identity=LateDiscountPayerIdentity::forAdministration($this->db,
            (string)($pre['IDENTITY_BINDING_ID']??''));
        if($action==='authorize'){
            if($p['identity_binding_id']!==$identity->bindingId()
                ||!is_string($p['review_statement']??null)
                ||strlen(trim($p['review_statement']))<30
                ||strlen($p['review_statement'])>2000
                ||!is_string($p['evidence_base64']??null)){
                throw new \InvalidArgumentException('UC090 family SMTP requires separate contact attestation.');
            }
            $email=LateDiscountPayerAuthority::email($p['verified_email']);
            $proof=(new LateDiscountFamilyPayerPrivateMandateStaging(
                $this->storage,$this->stagingRoot))->publish(
                    LateDiscountFamilyData::uuid($p['proof_id']),$p['evidence_base64']);
        }
        try{
            if($this->db->beginTransaction()!==true||!$this->db->inTransaction())
                throw new \RuntimeException('UC090 family contact BEGIN unknown.');
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->db,$id);
            $caseRow=LateDiscountFamilyData::one($this->db,
                'SELECT CASE_ID,ID_INSC,IDENTITY_BINDING_ID,PAYER_PARTY_KEY,REQUEST_ID '
                .'FROM uc090_family_payer_case WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
            if($caseRow===null||(string)$caseRow['ID_INSC']!==(string)$id
                ||$caseRow['IDENTITY_BINDING_ID']!==$identity->bindingId()
                ||$caseRow['PAYER_PARTY_KEY']!==$pre['PAYER_PARTY_KEY']){
                throw new \DomainException('UC090 family contact owner changed.');
            }
            $principal=$identity->lockCurrent($this->db);
            $identity->assertControlsPayerKey($caseRow['PAYER_PARTY_KEY']);
            $request=LateDiscountFamilyData::uuid($caseRow['REQUEST_ID']);
            $payment=LateDiscountFamilyData::one($this->db,
                'SELECT UUID_PAYMENT FROM uc090_postpayment_request '
                .'WHERE REQUEST_ID=? LIMIT 2 FOR UPDATE',[$request]);
            $intake=(new LateDiscountPostpaymentRequestEvidenceReader())->inspect(
                $this->db,$request,$id,LateDiscountFamilyData::uuid($payment['UUID_PAYMENT']??null));
            (new LateDiscountPostpaymentCaseAccess($this->roles,'UC090_NOTIFY_FAMILY_PAYER'))
                ->allowed($this->db,(string)($actor['actor_id']??''),
                    (array)($actor['roles']??[]),$intake);
            $old=LateDiscountFamilyData::one($this->db,
                'SELECT * FROM uc090_family_notification_contact '
                .'WHERE CASE_ID=? LIMIT 2 FOR UPDATE',[$case]);
            if($action==='status'){
                if($this->db->rollBack()!==true||$this->db->inTransaction())
                    throw new \RuntimeException('UC090 contact status rollback unknown.');
                return ['case_id'=>$case,'status'=>$old===null?'NOT_RECORDED':'CONTACT_REVIEWED',
                    'recipient_hash'=>$old['RECIPIENT_HASH']??null,
                    'financial_effect_authorized'=>false];
            }
            $snapshot=[
                'IDENTITY_BINDING_ID'=>$identity->bindingId(),
                'IDENTITY_HASH'=>$identity->fingerprint(),
                'PAYER_PARTY_KEY'=>$caseRow['PAYER_PARTY_KEY'],
                'VERIFIED_EMAIL'=>$email,'RECIPIENT_HASH'=>hash('sha256',$email),
                'EVIDENCE_REF'=>$proof['evidence_ref'],
                'EVIDENCE_HASH'=>$proof['evidence_hash'],
                'EVIDENCE_SIZE'=>$proof['evidence_size'],
                'REVIEW_STATEMENT'=>trim($p['review_statement']),
                'REVIEWED_BY'=>$actor['actor_id'],
            ];
            if($old!==null){
                foreach($snapshot as $key=>$value){
                    if((string)($old[$key]??'')!==(string)$value){
                        throw new \DomainException('UC090 verified contact cannot be silently replaced.');
                    }
                }
                $reused=true;
            }else{
                LateDiscountFamilyData::write($this->db,
                    'INSERT INTO uc090_family_notification_contact '
                    .'(CASE_ID,IDENTITY_BINDING_ID,IDENTITY_HASH,PAYER_PARTY_KEY,'
                    .'VERIFIED_EMAIL,RECIPIENT_HASH,EVIDENCE_REF,EVIDENCE_HASH,'
                    .'EVIDENCE_SIZE,REVIEW_STATEMENT,REVIEWED_BY,STATUS) '
                    ."VALUES (?,?,?,?,?,?,?,?,?,?,?,'ACTIVE')",[
                        $case,...array_values($snapshot)
                    ]);
                (new SifAuditEventRepository())->append($this->db,[
                    'request_id'=>$request,'correlation_id'=>$case,
                    'action'=>'UC090_FAMILY_NOTIFICATION_CONTACT_REVIEWED',
                    'result'=>'SUCCEEDED','resource_type'=>'COMMERCIAL_REQUEST',
                    'resource_id'=>$request,'source_environment'=>'DEVELOPMENT',
                    'source_channel'=>'INTERNAL_API','actor_type'=>'INTERNAL_USER',
                    'actor_id'=>$actor['actor_id'],
                    'actor_role'=>array_values(array_intersect($actor['roles'],$this->roles))[0],
                    'reason_code'=>'INDEPENDENTLY_REVIEWED_PAYER_CONTACT',
                    'after_hash'=>$snapshot['RECIPIENT_HASH'],
                    'changeset'=>[
                        'case_id'=>$case,'recipient_hash'=>$snapshot['RECIPIENT_HASH'],
                        'evidence_hash'=>$proof['evidence_hash'],
                        'financial_effect_authorized'=>false,
                    ]
                ]);
                $reused=false;
            }
            if($this->db->commit()!==true||$this->db->inTransaction())
                throw new \RuntimeException('UC090 family contact COMMIT unknown.');
            return ['case_id'=>$case,'status'=>'CONTACT_REVIEWED',
                'recipient_hash'=>$snapshot['RECIPIENT_HASH'],
                'reused'=>$reused,'financial_effect_authorized'=>false];
        }catch(\Throwable $e){
            if($this->db->inTransaction()){
                try{
                    if($this->db->rollBack()!==true||$this->db->inTransaction())throw new \RuntimeException('rollback');
                }catch(\Throwable){throw new \RuntimeException('UC090 contact DB outcome unknown.',0,$e);}
            }
            throw $e;
        }
    }
}
