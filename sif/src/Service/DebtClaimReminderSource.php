<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

/**
 * Fresh UC012 facts from the original WEB enrollment and current SIF
 * payment/payer evidence. Never trusts HTTP-supplied contact or amount.
 * Only single CURS enrollments with evidenced payable links are supported.
 */
final class DebtClaimReminderSource
{
    private ?int $scope = null;
    private ?array $lockedPaymentScope = null;
    private ?PDO $intra = null;
    private ?\Closure $editionCheckpoint = null;

    public function __construct(
        private PDO $db,
        private PDO $web,
        private DebtClaimPolicy $policy,
        private array|\Closure $providers,
        private ?\Closure $openIntra = null
    ) {}

    private static function query(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);
        if (!$s || !$s->execute($args)) throw new \RuntimeException('UC012 evidence unavailable');
        return $s;
    }

    public function withScope(string $sourceId, \Closure $run, bool $reconcile = false): array
    {
        if (getenv('SIF_ENV')!=='development'
            || (!$reconcile && strtoupper(trim((string)getenv('SIF_DEBT_CLAIM_EXTENSION_GUARD_MODE')))!=='LEGACY_NONE')
            || $this->db===$this->web || $this->db->inTransaction() || $this->web->inTransaction()
            || !$this->db->getAttribute(PDO::ATTR_AUTOCOMMIT) || !$this->web->getAttribute(PDO::ATTR_AUTOCOMMIT)
            || $this->scope!==null || $this->intra!==null || !preg_match('/^[1-9][0-9]{0,9}$/D',$sourceId)
            || (int)$sourceId>2147483647
            || self::query($this->db,'SELECT DATABASE()')->fetchColumn()!=='sif_dev'
            || self::query($this->web,'SELECT DATABASE()')->fetchColumn()!=='web_dev') {
            throw new \DomainException('UC012 evidence unavailable');
        }
        $id=(int)$sourceId;
        return Cur010ProjectionScope::run($this->db,$this->web,[$id],
            fn(\Closure $checkpoint):array=>$this->withScopeOwned($id,$run,$checkpoint),false);
    }

    private function withScopeOwned(int $id,\Closure $run,\Closure $checkpoint):array
    {
        $this->editionCheckpoint=$checkpoint;
        // Same lock order as CurrentCoursePayerInvitationReader / Payer V2.
        $locks=[];
        try {
            [$shared,$order,$sharedLocks]=DebtClaimDefaulterSharedScope::lockNames($this->web,$id);
            foreach (array_merge($sharedLocks,['prisma:payment-otp:'.$id,'sif:uc014:course:'.$id]) as $lock) {
                if ((int)self::query($this->db,'SELECT GET_LOCK(?,3)',[$lock])->fetchColumn()!==1) {
                    throw new \DomainException('UC012 scope busy');
                }
                $locks[]=$lock;
            }
            $checkpoint();
            if (!$this->web->beginTransaction()) throw new \RuntimeException('WEB scope unavailable');
            $this->scope=$id; $this->lockedPaymentScope=[$shared,$order];
            return $run();
        } finally {
            $this->scope=null; $this->lockedPaymentScope=null; $this->editionCheckpoint=null;
            try {
                try { if ($this->intra!==null && $this->intra->inTransaction()) $this->intra->rollBack(); }
                finally {
                    $this->intra=null;
                    try { if ($this->db->inTransaction()) $this->db->rollBack(); }
                    finally { if ($this->web->inTransaction()) $this->web->rollBack(); }
                }
            } finally {
                foreach (array_reverse($locks) as $lock) self::query($this->db,'SELECT RELEASE_LOCK(?)',[$lock]);
            }
        }
    }

    /** Historical #224 identity contract, not an email hash. */
    public static function payerIdentity(int $id,string $entity): array
    {
        return trim($entity)==='' ? ['INDIVIDUAL',hash('sha256','INSC|'.$id)]
            : ['ENTITY',hash('sha256','ENTITY|'.strtoupper(trim($entity)))];
    }

    private static function money(int $cents): string
    {
        return intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT);
    }

    public function read(array $case,array $event,bool $acceptedCopy = false): array
    {
        $id=$this->scope;
        if ($id===null || !$this->web->inTransaction() || $this->db->inTransaction()
            || (string)$id!==$case['SOURCE_ID'] || $case['STATE']!=='OPEN'
            || $event['RESULT']!==($acceptedCopy?'APPLIED':'REQUESTED') || $event['EVENT_TYPE']!=='NOTICE'
            || ($acceptedCopy && $event['STAGE']!=='DEFAULTER')
            || $case['UUID_CASE']!==$event['UUID_CASE']) throw new \DomainException('UC012 scope changed');
        $rows=self::query($this->web,'SELECT ID,IDPAG,ENTITAT,TIPUS_INSC,`INSC CURS`,`ANY`,MES,CURS,A_PAGAR,PAGAMENT,
            DATA_INSC,reclamat AS legacy_claim,pag_observacions AS legacy_payment_notes,CERTIFICAT,
            data_reclamacio AS legacy_notice,NOM,COGNOMS,CORREU FROM inscripcions WHERE ID=? LIMIT 2 FOR UPDATE',[$id])->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw new \DomainException('UC012 enrollment unavailable');
        $r=$rows[0];
        $defaulter=$event['STAGE']==='DEFAULTER';
        $order=(int)$r['IDPAG'];
        $entity=trim((string)$r['ENTITAT']);
        $shared=DebtClaimDefaulterSharedScope::source((string)$r['TIPUS_INSC']);
        $legacyDefaulter=$defaulter&&DebtClaimTransitionalInvitation::legacyMode($shared??'CURS');
        if ($this->lockedPaymentScope!==[$shared,$order] || $order<=0 || (string)$r['INSC CURS']!==($defaulter?'M':'1')
            || ($shared!==null ? (!$defaulter) :
                ((!$legacyDefaulter ? $r['TIPUS_INSC']!=='I' : !DebtClaimDefaulterSource::legacyCourseType($r['TIPUS_INSC'])) || (int)self::query($this->web,'SELECT COUNT(*) FROM inscripcions WHERE IDPAG=?',[$order])->fetchColumn()!==1))) {
            throw new \DomainException('UC012 enrollment not a sole active course');
        }
        $courses=self::query($this->web,'SELECT NOM_CURS,DATAI,DATAF FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2 FOR UPDATE',
            [$r['ANY'],$r['MES'],$r['CURS']])->fetchAll(PDO::FETCH_ASSOC);
        if (count($courses)!==1) throw new \DomainException('UC012 course unavailable');
        $course=$courses[0];
        $total=TransitionalCourseTerms::cents((string)$r['A_PAGAR']);
        $paid=TransitionalCourseTerms::cents((string)$r['PAGAMENT']);
        $pending=$total-$paid;
        if ($paid<0 || $pending<=0) throw new \DomainException('UC012 debt changed');

        [$type,$hash]=$defaulter?DebtClaimDefaulterSharedScope::identity($id,$order,(string)$r['TIPUS_INSC'],$entity):self::payerIdentity($id,$entity);
        if ($case['PAYER_TYPE']!==$type || !hash_equals((string)$case['PAYER_KEY_HASH'],$hash)) {
            throw new \DomainException('UC012 payer changed');
        }
        $snapshot=json_decode($event['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
        $current=[
            'enrollment_state'=>$defaulter?'M':'1','enrollment_at'=>(string)$r['DATA_INSC'],
            'course_start_at'=>(string)$course['DATAI'],'course_end_at'=>(string)$course['DATAF'],
            'total_due'=>self::money($total),'paid_amount'=>self::money($paid),'pending_amount'=>self::money($pending),
            'has_previous_claim'=>trim((string)$r['legacy_claim'])!=='',
            'course_end_claimed'=>stripos((string)$r['legacy_payment_notes'],'Reclamat fi de curs')!==false,
            'certificate_present'=>$defaulter?(string)$r['CERTIFICAT']!=='':trim((string)$r['CERTIFICAT'])!=='',
        ];
        if ($defaulter) {
            $current['reason_code']=DebtClaimDefaulterSource::reason($r);
            $current['payer_type']=$type;
            $current['source_idpag']=$order;
        }
        foreach ($current as $key=>$value) {
            // The successful notice itself can set this legacy marker. Only the
            // archive path may ignore it; all payable facts must still match.
            if ($acceptedCopy && $key==='has_previous_claim') continue;
            if (($snapshot[$key]??null)!==$value) throw new \DomainException('UC012 enrollment changed');
        }
        if (($snapshot['extension_active']??null)!==false || ($snapshot['payer_key_hash']??null)!==$hash
            || ($snapshot['payer_type']??null)!==$type || ($snapshot['policy_version']??null)!==$this->policy->version()) {
            throw new \DomainException('UC012 policy changed');
        }
        $tz=new \DateTimeZone('Europe/Madrid');
        $last=trim((string)$r['legacy_notice']);
        $last=$defaulter?DebtClaimDefaulterSource::noticeDate($r['legacy_notice']):($last===''?null:new \DateTimeImmutable($last,$tz));
        $caseLast=$defaulter?DebtClaimDefaulterSource::noticeDate($case['LAST_NOTICE_AT']??null):null;
        $effective=$caseLast!==null&&($last===null||$caseLast>$last)?$caseLast:$last;
        if (!$acceptedCopy && (($snapshot['legacy_last_notice_at']??null)!==($last?->format('Y-m-d H:i:s.u'))
            || ($this->policy->evaluate($event['STAGE'],$effective,false,new \DateTimeImmutable('now',$tz),$current)['allowed']??false)!==true)) {
            throw new \DomainException('UC012 reminder no longer eligible');
        }

        if ($legacyDefaulter) {
            if ($entity!=='') DebtClaimDefaulterSharedScope::openEntityMandate($this->intra,$this->openIntra);
            $contact=DebtClaimTransitionalInvitation::evidence($this->db,$this->web,$r,$this->intra);
            if (($snapshot['source_evidence_sha256']??null)!==$contact['scope_hash'])
                throw new \DomainException('FAC028 historical evidence changed');
            return [[
                'source_type'=>'LEGACY_INSCRIPTION','source_id'=>(string)$id,'payer_key_hash'=>$hash,
                'active_debt_verified'=>true,'recipient_verified'=>true,
                'third_payer'=>$entity!==''||$shared==='GRUP',
                'name'=>$contact['name'],'email'=>$contact['email'],
                'student_name'=>(string)$r['NOM'],'student_surname'=>(string)$r['COGNOMS'],'student_email'=>(string)$r['CORREU'],
                'reason_code'=>$current['reason_code'],'course'=>(string)$course['NOM_CURS'],
                'course_date'=>substr((string)$course['DATAF'],0,10),'pending_decimal'=>self::money($pending),
                'shared_source'=>$shared,'transitional_invitation'=>true,
            ],DebtClaimTransitionalInvitation::url((string)$event['UUID_EVENT'])];
        }
        if ($shared!==null) {
            if ($entity!=='') DebtClaimDefaulterSharedScope::openEntityMandate($this->intra,$this->openIntra);
            $scope=DebtClaimDefaulterSharedScope::read($this->db,$this->web,$id,$order,$shared,$this->intra);
            if (($snapshot['source_evidence_sha256']??null)!==$scope['scope_hash'])
                throw new \DomainException('Shared payer or balance changed');
            $contact=$scope['contact'];
            return [[
                'source_type'=>'LEGACY_INSCRIPTION','source_id'=>(string)$id,'payer_key_hash'=>$hash,
                'active_debt_verified'=>true,'recipient_verified'=>true,
                'third_payer'=>$entity!==''||$shared==='GRUP'||$contact['uuid']!=='',
                'name'=>$contact['name'],'email'=>$contact['email'],
                'student_name'=>(string)$r['NOM'],'student_surname'=>(string)$r['COGNOMS'],'student_email'=>(string)$r['CORREU'],
                'reason_code'=>$current['reason_code'],'course'=>(string)$course['NOM_CURS'],
                'course_date'=>substr((string)$course['DATAF'],0,10),'pending_decimal'=>self::money($pending),
                'shared_source'=>$shared,
            ],$scope['url']];
        }
        $providers=$this->providers instanceof \Closure ? ($this->providers)() : $this->providers;
        if (!is_array($providers) || !CourseTermsFundEvidence::supported($providers)) throw new \DomainException('UC012 canonical fund evidence unavailable');
        if ($defaulter && ($snapshot['source_evidence_sha256']??null)!==DebtClaimDefaulterSource::singleEvidence($this->db,$r))
            throw new \DomainException('Defaulter recipient or invitation changed');

        // Reconcile legacy payer identity with current authorized payment
        // contact. A revoked or moved authorization must not restore student
        // email; noticeInvitation independently checks exactly that rule.
        $contacts=self::query($this->db,"SELECT UUID_AUTHORIZATION,PAYER_NAME,PAYER_EMAIL,EMAIL_SHA256
            FROM payment_access_contact WHERE SOURCE_TYPE='CURS' AND ID_INSC=? AND IDPAG=? AND STATUS='ACTIVE' LIMIT 2",
            [$id,$order])->fetchAll(PDO::FETCH_ASSOC);
        if (count($contacts)>1) throw new \DomainException('UC012 contact ambiguous');
        $contact=$contacts[0]??null;
        $name=$contact?trim((string)$contact['PAYER_NAME']):trim((string)$r['NOM']);
        $email=strtolower(trim((string)($contact['PAYER_EMAIL']??$r['CORREU'])));
        $emailHash=hash('sha256',$email);
        if ($contact && !hash_equals((string)$contact['EMAIL_SHA256'],$emailHash)) throw new \DomainException('UC012 contact changed');

        // An entity needs positive linkage to the current DEBT assignment,
        // amount and the same authorization; never infer it from a contact.
        $debt=CoursePayerEvents::latest($this->db,$order,'DEBT');
        if ($debt && (int)$debt['enrollment_id']!==$id) throw new \DomainException('UC012 debt scope changed');
        $activeDebt=$debt && $debt['operation']!=='RELEASE';
        if ($activeDebt) {
            $assignment=json_decode($debt['entity_json'],true,8,JSON_THROW_ON_ERROR);
            if ($type!=='ENTITY' || !$contact || (int)$debt['enrollment_id']!==$id
                || (int)$debt['pending_cents']!==$pending || $debt['authorization_uuid']!==$contact['UUID_AUTHORIZATION']
                || strtoupper(trim((string)($assignment['entity']??'')))!==strtoupper($entity)) {
                throw new \DomainException('UC012 debt assignment changed');
            }
        } elseif ($type==='ENTITY') throw new \DomainException('UC012 entity not evidenced');

        $otp=new PaymentAccessOtpService($this->db,$this->web,[]);
        $rotated=$otp->noticeInvitation($id,$order,$emailHash);
        // Reuse canonical fund, refund, checkout, discount and link gates.
        // No legacy CBC URL, no rotation or mutation from a reminder.
        $job=['enrollment_id'=>$id,'idpag'=>$order,'pending_cents'=>$pending,
            'authorization_uuid'=>$contact['UUID_AUTHORIZATION']??null];
        $url=CoursePayerInvitation::issue($this->db,$this->web,$job,
            ['send'=>true,'rotate'=>$rotated!==null],$providers,$defaulter);
        if (!is_string($url)
            || !preg_match('!^https://pay-dev[.]prisma[.]cat/pagament/#(?:(?:ci2|cp2)[.]'.$order.'[.][a-f0-9]{64}|(?:ci3|cp3)[.][A-Za-z0-9_-]{39,380})$!D',$url)
            || ($rotated!==null && !hash_equals($rotated,$url))) {
            throw new \DomainException('UC012 payment invitation unavailable');
        }
        return [[
            'source_type'=>'LEGACY_INSCRIPTION','source_id'=>(string)$id,'payer_key_hash'=>$hash,
            'active_debt_verified'=>true,'recipient_verified'=>true,'third_payer'=>$contact!==null,
            'name'=>$name,'email'=>$email,'student_name'=>(string)$r['NOM'],'student_surname'=>(string)$r['COGNOMS'],
            'student_email'=>(string)$r['CORREU'],'reason_code'=>$current['reason_code']??null,'course'=>(string)$course['NOM_CURS'],
            'course_date'=>substr((string)$course[$event['STAGE']==='FIRST'?'DATAI':'DATAF'],0,10),
            'pending_decimal'=>self::money($pending),
        ],$url];
    }
    /** Only the worker calls after matching a durable QA acceptance and APPLIED event.
     * Retrying an accepted event repairs projection, never sends again. */
    public function projectDefaulter(array $case,array $event): void
    {
        if ($this->scope===null || !$this->web->inTransaction()
            || $event['STAGE']!=='DEFAULTER' || $event['RESULT']!=='APPLIED'
            || (string)$this->scope!==$case['SOURCE_ID'] || $event['UUID_CASE']!==$case['UUID_CASE'])
            throw new \DomainException('UC012 notice projection unavailable');
        $proof=json_decode((string)$event['RESULT_JSON'],true,16,JSON_THROW_ON_ERROR);
        if (($proof['delivery_mode']??null)!=='QA_ONLY' || ($proof['delivery_status']??null)!=='SENT')
            throw new \DomainException('UC012 QA acceptance not established');
        $date=DebtClaimDefaulterSource::noticeDate($event['COMPLETED_AT']??null);
        if ($date===null) throw new \DomainException('UC012 completion missing');
        $row=self::query($this->web,'SELECT IDPAG,TIPUS_INSC,ENTITAT,DATA_INSC,data_reclamacio,reclamat,pag_observacions FROM inscripcions WHERE ID=? FOR UPDATE',[$this->scope])->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) throw new \DomainException('UC012 enrollment missing');
        $snapshot=json_decode((string)$event['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
        [$type,$hash]=DebtClaimDefaulterSharedScope::identity($this->scope,(int)$row['IDPAG'],(string)$row['TIPUS_INSC'],(string)$row['ENTITAT']);
        if (($snapshot['source_idpag']??null)!==(int)$row['IDPAG'] || ($snapshot['enrollment_at']??null)!==(string)$row['DATA_INSC']
            || $case['PAYER_TYPE']!==$type || !hash_equals((string)$case['PAYER_KEY_HASH'],$hash))
            throw new \DomainException('Notice projection scope changed');
        $last=DebtClaimDefaulterSource::noticeDate($row['data_reclamacio']);
        $marker='Reclamat ('.$date->format('d/m/Y').') [UC012 QA DEFAULTER '.$event['UUID_EVENT'].']';
        if (!str_contains((string)$row['pag_observacions'],$marker) || !str_contains((string)$row['reclamat'],$marker)) {
            // DEV-only projection. Keep the original text and any newer date.
            $next=$last!==null&&$last>$date?$last:$date;
            $this->editionCheckpoint?->__invoke();
            self::query($this->web,"UPDATE inscripcions SET data_reclamacio=?, 
                reclamat=CASE WHEN LOCATE(?,COALESCE(reclamat,''))>0 THEN reclamat ELSE CONCAT_WS('. ',NULLIF(reclamat,''),?) END,
                pag_observacions=CASE WHEN LOCATE(?,COALESCE(pag_observacions,''))>0 THEN pag_observacions ELSE CONCAT_WS('. ',NULLIF(pag_observacions,''),?) END
                WHERE ID=?",[$next->format('Y-m-d H:i:s'),$marker,$marker,$marker,$marker,$this->scope]);
        }
        $this->editionCheckpoint?->__invoke();
        if (!$this->web->commit()) throw new \RuntimeException('UC012 WEB notice commit uncertain');
        $this->editionCheckpoint?->__invoke();
    }

}
