<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;

/** Read the original FAC044 reservation and its immutable UC006 decision.
 * This adapter never creates, releases, consumes or reallocates a lot.
 * The existing FAC044 receiver remains responsible for live funds, ownership,
 * protection, settlement ACK, ACL and the atomic origin-link note. */
final class NativeCourseCancellationReservation
{
    private static function require(bool $valid):void
    {if (!$valid) throw new \DomainException('CUR010 original reservation requires independent review');}

    private static function number(mixed $value):int
    {
        self::require((is_int($value)||is_string($value))
            && preg_match('/^(0|[1-9][0-9]{0,11})$/D',(string)$value)===1);
        return (int)$value;
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if (!$q || !$q->execute($args)) throw new \RuntimeException('CUR010 original reservation unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function read(PDO $db,array $committed,string $event,string $edition,int $enrollment,string $actor):array
    {
        self::require($db->inTransaction());
        $uuid=$committed['result']['reservation_id']??null;
        self::require(CourseReceiptOwnershipJournal::uuid($uuid));
        $rows=self::rows($db,'SELECT c.* FROM pending_refund_case c JOIN pending_refund_access a ON a.case_id=c.case_id
            WHERE c.case_id=? AND a.actor_id=? AND a.can_manage=1 AND a.can_decide=1 FOR UPDATE',[$uuid,$actor]);
        self::require(count($rows)===1);
        $lots=self::rows($db,'SELECT enrollment_id,lot_uuid,reserved_cents FROM pending_refund_lot
            WHERE case_id=? ORDER BY lot_uuid LIMIT 201 FOR UPDATE',[$uuid]);
        $initial=self::rows($db,'SELECT version,actor_id,action_name FROM pending_refund_event
            WHERE case_id=? AND version=1 FOR UPDATE',[$uuid]);
        $links=self::rows($db,"SELECT version,actor_id,allocation_json FROM pending_refund_event
            WHERE case_id=? AND action_name='note'
            AND JSON_UNQUOTE(JSON_EXTRACT(allocation_json,'$.schema'))='FAC044_CANCELLATION_LINK_V1'
            LIMIT 2 FOR UPDATE",[$uuid]);
        $settlements=self::rows($db,'SELECT registration_id FROM pending_refund_settlement
            WHERE case_id=? ORDER BY registration_id LIMIT 101 FOR UPDATE',[$uuid]);
        $splits=self::rows($db,"SELECT version,actor_id,action_name,reason,allocation_json FROM pending_refund_event
            WHERE case_id=? AND action_name='split' LIMIT 2 FOR UPDATE",[$uuid]);
        self::require(count($splits)<=1 && count($lots)<=200 && count($initial)===1 && count($links)<=1 && count($settlements)<=100);
        return self::build($committed,$event,$edition,$enrollment,$actor,$rows[0],$lots,$initial[0],
            $links[0]??null,array_column($settlements,'registration_id'),$splits[0]??null);
    }

    /** Pure adapter: caller must have locked the original case and verified
     * the original operational/academic trace. Never accepts browser fields. */
    public static function build(array $committed,string $event,string $edition,int $enrollment,string $actor,
        array $row,array $lots,array $initial,?array $link,array $settlements,?array $split=null):array
    {
        $case=$committed['case']??[];$decision=$committed['decision']??[];$result=$committed['result']??[];
        $uuid=$result['reservation_id']??null;
        $choice=$decision['economic_action']??null;
        $date=$case['COMPLETED_AT']??null;
        self::require(CourseReceiptOwnershipJournal::uuid($uuid) && ($case['UUID_CASE']??null)===$uuid
            && ($row['case_id']??null)===$uuid && ($row['origin_key']??null)===hash('sha256','BAIXA:'.$enrollment.':'.$uuid,true)
            && ($decision['mode']??null)==='INTRA_2008' && ($committed['individual_notice_excluded']??null)===true
            && ($result['refund_confirmed']??null)===false && ($decision['skip']??null)===true
            && in_array($choice,['REVIEW','REFUND_TOTAL','REFUND_PARTIAL'],true)
            && in_array($decision['fiscal_action']??null,['NO_FISCAL_EFFECT','RECTIFICATION_COMPLETED'],true)
            && is_string($date) && preg_match('/^([0-9]{4}-[0-9]{2}-[0-9]{2}) [0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?$/D',$date,$m)===1
            && self::number($initial['version']??null)===1 && ($initial['actor_id']??null)===$actor
            && ($initial['action_name']??null)===($choice==='REVIEW'?'decision':'authorized'));
        CourseCancellationPendingDecision::childRequest($committed,$event,$edition,$enrollment,$actor);
        $paid=self::number($decision['paid']??null);$keep=self::number($decision['keep']??null);
        $requested=self::number($row['requested_cents']??null);$confirmed=self::number($row['confirmed_cents']??null);
        $reserved=self::number($row['reserved_cents']??null);
        $refund=self::number($decision['refund']??null);$hold=self::number($decision['hold']??null);
        self::require($reserved>0 && $requested===$refund+$hold && $requested+$keep===$paid
            && ($split!==null || $confirmed+$reserved===$requested) && ($choice==='REVIEW'?$hold===$paid&&$refund===0&&$keep===0:
            $hold===0&&($choice==='REFUND_TOTAL'?$keep===0:$keep>0))
            && ($confirmed===0?$settlements===[]:$settlements!==[]));
        $parts=[];$raw=[];
        foreach ($lots as $lot) {
            $id=$lot['lot_uuid']??null;$n=self::number($lot['reserved_cents']??null);
            self::require(CourseReceiptOwnershipJournal::uuid($id) && !isset($raw[$id])
                && self::number($lot['enrollment_id']??null)===$enrollment);
            $raw[$id]=$n;
            if ($n>0) $parts[$id]=['enrollment_id'=>$enrollment,'cents'=>$n];
        }
        ksort($raw,SORT_STRING);ksort($parts,SORT_STRING);
        self::require(array_sum($raw)===$reserved && $parts!==[]);
        if ($split!==null) {
            $scope=PendingRefundCases::decodeRetentionEvent($uuid,$split);
            $before=$scope['before'];$after=$scope['after'];
            ksort($before,SORT_STRING);ksort($after,SORT_STRING);
            self::require($choice==='REVIEW' && $keep===0 && $scope['action']==='split'
                && $scope['enrollment_id']===$enrollment && $scope['retained_cents']>0
                && array_sum($before)===$requested && array_sum($after)===$confirmed+$reserved
                && $scope['event_version']<=self::number($row['version']??null)
                && hash_equals((string)($decision['parts_hash']??''),hash('sha256',json_encode($before,JSON_THROW_ON_ERROR))));
            foreach ($raw as $id=>$n) self::require(array_key_exists($id,$after) && $n<=$after[$id]);
            if ($confirmed===0) foreach ($after as $id=>$n) self::require(($raw[$id]??0)===$n);
        } else {
            self::require($confirmed!==0 || (!in_array(0,$raw,true)
                && hash_equals((string)($decision['parts_hash']??''),hash('sha256',json_encode($raw,JSON_THROW_ON_ERROR)))));
        }
        $display=json_decode((string)($row['display_json']??''),true,16,JSON_THROW_ON_ERROR);
        $historicalFullHold=$settlements===[]&&$split===null
            && CourseCancellationPendingDecision::historicalFullHold($committed,[
                'display'=>$display,'released_cents'=>$reserved,'reuse'=>[
                    'original_reservation'=>['request_id'=>$case['REQUEST_ID'],'decision_hash'=>$case['DECISION_HASH']]]])
            && ($decision['administrative_reason']??null)==='CURS ANUL·LAT';
        self::require(is_array($display) && ($display['reference']??null)===$case['REQUEST_ID']
            && (($display['origin']??null)==='Baixa' || ($link!==null&&($display['origin']??null)==='Anul·lació de curs'
                &&($display['cancelled_edition']??null)===$edition&&(isset($display['original_tpv_scope'])||$historicalFullHold)))
            && ($display['enrollment_ids']??null)===[$enrollment]);
        $display['reason']=$decision['administrative_reason'];
        $display['origin']='Anul·lació de curs';$display['cancelled_edition']=$edition;
        $display['cancellation_date']=$m[1];$display['fiscal_status']='NOT_REQUIRED';
        unset($display['kept_at_origin_cents'],$display['destination_enrollment_id']);
        $version=self::number($row['version']??null);
        // The second read occurs after the only permitted mutation: a link
        // note increments version once. Recover precisely its original input.
        if ($link!==null) {
            $proof=json_decode((string)($link['allocation_json']??''),true,16,JSON_THROW_ON_ERROR);
            self::require($version>1 && self::number($link['version']??null)===$version
                && ($link['actor_id']??null)===$actor && ($proof['schema']??null)==='FAC044_CANCELLATION_LINK_V1'
                && ($proof['origin']??null)===hash('sha256',CourseCancellationPendingDecision::originKey($edition,$enrollment,$event)));
            --$version;
        }
        $reuse=['case_id'=>$uuid,'baixa_event'=>$uuid,'version'=>$version,
            'original_reservation'=>['request_id'=>$case['REQUEST_ID'],'decision_hash'=>$case['DECISION_HASH']]];
        if ($split!==null) {self::require($scope['event_version']<=$version);$reuse['split_version']=$scope['event_version'];}
        if ($settlements!==[]) $reuse['settlements']=$settlements;
        if ($keep>0) $reuse['retention']=$reuse['original_reservation'];
        $handoff=array_intersect_key($committed,array_flip(['manifest','child_key','baixa_request',
            'baixa_decision_hash','uuid_academic_event']));
        $handoff['approval']=['approved'=>true,'case_id'=>$uuid,'enrollment_id'=>$enrollment,'edition'=>$edition,
            'cancellation_event'=>$event,'cancellation_date'=>$m[1],'released_cents'=>$reserved,'lots'=>$parts,
            'grants'=>[['actor_id'=>$actor,'manage'=>true,'decide'=>true]],'fiscal_status'=>'NOT_REQUIRED',
            'display'=>$display,'reuse'=>$reuse];
        CourseCancellationPendingDecision::committedApproval($handoff,$case,$decision,$result,$enrollment,$actor);
        return $handoff;
    }
}
