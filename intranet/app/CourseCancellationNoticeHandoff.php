<?php
declare(strict_types=1);
require_once __DIR__.'/CourseCancellationBatchPlan.php';

/** Read-only bridge to #2194 previewCommittedCancellation.
 * No enqueue, transport, destination selection or financial authorization.
 * Caller provides trusted facts from the same frozen operation. */
final class CourseCancellationNoticeHandoff
{
    /**
     * Prepare the actual original envelopes for the canonical shared staging
     * owner, only on the NOT_STARTED phase. Bind the caller's trusted
     * snapshot to the frozen economic amount/method and selected alternative
     * labels, not just a boolean asserting that evidence exists.
     * Recovery intentionally returns lookup identity only. No enqueue/send.
     */
    public static function prepare(array $manifest,array $facts,array $snapshot):array
    {
        $handoff=self::describe($manifest,$facts);
        if ($handoff['status']!=='CANDIDATE_PREVIEW') return $handoff;
        if (!is_array($facts['next_dates']??null) || ($snapshot['next_dates']??null)!==$facts['next_dates']
            || !is_array($snapshot['students']??null))
            return ['status'=>'REVIEW_EDITION_SELECTOR','delivery_enabled'=>false,'event'=>null];
        $event=$handoff['event'];
        $students=[];
        foreach ($snapshot['students'] as $row) {
            if (!is_array($row) || !is_string($row['id']??null) || isset($students[$row['id']]))
                throw new DomainException('CUR010_NOTICE_RECIPIENT_REVIEW');
            $students[$row['id']]=$row;
        }
        foreach ($event['children'] as &$child) {
            $id=$child['enrollment_id'];
            $e=$facts['children'][$id]['notice_evidence']??[];
            $row=$students[$id]??[];
            $paid=$e['paid_cents']??null;
            $method=$e['payment_method_label']??null;
            if (!is_int($paid) || $paid<0 || !is_string($method) || ($paid>0 && trim($method)==='')
                || ($row['paid_cents']??null)!==$paid || ($row['payment_method_label']??null)!==$method
                || ($row['payment_enrollment_id']??null)!==(string)$id)
                $child['economic_snapshot_confirmed']=false;
        }
        unset($child);
        require_once __DIR__.'/CourseStatusCommunicationPlanner.php';
        require_once __DIR__.'/MailSMTPComvive.php';
        $plan=(new CourseStatusCommunicationPlanner())->previewCommittedCancellation($event,$snapshot);
        $messages=[];
        foreach ($plan['messages'] as $message) {
            // Same signed envelope as ordinary transitions; preserve original
            // child key and tutor student_ack_keys for the staging owner.
            $messages[]=MailSMTPComvive::prepareEnvelope($message);
        }
        return ['status'=>'PREPARED_FOR_SHARED_OWNER','delivery_enabled'=>false,
            'lookup'=>array_intersect_key($manifest,array_flip(['operation_id','event_uuid','edition_id','digest'])),
            'messages'=>$messages,'held'=>$plan['held']];
    }

    public static function describe(array $manifest,array $facts):array
    {
        $next=CourseCancellationBatchPlan::next($manifest,$facts);
        if (!in_array($next['action'],['OWNER_STAGE_SHARED_NOTICES','OWNER_RECOVER_NOTICES'],true)) {
            return ['status'=>'NOT_READY_OR_ALREADY_ACKNOWLEDGED','delivery_enabled'=>false,'event'=>null];
        }
        // A lost/staged notification ACK is a lookup of the original intent.
        // Never reconstruct envelopes from mutable recipients or editions.
        // Recovery must not depend on a fresh future-edition selector.
        if ($next['action']==='OWNER_RECOVER_NOTICES') {
            return ['status'=>'RECOVERY_LOOKUP_ONLY','delivery_enabled'=>false,'event'=>null,
                'lookup'=>array_intersect_key($manifest,array_flip(['operation_id','event_uuid','edition_id','digest']))];
        }
        // A missing/unverified list is not the same as a valid empty list.
        if (($facts['future_editions_status']??null)!=='SELECTED') {
            return ['status'=>'REVIEW_EDITION_SELECTOR','delivery_enabled'=>false,'event'=>null];
        }
        $event=[];
        foreach (['operation_id','edition_id','year','month','course_code','previous_state','target_state'] as $field) {
            $event[$field]=$manifest[$field];
        }
        $event['edition_committed']=true;
        $event['children']=[];
        foreach ($manifest['children'] as $child) {
            $r=$facts['children'][$child['enrollment_id']];
            $e=$r['notice_evidence']??null;
            $matched=is_array($e) && ($e['operation_id']??null)===$manifest['operation_id']
                && ($e['event_uuid']??null)===$manifest['event_uuid']
                && ($e['child_key']??null)===$child['child_key']
                && ($e['enrollment_id']??null)===$child['enrollment_id'];
            $a=$matched?($e['academic']??[]):[];
            $academic=is_array($a) && in_array($a['legacy_status']??null,['CANCELLED','ALREADY_CANCELLED'],true)
                && in_array($a['moodle_status']??null,['REVOKED','NOT_ENROLLED','NOT_APPLICABLE'],true)
                && is_string($a['recipient_hash']??null) && preg_match('/^[a-f0-9]{64}$/D',$a['recipient_hash']);
            $event['children'][]=$child+[
                'academic_committed'=>$matched && $academic && $r['academic']==='COMMITTED',
                'economic_snapshot_confirmed'=>$matched && ($e['economic_snapshot_confirmed']??null)===true,
                'individual_notice_excluded'=>$matched && ($e['individual_notice_excluded']??null)===true,
                'academic'=>$academic?array_intersect_key($a,array_flip(['legacy_status','moodle_status','recipient_hash'])):[]
            ];
        }
        return ['status'=>'CANDIDATE_PREVIEW',
            'delivery_enabled'=>false,'event'=>$event];
    }
}
