<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetCancellationCommand.php';
require_once __DIR__.'/CourseCancellationSpecialistBridge.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentCancellationCaseRepository;
use Prisma\Sif\Repository\EditionCancellationManifestRepository;
use Prisma\Sif\Service\CourseCancellationPendingDecision;

/** Actual UC006/FAC044 readback for the private batch owner. The supplied
 * PAY fact is still the separate owner's authority BEFORE academics; it
 * cannot invent a committed child, reservation or notification evidence. */
final class CourseCancellationChildFacts
{
    /** Pure projection of the native owner's already validated receipt.
     * Called only after readCommittedChild and WEB journal verification. */
    public static function committed(array $m,array $child,array $verified,?array $ack,array $progress,?string $method):array
    {
        $id=$child['enrollment_id'];$case=$verified['case'];$result=$verified['result'];$academic=$result['academic']??[];
        $request='CANCEL-'.substr(hash('sha256','CUR010:UC006:'.$m['event_uuid'].':'.$child['child_key']),0,32);
        $paid=$progress['intent']['paid']??null;
        $status=['request_id'=>$case['REQUEST_ID'],'enrollment_id'=>(int)$case['ENROLLMENT_ID'],'state'=>$case['STATE'],
            'snapshot'=>json_decode((string)($case['SNAPSHOT_JSON']??''),true,64,JSON_THROW_ON_ERROR),
            'decision'=>$verified['decision'],'result'=>$result,'transitional_acknowledged'=>true];
        if ($verified['manifest']!==$m || $verified['child_key']!==$child['child_key'] || $verified['baixa_request']!==$request
            || $case['STATE']!=='COMPLETED' || $case['ACTOR_ID']!==$m['actor'] || $case['REQUEST_ID']!==$request
            || ($progress['job']['phase']??null)!=='COMPLETE' || ($verified['individual_notice_excluded']??null)!==true
            || ($result['communication']['status']??null)!=='SUPPRESSED'
            || !IntranetCancellationCommand::acknowledged($status,$progress['job'],$progress['row'],$progress['intent'],$m['actor'])
            || !is_int($paid) || $paid<0 || ($verified['uuid_academic_event']??null)!==($academic['uuid_academic_event']??null)
            || !is_string($academic['recipient_hash']??null)
            || !hash_equals($academic['recipient_hash'],hash('sha256',strtolower(trim((string)$progress['row']['CORREU'])))))
            throw new DomainException('CUR010 original committed child differs');
        $facts=$child+['pay'=>'VERIFIED','handoff'=>'VERIFIED','academic'=>'COMMITTED','reservation'=>'UNKNOWN'];
        if ($ack!==null) {
            $p=$ack['proof'];
            if (($p['event_uuid']??null)!==$m['event_uuid'] || ($p['manifest_digest']??null)!==$m['digest']
                || ($p['enrollment_id']??null)!==$id || ($p['child_key']??null)!==$child['child_key']
                || ($p['baixa_request']??null)!==$request || ($p['baixa_decision_hash']??null)!==$verified['baixa_decision_hash']
                || ($p['uuid_academic_event']??null)!==$verified['uuid_academic_event']
                || !is_int($p['released_cents']??null) || $p['released_cents']<0
                || !array_key_exists('case_id',$p)
                || ($p['case_id']===null && $p['released_cents']!==0)
                || ($p['reservation']??null)!==($p['case_id']===null?'NO_CASE_VERIFIED':($p['released_cents']===0?'FISCAL_ONLY':'RESERVED'))
                || (($result['reservation_id']??null)!==null && $p['case_id']!==$result['reservation_id'])
                || !is_string($ack['uuid']??null) || $ack['uuid']==='')
                throw new DomainException('CUR010 FAC044 receipt differs from original UC006');
            $facts['reservation']=$p['reservation'];
            $facts['reservation_case_id']=$p['case_id'];
            $facts['initial_reserved_cents']=$p['released_cents'];
            $facts['terminal_evidence']=['individual_notice_excluded'=>true,'baixa_request'=>$request,
                'baixa_decision_hash'=>$verified['baixa_decision_hash'],'uuid_academic_event'=>$verified['uuid_academic_event'],
                'fac044_evidence_ref'=>$ack['uuid']];
        }
        // A confirmed original amount comes from the immutable WEB intent
        // and UC006 decision, not a balance after V5. Missing positive
        // method evidence holds the notice, never changes the receipt.
        $facts['notice_evidence']=['operation_id'=>$m['operation_id'],'event_uuid'=>$m['event_uuid'],
            'enrollment_id'=>$id,'child_key'=>$child['child_key'],'economic_snapshot_confirmed'=>$paid===0 || ($method!==null && $method!==''),
            'individual_notice_excluded'=>true,'paid_cents'=>$paid,'payment_method_label'=>$paid===0?'':$method,
            'academic'=>array_intersect_key($academic,array_flip(['legacy_status','moodle_status','recipient_hash']))];
        return $facts;
    }

    /** Read actual original journal and SIF facts. Lock FLOW only in a
     * short rollback-only transaction; never retain it across signed calls. */
    public static function read(PDO $sif,PDO $web,array $m,array $external,Closure $fence,Closure $method,?CourseCancellationSpecialistBridge $specialists=null):array
    {
        if (getenv('SIF_ENV')!=='development' || $sif->inTransaction() || $fence()!==true
            || $sif->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION || $web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || $sif->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev' || $web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw new DomainException('CUR010 child reader unavailable');
        $requests=EditionCancellationManifestRepository::childRequests($m);$facts=[];
        foreach ($external['children']??[] as $id=>$row) if (!isset($requests[$id])) throw new DomainException('CUR010 foreign PAY fact');$repo=new EditionCancellationManifestRepository();
        $q=$web->prepare("SELECT ID FROM inscripcions WHERE `ANY`=? AND MES=? AND CURS=? AND `INSC CURS`='0' ORDER BY ID");
        $q->execute([$m['year'],$m['month'],$m['course_code']]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $pending) if (!isset($requests[(int)$pending]))
            throw new DomainException('CUR010 new pending enrollment outside original roster');
        foreach ($m['children'] as $c) {
            $id=$c['enrollment_id'];$request=$requests[$id];
            $frozen=$c['commercial_owner']??null;
            if ($frozen!==null && $frozen!=='ORDINARY') {
                $facts[$id]=in_array($frozen,CourseCancellationSpecialistBridge::OWNERS,true)&&$specialists!==null
                    ?$specialists->facts($sif,$web,$m,$c,$fence)
                    :$c+['specialist'=>$frozen,'pay'=>'UNKNOWN','handoff'=>'UNKNOWN','academic'=>'UNKNOWN','reservation'=>'UNKNOWN'];
                continue;
            }
            $binding=['manifest'=>$m,'child_key'=>$c['child_key'],'baixa_request'=>$request];
            $progress=IntranetCancellationCommand::readBatchProgress($web,$binding,$id,$m['actor']);
            if ($fence()!==true || !$sif->beginTransaction()) throw new DomainException('CUR010 child evidence transaction unavailable');
            $verified=null;$ack=null;$case=null;$blocks=[];
            try {
                $root=$repo->child($sif,$m['event_uuid'],$m['edition_id'],$id,$m['actor']);
                if ($root!==$binding) throw new DomainException('CUR010 child scope differs');
                $cases=new EnrollmentCancellationCaseRepository(new UuidGenerator());
                $cases->lockTransitionalScope($sif,$id,$request);
                $case=$cases->findByRequestId($sif,$request,true);
                $ack=$repo->childAck($sif,$root);
                if ($case!==null && ((int)$case['ENROLLMENT_ID']!==$id || $case['ACTOR_ID']!==$m['actor']
                    || $case['REQUEST_ID']!==$request || $progress['job']===null))
                    throw new DomainException('CUR010 case does not belong to original WEB journal');
                $q=$sif->prepare("SELECT SOURCE_TYPE,REASON_CODE,ACTOR_ID FROM payment_link_source_block
                    WHERE SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=? AND IDPAG=?");
                $q->execute([(string)$id,(int)$progress['row']['IDPAG']]);
                $blocks=$q->fetchAll(PDO::FETCH_ASSOC);
                if (($progress['job']['phase']??null)==='COMPLETE') {
                    $verified=(new CourseCancellationPendingDecision($sif))->readCommittedChild($m['event_uuid'],$m['edition_id'],$id,$m['actor']);
                    // A completed child must have the original durable PAY
                    // revocation by the same actor, not a different block.
                    if ($blocks!==[['SOURCE_TYPE'=>'CURS','REASON_CODE'=>'WITHDRAWAL','ACTOR_ID'=>$m['actor']]])
                        throw new DomainException('CUR010 original PAY revocation unavailable');
                } elseif ($ack!==null) throw new DomainException('CUR010 receipt without completed WEB journal');
            } finally {if ($sif->inTransaction() && !$sif->rollBack()) throw new RuntimeException('CUR010 child read rollback unknown');}
            if ($fence()!==true || IntranetCancellationCommand::readBatchProgress($web,$binding,$id,$m['actor'])!==$progress)
                throw new DomainException('CUR010 child changed during readback');
            if ($verified!==null) {
                $label=$progress['intent']['paid']===0?'':$method($id);
                $facts[$id]=self::committed($m,$c,$verified,$ack,$progress,is_string($label)?$label:null);
                if ($facts[$id]['reservation']==='RESERVED')
                    $facts[$id]['decision_pending']=\Prisma\Sif\Service\CourseCancellationOperationSummary::decisionPending(
                        $sif,$m['actor'],$id,$facts[$id]['reservation_case_id']);
            } else {
                $prior=$external['children'][$id]??null;
                // The existing PAY owner still establishes the continuous
                // pre-academic fence. No positive PAY evidence from X alone.
                $pay=is_array($prior) && ($prior['enrollment_id']??null)===$id && ($prior['child_key']??null)===$c['child_key']
                    && in_array($prior['pay']??null,['VERIFIED','NOT_STARTED','UNKNOWN'],true)?$prior['pay']:'UNKNOWN';
                if ($blocks!==[] && ($progress['row']['state']==='0'
                    || $blocks!==[['SOURCE_TYPE'=>'CURS','REASON_CODE'=>'WITHDRAWAL','ACTOR_ID'=>$m['actor']]]))
                    $pay='UNKNOWN';
                $phase=$progress['job']['phase']??null;
                $handoff=$case===null && ($phase===null || ($phase==='PREPARING' && $progress['source_current']===true))?'NOT_STARTED':
                    ($case!==null && in_array($phase,['READY','REVIEW','APPLYING','ACADEMIC','BLOCKING_PAY','MOODLE_REVIEW'],true)?'VERIFIED':'UNKNOWN');
                $facts[$id]=$c+['pay'=>$pay,'handoff'=>$handoff,'academic'=>$progress['row']['state']==='0'?'NOT_STARTED':'UNKNOWN','reservation'=>'UNKNOWN'];
                if (is_array($prior) && ($prior['enrollment_id']??null)===$id && ($prior['child_key']??null)===$c['child_key']
                    && in_array($prior['specialist']??null,['PACK','GRUP','USOC','REGAL','AMBIGUOUS_COMMERCIAL_OWNER',
                        'SHARED_RECEIPT_REVIEW','CERTIFICATE_REVIEW','UNVERIFIED_COMMERCIAL_OWNER'],true)) {
                    $facts[$id]['specialist']=$prior['specialist'];
                    $facts[$id]['pay']='UNKNOWN';
                }
            }
        }
        if ($fence()!==true) throw new DomainException('CUR010 child reader fence lost');
        return array_replace($external,['roster_verified'=>true,'children'=>$facts]);
    }
}
