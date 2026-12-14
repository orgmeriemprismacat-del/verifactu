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

    public static function prepare(PDO $web,array $row): array
    {
        self::ensure(getenv('SIF_ENV')==='development' && getenv('INTRA_CANCELLATION_2008_QA')==='1'
            && ($row['STATUS']??null)==='PENDING' && ($row['TEMPLATE_VERSION']??null)==='v1');
        $payload=json_decode($row['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
        $request=$payload['request_id']??'';
        $id=$payload['enrollment_id']??null;
        self::ensure(is_int($id) && $id>0 && is_string($request) && preg_match('/^CANCEL-[a-f0-9]{32}$/D',$request)===1
            && ($row['CORRELATION_ID']??null)==='CANCELLATION|'.$request);
        $q=$web->prepare("SELECT j.decision_json,i.NOM,i.COGNOMS,i.CORREU,i.Grup FROM intra_course_cancellation_2008 j
            JOIN inscripcions i ON i.ID=j.enrollment_id
            WHERE j.request_id=? AND j.enrollment_id=? AND j.phase='COMPLETE' AND i.`INSC CURS`='X' LIMIT 2");
        $q->execute([$request,$id]);
        $jobs=$q->fetchAll(PDO::FETCH_ASSOC);
        self::ensure(count($jobs)===1);
        $intent=json_decode($jobs[0]['decision_json'],true,16,JSON_THROW_ON_ERROR);
        $e=$intent['mail']??null;
        self::ensure(is_array($e) && !empty($e['author']) && ($intent['choice']??null)==='NO_PAYMENT'
            && ($intent['paid']??null)===0 && ($intent['refund']??null)===0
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
                && ($payload['economic_decision']??null)==='NO_RETURN'
                && ($payload['fiscal_decision']??null)==='NO_FISCAL_EFFECT'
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
        $mail=IntranetCancellationModal::message($e,0,'NO_PAYMENT',0,$tutor);
        return ['target'=>$target,'subject'=>$mail['subject'],'html'=>$mail['body'].$mail['signature']];
    }
}
