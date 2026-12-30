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
        $total=count($manifest['children']);$academic=0;
        // The WEB state snapshot is independent of the original journal.
        // Do not infer completion or Moodle from state X.
        $web=null;
        if ($scope && is_array($facts['original_web_states']??null)) {
            $states=$facts['original_web_states'];$known=array_fill_keys(array_column($manifest['children'],'enrollment_id'),true);
            if (array_diff_key($states,$known)===[] && count(array_filter($states,static fn($state):bool=>in_array($state,['0','X'],true)))===count($states)) {
                $web=['withdrawn'=>0,'active'=>0,'unverified'=>$total-count($states)];
                foreach ($states as $state) $web[$state==='X'?'withdrawn':'active']++;
            }
        }
        $moodle=['revoked'=>0,'not_enrolled'=>0,'not_applicable'=>0,'unverified'=>$total];$review=0;$reserved=0;$cases=[];$amount=0;$amountKnown=true;$casesKnown=true;$pending=0;$pendingKnown=true;
        foreach ($manifest['children'] as $c) {
            $id=$c['enrollment_id'];$row=$scope?($facts['children'][$id]??null):null;
            if (!is_array($row) || ($row['enrollment_id']??null)!==$id
                || ($row['child_key']??null)!==$c['child_key'] || ($row['academic']??null)!=='COMMITTED') {$review++;continue;}
            $academic++;
            $n=$row['notice_evidence']??null;
            if (is_array($n) && ($n['operation_id']??null)===$manifest['operation_id']
                && ($n['event_uuid']??null)===$manifest['event_uuid'] && ($n['enrollment_id']??null)===$id
                && ($n['child_key']??null)===$c['child_key']) {
                $status=match($n['academic']['moodle_status']??null) {
                    'REVOKED'=>'revoked','NOT_ENROLLED'=>'not_enrolled','NOT_APPLICABLE'=>'not_applicable',default=>null};
                if ($status!==null) {$moodle[$status]++;$moodle['unverified']--;}
            }
            $kind=$row['reservation']??null;
            if (isset($row['reservation_cases'])) {
                try {
                    $set=\Prisma\Sif\Repository\EditionCancellationManifestRepository::specialistCases($row['specialist_owner'],$row['reservation_cases']);
                    if ($set['reservation']!==$kind || $set['released_cents']!==($row['initial_reserved_cents']??null))
                        throw new \DomainException('case set differs');
                    if ($kind==='RESERVED') $reserved++;
                    foreach ($set['cases'] as $role=>$part) {
                        $case=$part['case_id'];if ($case===null) continue;
                        if (isset($cases[$case])) {$casesKnown=false;$amountKnown=false;continue;}
                        $cases[$case]=true;
                        if ($part['cents']>9007199254740991-$amount) $amountKnown=false;
                        else $amount+=$part['cents'];
                        $decision=$row['case_decisions'][$role]??null;
                        if (!is_bool($decision)) $pendingKnown=false;elseif ($decision) $pending++;
                    }
                } catch (\Throwable) {$review++;}
                continue;
            }
            if ($kind==='NO_CASE_VERIFIED') continue;
            if (!in_array($kind,['RESERVED','FISCAL_ONLY'],true)) {$review++;continue;}
            $case=$row['reservation_case_id']??null;
            $cents=$row['initial_reserved_cents']??null;
            if (!is_string($case) || $case==='' || isset($cases[$case])) {$casesKnown=false;$amountKnown=false;}
            else $cases[$case]=true;
            if ($kind==='RESERVED') {
                $reserved++;
                $decision=$row['decision_pending']??null;
                if (!is_bool($decision)) $pendingKnown=false;
                elseif ($decision) $pending++;
                if (!is_int($cents) || $cents<=0 || $cents>9007199254740991-$amount) $amountKnown=false;
                else $amount+=$cents;
            } elseif ($cents!==0) $amountKnown=false;
        }
        // No guessed zeros or totals for unverified children.
        $money=['linked_cases'=>$scope && $casesKnown && $review===0?count($cases):null,'reserved_enrollments'=>$reserved,
            'pending_decision_cases'=>$scope && $casesKnown && $amountKnown && $review===0 && $pendingKnown?$pending:null,
            'initial_reserved_cents'=>$scope && $amountKnown && $review===0?$amount:null,'children_to_review'=>$review];
        $communications=$scope?($facts['notifications']??'UNKNOWN'):'UNKNOWN';
        $groups=$scope?($facts['notice_groups']??null):null;
        $safeGroups=null;
        if (is_array($groups)) {
            $safeGroups=[];
            foreach (array_merge(['students','tutors','archives','internal'],isset($groups['payers'])?['payers']:[]) as $group) {
                $row=$groups[$group]??null;$clean=[];
                if (!is_array($row)) {$safeGroups=null;break;}
                foreach (['accepted','qa','pending','review'] as $key) {
                    if (!is_int($row[$key]??null) || $row[$key]<0) {$safeGroups=null;break 2;}
                    $clean[$key]=$row[$key];
                }
                if ($group==='tutors' && isset($row['optional_omitted'])) {
                    if (!is_int($row['optional_omitted'])||$row['optional_omitted']<0) {$safeGroups=null;break;}
                    $clean['optional_omitted']=$row['optional_omitted'];
                }
                $safeGroups[$group]=$clean;
            }
            if ($safeGroups!==null && array_sum($safeGroups['students'])!==$total) $safeGroups=null;
        }
        return ['version'=>1,'request_id'=>$manifest['operation_id'],'edition_id'=>$manifest['edition_id'],
            'academic'=>['edition_commit'=>$scope?($facts['edition_commit']??'UNKNOWN'):'UNKNOWN',
                'enrollments_total'=>$total,'enrollments_withdrawn'=>$academic,'web_states'=>$web,'moodle'=>$moodle],
            'money'=>$money,'communications'=>['state'=>$communications,'groups'=>$safeGroups]];
    }

    /** Optional fresh FAC044 read, restricted to the exact receipt case and
     * the same per-actor visibility as the refund inbox. No money or identity
     * leaves the case reader and no failure changes the academic outcome. */
    public static function decisionPending(\PDO $db,string $actor,int $enrollment,mixed $caseId):?bool
    {
        if (!is_string($caseId) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$caseId)
            || $actor==='' || $enrollment<=0) return null;
        try {
            $q=$db->prepare('SELECT c.state,c.requested_cents,c.authorized_cents,c.confirmed_cents,c.reserved_cents,c.display_json
                FROM pending_refund_case c JOIN pending_refund_access a ON a.case_id=c.case_id
                WHERE c.case_id=? AND a.actor_id=?');
            $q->execute([$caseId,$actor]);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows)!==1) return null;
            $r=$rows[0];$display=json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR);
            if (($display['enrollment_ids']??null)!==[$enrollment]) return null;
            return self::pendingFromCase($r);
        } catch (\Throwable) {return null;}
    }

    /** Re-read the exact specialist partition under the original actor ACL. */
    public static function specialistDecisionPending(\PDO $db,string $actor,array $binding,string $role,array $part):?bool
    {
        if (!is_string($part['case_id']??null)||$actor==='') return null;
        try {
            $q=$db->prepare('SELECT c.state,c.requested_cents,c.authorized_cents,c.confirmed_cents,c.reserved_cents,c.display_json,c.origin_key
                FROM pending_refund_case c JOIN pending_refund_access a ON a.case_id=c.case_id
                WHERE c.case_id=? AND a.actor_id=?');
            $q->execute([$part['case_id'],$actor]);$rows=$q->fetchAll(\PDO::FETCH_ASSOC);
            if (count($rows)!==1) return null;
            $r=$rows[0];$display=json_decode($r['display_json'],true,16,JSON_THROW_ON_ERROR);
            if (($display['enrollment_ids']??null)!==[$binding['enrollment_id']]
                || ($display['cancelled_edition']??null)!==$binding['edition_id']
                || $r['origin_key']!==hash('sha256',CourseCancellationSpecialistFac044::originKey($binding,$role),true)) return null;
            return in_array($part['kind'],['ENTITLEMENT_REVIEW','FISCAL_REVIEW'],true)
                ?$r['state']===$part['kind']:self::pendingFromCase($r);
        } catch (\Throwable) {return null;}
    }

    /** FAC044 policy distinguishes authorized unpaid amounts from undecided
     * holds, including partially authorized cases. Review is not a decision. */
    public static function pendingFromCase(array $r):?bool
    {
        try {
            $n=[];
            foreach (['requested_cents','authorized_cents','confirmed_cents','reserved_cents'] as $k) {
                $v=$r[$k]??null;
                if ((!is_int($v) && !is_string($v)) || !preg_match('/^(0|[1-9][0-9]{0,11})$/D',(string)$v)) return null;
                $n[]=(int)$v;
            }
            $state=$r['state']??null;
            if (!is_string($state)) return null;
            $p=\Prisma\Sif\Domain\PendingRefundCasePolicy::project($state,...$n);
            return match($state) {
                'DECISION_REQUIRED','ENTITLEMENT_REVIEW'=>true,
                'AUTHORIZED','IN_PROGRESS','PARTIAL'=>$p['reserved_cents']>$p['pending_cents'],
                'COMPLETED','CANCELLED'=>false,
                default=>null,
            };
        } catch (\Throwable) {return null;}
    }

    /** The sealed original plan distinguishes student mail, tutor mail,
     * archives and internal copies. No address or message key leaves here. */
    public static function noticeGroups(array $plan,array $status):array
    {
        $counts=array_fill_keys(['students','tutors','archives','internal'],array_fill_keys(['accepted','qa','pending','review'],0));
        foreach ($plan as $i) {
            $group=match($i['role']??null) {
                'PAYER'=>'payers','STUDENT'=>'students','TUTOR_CORPORATE','TUTOR_PERSONAL'=>'tutors','ARCHIVE'=>'archives',default=>'internal'
            };
            $key=match($status[$i['key']]??null) {'ACCEPTED'=>'accepted','QA'=>'qa','PENDING'=>'pending',default=>'review'};
            $counts[$group]??=array_fill_keys(['accepted','qa','pending','review'],0);
            $counts[$group][$key]++;
        }
        return $counts;
    }
}
