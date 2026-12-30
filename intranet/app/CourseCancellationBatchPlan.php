<?php
declare(strict_types=1);
require_once __DIR__.'/CourseCancellationPreview.php';

/**
 * Pure composition/recovery plan, NOT an executor, event store, reservation
 * key generator, or new journal. The existing owners must persist/read the
 * operation, canonical SIF UUID, complete frozen roster and ACKs.
 * Never pass HTTP fields or reconstruct a roster from post-cancellation rows.
 */
final class CourseCancellationBatchPlan
{
    private static function uuid(string $id):bool {
        return preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$id)===1;
    }

    public static function freeze(string $operation,string $eventUuid,string $actor,array $source):array
    {
        if (!self::uuid($eventUuid) || trim($actor)==='' || strlen($actor)>190
            || !preg_match('/^[A-Za-z0-9._:-]{1,80}$/D',$operation)) {
            throw new DomainException('CUR010_INVALID_OPERATION_IDENTITY');
        }
        $preview=CourseCancellationPreview::build($source);
        $edition=$preview['edition'];
        if (!preg_match('/^(20[0-9]{2}):(0[1-9]|1[0-2]):([A-Za-z0-9_-]{1,50})$/D',$edition['key'],$m)
            || !in_array($edition['state'],['1','P'],true)) {
            throw new DomainException('CUR010_INVALID_OR_STALE_EDITION');
        }
        $children=[];
        foreach ($preview['enrollments'] as $row) {
            if ($row['state']!=='0') continue;
            $id=$row['id'];
            $children[]=['enrollment_id'=>$id,'original_state'=>'0',
                'child_key'=>CourseCancellationPreview::childKey($operation,$id)];
            if (isset($row['commercial_owner'])) $children[array_key_last($children)]['commercial_owner']=$row['commercial_owner'];
        }
        $manifest=['operation_id'=>$operation,'event_uuid'=>$eventUuid,'actor'=>$actor,
            'edition_id'=>$edition['key'],'year'=>$m[1],'month'=>$m[2],'course_code'=>$m[3],
            'previous_state'=>$edition['state']==='1'?'ACTIU':'PENDENT',
            'target_state'=>'ANUL·LAT','reason'=>'CURS ANUL·LAT','children'=>$children];
        if (array_key_exists('notice_tutors',$source)) $manifest['notice_tutors']=$source['notice_tutors'];
        return $manifest+['digest'=>self::digest($manifest)];
    }

    /** Builder for the canonical SIF root allocation. Read the original
     * source once under the owner's continuous edition fence, before effects.
     * The repository will compare the optional confirmed fingerprint.
     */
    public static function freezeConfirmed(array $command,string $request,string $eventUuid,array $source):array
    {
        $preview=CourseCancellationPreview::build($source);
        $manifest=self::freeze($request,$eventUuid,$command['actor'],$source);
        $edition=$command['edition'];
        if ($manifest['edition_id']!==$edition['any'].':'.$edition['mes'].':'.$edition['curs']
            || $manifest['previous_state']!==$command['from'] || $command['to']!=='ANUL·LAT')
            throw new DomainException('CUR010_OPERATION_SCOPE_REVIEW',409);
        return ['manifest'=>$manifest,'fingerprint'=>$preview['fingerprint']];
    }

    /** Bridge to the existing edition lifecycle terminal receipt.
     * The owner supplies freshly read durable references (not a browser
     * request or an execution response). The SIF store independently checks
     * the stable UC006 requests against the persisted root. */
    public static function terminalEvidence(array $manifest,array $facts):array
    {
        if (self::next($manifest,$facts)['action']!=='ACADEMIC_COMPLETED_ECONOMIC_DECISIONS_SEPARATE')
            throw new DomainException('CUR010_TERMINAL_EVIDENCE_PENDING',409);
        $refs=['edition_commit_ref','notification_ack_ref'];
        foreach ($refs as $ref) if (!is_string($facts[$ref]??null) || trim($facts[$ref])==='')
            throw new DomainException('CUR010_TERMINAL_RECEIPT_MISSING',409);
        $e=['operation_id'=>$manifest['operation_id'],'event_uuid'=>$manifest['event_uuid'],
            'manifest_digest'=>$manifest['digest'],'edition_id'=>$manifest['edition_id'],'edition_state'=>'ANUL·LAT',
            'edition_commit'=>$facts['edition_commit'],'notifications'=>$facts['notifications'],
            'edition_commit_ref'=>$facts['edition_commit_ref'],'notification_ack_ref'=>$facts['notification_ack_ref'],'children'=>[]];
        foreach ($manifest['children'] as $c) {
            $id=$c['enrollment_id'];$row=$facts['children'][$id];
            $ack=$row['terminal_evidence']??null;
            if (!is_array($ack) || ($ack['individual_notice_excluded']??null)!==true
                || !is_string($ack['baixa_request']??null) || !is_string($ack['baixa_decision_hash']??null)
                || !is_string($ack['uuid_academic_event']??null) || !is_string($ack['fac044_evidence_ref']??null))
                throw new DomainException('CUR010_TERMINAL_CHILD_RECEIPT_MISSING',409);
            $e['children'][$id]=array_intersect_key($row,array_flip(['enrollment_id','child_key','pay','academic','reservation']))
                +array_intersect_key($ack,array_flip(['individual_notice_excluded','baixa_request','baixa_decision_hash',
                    'uuid_academic_event','fac044_evidence_ref']));
        }
        return $e;
    }

    private static function digest(array $manifest):string {
        unset($manifest['digest']);
        return hash('sha256',json_encode($manifest,JSON_THROW_ON_ERROR));
    }

    private static function action(string $action,?int $id=null):array {
        return ['action'=>$action,'enrollment_id'=>$id,'execution_allowed'=>false];
    }

    /**
     * Classify authoritative, freshly re-read owner evidence. No owner calls
     * or side effects: even a proposed next step is not an authorization.
     * facts is scoped to the persisted manifest. 'NOT_STARTED' must mean
     * the owner proved absence of an effect, never a network error/timeout.
     */
    public static function next(array $manifest,array $facts):array
    {
        $digest=$manifest['digest']??null;
        if (!is_string($digest) || !hash_equals(self::digest($manifest),$digest)
            || ($facts['manifest_digest']??null)!==$digest
            || ($facts['event_uuid']??null)!==($manifest['event_uuid']??null)
            || ($facts['operation_id']??null)!==($manifest['operation_id']??null)) {
            return self::action('REVIEW_IDENTITY');
        }
        if (($facts['owner_protocol_verified']??null)!==true) return self::action('BLOCKED_SHARED_PROTOCOL');
        // A terminal/uncertain edition commit or an existing notification
        // attempt is evidence of a later phase. Do not start earlier effects
        // again if an owner lookup is missing or contradicts that history.
        $edition=$facts['edition_commit']??null;
        $notice=$facts['notifications']??null;
        $laterPhase=in_array($edition,['COMMITTED','UNKNOWN'],true)
            || in_array($notice,['ACKNOWLEDGED','STAGED','UNKNOWN'],true);
        if (in_array($notice,['ACKNOWLEDGED','STAGED','UNKNOWN'],true) && $edition!=='COMMITTED') {
            return self::action('REVIEW_PHASE_HISTORY');
        }
        $fence=$facts['edition_fence']??null;
        if ($fence==='NOT_STARTED') return self::action($laterPhase?'OWNER_RECOVER_EDITION_FENCE':'OWNER_ESTABLISH_FENCE');
        if ($fence!=='VERIFIED') return self::action('OWNER_RECOVER_EDITION_FENCE');
        $outside=$facts['roster_extra_pending']??[];
        if (!is_array($outside)||!array_is_list($outside)) return self::action('REVIEW_ROSTER');
        $outsideSet=[];
        foreach ($outside as $id) {
            if (!is_int($id)||$id<1||isset($outsideSet[$id])) return self::action('REVIEW_ROSTER');
            $outsideSet[$id]=true;
        }
        $drift=$outside!==[];
        // Only a positively verified original roster can still reconcile
        // original child receipts. Never start or resume edition/notice effects
        // while extra active enrollments exist.
        if (($drift&&($laterPhase||$edition!=='NOT_STARTED'||$notice!=='NOT_STARTED'||($facts['original_roster_verified']??null)!==true||($facts['roster_verified']??null)!==false))
            || (!$drift&&(($facts['roster_verified']??null)!==true||($facts['original_roster_verified']??true)!==true))
            || !is_array($facts['children']??null)
            || !is_array($manifest['children']??null)) return self::action('REVIEW_ROSTER');
        $known=[];
        foreach ($manifest['children'] as $child) {
            $id=$child['enrollment_id']??null;
            if (!is_int($id) || $id<1 || isset($known[$id]) || ($child['original_state']??null)!=='0'
                || ($child['child_key']??null)!==CourseCancellationPreview::childKey($manifest['operation_id'],$id)) {
                return self::action('REVIEW_ROSTER');
            }
            if (in_array($id,$outside,true)) return self::action('REVIEW_ROSTER');
            $known[$id]=$child;
        }
        foreach ($facts['children'] as $id=>$row) {
            if (!isset($known[$id]) || !is_array($row) || ($row['enrollment_id']??null)!==$id
                || ($row['child_key']??null)!==$known[$id]['child_key']) return self::action('REVIEW_ROSTER');
        }
        $held=[]; $todo=[];
        foreach ($known as $id=>$child) {
            $r=$facts['children'][$id]??null;
            if ($r===null) {$held[]=self::action('OWNER_LOOKUP_CHILD',$id);continue;}
            if (in_array($r['specialist']??null,['PACK','GRUP','USOC','REGAL','AMBIGUOUS_COMMERCIAL_OWNER',
                'SHARED_RECEIPT_REVIEW','CERTIFICATE_REVIEW','UNVERIFIED_COMMERCIAL_OWNER'],true)) {
                $owner=$r['specialist'];
                // Only an exact frozen owner can expose a native ready phase.
                // Never route an old root or ambiguous ownership to a writer.
                if (!$laterPhase && ($child['commercial_owner']??null)===$owner
                    && in_array($owner,['PACK','GRUP','USOC','REGAL'],true)
                    && in_array($r['specialist_phase']??null,['ECONOMIC_READY','ACADEMIC_READY','FAC044_READY'],true)
                    && is_string($r['specialist_proof_hash']??null) && preg_match('/^[a-f0-9]{64}$/D',$r['specialist_proof_hash'])) {
                    $held[]=self::action('OWNER_ADVANCE_SPECIALIST',$id)+['owner'=>$owner,'phase'=>$r['specialist_phase'],
                        'proof_hash'=>$r['specialist_proof_hash']];
                } else $held[]=self::action('SPECIALIST_REVIEW_REQUIRED',$id)+['owner'=>$owner];
                continue;
            }
            $frozen=$child['commercial_owner']??null;
            if ($frozen!==null && $frozen!=='ORDINARY'
                && (!in_array($frozen,['PACK','GRUP','USOC','REGAL'],true) || ($r['specialist_owner']??null)!==$frozen
                    || ($r['academic']??null)!=='COMMITTED' || ($r['pay']??null)!=='VERIFIED' || ($r['handoff']??null)!=='VERIFIED'
                    || !in_array($r['reservation']??null,['RESERVED','FISCAL_ONLY','ENTITLEMENT_ONLY','NO_CASE_VERIFIED'],true)
                    || !is_array($r['terminal_evidence']??null))) {
                $held[]=self::action('SPECIALIST_REVIEW_REQUIRED',$id)+['owner'=>$frozen];continue;
            }
            $pay=$r['pay']??null;
            $handoff=$r['handoff']??null;
            $academic=$r['academic']??null;
            $reserve=$r['reservation']??null;
            // Sequence of academic/economic effects belongs to the reconciled
            // protocol, not this planner. Require one canonical handoff which
            // proves the owner's permitted order, protection, fiscal review
            // and existing-case reconciliation. No guessed zero money.
            if ($pay!=='VERIFIED') {
                $held[]=self::action($pay==='NOT_STARTED' && !$laterPhase?'OWNER_PREPARE_PAY_FENCE':'OWNER_RECOVER_PAY_FENCE',$id);
                continue;
            }
            if ($handoff!=='VERIFIED') {
                $held[]=self::action($handoff==='NOT_STARTED' && !$laterPhase?'OWNER_PREPARE_CANONICAL_HANDOFF':'OWNER_RECOVER_HANDOFF',$id);
                continue;
            }
            if ($academic!=='COMMITTED' || !in_array($reserve,['RESERVED','FISCAL_ONLY','ENTITLEMENT_ONLY','NO_CASE_VERIFIED'],true)) {
                // In particular, X/ALREADY_TARGET is never a durable ACK.
                $held[]=self::action('OWNER_RECONCILE_CHILD',$id);continue;
            }
            $todo[]=$id;
        }
        if ($held!==[] && $laterPhase) return self::action('REVIEW_PHASE_HISTORY');
        if ($held!==[]) return self::action('CHILDREN_PENDING')+['pending'=>$held,'verified_enrollments'=>$todo];
        if ($drift) return self::action('REVIEW_ROSTER')+['verified_enrollments'=>$todo];
        if ($edition==='NOT_STARTED') return self::action('OWNER_FINALIZE_ACADEMIC_EDITION')+['verified_enrollments'=>$todo];
        if ($edition!=='COMMITTED') return self::action('OWNER_RECOVER_EDITION_COMMIT');
        if ($notice==='NOT_STARTED') return self::action('OWNER_STAGE_SHARED_NOTICES');
        if ($notice==='ACKNOWLEDGED') return self::action('ACADEMIC_COMPLETED_ECONOMIC_DECISIONS_SEPARATE');
        return self::action('OWNER_RECOVER_NOTICES');
    }
}
