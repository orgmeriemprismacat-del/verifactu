<?php
declare(strict_types=1);

require_once __DIR__.'/IntranetCourseChangePreview.php';
require_once __DIR__.'/CanviCursMail.php';

/** UC071 private source of notice data. Read the actual committed WEB rows,
 * not the browser preview or a caller-provided address. The original signed
 * approval must independently bind the exact resulting digest. */
final class IntranetCourseChangeNoticeData
{
    private const INSCRIPTIONS='inscripcions@formacio.prisma.cat';
    private const RECEIPT='resguard.secretaria@formacio.prisma.cat';

    private static function check(bool $valid):void
    {
        if (!$valid) throw new DomainException('REVIEW: course change notice data differs');
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        self::check($q->execute($args));
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function one(PDO $db,string $sql,array $args):array
    {
        $rows=self::rows($db,$sql,$args);
        self::check(count($rows)===1);
        return $rows[0];
    }

    private static function date(string $value,string $format):DateTimeImmutable
    {
        $d=DateTimeImmutable::createFromFormat('!'.$format,$value,new DateTimeZone('Europe/Madrid'));
        self::check($d!==false&&$d->format($format)===$value);
        return $d;
    }

    /** The historical routing is preserved as natural recipient bindings.
     * The separate DEV transport must route these to its configured QA sink. */
    public static function recipients(string $state,DateTimeImmutable $end,DateTimeImmutable $at,
        bool $student,string $email,?string $tutorEmail):array
    {
        $r=[];
        if (CanviCursMail::avisTutor($state,$end,$at)) {
            self::check(is_string($tutorEmail)&&filter_var($tutorEmail,FILTER_VALIDATE_EMAIL)!==false);
            $r['tutor-origen']=$tutorEmail;
            $r['resguard-tutor']=self::RECEIPT;
        }
        if ($student) {
            self::check(filter_var($email,FILTER_VALIDATE_EMAIL)!==false);
            $r['alumne']=$email;
            $r['inscripcions']=self::INSCRIPTIONS;
            $r['resguard-alumne']=self::RECEIPT;
        }
        return $r;
    }

    private const ENROLLMENT_SQL='SELECT ID,IDPAG,DNI,NOM,COGNOMS,CORREU,TELEFON,ANY,MES,CURS,Grup,PERENNE,`INSC CURS` AS state
            FROM inscripcions WHERE ID=?';

    private static function dev(PDO $db):void
    {
        self::check(getenv('SIF_ENV')==='development'
            &&$db->getAttribute(PDO::ATTR_ERRMODE)===PDO::ERRMODE_EXCEPTION
            &&$db->query("SELECT DATABASE()='web_dev'")->fetchColumn()==1);
    }

    private static function originalRequest(PDO $db,array $request,int $origin,int $idpag):array
    {
        self::check($origin>0&&$idpag>0&&(int)($request['source_id']??0)===$origin
            &&(int)($request['source_idpag']??0)===$idpag);
        $fresh=self::one($db,'SELECT source_idpag,operation_key,input_hash,reviewed_input,actor,created_at
            FROM intra_course_change_request_2007 WHERE source_id=?',[$origin]);
        self::check((int)$fresh['source_idpag']===$idpag
            &&$fresh['operation_key']===$request['operation_key']&&$fresh['input_hash']===$request['input_hash']
            &&$fresh['actor']===$request['actor']);
        $input=json_decode((string)$fresh['reviewed_input'],true,16,JSON_THROW_ON_ERROR);
        self::check(is_array($input)&&is_array($input['target']??null)&&is_array($input['draft']??null));
        $d=$input['draft'];$t=$input['target'];
        self::check(is_bool($d['skip']??null)&&is_int($d['kind']??null)&&in_array($d['kind'],[0,1,2,3,4],true)
            &&is_int($t['year']??null)&&is_string($t['month']??null)&&is_string($t['course']??null));
        // Same immutable input identity used by the command and SIF driver.
        ksort($d,SORT_STRING);
        $input=['target'=>['year'=>$t['year'],'month'=>$t['month'],'course'=>$t['course']],'draft'=>$d];
        $hash=hash('sha256',json_encode(['UC071_REQUEST_V1',$fresh['actor'],$origin,$idpag,$input],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        self::check(hash_equals($fresh['input_hash'],$hash));
        return [$fresh,$input];
    }

    /** Bind the exact WEB jornada across review, locked execution and notices. */
    public static function eventScope(array $row):string
    {
        $scope=[];
        foreach (['year','month','course','title','start','end','hours','price_reference'] as $key) {
            $value=$row[$key]??null;
            self::check((is_string($value)||is_int($value))&&trim((string)$value)!=='');
            $scope[]=(string)$value;
        }
        $start=self::date(substr($scope[4],0,10),'Y-m-d');
        $end=self::date(substr($scope[5],0,10),'Y-m-d');
        self::check($end>=$start);
        return hash('sha256',json_encode(['UC071_JORNADA_V1',$scope],JSON_THROW_ON_ERROR));
    }

    /** Source-only execution binding, on the WEB writer's transaction.
     * A MyISAM or competing course row cannot establish a locked identity. */
    public static function lockedSourceEvent(mysqli $db,array $edition,string $marker):void
    {
        self::check(preg_match('/^[a-f0-9]{64}$/D',$marker)===1);
        $engines=$db->query("SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema=DATABASE() AND table_name IN ('curs','jornades') AND ENGINE='InnoDB'")->fetch_row();
        self::check((int)($engines[0]??0)===2);
        self::check($db->execute_query('SELECT 1 FROM curs WHERE ANY=? AND MES=? AND CURS=? LIMIT 1 FOR SHARE',
            $edition)->num_rows===0);
        $rows=$db->execute_query('SELECT ANY AS `year`,MES AS `month`,CODI_CURS AS course,TITOL AS title,
            DATAI AS start,DATAF AS `end`,HORES AS hours,ID_PREU AS price_reference
            FROM jornades WHERE ANY=? AND MES=? AND CODI_CURS=? LIMIT 2 FOR SHARE',$edition)->fetch_all(MYSQLI_ASSOC);
        self::check(count($rows)===1&&[(string)$rows[0]['year'],(string)$rows[0]['month'],(string)$rows[0]['course']]
            ===array_map('strval',$edition)&&hash_equals($marker,self::eventScope($rows[0])));
    }

    private static function sourceEvent(PDO $db,array $edition,string $marker):array
    {
        self::check(preg_match('/^[a-f0-9]{64}$/D',$marker)===1
            &&self::rows($db,'SELECT 1 FROM curs WHERE ANY=? AND MES=? AND CURS=? LIMIT 1',$edition)===[]);
        $event=self::one($db,'SELECT ANY AS `year`,MES AS `month`,CODI_CURS AS course,TITOL AS title,
            DATAI AS start,DATAF AS `end`,HORES AS hours,ID_PREU AS price_reference
            FROM jornades WHERE ANY=? AND MES=? AND CODI_CURS=? LIMIT 2',$edition);
        self::check([(string)$event['year'],(string)$event['month'],(string)$event['course']]
            ===array_map('strval',$edition)&&hash_equals($marker,self::eventScope($event)));
        return $event;
    }

    private static function edition(array $row):array
    {
        return [(int)$row['ANY'],(string)$row['MES'],(string)$row['CURS']];
    }

    private static function targetEdition(array $input):array
    {
        return [$input['target']['year'],$input['target']['month'],$input['target']['course']];
    }

    /** Independent approver can calculate the notice digest BEFORE UC071
     * registers an event, closes the original or creates a destination.
     * The owner will compare it against real committed rows after closure.
     * No generated identity, approval, personal data or send is returned.
     * Caller owns a consistent read transaction on WEB DEV. */
    public static function originalDigest(PDO $db,array $request):string
    {
        self::dev($db);
        self::check($db->inTransaction());
        $origin=(int)($request['source_id']??0);$idpag=(int)($request['source_idpag']??0);
        [$fresh,$input]=self::originalRequest($db,$request,$origin,$idpag);
        $o=self::one($db,self::ENROLLMENT_SQL,[$origin]);
        self::check((int)$o['ID']===$origin&&(int)$o['IDPAG']===$idpag
            &&in_array($o['state'],['0','1'],true));
        if (isset($input['draft']['source_event_scope'])) self::check($o['state']==='0'&&(string)$o['PERENNE']==='0');
        return CanviCursMail::authorizedDataDigest(self::facts($db,$fresh,$input,$o,$o['state']));
    }

    /** Delivery always requires the real, closed origin and actual committed
     * destination. Approvers use originalDigest, never a fake closed row. */
    public static function snapshot(PDO $db,array $context,array $request):array
    {
        self::dev($db);
        $origin=$context['origin'];$destination=$context['destination'];
        [$fresh,$input]=self::originalRequest($db,$request,$origin,$context['origin_idpag']);
        self::check(in_array($context['source_state'],['0','1'],true));
        $o=self::one($db,self::ENROLLMENT_SQL,[$origin]);$t=self::one($db,self::ENROLLMENT_SQL,[$destination]);
        self::check($origin!==$destination&&$o['state']==='C'&&in_array($t['state'],['0','1'],true)
            &&(int)$o['IDPAG']===$context['origin_idpag']&&(int)$t['IDPAG']===$context['destination_idpag']
            &&$o['DNI']===$t['DNI']&&self::edition($t)===self::targetEdition($input));
        if (isset($input['draft']['source_event_scope'])) self::check($context['source_state']==='0'&&(string)$o['PERENNE']==='X');
        foreach (['NOM','COGNOMS','CORREU','TELEFON'] as $k) self::check($o[$k]===$t[$k]);
        return array_intersect_key($context,array_flip(['event','approval_sha256','projection_sha256','origin','destination','origin_idpag','destination_idpag']))
            +self::facts($db,$fresh,$input,$o,$context['source_state']);
    }

    /** Exactly the same original facts and timestamp for approval/delivery.
     * The delivery snapshot first proves the destination retained the person. */
    private static function facts(PDO $db,array $fresh,array $input,array $o,string $sourceState):array
    {
        self::check(trim((string)$o['DNI'])!==''&&trim((string)$o['NOM'].' '.(string)$o['COGNOMS'])!==''
            &&self::edition($o)!==self::targetEdition($input));
        $d=$input['draft'];
        $course='SELECT NOM_CURS AS title,DATAI AS start,DATAF AS end,CURS AS course,MES AS month
            FROM curs WHERE ANY=? AND MES=? AND CURS=? LIMIT 2';
        if (isset($d['source_event_scope'])) {
            self::check(is_string($d['source_event_scope'])&&$sourceState==='0'
                &&($d['fee']??null)===0&&($d['price']??null)===($d['expected'][0]??null));
            $source=self::sourceEvent($db,self::edition($o),$d['source_event_scope']);
        } else $source=self::one($db,$course,self::edition($o));
        $edition=self::targetEdition($input);
        if (array_key_exists('event_scope',$d)) {
            self::check(is_string($d['event_scope'])&&self::rows($db,$course,$edition)===[]);
            $target=self::one($db,'SELECT ANY AS `year`,MES AS `month`,CODI_CURS AS course,TITOL AS title,
                DATAI AS start,DATAF AS end,HORES AS hours,ID_PREU AS price_reference
                FROM jornades WHERE ANY=? AND MES=? AND CODI_CURS=? LIMIT 2',$edition);
            self::check(hash_equals($d['event_scope'],self::eventScope($target)));
        } else $target=self::one($db,$course,$edition);
        self::check(trim((string)$source['title'])!==''&&trim((string)$target['title'])!=='');
        $end=self::date(substr((string)$source['end'],0,10),'Y-m-d');
        $at=self::date((string)$fresh['created_at'],'Y-m-d H:i:s');
        $tutors=isset($d['source_event_scope'])?[]:self::rows($db,"SELECT DISTINCT h.DNI_TUTOR,p.NOM,p.COGNOMS,p.MAIL_PRISMA
            FROM curs c JOIN aula a ON a.ID_AULA=c.ID_AULA
            JOIN rel_cuho r ON r.id_cuho=a.ID_CUHO JOIN honoraris h ON h.ID=r.id_hono
            LEFT JOIN personal p ON p.DNI=h.DNI_TUTOR
            WHERE c.ANY=? AND c.MES=? AND c.CURS=? AND a.AULA=? AND h.PERFIL='tutor' LIMIT 2",
            [...self::edition($o),(string)$o['Grup']]);
        $tutor=null;$tutorEmail=null;
        if (count($tutors)===1&&$tutors[0]['DNI_TUTOR']!=='GENERIC') {
            $r=$tutors[0];
            $tutor=trim((string)$r['NOM'].' '.(string)$r['COGNOMS']);
            $tutorEmail=trim((string)$r['MAIL_PRISMA']);
        }
        if (CanviCursMail::avisTutor($sourceState,$end,$at))
            self::check(is_string($tutor)&&$tutor!==''&&trim((string)$o['Grup'])!=='');
        $fields=IntranetCourseChangePreview::noticeFields($o,$source,$target,(string)$o['Grup'],$tutor);
        $recipients=self::recipients($sourceState,$end,$at,!$d['skip'],$fields['CORREU'],$tutorEmail);
        return ['kind'=>$d['kind'],'send_student'=>!$d['skip'],'fields'=>$fields,'recipients'=>$recipients,'end'=>$end,'at'=>$at];
    }

    public static function read(PDO $db,array $context,array $request):array
    {
        $snapshot=self::snapshot($db,$context,$request);
        self::check(is_string($context['notice_data_sha256']??null)
            &&hash_equals($context['notice_data_sha256'],CanviCursMail::authorizedDataDigest($snapshot)));
        return $snapshot+['approved'=>true];
    }
}
