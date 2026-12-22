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

    public function __construct(
        private PDO $db,
        private PDO $web,
        private DebtClaimPolicy $policy,
        private array $providers
    ) {}

    private static function query(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $s=$db->prepare($sql);
        if (!$s || !$s->execute($args)) throw new \RuntimeException('UC012 evidence unavailable');
        return $s;
    }

    public function withScope(string $sourceId, \Closure $run): array
    {
        if (getenv('SIF_ENV')!=='development'
            || strtoupper(trim((string)getenv('SIF_DEBT_CLAIM_EXTENSION_GUARD_MODE')))!=='LEGACY_NONE'
            || $this->db===$this->web || $this->db->inTransaction() || $this->web->inTransaction()
            || !$this->db->getAttribute(PDO::ATTR_AUTOCOMMIT) || !$this->web->getAttribute(PDO::ATTR_AUTOCOMMIT)
            || $this->scope!==null || !preg_match('/^[1-9][0-9]{0,9}$/D',$sourceId)
            || (int)$sourceId>2147483647
            || self::query($this->db,'SELECT DATABASE()')->fetchColumn()!=='sif_dev'
            || self::query($this->web,'SELECT DATABASE()')->fetchColumn()!=='web_dev'
            || !CourseTermsFundEvidence::supported($this->providers)) {
            throw new \DomainException('UC012 evidence unavailable');
        }
        $id=(int)$sourceId;
        // Same lock order as CurrentCoursePayerInvitationReader / Payer V2.
        $locks=[];
        try {
            foreach (['prisma:payment-otp:'.$id,'sif:uc014:course:'.$id] as $lock) {
                if ((int)self::query($this->db,'SELECT GET_LOCK(?,3)',[$lock])->fetchColumn()!==1) {
                    throw new \DomainException('UC012 scope busy');
                }
                $locks[]=$lock;
            }
            if (!$this->web->beginTransaction()) throw new \RuntimeException('WEB scope unavailable');
            $this->scope=$id;
            return $run();
        } finally {
            $this->scope=null;
            try {
                try { if ($this->db->inTransaction()) $this->db->rollBack(); }
                finally { if ($this->web->inTransaction()) $this->web->rollBack(); }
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

    public function read(array $case,array $event): array
    {
        $id=$this->scope;
        if ($id===null || !$this->web->inTransaction() || $this->db->inTransaction()
            || (string)$id!==$case['SOURCE_ID'] || $case['STATE']!=='OPEN'
            || $event['RESULT']!=='REQUESTED' || $event['EVENT_TYPE']!=='NOTICE'
            || $case['UUID_CASE']!==$event['UUID_CASE']) throw new \DomainException('UC012 scope changed');
        $rows=self::query($this->web,'SELECT ID,IDPAG,ENTITAT,TIPUS_INSC,`INSC CURS`,`ANY`,MES,CURS,A_PAGAR,PAGAMENT,
            DATA_INSC,reclamat AS legacy_claim,pag_observacions AS legacy_payment_notes,CERTIFICAT,
            data_reclamacio AS legacy_notice,NOM,CORREU FROM inscripcions WHERE ID=? LIMIT 2 FOR UPDATE',[$id])->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) throw new \DomainException('UC012 enrollment unavailable');
        $r=$rows[0];
        $order=(int)$r['IDPAG'];
        $entity=trim((string)$r['ENTITAT']);
        if ($order<=0 || $r['TIPUS_INSC']!=='I' || (string)$r['INSC CURS']!=='1'
            || (int)self::query($this->web,'SELECT COUNT(*) FROM inscripcions WHERE IDPAG=?',[$order])->fetchColumn()!==1) {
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

        [$type,$hash]=self::payerIdentity($id,$entity);
        if ($case['PAYER_TYPE']!==$type || !hash_equals((string)$case['PAYER_KEY_HASH'],$hash)) {
            throw new \DomainException('UC012 payer changed');
        }
        $snapshot=json_decode($event['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
        $current=[
            'enrollment_state'=>'1','enrollment_at'=>(string)$r['DATA_INSC'],
            'course_start_at'=>(string)$course['DATAI'],'course_end_at'=>(string)$course['DATAF'],
            'total_due'=>self::money($total),'paid_amount'=>self::money($paid),'pending_amount'=>self::money($pending),
            'has_previous_claim'=>trim((string)$r['legacy_claim'])!=='',
            'course_end_claimed'=>stripos((string)$r['legacy_payment_notes'],'Reclamat fi de curs')!==false,
            'certificate_present'=>trim((string)$r['CERTIFICAT'])!=='',
        ];
        foreach ($current as $key=>$value) {
            if (($snapshot[$key]??null)!==$value) throw new \DomainException('UC012 enrollment changed');
        }
        if (($snapshot['extension_active']??null)!==false || ($snapshot['payer_key_hash']??null)!==$hash
            || ($snapshot['payer_type']??null)!==$type || ($snapshot['policy_version']??null)!==$this->policy->version()) {
            throw new \DomainException('UC012 policy changed');
        }
        $tz=new \DateTimeZone('Europe/Madrid');
        $last=trim((string)$r['legacy_notice']);
        $last=$last===''?null:new \DateTimeImmutable($last,$tz);
        if (($snapshot['legacy_last_notice_at']??null)!==($last?->format('Y-m-d H:i:s.u'))
            || ($this->policy->evaluate($event['STAGE'],$last,false,new \DateTimeImmutable('now',$tz),$current)['allowed']??false)!==true) {
            throw new \DomainException('UC012 reminder no longer eligible');
        }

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
            ['send'=>true,'rotate'=>$rotated!==null],$this->providers);
        if (!is_string($url)
            || !preg_match('!^https://pay-dev[.]prisma[.]cat/pagament/#(?:ci2|cp2)[.]'.$order.'[.][a-f0-9]{64}$!D',$url)
            || ($rotated!==null && !hash_equals($rotated,$url))) {
            throw new \DomainException('UC012 payment invitation unavailable');
        }
        return [[
            'source_type'=>'LEGACY_INSCRIPTION','source_id'=>(string)$id,'payer_key_hash'=>$hash,
            'active_debt_verified'=>true,'recipient_verified'=>true,'third_payer'=>$contact!==null,
            'name'=>$name,'email'=>$email,'course'=>(string)$course['NOM_CURS'],
            'course_date'=>substr((string)$course[$event['STAGE']==='FIRST'?'DATAI':'DATAF'],0,10),
            'pending_decimal'=>self::money($pending),
        ],$url];
    }
}
