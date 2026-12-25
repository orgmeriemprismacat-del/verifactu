<?php
declare(strict_types=1);
require_once __DIR__.'/CourseOutcomeReader.php';
require_once __DIR__.'/TransitionalLegacyWriterGuard.php';
/** Independent DEV-only CERTIFICAT writer, no SMTP and no fiscal writes. */
final class CourseOutcomeWriter {
    public static function enabled(): bool {
        return getenv('SIF_ENV')==='development' && getenv('INTRA_COURSE_OUTCOME_WRITE_ENABLED')==='1'
            && is_string(getenv('INTRA_COURSE_OUTCOME_WRITE_DSN')) && getenv('INTRA_COURSE_OUTCOME_WRITE_DSN')!==''
            && is_string(getenv('INTRA_COURSE_OUTCOME_WRITE_USER')) && getenv('INTRA_COURSE_OUTCOME_WRITE_USER')!==''
            && is_string(getenv('INTRA_COURSE_OUTCOME_WRITE_PASSWORD')) && getenv('INTRA_COURSE_OUTCOME_WRITE_PASSWORD')!=='';
    }
    private static function connect(): PDO {
        if (!self::enabled()) throw new RuntimeException('WRITER_DISABLED',503);
        $dsn=(string)getenv('INTRA_COURSE_OUTCOME_WRITE_DSN');
        $user=(string)getenv('INTRA_COURSE_OUTCOME_WRITE_USER');
        if (strcasecmp($user,(string)getenv('SIF_LEGACY_DB_USER'))===0 || strcasecmp($user,(string)getenv('SIF_DB_USER'))===0) throw new RuntimeException('WRITER_USER',503);
        if (!str_starts_with($dsn,'mysql:')) throw new RuntimeException('WRITER_DSN',503);
        $opts=[];
        foreach(explode(';',substr($dsn,6)) as $part) {
            $kv=explode('=',$part,2);
            if(count($kv)!==2 || !in_array($kv[0],['host','port','dbname','charset'],true) || isset($opts[$kv[0]]) || $kv[1]==='') throw new RuntimeException('WRITER_DSN',503);
            $opts[$kv[0]]=$kv[1];
        }
        if (($opts['dbname']??null)!=='web_dev' || ($opts['charset']??null)!=='utf8mb4' || !isset($opts['host'])) throw new RuntimeException('WRITER_DSN',503);
        if (isset($opts['port']) && (!ctype_digit($opts['port']) || (int)$opts['port']<1 || (int)$opts['port']>65535)) throw new RuntimeException('WRITER_DSN',503);
        $db=new PDO($dsn,$user,(string)getenv('INTRA_COURSE_OUTCOME_WRITE_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
        if ($db->query('SELECT DATABASE()')->fetchColumn()!=='web_dev') throw new RuntimeException('WRITER_DB',503);
        return $db;
    }
    public static function canChange(string $mode,string $grade): bool {
        return ($mode==='superat' && $grade==='failed') || ($mode==='no-superat' && $grade==='passed');
    }
    public static function apply(int $id,array $filters): void {
        if (!self::enabled()) throw new RuntimeException('WRITER_DISABLED',503);
        $rows=CourseOutcomeReader::search($filters,$id);
        if (count($rows)!==1 || !self::canChange($filters[3],$rows[0]['grade'])) throw new RuntimeException('STALE_OR_GRADE',409);
        $row=$rows[0]; $desired=$filters[3]==='superat'?'no aprovat':'';
        $db=self::connect();
        $db->beginTransaction();
        try {
            // Share the physical edition row with CUR010 admission. The
            // statement and admission check use this very same transaction.
            if (TransitionalLegacyWriterGuard::requested()) {
                $admission=$db->prepare('SELECT CUR010_ADMISSION_REQUEST FROM curs WHERE `ANY`=? AND MES=? AND CURS=? FOR SHARE');
                $admission->execute([$row['ANY'],$row['MES'],$row['CURS']]);
                $markers=$admission->fetchAll(PDO::FETCH_COLUMN);
                if ($markers!==[null]) throw new RuntimeException('CUR010_EDITION_EXCLUDED',409);
            }
            $sql="UPDATE inscripcions i SET CERTIFICAT=? WHERE i.ID=? AND i.ANY=? AND i.MES=? AND i.CURS=? AND i.Grup=? AND BINARY i.USUARI=BINARY ? AND i.`INSC CURS`='1' AND i.CURS NOT LIKE '%0%' AND i.correu_curs_superat=0 AND (BINARY i.CERTIFICAT <=> BINARY ?) AND ".CourseOutcomeReader::predicate($filters[3])." ".CourseOutcomeReader::GUARD;
            $stmt=$db->prepare($sql);
            $stmt->execute([$desired,$id,$row['ANY'],$row['MES'],$row['CURS'],$row['Grup'],$row['USUARI'],$row['CERTIFICAT']]);
            if ($stmt->rowCount()!==1) throw new RuntimeException('STALE',409);
            $db->commit();
        } catch(Throwable $e) { if($db->inTransaction()) $db->rollBack(); throw $e; }
    }
}
