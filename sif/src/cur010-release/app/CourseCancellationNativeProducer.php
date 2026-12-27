<?php
declare(strict_types=1);
require_once __DIR__.'/CourseCancellationSpecialistBridge.php';


use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository as Locks;
use Prisma\Sif\Repository\AcademicEconomicStateEventRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Service\CourseCancellationSpecialistLease as Lease;
use Prisma\Sif\Service\CourseCancellationSpecialistFac044 as Receiver;
use Prisma\Sif\Service\PendingRefundCases;
use Prisma\Sif\Service\TransitionalEnrollmentPaymentProjection;
use Prisma\Sif\Domain\UuidGenerator;

/** Private, native producer: immutable approval, actual WEB writer, Moodle
 * withdrawal and canonical academic receipt. No fiscal or refund writes.
 * A WEB commit without the SIF academic receipt is a recoverable phase. */
final class CourseCancellationNativeProducer implements CourseCancellationSpecialistReservationPort
{
    public function __construct(private string $product,private string $actor,private array $roles,private ?Closure $remoteWritable=null,private ?Closure $remoteWithdrawal=null)
    {self::need(in_array($product,CourseCancellationSpecialistBridge::OWNERS,true));}
    public function owner():string {return $this->product;}
    private static function need(bool $ok):void
    {if (!$ok) throw new DomainException('CUR010 native approval or academic evidence requires review',409);}
    private static function json(array $a):string {return json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
    public static function digest(array $a):string {return hash('sha256',self::json($a));}
    private static function q(PDO $db,string $sql,array $args=[]):PDOStatement
    { $q=$db->prepare($sql);if (!$q || !$q->execute($args)) throw new RuntimeException('CUR010 native journal unavailable');return $q; }
    private static function one(PDO $db,string $sql,array $args):?array
    { $r=self::q($db,$sql,$args)->fetchAll(PDO::FETCH_ASSOC);self::need(count($r)<=1);return $r[0]??null; }
    public static function installed(PDO $sif,PDO $web):bool
    {
        try {
            foreach ([[$sif,'cur010_specialist_approval'],[$web,'intra_cur010_specialist_academic']] as [$db,$table]) {
                if (self::q($db,'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table])->fetchColumn()!=='InnoDB') return false;
            }
            return (string)self::q($web,'SELECT cur010_specialist_academic_ready()')->fetchColumn()==='1';
        } catch (Throwable) {return false;}
    }
    private function guard(array $b,Closure $fence):void
    {
        self::need($b['actor']===$this->actor && $b['owner']===$this->product && $fence()===true
            && getenv('SIF_ENV')==='development' && getenv('SIF_PENDING_REFUNDS_DEV')==='1'
            && getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1' && getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1');
        if ($this->remoteWritable!==null) self::need(($this->remoteWritable)()===true);
        else {
            require_once __DIR__.'/PendingRefundInbox.php';
            self::need(PendingRefundInbox::writable($this->actor,$this->roles));
        }
    }
    private static function source(PDO $web,array $b):array
    {
        $r=self::one($web,'SELECT ID,IDPAG,DNI,NOM,COGNOMS,CURS,`ANY`,MES,Grup,usuari,CORREU,
            `INSC CURS` AS state,PERENNE,OBSERVACIONS,GENERAT,QUI_BAIXA,MOTIU_BAIXA
            FROM inscripcions WHERE ID=?'.($web->inTransaction()?' FOR UPDATE':''),[$b['enrollment_id']]);
        self::need($r!==null && in_array($r['state'],['0','X'],true) && !in_array((string)$r['GENERAT'],['1','2'],true)
            && sprintf('%s:%02d:%s',$r['ANY'],(int)$r['MES'],$r['CURS'])===$b['edition_id']);
        return $r;
    }
    private static function identity(array $r):array
    {return array_intersect_key($r,array_flip(['ID','IDPAG','DNI','NOM','COGNOMS','CURS','ANY','MES','Grup','usuari','CORREU','GENERAT']));}
    private static function approval(PDO $sif,array $b):?array
    {
        $r=self::one($sif,'SELECT approval_ref,decision_hash,approval_json FROM cur010_specialist_approval
            WHERE child_key=?'.($sif->inTransaction()?' FOR UPDATE':''),[$b['child_key']]);
        if ($r===null) return null;
        $a=json_decode($r['approval_json'],true,64,JSON_THROW_ON_ERROR);
        self::need(($a['binding']??null)===$b && ($a['approval_ref']??null)===$r['approval_ref']
            && self::digest($a)===$r['decision_hash']);
        return $a+['decision_hash'=>$r['decision_hash']];
    }
    private static function webReceipt(PDO $web,array $b,array $a,array $r):?array
    {
        $j=self::one($web,'SELECT * FROM intra_cur010_specialist_academic WHERE enrollment_id=?'
            .($web->inTransaction()?' FOR UPDATE':''),[$b['enrollment_id']]);
        if ($j===null) {self::need($r['state']==='0' && self::identity($r)===$a['identity']
                && (string)$r['PERENNE']===$a['perennial'] && self::digest([(string)$r['OBSERVACIONS']])===$a['notes_hash']);return null;}
        self::need($j['child_key']===$b['child_key'] && $j['operation_id']===$b['operation_id']
            && $j['edition_id']===$b['edition_id'] && $j['actor']===$b['actor'] && $j['owner']===$b['owner']
            && (int)$j['idpag']===(int)$r['IDPAG'] && $j['approval_ref']===$a['approval_ref']
            && $j['decision_hash']===$a['decision_hash'] && self::identity($r)===$a['identity']
            && $r['state']==='X' && $r['PERENNE']==='X' && $r['QUI_BAIXA']===$b['actor']
            && $r['MOTIU_BAIXA']==='CURS ANUL·LAT'
            && str_ends_with((string)$r['OBSERVACIONS'],' [SIF_CUR010_NATIVE:'.$a['decision_hash'].']')
            && self::digest([substr((string)$r['OBSERVACIONS'],0,-strlen(' [SIF_CUR010_NATIVE:'.$a['decision_hash'].']'))])===$a['notes_hash']);
        return $j;
    }
    private static function academic(PDO $sif,array $b,array $a):?array
    {
        $j=self::one($sif,"SELECT UUID_EVENT,ACTION,RESULT,ACTOR_ID,ENROLLMENT_KEY,ACADEMIC_STATE_AFTER,
            ACCESS_STATE_AFTER,ECONOMIC_STATE_SNAPSHOT,METADATA_JSON FROM academic_economic_state_event
            WHERE CORRELATION_ID=? AND ACTION='CANCELLATION_APPLIED'".($sif->inTransaction()?' FOR UPDATE':''),
            ['CANCELLATION|'.$b['baixa_request']]);
        if ($j===null) return null;
        $m=json_decode($j['METADATA_JSON'],true,32,JSON_THROW_ON_ERROR);
        self::need($j['RESULT']==='SUCCEEDED' && $j['ACTOR_ID']===$b['actor'] && $j['ENROLLMENT_KEY']===(string)$b['enrollment_id']
            && $j['ACADEMIC_STATE_AFTER']==='CANCELLED' && in_array($j['ACCESS_STATE_AFTER'],['REVOKED','NOT_APPLICABLE'],true)
            && $j['ECONOMIC_STATE_SNAPSHOT']==='CANCELLATION_RESOLVED' && ($m['decision_hash']??null)===$a['decision_hash']
            && ($m['approval_ref']??null)===$a['approval_ref'] && ($m['binding']??null)===$b
            && in_array($m['academic']['moodle_status']??null,['REVOKED','NOT_ENROLLED','NOT_APPLICABLE'],true)
            && (new NotificationOutboxRepository(new UuidGenerator()))->findByIdempotencyKey($sif,'NOTIFY|ENROLLMENT_CANCELLATION|'.$b['baixa_request'])===null);
        return ['uuid_academic_event'=>$j['UUID_EVENT'],'academic'=>$m['academic']];
    }
    private static function root(PDO $sif,array $b):void
    {
        $repo=new Roots();$r=$repo->child($sif,$b['event_uuid'],$b['edition_id'],$b['enrollment_id'],$b['actor']);
        self::need($r['manifest']['digest']===$b['manifest_digest'] && $r['child_key']===$b['child_key'] && $r['baixa_request']===$b['baixa_request']);
    }
    /** After FAC044's exact original ACK, amounts may change through a later
     * authorized decision. Before ACK, every cent must match the approval. */
    public static function sameCommercialScope(array $frozen,array $current,bool $acknowledged):bool
    {
        if (!$acknowledged) return $frozen===$current;
        foreach (array_keys($frozen['members']) as $id) unset($frozen['members'][$id]['payment_cents']);
        foreach (array_keys($current['members']) as $id) unset($current['members'][$id]['payment_cents']);
        return $frozen===$current;
    }
    private static function originalAck(PDO $sif,array $b,array $a,array $j):?array
    {
        self::need(!$sif->inTransaction() && $sif->beginTransaction());
        try {
            (new Locks())->lockInscription($sif,$b['enrollment_id']);
            $repo=new Roots();
            $root=$repo->child($sif,$b['event_uuid'],$b['edition_id'],$b['enrollment_id'],$b['actor']);
            self::need($root['manifest']['digest']===$b['manifest_digest'] && $root['child_key']===$b['child_key']
                && $root['baixa_request']===$b['baixa_request']);
            $ack=$repo->childAck($sif,$root);
            if ($ack!==null) {
                $p=$ack['proof'];
                self::need(($p['specialist_owner']??null)===$b['owner'] && isset($p['specialist_cases'])
                    && $p['baixa_decision_hash']===$a['decision_hash'] && $p['uuid_academic_event']===$j['uuid_academic_event']);
            }
            return $ack;
        } finally {self::need($sif->rollBack());}
    }
    public function read(PDO $sif,PDO $web,array $b,Closure $fence):array
    {
        $this->guard($b,$fence);
        $scope=Lease::load($web,$b);$r=self::source($web,$b);
        $a=self::approval($sif,$b);
        // ACK state may have independently consumed FAC044 reserves. Never
        // re-approve or recalculate an already acknowledged child.
        if ($a===null) {
            self::need($r['state']==='0');Lease::assertIdlePay($sif,$scope);
            // ECONOMIC_READY identifies the original authorized root, not
            // an economic receipt. The step seals actual evidence under the
            // entire commercial lease before it can become ACADEMIC_READY.
            $n=['phase'=>'ECONOMIC_READY','approval_ref'=>$b['event_uuid'],'decision_hash'=>self::digest([$b,$scope,'PENDING_DECISION'])];
        } else {
            $w=self::webReceipt($web,$b,$a,$r);$j=self::academic($sif,$b,$a);
            self::need($j===null || $w!==null);
            $ack=$j===null?null:self::originalAck($sif,$b,$a,$j);
            self::need(self::sameCommercialScope($a['scope'],$scope,$ack!==null));
            if ($ack===null) Lease::assertIdlePay($sif,$scope);
            $n=['phase'=>$j===null?'ACADEMIC_READY':'FAC044_READY','approval_ref'=>$a['approval_ref'],
                'decision_hash'=>$a['decision_hash'],'economic_ref'=>$a['approval_ref'],'academic_web_committed'=>$w!==null];
            if ($j!==null) $n+=$j+['individual_notice_excluded'=>true,'economic_snapshot_confirmed'=>true,
                'recipient_money_scope'=>'THIRD_PARTY_REVIEW','paid_cents'=>null,'payment_method_label'=>''];
            if ($ack!==null) {
                $n['phase']='ACKNOWLEDGED';$n['fac044_evidence_ref']=$ack['uuid'];
                $n['case_id']=$ack['proof']['case_id'];$n['released_cents']=$ack['proof']['released_cents'];
            }
        }
        self::need($fence()===true);
        return ['binding'=>$b,'pay_verified'=>true,'proof_hash'=>self::digest([$b,$n])]+$n;
    }
    private static function locked(PDO $sif,PDO $web,array $scope):void
    {
        self::need(!$sif->inTransaction()&&!$web->inTransaction()&&$sif->beginTransaction()&&$web->beginTransaction());
        foreach (array_keys($scope['members']) as $id) (new Locks())->lockInscription($sif,$id);
    }
    private static function cleanup(PDO $sif,PDO $web):void
    {if ($web->inTransaction()) $web->rollBack();if ($sif->inTransaction()) $sif->rollBack();}
    public function step(PDO $sif,PDO $web,array $b,string $phase,string $proofHash,Closure $fence):void
    {
        $n=$this->read($sif,$web,$b,$fence);
        self::need($n['phase']===$phase && $n['proof_hash']===$proofHash && in_array($phase,['ECONOMIC_READY','ACADEMIC_READY'],true));
        $scope=Lease::load($web,$b);
        try {
            self::locked($sif,$web,$scope);self::root($sif,$b);self::need($fence()===true);
            Lease::assertIdlePay($sif,$scope);
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,array_keys($scope['members']));
            $r=self::source($web,$b);$a=self::approval($sif,$b);
            self::need((new PendingRefundCases($sif))->reservations($b['enrollment_id'])===[]);
            if ($phase==='ECONOMIC_READY') {
                self::need($a===null && $r['state']==='0' && !preg_match('/\[SIF_(?:UC006:|CUR010_NATIVE:|USOC_CANCELLATION_)/i',(string)$r['OBSERVACIONS']));
                $plan=Receiver::nativePlan($sif,$web,$b,$scope,$r);
                $a=['binding'=>$b,'scope'=>$scope,'approval_ref'=>(new UuidGenerator())->generate(),
                    'identity'=>self::identity($r),'perennial'=>(string)$r['PERENNE'],'notes_hash'=>self::digest([(string)$r['OBSERVACIONS']]),
                    'actor_name'=>$b['actor'],'policy'=>'PENDING_DECISION','protected_cents'=>0]+$plan;
                self::q($sif,'INSERT INTO cur010_specialist_approval(child_key,approval_ref,decision_hash,approval_json)
                    VALUES (?,?,?,?)',[$b['child_key'],$a['approval_ref'],self::digest($a),self::json($a)]);
                self::need($web->rollBack() && $fence()===true && $sif->commit());return;
            }
            self::need($a!==null && $a['scope']===$scope);
            $plan=Receiver::nativePlan($sif,$web,$b,$scope,$r);
            self::need($plan===array_intersect_key($a,$plan));
            $w=self::webReceipt($web,$b,$a,$r);
            if ($a['perennial']==='1') {
                self::need(trim((string)$r['usuari'])!=='');
                // A shared perennial Moodle right must not be removed from
                // another still-entitled enrollment. Do not guess its owner.
                self::need(self::q($web,"SELECT ID FROM inscripcions WHERE usuari=? AND CURS=? AND PERENNE='1' AND ID<>? LIMIT 1 FOR SHARE",
                    [$r['usuari'],$r['CURS'],$r['ID']])->fetchColumn()===false);
                if ($this->remoteWithdrawal!==null) {
                    $withdraw=fn(string $course,string $user):array=>($this->remoteWithdrawal)($b,$course,$user);
                } else {
                    require_once __DIR__.'/EnrollmentCancellationRuntime.php';
                    $withdraw=EnrollmentCancellationRuntime::withdrawal($web);
                }
            }
            if ($w===null) {
                self::q($web,'INSERT INTO intra_cur010_specialist_academic
                    (enrollment_id,child_key,operation_id,edition_id,idpag,owner,actor,approval_ref,decision_hash)
                    VALUES (?,?,?,?,?,?,?,?,?)',[$b['enrollment_id'],$b['child_key'],$b['operation_id'],$b['edition_id'],
                    $scope['idpag'],$b['owner'],$b['actor'],$a['approval_ref'],$a['decision_hash']]);
                $q=self::q($web,"UPDATE inscripcions SET `INSC CURS`='X',PERENNE='X',DATA_BAIXA=UTC_TIMESTAMP(),
                    QUI_BAIXA=?,MOTIU_BAIXA='CURS ANUL·LAT',OBSERVACIONS=CONCAT(COALESCE(OBSERVACIONS,''),?)
                    WHERE ID=? AND IDPAG=? AND `INSC CURS`='0'",[$b['actor'],' [SIF_CUR010_NATIVE:'.$a['decision_hash'].']',$b['enrollment_id'],$scope['idpag']]);
                self::need($q->rowCount()===1 && self::webReceipt($web,$b,$a,self::source($web,$b))!==null);
            }
            self::need($fence()===true && $web->commit());
            // Only the original perennial access is applicable to a pending
            // enrollment; the existing two-campus writer handles actual removal.
            $moodle='NOT_APPLICABLE';
            if ($a['perennial']==='1') {
                $m=$withdraw((string)$r['CURS'],(string)$r['usuari']);
                self::need(array_keys($m)===['current','previous'] && array_diff($m,['WITHDRAWN','ABSENT'])===[]);
                $moodle=in_array('WITHDRAWN',$m,true)?'REVOKED':'NOT_ENROLLED';
            }
            self::need($fence()===true && self::academic($sif,$b,$a)===null
                && self::webReceipt($web,$b,$a,self::source($web,$b))!==null);
            $academic=['legacy_status'=>$w===null?'CANCELLED':'ALREADY_CANCELLED','moodle_status'=>$moodle,
                'recipient_hash'=>hash('sha256',strtolower(trim((string)$r['CORREU'])))];
            (new AcademicEconomicStateEventRepository(new UuidGenerator()))->append($sif,[
                'enrollment_key'=>(string)$b['enrollment_id'],'action'=>'CANCELLATION_APPLIED','result'=>'SUCCEEDED',
                'academic_state_before'=>'NOT_ENROLLED','academic_state_after'=>'CANCELLED',
                'access_state_before'=>$a['perennial']==='1'?'ACTIVE_OR_UNKNOWN':'NOT_APPLICABLE',
                'access_state_after'=>$moodle==='NOT_APPLICABLE'?'NOT_APPLICABLE':'REVOKED',
                'economic_state_snapshot'=>'CANCELLATION_RESOLVED','economic_snapshot'=>['policy'=>'PENDING_DECISION','decision_hash'=>$a['decision_hash']],
                'rule_version'=>'CUR010_NATIVE_V1','actor_type'=>'INTERNAL_USER','actor_id'=>$b['actor'],
                'correlation_id'=>'CANCELLATION|'.$b['baixa_request'],'reason_code'=>'COURSE_CANCELLED',
                'occurred_at'=>gmdate('Y-m-d H:i:s'),'metadata'=>['binding'=>$b,'approval_ref'=>$a['approval_ref'],
                    'decision_hash'=>$a['decision_hash'],'academic'=>$academic]]);
            self::need(self::academic($sif,$b,$a)!==null && $fence()===true && $sif->commit());
        } finally {self::cleanup($sif,$web);}
    }
    public function readReservationApproval(PDO $sif,PDO $web,array $b,array $native,Closure $fence):array
    {
        $this->guard($b,$fence);self::need($sif->inTransaction()&&$web->inTransaction());
        $a=self::approval($sif,$b);self::need($a!==null && $a['decision_hash']===$native['decision_hash']);
        $r=self::source($web,$b);$j=self::academic($sif,$b,$a);
        self::need($j!==null && self::webReceipt($web,$b,$a,$r)!==null && Lease::load($web,$b)===$a['scope']);
        return array_intersect_key($a,array_flip(['binding','policy','decision_hash','approval_ref','protected_cents','actor_name','partitions','receipt_proofs']))
            +['approved'=>true,'economic_ref'=>$a['approval_ref'],'uuid_academic_event'=>$j['uuid_academic_event']];
    }
}
