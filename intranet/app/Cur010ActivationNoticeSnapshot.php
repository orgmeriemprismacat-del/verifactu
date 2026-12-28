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
        if ($intent['type']==='ARCHIVE_PENDING') {
            // No invented tutor or student identity. This is the edition-only
            // intent selected inside the committed academic transaction.
            $row=[];
        } elseif ($intent['type']==='STUDENT_ACTIVATED') {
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
        if ($i['type']==='ARCHIVE_PENDING') {
            if ($payment!==null || $r!==[]) throw new DomainException('CUR010_SNAPSHOT_REVIEW');
            return $snapshot;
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
            || ($payment['enrollment_id']??null)!==$id || ($payment['idpag']??null)!==(string)$r['IDPAG']
            || ($payment['enrollment_type']??null)!==(string)$r['TIPUS_INSC']) {
            throw new DomainException('CUR010_PAYMENT_SNAPSHOT_REVIEW');
        }
        foreach (['paid_cents','total_cents','outstanding_cents'] as $field) {
            if (!is_int($payment[$field]??null) || $payment[$field]<0) {
                throw new DomainException('CUR010_PAYMENT_SNAPSHOT_REVIEW');
            }
        }
        if ($payment['outstanding_cents']!==max(0,$payment['total_cents']-$payment['paid_cents']) || ($payment['paid_cents']>0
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

    /**
     * Recover the original date labels using Intranet's own opening-date
     * calculation and Date formatter. The clock is explicit for deterministic
     * tests; production callers use the current Europe/Madrid calendar day.
     */
    public static function dates(array $read, object $intranet, ?DateTimeImmutable $now = null): array
    {
        require_once __DIR__ . '/Date.php';
        $edition=$read['edition'];
        $day=(string)$edition['DATAI'];
        $zone=new DateTimeZone('Europe/Madrid');
        $start=DateTimeImmutable::createFromFormat('!Y-m-d',$day,$zone);
        if (!$start || $start->format('Y-m-d')!==$day) {
            throw new DomainException('CUR010_DATE_REVIEW');
        }
        $editionMonth=(string)$edition['ANY'].'-'.(string)$edition['MES'].'-01';
        $month=DateTimeImmutable::createFromFormat('!Y-m-d',$editionMonth,$zone);
        if (!$month || $month->format('Y-m-d')!==$editionMonth) {
            throw new DomainException('CUR010_DATE_REVIEW');
        }
        $opening=$intranet->getDataObertura($day);
        $openingDate=is_string($opening)?DateTimeImmutable::createFromFormat('!Y-m-d',$opening,$zone):false;
        if (!$openingDate || $openingDate->format('Y-m-d')!==$opening) {
            throw new DomainException('CUR010_DATE_REVIEW');
        }
        $date=new Date($day);
        $monthDate=new Date($editionMonth);
        // Existing Date::getDiaSetmana indexes 1..7 into a 0..6 array.
        // Preserve the original labels without its Sunday undefined index.
        $weekday=$openingDate->format('w')==='0'?'Diumenge':(new Date($opening))->getDiaSetmana();
        $today=($now??new DateTimeImmutable('now',$zone))->setTimezone($zone)->format('Y-m-d');
        return ['start_date'=>$day,'month_text'=>$monthDate->getNomMesArticle(),
            'start_date_text'=>$date->getPronomEl().$date->getDataLlarga(),
            'start_date_label'=>$date->getDataLlarga(),
            'opening_text'=>$today===$day?'En breu':$weekday,
            'decision_day'=>strtolower($weekday)];
    }

    /** Original sender, names and operator signature, without credentials in the plan. */
    public static function mailProfile(object $intranet, object $operator,bool $batchCancellation=false): array
    {
        $auth=$intranet->getAuthSMTP_Secretaria();
        if (!is_array($auth) || !is_string($auth[0]??null)
            || !filter_var($auth[0],FILTER_VALIDATE_EMAIL)
            || !is_string($auth[2]??null) || trim($auth[2])==='') {
            throw new DomainException('CUR010_MAIL_PROFILE_REVIEW');
        }
        $given=self::signatureText($operator->getNom());
        $surname=self::signatureText($operator->getCognom());
        $name=trim($given.' '.$surname);
        $department=self::signatureText($operator->getDepart());
        if ($batchCancellation&&($name===''||$department==='')) {
            // The batch is sent by the configured Secretariat account, not
            // an invented individual. The operation retains its real actor.
            $name=$auth[2];
            $department='Secretaria';
        }
        if ($name==='' || $department==='') {
            throw new DomainException('CUR010_MAIL_PROFILE_REVIEW');
        }
        return ['secretary'=>$auth[0],'secretary_name'=>$auth[2],
            'signature_name'=>$name,'signature_department'=>$department,
            'archive'=>'resguard.secretaria@formacio.prisma.cat',
            'support'=>'suport@prisma.cat','it'=>'suport.informatic@prisma.cat'];
    }

    /** Existing authenticated profiles may carry Text, plain strings or an
     * absent surname. Never coerce arbitrary objects, arrays or controls. */
    private static function signatureText(mixed $value):string
    {
        if (is_object($value) && is_callable([$value,'get'])) $value=$value->get();
        if ($value===null) return '';
        if (!is_string($value) || preg_match('/[\x00-\x1f\x7f]/',$value))
            throw new DomainException('CUR010_MAIL_PROFILE_REVIEW');
        return trim($value);
    }

    /** Prepare from the original application services, not duplicated date/mail configuration. */
    public static function prepareFromIntranet(CourseStatusCommunicationPlanner $planner,array $read,
        object $intranet,object $operator,?array $payment,string $environment,callable $resolvePaymentLink,
        ?DateTimeImmutable $now=null): array
    {
        return self::prepare($planner,$read,self::dates($read,$intranet,$now),
            self::mailProfile($intranet,$operator),$payment,$environment,$resolvePaymentLink);
    }

    /**
     * Ordinary CUR-010, same request AFTER the manager's commit. The selection
     * is in memory; no notification ledger, worker or browser-supplied plan.
     * The shared payment reader and PAY resolver are used only for students.
     * The caller supplies the approved environment delivery policy/transport:
     * accepted=natural SMTP, qa=QA acceptance, not_sent=no attempt,
     * review=uncertain/partial result. Never send natural mail in DEV.
     */
    public static function deliverAfterCommit(PDO $web,array $command,array $notices,
        object $intranet,object $operator,string $environment,
        ?callable $readPayment,callable $resolvePaymentLink,callable $deliverEnvelope,?callable $assertEditionFence=null): array
    {
        require_once __DIR__.'/CourseStatusCommunicationPlanner.php';
        if ($web->inTransaction()) throw new LogicException('CUR010_POSTCOMMIT_REQUIRED');
        $schema=match($environment) {
            'development'=>'web_dev','preproduction'=>'web_pre',
            default=>throw new DomainException('CUR010_MAIL_ENVIRONMENT_REVIEW'),
        };
        if (getenv('SIF_ENV')!==$environment || $web->query('SELECT DATABASE()')->fetchColumn()!==$schema)
            throw new DomainException('CUR010_MAIL_ENVIRONMENT_REVIEW');
        // PHP casts numeric array keys to integers; the legacy state is a string.
        $states=array_flip(self::STATES);
        $target=isset($states[$command['to']??''])?(string)$states[$command['to']]:null;
        $origin=isset($states[$command['from']??''])?(string)$states[$command['from']]:null;
        $edition=$command['edition']??[];
        $checkpoint=static function()use($web,$command,$assertEditionFence):bool {
            return $assertEditionFence===null || $assertEditionFence($web,$command)===true;
        };
        $matches=static function(PDO $db,array $intent) use($command,$target,$origin,$edition,$checkpoint):bool {
            return $db->inTransaction() && $checkpoint()
                && in_array($target,['1','P'],true) && $origin!==null && $origin!==$target
                && ($intent['event_id']??null)===($command['request_id']??null)
                && ($intent['target_state']??null)===$target && ($intent['previous_state']??null)===$origin
                && [(string)($intent['year']??''),$intent['month']??null,$intent['course']??null]
                    ===[$edition['any']??null,$edition['mes']??null,$edition['curs']??null];
        };
        $readCurrent=static function(array $intent) use($web,$matches,$checkpoint):array {
            if (!$checkpoint() || $web->inTransaction() || !$web->beginTransaction()) throw new LogicException('CUR010_READ_REQUIRED');
            try {
                $read=self::read($web,$intent,$matches);
                if (!$checkpoint() || !$web->commit()) throw new RuntimeException('CUR010_READ_FAILED');
                return $read;
            } catch (Throwable $e) {
                if ($web->inTransaction()) $web->rollBack();
                throw $e;
            }
        };
        $applyAck=static function(array $intent,array $read) use($web,$matches,$checkpoint):string {
            if (!$checkpoint() || $web->inTransaction() || !$web->beginTransaction()) throw new LogicException('CUR010_ACK_REQUIRED');
            try {
                $result=Cur010ActivationPendingEffects::stageAcceptedNotice($web,$intent,
                    static function(PDO $tx,array $i) use($read,$matches):bool {
                        // Re-read the same recipient before updating an original flag.
                        return self::read($tx,$i,$matches)===$read;
                    });
                if (!$checkpoint() || !$web->commit()) throw new RuntimeException('CUR010_ACK_FAILED');
                return $result;
            } catch (Throwable $e) {
                if ($web->inTransaction()) $web->rollBack();
                throw $e;
            }
        };
        $planner=new CourseStatusCommunicationPlanner();
        $report=['accepted'=>0,'qa'=>0,'review'=>0,'not_sent'=>0];
        $pendingTutors=[];
        $pendingCount=0;
        $seen=[];
        foreach ($notices as $intent) {
            $result='review';
            if (($intent['type']??null)==='TUTOR_PENDING') ++$pendingCount;
            try {
                Cur010ActivationPendingEffects::validateIntent($intent);
                if (isset($seen[$intent['key']])) throw new DomainException('CUR010_DUPLICATE_NOTICE');
                $seen[$intent['key']]=true;
                $read=$readCurrent($intent);
                $student=$intent['type']==='STUDENT_ACTIVATED';
                if ($student && $readPayment===null) { ++$report['not_sent']; continue; }
                $payment=$student?$readPayment($read):null;
                $plan=self::prepareFromIntranet($planner,$read,$intranet,$operator,$payment,
                    $environment,$resolvePaymentLink);
                $statuses=[];
                $studentAccepted=false;
                foreach ($plan['messages'] as $message) {
                    // Short fresh WEB read, released before PAY/SMTP. No claim
                    // of a durable ABA fence or automatic replay after a crash.
                    if ($readCurrent($intent)!==$read || !$checkpoint()) { $statuses[]='review'; break; }
                    try {
                        $status=$deliverEnvelope($message);
                        if (!in_array($status,['accepted','qa','review','not_sent'],true)
                            || ($environment==='development' && $status==='accepted')
                            || $web->inTransaction()) throw new DomainException('CUR010_MAIL_RESULT_REVIEW');
                    } catch (Throwable $e) {
                        if ($web->inTransaction()) $web->rollBack();
                        $status='review';
                    }
                    $statuses[]=$status;
                    if ($student && $message['recipient_role']==='STUDENT' && $status==='accepted')
                        $studentAccepted=true;
                }
                $all=count($statuses)===count($plan['messages']) && $statuses!==[]
                    && count(array_unique($statuses))===1;
                $result=$all?$statuses[0]:'review';
                // A failed archive copy does not make an already accepted
                // student message unsent. Never blindly resend that student.
                if ($studentAccepted && !in_array($applyAck($intent,$read),['APPLIED','ALREADY_APPLIED'],true))
                    $result='review';
                if ($intent['type']==='TUTOR_PENDING' && $result==='accepted')
                    $pendingTutors[]=[$intent,$read];
            } catch (Throwable $e) {
                if ($web->inTransaction()) $web->rollBack();
                $result='review';
            }
            ++$report[$result];
        }
        // avisar_tutor belongs to the edition, not each tutor. Set it once,
        // only after the whole original PENDENT tutor batch was accepted.
        if ($pendingCount>0 && count($pendingTutors)===$pendingCount) {
            try {
                foreach ($pendingTutors as [$intent,$read])
                    if ($readCurrent($intent)!==$read) throw new DomainException('CUR010_TUTOR_REVIEW');
                [$intent,$read]=$pendingTutors[0];
                if (!in_array($applyAck($intent,$read),['APPLIED','ALREADY_APPLIED'],true))
                    throw new DomainException('CUR010_TUTOR_ACK_REVIEW');
            } catch (Throwable $e) {
                $report['accepted']-=$pendingCount;
                $report['review']+=$pendingCount;
            }
        }
        return $report;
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
