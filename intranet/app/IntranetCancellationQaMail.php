<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetCancellationModal.php';

/** Trusted QA worker only. No HTTP entry point, SMTP address or outbox mutations.
 * The queue owner supplies a PENDING row. The QA sink deduplicates by key.
 */
final class IntranetCancellationQaMail
{
    private static function ensure(bool $valid): void
    {
        if (!$valid) throw new RuntimeException('Avís de baixa pendent de verificació',409);
    }

    public static function prepare(PDO $web,array $row,?PDO $sif=null): array
    {
        self::ensure(getenv('SIF_ENV')==='development' && getenv('INTRA_CANCELLATION_2008_QA')==='1'
            && ($row['STATUS']??null)==='PENDING' && ($row['TEMPLATE_VERSION']??null)==='v1');
        $payload=json_decode($row['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
        $request=$payload['request_id']??'';
        if(is_string($request)&&str_starts_with($request,'SPECIALIST-')){
            self::ensure($sif!==null);
            return self::specialist($web,$sif,$row,$payload);
        }
        $id=$payload['enrollment_id']??null;
        self::ensure(is_int($id) && $id>0 && is_string($request) && preg_match('/^CANCEL-[a-f0-9]{32}$/D',$request)===1
            && ($row['CORRELATION_ID']??null)==='CANCELLATION|'.$request);
        $q=$web->prepare("SELECT j.decision_json,j.input_hash,i.NOM,i.COGNOMS,i.CORREU,i.Grup FROM intra_course_cancellation_2008 j
            JOIN inscripcions i ON i.ID=j.enrollment_id
            WHERE j.request_id=? AND j.enrollment_id=? AND j.phase='COMPLETE' AND i.`INSC CURS`='X' LIMIT 2");
        $q->execute([$request,$id]);
        $jobs=$q->fetchAll(PDO::FETCH_ASSOC);
        self::ensure(count($jobs)===1);
        $intent=json_decode($jobs[0]['decision_json'],true,16,JSON_THROW_ON_ERROR);
        $e=$intent['mail']??null;
        $paid=$intent['paid']??null;
        $choice=$intent['choice']??null;
        $refund=$intent['refund']??null;
        self::ensure(is_int($paid) && $paid>=0 && is_int($refund) && $refund>=0 && $refund<=$paid);
        $signedZero=$paid===0 && isset($payload['plan_hash']);
        if ($paid===0) self::ensure($choice==='NO_PAYMENT' && $refund===0);
        if ($paid>0 || $signedZero) {
            self::ensure(getenv('INTRA_CANCELLATION_2008_PAID')==='1'
                && ($signedZero || in_array($choice,['KEEP','REFUND_PARTIAL','REFUND_TOTAL','REVIEW'],true))
                && preg_match('/^[a-f0-9]{64}$/D',$jobs[0]['input_hash']??'')===1);
            if ($signedZero) self::ensure($intent['keep']===0 && $intent['hold']===0);
            $plan=hash('sha256',json_encode([$request,$jobs[0]['input_hash'],$choice,$paid,$refund,
                $intent['keep'],$intent['hold'],$intent['skip'],$intent['notices']['tutor_hash']],JSON_THROW_ON_ERROR));
            self::ensure(hash_equals($plan,$payload['plan_hash']??''));
        }
        self::ensure(is_array($e) && !empty($e['author'])
            && ($e['student_hash']??null)===hash('sha256',json_encode([$jobs[0]['NOM'],$jobs[0]['COGNOMS'],
                $jobs[0]['CORREU'],$jobs[0]['Grup']],JSON_THROW_ON_ERROR)));
        foreach (['NOM','COGNOMS','CORREU','Grup'] as $field) $e[$field]=$jobs[0][$field];
        $student=($row['TEMPLATE_CODE']??null)==='ENROLLMENT_CANCELLATION_RESULT';
        $target=$student?'ALUMNE':($payload['destination']??'');
        $key='NOTIFY|ENROLLMENT_CANCELLATION|'.$request.($student?'':'|'.$target);
        self::ensure(($row['IDEMPOTENCY_KEY']??null)===$key);
        $tutor=in_array($target,['TUTOR','RESGUARD_TUTOR'],true);
        $hash=$intent['notices']['tutor_hash']??null;
        if ($tutor) self::ensure(is_string($hash) && preg_match('/^[a-f0-9]{64}$/D',$hash)===1 && !empty($e['course']['TUTOR_NOM']));
        if ($student) {
            self::ensure(($intent['skip']??null)===false && !isset($payload['destination'])
                && ($payload['economic_decision']??null)===($paid || $signedZero ? $choice : 'NO_RETURN')
                && ($signedZero
                    ? in_array($payload['fiscal_decision']??null,['NO_FISCAL_EFFECT','RECTIFICATION_COMPLETED'],true)
                    : ($payload['fiscal_decision']??null)===($paid ? 'RECTIFICATION_COMPLETED' : 'NO_FISCAL_EFFECT'))
                && filter_var(trim($e['CORREU']),FILTER_VALIDATE_EMAIL)!==false);
        } else {
            self::ensure(($payload['environment']??null)==='development' && $target!=='ALUMNE'
                && $row['TEMPLATE_CODE']===($tutor?'INTRA_BAIXA_TUTOR':'INTRA_BAIXA_ALUMNE'));
        }
        [$type,$expected]=match($target) {
            'ALUMNE'=>['ALUMNE',hash('sha256',strtolower(trim($e['CORREU'])))],
            'TUTOR'=>['TUTOR',$hash],
            'RESGUARD','RESGUARD_TUTOR'=>['SECRETARIA',hash('sha256','resguard.secretaria@prisma.cat')],
            'INSCRIPCIONS'=>['SECRETARIA',hash('sha256','inscripcions@prisma.cat')],
            default=>throw new RuntimeException('Destinació no vàlida',409)
        };
        self::ensure(($row['RECIPIENT_TYPE']??null)===$type && hash_equals($expected,$row['RECIPIENT_HASH']??''));
        $mail=IntranetCancellationModal::message($e,$paid,$choice,$refund,$tutor);
        return ['target'=>$target,'subject'=>$mail['subject'],'html'=>$mail['body'].$mail['signature']];
    }

    private static function specialist(PDO $web,PDO $sif,array $row,array $payload):array
    {
        self::ensure($sif!==$web&&getenv('INTRA_CANCELLATION_2008_PAID')==='1');
        $id=$payload['enrollment_id']??null;
        self::ensure(is_int($id)&&$id>0);
        $q=$sif->prepare('SELECT approval_hash,approval_json,ack_json FROM individual_specialist_cancellation WHERE enrollment_id=? LIMIT 2');
        $q->execute([$id]);$jobs=$q->fetchAll(PDO::FETCH_ASSOC);
        self::ensure(count($jobs)===1&&is_string($jobs[0]['ack_json'])&&$jobs[0]['ack_json']!=='');
        $a=json_decode($jobs[0]['approval_json'],true,64,JSON_THROW_ON_ERROR);
        $messages=\Prisma\Sif\Service\IndividualSpecialistCancellationNotices::messages($a,$jobs[0]['approval_hash']);
        $target=$payload['destination']??'';$m=$messages[$target]??null;
        self::ensure(is_array($m)&&$payload==$m['payload']);
        foreach(['idempotency_key','template_code','template_version','recipient_type','recipient_hash','correlation_id'] as $field)
            self::ensure(($row[strtoupper($field)]??null)===$m[$field]);
        $q=$web->prepare("SELECT NOM,COGNOMS,CORREU,Grup,QUI_BAIXA,MOTIU_BAIXA FROM inscripcions WHERE ID=? AND `INSC CURS`='X' LIMIT 2");
        $q->execute([$id]);$people=$q->fetchAll(PDO::FETCH_ASSOC);
        self::ensure(count($people)===1&&$people[0]['QUI_BAIXA']===$a['binding']['actor']
            &&$people[0]['MOTIU_BAIXA']===$a['intent']['reason']);
        $e=$a['notice']['mail'];$person=$people[0];
        self::ensure(($e['student_hash']??null)===hash('sha256',json_encode([$person['NOM'],$person['COGNOMS'],
            $person['CORREU'],$person['Grup']],JSON_THROW_ON_ERROR)));
        foreach(['NOM','COGNOMS','CORREU','Grup'] as $field)$e[$field]=$person[$field];
        $mail=IntranetCancellationModal::specialistMessage($e,in_array($target,['TUTOR','RESGUARD_TUTOR'],true));
        return ['target'=>$target,'subject'=>$mail['subject'],'html'=>$mail['body'].$mail['signature']];
    }
}
