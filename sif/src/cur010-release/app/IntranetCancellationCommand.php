<?php
declare(strict_types=1);
// Generated selective PAY release. Do not edit; see sif/scripts/build-cur010-release.cjs.
require_once __DIR__.'/IntranetCancellationModal.php';
final class Cur010RemotePaidGate
{
    private static ?bool $paid=null;
    public static function bind(bool $paid):void {
        if (self::$paid!==null) throw new LogicException('CUR010 paid gate already bound');
        self::$paid=$paid;
    }
    public static function enabled():bool {return self::$paid===true;}
}
final class IntranetCancellationCommand
{
    private const TABLE = 'intra_course_cancellation_2008';
    private const SOURCE = "SELECT ID,DNI,`ANY`,MES,CURS,Grup,usuari,CORREU,GENERAT,`INSC CURS` AS state,
        IDPAG,DATA_BAIXA,TIPUS_INSC,TIPUS_DESC,USOC_PAYMENT_MODEL,PAGAMENT,A_PAGAR,FRACCIONAT,FRACCIO,
        FACTURA_RELACIONADA,`DATA PAG` AS paid_at,PERENNE,MOTIU_BAIXA,
        (SELECT COUNT(*) FROM inscripcions m WHERE m.IDPAG=i.IDPAG) AS members,
        (SELECT COUNT(*) FROM regal g WHERE g.USAT=i.ID) AS gifts
        FROM inscripcions i WHERE ID=? AND BINARY DNI=BINARY ?";

    private static function ensure(bool $ok, string $message='Cal revisar la matrícula abans de continuar.'): void
    {
        if (!$ok) throw new RuntimeException($message,409);
    }

    public static function restoreIntent(array $stored,string $digest): array
    {
        $order=static function(array $input,array $keys): array {
            self::ensure(count($input)===count($keys) && !array_diff($keys,array_keys($input)),
                'La preparació desada és incompleta. Cal conciliar-la.');
            $out=[];
            foreach ($keys as $key) $out[$key]=$input[$key];
            return $out;
        };
        $keys=['reason','notes','skip','choice','paid','refund','keep','hold'];
        $hasMail=array_key_exists('mail',$stored) || array_key_exists('notices',$stored);
        $hasBatch=array_key_exists('course_cancellation',$stored);
        if ($hasMail) $keys=array_merge($keys,['notices','mail']);
        if ($hasBatch) $keys[]='course_cancellation';
        if (array_key_exists('final_ticket',$stored)) {
            self::ensure(!$hasBatch && is_string($stored['final_ticket']) && preg_match('/^[a-f0-9]{64}$/D',$stored['final_ticket'])===1);
            $keys[]='final_ticket';
        }
        $intent=$order($stored,$keys);
        if ($hasBatch) {
            self::ensure($hasMail && is_array($intent['course_cancellation'])
                && $intent['reason']==='CURS ANUL·LAT' && $intent['skip']===true
                && in_array($intent['choice'],['NO_PAYMENT','REVIEW'],true) && $intent['notes']==='');
            $intent['course_cancellation']=self::restoreBatchBinding($intent['course_cancellation']);
        }
        if ($hasMail) {
            self::ensure(is_array($intent['notices']) && is_array($intent['mail']));
            $intent['notices']=$order($intent['notices'],['tutor_hash']);
            if ($hasBatch) self::ensure($intent['notices']['tutor_hash']===null);
            $intent['mail']=$order($intent['mail'],['student_hash','author','department','course','more']);
            self::ensure(is_array($intent['mail']['course']));
            $course=$intent['mail']['course'];
            $intent['mail']['course']=$order($course,array_key_exists('TUTOR_NOM',$course)
                ? ['TITOL','DATAI','TUTOR_NOM']:['TITOL','DATAI']);
        }
        self::ensure(hash_equals($digest,self::fingerprint($intent)),
            'La preparació desada no coincideix amb la seva traça. Cal conciliar-la.');
        return $intent;
    }

    public static function automatic(array $row,array $snapshot,array $intent): bool
    {
        return $intent['choice']==='NO_PAYMENT' && $intent['paid']===0
            && IntranetCancellationModal::cents($row['PAGAMENT'])===0
            && trim((string)$row['FACTURA_RELACIONADA'])==='' && empty($row['FRACCIONAT'])
            && empty($row['FRACCIO']) && in_array((string)$row['paid_at'],['','0000-00-00','0000-00-00 00:00:00'],true)
            && ($snapshot['enrollment_id']??null)===(int)$row['ID']
            && ($snapshot['invoice_count']??null)===0 && ($snapshot['related_invoice_count']??null)===0
            && ($snapshot['fiscal_status']??null)==='NO_ISSUED_INVOICE'
            && ($snapshot['fund_source']??null)==='SIF_PAYMENT_ALLOCATION_FALLBACK'
            && ($snapshot['fund_attribution_review_required']??null)===false
            && ($snapshot['invoice_before_payment_detected']??null)===false
            && ($snapshot['available_funds']??null)==='0.00' && ($snapshot['net_paid_allocated']??null)==='0.00';
    }

    public static function zeroDecisionCurrent(array $case,array $job,array $row,array $intent): bool
    {
        $decision=$case['decision']??null;
        $snapshot=$case['snapshot']??null;
        if (!is_array($decision) || !is_array($snapshot)
            || ($case['request_id']??null)!==($job['request_id']??null)
            || ($case['enrollment_id']??null)!==(int)$job['enrollment_id']
            || (int)$row['ID']!==(int)$job['enrollment_id']
            || !in_array($case['state']??null,['ECONOMIC_FISCAL_APPLIED','ACADEMIC_REVIEW_REQUIRED',
                'ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED'],true)
            || !self::automatic($row,$snapshot,$intent)
            || isset($decision['mode'])
            || ($decision['economic_action']??null)!=='NO_RETURN'
            || ($decision['fiscal_action']??null)!=='NO_FISCAL_EFFECT'
            || ($decision['administrative_reason']??null)!==$intent['reason']
            || ($decision['requires_review']??null)!==false
            || ($decision['refund_confirmed']??null)!==false) return false;
        foreach (['return_amount','credit_amount','compensation_amount','non_return_amount'] as $field) {
            if (($decision[$field]??null)!=='0.00') return false;
        }
        return true;
    }

    public static function approved(array $case,array $job,array $intent,bool $academicOnly=false): bool
    {
        $decision=$case['decision']??[];
        if (!Cur010RemotePaidGate::enabled() || ($case[$academicOnly?'transitional_acknowledged':'transitional_current']??false)!==true
            || ($case['request_id']??null)!==$job['request_id'] || ($case['enrollment_id']??null)!==(int)$job['enrollment_id']
            || ($decision['mode']??null)!=='INTRA_2008' || ($decision['economic_action']??null)!==$intent['choice']
            || (($intent['paid']??null)===0
                ? (($intent['choice']??null)!=='NO_PAYMENT' || ($decision['obligation_disposition']??null)!=='UNCHANGED'
                    || !in_array($decision['fiscal_action']??null,['NO_FISCAL_EFFECT','RECTIFICATION_COMPLETED'],true)
                    || !array_key_exists('reservation_id',$case['result']??[]) || $case['result']['reservation_id']!==null)
                : (($decision['fiscal_action']??null)!=='RECTIFICATION_COMPLETED'
                    && !(($decision['fiscal_action']??null)==='NO_FISCAL_EFFECT'
                        && ($intent['choice']??null)==='KEEP'
                        && ($decision['obligation_disposition']??null)==='RETAINED'
                        && is_int($decision['protected_cents']??null)
                        && $decision['protected_cents']>0
                        && $decision['protected_cents']===($decision['price_cents']??null)
                        && array_key_exists('reservation_id',$case['result']??[])
                        && $case['result']['reservation_id']===null)))
            || ($decision['administrative_reason']??null)!==$intent['reason']
            || ($decision['tutor_hash']??null)!==($intent['notices']['tutor_hash']??null)
            || ($decision['input_hash']??null)!==$job['input_hash'] || ($decision['source_hash']??null)!==$job['source_hash']
            || !isset($intent['mail'],$intent['notices']) || !is_int($intent['paid']) || $intent['paid']<0) return false;
        if (isset($intent['final_ticket']) && (($decision['fiscal_action']??null)!=='RECTIFICATION_COMPLETED'
            || !array_key_exists('reservation_id',$case['result']??[]) || $case['result']['reservation_id']!==null
            || ($intent['paid']>0 && (($intent['choice']??null)!=='KEEP'
                || array_key_exists('obligation_disposition',$decision) || array_key_exists('protected_cents',$decision))))) return false;
        foreach (['paid','refund','hold','keep','skip'] as $field) {
            if (!array_key_exists($field,$decision) || $decision[$field]!==$intent[$field]) return false;
        }
        return true;
    }

    public static function acknowledged(array $case,array $job,array $row,array $intent,string $actor): bool
    {
        $final=isset($intent['final_ticket']);
        if (!in_array($job['phase']??null,['ACADEMIC','BLOCKING_PAY','MOODLE_REVIEW','COMPLETE'],true)
            || ($row['state']??null)!=='X' || (!$final && ($row['PERENNE']??null)!=='X')
            || ($final ? !str_ends_with((string)($row['MOTIU_BAIXA']??''),$intent['reason']) : ($row['MOTIU_BAIXA']??null)!==$intent['reason'])
            || !in_array($case['state']??null,['ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED'],true)
            || ($job['actor']??null)!==$actor
            || (int)($row['ID']??0)!==(int)$job['enrollment_id']
            || !isset($intent['mail'],$intent['notices'])
            || !IntranetCancellationModal::day((string)($row['DATA_BAIXA']??''))
            || (($intent['paid']??null)===0 && ($case['decision']['mode']??null)!=='INTRA_2008'
                ? !self::zeroDecisionCurrent($case,$job,$row,$intent)
                : !self::approved($case,$job,$intent,true))) return false;
        if ($intent['paid']===0 && IntranetCancellationModal::cents($row['PAGAMENT']??null)!==0) return false;
        // An ordinary NO_PAYMENT replay must also carry its committed
        // economic audit identity; do not infer completion from X alone.
        if ($intent['paid']===0 && (!is_string($case['result']['uuid_operational_event']??null)
            || $case['result']['uuid_operational_event']==='')) return false;
        $academic=$case['result']['academic']??[];
        if (!in_array($academic['moodle_status']??null,['REVOKED','NOT_ENROLLED','NOT_APPLICABLE'],true)
            || !in_array($academic['legacy_status']??null,['CANCELLED','ALREADY_CANCELLED'],true)
            || !is_string($academic['uuid_academic_event']??null) || $academic['uuid_academic_event']==='') return false;
        $identity=[];
        foreach (['ID','ANY','MES','CURS','Grup','usuari','CORREU'] as $field) {
            if (!array_key_exists($field,$row)) return false;
            $identity[$field]=$row[$field];
        }
        if ($intent['notes']!=='') $identity['notes']=$intent['notes'];
        $identity['original_idpag']=(int)$row['IDPAG'];
        if ($final) $identity['final_claim']=true;
        $key=self::fingerprint([$job['request_id'],$actor,$intent['reason'],$identity]);
        return ($row['QUI_BAIXA']??null)===$actor
            && is_string($row['OBSERVACIONS']??null)
            && substr_count($row['OBSERVACIONS'],'[SIF_UC006:')===1
            && preg_match('/\\[SIF_UC006:'.preg_quote($key,'/').':[01][01]\\]/',$row['OBSERVACIONS'])===1;
    }

    private static function one(PDO $db,string $sql,array $args): ?array
    {
        $q=$db->prepare($sql);
        $q->execute($args);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        self::ensure(count($rows)<=1);
        return $rows[0]??null;
    }

    private static function fingerprint(array $row): string
    {
        return hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));
    }

    public static function batchBinding(array $handoff,int $id,string $actor):array
    {
        $manifest=$handoff['manifest']??null;
        self::ensure(is_array($manifest) && ($manifest['actor']??null)===$actor
            && ($manifest['reason']??null)==='CURS ANUL·LAT' && ($manifest['target_state']??null)==='ANUL·LAT'
            && in_array($manifest['previous_state']??null,['ACTIU','PENDENT'],true)
            && is_array($manifest['children']??null) && array_is_list($manifest['children']));
        $digest=$manifest['digest']??null;unset($manifest['digest']);
        self::ensure(is_string($digest) && hash_equals($digest,hash('sha256',json_encode($manifest,JSON_THROW_ON_ERROR))));
        $op=$manifest['operation_id']??null;$event=$manifest['event_uuid']??null;$edition=$manifest['edition_id']??null;
        self::ensure(is_string($op) && is_string($event) && is_string($edition) && $id>0);
        $child='CUR010-'.hash('sha256',$op.':'.$id);$matches=0;$last=0;
        foreach ($manifest['children'] as $entry) {
            self::ensure(is_array($entry) && is_int($entry['enrollment_id']??null)
                && $entry['enrollment_id']>$last && ($entry['original_state']??null)==='0'
                && ($entry['child_key']??null)==='CUR010-'.hash('sha256',$op.':'.$entry['enrollment_id']));
            $last=$entry['enrollment_id'];
            if ($last===$id) $matches++;
        }
        $request='CANCEL-'.substr(hash('sha256','CUR010:UC006:'.$event.':'.$child),0,32);
        self::ensure($matches===1 && ($handoff['child_key']??null)===$child && ($handoff['baixa_request']??null)===$request);
        return self::restoreBatchBinding(['operation_id'=>$op,'event_uuid'=>$event,'manifest_digest'=>$digest,
            'edition_id'=>$edition,'child_key'=>$child,'baixa_request'=>$request]);
    }

    private static function restoreBatchBinding(array $value):array
    {
        $patterns=['operation_id'=>'/^[a-f0-9]{32}$/D','event_uuid'=>'/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',
            'manifest_digest'=>'/^[a-f0-9]{64}$/D','edition_id'=>'/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',
            'child_key'=>'/^CUR010-[a-f0-9]{64}$/D','baixa_request'=>'/^CANCEL-[a-f0-9]{32}$/D'];
        self::ensure(count($value)===count($patterns));
        $out=[];
        foreach ($patterns as $key=>$pattern) {
            self::ensure(is_string($value[$key]??null) && preg_match($pattern,$value[$key])===1);
            $out[$key]=$value[$key];
        }
        return $out;
    }

    public static function assertBatchJob(?array $job,?array $binding):void
    {
        if ($job===null) return;
        $saved=json_decode((string)($job['decision_json']??''),true,32,JSON_THROW_ON_ERROR);
        self::ensure(is_array($saved));
        $intent=self::restoreIntent($saved,(string)($job['input_hash']??''));
        $stored=$intent['course_cancellation']??null;
        self::ensure($stored===$binding && ($binding===null || ($job['request_id']??null)===$binding['baixa_request']),
            'La baixa pertany a un altre circuit. Recupera el lot original.');
    }

    public static function readBatchProgress(PDO $web,array $handoff,int $id,string $actor):array
    {
        if (getenv('SIF_ENV')!=='development' || $web->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw new DomainException('CUR010 WEB journal unavailable');
        $binding=self::batchBinding($handoff,$id,$actor);
        $identity=self::one($web,'SELECT DNI FROM inscripcions WHERE ID=?',[$id]);
        self::ensure($identity!==null);
        $row=self::one($web,self::SOURCE,[$id,$identity['DNI']]);
        self::ensure($row!==null && (int)$row['ID']===$id
            && [(string)$row['ANY'],(string)$row['MES'],(string)$row['CURS']]===explode(':',$binding['edition_id'],3)
            && in_array($row['state'],['0','X'],true));
        $job=self::one($web,'SELECT * FROM '.self::TABLE.' WHERE enrollment_id=?',[$id]);
        self::assertBatchJob($job,$binding);
        if ($job===null) {
            self::ensure($row['state']==='0');
            $hint=self::one($web,'SELECT OBSERVACIONS FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ?',[$id,$identity['DNI']]);
            self::ensure($hint!==null);
            return ['row'=>$row+$hint,'job'=>null,'intent'=>null,'source_current'=>true];
        }
        self::ensure($job['actor']===$actor && (int)$job['enrollment_id']===$id);
        $intent=self::restoreIntent(json_decode($job['decision_json'],true,32,JSON_THROW_ON_ERROR),$job['input_hash']);
        $marker=self::one($web,'SELECT OBSERVACIONS,QUI_BAIXA FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ?',[$id,$identity['DNI']]);
        self::ensure($marker!==null);
        return ['row'=>$row+$marker,'job'=>$job,'intent'=>$intent,'source_current'=>self::fingerprint($row)===$job['source_hash']];
    }
}
