<?php
declare(strict_types=1);

/** #2007. Read the durable WEB intent only after checking the exact enrollment and editor ACL. */
final class IntranetCourseChangeProgress
{
    /** #2113 owns the optional table. Never create it from the change workflow. */
    public static function cancellation(mysqli $db,int $id): ?string
    {
        $table=$db->query("SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema=DATABASE() AND DATABASE()='web_dev' AND table_name='intra_course_cancellation_2008'")->fetch_row();
        if ((int)$table[0]===0) return null;
        $rows=$db->execute_query("SELECT phase FROM intra_course_cancellation_2008
            WHERE enrollment_id=? LIMIT 2",[$id])->fetch_all(MYSQLI_ASSOC);
        return self::cancellationStatus($rows);
    }

    public static function cancellationStatus(array $rows): ?string
    {
        if (!$rows) return null;
        if (count($rows)!==1 || empty($rows[0]['phase'])) return 'REVIEW';
        return $rows[0]['phase']==='COMPLETE' ? 'CANCELLED' : 'CANCELLATION';
    }

    public static function read(ConnexioWeb|LegacyConnexioWeb $web,int $id,string $dni): ?string
    {
        $db=$web->connexio;
        try {
            $cancellation=self::cancellation($db,$id);
            if ($cancellation!==null) return $cancellation;
            $available=$db->query("SELECT COUNT(*) FROM information_schema.tables
                WHERE table_schema=DATABASE() AND DATABASE()='web_dev' AND table_name='intra_course_change_2007'")->fetch_row();
            if ((int)$available[0]!==1) return 'UNAVAILABLE';
            $rows=$db->execute_query("SELECT j.phase,j.source_id,j.target_id,
                    s.DNI=? AND BINARY s.DNI=BINARY ? AND s.IDPAG=j.old_idpag AS source_ok,
                    s.`INSC CURS` AS source_state,
                    BINARY t.DNI=BINARY s.DNI AND t.IDPAG=j.new_idpag AS target_ok
                FROM intra_course_change_2007 j
                LEFT JOIN inscripcions s ON s.ID=j.source_id
                LEFT JOIN inscripcions t ON t.ID=j.target_id
                WHERE j.source_id=? OR (j.phase<>'COMPLETE' AND (j.target_id=? OR
                    (j.target_id IS NULL AND j.new_idpag=(SELECT IDPAG FROM inscripcions WHERE ID=?)))) LIMIT 2",
                [$dni,$dni,$id,$id,$id])->fetch_all(MYSQLI_ASSOC);
            return self::classify($rows,$id);
        } catch (Throwable) { return 'UNAVAILABLE'; }
    }

    public static function classify(array $rows,int $id): ?string
    {
        if (!$rows) return null;
        if (count($rows)!==1 || (int)$rows[0]['source_ok']!==1) return 'REVIEW';
        $r=$rows[0];
        $origin=(int)$r['source_id']===$id;
        if (in_array($r['phase'],['PAY_PENDING','PAID_PREPARED','PAID_PAY_BLOCKED'],true)) {
            return $origin && $r['target_id']===null && in_array($r['source_state'],['0','1'],true)
                ? $r['phase'] : 'REVIEW';
        }
        if ($r['phase']==='PAID_DESTINATION_STAGED') {
            return (int)$r['target_ok']===1 && (int)$r['target_id']!==(int)$r['source_id']
                && ($origin||(int)$r['target_id']===$id) && in_array($r['source_state'],['0','1'],true)
                ? 'PAID_DESTINATION_STAGED' : 'REVIEW';
        }
        if ((int)$r['target_ok']!==1 || $r['source_state']!=='C'
            || (int)$r['target_id']===(int)$r['source_id'] || (!$origin && (int)$r['target_id']!==$id)) return 'REVIEW';
        if (in_array($r['phase'],['MOODLE_PENDING','UNPAID_MOODLE_ACKNOWLEDGED','PAID_MOODLE_PENDING','PAID_MOODLE_ACKNOWLEDGED'],true)) return $r['phase'];
        return $origin && $r['phase']==='COMPLETE' ? 'COMPLETE' : 'REVIEW';
    }
}
