<?php
declare(strict_types=1);

/** CUR-010. Ordinary WEB counts, not a financial availability calculation. */
final class CourseStatusReader
{
    public const ROUTE = '/cursos/previ-inici-cursos/estat-cursos/';

    private static function rows(mysqli $db, string $sql, array $args = []): array
    {
        $stmt = $db->prepare($sql);
        if (!$stmt) throw new RuntimeException('COURSE_STATUS_QUERY', 503);
        try {
            if (!$stmt->execute($args)) throw new RuntimeException('COURSE_STATUS_QUERY', 503);
            $result = $stmt->get_result();
            if (!$result) throw new RuntimeException('COURSE_STATUS_RESULT', 503);
            try { return $result->fetch_all(MYSQLI_ASSOC); }
            finally { $result->free(); }
        } finally { $stmt->close(); }
    }

    public static function filters(array $input, array $years, array $months, ?array $next): array
    {
        $year = $input['any'] ?? ($next['year'] ?? '');
        $month = $input['mes'] ?? ($next['month'] ?? '');
        $sort = $input['orderBy'] ?? 'codi';
        $asc = $input['asc'] ?? '1';
        if (!is_string($year) || !is_string($month) || !is_string($sort) || !is_string($asc)
            || !in_array($sort, ['codi','titol','estat'], true) || !in_array($asc, ['0','1'], true)
            || ($year !== '' && !in_array($year, $years, true))
            || ($month !== '' && !in_array($month, $months, true))
            || ((isset($input['any']) || isset($input['mes'])) && ($year === '' || $month === ''))) {
            throw new RuntimeException('COURSE_STATUS_FILTER_INVALID', 404);
        }
        return compact('year','month','sort','asc');
    }

    public static function sql(string $sort, string $asc): string
    {
        $column = match ($sort) {'codi'=>'c.CURS','titol'=>'c.NOM_CURS','estat'=>'c.ESTAT',default=>throw new RuntimeException('COURSE_STATUS_SORT',404)};
        $direction = match ($asc) {'1'=>'ASC','0'=>'DESC',default=>throw new RuntimeException('COURSE_STATUS_SORT',404)};
        // Same predicates as cnsNumInsc, cnsNumPag, buscarNumEdicio, buscarNumInscEntitats.
        // The status header now sorts by the stored status, rather than the old accidental paid count.
        return "SELECT c.CURS AS code,c.NOM_CURS AS title,c.ESTAT AS state,
            COALESCE(i.enrolled,0) AS enrolled,COALESCE(i.paid,0) AS paid,
            COALESCE(i.gifts,0) AS gifts,COALESCE(i.entities,0) AS entities
            FROM curs c LEFT JOIN (
              SELECT ANY,MES,CURS,COUNT(*) AS enrolled,
                SUM(CASE WHEN PAGAMENT>0 AND A_PAGAR>0 THEN 1 ELSE 0 END) AS paid,
                COUNT(CASE WHEN (OBSERVACIONS LIKE '%CURS REGAL%' OR TIPUS_INSC='R') THEN ID END) AS gifts,
                COUNT(CASE WHEN ENTITAT NOT LIKE '' AND ENTITAT IS NOT NULL THEN ID END) AS entities
              FROM inscripcions WHERE ANY=? AND MES=? AND " . chr(96) . "INSC CURS" . chr(96) . " IN ('0','1')
              GROUP BY ANY,MES,CURS
            ) i ON i.ANY=c.ANY AND i.MES=c.MES AND i.CURS=c.CURS
            WHERE c.ANY=? AND c.MES=? ORDER BY $column $direction,c.CURS ASC";
    }

    public static function read(mysqli $db, array $input): array
    {
        if (getenv('SIF_ENV') !== 'development' || !$db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY)) {
            throw new RuntimeException('COURSE_STATUS_DEV_ONLY',503);
        }
        try {
            $years = array_map('strval', array_column(self::rows($db, "SELECT ANY AS value FROM curs WHERE ANY IS NOT NULL UNION SELECT ANY FROM jornades WHERE ANY IS NOT NULL ORDER BY value DESC"),'value'));
            $months = array_map('strval', array_column(self::rows($db, "SELECT MES AS value FROM curs WHERE MES IS NOT NULL UNION SELECT MES FROM jornades WHERE MES IS NOT NULL ORDER BY value ASC"),'value'));
            $next = self::rows($db, "SELECT ANY AS year,MES AS month FROM curs WHERE CURS!='prova' AND ESTAT='1' AND DATAI>=CURRENT_DATE ORDER BY DATAI ASC,CURS ASC LIMIT 1")[0] ?? null;
            if ($next !== null) $next = ['year'=>(string)$next['year'],'month'=>(string)$next['month']];
            $filters = self::filters($input,$years,$months,$next);
            ['year'=>$year,'month'=>$month,'sort'=>$sort,'asc'=>$asc] = $filters;
            $searched = $year !== '' && $month !== '';
            $rows = $searched ? self::rows($db,self::sql($sort,$asc),[$year,$month,$year,$month]) : [];
            return compact('years','months','filters','searched','rows');
        } finally { $db->rollback(); }
    }
}
