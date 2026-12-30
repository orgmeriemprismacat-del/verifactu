<?php
declare(strict_types=1);

/** DEV UC071 only. Existing WEB and INTRA accounts may have other legacy grants.
 * These exact native DML statements are the application boundary; a probe
 * uses EXPLAIN with bound parameters, NEVER a test write or rolled-back DML.
 * Qualify on the corresponding owner only; never accept SQL from a request. */
final class IntranetCourseChangeWebScope
{
    public const NOTICE_QUALIFICATION_REVISION='9.32-uc071';
    private const SQL = [
        'UNPAID_1'=> <<<'SQL'
UPDATE intra_course_change_2007 SET phase='UNPAID_MOODLE_ACKNOWLEDGED',unpaid_moodle=?
                            WHERE source_id=? AND phase='MOODLE_PENDING' AND unpaid_moodle IS NULL
SQL,
        'UNPAID_2'=> <<<'SQL'
INSERT INTO intra_course_change_2007
                        (source_id,request_hash,snapshot_hash,actor,old_idpag,new_idpag,phase,moodle_plan,unpaid_notice_context)
                        VALUES (?,?,?,?,?,?,'PAY_PENDING',?,?)
SQL,
        'UNPAID_3'=> <<<'SQL'
INSERT INTO inscripcions
                    (ANY,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,PERFIL,
                     Titulacio,TELEFON,A_PAGAR,FRACCIO,PAGAMENT,`DATA PAG`,FACTURA_RELACIONADA,
                     `INSC CURS`,TIPUS_INSC,OBSERVACIONS,COMENTARIS,pag_observacions,FRACCIONAT,
                     usuari,INSC_MAILING,CONEGUT,IDPAG,TIPUS_DESC,VALID_DESC)
                    SELECT ?,?,?,NOW(),NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,PERFIL,
                     Titulacio,TELEFON,?,0,0,NULL,FACTURA_RELACIONADA,
                     '0',TIPUS_INSC,CONCAT_WS(' ',OBSERVACIONS,?),COMENTARIS,pag_observacions,0,
                     usuari,INSC_MAILING,CONEGUT,?,TIPUS_DESC,VALID_DESC
                    FROM inscripcions WHERE ID=? AND IDPAG=? AND PAGAMENT=0 AND A_PAGAR=?
SQL,
        'UNPAID_4'=> <<<'SQL'
UPDATE inscripcions SET `INSC CURS`='C', PERENNE='X',
                    DATA_BAIXA=NOW(), QUI_BAIXA=?, MOTIU_BAIXA=CONCAT_WS(' ',MOTIU_BAIXA,?)
                    WHERE ID=? AND IDPAG=? AND PAGAMENT=0 AND `INSC CURS` IN ('0','1')
SQL,
        'UNPAID_5'=> <<<'SQL'
UPDATE intra_course_change_2007 SET phase='MOODLE_PENDING',target_id=?
                    WHERE source_id=? AND phase='PAY_PENDING'
SQL,
        'PAID_1'=> <<<'SQL'
INSERT INTO intra_course_change_2007
                    (source_id,request_hash,snapshot_hash,actor,old_idpag,new_idpag,phase,moodle_plan,paid_preparation)
                    VALUES (?,?,?,?,?,?,'PAID_PREPARED',?,?)
SQL,
        'PAID_2'=> <<<'SQL'
INSERT INTO inscripcions
                            (ANY,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,PERFIL,
                             Titulacio,TELEFON,A_PAGAR,FRACCIO,PAGAMENT,`DATA PAG`,
                             `INSC CURS`,TIPUS_INSC,OBSERVACIONS,COMENTARIS,pag_observacions,FRACCIONAT,
                             usuari,INSC_MAILING,CONEGUT,IDPAG,TIPUS_DESC,VALID_DESC,PERENNE)
                            SELECT ?,?,?,NOW(),NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,PERFIL,
                             Titulacio,TELEFON,?,0,0,NULL,'0',TIPUS_INSC,
                             CONCAT_WS(' ',OBSERVACIONS,?),COMENTARIS,pag_observacions,0,
                             usuari,INSC_MAILING,CONEGUT,?,TIPUS_DESC,VALID_DESC,'0'
                            FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ? AND IDPAG=? AND PAGAMENT=?
SQL,
        'PAID_3'=> <<<'SQL'
UPDATE intra_course_change_2007 SET target_id=?,paid_stage=?,phase='PAID_DESTINATION_STAGED'
                            WHERE source_id=? AND phase='PAID_PAY_BLOCKED' AND target_id IS NULL AND paid_stage IS NULL AND request_hash=?
SQL,
        'PAID_4'=> <<<'SQL'
UPDATE intra_course_change_2007 SET phase='PAID_PAY_BLOCKED'
                        WHERE source_id=? AND phase='PAID_PREPARED' AND target_id IS NULL AND request_hash=?
SQL,
        'PAID_5'=> <<<'SQL'
INSERT INTO inscripcions
                    (ANY,MES,CURS,DATA_INSC,NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,PERFIL,
                     Titulacio,TELEFON,A_PAGAR,FRACCIO,PAGAMENT,`DATA PAG`,FACTURA_RELACIONADA,
                     `INSC CURS`,TIPUS_INSC,OBSERVACIONS,FRACCIONAT,usuari,INSC_MAILING,CONEGUT,IDPAG,TIPUS_DESC,VALID_DESC)
                    SELECT ?,?,?,NOW(),NOM,COGNOMS,CORREU,DNI,ADRECA,Codi_Postal,Poblacio,PERFIL,
                     Titulacio,TELEFON,?,0,0,NULL,NULL,'0',TIPUS_INSC,?,0,usuari,INSC_MAILING,CONEGUT,?,TIPUS_DESC,VALID_DESC
                    FROM inscripcions WHERE ID=? AND IDPAG=? AND PAGAMENT=? AND A_PAGAR=?
SQL,
        'PAID_6'=> <<<'SQL'
UPDATE intra_course_change_2007 SET phase='PAID_DESTINATION_STAGED',target_id=?
                    WHERE source_id=? AND phase='PAID_PAY_BLOCKED' AND target_id IS NULL AND request_hash=?
SQL,
        'REQUEST_INSERT'=> <<<'SQL'
INSERT INTO intra_course_change_request_2007
                    (source_id,source_idpag,actor,operation_key,input_hash,reviewed_input,reviewed_amounts)
                    VALUES (?,?,?,?,?,?,?)
SQL,
        'COMPLETE_1'=> <<<'SQL'
UPDATE intra_course_change_2007 SET phase='COMPLETE',unpaid_notice_ack=?
                WHERE source_id=? AND target_id=? AND phase='UNPAID_MOODLE_ACKNOWLEDGED' AND unpaid_notice_ack IS NULL
SQL,
        'NOTICE_2'=> <<<'SQL'
UPDATE intra_dev.intra_course_change_notice_2007 SET progress=?,revision=revision+1
            WHERE event_id=? AND scope_sha256=? AND manifest=? AND revision=?
SQL,
        'NOTICE_1'=> <<<'SQL'
INSERT INTO intra_dev.intra_course_change_notice_2007(event_id,scope_sha256,manifest,revision,progress) VALUES (?,?,?,0,?)
SQL,
    ];

    public static function mutation(string $sql):string
    {
        if(!in_array($sql,self::SQL,true)) throw new RuntimeException('UC071 WEB mutation outside native scope',503);
        return $sql;
    }

    /** Exact statements checked in a fresh non-persistent DEV session. */
    public static function statements():array { return self::SQL; }

    private static function args(string $sql):array
    { return array_fill(0,substr_count($sql,'?'),'0'); }

    /** Only finite non-secret diagnostics leave this boundary. */
    private static function fail(string $stage,string $probe='',int $errno=0): never
    {
        throw new IntranetCourseChangeWebQualificationFailure($stage,$probe,$errno);
    }

    public static function mysqlErrno(Throwable $error):int
    {
        if($error instanceof mysqli_sql_exception) return (int)$error->getCode();
        if($error instanceof PDOException) return (int)($error->errorInfo[1]??0);
        return 0;
    }

    private static function assertSession(array $row,string $user,string $database):void
    {
        $principal=(string)($row[4]??'');$at=strrpos($principal,'@');
        if(getenv('SIF_ENV')!=='development'||($row[0]??null)!==$database
            ||$at===false||substr($principal,0,$at)!==$user||$user==='')
            self::fail('WRITER_SESSION_IDENTITY');
        if((string)($row[1]??'')!=='1'||(string)($row[2]??'')!=='0')
            self::fail('WRITER_SESSION_STATE');
    }

    private static function strict(array $row):bool
    { return (bool)array_intersect(['STRICT_ALL_TABLES','STRICT_TRANS_TABLES'],explode(',',(string)($row[3]??''))); }

    private const SESSION='SELECT DATABASE(),@@autocommit,@@session.transaction_read_only,@@session.sql_mode,CURRENT_USER()';
    // Same compatibility rule used by IntranetMysqliConnection::requireReadOnly.
    private const SESSION_LEGACY='SELECT DATABASE(),@@autocommit,@@session.tx_read_only,@@session.sql_mode,CURRENT_USER()';
    // Preserve every existing session mode; never change GLOBAL settings or
    // turn a read-only session into a writer. This session is fresh and private.
    private const STRICT="SET SESSION sql_mode=CONCAT_WS(',',NULLIF(@@SESSION.sql_mode,''),'STRICT_TRANS_TABLES')";

    private static function session(callable $read,callable $setStrict,string $user,string $database='web_dev'):void
    {
        $sql=self::SESSION;
        try {
            try { $row=$read($sql); }
            catch(Throwable $error){
                // Only an unknown system variable permits the known alias.
                if(self::mysqlErrno($error)!==1193) throw $error;
                $sql=self::SESSION_LEGACY;$row=$read($sql);
            }
        } catch(Throwable $error){self::fail('WRITER_SESSION_PROBE','SESSION',self::mysqlErrno($error));}
        self::assertSession($row,$user,$database);
        if(!self::strict($row)){
            try { $setStrict();$row=$read($sql); }
            catch(Throwable $error){self::fail('WRITER_SQL_MODE','SESSION',self::mysqlErrno($error));}
            self::assertSession($row,$user,$database);
            if(!self::strict($row)) self::fail('WRITER_SQL_MODE','SESSION');
        }
    }

    /** Distinguish missing schema/permissions from SQL compatibility and
     * other errors. A failed EXPLAIN never grants permission to execute DML. */
    public static function probeStage(string $probe,int $errno):string
    {
        if(!array_key_exists($probe,self::SQL)) return 'WRITER_SESSION_PROBE';
        $notice=str_starts_with($probe,'NOTICE_');
        if(in_array($errno,[1044,1045,1142,1143,1227,1370],true))
            return $notice?'WRITER_NOTICE_PERMISSION':'WRITER_WEB_PERMISSION';
        if(in_array($errno,[1049,1054,1109,1146],true))
            return $notice?'WRITER_NOTICE_SCHEMA':'WRITER_WEB_SCHEMA';
        if(in_array($errno,[1064,1235,1295],true)) return 'WRITER_PROBE_UNSUPPORTED';
        return $notice?'WRITER_NOTICE_PREFLIGHT':'WRITER_WEB_PREFLIGHT';
    }

    /** The WEB and INTRA owners must never qualify each other's statements. */
    public static function ownerStatements(bool $intra):array
    {
        return array_filter(self::SQL,static fn(string $probe):bool=>str_starts_with($probe,'NOTICE_')===$intra,ARRAY_FILTER_USE_KEY);
    }

    public static function assertMysqli(mysqli $db,string $user):void
    {
        self::session(static function(string $sql)use($db):array{
            $r=$db->query($sql);
            if(!$r instanceof mysqli_result) throw new RuntimeException('Session query unavailable');
            try {return $r->fetch_row()??[];} finally {$r->free();}
        },static function()use($db):void{
            if($db->query(self::STRICT)!==true) throw new RuntimeException('Session mode unavailable');
        },$user);
        foreach(self::ownerStatements(false) as $probe=>$sql){
            try {
                $r=$db->execute_query('EXPLAIN '.$sql,self::args($sql));
                if(!$r instanceof mysqli_result) throw new RuntimeException('Plan unavailable');
                try {if(!is_array($r->fetch_row())) throw new RuntimeException('Plan unavailable');}
                finally {$r->free();}
            } catch(Throwable $error){$errno=self::mysqlErrno($error);self::fail(self::probeStage($probe,$errno),$probe,$errno);}
        }
    }

    public static function assertPdo(PDO $db,string $user):void
    { self::qualifyPdo($db,$user,false); }

    public static function assertNoticePdo(PDO $db,string $user):void
    { self::qualifyPdo($db,$user,true); }

    /** Some SQL servers accept EXPLAIN DML with fixed literals but not
     * via the native prepared-statement protocol. The alternative is still
     * the exact same EXPLAIN, never an executed/rolled-back mutation.
     * Only the two catalogued INTRA statements can take this path. */
    private static function explainNotice(string $probe,callable $prepared,callable $direct):void
    {
        $sql=self::ownerStatements(true)[$probe]??null;
        if($sql===null)self::fail('WRITER_NOTICE_PREFLIGHT');
        try {
            if($prepared($sql))return;
            // Successful execution with an empty plan is not evidence.
        } catch(Throwable $error) {
            if(!in_array(self::mysqlErrno($error),[1064,1235,1295],true))throw $error;
        }
        // All question marks belong to the immutable allowlisted statement.
        // Literal '0' is equivalent to the original bound sentinel string.
        // No value from a caller, database row or HTTP body is interpolated.
        if(!$direct('EXPLAIN '.str_replace('?',"'0'",$sql)))
            throw new RuntimeException('Plan unavailable');
    }

    private static function qualifyPdo(PDO $db,string $user,bool $intra):void
    {
        if($db->inTransaction()||$db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            ||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||!in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            ||!in_array($db->getAttribute(PDO::ATTR_EMULATE_PREPARES),[false,0,'0'],true))
            self::fail('WRITER_SESSION_STATE');
        self::session(static function(string $sql)use($db):array{
            $q=$db->query($sql);
            try {return $q->fetch(PDO::FETCH_NUM)?:[];} finally {$q->closeCursor();}
        },static function()use($db):void{
            if($db->exec(self::STRICT)===false) throw new RuntimeException('Session mode unavailable');
        },$user,$intra?'intra_dev':'web_dev');
        foreach(self::ownerStatements($intra) as $probe=>$sql){
            try {
                $prepared=static function(string $sql)use($db):bool{
                    $q=$db->prepare('EXPLAIN '.$sql);
                    try {
                        if(!$q->execute(self::args($sql)))throw new RuntimeException('Plan unavailable');
                        return $q->fetch(PDO::FETCH_NUM)!==false;
                    }finally{$q->closeCursor();}
                };
                if($intra)self::explainNotice($probe,$prepared,static function(string $explain)use($db):bool{
                    $q=$db->query($explain);
                    try{return $q->fetch(PDO::FETCH_NUM)!==false;}finally{$q->closeCursor();}
                });
                elseif(!$prepared($sql))throw new RuntimeException('Plan unavailable');
            } catch(Throwable $error){$errno=self::mysqlErrno($error);self::fail(self::probeStage($probe,$errno),$probe,$errno);}
        }
    }
}

/** Internal code only: no SQL, credentials, DSN, raw exception or student data. */
final class IntranetCourseChangeWebQualificationFailure extends RuntimeException
{
    public function __construct(public readonly string $stage,public readonly string $probe,public readonly int $mysqlErrno)
    { parent::__construct($stage,503); }
}
