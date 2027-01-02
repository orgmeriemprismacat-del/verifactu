<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DebtClaimCaseRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Domain\UuidGenerator;

/**
 * FAC027: the M transition is not a UC006 economic cancellation.
 * The automatic scope is an exclusive original F1 (individual or current
 * attributed entity), other proven ordinary CURS receipt coverage, or a
 * simple GRUP/PACK family with canonical commercial/fiscal coverage. All use the original obligation and
 * authorized PAY link. Other scopes require their
 * existing payer/cancellation authority, never a guess from WEB.
 * The writer is a separately provisioned academic connection, not SIF's
 * shared readonly WEB account. No money or certificate field is written.
 */
final class FinalDebtClaimExecution
{
    public function __construct(private PDO $sif, private PDO $web,
        private DebtClaimCaseRepository $cases, private DebtClaimPolicy $policy,
        private DebtClaimNotificationService $notifications, private ?\Closure $openIntra=null) {}

    private ?PDO $entityIntra=null;

    private ?array $lockedGroup=null;
    private ?array $courseProviders=null;

    private static function query(PDO $db,string $sql,array $args=[]): \PDOStatement
    {
        $q=$db->prepare($sql);
        if (!$q || !$q->execute($args)) throw SifException::unavailable('FINAL source unavailable');
        return $q;
    }

    private function scope(int $id, \Closure $run): array
    {
        if ($id<1 || getenv('SIF_ENV')!=='development'
            || $this->sif===$this->web || $this->sif->inTransaction() || $this->web->inTransaction()
            || self::query($this->sif,'SELECT DATABASE()')->fetchColumn()!=='sif_dev'
            || self::query($this->web,'SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw SifException::conflict('FINAL environment unavailable');
        $locks=[]; $academicLock=false;
        try {
            $scope=self::query($this->web,'SELECT IDPAG,TIPUS_INSC FROM inscripcions WHERE ID=? LIMIT 2',[$id])->fetchAll(PDO::FETCH_ASSOC);
            if(count($scope)!==1||(int)$scope[0]['IDPAG']<=0) throw SifException::conflict('FINAL source identity unavailable');
            $courseLocks=['prisma:payment-otp:'.$id,'sif:uc014:course:'.$id];
            if(in_array($scope[0]['TIPUS_INSC'],['G','P'],true)){
                $order=(int)$scope[0]['IDPAG'];
                // Shared invitation/checkout scope, not the selected member's OTP.
                $sharedSource=$scope[0]['TIPUS_INSC']==='P'?'PACK':'GRUP';
                $groupLock=GroupedPaymentInvitationPolicy::lockName($sharedSource,$order);
                if((int)self::query($this->sif,'SELECT GET_LOCK(?,5)',[$groupLock])->fetchColumn()!==1)
                    throw SifException::conflict('FINAL group scope busy');
                $locks[]=$groupLock;
                $ids=array_map('intval',self::query($this->web,'SELECT ID FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2001',[$order])->fetchAll(PDO::FETCH_COLUMN));
                if($ids===[]||count($ids)>2000||!in_array($id,$ids,true)) throw SifException::conflict('FINAL group members unavailable');
                $this->lockedGroup=['order'=>$order,'ids'=>$ids,'source'=>$sharedSource];
                // Same ascending enrollment order as the canonical FLOW repository.
                $courseLocks=array_map(static fn(int $member):string=>'sif:uc014:course:'.$member,$ids);
            }
            foreach ($courseLocks as $lock) {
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
                try {
                    if ($this->sif->inTransaction()) $this->sif->rollBack();
                } finally {
                    try {
                        if($this->entityIntra!==null&&$this->entityIntra->inTransaction()) $this->entityIntra->rollBack();
                    } finally {
                        $this->entityIntra=null;
                        if($academicLock) self::query($this->web,'SELECT RELEASE_LOCK(?)',['uc013-academic-source:'.$id]);
                        foreach(array_reverse($locks) as $lock) self::query($this->sif,'SELECT RELEASE_LOCK(?)',[$lock]);
                        $this->lockedGroup=null;
                    }
                }
            }
        }
    }

    private function begin(int $id): void
    {
        if (!$this->sif->beginTransaction()) throw SifException::unavailable('FINAL SIF transaction unavailable');
        $flow=new EnrollmentPaymentFlowLockRepository();
        if($this->lockedGroup!==null) $flow->lockRelations($this->sif,array_map(static fn(int $member):array=>[
            'source_type'=>'INSCRIPCIO','source_id'=>$member,'relation_type'=>'ORIGIN'], $this->lockedGroup['ids']));
        else $flow->lockInscription($this->sif,$id);
        // Original GRUP price custody requires the same WEB isolation as PAY.
        if($this->lockedGroup!==null&&$this->web->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ')===false)
            throw SifException::unavailable('FINAL frozen group WEB read unavailable');
        if (!$this->web->beginTransaction()) throw SifException::unavailable('FINAL WEB transaction unavailable');
    }

    private static function readBase(PDO $web,int $id): array
    {
        $rows=self::query($web,"SELECT ID,IDPAG,TIPUS_INSC,ENTITAT,`ANY`,MES,CURS,Grup,usuari,DNI,CORREU,
            CERTIFICAT,GENERAT,PERENNE,`INSC CURS` AS state,A_PAGAR,PAGAMENT,FRACCIONAT,FRACCIO,TIPUS_DESC,USOC_PAYMENT_MODEL,
            reclamat,data_reclamacio,DATA_BAIXA,QUI_BAIXA,MOTIU_BAIXA,pag_observacions,OBSERVACIONS
            FROM inscripcions WHERE ID=? LIMIT 2 FOR UPDATE",[$id])->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1) throw SifException::conflict('FINAL enrollment unavailable');
        $r=$rows[0];
        $courses=self::query($web,'SELECT DATAF FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2 FOR UPDATE',
            [$r['ANY'],$r['MES'],$r['CURS']])->fetchAll(PDO::FETCH_ASSOC);
        if(count($courses)!==1) throw SifException::conflict('FINAL course unavailable');
        $r['DATAF']=$courses[0]['DATAF'];
        $day=substr((string)$r['DATAF'],0,10);
        $end=\DateTimeImmutable::createFromFormat('!Y-m-d',$day,new \DateTimeZone('Europe/Madrid'));
        if(!$end||$end->format('Y-m-d')!==$day) throw SifException::conflict('FINAL course date invalid');
        return $r;
    }

    /** Used by the authorized UC006 WEB approval reader while it owns the
     * source transaction; compares the same fingerprint as FAC027 preview. */
    public static function lockedIndividualFinalHash(PDO $web,int $id): string
    {
        if(!$web->inTransaction()) throw SifException::conflict('FINAL source is not locked');
        $r=self::readBase($web,$id);
        if($r['TIPUS_INSC']!=='I'||$r['ENTITAT']!==null||$r['state']!=='1'||$r['CERTIFICAT']!=='no aprovat')
            throw SifException::conflict('FINAL no longer eligible');
        $members=self::query($web,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR UPDATE',[$r['IDPAG']])->fetchAll(PDO::FETCH_COLUMN);
        if(count($members)!==1||(int)$members[0]!==$id
            ||self::query($web,'SELECT USAT FROM regal WHERE USAT=? LIMIT 1 FOR UPDATE',[$id])->fetchColumn()!==false)
            throw SifException::conflict('FINAL individual payable scope changed');
        return self::hash($r);
    }

    private function source(int $id,bool $cancellation=false,bool $sharedReview=false,bool $specialistAck=false): array
    {
        $r=self::readBase($this->web,$id);
        $group=in_array($r['TIPUS_INSC'],['G','P'],true);
        if($group!==($this->lockedGroup!==null)) throw SifException::conflict('FINAL payer scope changed');
        if($group){
            $members=self::query($this->web,'SELECT ID,TIPUS_INSC,ENTITAT,`INSC CURS` AS state,A_PAGAR,PAGAMENT FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2001 FOR UPDATE',[$r['IDPAG']])->fetchAll(PDO::FETCH_ASSOC);
            if($this->lockedGroup['source']!==($r['TIPUS_INSC']==='P'?'PACK':'GRUP')||$this->lockedGroup['order']!==(int)$r['IDPAG']||$this->lockedGroup['ids']!==array_map('intval',array_column($members,'ID')))
                throw SifException::conflict('FINAL group scope changed');
            foreach($members as $member) if($member['TIPUS_INSC']!==$r['TIPUS_INSC']||!FinalGroupPayableDebtEvidence::sameEntity($member['ENTITAT'],$r['ENTITAT'])||!in_array($member['state'],($specialistAck&&(int)$member['ID']===$id)?['X']:['0','1','M'],true))
                throw SifException::conflict('FINAL transformed group requires review');
            $r['GROUP_MEMBERS']=$members;
        }else{
            $members=self::query($this->web,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR UPDATE',[$r['IDPAG']])->fetchAll(PDO::FETCH_COLUMN);
            if(count($members)!==1||(int)$members[0]!==$id) throw SifException::conflict('FINAL individual payable scope changed');
        }
        if (!in_array($r['TIPUS_INSC'],['I','G','P'],true) || ($cancellation&&!$sharedReview&&($r['ENTITAT']!==null||$group))
            || ($sharedReview&&(!$cancellation||($r['ENTITAT']===null&&!$group))) || (int)$r['IDPAG']<=0
            || (int)$r['TIPUS_DESC']===4 || trim((string)$r['USOC_PAYMENT_MODEL'])!==''
            || self::query($this->web,'SELECT USAT FROM regal WHERE USAT=? LIMIT 1 FOR UPDATE',[$id])->fetchColumn()!==false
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
        $proof=match($r['TIPUS_INSC']){
            'G'=>$this->groupEvidence($id,$r),'P'=>$this->packEvidence($id,$r),
            default=>$this->payableOriginalProof($id,$r)
        };
        $payer=$this->payerProof($id,$r,$proof['pending_cents']);
        $context=['enrollment_state'=>'1','course_end_at'=>(string)$r['DATAF'],'pending_amount'=>$proof['amount'],
            'total_due'=>(string)$r['A_PAGAR'],'paid_amount'=>(string)$r['PAGAMENT']];
        $now=new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid'));
        $decision=$this->policy->evaluate('FINAL',null,false,$now,$context);
        if (!$decision['allowed']) throw SifException::conflict('FINAL policy no longer eligible');
        $payload=$context+['source_type'=>'LEGACY_INSCRIPTION','source_id'=>(string)$id,'stage'=>'FINAL',
            'reason_code'=>'FINAL_APPROVED_DEBT','policy_version'=>$this->policy->version(),'extension_active'=>false,
            'uuid_factura'=>$proof['uuid_factura'],'payer_type'=>$payer['payer_type'],
            'payer_key_hash'=>$payer['payer_key_hash'],'idpag'=>$order,'target'=>'M',
            'web_hash'=>self::hash($r),'economic_hash'=>$proof['fingerprint'],
            'recipient_hash'=>$payer['recipient_hash'],'payer_proof_hash'=>$payer['payer_proof_hash'],
            'academic_hash'=>self::academicHash($r),
            'tutor_hash'=>in_array($payer['payer_type'],['INDIVIDUAL','PACK'],true)&&self::tutorDue((string)$r['DATAF'],$now)?$this->tutorHash($r):null];
        // M is an academic suspension with the same payable debt, not X.
        // Freeze proof of the existing usable native invitation BEFORE WEB
        // changes, then recheck it at commit, queue and delivery. A revoked
        // link or unknown payer never gains new authorization here.
        if($r['TIPUS_INSC']==='P'){
            $payload['pack_generation_hash']=$this->groupInvitation($order,'PACK')['generation_hash'];
        }elseif($r['TIPUS_INSC']!=='G'){
            $invitation=$this->payableInvitation($id,$r,$proof['pending_cents'],$payer);
            $payload+=['link_policy'=>'KEEP_CURRENT_PAYABLE','invitation_hash'=>hash('sha256',$invitation['url'])];
        }else{
            // The original group checkout keeps all payable members. Do not
            // strand a new FINAL case before the existing invitation circuit
            // has supplied an authorized, current group generation.
            $payload['group_generation_hash']=$this->groupInvitation($order)['generation_hash'];
        }
        return $payload;
    }

    private function groupInvitation(int $order,string $source='GRUP'): array
    {
        $invitation=GroupedPaymentInvitationPolicy::readLocked($this->sif,$this->web,$source,$order);
        return self::groupedInvitationEvidence($invitation,$source,$order);
    }

    /** The native gp4 bearer is encrypted with a new random IV on every
     * read. Its URL is transient: the durable authority is its generation,
     * scope and frozen expiry, validated by GroupedPaymentInvitationPolicy.
     * Payer contact/authorization is frozen independently in payerProof. */
    public static function groupedInvitationEvidence(array $invitation,string $source,int $order): array
    {
        if(!in_array($source,['PACK','GRUP'],true)||$order<1||($invitation['source']??null)!==$source
            ||($invitation['idpag']??null)!==$order||($invitation['status']??null)!=='ROTATED'
            ||!is_int($invitation['version']??null)||$invitation['version']<1
            ||!is_string($invitation['url']??null)
            ||!preg_match('~^https://pay-dev[.]prisma[.]cat/pagaments/gp[45][.]'.$source.'[.]'.$invitation['version'].'[.][A-Za-z0-9_-]+$~D',$invitation['url']))
            throw SifException::conflict('FINAL requires an existing valid authorized shared PAY invitation');
        if (str_contains($invitation['url'],'/gp5.')) {
            if (($invitation['expires_at']??null)!==null) throw SifException::conflict('FINAL permanent invitation inconsistent');
            return ['url'=>$invitation['url'],'generation_hash'=>self::hash([$source,$order,$invitation['version'],'PERMANENT'])];
        }
        if (!is_string($invitation['expires_at']??null)) throw SifException::conflict('FINAL shared invitation expiry missing');
        $expires=\DateTimeImmutable::createFromFormat(DATE_ATOM,$invitation['expires_at']);
        if(!$expires||$expires->format(DATE_ATOM)!==$invitation['expires_at']||$expires->getTimestamp()<=time())
            throw SifException::conflict('FINAL shared invitation expiry differs');
        return ['url'=>$invitation['url'],'generation_hash'=>self::hash([$source,$order,$invitation['version'],$expires->getTimestamp()])];
    }

    private function assertGroupInvitation(array $p): string
    {
        $invitation=$this->groupInvitation((int)$p['idpag']);
        // Older draft journals without a stable generation cannot be
        // silently rebound. Receipt-only reconciliation remains available.
        if(!isset($p['group_generation_hash'])||!hash_equals($p['group_generation_hash'],$invitation['generation_hash']))
            throw SifException::conflict('FINAL group invitation generation changed; review without restoring old link');
        return $invitation['url'];
    }

    private function assertPackInvitation(array $p): string
    {
        $invitation=$this->groupInvitation((int)$p['idpag'],'PACK');
        if(!isset($p['pack_generation_hash'])||!hash_equals($p['pack_generation_hash'],$invitation['generation_hash']))
            throw SifException::conflict('FINAL PACK original invitation generation changed');
        return $invitation['url'];
    }

    /** Same private provider composition used by #2219 reminders and the
     * canonical Payer V2 invitation. Raw URL/recipient never enter UC012. */
    private function payableInvitation(int $id,array $r,int $pending,array $payer): array
    {
        $order=(int)$r['IDPAG'];
        if($this->courseProviders===null){
            $providers=(static fn()=>require dirname(__DIR__,2).'/config/course-terms.php')();
            if(!is_array($providers)||!CourseTermsFundEvidence::supported($providers))
                throw SifException::conflict('FINAL payment invitation evidence unavailable');
            $this->courseProviders=$providers;
        }
        $providers=$this->courseProviders;
        $contact=null;
        if($payer['payer_type']==='ENTITY'){
            $rows=self::query($this->sif,"SELECT UUID_AUTHORIZATION,PAYER_NAME,PAYER_EMAIL,EMAIL_SHA256 FROM payment_access_contact
                WHERE SOURCE_TYPE='CURS' AND ID_INSC=? AND IDPAG=? AND STATUS='ACTIVE' LIMIT 2 FOR UPDATE",[$id,$order])->fetchAll(PDO::FETCH_ASSOC);
            if(count($rows)!==1||!hash_equals($payer['recipient_hash'],$rows[0]['EMAIL_SHA256'])
                ||!hash_equals($payer['recipient_hash'],hash('sha256',strtolower(trim((string)$rows[0]['PAYER_EMAIL']))))
                ||trim((string)$rows[0]['PAYER_NAME'])==='')
                throw SifException::conflict('FINAL entity recipient changed');
            $contact=$rows[0];
        }elseif($payer['payer_type']!=='INDIVIDUAL') throw SifException::conflict('FINAL payable invitation scope differs');
        $job=['enrollment_id'=>$id,'idpag'=>$order,'pending_cents'=>$pending,
            'authorization_uuid'=>$contact['UUID_AUTHORIZATION']??null];
        $url=CoursePayerInvitation::issueFinalLocked($this->sif,$this->web,$job,$payer['recipient_hash'],$providers);
        if(!is_string($url)||$url==='') throw SifException::conflict('FINAL existing authorized CURS invitation unavailable');
        return ['url'=>$url,'responsible'=>$contact===null?null:['name'=>trim((string)$contact['PAYER_NAME']),
            'email'=>strtolower(trim((string)$contact['PAYER_EMAIL']))]];
    }

    /** Same read-only coverage planner used before Redsys accepts a CURS
     * receipt. UC012 does not create, confirm, allocate or issue that receipt.
     * The hypothetical full pending amount only proves the existing fiscal
     * coverage; invitation proof independently verifies original obligation
     * and actual receipt ownership. Preinvoice claims remain binding. */
    private function payableOriginalProof(int $id,array $r): array
    {
        $order=(int)$r['IDPAG'];
        $total=TransitionalCourseTerms::cents((string)$r['A_PAGAR']);
        $paid=TransitionalCourseTerms::cents((string)$r['PAGAMENT']);
        if($r['TIPUS_INSC']!=='I'||!in_array($r['state'],['1','M'],true)||$paid<0||$paid>=$total)
            throw SifException::conflict('FINAL original payable balance differs');
        (new PaymentLinkSourceBlockGuard())->assertCourseLinkUsable($this->sif,$id,$order);
        $pending=$total-$paid;
        $plan=(new CourseReceiptCoveragePlanner())->selectReceiptPlan($this->sif,$id,$order,
            'UC014-PREFLIGHT-IDPAG-'.$order,$pending,$total,$paid);
        $invoices=$plan['invoice_rows']??null;
        $allocations=$plan['invoice_allocations']??null;
        if(!is_array($invoices)||!is_array($allocations))
            throw SifException::conflict('FINAL original fiscal coverage unavailable');
        $claims=(new \Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository())->findClaims($this->sif,[
            ['source_type'=>'INSCRIPCIO','source_id'=>$id,'relation_type'=>'ORIGIN']
        ],true);
        if($claims!==[]){
            if(count($claims)!==1||($plan['new_invoice_amount']??null)!==null||count($allocations)!==1
                ||strtolower((string)$allocations[0]['uuid_factura'])!==strtolower((string)$claims[0]['UUID_FACTURA'])
                ||TransitionalCourseTerms::cents($allocations[0]['amount'])!==$pending)
                throw SifException::conflict('FINAL invoice-before-payment coverage requires review');
        }
        // Keep the stronger original single-F1 proof and stable case invoice
        // when there is exactly one full coverage invoice.
        if(count($invoices)===1&&($plan['new_invoice_amount']??null)===null
            &&TransitionalCourseTerms::cents($plan['existing_coverage_total'])===$total){
            return (new WithdrawalDebtEligibilityService())->inspectPayableFinal($this->sif,$this->web,$id);
        }
        // A missing full invoice is not evidence that an entity's obligation
        // is legally invoiceable on collection. Do not select a fiscal timing
        // for the entity. The existing checkout decides invoicing, not UC012.
        if($r['ENTITAT']!==null&&($plan['new_invoice_amount']??null)!==null)
            throw SifException::conflict('FINAL entity uncovered fiscal obligation requires review');
        if($claims!==[]) throw SifException::conflict('FINAL prior invoice coverage is not exclusive');
        // Use the canonical balance guard without creating a checkout lock.
        // If a first checkout has never happened, only a clean no-receipt
        // scope is eligible here; unexplained money must be reconciled.
        $locks=self::query($this->sif,'SELECT ID_INSC FROM redsys_course_balance_lock WHERE ID_INSC=? FOR UPDATE',[$id])->fetchAll(PDO::FETCH_COLUMN);
        if($locks===[]){
            if($paid!==0
                ||self::query($this->sif,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$order])->fetchColumn()!==false
                ||self::query($this->sif,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1 FOR UPDATE',[$id,$id])->fetchColumn()!==false
                ||self::query($this->sif,"SELECT UUID_INTENT FROM redsys_payment_intent WHERE (SOURCE_TYPE='CURS' AND SOURCE_ID=?) OR IDPAG=? LIMIT 1 FOR UPDATE",[(string)$id,$order])->fetchColumn()!==false)
                throw SifException::conflict('FINAL first-checkout balance is not empty');
        }else{
            if(count($locks)!==1||(int)$locks[0]!==$id) throw SifException::conflict('FINAL frozen checkout scope differs');
            $balance=(new RedsysCourseSifBalanceGuard())->reconcile($this->sif,$id,$order,$paid,$total,null,initializeLock:false);
            if(($balance['paid_cents']??null)!==$paid||($balance['pending_cents']??null)!==$pending
                ||($balance['historical_opening_unmigrated']??null)!==false)
                throw SifException::conflict('FINAL original checkout balance differs');
        }
        // No arbitrary invoice in UC012 for an uncovered/multi-F1 debt;
        // the planner's receipt reference and issue key are never persisted.
        unset($plan['invoice_idempotency_key']);
        return ['uuid_factura'=>null,'amount'=>sprintf('%d.%02d',intdiv($pending,100),$pending%100),
            'pending_cents'=>$pending,'idpag'=>$order,'fingerprint'=>self::hash([$id,$order,$total,$paid,$plan])];
    }

    /** Old journals, if any, never gain access to a previously blocked link.
     * Their existing withdrawn-debt inspection remains only for reconciliation. */
    private function approvedProof(int $id,array $r,array $p): array
    {
        if($r['TIPUS_INSC']==='G'){
            if(isset($p['pack_generation_hash'])||isset($p['link_policy'])||($p['payer_type']==='ENTITY'&&!isset($p['group_generation_hash'])))
                throw SifException::conflict('FINAL group journal scope differs');
            return $this->groupEvidence($id,$r);
        }
        if($r['TIPUS_INSC']==='P'){
            if(!isset($p['pack_generation_hash'])) throw SifException::conflict('FINAL PACK journal not frozen');
            return $this->packEvidence($id,$r);
        }
        if(isset($p['pack_generation_hash'])||isset($p['group_generation_hash'])) throw SifException::conflict('FINAL shared academic membership changed');
        $service=new WithdrawalDebtEligibilityService();
        return ($p['link_policy']??null)==='KEEP_CURRENT_PAYABLE'
            ?$this->payableOriginalProof($id,$r):$service->inspect($this->sif,$this->web,$id);
    }

    private function assertApprovedProof(array $p,array $proof): void
    {
        if($proof['uuid_factura']!==$p['uuid_factura']||$proof['amount']!==$p['pending_amount']||$proof['idpag']!==$p['idpag']
            ||(($p['payer_type']==='GROUP'||isset($p['link_policy'])||isset($p['pack_generation_hash'])||isset($p['group_generation_hash']))&&!hash_equals($p['economic_hash'],$proof['fingerprint'])))
            throw SifException::conflict('FINAL original outstanding debt changed');
    }

    private function assertPayableInvitation(int $id,array $r,array $p,array $proof): array
    {
        $this->assertApprovedProof($p,$proof);
        $payer=$this->payerProof($id,$r,$proof['pending_cents']);
        foreach($payer as $key=>$value) if($p[$key]!==$value) throw SifException::conflict('FINAL payer changed');
        if(($p['link_policy']??null)!=='KEEP_CURRENT_PAYABLE') throw SifException::conflict('FINAL original invitation not frozen');
        $invitation=$this->payableInvitation($id,$r,$proof['pending_cents'],$payer);
        if(!hash_equals($p['invitation_hash'],hash('sha256',$invitation['url'])))
            throw SifException::conflict('FINAL invitation generation changed; review without restoring old link');
        return $invitation;
    }

    /** Original __sendMsgTutor_LastClaimPay_Approve: through day 15.
     * Freeze this decision in the journal so a resume on day 16 cannot
     * silently lose a previously due tutor notice. */
    public static function tutorDue(string $end, \DateTimeImmutable $now): bool
    {
        $day=\DateTimeImmutable::createFromFormat('!Y-m-d',substr($end,0,10),new \DateTimeZone('Europe/Madrid'));
        if(!$day||$day->format('Y-m-d')!==substr($end,0,10)) throw SifException::conflict('FINAL tutor course date invalid');
        return $now < $day->modify('+16 days');
    }

    private function tutorHash(array $r): string
    {
        return $this->tutorContact($r)['hash'];
    }

    private function tutorContact(array $r): array
    {
        // Same edition/tutor relation as the UC006 academic reader. The
        // demonstration address in the old writer is NOT the recipient.
        $rows=self::query($this->web,"SELECT p.MAIL_PRISMA,p.NOM FROM curs c
            JOIN aula a ON a.ID_AULA=c.ID_AULA JOIN rel_cuho rel ON rel.id_cuho=a.ID_CUHO
            JOIN honoraris h ON h.ID=rel.id_hono JOIN personal p ON p.DNI=h.DNI_TUTOR
            WHERE c.ID_CURS=? AND a.AULA=? AND h.PERFIL='tutor' LIMIT 2 FOR UPDATE",
            [$r['ANY'].$r['CURS'].$r['MES'],$r['Grup']])->fetchAll(PDO::FETCH_ASSOC);
        $email=strtolower(trim((string)($rows[0]['MAIL_PRISMA']??'')));
        if(count($rows)!==1||trim((string)$rows[0]['NOM'])===''||!filter_var($email,FILTER_VALIDATE_EMAIL))
            throw SifException::conflict('FINAL tutor recipient requires review');
        return ['name'=>trim((string)$rows[0]['NOM']),'email'=>$email,'hash'=>hash('sha256',$email)];
    }

    /** Reuse the canonical fully-invoiced GRUP reader or the accepted UC091
     * quote and partial shared-receipt ledger. The proof is the
     * per-enrollment net coverage of the entire immutable fiscal family,
     * not the total of a representative member or an invented split. */
    private function groupEvidence(int $id,array $r): array
    {
        $order=(int)$r['IDPAG'];
        if($this->lockedGroup===null||$this->lockedGroup['order']!==$order||!isset($r['GROUP_MEMBERS']))
            throw SifException::conflict('FINAL group scope not locked');
        // A committed school takeover is a different payer circuit.
        (new GroupSchoolPayerTakeoverGuard())->assertOriginalGroupCheckoutAllowed($this->sif,$order);
        $ops=self::query($this->sif,"SELECT UUID_OPERATION FROM commercial_operation
            WHERE SOURCE_TYPE='GRUP_INVOICE' AND SOURCE_ID=? AND PRODUCT_TYPE='GRUP' LIMIT 2 FOR UPDATE",['IDPAG:'.$order])->fetchAll(PDO::FETCH_COLUMN);
        if(count($ops)>1) throw SifException::conflict('FINAL group commercial family ambiguous');
        // A missing/partially materialized fiscal family is not evidence that
        // the whole ORIGINAL obligation is unknown. Use the existing UC091
        // quote and shared-receipt coverage only on the matching PAY route.
        // Never catch a failed full-family proof and fall back to WEB amounts.
        if($ops===[]||FinalGroupPayableDebtEvidence::incompleteCoverage($this->sif,(string)$ops[0])){
            return (new FinalGroupPayableDebtEvidence())->inspect($this->sif,$this->web,$id,$order,$r['GROUP_MEMBERS'],
                $ops===[]?null:(string)$ops[0],'GRUP',$r['ENTITAT']);
        }
        $locked=(new GroupSchoolTakeoverLockedSnapshotReader())->read($this->sif,(string)$ops[0],$order);
        $proof=(new GroupSchoolDebtReadModel())->project($locked);
        $parts=[];
        foreach($proof['enrollments'] as $part) $parts[$part['id_insc']]=$part;
        if(array_keys($parts)!==$this->lockedGroup['ids']) throw SifException::conflict('FINAL group fiscal membership differs');
        // A group-wide PENDING intent cannot race the selected academic
        // change. The group reader keeps these rows locked in this transaction;
        // it does not cancel them, since the obligation is shared.
        $pending=self::query($this->sif,"SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG=? AND STATUS IN ('PENDING','REVIEW') LIMIT 1 FOR UPDATE",[$order]);
        if($pending->fetchColumn()!==false) throw SifException::conflict('FINAL group has an in-flight payment');
        foreach($r['GROUP_MEMBERS'] as $member){
            $part=$parts[(int)$member['ID']];
            if(TransitionalCourseTerms::cents((string)$member['A_PAGAR'])!==TransitionalCourseTerms::cents($part['obligation'])
                ||TransitionalCourseTerms::cents((string)$member['PAGAMENT'])!==TransitionalCourseTerms::cents($part['historic_confirmed']))
                throw SifException::conflict('FINAL group WEB/SIF member balance differs');
        }
        $part=$parts[$id]??null;
        $amount=$part['outstanding']??'0.00';
        $cents=TransitionalCourseTerms::cents($amount);
        if($cents<=0) throw SifException::conflict('FINAL group participant has no pending obligation');
        // The case is scoped to one enrollment; a group can have several
        // invoices. Do not select an arbitrary invoice UUID.
        return ['uuid_factura'=>null,'amount'=>$amount,'pending_cents'=>$cents,
            'idpag'=>$order,'fingerprint'=>$proof['family_identity_hash']];
    }

    /** PACK is one original purchase with a single academic contact, but
     * the FINAL case and campus consequence belong only to the selected
     * course. Read the shared canonical coverage without issuing a receipt. */
    private function packEvidence(int $id,array $r): array
    {
        $order=(int)$r['IDPAG'];
        if($this->lockedGroup===null||$this->lockedGroup['source']!=='PACK'||$this->lockedGroup['order']!==$order||!isset($r['GROUP_MEMBERS']))
            throw SifException::conflict('FINAL PACK scope not locked');
        return (new FinalGroupPayableDebtEvidence())->inspect($this->sif,$this->web,$id,$order,$r['GROUP_MEMBERS'],null,'PACK',$r['ENTITAT']);
    }

    /** Original entity recipient has priority even for GRUP/PACK. The
     * canonical native invitation and active mandate must agree, exactly as
     * in FAC028. Keep the state-sensitive OTP scope separate from the frozen
     * payer proof: M is not a new payer, allocation or commercial operation. */
    private function sharedEntityRecipient(array $r,?PDO $intra=null): array
    {
        $source=DebtClaimDefaulterSharedScope::source($r['TIPUS_INSC']);
        $order=(int)$r['IDPAG'];$entity=strtoupper(trim((string)$r['ENTITAT']));
        if($source===null||$entity==='') throw SifException::conflict('FINAL shared entity identity unavailable');
        $event=GroupedPaymentInvitationPolicy::current($this->sif,$source,$order);
        $version=GroupedPaymentInvitationPolicy::version($event);
        if($version<1) throw SifException::conflict('FINAL shared entity invitation unavailable');
        $contact=GroupedPaymentAccessIdentity::contact($this->sif,$this->web,['source'=>$source,'idpag'=>$order,'version'=>$version]);
        $directory=DebtClaimDefaulterSharedScope::openEntityMandate($this->entityIntra,
            $intra===null?$this->openIntra:static fn():PDO=>$intra);
        [$contact,,$authorityHash]=DebtClaimDefaulterSharedScope::readEntityMandate(
            $this->sif,$this->web,$directory,$entity,$source,$contact);
        if($contact['greeting']==='') throw SifException::conflict('FINAL original entity greeting unavailable');
        return ['contact'=>$contact,'authority_hash'=>$authorityHash];
    }

    /** Same identity and current DEBT/contact relationship as #2219 and
     * FAC028. A legacy responsible contact alone is never authorization. */
    private function payerProof(int $id,array $r,int $pending,?PDO $intra=null): array
    {
        $order=(int)$r['IDPAG']; $entity=trim((string)$r['ENTITAT']);
        if(in_array($r['TIPUS_INSC'],['G','P'],true)&&$r['ENTITAT']!==null){
            $resolved=$this->sharedEntityRecipient($r,$intra);
            [$type,$key]=DebtClaimDefaulterSharedScope::identity($id,$order,$r['TIPUS_INSC'],$entity);
            return ['payer_type'=>$type,'payer_key_hash'=>$key,'recipient_hash'=>$resolved['contact']['email_hash'],
                'payer_proof_hash'=>$resolved['authority_hash']];
        }
        if($r['TIPUS_INSC']==='G'){
            // Canonical grouped checkout contact (scope, authorization,
            // previous revocation and responsible identity); no bearer token.
            $contacts=self::query($this->web,'SELECT IDPAG FROM respGrups WHERE IDPAG=? LIMIT 2 FOR UPDATE',[$order])->fetchAll(PDO::FETCH_COLUMN);
            if(count($contacts)!==1) throw SifException::conflict('FINAL group responsible unavailable');
            $contact=GroupedPaymentAccessIdentity::contact($this->sif,$this->web,['source'=>'GRUP','idpag'=>$order],false);
            return ['payer_type'=>'GROUP','payer_key_hash'=>hash('sha256','GRUP|'.$order),
                'recipient_hash'=>$contact['email_hash'],'payer_proof_hash'=>self::hash([$contact['id_insc'],$contact['uuid'],
                    hash('sha256',$contact['document']),$contact['email_hash']])];
        }
        if($r['TIPUS_INSC']==='P'){
            $contact=GroupedPaymentAccessIdentity::contact($this->sif,$this->web,['source'=>'PACK','idpag'=>$order],false);
            $emailHash=hash('sha256',strtolower(trim((string)$r['CORREU'])));
            if($contact['kind']!=='PACK_ALUMNE'||$contact['uuid']!==''||!hash_equals($emailHash,$contact['email_hash'])
                ||strtoupper(trim((string)$r['DNI']))!==strtoupper(trim((string)$contact['document'])))
                throw SifException::conflict('FINAL PACK academic payer differs');
            // Keep the per-enrollment case identity, but use the canonical
            // shared payer family so FAC028 and receipt reconciliation can
            // find the same case without changing its payer on transition.
            [$type,$key]=DebtClaimDefaulterSharedScope::identity($id,$order,'P','');
            return ['payer_type'=>$type,'payer_key_hash'=>$key,
                'recipient_hash'=>$emailHash,'payer_proof_hash'=>self::hash([$contact['id_insc'],hash('sha256',$contact['document']),$emailHash])];
        }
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

    /** The shared X decision is not available in the transitional UC006
     * writer. Give Gestió the current original obligation and payer proof,
     * not a ticket authorizing X, a residual post-X debt or an invitation.
     * Same locks/ledger as M; both transactions always roll back, without
     * relying on UC096 (original FINAL eligibility). No notice, fiscal or campus mutation. */
    public function previewSharedCancellationReview(int $id): array
    {
        return $this->scope($id,function()use($id):array{
            $this->begin($id);
            $r=$this->source($id,true,true);
            if($r['state']!=='1'||!in_array((string)$r['DATA_BAIXA'],['','0000-00-00','0000-00-00 00:00:00'],true)
                ||str_contains((string)$r['OBSERVACIONS'],'[SIF_UC006:')||$this->prior($id)!==null)
                throw SifException::conflict('FINAL shared cancellation history requires review');
            $proof=match($r['TIPUS_INSC']){
                'G'=>$this->groupEvidence($id,$r),'P'=>$this->packEvidence($id,$r),
                default=>$this->payableOriginalProof($id,$r)
            };
            $payer=$this->payerProof($id,$r,$proof['pending_cents']);
            $context=['enrollment_state'=>'1','course_end_at'=>(string)$r['DATAF'],'pending_amount'=>$proof['amount'],
                'total_due'=>(string)$r['A_PAGAR'],'paid_amount'=>(string)$r['PAGAMENT']];
            $decision=$this->policy->evaluate('FINAL',null,false,
                new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')),$context);
            return ['ok'=>true,'status'=>'SHARED_X_REVIEW_REQUIRED','source_id'=>(string)$id,'read_only'=>true,
                'pending_amount'=>$proof['amount'],'payer_type'=>$payer['payer_type'],'recipient_hash'=>$payer['recipient_hash'],
                'policy_context_allowed'=>$decision['allowed']];
        });
    }

    /** Gate the handoff, not the UC006 economics. UC006 independently
     * resolves NONE/paid and any fiscal decision with its existing journal. */
    private function cancellationEvidence(int $id,array $r): array
    {
        if($r['state']!=='1'||!in_array((string)$r['DATA_BAIXA'],['','0000-00-00','0000-00-00 00:00:00'],true)
            ||str_contains((string)$r['OBSERVACIONS'],'[SIF_UC006:'))
            throw SifException::conflict('FINAL cancellation requires reconciliation');
        $total=TransitionalCourseTerms::cents((string)$r['A_PAGAR']);
        $paid=TransitionalCourseTerms::cents((string)$r['PAGAMENT']);
        if($paid<0||$paid>=$total) throw SifException::conflict('FINAL candidate changed');
        $now=new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid'));
        $context=['enrollment_state'=>'1','course_end_at'=>(string)$r['DATAF'],
            'pending_amount'=>sprintf('%d.%02d',intdiv($total-$paid,100),($total-$paid)%100)];
        if(!$this->policy->evaluate('FINAL',null,false,$now,$context)['allowed']) throw SifException::conflict('FINAL window not reached');
        $payer=$this->payerProof($id,$r,$total-$paid);
        if($payer['payer_type']!=='INDIVIDUAL') throw SifException::conflict('FINAL cancellation payer differs');
        return $context+$payer+['target'=>'X','source_type'=>'LEGACY_INSCRIPTION','source_id'=>(string)$id,
            'stage'=>'FINAL','reason_code'=>'FINAL_NOT_APPROVED','policy_version'=>$this->policy->version(),
            'extension_active'=>false,'idpag'=>(int)$r['IDPAG'],'paid_amount'=>(string)$r['PAGAMENT'],
            'total_due'=>(string)$r['A_PAGAR'],'web_hash'=>self::hash($r),'academic_hash'=>self::academicHash($r),
            'perennial'=>$r['PERENNE'],'tutor_hash'=>self::tutorDue((string)$r['DATAF'],$now)?$this->tutorHash($r):null];
    }

    /** Native PACK UC006 can execute the original student/no-payment X
     * only once the specialist has proven no receipt lot or fiscal document.
     * This preview is not an economic approval, nor an invitation. */
    private function specialistPackEvidence(int $id,array $r): array
    {
        if($r['TIPUS_INSC']!=='P'||$r['ENTITAT']!==null||$r['state']!=='1'
            ||TransitionalCourseTerms::cents((string)$r['PAGAMENT'])!==0
            ||in_array((string)$r['GENERAT'],['1','2'],true)
            ||!in_array((string)$r['DATA_BAIXA'],['','0000-00-00','0000-00-00 00:00:00'],true)
            ||str_contains((string)$r['OBSERVACIONS'],'[SIF_UC006:')
            ||str_contains((string)$r['OBSERVACIONS'],'[SIF_UC012_FINAL:'))
            throw SifException::conflict('FINAL PACK candidate requires specialist review');
        $proof=$this->packEvidence($id,$r);
        $payer=$this->payerProof($id,$r,$proof['pending_cents']);
        $now=new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid'));
        $context=['enrollment_state'=>'1','course_end_at'=>(string)$r['DATAF'],
            'pending_amount'=>$proof['amount'],'total_due'=>(string)$r['A_PAGAR'],'paid_amount'=>(string)$r['PAGAMENT']];
        if($payer['payer_type']!=='PACK'||$proof['pending_cents']!==TransitionalCourseTerms::cents($r['A_PAGAR'])
            ||!$this->policy->evaluate('FINAL',null,false,$now,$context)['allowed'])
            throw SifException::conflict('FINAL PACK policy or payer differs');
        return $context+$payer+['target'=>'X','source_type'=>'LEGACY_INSCRIPTION','source_id'=>(string)$id,
            'stage'=>'FINAL','reason_code'=>'FINAL_NOT_APPROVED','policy_version'=>$this->policy->version(),
            'extension_active'=>false,'idpag'=>(int)$r['IDPAG'],'specialist_owner'=>'PACK',
            'web_hash'=>self::hash($r),'economic_hash'=>$proof['fingerprint'],'academic_hash'=>self::academicHash($r),
            'perennial'=>$r['PERENNE'],'tutor_hash'=>self::tutorDue((string)$r['DATAF'],$now)?$this->tutorHash($r):null];
    }

    /** The native UC006 owner calls this inside its existing family lease
     * and SIF/WEB transactions, never from HTTP or an ordinary cancellation. */
    public static function forLockedPack(PDO $sif,PDO $web,array $scope,array $actor): self
    {
        if(getenv('SIF_ENV')!=='development'||getenv('SIF_CLAIM_PAYMENT_UI_ENABLED')!=='1'
            ||!filter_var(getenv('SIF_DEBT_CLAIM_LIFECYCLE_ENABLED')?:'0',FILTER_VALIDATE_BOOLEAN)
            ||$sif===$web||!$sif->inTransaction()||!$web->inTransaction()
            ||($scope['owner']??null)!=='PACK'||self::query($sif,'SELECT DATABASE()')->fetchColumn()!=='sif_dev'
            ||self::query($web,'SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw SifException::conflict('FINAL specialist runtime unavailable');
        $ids=array_keys($scope['members']);$order=$scope['idpag'];
        foreach ([GroupedPaymentInvitationPolicy::lockName('PACK',$order),
            ...array_map(static fn(int $id):string=>'sif:uc014:course:'.$id,$ids)] as $lock)
            if((int)self::query($sif,'SELECT IS_USED_LOCK(?) = CONNECTION_ID()',[$lock])->fetchColumn()!==1)
                throw SifException::conflict('FINAL specialist family lock unavailable');
        $cases=new DebtClaimCaseRepository(new UuidGenerator(),new PayloadIdempotencyValidator());
        $policy=new DebtClaimPolicy(getenv('SIF_DEBT_CLAIM_POLICY_VERSION')?:'UC012-2026-10-V1',
            (int)(getenv('SIF_DEBT_CLAIM_DEFAULTER_REPEAT_DAYS')?:30));
        $roles=array_values(array_filter(array_map('trim',explode(',',getenv('SIF_DEBT_CLAIM_MANAGE_ROLES')
            ?:getenv('SIF_CLAIM_PAYMENT_MANAGE_ROLES')?:''))));
        (new DebtClaimLifecycleService($sif,$cases,$policy,$roles))->viewFinalHistory($actor,
            ['source_type'=>'LEGACY_INSCRIPTION','source_id'=>(string)$scope['enrollment_id']]);
        $owner=new self($sif,$web,$cases,$policy,new DebtClaimNotificationService(
            new \Prisma\Sif\Repository\NotificationOutboxRepository(new UuidGenerator())));
        $owner->lockedGroup=['order'=>$order,'ids'=>$ids,'source'=>'PACK'];
        return $owner;
    }

    /** No new fiscal decision: the native proof must contain no document,
     * lot or receipt, and the original source is the selected unpaid member. */
    public static function assertSpecialistPackPlan(array $approval): void
    {
        $parts=$approval['plan']['partitions']??[];
        if(($approval['binding']['owner']??null)!=='PACK'||!self::validFinalIntent($approval['intent']??[])
            ||($approval['intent']['paid']??null)!==0||array_keys($parts)!==['UNPAID']
            ||($parts['UNPAID']['lots']??null)!==[]||($parts['UNPAID']['invoice_ids']??null)!==[]
            ||($approval['plan']['receipt_proofs']??null)!==[]
            ||!preg_match('/^SPECIALIST-[a-f0-9]{32}$/D',$approval['request']??'')
            ||!preg_match('/^[a-f0-9]{64}$/D',$approval['final_ticket']??''))
            throw SifException::conflict('FINAL PACK requires no monetary or fiscal disposition');
    }

    public function bindSpecialistPack(int $id,array $approval,string $hash,array $actor): void
    {
        self::assertSpecialistPackPlan($approval);
        $r=$this->source($id,true,true);
        $p=$this->specialistPackEvidence($id,$r);
        if(!hash_equals($approval['final_ticket'],$p['web_hash'])
            ||$this->prior($id)!==null||($approval['binding']['actor']??null)!==$actor['actor_id'])
            throw SifException::conflict('FINAL PACK approval differs or already registered');
        $case=$this->cases->findOpenBySource($this->sif,'LEGACY_INSCRIPTION',(string)$id,true);
        if($case===null)$case=$this->cases->openOrReuse($this->sif,'LEGACY_INSCRIPTION',(string)$id,'FINAL',
            $this->policy->version(),$p['reason_code'],$actor['actor_id'],$actor['roles'],null,$p['payer_type'],$p['payer_key_hash']);
        if($case['STATE']!=='OPEN'||$case['UUID_FACTURA']!==null||$case['PAYER_TYPE']!==$p['payer_type']
            ||$case['PAYER_KEY_HASH']!==$p['payer_key_hash']||$this->cases->findRequestedNoticeForCase($this->sif,$case['UUID_CASE'],true)!==null)
            throw SifException::conflict('FINAL PACK case requires reconciliation');
        $suffix='Baixa no aprovat i no pagat';
        $append=static fn($old)=>((string)$old===''?'':$old.'. ').$suffix;
        $p+=['specialist_request_id'=>$approval['request'],'specialist_approval_hash'=>$hash,
            'expected_reason_hash'=>hash('sha256',$append($r['MOTIU_BAIXA'])),
            'expected_paynotes_hash'=>hash('sha256',$append($r['pag_observacions'])),
            'original_observations_hash'=>hash('sha256',(string)$r['OBSERVACIONS'])];
        $this->cases->prepareNotice($this->sif,$case['UUID_CASE'],'FINAL|'.$id,$approval['request'],'FINAL',$p,
            $actor['actor_id'],null,'INTERNAL_API',(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s.u'));
    }

    /** Recheck a durable native approval before academic commit, also on
     * recovery after an uncertain WEB commit. No ordinary UC006 notice. */
    public function checkSpecialistPack(int $id,array $approval,string $hash): array
    {
        self::assertSpecialistPackPlan($approval);
        $event=$this->prior($id);
        $p=json_decode((string)($event['PAYLOAD_JSON']??''),true,16,JSON_THROW_ON_ERROR);
        if(($p['specialist_owner']??null)!=='PACK'||($p['specialist_request_id']??null)!==$approval['request']
            ||($p['specialist_approval_hash']??null)!==$hash||$event['ACTOR_ID']!==$approval['binding']['actor']
            ||($p['web_hash']??null)!==$approval['final_ticket']||$event['RESULT']!=='REQUESTED')
            throw SifException::conflict('FINAL PACK journal differs');
        $r=self::readBase($this->web,$id);
        if($r['state']==='X') $this->assertSpecialistPackWeb($id,$r,$p,$event['ACTOR_ID']);
        else {
            $fresh=$this->specialistPackEvidence($id,$this->source($id,true,true));
            foreach(['web_hash','economic_hash','payer_proof_hash','recipient_hash','academic_hash'] as $field)
                if($fresh[$field]!==$p[$field]) throw SifException::conflict('FINAL PACK source changed');
            if($p['tutor_hash']!==null&&$p['tutor_hash']!==$this->tutorHash($r))
                throw SifException::conflict('FINAL PACK tutor changed');
        }
        return $p;
    }

    private function assertSpecialistPackWeb(int $id,array $r,array $p,string $actor): void
    {
        $identity=[];
        foreach(['ID','ANY','MES','CURS','Grup','usuari','CORREU'] as $field)$identity[$field]=$r[$field];
        $notes='Reclamació final de pagament (UC012).';
        $identity['notes']=$notes;$identity['original_idpag']=$p['idpag'];$identity['final_claim']=true;
        $marker='[SIF_UC006:'.self::hash([$p['specialist_request_id'],$actor,'Baixa no aprovat i no pagat',$identity]).':10]';
        $suffix=' '.$marker."\nObservacions de baixa: ".$notes;
        if($r['TIPUS_INSC']!=='P'||$r['ENTITAT']!==null||$r['state']!=='X'||$r['QUI_BAIXA']!==$actor
            ||self::academicHash($r)!==$p['academic_hash']||$r['PERENNE']!==$p['perennial']
            ||$p['paid_amount']!==(string)$r['PAGAMENT']||$p['total_due']!==(string)$r['A_PAGAR']
            ||!hash_equals($p['recipient_hash'],hash('sha256',strtolower(trim((string)$r['CORREU']))))
            ||!hash_equals($p['expected_reason_hash'],hash('sha256',(string)$r['MOTIU_BAIXA']))
            ||!hash_equals($p['expected_paynotes_hash'],hash('sha256',(string)$r['pag_observacions']))
            ||substr_count((string)$r['OBSERVACIONS'],$marker)!==1||!str_ends_with((string)$r['OBSERVACIONS'],$suffix)
            ||!hash_equals($p['original_observations_hash'],hash('sha256',substr((string)$r['OBSERVACIONS'],0,-strlen($suffix)))))
            throw SifException::conflict('FINAL PACK WEB outcome differs');
    }

    /** The native SIF ACK and the existing UC012 outbox commit atomically.
     * The caller has persisted the native ACK and academic event in this tx. */
    public function queueSpecialistPack(int $id,array $approval,string $hash): void
    {
        $this->checkSpecialistPack($id,$approval,$hash);
        $event=$this->prior($id);
        [$r,$p,$case]=$this->specialistPackAcknowledgement($id,$event);
        $this->notifications->enqueueFinalBundle($this->sif,$case,$event);
    }

    private function specialistPackAcknowledgement(int $id,array $event): array
    {
        $p=json_decode((string)$event['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
        if(($p['target']??null)!=='X'||($p['specialist_owner']??null)!=='PACK'||($p['payer_type']??null)!=='PACK'
            ||($p['source_id']??null)!==(string)$id||!in_array($event['RESULT'],['REQUESTED','APPLIED'],true))
            throw SifException::conflict('FINAL PACK event differs');
        $r=$this->source($id,true,true,true);
        $this->assertSpecialistPackWeb($id,$r,$p,$event['ACTOR_ID']);
        $journal=self::query($this->sif,'SELECT approval_hash,approval_json,ack_json FROM individual_specialist_cancellation WHERE enrollment_id=? LIMIT 2 FOR UPDATE',[$id])->fetchAll(PDO::FETCH_ASSOC);
        if(count($journal)!==1||$journal[0]['approval_hash']!==$p['specialist_approval_hash']||$journal[0]['ack_json']===null)
            throw SifException::conflict('FINAL PACK native acknowledgement unavailable');
        $approval=json_decode($journal[0]['approval_json'],true,64,JSON_THROW_ON_ERROR);
        self::assertSpecialistPackPlan($approval);
        if(!hash_equals($p['specialist_approval_hash'],hash('sha256',json_encode($approval,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)))
            ||($approval['request']??null)!==$p['specialist_request_id']||($approval['final_ticket']??null)!==$p['web_hash']
            ||($approval['binding']['actor']??null)!==$event['ACTOR_ID']
            ||($approval['binding']['enrollment_id']??null)!==$id
            ||!EnrollmentCancellationPreviewService::sameSnapshot(json_decode($journal[0]['ack_json'],true,32,JSON_THROW_ON_ERROR),['UNPAID'=>['case_id'=>null,'cents'=>0]]))
            throw SifException::conflict('FINAL PACK native approval or amounts differ');
        $scope=CourseCancellationSpecialistLease::load($this->web,$approval['binding']);
        CourseCancellationSpecialistLease::assertIdlePay($this->sif,$scope);
        $names=self::query($this->web,'SELECT NOM,COGNOMS FROM inscripcions WHERE ID=? LIMIT 2 FOR UPDATE',[$id])->fetchAll(PDO::FETCH_ASSOC);
        if(count($names)!==1||!EnrollmentCancellationPreviewService::sameSnapshot($scope,$approval['scope'])
            ||!EnrollmentCancellationPreviewService::sameSnapshot(
                CourseCancellationSpecialistFac044::nativePlan($this->sif,$this->web,$approval['binding'],$scope,$r+$names[0]),$approval['plan']))
            throw SifException::conflict('FINAL PACK current fiscal/receipt proof changed');
        (new PendingRefundCases($this->sif))->assertIndividualSpecialistReady($id);
        $ack=self::query($this->sif,"SELECT METADATA_JSON FROM academic_economic_state_event WHERE ENROLLMENT_KEY=?
            AND ACTION='CANCELLATION_APPLIED' AND RESULT='SUCCEEDED' AND ACTOR_ID=? AND CORRELATION_ID=?
            AND REASON_CODE='UC012_FINAL' LIMIT 2 FOR UPDATE",[(string)$id,$event['ACTOR_ID'],'CANCELLATION|'.$approval['request']])->fetchAll(PDO::FETCH_COLUMN);
        $meta=count($ack)===1?json_decode($ack[0],true,32,JSON_THROW_ON_ERROR):[];
        if(($meta['approval_hash']??null)!==$p['specialist_approval_hash']
            ||!in_array($meta['academic']['legacy_status']??null,['CANCELLED','ALREADY_CANCELLED'],true)
            ||!in_array($meta['academic']['moodle_status']??null,['REVOKED','NOT_ENROLLED'],true)
            ||($meta['academic']['recipient_hash']??null)!==$p['recipient_hash']
            ||!EnrollmentCancellationPreviewService::sameSnapshot($meta['cases']??[],['UNPAID'=>['case_id'=>null,'cents'=>0]]))
            throw SifException::conflict('FINAL PACK academic acknowledgement differs');
        if((int)self::query($this->sif,'SELECT COUNT(*) FROM notification_outbox WHERE IDEMPOTENCY_KEY LIKE ?',
            ['NOTIFY|ENROLLMENT_CANCELLATION|'.$approval['request'].'|%'])->fetchColumn()!==0
            ||self::query($this->sif,"SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG=? AND STATUS IN ('PENDING','REVIEW') LIMIT 1 FOR UPDATE",[$p['idpag']])->fetchColumn()!==false
            ||($p['tutor_hash']!==null&&!hash_equals($p['tutor_hash'],$this->tutorHash($r))))
            throw SifException::conflict('FINAL PACK delivery needs reconciliation');
        $case=$this->cases->findByUuid($this->sif,$event['UUID_CASE'],true);
        if(!$case||$case['STATE']!=='OPEN'||$case['PAYER_TYPE']!=='PACK'||$case['PAYER_KEY_HASH']!==$p['payer_key_hash'])
            throw SifException::conflict('FINAL PACK case differs');
        return [$r,$p,$case];
    }

    public function previewCancellation(int $id,array $actor): array
    {
        return $this->scope($id,function()use($id,$actor):array{
            $this->begin($id);
            $specialist=($this->lockedGroup['source']??null)==='PACK';
            $r=$this->source($id,true,$specialist);
            $p=$specialist?$this->specialistPackEvidence($id,$r):$this->cancellationEvidence($id,$r);
            $prior=$this->prior($id);
            if($prior!==null){
                if($specialist) throw SifException::conflict('FINAL PACK already prepared; resume the native UC006 approval');
                $old=json_decode($prior['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
                if($prior['RESULT']!=='REQUESTED'||$prior['ACTOR_ID']!==$actor['actor_id']||($old['target']??null)!=='X'
                    ||($old['web_hash']??null)!==$p['web_hash'])
                    throw SifException::conflict('FINAL cancellation already registered; reconcile it');
            }
            return ['ok'=>true,'status'=>'UC006_REQUIRED','source_id'=>(string)$id,'target'=>'X','ticket'=>$p['web_hash'],'specialist_owner'=>$specialist?'PACK':null];
        });
    }

    /** Source-bound UC006 case, never a request ID chosen by the browser. */
    public function bindCancellation(int $id,string $ticket,string $request,array $actor,bool $checkOnly=false): array
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$ticket)||!preg_match('/^CANCEL-[a-f0-9]{32}$/D',$request))
            throw SifException::validation('Invalid FINAL cancellation binding');
        return $this->scope($id,function()use($id,$ticket,$request,$actor,$checkOnly):array{
            $this->begin($id);
            $r=$this->source($id,true);
            $p=$this->cancellationEvidence($id,$r);
            if(!hash_equals($p['web_hash'],$ticket)) throw SifException::conflict('FINAL cancellation source changed');
            $uc006=$this->cancellationCase($id,$request,$actor['actor_id']);
            if(!in_array($uc006['STATE'],['DECISION_REQUIRED','ECONOMIC_FISCAL_APPLIED','ACADEMIC_REVIEW_REQUIRED'],true))
                throw SifException::conflict('FINAL UC006 preparation unavailable');
            $event=$this->prior($id);
            if($event!==null){
                $old=json_decode($event['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
                if($event['ACTOR_ID']!==$actor['actor_id']||$event['RESULT']!=='REQUESTED'
                    ||($old['target']??null)!=='X'||($old['uc006_request_id']??null)!==$request
                    ||($old['web_hash']??null)!==$ticket||($old['payer_proof_hash']??null)!==$p['payer_proof_hash']
                    ||(($old['tutor_hash']??null)!==null&&!hash_equals($old['tutor_hash'],$this->tutorHash($r))))
                    throw SifException::conflict('FINAL UC006 journal differs');
            }else{
                if($checkOnly||$uc006['STATE']!=='DECISION_REQUIRED') throw SifException::conflict('FINAL UC006 binding missing');
                $case=$this->cases->findOpenBySource($this->sif,'LEGACY_INSCRIPTION',(string)$id,true);
                if($case===null) $case=$this->cases->openOrReuse($this->sif,'LEGACY_INSCRIPTION',(string)$id,'FINAL',
                    $this->policy->version(),$p['reason_code'],$actor['actor_id'],$actor['roles'],null,$p['payer_type'],$p['payer_key_hash']);
                if($case['STATE']!=='OPEN'||$case['PAYER_TYPE']!==$p['payer_type']||$case['PAYER_KEY_HASH']!==$p['payer_key_hash']
                    ||(TransitionalCourseTerms::cents($p['paid_amount'])===0 && $uc006['SNAPSHOT_JSON']!==null
                        && (json_decode($uc006['SNAPSHOT_JSON'],true,16,JSON_THROW_ON_ERROR)['related_invoice_count']??null)===0 && $case['UUID_FACTURA']!==null)
                    ||$this->cases->findRequestedNoticeForCase($this->sif,$case['UUID_CASE'],true)!==null)
                    throw SifException::conflict('FINAL UC006 case requires reconciliation');
                $reason='Baixa no aprovat i no pagat';
                $append=static fn($old)=>((string)$old===''?'':$old.'. ').$reason;
                $p+=['uc006_request_id'=>$request,'uc006_case_uuid'=>$uc006['UUID_CASE'],
                    'expected_reason_hash'=>hash('sha256',$append($r['MOTIU_BAIXA'])),
                    'expected_paynotes_hash'=>hash('sha256',$append($r['pag_observacions'])),
                    'original_observations_hash'=>hash('sha256',(string)$r['OBSERVACIONS'])];
                $event=$this->cases->prepareNotice($this->sif,$case['UUID_CASE'],'FINAL|'.$id,$actor['request_id'],'FINAL',$p,
                    $actor['actor_id'],null,'INTERNAL_API',(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s.u'));
            }
            $this->web->rollBack();$this->sif->commit();
            return ['ok'=>true,'source_id'=>(string)$id,'status'=>'UC006_BOUND','uuid_event'=>$event['UUID_EVENT']];
        });
    }

    private function cancellationCase(int $id,string $request,string $actor): array
    {
        $case=(new EnrollmentCancellationCaseRepository(new UuidGenerator()))->findByRequestId($this->sif,$request,true);
        if(!$case||$case['REASON_CODE']!=='UC012_FINAL'||$case['ACTOR_ID']!==$actor||(int)$case['ENROLLMENT_ID']!==$id)
            throw SifException::conflict('FINAL UC006 case identity differs');
        return $case;
    }

    /** Defense in depth inside the existing UC006 writers. Do not let a
     * direct ordinary execute request bypass the durable FINAL origin. */
    public static function requireCancellationBinding(PDO $db,array $uc006): array
    {
        if(!$db->inTransaction()||getenv('SIF_ENV')!=='development'
            ||$uc006['REASON_CODE']!=='UC012_FINAL')
            throw SifException::conflict('FINAL UC006 binding unavailable');
        $rows=self::query($db,"SELECT e.*,c.STATE AS CLAIM_STATE FROM debt_claim_event e JOIN debt_claim_case c
            ON c.UUID_CASE=e.UUID_CASE WHERE c.SOURCE_TYPE='LEGACY_INSCRIPTION' AND c.SOURCE_ID=?
            AND e.STAGE='FINAL' AND e.EVENT_TYPE='NOTICE' LIMIT 2 FOR UPDATE",[(string)$uc006['ENROLLMENT_ID']])->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1) throw SifException::conflict('FINAL UC006 binding missing or ambiguous');
        $event=$rows[0];$p=json_decode($event['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
        if(($p['target']??null)!=='X'||($p['uc006_request_id']??null)!==$uc006['REQUEST_ID']
            ||($p['uc006_case_uuid']??null)!==$uc006['UUID_CASE']||$event['ACTOR_ID']!==$uc006['ACTOR_ID']
            ||$event['CLAIM_STATE']!=='OPEN'||!in_array($event['RESULT'],['REQUESTED','APPLIED'],true)
            ||TransitionalCourseTerms::cents((string)($p['paid_amount']??''))>=TransitionalCourseTerms::cents((string)($p['total_due']??'')))
            throw SifException::conflict('FINAL UC006 requires the bound original non-approved candidate');
        if(($p['payer_type']??null)!=='INDIVIDUAL'||!CoursePayerEvents::enforce($db))
            throw SifException::conflict('FINAL payer journal unavailable');
        $id=(int)$uc006['ENROLLMENT_ID'];$order=(int)$p['idpag'];
        $debt=CoursePayerEvents::latest($db,$order,'DEBT');
        $contacts=self::query($db,"SELECT UUID_AUTHORIZATION FROM payment_access_contact
            WHERE SOURCE_TYPE='CURS' AND ID_INSC=? AND IDPAG=? AND STATUS='ACTIVE' LIMIT 1 FOR UPDATE",[$id,$order])->fetchColumn();
        if(($debt&&($debt['operation']!=='RELEASE'||(int)$debt['enrollment_id']!==$id))||$contacts!==false
            ||!hash_equals($p['payer_proof_hash'],self::hash([$debt['seq']??null])))
            throw SifException::conflict('FINAL payer proof changed');
        return $event;
    }

    /** The original partial-payment email promises reuse in a future edition.
     * A proposal or a protected/retained obligation cannot promise this.
     * Consent/conditions are recorded through the existing UC006 intent. */
    public static function validFinalIntent(array $intent): bool
    {
        $prefix='Reclamació final de pagament (UC012).';
        $notes=$intent['notes']??null;$paid=$intent['paid']??null;
        if(!is_string($notes)||!is_int($paid)||$paid<0||($intent['reason']??null)!=='Baixa no aprovat i no pagat'
            ||($intent['skip']??null)!==false||($intent['refund']??null)!==0||($intent['hold']??null)!==0
            ||($intent['keep']??null)!==$paid) return false;
        return $paid===0
            ? ($intent['choice']??null)==='NO_PAYMENT'&&$notes===$prefix
            : ($intent['choice']??null)==='KEEP'&&str_starts_with($notes,$prefix."\n")&&trim(substr($notes,strlen($prefix)))!=='';
    }

    /** Invoked exclusively after the canonical WEB approval reader has
     * verified the exact persisted intent, accreditation and fiscal release.
     * No additional fiscal authority or monetary ledger is introduced. */
    public static function assertTransitionalApproval(array $event,array $approval): void
    {
        $p=json_decode($event['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
        $paid=TransitionalCourseTerms::cents((string)$p['paid_amount']);
        $price=TransitionalCourseTerms::cents((string)$p['total_due']);
        $d=$approval['decision']??[];
        if($event['RESULT']!=='REQUESTED'||($approval['final_ticket']??null)!==$p['web_hash']
            ||($approval['price_cents']??null)!==$price||($approval['idpag']??null)!==$p['idpag']
            ||($approval['state']??null)!=='1'||($d['paid']??null)!==$paid||($d['keep']??null)!==$paid
            ||($d['refund']??null)!==0||($d['hold']??null)!==0||($d['reason']??null)!=='Baixa no aprovat i no pagat'
            ||($d['skip']??null)!==false||($d['tutor_hash']??null)!==$p['tutor_hash']
            ||($d['choice']??null)!==($paid===0?'NO_PAYMENT':'KEEP')
            ||($approval['fiscal']['fiscal_action']??null)!=='RECTIFICATION_COMPLETED'
            ||($paid>0&&(($approval['protected_cents']??null)!==0
                ||($approval['release']['basis']??null)!=='APPROVED_CANCELLATION_RELEASE'
                ||($approval['release']['approved']??null)!==true
                ||($approval['release']['released_cents']??null)!==$price)))
            throw SifException::conflict('FINAL partial payment requires the approved full UC006 release with all receipts kept at origin');
    }

    /** Validate the actual committed fiscal/economic ACK. The existing UC006
     * executor checks that every cent is unprotected, unreserved and
     * attributable; current() rechecks the exact snapshot and reservations.
     * Never label REVIEW or protected KEEP as a transferable reserve. */
    public static function assertCancellationApplied(PDO $db,array $uc006,array $event,bool $checkCurrent=true): void
    {
        $p=json_decode($event['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
        $decision=json_decode((string)$uc006['DECISION_JSON'],true,32,JSON_THROW_ON_ERROR);
        $result=json_decode((string)$uc006['RESULT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $snapshot=json_decode((string)$uc006['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $paid=TransitionalCourseTerms::cents((string)$p['paid_amount']);
        if(($decision['administrative_reason']??null)!=='Baixa no aprovat i no pagat'||empty($result['uuid_operational_event']))
            throw SifException::conflict('FINAL UC006 economic acknowledgement differs');
        if(($decision['mode']??null)!=='INTRA_2008'){
            if($paid!==0||($decision['economic_action']??null)!=='NO_RETURN'||($decision['fiscal_action']??null)!=='NO_FISCAL_EFFECT'
                ||($snapshot['related_invoice_count']??null)!==0||($snapshot['invoice_count']??null)!==0
                ||($snapshot['available_funds']??null)!=='0.00'||($snapshot['net_paid_allocated']??null)!=='0.00'
                ||($snapshot['fund_attribution_review_required']??null)!==false)
                throw SifException::conflict('FINAL no-payment acknowledgement differs');
            return;
        }
        // Unpaid originals with an invoice require independent fiscal
        // rectification as well; no automatic fiscal decision here.
        if(($decision['economic_action']??null)!==($paid===0?'NO_PAYMENT':'KEEP')
            ||($decision['fiscal_action']??null)!=='RECTIFICATION_COMPLETED'
            ||($decision['paid']??null)!==$paid||($decision['keep']??null)!==$paid
            ||($decision['refund']??null)!==0||($decision['hold']??null)!==0||($decision['skip']??null)!==false
            ||($decision['tutor_hash']??null)!==$p['tutor_hash']
            ||($paid===0?($decision['obligation_disposition']??null)!=='UNCHANGED'
                :(array_key_exists('obligation_disposition',$decision)||array_key_exists('protected_cents',$decision)))
            ||!array_key_exists('reservation_id',$result)||$result['reservation_id']!==null
            ||($result['refund_confirmed']??null)!==false
            ||TransitionalCourseTerms::cents((string)($result['remaining_enrollment_funds']??''))!==$paid
            ||!EnrollmentCancellationReservation::traceMatches($db,$uc006,$decision,$result))
            throw SifException::conflict('FINAL UC006 full-release audit differs');
        if($checkCurrent){
            $snapshots=new EnrollmentCancellationSnapshotService($db,new \Prisma\Sif\Repository\InvoiceReadRepository(),
                new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new UuidGenerator()));
            if(!EnrollmentCancellationReservation::current($db,$uc006,$snapshots->resolve((int)$uc006['ENROLLMENT_ID'])))
                throw SifException::conflict('FINAL preserved funds or fiscal evidence changed; reconcile before notice');
        }
    }

    /** Queue FINAL X only after UC006 persisted economics and academic ACK.
     * Both UC012 outbox and UC006 communication completion commit together. */
    public function queueCancellation(int $id,string $ticket,string $request,array $actor): array
    {
        return $this->scope($id,function()use($id,$ticket,$request,$actor):array{
            $this->begin($id);
            [$r,$uc006,$event,$p,$result,$case]=$this->cancellationAcknowledgement($id,$ticket,$request,$actor['actor_id']);
            $repo=new EnrollmentCancellationCaseRepository(new UuidGenerator());
            $bundle=$this->notifications->enqueueFinalBundle($this->sif,$case,$event);
            $communication=['status'=>'UC012_FINAL_QUEUED','uuid_event'=>$event['UUID_EVENT'],
                'destinations'=>array_map(static fn(array $n)=>$n['uuid_notification'],$bundle)];
            if($uc006['STATE']==='ACADEMIC_APPLIED') $repo->markCommunicationQueued($this->sif,$request,$communication);
            elseif(($result['communication']??null)!==$communication) {
                // MySQL JSON order is not stable; compare canonical objects.
                if(!EnrollmentCancellationPreviewService::sameSnapshot($result['communication']??null,$communication))
                    throw SifException::conflict('FINAL UC006 communication differs on replay');
            }
            $done=$repo->complete($this->sif,$request);
            if($done['STATE']!=='COMPLETED') throw SifException::conflict('FINAL UC006 communication not completed');
            $this->web->rollBack();$this->sif->commit();
            return ['ok'=>true,'source_id'=>(string)$id,'request_id'=>$request,'state'=>'COMPLETED','communication'=>$communication];
        });
    }

    /** Identical post-ACK validation for queue and the #2219 delivery adapter. */
    private function cancellationAcknowledgement(int $id,string $ticket,string $request,string $actorId): array
    {
        $r=$this->source($id,true);
        $uc006=$this->cancellationCase($id,$request,$actorId);
        $event=self::requireCancellationBinding($this->sif,$uc006);
        $p=json_decode($event['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
        $result=json_decode((string)$uc006['RESULT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $decision=json_decode((string)$uc006['DECISION_JSON'],true,16,JSON_THROW_ON_ERROR);
        self::assertCancellationApplied($this->sif,$uc006,$event);
        $ack=$result['academic']??[];
        if(!in_array($uc006['STATE'],['ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED'],true)
            ||($p['web_hash']??null)!==$ticket
            ||empty($ack['uuid_academic_event'])||!in_array($ack['legacy_status']??null,['CANCELLED','ALREADY_CANCELLED'],true)
            ||!in_array($ack['moodle_status']??null,['REVOKED','NOT_ENROLLED'],true)
            ||($ack['recipient_hash']??null)!==$p['recipient_hash']||$r['state']!=='X'
            ||$r['QUI_BAIXA']!==$actorId||$p['academic_hash']!==self::academicHash($r)||$r['PERENNE']!==$p['perennial']
            ||$p['paid_amount']!==(string)$r['PAGAMENT']||$p['total_due']!==(string)$r['A_PAGAR']
            ||!hash_equals($p['expected_reason_hash'],hash('sha256',(string)$r['MOTIU_BAIXA']))
            ||!hash_equals($p['expected_paynotes_hash'],hash('sha256',(string)$r['pag_observacions'])))
            throw SifException::conflict('FINAL UC006 academic/economic acknowledgement differs');
        // Exact shared UC006 marker, including the FINAL-only access scope.
        $identity=[];
        foreach(['ID','ANY','MES','CURS','Grup','usuari','CORREU'] as $field) $identity[$field]=$r[$field];
        $notes='Reclamació final de pagament (UC012).';
        if(($decision['mode']??null)==='INTRA_2008'){
            // Use the canonical, hash-bound operator intent. The actual
            // agreement stays private in WEB, never goes into SIF or mail.
            $jobs=self::query($this->web,'SELECT actor,request_id,input_hash,source_hash,decision_json FROM intra_course_cancellation_2008
                WHERE enrollment_id=? AND request_id=? LIMIT 2 FOR UPDATE',[$id,$request])->fetchAll(PDO::FETCH_ASSOC);
            if(count($jobs)!==1||$jobs[0]['actor']!==$actorId||$jobs[0]['input_hash']!==$decision['input_hash']
                ||$jobs[0]['source_hash']!==$decision['source_hash'])
                throw SifException::conflict('FINAL approved WEB intent unavailable');
            $intent=json_decode($jobs[0]['decision_json'],true,16,JSON_THROW_ON_ERROR);
            if(!EnrollmentCancellationWebApproval::matchesIntentDigest($intent,$jobs[0]['input_hash'])
                ||($intent['final_ticket']??null)!==$ticket||!self::validFinalIntent($intent))
                throw SifException::conflict('FINAL approved WEB intent differs');
            $notes=$intent['notes'];
        }
        $identity['notes']=$notes;
        $identity['original_idpag']=(int)$r['IDPAG'];$identity['final_claim']=true;
        $marker='[SIF_UC006:'.self::hash([$request,$actorId,'Baixa no aprovat i no pagat',$identity]).':10]';
        $suffix=' '.$marker."\nObservacions de baixa: ".$notes;
        if(substr_count((string)$r['OBSERVACIONS'],$marker)!==1||!str_ends_with((string)$r['OBSERVACIONS'],$suffix)
            ||!hash_equals($p['original_observations_hash'],hash('sha256',substr((string)$r['OBSERVACIONS'],0,-strlen($suffix)))))
            throw SifException::conflict('FINAL UC006 WEB trace differs');
        $block=self::query($this->sif,"SELECT REASON_CODE FROM payment_link_source_block
            WHERE SOURCE_TYPE='CURS' AND SOURCE_ID=? AND IDPAG=? LIMIT 2 FOR UPDATE",[(string)$id,$p['idpag']])->fetchAll(PDO::FETCH_COLUMN);
        if($block!==['WITHDRAWAL']) throw SifException::conflict('FINAL original PAY block missing');
        if(self::query($this->sif,"SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG=? AND STATUS IN ('PENDING','REVIEW') LIMIT 1 FOR UPDATE",[$p['idpag']])->fetchColumn()!==false)
            throw SifException::conflict('FINAL late or in-flight payment requires reconciliation');
        $payer=$this->payerProof($id,$r,TransitionalCourseTerms::cents($p['pending_amount']));
        if($payer['payer_type']!==$p['payer_type']||$payer['payer_key_hash']!==$p['payer_key_hash']
            ||$payer['recipient_hash']!==$p['recipient_hash']||$payer['payer_proof_hash']!==$p['payer_proof_hash'])
            throw SifException::conflict('FINAL payer changed after UC006 acknowledgement');
        if($p['tutor_hash']!==null&&!hash_equals($p['tutor_hash'],$this->tutorHash($r))) throw SifException::conflict('FINAL tutor changed');
        $case=$this->cases->findByUuid($this->sif,$event['UUID_CASE'],true);
        if(!$case||$case['STATE']!=='OPEN'||$case['PAYER_KEY_HASH']!==$p['payer_key_hash']||$case['PAYER_TYPE']!=='INDIVIDUAL')
            throw SifException::conflict('FINAL UC012 case differs');
        // A prior ordinary cancellation message is a reconciliation
        // conflict, never silently replaced or sent in addition.
        $ordinary=self::query($this->sif,"SELECT COUNT(*) FROM notification_outbox WHERE
            IDEMPOTENCY_KEY=? OR IDEMPOTENCY_KEY LIKE ?",['NOTIFY|ENROLLMENT_CANCELLATION|'.$request,'NOTIFY|ENROLLMENT_CANCELLATION|'.$request.'|%'])->fetchColumn();
        if((int)$ordinary!==0) throw SifException::conflict('FINAL ordinary cancellation communication already exists');
        return [$r,$uc006,$event,$p,$result,$case];
    }

    /** Do not use the generic reminder source: FINAL X is a committed
     * UC006 academic outcome, not an active-enrollment reminder.
     * Hold the existing source locks through claim/transport settlement,
     * but release the SIF transaction before the canonical delivery owner
     * starts its own. No email, tariff, or recipient comes from HTTP. */
    public function withFinalDelivery(int $id,string $uuid,PDO $intra,\Closure $deliver): array
    {
        if(!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$uuid))
            throw SifException::validation('Invalid FINAL notification UUID');
        return $this->scope($id,function()use($id,$uuid,$intra,$deliver):array {
            $this->begin($id);
            $event=$this->prior($id);
            if(!$event) throw SifException::notFound('FINAL event unavailable');
            $p=json_decode($event['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
            if(($p['target']??null)==='M') return $this->approvedDelivery($id,$uuid,$event,$intra,$deliver);
            if(($p['target']??null)!=='X') throw SifException::conflict('FINAL journal unavailable');
            $native=($p['specialist_owner']??null)==='PACK';
            if($native){
                [$r,$p,$case]=$this->specialistPackAcknowledgement($id,$event);
            }else{
                [$r,$uc006,$event,$p,$result,$case]=$this->cancellationAcknowledgement(
                    $id,(string)$p['web_hash'],(string)$p['uc006_request_id'],$event['ACTOR_ID']);
                if($uc006['STATE']!=='COMPLETED'||($result['communication']['status']??null)!=='UC012_FINAL_QUEUED'
                    ||($result['communication']['uuid_event']??null)!==$event['UUID_EVENT'])
                    throw SifException::conflict('FINAL UC006 communication not committed');
            }
            $rows=self::query($this->sif,'SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION=? LIMIT 2 FOR UPDATE',[$uuid])->fetchAll(PDO::FETCH_ASSOC);
            if(count($rows)!==1) throw SifException::notFound('FINAL outbox unavailable');
            $row=$rows[0];
            $destination=$this->notifications->assertFinalEnvelope($row,$case,$event);
            if(!$native&&($result['communication']['destinations'][$destination]??null)!==$uuid)
                throw SifException::conflict('FINAL notification not bound to UC006');
            // If already accepted, only reconcile the durable receipts; no
            // live tariff/contact rendering can cause a second delivery.
            if($row['STATUS']!=='PENDING'){
                $this->sif->rollBack();
                return $deliver($row,$event,$destination,null);
            }
            if($event['RESULT']!=='REQUESTED'||$intra===$this->web||$intra===$this->sif||$intra->inTransaction()
                ||self::query($intra,'SELECT DATABASE()')->fetchColumn()!=='intra_dev')
                throw SifException::conflict('FINAL delivery evidence unavailable');
            $student=self::query($this->web,'SELECT NOM,COGNOMS FROM inscripcions WHERE ID=? LIMIT 2 FOR UPDATE',[$id])->fetchAll(PDO::FETCH_ASSOC);
            $course=self::query($this->web,'SELECT NOM_CURS,HORES FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2 FOR UPDATE',
                [$r['ANY'],$r['MES'],$r['CURS']])->fetchAll(PDO::FETCH_ASSOC);
            if(count($student)!==1||count($course)!==1)
                throw SifException::conflict('FINAL mail source ambiguous');
            $email=strtolower(trim((string)$r['CORREU']));
            if(!hash_equals($p['recipient_hash'],hash('sha256',$email)))
                throw SifException::conflict('FINAL student recipient changed');
            $tutor=$p['tutor_hash']===null?null:$this->tutorContact($r);
            $fee=null;
            if(TransitionalCourseTerms::cents($p['paid_amount'])===0&&in_array($destination,['PRIMARY','RESGUARD'],true)){
                // Same effective params query as __getParamsBD in Intranet.php.
                $fees=self::query($intra,'SELECT VALOR FROM params WHERE PARAM=? AND TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
                    AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2',['despeses-gestio',(string)$course[0]['HORES']])->fetchAll(PDO::FETCH_COLUMN);
                if(count($fees)!==1) throw SifException::conflict('FINAL original management tariff ambiguous');
                TransitionalCourseTerms::cents((string)$fees[0]);
                $fee=(string)$fees[0];
            }
            $facts=['student'=>$student[0],'email'=>$email,'course'=>$course[0]['NOM_CURS'],
                'end'=>$r['DATAF'],'group'=>$r['Grup'],'tutor'=>$tutor,'fee'=>$fee,'paid'=>$p['paid_amount'],
                'archive'=>DebtClaimNotificationService::FINAL_ARCHIVE,'occurred_at'=>$event['OCCURRED_AT']];
            $this->sif->rollBack();
            return $deliver($row,$event,$destination,$facts);
        });
    }

    /** Already queued approved cases; no new academic or economic action.
     * Only the frozen current CURS invitation or existing GRUP ROTATED
     * invitation is transportable. Tutor messages do not need a bearer. */
    private function approvedDelivery(int $id,string $uuid,array $event,PDO $intra,\Closure $deliver): array
    {
        $r=$this->source($id);
        $p=self::payload($event);
        $case=$this->cases->findByUuid($this->sif,$event['UUID_CASE'],true);
        if(!$case||$case['STATE']!=='OPEN'||!in_array($event['RESULT'],['REQUESTED','APPLIED'],true)
            ||$r['state']!=='M'||substr_count((string)$r['OBSERVACIONS'],'[SIF_UC012_FINAL:'.$event['UUID_EVENT'].']')!==1
            ||$r['QUI_BAIXA']!==$event['ACTOR_ID']||$p['academic_hash']!==self::academicHash($r)
            ||$p['total_due']!==(string)$r['A_PAGAR']||$p['paid_amount']!==(string)$r['PAGAMENT'])
            throw SifException::conflict('FINAL approved acknowledgement differs');
        $rows=self::query($this->sif,'SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION=? LIMIT 2 FOR UPDATE',[$uuid])->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1) throw SifException::notFound('FINAL outbox unavailable');
        $row=$rows[0];$destination=$this->notifications->assertFinalEnvelope($row,$case,$event);
        $proof=$this->approvedProof($id,$r,$p);
        $this->assertApprovedProof($p,$proof);
        foreach($this->payerProof($id,$r,$proof['pending_cents'],$intra) as $field=>$value)
            if($p[$field]!==$value) throw SifException::conflict('FINAL approved payer changed');
        if($row['STATUS']!=='PENDING'){
            $this->sif->rollBack();return $deliver($row,$event,$destination,null);
        }
        if($event['RESULT']!=='REQUESTED') throw SifException::conflict('FINAL approved journal already completed');
        $tutor=null;$responsible=null;$url=null;
        if(in_array($p['payer_type'],['INDIVIDUAL','PACK'],true)&&$p['tutor_hash']!==null){
            $tutor=$this->tutorContact($r);
            if(!hash_equals($p['tutor_hash'],$tutor['hash'])) throw SifException::conflict('FINAL approved tutor changed');
        }
        if($p['payer_type']==='ENTITY'&&(isset($p['group_generation_hash'])||isset($p['pack_generation_hash']))){
            if(!in_array($destination,['PRIMARY','RESGUARD'],true)) throw SifException::conflict('FINAL shared entity destination differs');
            $resolved=$this->sharedEntityRecipient($r,$intra);
            $responsible=$resolved['contact'];
            if(!hash_equals($p['recipient_hash'],$responsible['email_hash'])||!hash_equals($p['payer_proof_hash'],$resolved['authority_hash']))
                throw SifException::conflict('FINAL original shared entity contact changed');
            $url=isset($p['pack_generation_hash'])?$this->assertPackInvitation($p):$this->assertGroupInvitation($p);
        }elseif($p['payer_type']==='GROUP'){
            if(!in_array($destination,['PRIMARY','RESGUARD'],true)) throw SifException::conflict('FINAL group destination differs');
            $responsible=GroupedPaymentAccessIdentity::contact($this->sif,$this->web,['source'=>'GRUP','idpag'=>$p['idpag']],false);
            if(!hash_equals($p['recipient_hash'],$responsible['email_hash'])) throw SifException::conflict('FINAL group responsible changed');
            $url=$this->assertGroupInvitation($p);
            // Minimum data needed by the mail renderer, not payer document IDs.
            $legacy=self::query($this->web,'SELECT NOM,COGNOMS,CORREU FROM respGrups WHERE IDPAG=? LIMIT 2 FOR UPDATE',[$p['idpag']])->fetchAll(PDO::FETCH_ASSOC);
            if(count($legacy)!==1||!hash_equals($p['recipient_hash'],hash('sha256',strtolower(trim((string)$legacy[0]['CORREU'])))))
                throw SifException::conflict('FINAL original group contact changed');
            $responsible=['name'=>trim($legacy[0]['NOM'].' '.$legacy[0]['COGNOMS']),'greeting'=>trim((string)$legacy[0]['NOM']),'email'=>$responsible['email']];
        }elseif(in_array($p['payer_type'],['INDIVIDUAL','PACK'],true)&&in_array($destination,['TUTOR','RESGUARD_TUTOR'],true)){
            if($tutor===null) throw SifException::conflict('FINAL approved tutor not required');
        }elseif(isset($p['pack_generation_hash'])&&in_array($destination,['PRIMARY','RESGUARD'],true)){
            if($r['TIPUS_INSC']!=='P'||$p['payer_type']!=='PACK') throw SifException::conflict('FINAL PACK recipient differs');
            $url=$this->assertPackInvitation($p);
        }elseif(isset($p['link_policy'])&&in_array($destination,['PRIMARY','RESGUARD'],true)){
            $invitation=$this->assertPayableInvitation($id,$r,$p,$proof);
            $url=$invitation['url'];$responsible=$invitation['responsible'];
            if($p['payer_type']==='ENTITY'){
                if($intra===$this->web||$intra===$this->sif||$intra->inTransaction()
                    ||self::query($intra,'SELECT DATABASE()')->fetchColumn()!=='intra_dev')
                    throw SifException::conflict('FINAL original entity directory unavailable');
                // Exact buscarRespEntitatByCIF / FinalDebtClaimReader predicate:
                // the effective directory recipient must still be the same
                // as the independently authorized PAY contact.
                $legacy=self::query($intra,'SELECT NOM,COGNOMS,CORREU FROM entitats e JOIN entitats_resp r ON r.ID_RESP=e.ID_RESP
                    WHERE CIF=? AND DATAI<=CURRENT_TIMESTAMP AND (DATAF>=CURRENT_TIMESTAMP OR DATAF IS NULL) LIMIT 2',
                    [trim((string)$r['ENTITAT'])])->fetchAll(PDO::FETCH_ASSOC);
                if(count($legacy)!==1||!hash_equals($p['recipient_hash'],hash('sha256',strtolower(trim((string)$legacy[0]['CORREU'])))))
                    throw SifException::conflict('FINAL original entity contact changed');
                $responsible=['name'=>trim($legacy[0]['NOM'].' '.$legacy[0]['COGNOMS']),
                    'greeting'=>trim((string)$legacy[0]['NOM']),'email'=>$responsible['email']];
            }
        }else throw SifException::conflict('FINAL original individual or entity debt-link authorization required');
        $student=self::query($this->web,'SELECT NOM,COGNOMS FROM inscripcions WHERE ID=? LIMIT 2 FOR UPDATE',[$id])->fetchAll(PDO::FETCH_ASSOC);
        $course=self::query($this->web,'SELECT NOM_CURS FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2 FOR UPDATE',
            [$r['ANY'],$r['MES'],$r['CURS']])->fetchAll(PDO::FETCH_ASSOC);
        if(count($student)!==1||count($course)!==1) throw SifException::conflict('FINAL approved message source ambiguous');
        $facts=['target'=>'M','payer_type'=>$p['payer_type'],'idpag'=>$p['idpag'],'student'=>$student[0],'email'=>strtolower(trim((string)$r['CORREU'])),
            'course'=>$course[0]['NOM_CURS'],'end'=>$r['DATAF'],'group'=>$r['Grup'],'tutor'=>$tutor,
            'responsible'=>$responsible,'url'=>$url,'payment_scope'=>DebtClaimDefaulterSharedScope::source($r['TIPUS_INSC']),'archive'=>DebtClaimNotificationService::FINAL_ARCHIVE,'occurred_at'=>$event['OCCURRED_AT']];
        $this->sif->rollBack();
        return $deliver($row,$event,$destination,$facts);
    }

    /** The outbox bundle is created only after the campus acknowledgement.
     * Once any envelope exists, recover via its delivery journal, not by
     * re-running the academic workflow. A partial/corrupt bundle is review. */
    private function assertAcademicNotQueued(array $event): void
    {
        $key='NOTIFY|UC012|'.$event['UUID_EVENT'];
        $existing=self::query($this->sif,'SELECT UUID_NOTIFICATION FROM notification_outbox
            WHERE IDEMPOTENCY_KEY IN (?,?,?,?) LIMIT 1 FOR UPDATE',
            [$key,$key.'|RESGUARD',$key.'|TUTOR',$key.'|RESGUARD_TUTOR'])->fetchColumn();
        if($existing!==false) throw SifException::conflict('FINAL already queued; reconcile delivery');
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
                $this->assertAcademicNotQueued($event);
                $p=self::payload($event);
                if($r['TIPUS_INSC']==='G'&&!isset($p['group_generation_hash']))
                    throw SifException::conflict('FINAL historical group generation requires reconciliation');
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
            'reason_code','policy_version','extension_active','uuid_factura','payer_type','payer_key_hash','idpag','target','web_hash','economic_hash','recipient_hash','payer_proof_hash','academic_hash','tutor_hash'];
        if(!is_array($p)) throw SifException::conflict('FINAL invalid journal');
        if(array_key_exists('link_policy',$p)||array_key_exists('invitation_hash',$p)){
            if(($p['link_policy']??null)!=='KEEP_CURRENT_PAYABLE'||!in_array($p['payer_type']??null,['INDIVIDUAL','ENTITY'],true)
                ||!preg_match('/^[a-f0-9]{64}$/D',$p['invitation_hash']??''))
                throw SifException::conflict('FINAL invitation journal differs');
            $keys[]='link_policy';$keys[]='invitation_hash';
        }
        if(array_key_exists('group_invitation_hash',$p)){
            if(($p['payer_type']??null)!=='GROUP'||!preg_match('/^[a-f0-9]{64}$/D',$p['group_invitation_hash']??''))
                throw SifException::conflict('FINAL group invitation journal differs');
            $keys[]='group_invitation_hash';
        }
        if(array_key_exists('group_generation_hash',$p)){
            if(!in_array($p['payer_type']??null,['GROUP','ENTITY'],true)||!preg_match('/^[a-f0-9]{64}$/D',$p['group_generation_hash']??'')
                ||array_key_exists('group_invitation_hash',$p)||array_key_exists('link_policy',$p))
                throw SifException::conflict('FINAL group generation journal differs');
            $keys[]='group_generation_hash';
        }
        if(array_key_exists('pack_generation_hash',$p)){
            if(!in_array($p['payer_type']??null,['PACK','ENTITY'],true)||!preg_match('/^[a-f0-9]{64}$/D',$p['pack_generation_hash']??'')
                ||array_key_exists('link_policy',$p)||array_key_exists('group_invitation_hash',$p)||array_key_exists('group_generation_hash',$p))
                throw SifException::conflict('FINAL PACK invitation journal differs');
            $keys[]='pack_generation_hash';
        }
        $ordered=[];
        foreach($keys as $key) {
            if(!is_array($p)||!array_key_exists($key,$p)) throw SifException::conflict('FINAL journal has another contract');
            $ordered[$key]=$p[$key];
        }
        $p=$ordered;
        if($p['payer_type']==='ENTITY'&&$p['tutor_hash']!==null) throw SifException::conflict('FINAL entity tutor not applicable');
        if($p['target']!=='M') throw SifException::conflict('FINAL journal belongs to UC006');
        return $p;
    }

    public function execute(int $id,string $ticket,array $actor): array
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$ticket)) throw SifException::validation('Invalid FINAL ticket');
        if (!Cur010ProjectionScope::requested())
            return $this->executeOwned($id,$ticket,$actor,static function():void {});
        // FINAL is an independent academic writer. Obtain the edition scope
        // before its existing OTP/group/member locks, including all shared members.
        $before=$this->finalEditionMembers($id);
        return Cur010ProjectionScope::run($this->sif,$this->web,$before['ids'],
            function(\Closure $editionCheckpoint)use($id,$ticket,$actor,$before):array{
                $checkpoint=function()use($id,$before,$editionCheckpoint):void{
                    $editionCheckpoint();
                    if ($this->finalEditionMembers($id)!==$before)
                        throw SifException::conflict('FINAL edition family changed; recover original request');
                };
                return $this->executeOwned($id,$ticket,$actor,$checkpoint);
            },false);
    }

    private function finalEditionMembers(int $id):array
    {
        $tail=$this->web->inTransaction()?' FOR SHARE':'';
        $rows=self::query($this->web,'SELECT ID,IDPAG,TIPUS_INSC FROM inscripcions WHERE ID=? LIMIT 2'.$tail,[$id])->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || (string)$rows[0]['ID']!==(string)$id
            || (int)$rows[0]['IDPAG']<1 || (string)(int)$rows[0]['IDPAG']!==(string)$rows[0]['IDPAG'])
            throw SifException::conflict('FINAL edition family unavailable');
        $ids=[$id];
        if (in_array($rows[0]['TIPUS_INSC'],['G','P'],true)) {
            $ids=array_map('intval',self::query($this->web,'SELECT ID FROM inscripcions WHERE IDPAG=? ORDER BY ID LIMIT 2001'.$tail,[$rows[0]['IDPAG']])->fetchAll(PDO::FETCH_COLUMN));
            if (!$ids || count($ids)>2000 || !in_array($id,$ids,true))
                throw SifException::conflict('FINAL edition family unavailable');
        }
        return ['identity'=>$rows[0],'ids'=>$ids];
    }

    private function executeOwned(int $id,string $ticket,array $actor,\Closure $editionCheckpoint):array
    {
        return $this->scope($id,function()use($id,$ticket,$actor,$editionCheckpoint):array{
            $editionCheckpoint();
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
            $this->assertAcademicNotQueued($event);
            $p=self::payload($event);
            $case=$this->cases->findByUuid($this->sif,$event['UUID_CASE'],true);
            if($case===null||$case['STATE']!=='OPEN'||$case['PAYER_KEY_HASH']!==$p['payer_key_hash']||$case['PAYER_TYPE']!==$p['payer_type']
                ||($case['UUID_FACTURA']!==null&&$case['UUID_FACTURA']!==$p['uuid_factura'])) throw SifException::conflict('FINAL case not open or identity changed');
            if($event['RESULT']!=='REQUESTED'||$event['ACTOR_ID']!==$actor['actor_id']||!hash_equals(self::hash($p),$ticket))
                throw SifException::conflict('FINAL confirmation does not match pending journal');
            $marker='[SIF_UC012_FINAL:'.$event['UUID_EVENT'].']';
            if($r['state']==='1'){
                $freshEvidence=$this->evidence($id,$r);
                if(!hash_equals(self::hash($freshEvidence),$ticket))
                    throw SifException::conflict('FINAL evidence changed after preparation');
                $engine=self::query($this->web,"SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'")->fetchColumn();
                if($engine!=='InnoDB') throw SifException::conflict('FINAL WEB writer not transactional');
                $reason='Deutor';
                $append=static fn($old)=>((string)$old===''?'':$old.'. ').$reason;
                $editionCheckpoint();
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
            if(isset($p['pack_generation_hash'])){
                if($r['TIPUS_INSC']!=='P') throw SifException::conflict('FINAL PACK scope changed');
                $proof=$this->packEvidence($id,$r);
                $this->assertApprovedProof($p,$proof);
                foreach($this->payerProof($id,$r,$proof['pending_cents']) as $field=>$value)
                    if($p[$field]!==$value) throw SifException::conflict('FINAL PACK payer changed before commit');
                $this->assertPackInvitation($p);
            }elseif(isset($p['link_policy'])){
                $this->assertPayableInvitation($id,$r,$p,$this->approvedProof($id,$r,$p));
            }elseif(isset($p['group_generation_hash'])||$p['payer_type']==='GROUP'){
                if($r['TIPUS_INSC']!=='G') throw SifException::conflict('FINAL group scope changed');
                $proof=$this->groupEvidence($id,$r);
                if($p['economic_hash']!==$proof['fingerprint']||$p['pending_amount']!==$proof['amount'])
                    throw SifException::conflict('FINAL group changed before commit');
                foreach($this->payerProof($id,$r,$proof['pending_cents']) as $field=>$value)
                    if($p[$field]!==$value) throw SifException::conflict('FINAL group payer changed before commit');
                $this->assertGroupInvitation($p);
            }
            $editionCheckpoint();
            if (!$this->web->commit()) throw SifException::unavailable('FINAL WEB commit uncertain');
            if (!$this->sif->commit()) throw SifException::unavailable('FINAL SIF commit uncertain');
            $editionCheckpoint();
            // The canonical blocker demands a committed DATA_BAIXA. Retain
            // named CURS/OTP locks across the commits and use the same service.
            // M retains the original payable invitation, unlike an actual X
            // withdrawal. Existing old journals with an explicit block are
            // reconciled, never unblocked or silently converted to this mode.
            if($p['payer_type']!=='GROUP'&&!isset($p['link_policy'])&&!isset($p['pack_generation_hash'])&&!isset($p['group_generation_hash'])){
            $block=(new PaymentLinkSourceBlockService())->block($this->sif,$this->web,[
                'source_type'=>'CURS','source_id'=>(string)$id,'idpag'=>$p['idpag'],
                'reason_code'=>'WITHDRAWAL','actor_id'=>$actor['actor_id']]);
            if(($block['blocked']??null)!==true) throw SifException::conflict('FINAL original link not blocked');
            }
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
            if(!in_array($event['RESULT'],['REQUESTED','APPLIED'],true)||$event['ACTOR_ID']!==$actor['actor_id']||!hash_equals(self::hash($p),$ticket)
                ||$r['state']!=='M'||substr_count((string)$r['OBSERVACIONS'],$marker)!==1
                ||$r['QUI_BAIXA']!==$actor['actor_id']||$p['academic_hash']!==self::academicHash($r)
                ||$p['total_due']!==(string)$r['A_PAGAR']||$p['paid_amount']!==(string)$r['PAGAMENT'])
                throw SifException::conflict('FINAL academic acknowledgement differs');
            $proof=$this->approvedProof($id,$r,$p);
            $this->assertApprovedProof($p,$proof);
            if(isset($p['pack_generation_hash'])) $this->assertPackInvitation($p);
            elseif(isset($p['link_policy'])) $this->assertPayableInvitation($id,$r,$p,$proof);
            elseif((isset($p['group_generation_hash'])||$p['payer_type']==='GROUP')&&$event['RESULT']==='REQUESTED') $this->assertGroupInvitation($p);
            $payer=$this->payerProof($id,$r,$proof['pending_cents']);
            foreach($payer as $key=>$value) if($p[$key]!==$value) throw SifException::conflict('FINAL payer changed before communication');
            if(in_array($p['payer_type'],['ENTITY','GROUP'],true)!==($moodle===['applicable'=>false])) throw SifException::conflict('FINAL campus scope differs');
            $case=$this->cases->findByUuid($this->sif,$event['UUID_CASE'],true);
            if($case===null||$case['STATE']!=='OPEN'||$case['PAYER_KEY_HASH']!==$p['payer_key_hash']||$case['PAYER_TYPE']!==$p['payer_type']||($case['UUID_FACTURA']!==null&&$case['UUID_FACTURA']!==$p['uuid_factura'])) throw SifException::conflict('FINAL case not open');
            if($p['tutor_hash']!==null&&(!in_array($p['payer_type'],['INDIVIDUAL','PACK'],true)||!hash_equals($p['tutor_hash'],$this->tutorHash($r))))
                throw SifException::conflict('FINAL tutor changed before communication');
            if($event['RESULT']==='APPLIED'){
                $this->web->rollBack();$this->sif->rollBack();
                $done=$this->notifications->reconcileFinalDelivery($this->sif,$this->cases,$event['UUID_EVENT']);
                return ['ok'=>true,'source_id'=>(string)$id,'status'=>$done['status'],'uuid_event'=>$event['UUID_EVENT'],
                    'notification_status'=>$done['destinations']['PRIMARY']??null,'notification_bundle'=>$done['destinations']];
            }
            $bundle=$this->notifications->enqueueFinalBundle($this->sif,$case,$event);
            $this->web->rollBack();
            $this->sif->commit();
            $statuses=array_map(static fn(array $n)=>$n['status'],$bundle);
            // Recover a fully accepted bundle without a new mail claim.
            // #2219 can invoke the same reconciler after its last receipt.
            $result='COMMUNICATION_PENDING';
            if(count(array_filter($statuses,static fn(string $s)=>$s==='SENT'))===count($statuses)){
                $reconciled=$this->notifications->reconcileFinalDelivery($this->sif,$this->cases,$event['UUID_EVENT']);
                if(($reconciled['status']??null)==='APPLIED') $result='APPLIED';
            }
            return ['ok'=>true,'source_id'=>(string)$id,'status'=>$result,
                'uuid_event'=>$event['UUID_EVENT'],'notification_status'=>$bundle['PRIMARY']['status']??null,
                'notification_bundle'=>$statuses];
        });
    }

}
