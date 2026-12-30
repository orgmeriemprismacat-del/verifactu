<?php
declare(strict_types=1);

/** DEV UC071 only. The existing WEB account may have other legacy grants.
 * These exact native DML statements are the application boundary; a probe
 * uses EXPLAIN with bound parameters, NEVER a test write or rolled-back DML.
 * Do not use this policy for another owner or accept SQL from a request. */
final class IntranetCourseChangeWebScope
{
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

    private static function assertSession(array $row,string $user):void
    {
        $principal=(string)($row[4]??'');$at=strrpos($principal,'@');
        if(getenv('SIF_ENV')!=='development'||($row[0]??null)!=='web_dev'||(string)($row[1]??'')!=='1'||(string)($row[2]??'')!=='0'
            ||!array_intersect(['STRICT_ALL_TABLES','STRICT_TRANS_TABLES'],explode(',',(string)($row[3]??'')))
            ||$at===false||substr($principal,0,$at)!==$user||$user==='')
            throw new RuntimeException('UC071 WEB session not qualified',503);
    }

    private const SESSION='SELECT DATABASE(),@@autocommit,@@session.transaction_read_only,@@session.sql_mode,CURRENT_USER()';

    public static function assertMysqli(mysqli $db,string $user):void
    {
        $r=$db->query(self::SESSION);
        if(!$r instanceof mysqli_result) throw new RuntimeException('UC071 WEB session unavailable',503);
        try { self::assertSession($r->fetch_row()??[],$user); } finally { $r->free(); }
        foreach(self::SQL as $sql){
            $r=$db->execute_query('EXPLAIN '.$sql,self::args($sql));
            if(!$r instanceof mysqli_result) throw new RuntimeException('UC071 WEB permissions unavailable',503);
            try { if(!is_array($r->fetch_row())) throw new RuntimeException('UC071 WEB plan unavailable',503); }
            finally { $r->free(); }
        }
    }

    public static function assertPdo(PDO $db,string $user):void
    {
        if($db->inTransaction()||$db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
            ||$db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            ||!in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)
            ||!in_array($db->getAttribute(PDO::ATTR_EMULATE_PREPARES),[false,0,'0'],true))
            throw new RuntimeException('UC071 WEB session not qualified',503);
        $q=$db->query(self::SESSION);
        try { self::assertSession($q->fetch(PDO::FETCH_NUM)?:[],$user); } finally { $q->closeCursor(); }
        foreach(self::SQL as $sql){
            $q=$db->prepare('EXPLAIN '.$sql);
            try {
                if(!$q->execute(self::args($sql))||$q->fetch(PDO::FETCH_NUM)===false)
                    throw new RuntimeException('UC071 WEB permissions unavailable',503);
            } finally { $q->closeCursor(); }
        }
    }
}
