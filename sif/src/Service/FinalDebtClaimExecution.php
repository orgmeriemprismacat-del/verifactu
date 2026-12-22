<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DebtClaimCaseRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/**
 * FAC027: the M transition is not a UC006 economic cancellation.
 * The automatic scope is a sole enrollment original F1 (individual or
 * current attributed entity), whose
 * obligation and all allocations reconcile. All other scopes require their
 * existing payer/cancellation authority, never a guess from WEB.
 * The writer is a separately provisioned academic connection, not SIF's
 * shared readonly WEB account. No money or certificate field is written.
 */
final class FinalDebtClaimExecution
{
    public function __construct(private PDO $sif, private PDO $web,
        private DebtClaimCaseRepository $cases, private DebtClaimPolicy $policy,
        private DebtClaimNotificationService $notifications) {}

    private static function query(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $q=$db->prepare($sql);
        if (!$q || !$q->execute($args)) throw SifException::unavailable('FINAL source unavailable');
        return $q;
    }

    private function scope(int $id, \Closure $run): array
    {
        if ($id<1 || getenv('SIF_ENV')!=='development'
            || strtoupper(trim((string)getenv('SIF_DEBT_CLAIM_EXTENSION_GUARD_MODE')))!=='LEGACY_NONE'
            || $this->sif===$this->web || $this->sif->inTransaction() || $this->web->inTransaction()
            || self::query($this->sif,'SELECT DATABASE()')->fetchColumn()!=='sif_dev'
            || self::query($this->web,'SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw SifException::conflict('FINAL environment or extension evidence unavailable');
        $locks=[]; $academicLock=false;
        try {
            foreach (['prisma:payment-otp:'.$id,'sif:uc014:course:'.$id] as $lock) {
                if ((int)self::query($this->sif,'SELECT GET_LOCK(?,5)',[$lock])->fetchColumn()!==1)
                    throw SifException::conflict('FINAL scope busy');
                $locks[]=$lock;
            }
            $academicLock=(int)self::query($this->web,'SELECT GET_LOCK(?,5)',['uc013-academic-source:'.$id])->fetchColumn()===1;
            if(!$academicLock) throw SifException::conflict('FINAL academic scope busy');
            return $run();
        } finally {
            try {
                if ($this->web->inTransaction()) $this->web->rollBack();
            } finally {
                if ($this->sif->inTransaction()) $this->sif->rollBack();
                if($academicLock) self::query($this->web,'SELECT RELEASE_LOCK(?)',['uc013-academic-source:'.$id]);
                foreach(array_reverse($locks) as $lock) self::query($this->sif,'SELECT RELEASE_LOCK(?)',[$lock]);
            }
        }
    }

    private function begin(int $id): void
    {
        if (!$this->sif->beginTransaction()) throw SifException::unavailable('FINAL SIF transaction unavailable');
        (new EnrollmentPaymentFlowLockRepository())->lockInscription($this->sif,$id);
        if (!$this->web->beginTransaction()) throw SifException::unavailable('FINAL WEB transaction unavailable');
    }

    private function source(int $id,bool $cancellation=false): array
    {
        $rows=self::query($this->web,"SELECT ID,IDPAG,TIPUS_INSC,ENTITAT,`ANY`,MES,CURS,Grup,usuari,DNI,CORREU,
            CERTIFICAT,GENERAT,`INSC CURS` AS state,A_PAGAR,PAGAMENT,FRACCIONAT,FRACCIO,TIPUS_DESC,USOC_PAYMENT_MODEL,
            reclamat,data_reclamacio,DATA_BAIXA,QUI_BAIXA,MOTIU_BAIXA,pag_observacions,OBSERVACIONS
            FROM inscripcions WHERE ID=? LIMIT 2 FOR UPDATE",[$id])->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1) throw SifException::conflict('FINAL enrollment unavailable');
        $r=$rows[0];
        $courses=self::query($this->web,'SELECT DATAF FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2 FOR UPDATE',
            [$r['ANY'],$r['MES'],$r['CURS']])->fetchAll(PDO::FETCH_ASSOC);
        if(count($courses)!==1) throw SifException::conflict('FINAL course unavailable');
        $r['DATAF']=$courses[0]['DATAF'];
        $day=substr((string)$r['DATAF'],0,10);
        $end=\DateTimeImmutable::createFromFormat('!Y-m-d',$day,new \DateTimeZone('Europe/Madrid'));
        if(!$end||$end->format('Y-m-d')!==$day) throw SifException::conflict('FINAL course date invalid');
        $members=self::query($this->web,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR UPDATE',[$r['IDPAG']])->fetchAll(PDO::FETCH_COLUMN);
        if ($r['TIPUS_INSC']!=='I' || ($cancellation && $r['ENTITAT']!==null) || (int)$r['IDPAG']<=0 || count($members)!==1
            || (int)$members[0]!==$id || (int)$r['TIPUS_DESC']===4 || trim((string)$r['USOC_PAYMENT_MODEL'])!==''
            || self::query($this->web,'SELECT USAT FROM regal WHERE USAT=? LIMIT 1 FOR UPDATE',[$id])->fetchColumn()!==false
            || (!$cancellation&&(!empty($r['FRACCIONAT'])||!empty($r['FRACCIO'])))
            || trim((string)$r['CERTIFICAT'])==='' || ($cancellation ? $r['CERTIFICAT']!=='no aprovat' : $r['CERTIFICAT']==='no aprovat')
            || trim((string)$r['usuari'])==='' || trim((string)$r['Grup'])===''
            || filter_var(trim((string)$r['CORREU']),FILTER_VALIDATE_EMAIL)===false)
            throw SifException::conflict('FINAL requires canonical payer or UC006 review');
        return $r;
    }

    private static function hash(array $r): string
    { return hash('sha256',json_encode($r,JSON_THROW_ON_ERROR)); }

    private static function academicHash(array $r): string
    {
        $fields=['ID','IDPAG','TIPUS_INSC','ENTITAT','ANY','MES','CURS','Grup','usuari','DNI','CORREU','CERTIFICAT','GENERAT','DATAF'];
        return self::hash(array_intersect_key($r,array_flip($fields)));
    }

    private function evidence(int $id,array $r): array
    {
        if ($r['state']!=='1' || !in_array((string)$r['DATA_BAIXA'],['','0000-00-00','0000-00-00 00:00:00'],true)
            || str_contains((string)$r['OBSERVACIONS'],'[SIF_UC012_FINAL:'))
            throw SifException::conflict('FINAL not a fresh active course');
        $order=(int)$r['IDPAG'];
        $proof=(new WithdrawalDebtEligibilityService())->inspectActiveFinal($this->sif,$this->web,$id);
        $payer=$this->payerProof($id,$r,$proof['pending_cents']);
        $context=['enrollment_state'=>'1','course_end_at'=>(string)$r['DATAF'],'pending_amount'=>$proof['amount'],
            'total_due'=>(string)$r['A_PAGAR'],'paid_amount'=>(string)$r['PAGAMENT']];
        $decision=$this->policy->evaluate('FINAL',null,false,new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')),$context);
        if (!$decision['allowed']) throw SifException::conflict('FINAL policy no longer eligible');
        return $context+['source_type'=>'LEGACY_INSCRIPTION','source_id'=>(string)$id,'stage'=>'FINAL',
            'reason_code'=>'FINAL_APPROVED_DEBT','policy_version'=>$this->policy->version(),'extension_active'=>false,
            'uuid_factura'=>$proof['uuid_factura'],'payer_type'=>$payer['payer_type'],
            'payer_key_hash'=>$payer['payer_key_hash'],'idpag'=>$order,'target'=>'M',
            'web_hash'=>self::hash($r),'economic_hash'=>$proof['fingerprint'],
            'recipient_hash'=>$payer['recipient_hash'],'payer_proof_hash'=>$payer['payer_proof_hash'],
            'academic_hash'=>self::academicHash($r)];
    }

    /** Same identity and current DEBT/contact relationship as #2219.
     * Entity scope is only an individually attributed obligation, never an
     * inference from a shared IDPAG or a legacy responsible contact alone. */
    private function payerProof(int $id,array $r,int $pending): array
    {
        $order=(int)$r['IDPAG']; $entity=trim((string)$r['ENTITAT']);
        if(!CoursePayerEvents::enforce($this->sif)) throw SifException::conflict('FINAL payer journal unavailable');
        $debt=CoursePayerEvents::latest($this->sif,$order,'DEBT');
        $contacts=self::query($this->sif,"SELECT UUID_AUTHORIZATION,PAYER_EMAIL,EMAIL_SHA256 FROM payment_access_contact
            WHERE SOURCE_TYPE='CURS' AND ID_INSC=? AND IDPAG=? AND STATUS='ACTIVE' LIMIT 2 FOR UPDATE",[$id,$order])->fetchAll(PDO::FETCH_ASSOC);
        if($r['ENTITAT']===null) {
            if(($debt&&($debt['operation']!=='RELEASE'||(int)$debt['enrollment_id']!==$id))||$contacts!==[])
                throw SifException::conflict('FINAL third payer requires review');
            return ['payer_type'=>'INDIVIDUAL','payer_key_hash'=>hash('sha256','INSC|'.$id),
                'recipient_hash'=>hash('sha256',strtolower(trim((string)$r['CORREU']))),
                'payer_proof_hash'=>self::hash([$debt['seq']??null])];
        }
        if($entity===''||!$debt||$debt['operation']==='RELEASE'||(int)$debt['enrollment_id']!==$id
            ||(int)$debt['pending_cents']!==$pending||count($contacts)!==1)
            throw SifException::conflict('FINAL entity debt not attributed');
        $contact=$contacts[0]; $assignment=json_decode($debt['entity_json'],true,8,JSON_THROW_ON_ERROR);
        $email=strtolower(trim((string)$contact['PAYER_EMAIL']));
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)||$contact['EMAIL_SHA256']!==hash('sha256',$email)
            ||$debt['authorization_uuid']!==$contact['UUID_AUTHORIZATION']
            ||strtoupper(trim((string)($assignment['entity']??'')))!==strtoupper($entity))
            throw SifException::conflict('FINAL entity contact changed');
        return ['payer_type'=>'ENTITY','payer_key_hash'=>hash('sha256','ENTITY|'.strtoupper($entity)),
            'recipient_hash'=>hash('sha256',$email),'payer_proof_hash'=>self::hash([$debt['seq'],$contact['UUID_AUTHORIZATION']])];
    }

    private function prior(int $id): ?array
    {
        // A FINAL on even a closed case must not be repeated.
        $rows=self::query($this->sif,"SELECT e.* FROM debt_claim_event e JOIN debt_claim_case c ON c.UUID_CASE=e.UUID_CASE
            WHERE c.SOURCE_TYPE='LEGACY_INSCRIPTION' AND c.SOURCE_ID=? AND e.STAGE='FINAL' AND e.EVENT_TYPE='NOTICE'
            LIMIT 2 FOR UPDATE",[(string)$id])->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)>1) throw SifException::conflict('Ambiguous FINAL history');
        return $rows[0]??null;
    }

    /** Gate the handoff, not the UC006 economics. UC006 independently
     * resolves NONE/paid and any fiscal decision with its existing journal. */
    public function previewCancellation(int $id): array
    {
        return $this->scope($id,function()use($id):array{
            $this->begin($id);
            $r=$this->source($id,true);
            if($r['state']!=='1'||$this->prior($id)!==null
                ||!in_array((string)$r['DATA_BAIXA'],['','0000-00-00','0000-00-00 00:00:00'],true))
                throw SifException::conflict('FINAL cancellation requires reconciliation');
            $total=TransitionalCourseTerms::cents((string)$r['A_PAGAR']);
            $paid=TransitionalCourseTerms::cents((string)$r['PAGAMENT']);
            if($paid<0||$paid>=$total) throw SifException::conflict('FINAL candidate changed');
            $policy=$this->policy->evaluate('FINAL',null,false,new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')),[
                'enrollment_state'=>'1','course_end_at'=>(string)$r['DATAF'],
                'pending_amount'=>sprintf('%d.%02d',intdiv($total-$paid,100),($total-$paid)%100)]);
            if(!$policy['allowed']) throw SifException::conflict('FINAL window not reached');
            return ['ok'=>true,'status'=>'UC006_REQUIRED','source_id'=>(string)$id,'target'=>'X',
                'ticket'=>self::hash($r)];
        });
    }

    public function preview(int $id,array $actor): array
    {
        return $this->scope($id,function()use($id,$actor):array{
            $this->begin($id);
            $r=$this->source($id);
            $event=$this->prior($id);
            if($event!==null) {
                if($event['RESULT']!=='REQUESTED'||$event['ACTOR_ID']!==$actor['actor_id'])
                    throw SifException::conflict('FINAL already registered; reconcile it');
                $p=self::payload($event);
                return ['ok'=>true,'status'=>'RESUME','source_id'=>(string)$id,'ticket'=>self::hash($p),
                    'pending_amount'=>$p['pending_amount'],'target'=>'M','payer_type'=>$p['payer_type'],'recipient_hash'=>$p['recipient_hash']];
            }
            $p=$this->evidence($id,$r);
            return ['ok'=>true,'status'=>'READY','source_id'=>(string)$id,'ticket'=>self::hash($p),
                'pending_amount'=>$p['pending_amount'],'target'=>'M','payer_type'=>$p['payer_type'],'recipient_hash'=>$p['recipient_hash']];
        });
    }

    private static function payload(array $event): array
    {
        $p=json_decode((string)$event['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
        // MySQL JSON order is not a stable serialization. Rebuild the
        // canonical ticket in the same order used by evidence().
        $keys=['enrollment_state','course_end_at','pending_amount','total_due','paid_amount','source_type','source_id','stage',
            'reason_code','policy_version','extension_active','uuid_factura','payer_type','payer_key_hash','idpag','target','web_hash','economic_hash','recipient_hash','payer_proof_hash','academic_hash'];
        $ordered=[];
        foreach($keys as $key) {
            if(!is_array($p)||!array_key_exists($key,$p)) throw SifException::conflict('FINAL journal has another contract');
            $ordered[$key]=$p[$key];
        }
        $p=$ordered;
        return $p;
    }

    public function execute(int $id,string $ticket,array $actor): array
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$ticket)) throw SifException::validation('Invalid FINAL ticket');
        return $this->scope($id,function()use($id,$ticket,$actor):array{
            $this->begin($id);
            $r=$this->source($id);
            $event=$this->prior($id);
            if($event===null) {
                $p=$this->evidence($id,$r);
                if(!hash_equals(self::hash($p),$ticket)) throw SifException::conflict('FINAL preview changed');
                $case=$this->cases->findOpenBySource($this->sif,'LEGACY_INSCRIPTION',(string)$id,true);
                if($case!==null) {
                    if(($case['UUID_FACTURA']!==null&&$case['UUID_FACTURA']!==$p['uuid_factura'])
                        ||$case['PAYER_TYPE']!==$p['payer_type']||$case['PAYER_KEY_HASH']!==$p['payer_key_hash'])
                        throw SifException::conflict('FINAL existing UC012 case identity differs');
                } else {
                    $case=$this->cases->openOrReuse($this->sif,'LEGACY_INSCRIPTION',(string)$id,'FINAL',
                        $this->policy->version(),$p['reason_code'],(string)$actor['actor_id'],(array)$actor['roles'],
                        $p['uuid_factura'],$p['payer_type'],$p['payer_key_hash']);
                }
                if($case['STATE']!=='OPEN'||$this->cases->findRequestedNoticeForCase($this->sif,$case['UUID_CASE'],true)!==null)
                    throw SifException::conflict('FINAL conflicts with another UC012 notice');
                $event=$this->cases->prepareNotice($this->sif,$case['UUID_CASE'],'FINAL|'.$id,
                    (string)$actor['request_id'],'FINAL',$p,(string)$actor['actor_id'],
                    null,'INTERNAL_API',(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s.u'));
                // Commit the REQUESTED journal BEFORE any external academic effect.
                $this->web->rollBack();
                $this->sif->commit();
                $this->begin($id);
                $r=$this->source($id);
                $event=$this->prior($id);
                if($event===null) throw SifException::conflict('FINAL journal not durable');
            }
            $p=self::payload($event);
            $case=$this->cases->findByUuid($this->sif,$event['UUID_CASE'],true);
            if($case===null||$case['STATE']!=='OPEN'||$case['PAYER_KEY_HASH']!==$p['payer_key_hash']||$case['PAYER_TYPE']!==$p['payer_type']
                ||($case['UUID_FACTURA']!==null&&$case['UUID_FACTURA']!==$p['uuid_factura'])) throw SifException::conflict('FINAL case not open or identity changed');
            if($event['RESULT']!=='REQUESTED'||$event['ACTOR_ID']!==$actor['actor_id']||!hash_equals(self::hash($p),$ticket))
                throw SifException::conflict('FINAL confirmation does not match pending journal');
            $marker='[SIF_UC012_FINAL:'.$event['UUID_EVENT'].']';
            if($r['state']==='1'){
                if(!hash_equals(self::hash($this->evidence($id,$r)),$ticket))
                    throw SifException::conflict('FINAL evidence changed after preparation');
                $engine=self::query($this->web,"SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'")->fetchColumn();
                if($engine!=='InnoDB') throw SifException::conflict('FINAL WEB writer not transactional');
                $reason='Deutor';
                $append=static fn($old)=>((string)$old===''?'':$old.'. ').$reason;
                $q=self::query($this->web,"UPDATE inscripcions SET `INSC CURS`='M',data_reclamacio=CURRENT_TIME,
                    DATA_BAIXA=UTC_TIMESTAMP(),QUI_BAIXA=?,MOTIU_BAIXA=?,pag_observacions=?,
                    OBSERVACIONS=CONCAT(COALESCE(OBSERVACIONS,''),' ',?) WHERE ID=? AND `INSC CURS`='1'",
                    [$actor['actor_id'],$append($r['MOTIU_BAIXA']),$append($r['pag_observacions']),$marker,$id]);
                if($q->rowCount()!==1) throw SifException::conflict('FINAL WEB transition not confirmed');
                $saved=$this->source($id);
                if($saved['state']!=='M'||$saved['MOTIU_BAIXA']!==$append($r['MOTIU_BAIXA'])
                    ||$saved['pag_observacions']!==$append($r['pag_observacions'])
                    ||$saved['OBSERVACIONS']!==(string)$r['OBSERVACIONS'].' '.$marker
                    ||$saved['QUI_BAIXA']!==$actor['actor_id']||$saved['CERTIFICAT']!==$r['CERTIFICAT']
                    ||$saved['GENERAT']!==$r['GENERAT']||$saved['PAGAMENT']!==$r['PAGAMENT']||$saved['A_PAGAR']!==$r['A_PAGAR'])
                    throw SifException::conflict('FINAL WEB projection differs');
                $r=$saved;
            } elseif($r['state']!=='M'||substr_count((string)$r['OBSERVACIONS'],$marker)!==1
                ||$r['QUI_BAIXA']!==$actor['actor_id']||$p['idpag']!==(int)$r['IDPAG']
                ||$p['total_due']!==(string)$r['A_PAGAR']||$p['paid_amount']!==(string)$r['PAGAMENT']
                ||$p['academic_hash']!==self::academicHash($r))
                throw SifException::conflict('FINAL WEB replay requires reconciliation');
            $this->web->commit();
            $this->sif->commit();
            // The canonical blocker demands a committed DATA_BAIXA. Retain
            // named CURS/OTP locks across the commits and use the same service.
            $block=(new PaymentLinkSourceBlockService())->block($this->sif,$this->web,[
                'source_type'=>'CURS','source_id'=>(string)$id,'idpag'=>$p['idpag'],
                'reason_code'=>'WITHDRAWAL','actor_id'=>$actor['actor_id']]);
            if(($block['blocked']??null)!==true) throw SifException::conflict('FINAL original link not blocked');
            return ['ok'=>true,'source_id'=>(string)$id,'status'=>'ACADEMIC_WEB_APPLIED',
                'uuid_event'=>$event['UUID_EVENT'],'ticket'=>$ticket,
                'payer_type'=>$p['payer_type'],'recipient_hash'=>$p['recipient_hash'],
                'academic_identity'=>hash('sha256',json_encode([$r['ANY'],$r['CURS'],$r['MES'],$r['Grup'],$r['usuari']],JSON_THROW_ON_ERROR))];
        });
    }
    /** Called only by the signed INTRA adapter after its existing Moodle
     * withdrawal service has confirmed both campuses. Delivery remains in
     * #2219, never in the browser or this academic writer. */
    public function queue(int $id,string $ticket,array $moodle,array $actor): array
    {
        if(!($moodle===['applicable'=>false])&&(array_keys($moodle)!==['current','previous']||array_diff($moodle,['WITHDRAWN','ABSENT'])!==[]))
            throw SifException::validation('FINAL campus receipt not confirmed');
        return $this->scope($id,function()use($id,$ticket,$actor,$moodle):array{
            $this->begin($id);
            $r=$this->source($id);
            $event=$this->prior($id);
            if($event===null) throw SifException::conflict('FINAL journal missing');
            $p=self::payload($event);
            $marker='[SIF_UC012_FINAL:'.$event['UUID_EVENT'].']';
            if($event['RESULT']!=='REQUESTED'||$event['ACTOR_ID']!==$actor['actor_id']||!hash_equals(self::hash($p),$ticket)
                ||$r['state']!=='M'||substr_count((string)$r['OBSERVACIONS'],$marker)!==1
                ||$r['QUI_BAIXA']!==$actor['actor_id']||$p['academic_hash']!==self::academicHash($r)
                ||$p['total_due']!==(string)$r['A_PAGAR']||$p['paid_amount']!==(string)$r['PAGAMENT'])
                throw SifException::conflict('FINAL academic acknowledgement differs');
            $proof=(new WithdrawalDebtEligibilityService())->inspect($this->sif,$this->web,$id);
            if($proof['uuid_factura']!==$p['uuid_factura']||$proof['amount']!==$p['pending_amount']||$proof['idpag']!==$p['idpag'])
                throw SifException::conflict('FINAL original outstanding debt changed');
            $payer=$this->payerProof($id,$r,$proof['pending_cents']);
            foreach($payer as $key=>$value) if($p[$key]!==$value) throw SifException::conflict('FINAL payer changed before communication');
            if(($p['payer_type']==='ENTITY')!==($moodle===['applicable'=>false])) throw SifException::conflict('FINAL campus scope differs');
            $case=$this->cases->findByUuid($this->sif,$event['UUID_CASE'],true);
            if($case===null||$case['STATE']!=='OPEN'||$case['PAYER_KEY_HASH']!==$p['payer_key_hash']||($case['UUID_FACTURA']!==null&&$case['UUID_FACTURA']!==$p['uuid_factura'])) throw SifException::conflict('FINAL case not open');
            $notification=$this->notifications->enqueue($this->sif,$case,$event);
            $this->web->rollBack();
            $this->sif->commit();
            return ['ok'=>true,'source_id'=>(string)$id,'status'=>'COMMUNICATION_PENDING',
                'uuid_event'=>$event['UUID_EVENT'],'notification_status'=>$notification['status']??null];
        });
    }

}
