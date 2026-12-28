<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Closure;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/** CUR010 ordinary FAC044 receipt under the actual external root + family lease.
 * No WEB writes, private projection-owner config, second route or refund execution. */
final class CourseCancellationOrdinaryFac044
{
    private static function need(bool $ok):void
    {if (!$ok) throw new \DomainException('CUR010_FAC044_EVIDENCE_REVIEW',409);}
    private static function rows(PDO $db,string $sql,array $args):array
    {$q=$db->prepare($sql);if (!$q||!$q->execute($args)) throw new \RuntimeException('CUR010_FAC044_READ_UNAVAILABLE',503);return $q->fetchAll(PDO::FETCH_ASSOC);}

    /** Scope all members of the original IDPAG, including the verified C predecessors.
     * Do not turn a mixed, discarded or shared commercial payer into an individual. */
    public static function scope(array $m,int $id,array $rows):array
    {
        self::need($rows!==[]&&count($rows)<=100);
        $members=[];$editions=[];$pay=null;$target=null;
        foreach ($rows as $r) {
            $member=(int)($r['ID']??0);$p=(int)($r['IDPAG']??0);
            self::need($member>0&&$member<=2147483647&&$p>0&&$p<=2147483647&&!isset($members[$member])
                &&(string)$member===(string)$r['ID']&&(string)$p===(string)$r['IDPAG']&&($pay===null||$p===$pay));
            self::need(preg_match('/^[0-9]{4}$/D',(string)($r['ANY']??''))===1
                &&preg_match('/^(?:0?[1-9]|1[0-2])$/D',(string)($r['MES']??''))===1);
            $e=sprintf('%s:%02d:%s',$r['ANY'],(int)$r['MES'],$r['CURS']);Roots::editionLock($e);
            $pay=$p;$editions[$e]=true;$members[$member]=['id'=>$member,'edition'=>$e,'idpag'=>$p];
            if ($member===$id) {$target=$r;self::need($e===$m['edition_id']);}
        }
        self::need($target!==null&&($target['state']??null)==='X'&&($target['TIPUS_INSC']??null)==='I'
            &&isset($target['TIPUS_DESC'],$target['GENERAT'],$target['gifts'])&&(int)$target['TIPUS_DESC']!==4
            &&trim((string)($target['USOC_PAYMENT_MODEL']??''))===''&&!in_array((string)$target['GENERAT'],['1','2'],true)
            &&(int)$target['gifts']===0&&stripos((string)($target['OBSERVACIONS']??''),'CURS REGAL')===false
            &&(count($rows)===1||LegacyCourseChangeIdentity::accepts($rows,$id,$pay)));
        ksort($members,SORT_NUMERIC);$keys=array_keys($editions);sort($keys,SORT_STRING);
        return ['enrollment_id'=>$id,'idpag'=>$pay,'editions'=>$keys,'members'=>$members,'gift_id'=>null];
    }

    public static function load(PDO $web,array $m,int $id):array
    {
        $lock=$web->inTransaction()?' FOR UPDATE':'';
        $r=self::rows($web,'SELECT IDPAG FROM inscripcions WHERE ID=?'.$lock,[$id]);self::need(count($r)===1);
        $rows=self::rows($web,"SELECT i.ID,i.IDPAG,i.`ANY`,i.MES,i.CURS,i.DNI,i.`INSC CURS` AS state,
            i.TIPUS_INSC,i.TIPUS_DESC,i.USOC_PAYMENT_MODEL,i.GENERAT,i.OBSERVACIONS,i.FACTURA_RELACIONADA,i.PAGAMENT,
            (SELECT COUNT(*) FROM regal g WHERE g.USAT=i.ID) AS gifts
            FROM inscripcions i WHERE i.IDPAG=? ORDER BY i.ID LIMIT 101".$lock,[$r[0]['IDPAG']]);
        return self::scope($m,$id,$rows);
    }

    /** No new monetary authority. Only the exact UC006 dispositions produced
     * by CUR010 (ordinary zero, rectified unpaid, native or historic full hold).
     * Other reservations still need their independent approval, never guessed. */
    public static function handoff(PDO $sif,PDO $web,array $source,array $committed,array $m,int $id):array
    {
        $d=$committed['decision'];$event=$m['event_uuid'];$edition=$m['edition_id'];$actor=$m['actor'];
        if (($d['mode']??null)==='INTRA_2008'&&($d['economic_action']??null)==='NO_PAYMENT') {
            CourseCancellationPendingDecision::assertUnpaidFiscalCurrent($sif,$web,$source,$committed);
            return NativeCourseCancellationProjectionOwner::unpaidFiscalHandoff($committed,$event,$edition,$id,$actor);
        }
        if (!isset($d['mode'])) {
            self::need($source['payment_cents']===0);
            return NativeCourseCancellationProjectionOwner::zeroHandoff($committed,$event,$edition,$id,$actor);
        }
        $h=NativeCourseCancellationReservation::read($sif,$committed,$event,$edition,$id,$actor);
        self::need(CourseCancellationPendingDecision::nativeDirectHandoff($committed,$h['approval'])
            ||CourseCancellationPendingDecision::historicalFullHold($committed,$h['approval']));
        return $h;
    }

    public static function execute(PDO $sif,PDO $web,array $m,int $id,string $name,array $scope,Closure $fence):array
    {
        self::need(getenv('SIF_ENV')==='development'&&getenv('SIF_PENDING_REFUNDS_DEV')==='1'
            &&getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1'&&getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1'
            &&trim($name)!==''&&mb_strlen($name,'UTF-8')<=200&&!$sif->inTransaction()&&!$web->inTransaction()&&$fence()===true);
        $event=$m['event_uuid'];$edition=$m['edition_id'];$actor=$m['actor'];$repo=new Roots();
        try {
            self::need($sif->beginTransaction()&&$web->beginTransaction());
            CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
            // Same order as CUR010 specialist owner: all FLOW locks then WEB rows.
            foreach (array_keys($scope['members']) as $member) (new EnrollmentPaymentFlowLockRepository())->lockInscription($sif,$member);
            self::need(self::load($web,$m,$id)===$scope&&$fence()===true);
            CourseCancellationSpecialistLease::assertIdlePay($sif,$scope);
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,array_keys($scope['members']));
            $ids=array_keys($scope['members']);$markers=implode(',',array_fill(0,count($ids),'?'));
            CrossChannelEnrollmentLease::assertStagedAdmission(self::rows($web,"SELECT source_id,target_id FROM intra_course_change_2007
                WHERE target_id IN ($markers) AND phase IN ('PAID_DESTINATION_STAGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED')",$ids),null);
            $child=$repo->child($sif,$event,$edition,$id,$actor);
            (new EnrollmentCancellationCaseRepository(new UuidGenerator()))->lockTransitionalScope($sif,$id,$child['baixa_request']);
            $source=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id,true);
            self::need($source['state']==='X'&&$source['idpag']===$scope['idpag']);
            self::need(self::rows($sif,"SELECT SOURCE_TYPE,REASON_CODE,ACTOR_ID FROM payment_link_source_block
                WHERE SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=? AND IDPAG=? FOR UPDATE",[(string)$id,$source['idpag']])
                ===[['SOURCE_TYPE'=>'CURS','REASON_CODE'=>'WITHDRAWAL','ACTOR_ID'=>$actor]]);
            $producer=new CourseCancellationPendingDecision($sif);
            $committed=$producer->readCommittedChild($event,$edition,$id,$actor);
            self::need($committed['case']['STATE']==='COMPLETED'&&($committed['individual_notice_excluded']??null)===true);
            $ack=$repo->childAck($sif,$child);$reused=$ack!==null;
            if (!$reused) {
                // The receiver independently rechecks original case, funds,
                // fiscal documents, grants, occupancy and immutable link/ACK.
                // Zero never attests funds; full hold uses its native proof.
                $read=static fn(PDO $s,PDO $w,string $e,string $edition,int $enrollment):array=>
                    self::handoff($s,$w,$source,$producer->readCommittedChild($e,$edition,$enrollment,$actor),$m,$id);
                $expected=[$id=>['idpag'=>$source['idpag'],'before_cents'=>$source['payment_cents']]];
                $case=$producer->executeCommittedChild($web,$event,$edition,$id,$actor,$name,$read,
                    static fn()=>[],static fn()=>false,
                    static fn(PDO $s,PDO $w,array $locked):bool=>$s===$sif&&$w===$web&&$locked===$expected&&$fence()===true);
                $ack=$repo->childAck($sif,$child);
            } else $case=$ack['proof']['case_id']??null;
            self::need($ack!==null&&($ack['proof']['case_id']??null)===$case
                &&($ack['proof']['baixa_decision_hash']??null)===$committed['baixa_decision_hash']
                &&($ack['proof']['uuid_academic_event']??null)===$committed['uuid_academic_event']&&$fence()===true);
            CourseCancellationSpecialistLease::assertIdlePay($sif,$scope);
            self::need($sif->commit()&&!$sif->inTransaction()&&$web->inTransaction()&&$fence()===true);
            return ['recorded'=>true,'idempotency_reused'=>$reused];
        } catch (\DomainException $e) {
            if ($e->getMessage()==='CUR010_FAC044_EVIDENCE_REVIEW') throw $e;
            throw new \DomainException('CUR010_FAC044_EVIDENCE_REVIEW',409,$e);
        } finally {
            if ($web->inTransaction()) $web->rollBack();
            if ($sif->inTransaction()) $sif->rollBack();
        }
    }
}
