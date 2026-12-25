<?php
declare(strict_types=1);

/** CUR-010: composition only. No academic/economic writer, no new journal. */
final class CourseStatusPreviewBridge
{
    private const DEPENDENCIES = [
        'IntranetCourseStateCommand.php', 'IntranetCourseStateManager.php',
        'CourseCancellationImpactReader.php', 'CourseCancellationPreview.php',
        'CourseCancellationPreviewView.php',
    ];

    public static function available(): bool
    {
        foreach (self::DEPENDENCIES as $file) {
            if (!is_file(__DIR__.'/'.$file) || is_link(__DIR__.'/'.$file)) return false;
        }
        return true;
    }

    /** Reuse the private WEB read identity, never an academic writer credential. */
    private static function readConnection(): PDO
    {
        if (getenv('SIF_ENV') !== 'development') throw new RuntimeException('DEV_REQUIRED',503);
        $dsn = (string)(getenv('SIF_LEGACY_DB_DSN') ?: '');
        if (!str_starts_with($dsn,'mysql:')) throw new RuntimeException('WEB_READ_UNAVAILABLE',503);
        $parts=[];
        foreach (explode(';',substr($dsn,6)) as $part) {
            if ($part==='') continue;
            if (!str_contains($part,'=')) throw new RuntimeException('WEB_READ_UNAVAILABLE',503);
            [$key,$value]=array_map('trim',explode('=',$part,2));
            if (!in_array($key,['host','port','dbname','charset'],true) || isset($parts[$key]))
                throw new RuntimeException('WEB_READ_UNAVAILABLE',503);
            $parts[$key]=$value;
        }
        $host=$parts['host']??'';
        $port=$parts['port']??'3306';
        $user=(string)(getenv('SIF_LEGACY_DB_USER')?:'');
        $password=getenv('SIF_LEGACY_DB_PASSWORD');
        if (($parts['dbname']??'')!=='web_dev' || $host==='' || str_contains($host,"\0")
            || $user==='' || !is_string($password) || $password==='' || !ctype_digit($port) || (int)$port<1 || (int)$port>65535
            || ($parts['charset']??'utf8mb4')!=='utf8mb4')
            throw new RuntimeException('WEB_READ_UNAVAILABLE',503);
        $db = new PDO('mysql:host='.$host.';port='.$port.';dbname=web_dev;charset=utf8mb4',
            $user,$password,[
                PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES=>false,
                PDO::ATTR_PERSISTENT=>false,
            ]);
        if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'web_dev') throw new RuntimeException('WEB_READ_UNAVAILABLE',503);
        return $db;
    }

    public static function run(array $server,string $body): array
    {
        if (!self::available()) throw new RuntimeException('COURSE_STATUS_DEPENDENCY_REQUIRED',503);
        require_once __DIR__.'/IntranetCourseStateCommand.php';
        // Same actor, exact READ + WRITE, origin and scoped CSRF as the owner.
        $actor=IntranetCourseStateCommand::authorize($server);
        $input=IntranetCourseStateCommand::parse($body);
        // Deliberate hard fence. Even a forged or replayed confirm never reaches a writer.
        if ($input['action']!=='preview_cancellation')
            throw new RuntimeException('COURSE_STATUS_EXECUTION_BLOCKED',503);
        if (session_status()===PHP_SESSION_ACTIVE) session_write_close();
        require_once __DIR__.'/CourseCancellationImpactReader.php';
        require_once __DIR__.'/CourseCancellationPreviewView.php';
        $web=self::readConnection();
        $port=new class($web) implements IntranetCourseCancellationPort {
            public function __construct(private PDO $web) {}
            public function preview(array $command): array
            {
                if ($this->web->inTransaction()) throw new RuntimeException('READ_SNAPSHOT_REQUIRED',503);
                // No writes even if the configured read identity were overprivileged.
                $this->web->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
                if (!$this->web->beginTransaction()) throw new RuntimeException('READ_SNAPSHOT_REQUIRED',503);
                try {
                    $edition=$command['edition'];
                    $stmt=$this->web->prepare('SELECT '.chr(96).'ANY'.chr(96).', MES, CURS, ESTAT FROM curs WHERE '.chr(96).'ANY'.chr(96).'=? AND MES=? AND CURS=?');
                    $stmt->execute(array_values($edition));
                    $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
                    $expected=['ACTIU'=>'1','PENDENT'=>'P'][$command['from']]??null;
                    if ($expected===null || count($rows)!==1 ||
                        [(string)$rows[0]['ANY'],(string)$rows[0]['MES'],(string)$rows[0]['CURS']]!==array_values($edition)
                        || (string)$rows[0]['ESTAT']!==$expected)
                        throw new RuntimeException('STALE_EDITION',409);
                    $source=(new CourseCancellationImpactReader($this->web))->source(
                        (int)$edition['any'],$edition['mes'],$edition['curs']);
                    if (($source['edition']['state']??null)!==$expected)
                        throw new RuntimeException('STALE_EDITION',409);
                    $plan=CourseCancellationPreview::build($source);
                    return [
                        'status'=>'PREVIEW_ONLY','execution_allowed'=>false,
                        'fingerprint'=>$plan['fingerprint'],
                        'html'=>renderCourseCancellationPreview($plan),
                    ];
                } finally {
                    if ($this->web->inTransaction()) $this->web->rollBack();
                }
            }
            public function confirm(array $command,string $requestId,string $fingerprint): array
            {
                throw new RuntimeException('COURSE_STATUS_EXECUTION_BLOCKED',503);
            }
        };
        // No ordinary handler, notice port, writer readiness or execution port.
        $manager=new IntranetCourseStateManager($web,null,null,$port);
        return $manager->previewCancellation($actor,$input['edition'],$input['from']);
    }
}
