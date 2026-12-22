<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Read-only presentation of one original cancellation's receipts. This is
 * not a new ledger, refund decision, notification ACK or operational gate. */
final class CourseCancellationOperationSummary
{
    public static function fromFacts(array $manifest,array $facts):array
    {
        $scope=($facts['operation_id']??null)===$manifest['operation_id']
            && ($facts['event_uuid']??null)===$manifest['event_uuid']
            && ($facts['manifest_digest']??null)===$manifest['digest'];
        $total=count($manifest['children']);$academic=0;$review=0;$reserved=0;$cases=[];$amount=0;$amountKnown=true;$casesKnown=true;
        foreach ($manifest['children'] as $c) {
            $id=$c['enrollment_id'];$row=$scope?($facts['children'][$id]??null):null;
            if (!is_array($row) || ($row['enrollment_id']??null)!==$id
                || ($row['child_key']??null)!==$c['child_key'] || ($row['academic']??null)!=='COMMITTED') {$review++;continue;}
            $academic++;
            $kind=$row['reservation']??null;
            if ($kind==='NO_CASE_VERIFIED') continue;
            if (!in_array($kind,['RESERVED','FISCAL_ONLY'],true)) {$review++;continue;}
            $case=$row['reservation_case_id']??null;
            $cents=$row['initial_reserved_cents']??null;
            if (!is_string($case) || $case==='' || isset($cases[$case])) {$casesKnown=false;$amountKnown=false;}
            else $cases[$case]=true;
            if ($kind==='RESERVED') {
                $reserved++;
                if (!is_int($cents) || $cents<=0 || $cents>9007199254740991-$amount) $amountKnown=false;
                else $amount+=$cents;
            } elseif ($cents!==0) $amountKnown=false;
        }
        // No guessed zeros or totals for unverified children.
        $money=['linked_cases'=>$scope && $casesKnown && $review===0?count($cases):null,'reserved_enrollments'=>$reserved,
            'initial_reserved_cents'=>$scope && $amountKnown && $review===0?$amount:null,'children_to_review'=>$review];
        $communications=$scope?($facts['notifications']??'UNKNOWN'):'UNKNOWN';
        $groups=$scope?($facts['notice_groups']??null):null;
        $safeGroups=null;
        if (is_array($groups)) {
            $safeGroups=[];
            foreach (['students','tutors','archives','internal'] as $group) {
                $row=$groups[$group]??null;$clean=[];
                if (!is_array($row)) {$safeGroups=null;break;}
                foreach (['accepted','qa','pending','review'] as $key) {
                    if (!is_int($row[$key]??null) || $row[$key]<0) {$safeGroups=null;break 2;}
                    $clean[$key]=$row[$key];
                }
                $safeGroups[$group]=$clean;
            }
            if ($safeGroups!==null && array_sum($safeGroups['students'])!==$total) $safeGroups=null;
        }
        return ['version'=>1,'request_id'=>$manifest['operation_id'],'edition_id'=>$manifest['edition_id'],
            'academic'=>['edition_commit'=>$scope?($facts['edition_commit']??'UNKNOWN'):'UNKNOWN',
                'enrollments_total'=>$total,'enrollments_withdrawn'=>$academic],
            'money'=>$money,'communications'=>['state'=>$communications,'groups'=>$safeGroups]];
    }

    /** The sealed original plan distinguishes student mail, tutor mail,
     * archives and internal copies. No address or message key leaves here. */
    public static function noticeGroups(array $plan,array $status):array
    {
        $counts=array_fill_keys(['students','tutors','archives','internal'],array_fill_keys(['accepted','qa','pending','review'],0));
        foreach ($plan as $i) {
            $group=match($i['role']??null) {
                'STUDENT'=>'students','TUTOR_CORPORATE','TUTOR_PERSONAL'=>'tutors','ARCHIVE'=>'archives',default=>'internal'
            };
            $key=match($status[$i['key']]??null) {'ACCEPTED'=>'accepted','QA'=>'qa','PENDING'=>'pending',default=>'review'};
            $counts[$group][$key]++;
        }
        return $counts;
    }
}
