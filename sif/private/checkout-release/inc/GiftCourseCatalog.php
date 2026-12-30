<?php
declare(strict_types=1);

/** Single read model for gift purchase and redemption (not fiscal authorization). */
final class GiftCourseCatalog
{
    private static function eligibleFrom(): string
    {
        // Specific course rule wins; missing specific rule falls back to hours.
        // An invalid newest rule fails closed rather than reviving an old rule.
        $rules = "SELECT p.VALOR FROM params p WHERE p.TIPUS='dies-inscriu-cursos'
            AND p.DATAI<=CURRENT_TIMESTAMP AND (p.DATAF IS NULL OR CURRENT_TIMESTAMP<=p.DATAF)
            AND CONVERT(SUBSTRING_INDEX(p.VALOR, '|', 1) USING utf8mb4) COLLATE utf8mb4_unicode_ci=";
        $order = " ORDER BY p.DATAI DESC, p.VALOR ASC LIMIT 1";
        return " FROM (SELECT c.CURS, c.HORES, c.NOM_CURS, c.ID_PREU, c.DATAI,
                  c.DATAF, c.ANY, c.MES, c.ESTAT, c.CURS_ESCOLAR, c.GTAF, c.CDD,
                  COALESCE((".$rules."CONVERT(c.CURS USING utf8mb4) COLLATE utf8mb4_unicode_ci".$order."),
                           (".$rules."CAST(c.HORES AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci".$order.")) AS deadline_rule
             FROM curs c
             WHERE c.PUBLIC=1 AND c.ESTAT NOT IN ('0','T') AND c.CURS!='PROVA'
               AND c.CURS NOT LIKE '%JOR%' AND c.CURS NOT LIKE '%0%'
               AND EXISTS (SELECT 1 FROM informacio i WHERE CONVERT(i.CODI_CURS USING utf8mb4) COLLATE utf8mb4_unicode_ci=CONVERT(c.CURS USING utf8mb4) COLLATE utf8mb4_unicode_ci AND i.ESTAT=1)
               AND EXISTS (SELECT 1 FROM aula a INNER JOIN rel_cuho r ON r.ID_CUHO=a.ID_CUHO
                    INNER JOIN honoraris h ON r.ID_HONO=h.ID
                    WHERE a.ID_AULA=c.ID_AULA AND r.ACTIU=1
                    AND (a.ID_CUHO IN (17,13) OR (a.ID_CUHO!=17 AND h.DNI_TUTOR='GENERIC')
                         OR (a.ID_CUHO!=17 AND h.DNI_TUTOR!='GENERIC' AND AULA='A'
                             AND perfil='tutor' AND ORDRE_TUTOR IS NOT NULL)))
             ) AS gift_ed
             WHERE DATE_ADD(DATAI, INTERVAL (CASE
               WHEN deadline_rule REGEXP '^[^|]+[|]-?[0-9]+$'
               THEN CAST(SUBSTRING_INDEX(deadline_rule, '|', -1) AS SIGNED)
               ELSE NULL END) DAY)>CURRENT_DATE";
    }

    public static function hours($db): array
    {
        $stmt = $db->prepare("SELECT DISTINCT HORES".self::eligibleFrom()." AND HORES>0 AND HORES!=10 ORDER BY HORES");
        $result = [];
        try {
            $stmt->execute();
            $stmt->bind_result($hours);
            while ($stmt->fetch()) {
                $result[] = (int) $hours;
            }
        } finally {
            $db->closeStmt();
        }
        return $result;
    }

    public static function courses($db, int $hours): array
    {
        $stmt = $db->prepare("SELECT CURS".self::eligibleFrom()." AND HORES=? GROUP BY CURS ORDER BY MIN(NOM_CURS), CURS");
        $result = [];
        try {
            $stmt->bind_param("i", $hours);
            $stmt->execute();
            $stmt->bind_result($code);
            while ($stmt->fetch()) {
                $result[] = $code;
            }
        } finally {
            $db->closeStmt();
        }
        return $result;
    }

    /** Same first eligible edition for category display and authoritative price lookup. */
    public static function first($db, string $selection, bool $byHours): ?array
    {
        $stmt = $db->prepare("SELECT HORES, NOM_CURS, ID_PREU".self::eligibleFrom()
            .($byHours ? " AND HORES=?" : " AND CURS=?")
            ." ORDER BY ANY, MES, CURS, ID_PREU, DATAI, NOM_CURS LIMIT 1");
        try {
            if ($byHours) {
                $hours = (int) $selection;
                $stmt->bind_param("i", $hours);
            } else {
                $stmt->bind_param("s", $selection);
            }
            $stmt->execute();
            $stmt->bind_result($hours, $name, $priceId);
            return $stmt->fetch() ? [(int) $hours, $name, $priceId] : null;
        } finally {
            $db->closeStmt();
        }
    }

    /** Historical identity only: does not authorize an edition or a price. */
    public static function identity($db, string $code): ?array
    {
        $stmt = $db->prepare("SELECT HORES, NOM_CURS FROM curs WHERE CURS=?
            AND CURS!='PROVA' AND CURS NOT LIKE '%JOR%' AND CURS NOT LIKE '%0%'
            ORDER BY ANY DESC, MES DESC, DATAI DESC, NOM_CURS LIMIT 1");
        try {
            $stmt->bind_param("s", $code);
            $stmt->execute();
            $stmt->bind_result($hours, $name);
            return $stmt->fetch() ? [(int) $hours, $name] : null;
        } finally {
            $db->closeStmt();
        }
    }

    public static function editionLimit($db): int
    {
        require_once __DIR__.'/PublicCourseEditionLimit.php';
        $stmt = $db->prepare("SELECT VALOR FROM params WHERE TIPUS='limit-editions'
            AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR CURRENT_TIMESTAMP<=DATAF)
            ORDER BY DATAI DESC, VALOR ASC LIMIT 1");
        try {
            $stmt->execute();
            $stmt->bind_result($value);
            return PublicCourseEditionLimit::parse($stmt->fetch() ? $value : null);
        } finally {
            $db->closeStmt();
        }
    }

    /** Presentation metadata uses the same eligible edition; history is display only. */
    public static function presentation($db, string $code, bool $historical = false): ?array
    {
        $columns = "SELECT HORES, CURS_ESCOLAR, GTAF, ID_PREU, CDD";
        $sql = $historical
            ? $columns." FROM curs WHERE CURS=? AND CURS!='PROVA' AND CURS NOT LIKE '%JOR%'
                AND CURS NOT LIKE '%0%' ORDER BY ANY DESC, MES DESC, DATAI DESC, ID_PREU LIMIT 1"
            : $columns.self::eligibleFrom()." AND CURS=? ORDER BY ANY, MES, CURS, ID_PREU, DATAI, NOM_CURS LIMIT 1";
        $stmt = $db->prepare($sql);
        try {
            $stmt->bind_param("s", $code);
            $stmt->execute();
            $stmt->bind_result($hours, $schoolYear, $gtaf, $priceId, $cdd);
            return $stmt->fetch() ? [(int) $hours, $schoolYear, $gtaf, $priceId, $cdd] : null;
        } finally {
            $db->closeStmt();
        }
    }

    /** Unbounded for checking a single date, not the public selector. */
    public static function hasEdition($db, string $code, string $year, string $month): bool
    {
        $stmt = $db->prepare("SELECT 1".self::eligibleFrom()." AND CURS=? AND ANY=? AND MES=? LIMIT 1");
        try {
            $stmt->bind_param("sss", $code, $year, $month);
            $stmt->execute();
            $stmt->bind_result($found);
            return (bool) $stmt->fetch();
        } finally {
            $db->closeStmt();
        }
    }

    public static function editions($db, string $code, int $limit): array
    {
        $stmt = $db->prepare("SELECT DISTINCT DATAI, DATAF, ANY, MES, ESTAT".self::eligibleFrom()
            ." AND CURS=? ORDER BY ANY, MES, DATAI, DATAF, ESTAT LIMIT ?");
        $result = [];
        try {
            $stmt->bind_param("si", $code, $limit);
            $stmt->execute();
            $stmt->bind_result($start, $end, $year, $month, $status);
            while ($stmt->fetch()) {
                $result[] = [$start, $end, $year, $month, $status];
            }
        } finally {
            $db->closeStmt();
        }
        return $result;
    }
}
