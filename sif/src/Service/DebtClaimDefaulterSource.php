<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\StrictMoneyCents;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DebtClaimCaseRepository;
use Prisma\Sif\Repository\ClaimPaymentInvoiceLinkRepository;

/**
 * FAC-028 source adapter. No fiscal mutation, no SMTP and no academic writer.
 * The only writer is DebtClaimLifecycleService; preview uses the same source.
 */
final class DebtClaimDefaulterSource
{
    public function __construct(
        private PDO $db, private PDO $web, private DebtClaimCaseRepository $cases,
        private DebtClaimPolicy $policy, private DebtClaimLifecycleService $lifecycle,
        private ?\Closure $openIntra = null
    ) {}

    private static function query(PDO $pdo, string $sql, array $params = []): \PDOStatement
    {
        $s = $pdo->prepare($sql);
        if (!$s || !$s->execute($params)) throw SifException::conflict('UC012 source unavailable');
        return $s;
    }

    public static function reason(array $row): string
    {
        if ((string)($row['ENTITAT'] ?? '') !== '') return 'DEFAULTER_ENTITY';
        return (string)($row['CERTIFICAT'] ?? '') === ''
            ? 'DEFAULTER_STUDENT_NO_CERT' : 'DEFAULTER_STUDENT_CERT';
    }

    /** The existing signed legacy CURS reader accepts NULL/empty/I/R.
     * Only the no-canonical-history path may use these historical aliases. */
    public static function legacyCourseType(mixed $type): bool
    {
        return in_array($type,[null,'','I','R'],true);
    }

    private static function decimal(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string)($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function money(array $r): array
    {
        if ($r['A_PAGAR'] === null || $r['PAGAMENT'] === null) throw SifException::conflict('Unknown WEB debt');
        $due = StrictMoneyCents::parse((string)$r['A_PAGAR']);
        $paid = StrictMoneyCents::parse((string)$r['PAGAMENT']);
        if ($due < 0 || $paid < 0 || $due <= $paid || (string)$r['INSC CURS'] !== 'M') {
            throw SifException::conflict('Enrollment is no longer an outstanding defaulter');
        }
        return [self::decimal($due), self::decimal($paid), self::decimal($due-$paid)];
    }

    public static function noticeDate(mixed $value): ?\DateTimeImmutable
    {
        if ($value === null || $value === '') return null;
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?)?$/D', $value)) {
            throw SifException::conflict('Invalid last notice date');
        }
        $date = new \DateTimeImmutable($value, new \DateTimeZone('Europe/Madrid'));
        if ($date->format('Y-m-d') !== substr($value,0,10)
            || (strlen($value)>=19 && $date->format('Y-m-d H:i:s')!==substr($value,0,19))) {
            throw SifException::conflict('Invalid last notice date');
        }
        return $date;
    }

    public static function singleEvidence(PDO $db,array $r): string
    {
        $id=(int)$r['ID'];$order=(int)$r['IDPAG'];
        $contacts=self::query($db,"SELECT ID_INSC,UUID_AUTHORIZATION,PAYER_EMAIL,EMAIL_SHA256
            FROM payment_access_contact WHERE SOURCE_TYPE='CURS' AND IDPAG=? AND STATUS='ACTIVE' LIMIT 2",[$order])->fetchAll(PDO::FETCH_ASSOC);
        if (count($contacts)>1 || ($contacts!==[] && (int)$contacts[0]['ID_INSC']!==$id))
            throw new \DomainException('Payer association changed');
        $contact=$contacts[0]??null;
        $email=strtolower(trim((string)($contact['PAYER_EMAIL']??$r['CORREU'])));
        $hash=hash('sha256',$email);
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || ($contact && !hash_equals((string)$contact['EMAIL_SHA256'],$hash)))
            throw new \DomainException('Payer email changed');
        if (!$contact && (int)self::query($db,"SELECT COUNT(*) FROM payment_access_contact WHERE SOURCE_TYPE='CURS' AND IDPAG=?",[$order])->fetchColumn()>0)
            throw new \DomainException('Payer revoked');
        $link=CoursePayerEvents::latest($db,$order,'LINK');
        return hash('sha256',json_encode([$id,$order,$hash,$contact['UUID_AUTHORIZATION']??null,$link],JSON_THROW_ON_ERROR));
    }

    /** Only the exact source id, fixed category and a preview fingerprint are client-selected. */
    public function execute(array $actor, int $id, string $expectedReason, ?string $fingerprint, bool $extensionsKnown, ?\Closure $stage=null): array
    {
        // viewOpen enforces the lifecycle manage ACL before WEB reads, even for preview.
        $stage?->__invoke('DEFAULTER_CASE_ACCESS');
        $this->lifecycle->viewOpen($actor, ['source_type'=>'LEGACY_INSCRIPTION','source_id'=>(string)$id]);
        if ($id <= 0 || $this->db === $this->web || $this->db->inTransaction() || $this->web->inTransaction()
            || getenv('SIF_ENV') !== 'development'
            || self::query($this->db,'SELECT DATABASE()')->fetchColumn() !== 'sif_dev'
            || self::query($this->web,'SELECT DATABASE()')->fetchColumn() !== 'web_dev') {
            throw SifException::conflict('UC012 DEV scope unavailable');
        }
        $stage?->__invoke('DEFAULTER_LOCKS');
        $locks=[];$intra=null;
        try {
            // Same order as payer/current invitation and PR #2219. WEB is locked until
            // the SIF lifecycle commits its REQUESTED event and outbox atomically.
            [$shared,$lockedOrder,$sharedLocks]=DebtClaimDefaulterSharedScope::lockNames($this->web,$id);
            foreach (array_merge($sharedLocks,['prisma:payment-otp:'.$id, 'sif:uc014:course:'.$id]) as $lock) {
                if ((int)self::query($this->db,'SELECT GET_LOCK(?,3)',[$lock])->fetchColumn() !== 1)
                    throw SifException::conflict('UC012 source busy');
                $locks[]=$lock;
            }
            if (!$this->web->beginTransaction()) throw SifException::conflict('WEB snapshot unavailable');
            $stage?->__invoke('DEFAULTER_WEB_SOURCE');
            $rows=self::query($this->web,'SELECT ID,IDPAG,TIPUS_INSC,ENTITAT,CERTIFICAT,`INSC CURS`,
                A_PAGAR,PAGAMENT,`ANY`,MES,CURS,DATA_INSC,data_reclamacio,reclamat,pag_observacions,NOM,COGNOMS,CORREU
                FROM inscripcions WHERE ID=? LIMIT 2 FOR UPDATE',[$id])->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows)!==1) throw SifException::conflict('Enrollment unavailable');
            $r=$rows[0]; $reason=self::reason($r);
            if ($reason!==$expectedReason) throw SifException::conflict('Defaulter category changed');
            $stage?->__invoke('DEFAULTER_BALANCE');
            [$due,$paid,$pending]=self::money($r);
            $last=self::noticeDate($r['data_reclamacio']);
            $stage?->__invoke('DEFAULTER_CASE');
            $case=$this->cases->findOpenBySource($this->db,'LEGACY_INSCRIPTION',(string)$id);
            $caseLast=self::noticeDate($case['LAST_NOTICE_AT']??null);
            $effective=$caseLast!==null && ($last===null || $caseLast>$last) ? $caseLast : $last;
            $entity=trim((string)$r['ENTITAT']);
            [$payerType,$payerHash]=DebtClaimDefaulterSharedScope::identity($id,(int)$r['IDPAG'],(string)$r['TIPUS_INSC'],$entity);
            // Original #224 identity contract, also used by #2219. A group
            // without entity must not be addressed as an individual.

            $order=(int)$r['IDPAG'];
            if ($order!==$lockedOrder || DebtClaimDefaulterSharedScope::source((string)$r['TIPUS_INSC'])!==$shared) throw SifException::conflict('Payment scope changed');
            $legacyMode=DebtClaimTransitionalInvitation::legacyMode($shared??'CURS');
            $single=$order>0 && ($r['TIPUS_INSC']==='I' || ($legacyMode && self::legacyCourseType($r['TIPUS_INSC']))) &&
                (int)self::query($this->web,'SELECT COUNT(*) FROM inscripcions WHERE IDPAG=?',[$order])->fetchColumn()===1;
            $stage?->__invoke('DEFAULTER_COURSE');
            $course=self::query($this->web,'SELECT DATAI,DATAF FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2 FOR UPDATE',
                [$r['ANY'],$r['MES'],$r['CURS']])->fetchAll(PDO::FETCH_ASSOC);
            if (count($course)!==1) throw SifException::conflict('Course unavailable');

            // A claim may exist without an invoice. Registration from this screen is
            // narrower: only a unique origin, same IDPAG and exact WEB/SIF balance.
            $stage?->__invoke('DEFAULTER_FISCAL_READ');
            $invoice=null; $fiscal=null;
            if ($single) {
                try {
                    $link=(new ClaimPaymentInvoiceLinkRepository())->resolveUniqueOriginForInscription($this->db,$id);
                    if ((int)$link['IDPAG']===$order) {
                        $invoice=(string)$link['UUID_FACTURA'];
                        $fiscal=(new ClaimPaymentBalanceGuard())->outstandingBalance($this->db,$invoice);
                    }
                } catch (SifException) { /* No unique fiscal scope, not necessarily zero debt. */ }
            }
            $sharedInvoice=null;
            if ($shared!==null) {
                $seeds=self::query($this->db,"SELECT DISTINCT UUID_FACTURA FROM fact_rels
                    WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? AND IDPAG=? AND RELATION_TYPE='ORIGIN' LIMIT 2",
                    [$id,$order])->fetchAll(PDO::FETCH_COLUMN);
                if (count($seeds)===1) $sharedInvoice=(string)$seeds[0];
            }
            $stage?->__invoke('DEFAULTER_POLICY');
            $context=[
                'source_type'=>'LEGACY_INSCRIPTION','source_id'=>(string)$id,'stage'=>'DEFAULTER',
                'reason_code'=>$reason,'enrollment_state'=>'M','certificate_present'=>$r['CERTIFICAT']!==null && $r['CERTIFICAT']!=='',
                'payer_type'=>$payerType,'payer_key_hash'=>$payerHash,'total_due'=>$due,'paid_amount'=>$paid,'pending_amount'=>$pending,
                'last_notice_at'=>$last?->format('Y-m-d H:i:s.u'),
                'course_start_at'=>(string)$course[0]['DATAI'],'course_end_at'=>(string)$course[0]['DATAF'],
                'enrollment_at'=>(string)$r['DATA_INSC'],'has_previous_claim'=>trim((string)$r['reclamat'])!=='',
                'course_end_claimed'=>stripos((string)$r['pag_observacions'],'Reclamat fi de curs')!==false,
                'extension_active'=>!$extensionsKnown,
                'uuid_factura'=>$case ? ($case['UUID_FACTURA']??null) : null,
            ];
            $decision=$this->policy->evaluate('DEFAULTER',$effective,!$extensionsKnown,
                new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')),$context);
            $identityMatches=($reason==='DEFAULTER_ENTITY')===($payerType==='ENTITY')
                && ($case===null || ($case['PAYER_TYPE']===$payerType && hash_equals((string)$case['PAYER_KEY_HASH'],$payerHash)));
            $contactVerified=false; $evidence=null;
            $stage?->__invoke('DEFAULTER_PAYER_EVIDENCE');
            if ($legacyMode && $extensionsKnown && ($single||$shared!==null)) {
                try {
                    if ($entity!=='') DebtClaimDefaulterSharedScope::openEntityMandate($intra,$this->openIntra);
                    $historical=DebtClaimTransitionalInvitation::evidence($this->db,$this->web,$r,$intra);
                    $evidence=$historical['scope_hash']; $contactVerified=true;
                } catch (\DomainException|\RuntimeException) { $contactVerified=false; }
            } elseif ($single && $extensionsKnown) {
                // Outbox does not include raw addresses. Verify responsibility for a
                // sole entity before reserving; the future #2219 DEFAULTER delivery
                // must independently re-read current contact/OTP and fund evidence.
                $debt=CoursePayerEvents::latest($this->db,$order,'DEBT');
                $active=$debt!==null && $debt['operation']!=='RELEASE';
                if ($entity==='') {
                    $contactVerified=!$active && ($debt===null || (int)$debt['enrollment_id']===$id);
                } elseif ($active && (int)$debt['enrollment_id']===$id && (int)$debt['pending_cents']===StrictMoneyCents::parse($pending)) {
                    $assigned=json_decode((string)$debt['entity_json'],true,8,JSON_THROW_ON_ERROR);
                    $contacts=self::query($this->db,"SELECT UUID_AUTHORIZATION FROM payment_access_contact
                        WHERE SOURCE_TYPE='CURS' AND ID_INSC=? AND IDPAG=? AND STATUS='ACTIVE' LIMIT 2",
                        [$id,$order])->fetchAll(PDO::FETCH_COLUMN);
                    $contactVerified=count($contacts)===1 && $contacts[0]===$debt['authorization_uuid']
                        && strtoupper(trim((string)($assigned['entity']??'')))===strtoupper($entity);
                }
            }
            if (!$legacyMode && $single && $contactVerified) {
                try { $evidence=self::singleEvidence($this->db,$r); }
                catch (\DomainException) { $contactVerified=false; }
            } elseif (!$legacyMode && $shared!==null && $extensionsKnown) {
                try {
                    if ($entity!=='') DebtClaimDefaulterSharedScope::openEntityMandate($intra,$this->openIntra);
                    $scope=DebtClaimDefaulterSharedScope::read($this->db,$this->web,$id,$order,$shared,$intra);
                    $evidence=$scope['scope_hash']; $contactVerified=true;
                } catch (\DomainException|\RuntimeException) { $contactVerified=false; }
            }
            $context['source_evidence_sha256']=$evidence;
            $context['source_idpag']=$order;
            $stage?->__invoke('DEFAULTER_OUTBOX_READ');
            $pendingNotice=$case ? $this->cases->findRequestedNoticeForCase($this->db,(string)$case['UUID_CASE']) : null;
            $notification=null;
            if (($pendingNotice['STAGE']??null)==='DEFAULTER') {
                $n=self::query($this->db,'SELECT UUID_NOTIFICATION,STATUS FROM notification_outbox
                    WHERE IDEMPOTENCY_KEY=? AND TEMPLATE_CODE=? LIMIT 2',
                    ['NOTIFY|UC012|'.$pendingNotice['UUID_EVENT'],'UC012_DEBT_CLAIM_DEFAULTER'])->fetchAll(PDO::FETCH_ASSOC);
                if (count($n)===1) $notification=['uuid'=>$n[0]['UUID_NOTIFICATION'],'status'=>$n[0]['STATUS']];
            }
            $canPrepare=$pendingNotice===null && ($case===null||$case['STATE']==='OPEN') && ($single||$shared!==null) && $contactVerified && $identityMatches && ($decision['allowed']??false)===true;
            $canRegister=$identityMatches && $single && $r['TIPUS_INSC']==='I' && $fiscal!==null && StrictMoneyCents::parse($fiscal)===StrictMoneyCents::parse($pending)
                && ($case===null || $case['UUID_FACTURA']===null || $case['UUID_FACTURA']===$invoice);
            $sourceFingerprint=hash('sha256',json_encode([$context,$order,$r['TIPUS_INSC'],$case['UUID_CASE']??null,
                $case['LOCK_VERSION']??null,$invoice,$fiscal,$contactVerified], JSON_THROW_ON_ERROR));
            $view=['ok'=>true,'status'=>'PREVIEW','id'=>$id,'category'=>$reason,
                'pending'=>$pending,'paid'=>$paid,'due'=>$due,'fiscal_pending'=>$fiscal,
                'scope'=>$single?'SINGLE':($shared??'UNRESOLVED'),'case_state'=>$case['STATE']??null,
                'last_notice_at'=>$effective?->format('Y-m-d H:i:s'),'next_action_at'=>$decision['next_action_at']??null,
                'reason'=>$pendingNotice!==null?'NOTICE_PENDING_REVIEW':(!$extensionsKnown?'EXTENSION_UNVERIFIED':(!$identityMatches?'PAYER_CHANGED':(!$single&&!$contactVerified?'SHARED_SCOPE_REVIEW':
                    (!$contactVerified?'PAYER_REVIEW':$decision['reason'])))),
                'notification'=>$notification,'shared_invoice_uuid'=>$sharedInvoice,'can_prepare'=>$canPrepare,'can_register'=>$canRegister,'invoice_uuid'=>$canRegister?$invoice:null,'fingerprint'=>$sourceFingerprint];
            if ($fingerprint===null) return $view;
            if (!$canPrepare || !hash_equals($sourceFingerprint,$fingerprint)) {
                throw SifException::conflict('UC012 preview changed or notice blocked');
            }
            // One logical notice per source/last confirmed notice. Different
            // browser UUIDs cannot enqueue parallel notices for the same cycle.
            $context['idempotency_key']='UC012|DEFAULTER|'.$id.'|'.hash('sha256',$effective?->format('Y-m-d H:i:s.u')??'NONE');
            $stage?->__invoke('DEFAULTER_PREPARE');
            $prepared=$this->lifecycle->prepareNotice($actor,$context);
            return ['ok'=>true,'status'=>($prepared['should_execute']??false)===true?'QUEUED':'NOT_QUEUED',
                'reason'=>$prepared['reason']??'REVIEW_REQUIRED','case'=>$prepared['case']??null,
                'event'=>$prepared['event']??null,'notification'=>$prepared['notification']??null];
        } finally {
            try { if ($intra!==null && $intra->inTransaction()) $intra->rollBack(); }
            finally { try { if ($this->web->inTransaction()) $this->web->rollBack(); }
            finally { foreach (array_reverse($locks) as $lock) self::query($this->db,'SELECT RELEASE_LOCK(?)',[$lock]); } }
        }
    }
}
