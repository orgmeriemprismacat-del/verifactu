<?php
declare(strict_types=1);
require_once __DIR__ . '/Cur010ActivationPendingEffects.php';

/** Private read/format boundary for #2192 -> #2194. Not a queue or a sender. */
final class Cur010ActivationNoticeSnapshot
{
    private const STATES = ['0'=>'ANUL·LAT','1'=>'ACTIU','P'=>'PENDENT'];

    /** Local WEB read under the shared owner's current-event fence; no PAY/SMTP call. */
    public static function read(PDO $web, array $intent, callable $assertCurrent): array
    {
        Cur010ActivationPendingEffects::validateIntent($intent);
        $year=$intent['year']??null; $month=$intent['month']??null; $course=$intent['course']??null;
        $classroom=$intent['classroom_id']??null;
        if (!$web->inTransaction() || $web->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || !is_int($year) || $year<2000 || $year>2100 || !is_string($month)
            || !preg_match('/^(0[1-9]|1[0-2])$/D',$month) || !is_string($course)
            || !preg_match('/^[A-Za-z0-9_-]{1,50}$/D',$course) || !is_int($classroom) || $classroom<1) {
            throw new DomainException('CUR010_SNAPSHOT_REVIEW');
        }
        $edition=self::one($web,'SELECT `ANY`,MES,CURS,ESTAT,ID_AULA,NOM_CURS,DATAI FROM curs WHERE `ANY`=? AND MES=? AND CURS=? FOR UPDATE',[$year,$month,$course]);
        if ([(string)$edition['ANY'],(string)$edition['MES'],(string)$edition['CURS']]!==[(string)$year,$month,$course]
            || (string)$edition['ESTAT']!==$intent['target_state'] || (int)$edition['ID_AULA']!==$classroom
            || $assertCurrent($web,$intent)!==true || !$web->inTransaction()) {
            throw new DomainException('CUR010_SNAPSHOT_REVIEW');
        }
        if ($intent['type']==='STUDENT_ACTIVATED') {
            $row=self::one($web,'SELECT ID,`ANY`,MES,CURS,NOM,COGNOMS,DNI,CORREU,TELEFON,IDPAG,TIPUS_INSC,ENTITAT,`INSC CURS`,correu_pendent_inici,correu_pendent_inici_gen FROM inscripcions WHERE ID=? AND `ANY`=? AND MES=? AND CURS=? FOR UPDATE',[$intent['enrollment_id'],$year,$month,$course]);
            if ((int)$row['ID']!==$intent['enrollment_id'] || [(string)$row['ANY'],(string)$row['MES'],(string)$row['CURS']]!==[(string)$year,$month,$course]
                || !Cur010ActivationPendingEffects::studentEligible($row)) {
                throw new DomainException('CUR010_SNAPSHOT_REVIEW');
            }
        } else {
            $row=self::one($web,"SELECT DISTINCT p.DNI,p.NOM,p.COGNOMS,p.MAIL_PRISMA,p.MAIL_PERSONAL FROM aula a JOIN rel_cuho r ON a.ID_CUHO=r.id_cuho JOIN honoraris h ON r.id_hono=h.ID JOIN personal p ON h.DNI_TUTOR=p.DNI WHERE a.ID_AULA=? AND a.AULA='A' AND h.PERFIL='tutor' AND p.ESTAT=1 AND p.DNI=?",[$classroom,$intent['tutor_id']]);
            if ((string)$row['DNI']!==$intent['tutor_id'] || strtoupper(trim((string)$row['NOM']))==='PENDENT') {
                throw new DomainException('CUR010_SNAPSHOT_REVIEW');
            }
        }
        return ['intent'=>$intent,'edition'=>$edition,'recipient'=>$row];
    }

    /** Dates and mail profile come from existing Intranet/Workspace owners. Payment is an
     * authoritative read for this one enrollment, never A_PAGAR-PAGAMENT from WEB alone.
     * Call outside the academic write transaction, with current-event fencing at delivery.
     */
    public static function build(array $read, array $dates, array $mail, ?array $payment): array
    {
        $i=$read['intent']; $e=$read['edition']; $r=$read['recipient'];
        Cur010ActivationPendingEffects::validateIntent($i);
        if ([(string)$e['ANY'],(string)$e['MES'],(string)$e['CURS']]!==[(string)$i['year'],$i['month'],$i['course']]
            || (string)$e['ESTAT']!==$i['target_state'] || (int)$e['ID_AULA']!==$i['classroom_id']) {
            throw new DomainException('CUR010_SNAPSHOT_REVIEW');
        }
        $snapshot=[
            'operation_id'=>$i['event_id'],'edition_id'=>$i['year'].$i['course'].$i['month'],
            'year'=>(string)$i['year'],'month'=>$i['month'],'course_code'=>$i['course'],
            'classroom_id'=>$i['classroom_id'],'previous_state'=>self::STATES[$i['previous_state']],
            'target_state'=>self::STATES[$i['target_state']],'course_title'=>(string)$e['NOM_CURS'],
            'mail'=>$mail,'tutors'=>[],'students'=>[],
        ];
        // Date owner must bind labels to the same DATAI; never infer a date from POST.
        if (($dates['start_date']??null)!==(string)$e['DATAI']) {
            throw new DomainException('CUR010_DATE_REVIEW');
        }
        $required=['month_text','start_date_text'];
        if ($i['target_state']==='1') { $required[]='start_date_label'; }
        if ($i['type']==='TUTOR_PENDING') { $required[]='decision_day'; }
        if ($i['type']==='STUDENT_ACTIVATED') { $required[]='opening_text'; }
        foreach ($required as $field) {
            if (!is_string($dates[$field]??null) || trim($dates[$field])==='') {
                throw new DomainException('CUR010_DATE_REVIEW');
            }
            $snapshot[$field]=$dates[$field];
        }
        if ($i['type']!=='STUDENT_ACTIVATED') {
            if ($payment!==null || (string)$r['DNI']!==$i['tutor_id']) {
                throw new DomainException('CUR010_SNAPSHOT_REVIEW');
            }
            $snapshot['tutors'][]=['id'=>(string)$r['DNI'],'name'=>(string)$r['NOM'],'surname'=>(string)$r['COGNOMS'],
                'corporate_email'=>(string)$r['MAIL_PRISMA'],'personal_email'=>(string)$r['MAIL_PERSONAL']];
            return $snapshot;
        }
        $id=(string)$i['enrollment_id'];
        if ((string)$r['ID']!==$id || [(string)$r['ANY'],(string)$r['MES'],(string)$r['CURS']]!==[(string)$i['year'],$i['month'],$i['course']]
            || !Cur010ActivationPendingEffects::studentEligible($r)
            || $payment===null || ($payment['operation_id']??null)!==$i['event_id']
            || ($payment['edition_id']??null)!==$snapshot['edition_id']
            || ($payment['enrollment_id']??null)!==$id || ($payment['idpag']??null)!==(string)$r['IDPAG']) {
            throw new DomainException('CUR010_PAYMENT_SNAPSHOT_REVIEW');
        }
        foreach (['paid_cents','total_cents','outstanding_cents'] as $field) {
            if (!is_int($payment[$field]??null) || $payment[$field]<0) {
                throw new DomainException('CUR010_PAYMENT_SNAPSHOT_REVIEW');
            }
        }
        if ($payment['outstanding_cents']>$payment['total_cents'] || ($payment['paid_cents']>0
            && (!is_string($payment['payment_method_label']??null) || trim($payment['payment_method_label'])===''))) {
            throw new DomainException('CUR010_PAYMENT_SNAPSHOT_REVIEW');
        }
        $snapshot['students'][]=['id'=>$id,'payment_enrollment_id'=>$id,'pending_notice'=>true,
            'idpag'=>(string)$r['IDPAG'],'enrollment_type'=>(string)$r['TIPUS_INSC'],
            'name'=>(string)$r['NOM'],'surname'=>(string)$r['COGNOMS'],'document'=>(string)$r['DNI'],
            'email'=>(string)$r['CORREU'],'phone'=>(string)$r['TELEFON'],
            'paid_cents'=>$payment['paid_cents'],'total_cents'=>$payment['total_cents'],
            'outstanding_cents'=>$payment['outstanding_cents'],'payment_method_label'=>$payment['payment_method_label']??''];
        return $snapshot;
    }

    /** Use the actual #2194 renderer, not a local template copy. Preview only. */
    public static function preview(CourseStatusCommunicationPlanner $planner, array $read, array $dates, array $mail, ?array $payment): array
    {
        return $planner->previewActivationPendingIntent($read['intent'],self::build($read,$dates,$mail,$payment));
    }

    /**
     * Prepare the original envelopes after the shared owner has committed and
     * revalidated the event. PAY resolution stays with the authorized common
     * service, not in the WEB write transaction and not in this formatter.
     */
    public static function prepare(CourseStatusCommunicationPlanner $planner, array $read, array $dates, array $mail, ?array $payment, string $environment, callable $resolvePaymentLink): array
    {
        $plan=self::preview($planner,$read,$dates,$mail,$payment);
        return $planner->renderActivationPaymentLink($plan,$environment,$resolvePaymentLink);
    }

    private static function one(PDO $web,string $sql,array $args): array
    {
        $s=$web->prepare($sql);
        if (!$s || !$s->execute($args)) { throw new RuntimeException('CUR010_SNAPSHOT_READ_FAILED'); }
        $rows=$s->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1) { throw new DomainException('CUR010_SNAPSHOT_REVIEW'); }
        return $rows[0];
    }
}
