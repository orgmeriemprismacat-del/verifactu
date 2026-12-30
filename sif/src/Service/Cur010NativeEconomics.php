<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use PDOStatement;
use Closure;
use DomainException;
use RuntimeException;
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository as Locks;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;
use Prisma\Sif\Repository\AcademicEconomicStateEventRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\GiftRedemptionEvidenceReader;
use Prisma\Sif\Service\CourseCancellationSpecialistLease as Lease;
use Prisma\Sif\Service\CourseCancellationSpecialistFac044 as Receiver;
use Prisma\Sif\Domain\UuidGenerator;

/** The native economic approval and FAC044 receipt owner. WEB writes and
 * Moodle stay in INTRA under the externally verified commercial lease. */
final class Cur010NativeEconomics
{
    public function __construct(private string $product,private string $actor)
    {self::need(in_array($product,['PACK','GRUP','USOC','REGAL'],true),'CUR010_CHILD_BINDING_UNVERIFIED');}
    public function owner():string {return $this->product;}
    private static function need(bool $ok,string $reason='CUR010_NATIVE_STEP_REVIEW'):void
    {if (!$ok) throw new DomainException($reason,409);}
    private static function json(array $a):string {return json_encode($a,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
    public static function digest(array $a):string {return hash('sha256',self::json($a));}
    private static function q(PDO $db,string $sql,array $args=[]):PDOStatement
    { $q=$db->prepare($sql);if (!$q || !$q->execute($args)) throw new RuntimeException('CUR010_NATIVE_JOURNAL_UNAVAILABLE',503);return $q; }
    private static function one(PDO $db,string $sql,array $args):?array
    { $r=self::q($db,$sql,$args)->fetchAll(PDO::FETCH_ASSOC);if (count($r)>1) throw new RuntimeException('CUR010_NATIVE_JOURNAL_UNAVAILABLE',503);return $r[0]??null; }
    public static function installed(PDO $sif,PDO $web):bool
    {
        try {
            foreach ([[$sif,'cur010_specialist_approval'],[$web,'intra_cur010_specialist_academic']] as [$db,$table]) {
                if (self::q($db,'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table])->fetchColumn()!=='InnoDB') return false;
            }
            return Cur010PhpAdmissionReadiness::runtimeReady($web);
        } catch (\Throwable) {return false;}
    }
    private function guard(array $b,Closure $fence):void
    {
        self::need($b['actor']===$this->actor && $b['owner']===$this->product,'CUR010_CHILD_BINDING_UNVERIFIED');
        self::need($fence()===true,'CUR010_SPECIALIST_LEASE_LOST');
        self::need(getenv('SIF_ENV')==='development' && getenv('SIF_PENDING_REFUNDS_DEV')==='1'
            && getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1' && getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1','CUR010_SPECIALIST_EXECUTOR_UNAVAILABLE');
    }
    private static function source(PDO $web,array $b):array
    {
        $r=self::one($web,'SELECT ID,IDPAG,DNI,NOM,COGNOMS,CURS,`ANY`,MES,Grup,usuari,CORREU,
            `INSC CURS` AS state,PERENNE,OBSERVACIONS,GENERAT,QUI_BAIXA,MOTIU_BAIXA
            FROM inscripcions WHERE ID=?'.($web->inTransaction()?' FOR UPDATE':''),[$b['enrollment_id']]);
        self::need($r!==null && in_array($r['state'],['0','X'],true) && !in_array((string)$r['GENERAT'],['1','2'],true)
            && sprintf('%s:%02d:%s',$r['ANY'],(int)$r['MES'],$r['CURS'])===$b['edition_id'],'CUR010_NATIVE_SOURCE_REVIEW');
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
        $a=self::restoreApproval($a,$b,$r['approval_ref'],$r['decision_hash']);
        self::need($a!==null,'CUR010_NATIVE_APPROVAL_REVIEW');
        return $a+['decision_hash'=>$r['decision_hash']];
    }
    /** Restore the original writer serialization after a JSON column has
     * reordered object keys. Never replace a decision hash or change values,
     * scalar types, membership, list order or money. The stored SHA must match. */
    public static function restoreApproval(mixed $raw,array $b,string $ref,string $hash):?array
    {
        if (!is_array($raw) || ($raw['approval_ref']??null)!==$ref
            || !EnrollmentCancellationPreviewService::sameSnapshot($raw['binding']??null,$b)) return null;
        if ($raw['binding']===$b && self::digest($raw)===$hash) return $raw;
        $order=static function(mixed $v,array $keys):array {
            if (!is_array($v)||count($v)!==count($keys)||array_diff($keys,array_keys($v))!==[])
                throw new DomainException('CUR010_NATIVE_APPROVAL_REVIEW',409);
            $out=[];foreach ($keys as $k) $out[$k]=$v[$k];return $out;
        };
        try {
            $a=$order($raw,['binding','scope','approval_ref','identity','perennial','notes_hash','actor_name','policy','protected_cents','partitions','receipt_proofs']);
            $a['binding']=$b;
            $a['scope']=$order($a['scope'],['owner','enrollment_id','idpag','edition','editions','members','gift_id','gift_binding_hash']);
            if (!is_array($a['scope']['members'])||!is_array($a['partitions'])||!is_array($a['receipt_proofs'])) return null;
            ksort($a['scope']['members'],SORT_NUMERIC);
            foreach ($a['scope']['members'] as &$member)
                $member=$order($member,['id','edition','idpag','type','discount','usoc_model','price_cents','payment_cents']);
            unset($member);
            $a['identity']=$order($a['identity'],['ID','IDPAG','DNI','NOM','COGNOMS','CURS','ANY','MES','Grup','usuari','CORREU','GENERAT']);
            ksort($a['partitions'],SORT_STRING);
            foreach ($a['partitions'] as &$part) {
                $part=$order($part,['lots','invoice_ids','display','grants']);
                if (!is_array($part['lots'])||!is_array($part['grants'])||!array_is_list($part['grants'])) return null;
                ksort($part['lots'],SORT_STRING);
                $part['display']=$order($part['display'],['student','dni','course','course_code','enrollment_ids']);
                foreach ($part['grants'] as &$grant) $grant=$order($grant,['actor_id','manage','decide']);
                unset($grant);
            }
            unset($part);
            ksort($a['receipt_proofs'],SORT_STRING);
            foreach ($a['receipt_proofs'] as &$proof) $proof=$order($proof,['owner_key','certificate_fingerprint']);
            unset($proof);
            return EnrollmentCancellationPreviewService::sameSnapshot($raw,$a)&&self::digest($a)===$hash ? $a : null;
        } catch (DomainException) {return null;}
    }
    private static function webReceipt(PDO $web,array $b,array $a,array $r):?array
    {
        $j=self::one($web,'SELECT * FROM intra_cur010_specialist_academic WHERE enrollment_id=?'
            .($web->inTransaction()?' FOR UPDATE':''),[$b['enrollment_id']]);
        if ($j===null) {self::need($r['state']==='0' && self::identity($r)===$a['identity']
                && (string)$r['PERENNE']===$a['perennial'] && self::digest([(string)$r['OBSERVACIONS']])===$a['notes_hash'],'CUR010_NATIVE_ACADEMIC_REVIEW');return null;}
        self::need($j['child_key']===$b['child_key'] && $j['operation_id']===$b['operation_id']
            && $j['edition_id']===$b['edition_id'] && $j['actor']===$b['actor'] && $j['owner']===$b['owner']
            && (int)$j['idpag']===(int)$r['IDPAG'] && $j['approval_ref']===$a['approval_ref']
            && $j['decision_hash']===$a['decision_hash'] && self::identity($r)===$a['identity']
            && $r['state']==='X' && $r['PERENNE']==='X' && $r['QUI_BAIXA']===$b['actor']
            && $r['MOTIU_BAIXA']==='CURS ANUL·LAT'
            && str_ends_with((string)$r['OBSERVACIONS'],' [SIF_CUR010_NATIVE:'.$a['decision_hash'].']')
            && self::digest([substr((string)$r['OBSERVACIONS'],0,-strlen(' [SIF_CUR010_NATIVE:'.$a['decision_hash'].']'))])===$a['notes_hash'],'CUR010_NATIVE_ACADEMIC_REVIEW');
        return $j;
    }
    /** MySQL JSON may reorder object keys. Compare exact values and types,
     * then restore the original proof serialization order. */
    public static function academicMetadata(array $m,array $b,array $a):?array
    {
        $academic=$m['academic']??null;
        if (($m['decision_hash']??null)!==$a['decision_hash']||($m['approval_ref']??null)!==$a['approval_ref']
            ||!is_array($m['binding']??null)||!EnrollmentCancellationPreviewService::sameSnapshot($m['binding'],$b)
            ||!is_array($academic)||count($academic)!==3
            ||!in_array($academic['legacy_status']??null,['CANCELLED','ALREADY_CANCELLED'],true)
            ||!in_array($academic['moodle_status']??null,['REVOKED','NOT_ENROLLED','NOT_APPLICABLE'],true)
            ||!is_string($academic['recipient_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$academic['recipient_hash'])) return null;
        return ['legacy_status'=>$academic['legacy_status'],'moodle_status'=>$academic['moodle_status'],'recipient_hash'=>$academic['recipient_hash']];
    }
    private static function academic(PDO $sif,array $b,array $a):?array
    {
        $j=self::one($sif,"SELECT UUID_EVENT,ACTION,RESULT,ACTOR_ID,ENROLLMENT_KEY,ACADEMIC_STATE_AFTER,
            ACCESS_STATE_AFTER,ECONOMIC_STATE_SNAPSHOT,METADATA_JSON FROM academic_economic_state_event
            WHERE CORRELATION_ID=? AND ACTION='CANCELLATION_APPLIED'".($sif->inTransaction()?' FOR UPDATE':''),
            ['CANCELLATION|'.$b['baixa_request']]);
        if ($j===null) return null;
        $m=json_decode($j['METADATA_JSON'],true,32,JSON_THROW_ON_ERROR);
        $academic=self::academicMetadata($m,$b,$a);
        self::need($j['RESULT']==='SUCCEEDED' && $j['ACTOR_ID']===$b['actor'] && $j['ENROLLMENT_KEY']===(string)$b['enrollment_id']
            && $j['ACADEMIC_STATE_AFTER']==='CANCELLED' && in_array($j['ACCESS_STATE_AFTER'],['REVOKED','NOT_APPLICABLE'],true)
            && $j['ECONOMIC_STATE_SNAPSHOT']==='CANCELLATION_RESOLVED' && $academic!==null
            && (new NotificationOutboxRepository(new UuidGenerator()))->findByIdempotencyKey($sif,'NOTIFY|ENROLLMENT_CANCELLATION|'.$b['baixa_request'])===null,'CUR010_NATIVE_ACADEMIC_REVIEW');
        return ['uuid_academic_event'=>$j['UUID_EVENT'],'academic'=>$academic];
    }
    private static function root(PDO $sif,array $b):void
    {
        $repo=new Roots();$r=$repo->child($sif,$b['event_uuid'],$b['edition_id'],$b['enrollment_id'],$b['actor']);
        self::need($r['manifest']['digest']===$b['manifest_digest'] && $r['child_key']===$b['child_key'] && $r['baixa_request']===$b['baixa_request'],'CUR010_CHILD_BINDING_UNVERIFIED');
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
        if ($sif->inTransaction() || !$sif->beginTransaction()) throw new RuntimeException('CUR010_NATIVE_JOURNAL_UNAVAILABLE',503);
        try {
            (new Locks())->lockInscription($sif,$b['enrollment_id']);
            $repo=new Roots();
            $root=$repo->child($sif,$b['event_uuid'],$b['edition_id'],$b['enrollment_id'],$b['actor']);
            self::need($root['manifest']['digest']===$b['manifest_digest'] && $root['child_key']===$b['child_key']
                && $root['baixa_request']===$b['baixa_request'],'CUR010_CHILD_BINDING_UNVERIFIED');
            $ack=$repo->childAck($sif,$root);
            if ($ack!==null) {
                $p=$ack['proof'];
                self::need(($p['specialist_owner']??null)===$b['owner'] && isset($p['specialist_cases'])
                    && $p['baixa_decision_hash']===$a['decision_hash'] && $p['uuid_academic_event']===$j['uuid_academic_event'],'CUR010_NATIVE_ACK_REVIEW');
            }
            return $ack;
        } finally {if (!$sif->rollBack()) throw new RuntimeException('CUR010_NATIVE_JOURNAL_UNAVAILABLE',503);}
    }
    public function read(PDO $sif,PDO $web,array $b,Closure $fence):array
    {
        $this->guard($b,$fence);
        $scope=Lease::load($web,$b);$r=self::source($web,$b);
        $a=self::approval($sif,$b);
        // ACK state may have independently consumed FAC044 reserves. Never
        // re-approve or recalculate an already acknowledged child.
        if ($a===null) {
            self::need($r['state']==='0','CUR010_NATIVE_SOURCE_REVIEW');Lease::assertIdlePay($sif,$scope);
            // ECONOMIC_READY identifies the original authorized root, not
            // an economic receipt. The step seals actual evidence under the
            // entire commercial lease before it can become ACADEMIC_READY.
            $n=['phase'=>'ECONOMIC_READY','approval_ref'=>$b['event_uuid'],'decision_hash'=>self::digest([$b,$scope,'PENDING_DECISION'])];
        } else {
            $w=self::webReceipt($web,$b,$a,$r);$j=self::academic($sif,$b,$a);
            self::need($j===null || $w!==null,'CUR010_NATIVE_ACADEMIC_REVIEW');
            $ack=$j===null?null:self::originalAck($sif,$b,$a,$j);
            self::need(self::sameCommercialScope($a['scope'],$scope,$ack!==null),'CUR010_NATIVE_SCOPE_REVIEW');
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
        self::need($fence()===true,'CUR010_SPECIALIST_LEASE_LOST');
        return ['binding'=>$b,'pay_verified'=>true,'proof_hash'=>self::digest([$b,$n])]+$n;
    }
    private static function locked(PDO $sif,PDO $web,array $scope):void
    {
        self::need(!$sif->inTransaction()&&!$web->inTransaction()&&$sif->beginTransaction()&&$web->beginTransaction());
        foreach (array_keys($scope['members']) as $id) (new Locks())->lockInscription($sif,$id);
    }
    private static function cleanup(PDO $sif,PDO $web):void
    {if ($web->inTransaction()) $web->rollBack();if ($sif->inTransaction()) $sif->rollBack();}
    /** Freeze owner with the original child; never auto-adopt an older root. */
    public static function binding(array $m,array $child):array
    {
        $id=$child['enrollment_id'];$owner=$child['commercial_owner']??null;
        $requests=Roots::childRequests($m);
        if (!isset($requests[$id]) || !in_array($owner,['PACK','GRUP','USOC','REGAL'],true)
            || !in_array($child,$m['children'],true)) throw new DomainException('CUR010 specialist scope unavailable');
        return ['operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],'manifest_digest'=>$m['digest'],
            'edition_id'=>$m['edition_id'],'actor'=>$m['actor'],'enrollment_id'=>$id,'child_key'=>$child['child_key'],
            'baixa_request'=>$requests[$id],'owner'=>$owner];
    }

    private static function ref(mixed $v):bool
    {return is_string($v) && preg_match('/^[A-Za-z0-9._:|-]{1,120}$/D',$v)===1;}
    private static function hash(mixed $v):bool
    {return is_string($v) && preg_match('/^[a-f0-9]{64}$/D',$v)===1;}

    /** A phase is only reported by the registered native owner after its
     * independent evidence read. Unknown history never becomes READY. */
    public static function validateNative(array $binding,array $native):array
    {
        if (($native['binding']??null)!==$binding || !in_array($native['phase']??null,
            [...['ECONOMIC_READY','ACADEMIC_READY','FAC044_READY'],'REVIEW','ACKNOWLEDGED'],true)) throw new DomainException('CUR010_CHILD_BINDING_UNVERIFIED',409);
        $phase=$native['phase'];
        if ($phase==='REVIEW') return ['phase'=>'REVIEW'];
        if (($native['pay_verified']??null)!==true || !self::ref($native['approval_ref']??null)
            || !self::hash($native['decision_hash']??null) || !self::hash($native['proof_hash']??null))
            throw new DomainException('CUR010_NATIVE_APPROVAL_REVIEW',409);
        if ($phase!=='ECONOMIC_READY' && !self::ref($native['economic_ref']??null))
            throw new DomainException('CUR010_NATIVE_APPROVAL_REVIEW',409);
        if (in_array($phase,['FAC044_READY','ACKNOWLEDGED'],true)
            && (!self::ref($native['uuid_academic_event']??null) || ($native['individual_notice_excluded']??null)!==true))
            throw new DomainException('CUR010_NATIVE_ACADEMIC_REVIEW',409);
        return $native;
    }

    private static function webRow(PDO $web,array $b):array
    {
        [$y,$m,$c]=explode(':',$b['edition_id'],3);
        $q=$web->prepare("SELECT i.ID,i.IDPAG,i.TIPUS_INSC,i.TIPUS_DESC,i.USOC_PAYMENT_MODEL,i.GENERAT,i.CORREU,i.OBSERVACIONS,
            i.`INSC CURS` AS state,i.PERENNE,i.QUI_BAIXA,i.MOTIU_BAIXA,
            (SELECT COUNT(*) FROM inscripcions o WHERE o.IDPAG=i.IDPAG) AS members,
            (SELECT COUNT(*) FROM regal g WHERE g.USAT=i.ID) AS gifts
            FROM inscripcions i WHERE i.ID=? AND i.`ANY`=? AND i.MES=? AND i.CURS=?"
            .($web->inTransaction()?' FOR SHARE':''));
        $q->execute([$b['enrollment_id'],$y,$m,$c]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || (int)$rows[0]['ID']!==$b['enrollment_id'] || !in_array($rows[0]['state'],['0','X'],true)
            || Lease::load($web,$b)['owner']!==$b['owner']
            || in_array((string)$rows[0]['GENERAT'],['1','2'],true))
            throw new DomainException('CUR010_NATIVE_SOURCE_REVIEW',409);
        return $rows[0];
    }

    /** Existing canonical child ACK, not a provider-selected case or
     * status. Keep a specialist under review if there is no native ACK.
     * This method never creates a ledger entry or normalizes a missing ACK. */
    private static function ack(PDO $sif,array $m,array $b):?array
    {
        if ($sif->inTransaction() || !$sif->beginTransaction()) throw new RuntimeException('CUR010_NATIVE_JOURNAL_UNAVAILABLE',503);
        try {
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($sif,$b['enrollment_id']);
            $repo=new Roots();
            $root=$repo->child($sif,$m['event_uuid'],$m['edition_id'],$b['enrollment_id'],$m['actor']);
            if ($root!==['manifest'=>$m,'child_key'=>$b['child_key'],'baixa_request'=>$b['baixa_request']])
                throw new DomainException('CUR010_CHILD_BINDING_UNVERIFIED',409);
            return $repo->childAck($sif,$root);
        } finally {
            if ($sif->inTransaction() && !$sif->rollBack()) throw new RuntimeException('CUR010_NATIVE_JOURNAL_UNAVAILABLE',503);
        }
    }

    /** Pure terminal adaptation, shared with the existing edition/notice
     * coordinators. Input ACK must originate from the repository above. */
    public static function completed(array $b,array $child,array $native,array $ack,array $row):array
    {
        $n=self::validateNative($b,$native);$p=$ack['proof']??null;$academic=$n['academic']??null;
        $set=isset($p['specialist_cases'])?Roots::specialistCases($b['owner'],$p['specialist_cases']):null;
        if ($set!==null && (($p['specialist_owner']??null)!==$b['owner'] || $set['case_id']!==$p['case_id']
            || $set['released_cents']!==$p['released_cents'] || $set['reservation']!==$p['reservation']))
            throw new DomainException('CUR010_NATIVE_ACK_REVIEW',409);
        if (($child['enrollment_id']??null)!==$b['enrollment_id'] || ($child['child_key']??null)!==$b['child_key']
            || ($child['commercial_owner']??null)!==$b['owner'] || $n['phase']!=='ACKNOWLEDGED' || !is_array($p) || !self::ref($ack['uuid']??null)
            || ($p['event_uuid']??null)!==$b['event_uuid'] || ($p['manifest_digest']??null)!==$b['manifest_digest']
            || ($p['enrollment_id']??null)!==$b['enrollment_id'] || ($p['child_key']??null)!==$b['child_key']
            || ($p['baixa_request']??null)!==$b['baixa_request'] || ($p['baixa_decision_hash']??null)!==$n['decision_hash']
            || ($p['uuid_academic_event']??null)!==$n['uuid_academic_event']
            || ($n['fac044_evidence_ref']??null)!==$ack['uuid'] || !array_key_exists('case_id',$p)
            || ($n['case_id']??null)!==$p['case_id'] || !is_int($p['released_cents']??null) || $p['released_cents']<0
            || ($n['released_cents']??null)!==$p['released_cents'] || ($p['case_id']===null && $p['released_cents']!==0)
            || ($p['case_id']!==null && (!is_string($p['case_id']) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$p['case_id'])))
            || ($p['reservation']??null)!==($set['reservation']??($p['case_id']===null?'NO_CASE_VERIFIED':($p['released_cents']===0?'FISCAL_ONLY':'RESERVED')))
            || ($row['state']??null)!=='X' || ($row['PERENNE']??null)!=='X' || ($row['QUI_BAIXA']??null)!==$b['actor']
            || ($row['MOTIU_BAIXA']??null)!=='CURS ANUL·LAT' || !is_array($academic)
            || !in_array($academic['legacy_status']??null,['CANCELLED','ALREADY_CANCELLED'],true)
            || !in_array($academic['moodle_status']??null,['REVOKED','NOT_ENROLLED','NOT_APPLICABLE'],true)
            || ($academic['recipient_hash']??null)!==hash('sha256',strtolower(trim((string)($row['CORREU']??''))))
            || !in_array($n['recipient_money_scope']??null,['SELF_VERIFIED','THIRD_PARTY_REVIEW'],true)
            || ($n['recipient_money_scope']==='SELF_VERIFIED' && (!self::ref($n['recipient_payment_evidence_ref']??null)
                || !is_int($n['paid_cents']??null) || $n['paid_cents']<0 || !is_string($n['payment_method_label']??null)
                || ($n['paid_cents']>0 && trim($n['payment_method_label'])==='')))
            || ($n['recipient_money_scope']==='THIRD_PARTY_REVIEW' && (!array_key_exists('paid_cents',$n)
                || $n['paid_cents']!==null || ($n['payment_method_label']??null)!==''))
            || ($n['economic_snapshot_confirmed']??null)!==true)
            throw new DomainException('CUR010_NATIVE_ACK_REVIEW',409);
        return $child+($set===null?[]:['reservation_cases'=>$set['cases']])+['specialist_owner'=>$b['owner'],'pay'=>'VERIFIED','handoff'=>'VERIFIED','academic'=>'COMMITTED',
            'reservation'=>$p['reservation'],'reservation_case_id'=>$p['case_id'],'initial_reserved_cents'=>$p['released_cents'],
            'terminal_evidence'=>['individual_notice_excluded'=>true,'baixa_request'=>$b['baixa_request'],
                'baixa_decision_hash'=>$n['decision_hash'],'uuid_academic_event'=>$n['uuid_academic_event'],'fac044_evidence_ref'=>$ack['uuid']],
            'notice_evidence'=>['operation_id'=>$b['operation_id'],'event_uuid'=>$b['event_uuid'],'enrollment_id'=>$b['enrollment_id'],
                'child_key'=>$b['child_key'],'economic_snapshot_confirmed'=>true,'individual_notice_excluded'=>true,
                'paid_cents'=>$n['paid_cents'],'payment_method_label'=>$n['payment_method_label'],
                'recipient_money_scope'=>$n['recipient_money_scope'],
                'academic'=>array_intersect_key($academic,array_flip(['legacy_status','moodle_status','recipient_hash']))]];
    }


    public function facts(PDO $sif,PDO $web,array $m,array $child,Closure $fence,?object $legacyPort=null,?Closure $legacyReadWeb=null):array
    {
        $b=self::binding($m,$child);$port=$legacyPort??$this;
        $check=function()use($b,$fence,$legacyPort):void {
            if ($legacyPort===null) $this->guard($b,$fence);
            else {self::need(getenv('SIF_ENV')==='development','CUR010_SPECIALIST_EXECUTOR_UNAVAILABLE');self::need($fence()===true,'CUR010_SPECIALIST_LEASE_LOST');}
        };
        $check();
        $read=$legacyReadWeb??self::webRow(...);
        $review=$child+['specialist'=>$b['owner'],'pay'=>'UNKNOWN','handoff'=>'UNKNOWN','academic'=>'UNKNOWN','reservation'=>'UNKNOWN'];
        $row=$read($web,$b);
        $n=self::validateNative($b,$port->read($sif,$web,$b,$fence));
        $check();
        $ack=self::ack($sif,$m,$b);
        if (in_array($n['phase'],['FAC044_READY','ACKNOWLEDGED'],true)) {
            if ($row['state']!=='X' || ($row['PERENNE']??null)!=='X' || ($row['QUI_BAIXA']??null)!==$b['actor']
                || ($row['MOTIU_BAIXA']??null)!=='CURS ANUL·LAT')
                throw new DomainException('CUR010_NATIVE_ACADEMIC_REVIEW',409);
            // Each provider must persist the actual native academic event
            // under the original child correlation, not an arbitrary UUID.
            $q=$sif->prepare("SELECT UUID_EVENT FROM academic_economic_state_event WHERE UUID_EVENT=? AND ENROLLMENT_KEY=?
                AND ACTION='CANCELLATION_APPLIED' AND RESULT='SUCCEEDED' AND ACADEMIC_STATE_AFTER='CANCELLED'
                AND ACCESS_STATE_AFTER IN ('REVOKED','NOT_APPLICABLE') AND ECONOMIC_STATE_SNAPSHOT='CANCELLATION_RESOLVED'
                AND ACTOR_TYPE='INTERNAL_USER' AND ACTOR_ID=? AND CORRELATION_ID=?");
            if (!$q || !$q->execute([$n['uuid_academic_event'],(string)$b['enrollment_id'],$b['actor'],'CANCELLATION|'.$b['baixa_request']])) throw new RuntimeException('CUR010_NATIVE_JOURNAL_UNAVAILABLE',503);
            if ($q->fetchAll(PDO::FETCH_COLUMN)!==[$n['uuid_academic_event']]
                || (new NotificationOutboxRepository(new UuidGenerator()))->findByIdempotencyKey(
                    $sif,'NOTIFY|ENROLLMENT_CANCELLATION|'.$b['baixa_request'])!==null)
                throw new DomainException('CUR010_NATIVE_ACADEMIC_REVIEW',409);
        }
        // Native FAC044 commits the child ACK itself. A provider whose
        // economic/academic journals remain FAC044_READY can recover it,
        // but only from the actual canonical receipt, never its response.
        if ($n['phase']==='FAC044_READY' && isset($ack['proof']['specialist_cases'])) {
            $p=$ack['proof'];$n['phase']='ACKNOWLEDGED';$n['fac044_evidence_ref']=$ack['uuid'];
            $n['case_id']=$p['case_id'];$n['released_cents']=$p['released_cents'];
        }
        if ($n['phase']==='ACKNOWLEDGED') {
            if ($ack===null) throw new DomainException('CUR010_NATIVE_ACK_REVIEW',409);
            $facts=self::completed($b,$child,$n,$ack,$row);
            if ($b['owner']==='REGAL' && isset($ack['proof']['specialist_cases'])) {
                $q=self::q($web,'SELECT g.ID,g.USAT,LOWER(SHA2(TRIM(g.CODI),256)) AS code_hash FROM regal g
                    WHERE g.USAT=? ORDER BY g.ID LIMIT 2',[$b['enrollment_id']]);$g=$q->fetchAll(PDO::FETCH_ASSOC);
                if (count($g)!==1 || (int)$g[0]['ID']!==$ack['proof']['gift_id']
                    || hash('sha256',json_encode($g[0],JSON_THROW_ON_ERROR))!==$ack['proof']['gift_binding_hash']
                    || (new GiftRedemptionEvidenceReader())->read($web,$sif,$b['enrollment_id'],$ack['proof']['gift_id'])!==GiftRedemptionEvidenceReader::VERIFIED)
                    throw new DomainException('CUR010_NATIVE_ACK_REVIEW',409);
            }

            if (isset($facts['reservation_cases'])) {
                $facts['case_decisions']=[];
                foreach ($facts['reservation_cases'] as $role=>$case) {
                    if ($case['case_id']===null) continue;
                    $q=self::q($sif,'SELECT c.display_json,c.origin_key,c.state FROM pending_refund_case c
                        JOIN pending_refund_access a ON a.case_id=c.case_id WHERE c.case_id=? AND a.actor_id=?',[$case['case_id'],$b['actor']]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
                    $d=count($rows)===1?json_decode($rows[0]['display_json'],true,16,JSON_THROW_ON_ERROR):null;
                    if (($d['enrollment_ids']??null)!==[$b['enrollment_id']] || ($d['cancelled_edition']??null)!==$b['edition_id']
                        || $rows[0]['origin_key']!==hash('sha256',CourseCancellationSpecialistFac044::originKey($b,$role),true))
                        throw new DomainException('CUR010_NATIVE_ACK_REVIEW',409);
                    $facts['case_decisions'][$role]=in_array($case['kind'],['ENTITLEMENT_REVIEW','FISCAL_REVIEW'],true)
                        ?($rows[0]['state']===$case['kind'])
                        :CourseCancellationOperationSummary::decisionPending($sif,$b['actor'],$b['enrollment_id'],$case['case_id']);
                }
            } elseif ($facts['reservation_case_id']!==null) {
                // Check the actual FAC044 case and its visibility, not a
                // provider's case ID. The original ACK fixes the initial
                // amount even if later independent decisions consume it.
                $q=self::q($sif,'SELECT c.display_json FROM pending_refund_case c JOIN pending_refund_access a ON a.case_id=c.case_id
                    WHERE c.case_id=? AND a.actor_id=?',[$facts['reservation_case_id'],$b['actor']]);$cases=$q->fetchAll(PDO::FETCH_COLUMN);
                $display=count($cases)===1?json_decode((string)$cases[0],true,32,JSON_THROW_ON_ERROR):null;
                if (($display['enrollment_ids']??null)!==[$b['enrollment_id']])
                    throw new DomainException('CUR010_NATIVE_ACK_REVIEW',409);
            }
            if (!isset($facts['reservation_cases']) && $facts['reservation']==='RESERVED') $facts['decision_pending']=CourseCancellationOperationSummary::decisionPending(
                $sif,$b['actor'],$b['enrollment_id'],$facts['reservation_case_id']);
            if ($read($web,$b)!==$row) throw new DomainException('CUR010_NATIVE_SOURCE_REVIEW',409);
            $check();return $facts;
        }
        // Once ACK exists, anything other than verified readback is review.
        // Never start academic/economic effects during finalizer reads.
        if ($web->inTransaction()) throw new RuntimeException('CUR010_NATIVE_JOURNAL_UNAVAILABLE',503);
        if ($ack!==null) throw new DomainException('CUR010_NATIVE_ACK_REVIEW',409);
        if ($n['phase']==='REVIEW') throw new DomainException('CUR010_NATIVE_APPROVAL_REVIEW',409);
        if (($n['phase']==='FAC044_READY' || ($n['phase']==='ACADEMIC_READY' && ($n['academic_web_committed']??false)===true))!==($row['state']==='X'))
            throw new DomainException('CUR010_NATIVE_ACADEMIC_REVIEW',409);
        if ($read($web,$b)!==$row) throw new DomainException('CUR010_NATIVE_SOURCE_REVIEW',409);
        $check();
        return $review+['specialist_phase'=>$n['phase'],'specialist_proof_hash'=>$n['proof_hash']];
    }

    public function approve(PDO $sif,PDO $web,array $b,string $proofHash,Closure $fence):void
    {
        $n=$this->read($sif,$web,$b,$fence);
        self::need($n['phase']==='ECONOMIC_READY'&&$n['proof_hash']===$proofHash);
        $scope=Lease::load($web,$b);
        try {
            self::locked($sif,$web,$scope);self::root($sif,$b);
            self::need($fence()&&Lease::load($web,$b)===$scope);
            Lease::assertIdlePay($sif,$scope);
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,array_keys($scope['members']));
            $r=self::source($web,$b);
            self::need(self::approval($sif,$b)===null&&$r['state']==='0'
                && !preg_match('/\[SIF_(?:UC006:|CUR010_NATIVE:|USOC_CANCELLATION_)/i',(string)$r['OBSERVACIONS'])
                &&(new PendingRefundCases($sif))->reservations($b['enrollment_id'])===[]);
            $plan=Receiver::nativePlan($sif,$web,$b,$scope,$r);
            $a=['binding'=>$b,'scope'=>$scope,'approval_ref'=>(new UuidGenerator())->generate(),
                'identity'=>self::identity($r),'perennial'=>(string)$r['PERENNE'],'notes_hash'=>self::digest([(string)$r['OBSERVACIONS']]),
                'actor_name'=>$b['actor'],'policy'=>'PENDING_DECISION','protected_cents'=>0]+$plan;
            self::q($sif,'INSERT INTO cur010_specialist_approval(child_key,approval_ref,decision_hash,approval_json)
                VALUES (?,?,?,?)',[$b['child_key'],$a['approval_ref'],self::digest($a),self::json($a)]);
            self::need($web->rollBack()&&$fence()&&$sif->commit());
        } finally {self::cleanup($sif,$web);}
    }

    /** Return the existing immutable approval for the local academic writer,
     * after economic evidence and all family locks are checked again. */
    public function academicApproval(PDO $sif,PDO $web,array $b,string $proofHash,Closure $fence):array
    {
        $n=$this->read($sif,$web,$b,$fence);
        self::need($n['phase']==='ACADEMIC_READY'&&$n['proof_hash']===$proofHash);
        $scope=Lease::load($web,$b);
        try {
            self::locked($sif,$web,$scope);self::root($sif,$b);
            $a=self::approval($sif,$b);$r=self::source($web,$b);
            self::need($a!==null&&$a['scope']===$scope&&$fence());
            Lease::assertIdlePay($sif,$scope);
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,array_keys($scope['members']));
            self::need((new PendingRefundCases($sif))->reservations($b['enrollment_id'])===[]);
            $plan=Receiver::nativePlan($sif,$web,$b,$scope,$r);self::need($plan===array_intersect_key($a,$plan));
            self::webReceipt($web,$b,$a,$r);
            return array_intersect_key($a,array_flip(['binding','scope','approval_ref','decision_hash','identity','perennial','notes_hash']));
        } finally {self::cleanup($sif,$web);}
    }

    /** Independent WEB receipt verification. The HMAC-authenticated INTRA
     * owner supplies only the actual Moodle outcome; cannot supply amounts. */
    public function recordAcademic(PDO $sif,PDO $web,array $b,string $decision,array $academic,Closure $fence):void
    {
        $scope=Lease::load($web,$b);
        try {
            self::locked($sif,$web,$scope);self::root($sif,$b);$a=self::approval($sif,$b);$r=self::source($web,$b);
            self::need($a!==null&&$a['decision_hash']===$decision&&$a['scope']===$scope&&$fence()
                &&self::webReceipt($web,$b,$a,$r)!==null&&self::academic($sif,$b,$a)===null);
            Lease::assertIdlePay($sif,$scope);
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,array_keys($scope['members']));
            self::need((new PendingRefundCases($sif))->reservations($b['enrollment_id'])===[]);
            $plan=Receiver::nativePlan($sif,$web,$b,$scope,$r);self::need($plan===array_intersect_key($a,$plan));
            $moodle=$academic['moodle_status']??null;
            self::need(array_keys($academic)===['legacy_status','moodle_status','recipient_hash']
                &&in_array($academic['legacy_status'],['CANCELLED','ALREADY_CANCELLED'],true)
                &&($a['perennial']==='1'?in_array($moodle,['REVOKED','NOT_ENROLLED'],true):$moodle==='NOT_APPLICABLE')
                &&$academic['recipient_hash']===hash('sha256',strtolower(trim((string)$r['CORREU']))));
            (new AcademicEconomicStateEventRepository(new UuidGenerator()))->append($sif,[
                'enrollment_key'=>(string)$b['enrollment_id'],'action'=>'CANCELLATION_APPLIED','result'=>'SUCCEEDED',
                'academic_state_before'=>'NOT_ENROLLED','academic_state_after'=>'CANCELLED',
                'access_state_before'=>$a['perennial']==='1'?'ACTIVE_OR_UNKNOWN':'NOT_APPLICABLE',
                'access_state_after'=>$moodle==='NOT_APPLICABLE'?'NOT_APPLICABLE':'REVOKED',
                'economic_state_snapshot'=>'CANCELLATION_RESOLVED','economic_snapshot'=>['policy'=>'PENDING_DECISION','decision_hash'=>$decision],
                'rule_version'=>'CUR010_NATIVE_V1','actor_type'=>'INTERNAL_USER','actor_id'=>$b['actor'],
                'correlation_id'=>'CANCELLATION|'.$b['baixa_request'],'reason_code'=>'COURSE_CANCELLED',
                'occurred_at'=>gmdate('Y-m-d H:i:s'),'metadata'=>['binding'=>$b,'approval_ref'=>$a['approval_ref'],
                    'decision_hash'=>$decision,'academic'=>$academic]]);
            self::need(self::academic($sif,$b,$a)!==null&&$web->rollBack()&&$fence()&&$sif->commit());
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
