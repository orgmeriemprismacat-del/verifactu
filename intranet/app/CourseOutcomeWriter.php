<?php
declare(strict_types=1);
require_once __DIR__.'/CourseOutcomeReader.php';
require_once __DIR__.'/IntranetStudentEditAudit.php';
/** Independent DEV-only CERTIFICAT writer, no SMTP and no fiscal writes. */
final class CourseOutcomeWriter {
    public static function enabled(): bool {
        return getenv('SIF_ENV')==='development' && getenv('INTRA_COURSE_OUTCOME_WRITE_ENABLED')==='1'
            && strlen((string)getenv('INTRA_STUDENT_EDIT_AUDIT_SECRET'))>=32
            && function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')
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
        if ($db->exec("SET SESSION sql_mode=CONCAT_WS(',',NULLIF(@@SESSION.sql_mode,''),'STRICT_ALL_TABLES')")===false) throw new RuntimeException('WRITER_SQL_MODE',503);
        return $db;
    }
    public static function canChange(string $mode,string $grade): bool {
        return ($mode==='superat' && $grade==='failed') || ($mode==='no-superat' && $grade==='passed');
    }
    /** Once generated or actually issued, only the dedicated certificate correction process may change it. */
    public const UNISSUED_GUARD = "AND i.GENERAT=0 AND (i.`OBS CERT` IS NULL OR TRIM(i.`OBS CERT`)='')";
    public static function canCorrect(array $row): bool {
        return array_key_exists('GENERAT',$row) && (string)$row['GENERAT']==='0'
            && array_key_exists('OBS_CERT',$row) && trim((string)$row['OBS_CERT'])==='';
    }
    public static function apply(int $id,array $filters,string $actor): void {
        if (!self::enabled()) throw new RuntimeException('WRITER_DISABLED',503);
        $rows=CourseOutcomeReader::search($filters,$id);
        if (count($rows)!==1 || !self::canCorrect($rows[0]) || !self::canChange($filters[3],$rows[0]['grade'])) throw new RuntimeException('STALE_OR_GRADE',409);
        $row=$rows[0]; $desired=$filters[3]==='superat'?'no aprovat':'';
        if (!is_string($row['DNI']??null)||trim($row['DNI'])==='') throw new RuntimeException('IDENTITY_UNAVAILABLE',409);
        $db=self::connect();
        // Legacy inscripcions may be MyISAM. A real durable intention must
        // precede the CAS; rollback cannot be used as evidence of no update.
        if ($db->inTransaction()||!$db->getAttribute(PDO::ATTR_AUTOCOMMIT)
            || $db->query("SELECT ENGINE FROM information_schema.tables
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='intra_student_edit_audit'")->fetchColumn()!=='InnoDB') {
            throw new RuntimeException('AUDIT_UNAVAILABLE',503);
        }
        $request=bin2hex(random_bytes(16));
        $audit=IntranetStudentEditAudit::envelope((string)getenv('INTRA_STUDENT_EDIT_AUDIT_SECRET'),
            $request,$actor,$id,'enrollment',$row['DNI'],['certificat'=>[
                'old'=>$row['CERTIFICAT'],'value'=>$desired,'moodle_grade'=>$row['grade']
            ]]);
        $intent=$db->prepare("INSERT INTO intra_student_edit_audit
            (request_key,actor,enrollment_id,scope,fields_json,nonce_hex,encrypted_change,outcome)
            VALUES (?,?,?,'enrollment',?,?,?,'UNKNOWN')");
        if (!$intent->execute([$request,$actor,$id,$audit['fields'],$audit['nonce'],$audit['ciphertext']])
            || $intent->rowCount()!==1) throw new RuntimeException('AUDIT_UNAVAILABLE',503);
        // From here, any interruption leaves UNKNOWN for manual reconciliation.
        $sql="UPDATE inscripcions i SET CERTIFICAT=? WHERE i.ID=? AND i.ANY=? AND i.MES=? AND i.CURS=? AND i.Grup=? AND BINARY i.USUARI=BINARY ? AND BINARY i.DNI=BINARY ? AND i.`INSC CURS`='1' AND i.CURS NOT LIKE '%0%' AND i.correu_curs_superat=0 AND (BINARY i.CERTIFICAT <=> BINARY ?) AND ".CourseOutcomeReader::predicate($filters[3])." ".CourseOutcomeReader::GUARD." ".self::UNISSUED_GUARD;
        $stmt=$db->prepare($sql);
        if (!$stmt->execute([$desired,$id,$row['ANY'],$row['MES'],$row['CURS'],$row['Grup'],$row['USUARI'],$row['DNI'],$row['CERTIFICAT']])
                || !in_array($stmt->rowCount(),[0,1],true)) throw new RuntimeException('OUTCOME_UNKNOWN',503);
        $outcome=$stmt->rowCount()===1?'APPLIED':'CONFLICT';
        $finish=$db->prepare("UPDATE intra_student_edit_audit SET outcome=?,finished_at=CURRENT_TIMESTAMP
                WHERE request_key=? AND outcome='UNKNOWN'");
        if (!$finish->execute([$outcome,$request])||$finish->rowCount()!==1) throw new RuntimeException('OUTCOME_UNKNOWN',503);
        if ($outcome==='CONFLICT') throw new RuntimeException('STALE',409);
    }
}
