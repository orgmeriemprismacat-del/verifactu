<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetCancellationModal.php';

/** Private cancellation composer. No HTTP entry point or outbox mutations.
 * The queue owner supplies a PENDING row. The QA sink deduplicates by key.
 */
final class IntranetCancellationQaMail
{
    private static function ensure(bool $valid): void
    {
        if (!$valid) throw new RuntimeException('Avís de baixa pendent de verificació',409);
    }

    /** A paid KEEP without rectification is only valid for a fully protected obligation.
     * Read the committed owner decision, including for previously queued messages. */
    private static function retained(PDO $sif,string $request,int $id,string $digest,int $paid): bool
    {
        $q=$sif->prepare("SELECT DECISION_JSON,RESULT_JSON FROM enrollment_cancellation_case
            WHERE REQUEST_ID=? AND ENROLLMENT_ID=? AND STATE IN ('COMMUNICATION_QUEUED','COMPLETED') LIMIT 2");
        $q->execute([$request,$id]);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) return false;
        $d=json_decode($rows[0]['DECISION_JSON'],true,16,JSON_THROW_ON_ERROR);
        $r=json_decode($rows[0]['RESULT_JSON'],true,16,JSON_THROW_ON_ERROR);
        return ($d['mode']??null)==='INTRA_2008' && ($d['input_hash']??null)===$digest
            && ($d['economic_action']??null)==='KEEP' && ($d['fiscal_action']??null)==='NO_FISCAL_EFFECT'
            && ($d['obligation_disposition']??null)==='RETAINED'
            && is_int($d['protected_cents']??null) && $d['protected_cents']>0
            && $d['protected_cents']===($d['price_cents']??null)
            && ($d['paid']??null)===$paid && ($d['keep']??null)===$paid
            && ($d['refund']??null)===0 && ($d['hold']??null)===0 && ($d['skip']??null)===false
            && ($r['refund_confirmed']??null)===false && array_key_exists('reservation_id',$r)
            && $r['reservation_id']===null;
    }

    /** The QA sink can still drain v1 messages queued before the domain change. */
    private static function internalRecipient(string $target,mixed $stored): string
    {
        $local=$target==='INSCRIPCIONS'?'inscripcions':'resguard.secretaria';
        $legacy=hash('sha256',$local.'@prisma.cat');
        return $stored===$legacy ? $legacy : hash('sha256',$local.'@formacio.prisma.cat');
    }

    public static function prepare(PDO $web,array $row,?PDO $sif=null): array
    {
        self::ensure(getenv('SIF_ENV')==='development' && getenv('INTRA_CANCELLATION_2008_QA')==='1');
        return self::compose($web,$row,$sif,false);
    }

    /** Resolve the natural recipient only inside the private PRE worker. */
    public static function preparePre(PDO $web,array $row,PDO $sif): array
    {
        self::ensure(PHP_SAPI==='cli' && getenv('SIF_ENV')==='preproduction'
            && \Prisma\Sif\Service\TransitionalBusinessRuntime::individualCancellation()
            && !$web->inTransaction() && !$sif->inTransaction());
        \Prisma\Sif\Service\TransitionalCronEnvironment::assertConnectedDatabases($sif,$web);
        $mail=self::compose($web,$row,$sif,true);
        $payload=json_decode($row['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
        $id=$payload['enrollment_id'];
        if (str_starts_with($payload['request_id'],'CANCEL-')) {
            $stmt=$sif->prepare("SELECT COUNT(*) FROM enrollment_cancellation_case
                WHERE REQUEST_ID=? AND ENROLLMENT_ID=? AND STATE='COMPLETED'");
            $stmt->execute([$payload['request_id'],$id]);
            self::ensure((int)$stmt->fetchColumn()===1);
        }
        $target=$mail['target'];
        if ($target==='ALUMNE' || $target==='TUTOR') {
            $stmt=$web->prepare("SELECT CORREU,ANY,CURS,MES,Grup FROM inscripcions WHERE ID=? AND `INSC CURS`='X' LIMIT 2");
            $stmt->execute([$id]);
            $people=$stmt->fetchAll(PDO::FETCH_ASSOC);
            self::ensure(count($people)===1);
            require_once __DIR__.'/IntranetCancellationCommand.php';
            $address=$target==='ALUMNE' ? strtolower(trim($people[0]['CORREU']))
                : IntranetCancellationCommand::tutorAddress($web,$people[0],$row['RECIPIENT_HASH']);
        } else {
            $address=match($target) {
                'RESGUARD','RESGUARD_TUTOR'=>'resguard.secretaria@formacio.prisma.cat',
                'INSCRIPCIONS'=>'inscripcions@formacio.prisma.cat'
            };
        }
        self::ensure(filter_var($address,FILTER_VALIDATE_EMAIL)!==false
            && hash_equals($row['RECIPIENT_HASH'],hash('sha256',$address)));
        return $mail+['to'=>$address];
    }

    private static function compose(PDO $web,array $row,?PDO $sif,bool $pre): array
    {
        self::ensure(($row['STATUS']??null)==='PENDING' && ($row['TEMPLATE_VERSION']??null)==='v1');
        $payload=json_decode($row['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
        self::ensure(($payload['environment']??'development')===getenv('SIF_ENV'));
        $request=$payload['request_id']??'';
        if(is_string($request)&&str_starts_with($request,'SPECIALIST-')){
            self::ensure($sif!==null);
            return self::specialist($web,$sif,$row,$payload,$pre);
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
            self::ensure(getenv($pre?'SIF_CANCELLATION_2008_PAID':'INTRA_CANCELLATION_2008_PAID')==='1'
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
            $retained=$paid>0 && $choice==='KEEP' && ($payload['fiscal_decision']??null)==='NO_FISCAL_EFFECT'
                && $sif!==null && $sif!==$web && self::retained($sif,$request,$id,$jobs[0]['input_hash'],$paid);
            self::ensure(($intent['skip']??null)===false && !isset($payload['destination'])
                && ($payload['economic_decision']??null)===($paid || $signedZero ? $choice : 'NO_RETURN')
                && ($retained || ($signedZero
                    ? in_array($payload['fiscal_decision']??null,['NO_FISCAL_EFFECT','RECTIFICATION_COMPLETED'],true)
                    : ($payload['fiscal_decision']??null)===($paid ? 'RECTIFICATION_COMPLETED' : 'NO_FISCAL_EFFECT')))
                && filter_var(trim($e['CORREU']),FILTER_VALIDATE_EMAIL)!==false);
        } else {
            self::ensure(($payload['environment']??null)===getenv('SIF_ENV') && $target!=='ALUMNE'
                && $row['TEMPLATE_CODE']===($tutor?'INTRA_BAIXA_TUTOR':'INTRA_BAIXA_ALUMNE'));
        }
        [$type,$expected]=match($target) {
            'ALUMNE'=>['ALUMNE',hash('sha256',strtolower(trim($e['CORREU'])))],
            'TUTOR'=>['TUTOR',$hash],
            'RESGUARD','RESGUARD_TUTOR','INSCRIPCIONS'=>['SECRETARIA',self::internalRecipient($target,$row['RECIPIENT_HASH']??null)],
            default=>throw new RuntimeException('Destinació no vàlida',409)
        };
        self::ensure(($row['RECIPIENT_TYPE']??null)===$type && hash_equals($expected,$row['RECIPIENT_HASH']??''));
        $mail=IntranetCancellationModal::message($e,$paid,$choice,$refund,$tutor);
        return ['target'=>$target,'subject'=>$mail['subject'],'html'=>$mail['body'].$mail['signature']];
    }

    private static function specialist(PDO $web,PDO $sif,array $row,array $payload,bool $pre):array
    {
        self::ensure($sif!==$web&&getenv($pre?'SIF_CANCELLATION_2008_PAID':'INTRA_CANCELLATION_2008_PAID')==='1');
        $id=$payload['enrollment_id']??null;
        self::ensure(is_int($id)&&$id>0);
        $q=$sif->prepare('SELECT approval_hash,approval_json,ack_json FROM individual_specialist_cancellation WHERE enrollment_id=? LIMIT 2');
        $q->execute([$id]);$jobs=$q->fetchAll(PDO::FETCH_ASSOC);
        self::ensure(count($jobs)===1&&is_string($jobs[0]['ack_json'])&&$jobs[0]['ack_json']!=='');
        $a=json_decode($jobs[0]['approval_json'],true,64,JSON_THROW_ON_ERROR);
        $messages=\Prisma\Sif\Service\IndividualSpecialistCancellationNotices::messages($a,$jobs[0]['approval_hash']);
        $target=$payload['destination']??'';$m=$messages[$target]??null;
        self::ensure(is_array($m)&&$payload==$m['payload']);
        if (in_array($target,['RESGUARD','RESGUARD_TUTOR','INSCRIPCIONS'],true)) {
            $m['recipient_hash']=self::internalRecipient($target,$row['RECIPIENT_HASH']??null);
        }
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
