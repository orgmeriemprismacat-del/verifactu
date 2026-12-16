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
            return Cur010ActivationNoticeSnapshot::deliverAfterCommit($web,$command,$notices,
                $intranet,$operator,'development',null,
                static fn()=>throw new DomainException('CUR010_PAY_UNAVAILABLE'),
                static function(array $message) use($intranet):string {
                    $mail=MailSMTPComvive::prepareEnvelope($message,$intranet->getAuthSMTP_Secretaria());
                    return $mail->isPrepared()?'not_sent':'review';
                });
        };
        // Financial and PAY owners not yet wired: the academic operation is
        // allowed after explicit opt-in, student communications are not faked.
        return new IntranetCourseStateManager($db,$delivery);
    }
}
