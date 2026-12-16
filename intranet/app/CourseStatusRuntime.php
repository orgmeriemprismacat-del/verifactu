<?php
declare(strict_types=1);

/** Private DEV composition. No new DB, queue, role or runtime activation. */
final class CourseStatusRuntime
{
    /** Configuration readiness only; not a claim that SQL grants or mail work. */
    public static function configured(): bool
    {
        if (getenv('SIF_ENV')!=='development'
            || getenv('INTRA_COURSE_STATE_WRITE_ENABLED')!=='1') return false;
        foreach (['DSN','USER','PASSWORD'] as $suffix)
            if (trim((string)getenv('INTRA_COURSE_STATE_WEB_WRITE_'.$suffix))==='') return false;
        foreach (['IntranetCourseStateCommand.php','IntranetCourseStateManager.php',
            'Cur010ActivationPendingEffects.php','Cur010ActivationNoticeSnapshot.php',
            'CourseStatusCommunicationPlanner.php','MailSMTPComvive.php','MailConfig.php'] as $file)
            if (!is_file(__DIR__.'/'.$file) || is_link(__DIR__.'/'.$file)) return false;
        return true;
    }

    private static function connection(): PDO
    {
        if (!self::configured()) throw new RuntimeException('COURSE_STATUS_EXECUTION_BLOCKED',503);
        $dsn=(string)getenv('INTRA_COURSE_STATE_WEB_WRITE_DSN');
        $user=(string)getenv('INTRA_COURSE_STATE_WEB_WRITE_USER');
        if (!str_starts_with($dsn,'mysql:')) throw new RuntimeException('COURSE_STATUS_WRITER_INVALID',503);
        $parts=[];
        foreach (explode(';',substr($dsn,6)) as $part) {
            if ($part==='') continue;
            if (!str_contains($part,'=')) throw new RuntimeException('COURSE_STATUS_WRITER_INVALID',503);
            [$key,$value]=array_map('trim',explode('=',$part,2));
            if (!in_array($key,['host','port','dbname','charset'],true) || $value==='' || isset($parts[$key]))
                throw new RuntimeException('COURSE_STATUS_WRITER_INVALID',503);
            $parts[$key]=$value;
        }
        if (($parts['dbname']??null)!=='web_dev' || ($parts['charset']??null)!=='utf8mb4'
            || empty($parts['host']) || preg_match('/[\x00-\x20]/',$parts['host'])
            || (isset($parts['port']) && (!ctype_digit($parts['port']) || (int)$parts['port']<1 || (int)$parts['port']>65535)))
            throw new RuntimeException('COURSE_STATUS_WRITER_INVALID',503);
        foreach (['SIF_LEGACY_DB_USER','SIF_LEGACY_INTRANET_DB_USER','SIF_DB_USER'] as $key)
            if (strcasecmp($user,(string)getenv($key))===0)
                throw new RuntimeException('COURSE_STATUS_WRITER_INVALID',503);
        $db=new PDO($dsn,$user,(string)getenv('INTRA_COURSE_STATE_WEB_WRITE_PASSWORD'),[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false,
            PDO::ATTR_PERSISTENT=>false, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        ]);
        if ($db->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
            throw new RuntimeException('COURSE_STATUS_WRITER_INVALID',503);
        return $db;
    }

    public static function manager(Usuari $operator): IntranetCourseStateManager
    {
        require_once __DIR__.'/IntranetCourseStateManager.php';
        $db=self::connection();
        // Keep the original application context, but do not load or access the
        // legacy WEB credentials unless they point to the same DEV server.
        // On DEV this composition prepares, never actually sends natural mail.
        $delivery=static function(PDO $web,array $command,array $notices) use($operator):array {
            require_once __DIR__.'/LegacyConnexioWeb.php';
            $legacy=new LegacyConnexioWeb();
            $dsn=(string)getenv('INTRA_COURSE_STATE_WEB_WRITE_DSN');
            preg_match('/(?:^mysql:|;)host=([^;]+)/',$dsn,$host);
            if ($legacy->nomBD!=='web_dev' || ($host[1]??null)!==$legacy->servidor)
                return ['accepted'=>0,'qa'=>0,'review'=>0,'not_sent'=>count($notices)];
            require_once __DIR__.'/Intranet.php';
            require_once __DIR__.'/Cur010ActivationNoticeSnapshot.php';
            require_once __DIR__.'/MailSMTPComvive.php';
            $intranet=new Intranet(serialize($operator));
            require_once __DIR__.'/SifInternalApiClient.php';
            [$actor,$roles]=SifAuthenticatedActor::fromUser($operator);
            // One authenticated read per student; the response and URL stay
            // private to this request. Reset before each call, including failure.
            $prepared=null;
            $readPayment=static function(array $read) use($actor,$roles,&$prepared):array {
                $prepared=null;
                $i=$read['intent'];$r=$read['recipient'];
                $identity=['operation_id'=>$i['event_id'],'year'=>(string)$i['year'],
                    'month'=>$i['month'],'course_code'=>$i['course'],'enrollment_id'=>(string)$r['ID'],
                    'idpag'=>(string)$r['IDPAG'],'recipient_sha256'=>hash('sha256',strtolower(trim((string)$r['CORREU'])))];
                $response=(new SifInternalApiClient())->prepareCourseActivationNotice($actor,$roles,$identity);
                $result=$response['result']??null;$snapshot=$result['snapshot']??null;
                if (($response['ok']??null)!==true || ($response['read_only']??null)!==true
                    || ($response['_http_status']??null)!==200 || !is_array($result) || !is_array($snapshot)
                    || ($result['recipient_sha256']??null)!==$identity['recipient_sha256']
                    || ($snapshot['operation_id']??null)!==$identity['operation_id']
                    || ($snapshot['edition_id']??null)!==$identity['year'].$identity['course_code'].$identity['month']
                    || ($snapshot['enrollment_id']??null)!==$identity['enrollment_id']
                    || ($snapshot['idpag']??null)!==$identity['idpag']
                    || ($snapshot['enrollment_type']??null)!==(string)$r['TIPUS_INSC']
                    || !is_int($snapshot['outstanding_cents']??null) || $snapshot['outstanding_cents']<0
                    || ($snapshot['outstanding_cents']>0?!is_string($result['url']??null):($result['url']??null)!==null))
                    throw new DomainException('CUR010_PAY_REVIEW');
                $prepared=$result;
                return $snapshot;
            };
            $resolve=static function(array $scope,string $environment) use(&$prepared):string {
                if ($environment!=='development' || !is_array($prepared)
                    || !is_array($prepared['snapshot']??null) || !is_string($prepared['url']??null))
                    throw new DomainException('CUR010_PAY_REVIEW');
                foreach (['operation_id','edition_id','enrollment_id','idpag','enrollment_type',
                    'total_cents','paid_cents','outstanding_cents'] as $field)
                    if (($scope[$field]??null)!==($prepared['snapshot'][$field]??null))
                        throw new DomainException('CUR010_PAY_REVIEW');
                if (!is_string($scope['student_email']??null)
                    || !hash_equals($prepared['recipient_sha256'],hash('sha256',strtolower(trim($scope['student_email'])))))
                    throw new DomainException('CUR010_PAY_REVIEW');
                return $prepared['url'];
            };
            return Cur010ActivationNoticeSnapshot::deliverAfterCommit($web,$command,$notices,
                $intranet,$operator,'development',$readPayment,$resolve,
                static function(array $message) use($intranet):string {
                    $mail=MailSMTPComvive::prepareEnvelope($message,$intranet->getAuthSMTP_Secretaria());
                    return $mail->isPrepared()?'not_sent':'review';
                });
        };
        // No real DEV SMTP: failure/absence of PAY or mail is reported
        // independently after the academic commit, never a fake acceptance.
        return new IntranetCourseStateManager($db,$delivery);
    }
}
