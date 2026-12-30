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
        if (isset($manifest['notice_tutors']) && (!is_array($snapshot['tutors']??null)
            || self::tutorScope($snapshot['tutors'])!==$manifest['notice_tutors']))
            throw new DomainException('CUR010_TUTOR_SCOPE_REVIEW');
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
            $scope=$e['recipient_money_scope']??null;
            $neutral=$scope==='THIRD_PARTY_REVIEW';
            if (($neutral?($paid!==null || $method!==''):(!is_int($paid) || $paid<0 || !is_string($method) || ($paid>0 && trim($method)==='')))
                || ($row['recipient_money_scope']??null)!==$scope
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

    /** Freeze the original AULA A tutor contacts before the finalizer clears
     * the assignment. SIF receives only digests, never names/DNI/mailboxes.
     * An explicit empty inventory is different from a missing inventory. */
    public static function tutorScope(array $rows): array
    {
        $scope=[];
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['name']??null)) throw new DomainException('CUR010_TUTOR_SCOPE_REVIEW');
            if (strtoupper(trim($row['name']))==='PENDENT') continue;
            if (!is_string($row['id']??null) || trim($row['id'])==='') throw new DomainException('CUR010_TUTOR_SCOPE_REVIEW');
            $contact=[];
            foreach (['id','name','surname','corporate_email','personal_email'] as $field) {
                if (!array_key_exists($field,$row) || ($row[$field]!==null && !is_string($row[$field]))) throw new DomainException('CUR010_TUTOR_SCOPE_REVIEW');
                $contact[$field]=(string)$row[$field];
            }
            $id=hash('sha256',$contact['id']);
            if (isset($scope[$id])) throw new DomainException('CUR010_TUTOR_SCOPE_REVIEW');
            $scope[$id]=['id_hash'=>$id,'contact_hash'=>hash('sha256',json_encode($contact,JSON_THROW_ON_ERROR)),
                'corporate_hash'=>hash('sha256',strtolower(trim($contact['corporate_email']))),
                'personal_hash'=>hash('sha256',strtolower(trim($contact['personal_email'])))];
        }
        ksort($scope,SORT_STRING);
        return array_values($scope);
    }

    /** Re-resolve the exact original tutor identities after the assignment
     * is removed; do not select tutors from the now-unassigned classroom. */
    public static function readFrozenTutors(PDO $web,array $manifest,Closure $assertFence):array
    {
        if (getenv('SIF_ENV')!=='development' || $web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev'
            || $assertFence($web,$manifest)!==true || !is_array($manifest['notice_tutors']??null))
            throw new DomainException('CUR010_TUTOR_SCOPE_REVIEW');
        $rows=[];
        foreach ($manifest['notice_tutors'] as $entry) {
            if (!is_string($entry['id_hash']??null) || !preg_match('/^[a-f0-9]{64}$/D',$entry['id_hash']))
                throw new DomainException('CUR010_TUTOR_SCOPE_REVIEW');
            $q=$web->prepare("SELECT DNI AS id,NOM AS name,COGNOMS AS surname,MAIL_PRISMA AS corporate_email,MAIL_PERSONAL AS personal_email FROM personal WHERE SHA2(CAST(DNI AS CHAR),256)=? AND ESTAT=1");
            $q->execute([$entry['id_hash']]);$found=$q->fetchAll(PDO::FETCH_ASSOC);
            if (count($found)!==1 || self::tutorScope($found)!==[$entry])
                throw new DomainException('CUR010_TUTOR_CONTACT_CHANGED');
            $rows[]=$found[0];
        }
        if (self::tutorScope($rows)!==$manifest['notice_tutors'] || $assertFence($web,$manifest)!==true)
            throw new DomainException('CUR010_TUTOR_SCOPE_REVIEW');
        return $rows;
    }

    /** Bridge to the existing shared outbox: send only bounded opaque intent
     * and envelope hashes. No HTML, credentials, DNI or mailbox goes to SIF.
     * The owner must use the persisted set on recovery, not regenerate it. */
    public static function outboxPlan(array $manifest,array $prepared):array
    {
        if (($prepared['status']??null)!=='PREPARED_FOR_SHARED_OWNER' || ($prepared['delivery_enabled']??null)!==false
            || ($prepared['held']??null)!==[] || !is_array($prepared['messages']??null)
            || ($prepared['lookup']??null)!==array_intersect_key($manifest,array_flip(['operation_id','event_uuid','edition_id','digest']))
            || !is_array($manifest['notice_tutors']??null)) throw new DomainException('CUR010_NOTICE_PLAN_REVIEW');
        $intents=[];
        foreach ($prepared['messages'] as $m) {
            $key=$m['idempotency_key']??null;$role=$m['recipient_role']??null;
            $kind=match ($m['template_code']??null) {'ANUL·LAT_STUDENT'=>'STUDENT','ANUL·LAT_TUTOR'=>'TUTOR','ANUL·LAT_PAYER'=>'PAYER',default=>null};
            if (!is_string($key) || !preg_match('/^[a-f0-9]{64}$/D',$key) || isset($intents[$key])
                || $kind===null || !is_string($role) || !is_string($m['recipient']??null)
                || !filter_var($m['recipient'],FILTER_VALIDATE_EMAIL)) throw new DomainException('CUR010_NOTICE_PLAN_REVIEW');
            $envelope=[];
            foreach (['recipient','recipient_name','from','from_name','reply_to','reply_to_name','subject','html'] as $field) {
                if (!is_string($m[$field]??null) || $m[$field]==='') throw new DomainException('CUR010_NOTICE_PLAN_REVIEW');
                $envelope[$field]=$m[$field];
            }
            // PAY seals dependencies in lexical order, not enrollment order.
            // Normalize at the transport boundary before the first stage AND recovery.
            $deps=$m['student_ack_keys']??[];
            if (!is_array($deps)||!array_is_list($deps)) throw new DomainException('CUR010_NOTICE_PLAN_REVIEW');
            foreach ($deps as $dep) if (!is_string($dep)||!preg_match('/^[a-f0-9]{64}$/D',$dep))
                throw new DomainException('CUR010_NOTICE_PLAN_REVIEW');
            if (count(array_unique($deps))!==count($deps)) throw new DomainException('CUR010_NOTICE_PLAN_REVIEW');
            sort($deps,SORT_STRING);
            $intents[$key]=['key'=>$key,'kind'=>$kind,'role'=>$role,
                'recipient_hash'=>hash('sha256',strtolower(trim($m['recipient']))),
                'envelope_hash'=>hash('sha256',json_encode($envelope,JSON_THROW_ON_ERROR)),
                'child_key'=>$m['cancellation_child_key']??null,'tutor_hash'=>$m['cancellation_tutor_hash']??null,
                'student_ack_keys'=>$deps];
        }
        ksort($intents,SORT_STRING);
        return array_values($intents);
    }

    /** Actual postcommit WEB renderer composition. The original owner
     * supplies fresh canonical facts under the continuous lease, not POST.
     * Recovery returns lookup without querying mutated contacts or dates. */
    public static function prepareFromWeb(PDO $web,array $manifest,array $facts,object $intranet,object $operator,Closure $assertFence):array
    {
        if (CourseCancellationBatchPlan::next($manifest,$facts)['action']!=='OWNER_STAGE_SHARED_NOTICES')
            return self::describe($manifest,$facts);
        if (getenv('SIF_ENV')!=='development' || $web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev'
            || $assertFence($web,$manifest)!==true) throw new DomainException('CUR010_NOTICE_FENCE_REVIEW');
        require_once __DIR__.'/CourseCancellationNextEditions.php';
        require_once __DIR__.'/Cur010ActivationNoticeSnapshot.php';
        require_once __DIR__.'/Date.php';
        $edition=[(int)$manifest['year'],$manifest['month'],$manifest['course_code']];
        $q=$web->prepare('SELECT ESTAT,NOM_CURS,DATAI,HORES FROM curs WHERE `ANY`=? AND MES=? AND CURS=?');
        $q->execute($edition);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1 || (string)$rows[0]['ESTAT']!=='0') throw new DomainException('CUR010_NOTICE_EDITION_REVIEW');
        $e=$rows[0];$day=CourseCancellationNextEditions::calendarDay($e['DATAI']??null,'CUR010_NOTICE_DATE_REVIEW');
        $d=new Date($day);$month=new Date($manifest['year'].'-'.$manifest['month'].'-01');
        $labels=CourseCancellationNextEditions::labels(CourseCancellationNextEditions::read($web,$edition[0],$edition[1],$edition[2],(string)$e['HORES']));
        $facts['future_editions_status']='SELECTED';$facts['next_dates']=$labels;
        $students=[];
        foreach ($manifest['children'] as $c) {
            $id=$c['enrollment_id'];$economic=$facts['children'][$id]['notice_evidence']??[];
            $q=$web->prepare('SELECT ID,NOM,COGNOMS,DNI,CORREU,TELEFON,`INSC CURS` AS state,MOTIU_BAIXA FROM inscripcions WHERE ID=? AND `ANY`=? AND MES=? AND CURS=?');
            $q->execute([$id,...$edition]);$r=$q->fetchAll(PDO::FETCH_ASSOC);
            if (count($r)!==1 || (int)$r[0]['ID']!==$id || $r[0]['state']!=='X' || $r[0]['MOTIU_BAIXA']!==$manifest['reason'])
                throw new DomainException('CUR010_NOTICE_ENROLLMENT_REVIEW');
            $a=$r[0];
            $students[]=['id'=>(string)$id,'payment_enrollment_id'=>(string)$id,'name'=>(string)$a['NOM'],
                'surname'=>(string)$a['COGNOMS'],'document'=>(string)$a['DNI'],'email'=>(string)$a['CORREU'],
                'phone'=>(string)$a['TELEFON'],'paid_cents'=>$economic['paid_cents']??null,'payment_method_label'=>$economic['payment_method_label']??null];
            if (isset($economic['recipient_money_scope'])) $students[array_key_last($students)]['recipient_money_scope']=$economic['recipient_money_scope'];
        }
        $snapshot=array_intersect_key($manifest,array_flip(['operation_id','edition_id','year','month','course_code','previous_state','target_state']))+[
            'course_title'=>(string)$e['NOM_CURS'],'month_text'=>$month->getNomMesArticle(),
            'start_date_text'=>$d->getPronomEl().$d->getDataLlarga(),'start_date_label'=>$d->getDataLlarga(),
            'next_dates'=>$labels,'students'=>$students,'tutors'=>self::readFrozenTutors($web,$manifest,$assertFence),
            'mail'=>Cur010ActivationNoticeSnapshot::mailProfile($intranet,$operator,true)];
        if (isset($facts['notice_contacts'])) {
            $snapshot['notice_v2']=true;
            $snapshot['payer_contacts']=$facts['notice_contacts'];
        } else {
            // Recover an already sealed v1 message byte for byte.
            $snapshot['mail']['archive']='resguard.secretaria@formacio.prisma.cat';
        }
        if ($assertFence($web,$manifest)!==true) throw new DomainException('CUR010_NOTICE_FENCE_REVIEW');
        return self::prepare($manifest,$facts,$snapshot);
    }

    /** Re-resolve one PENDING envelope under the actual private owner. This
     * is verification against the immutable sealed hashes, not restaging or
     * retrying SENDING/UNKNOWN. No SMTP here. A changed date, recipient or
     * body blocks the claim and requires reconciliation. */
    public static function pendingEnvelope(PDO $web,array $manifest,array $facts,array $sealedPlan,string $key,
        object $intranet,object $operator,Closure $assertFence):array
    {
        if (($facts['notifications']??null)!=='STAGED' || ($facts['messages'][$key]??null)!=='PENDING'
            || !is_array($sealedPlan['plan']??null) || !is_string($sealedPlan['uuid']??null)
            || ($facts['notice_stage_ref']??null)!==$sealedPlan['uuid']
            || $assertFence($web,$manifest)!==true) throw new DomainException('CUR010_PENDING_ENVELOPE_REVIEW');
        // On this guarded read only, run the original formatter for byte
        // comparison. The persisted plan remains the sole send identity.
        $read=$facts;$read['notifications']='NOT_STARTED';
        $prepared=self::prepareFromWeb($web,$manifest,$read,$intranet,$operator,$assertFence);
        $plan=self::outboxPlan($manifest,$prepared);
        if ($plan!==$sealedPlan['plan']) throw new DomainException('CUR010_SEALED_ENVELOPE_CHANGED');
        foreach ($plan as $i) if ($i['key']===$key) {
            foreach ($prepared['messages'] as $message) if ($message['idempotency_key']===$key) {
                if ($assertFence($web,$manifest)!==true) throw new DomainException('CUR010_PENDING_ENVELOPE_REVIEW');
                return ['intent'=>$i,'envelope'=>$message];
            }
        }
        throw new DomainException('CUR010_PENDING_ENVELOPE_REVIEW');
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
