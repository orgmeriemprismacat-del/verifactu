<?php
declare(strict_types=1);

/** CUR-010: read-only operational counters, not a financial ledger. */
final class CourseStatusReader
{
    public const ROUTE = '/cursos/previ-inici-cursos/estat-cursos/';
    public const SOURCE = 'WEB_TRANSITIONAL_PROJECTION';

    public static function filters(mixed $year, mixed $month, mixed $order = 'codi', mixed $asc = '1'): array
    {
        if ((!is_string($year) && !is_int($year)) || preg_match('/^[1-9][0-9]{3}$/D', (string)$year) !== 1
            || !is_string($month) || preg_match('/^(0[1-9]|1[0-2])$/D', $month) !== 1
            || !in_array($order, ['codi','titol','estat'], true)
            || !in_array($asc, ['0','1',0,1], true)) {
            throw new RuntimeException('COURSE_STATUS_FILTER_INVALID', 422);
        }
        return [(int)$year, $month, $order, (int)$asc];
    }

    /** Single snapshot of the five existing WEB queries. Preserve main's gift eligibility guard. */
    public static function sql(): string
    {
        return <<<'SQL'
SELECT c.CURS, c.NOM_CURS, c.ESTAT,
       (SELECT count(*) FROM inscripcions WHERE inscripcions.`ANY` = c.`ANY` AND inscripcions.MES = c.MES AND inscripcions.CURS = c.CURS AND (`INSC CURS`='0' OR `INSC CURS`='1') AND ((UPPER(COALESCE(inscripcions.`INSC CURS`, '')) <> 'R' AND UPPER(COALESCE(inscripcions.TIPUS_INSC, '')) <> 'R' AND UPPER(COALESCE(inscripcions.OBSERVACIONS, '')) NOT LIKE '%CURS REGAL%') OR ((SELECT COUNT(*) FROM regal g WHERE BINARY g.CODI = BINARY inscripcions.pag_observacions) = 1 AND EXISTS (SELECT 1 FROM regal g WHERE BINARY g.CODI = BINARY inscripcions.pag_observacions AND g.USAT = inscripcions.ID AND g.FACT_REL <=> inscripcions.FACTURA_RELACIONADA) AND inscripcions.A_PAGAR = 0))),
       (SELECT count(*) FROM inscripcions WHERE inscripcions.`ANY` = c.`ANY` AND inscripcions.MES = c.MES AND inscripcions.CURS = c.CURS AND PAGAMENT > 0 AND A_PAGAR > 0 AND (`INSC CURS`='0' OR `INSC CURS`='1')),
       (SELECT COUNT(ID) FROM inscripcions WHERE ( OBSERVACIONS LIKE '%CURS REGAL%' OR TIPUS_INSC = 'R' ) AND ( `INSC CURS` = '1' OR `INSC CURS` = '0' ) AND inscripcions.`ANY` = c.`ANY` AND inscripcions.MES = c.MES AND inscripcions.CURS = c.CURS),
       (SELECT COUNT(ID) FROM inscripcions WHERE ENTITAT NOT LIKE '' and ENTITAT IS NOT NULL AND ( `INSC CURS` = '1' OR `INSC CURS` = '0' ) AND inscripcions.`ANY` = c.`ANY` AND inscripcions.MES = c.MES AND inscripcions.CURS = c.CURS)
FROM curs c WHERE c.`ANY` = ? AND c.MES = ? ORDER BY c.CURS ASC
SQL;
    }

    public static function stateLabel(string $state): string
    {
        return match ($state) {
            'P' => 'PENDENT', '0' => 'ANUL·LAT', '1' => 'ACTIU', 'T' => 'TANCAT',
            default => 'ESTAT DESCONEGUT',
        };
    }

    public static function sortRows(array $rows, string $order, int $asc): array
    {
        $key = match ($order) {
            'codi' => 'codi', 'titol' => 'titol', 'estat' => 'estat_label',
            default => throw new RuntimeException('COURSE_STATUS_FILTER_INVALID', 422),
        };
        usort($rows, static function (array $a, array $b) use ($key, $asc): int {
            $cmp = strcmp((string)$a[$key], (string)$b[$key]);
            if ($cmp === 0) $cmp = strcmp((string)$a['codi'], (string)$b['codi']);
            return $asc === 1 ? $cmp : -$cmp;
        });
        return $rows;
    }

    public static function read(ConnexioWeb $web, int $year, string $month, string $order, int $asc): array
    {
        self::filters($year, $month, $order, $asc);
        try {
            $stmt = $web->prepare(self::sql());
            if (!$stmt->bind_param('is', $year, $month) || !$stmt->execute() || !$stmt->store_result()
                || !$stmt->bind_result($code, $title, $state, $registered, $paid, $gifts, $entities)) {
                throw new RuntimeException('COURSE_STATUS_READ_FAILED', 503);
            }
            $rows = [];
            while (($ok = $stmt->fetch()) !== null) {
                if ($ok !== true) throw new RuntimeException('COURSE_STATUS_FETCH_FAILED', 503);
                $rows[] = ['codi'=>(string)$code, 'titol'=>(string)$title,
                    'estat'=>(string)$state, 'estat_label'=>self::stateLabel((string)$state),
                    'inscrits'=>(int)$registered, 'pagats'=>(int)$paid,
                    'regals'=>(int)$gifts, 'entitats'=>(int)$entities];
            }
            if ($stmt->errno !== 0 || count($rows) !== $stmt->num_rows) {
                throw new RuntimeException('COURSE_STATUS_READ_INCOMPLETE', 503);
            }
            return self::sortRows($rows, $order, $asc);
        } finally {
            $web->closeStmt();
        }
    }

    public static function options(ConnexioWeb $web): array
    {
        // Original selectors combine courses and jornadas independently, not only active courses.
        try {
            $stmt = $web->prepare('SELECT `ANY`, MES FROM curs UNION SELECT `ANY`, MES FROM jornades');
            if (!$stmt->execute() || !$stmt->store_result() || !$stmt->bind_result($year, $month)) {
                throw new RuntimeException('COURSE_STATUS_OPTIONS_FAILED', 503);
            }
            $years = []; $months = []; $seen = 0;
            while (($ok = $stmt->fetch()) !== null) {
                if ($ok !== true) throw new RuntimeException('COURSE_STATUS_OPTIONS_FAILED', 503);
                ++$seen;
                if (preg_match('/^[1-9][0-9]{3}$/D', (string)$year) === 1) $years[] = (int)$year;
                if (preg_match('/^(0[1-9]|1[0-2])$/D', (string)$month) === 1) $months[] = (string)$month;
            }
            if ($stmt->errno !== 0 || $seen !== $stmt->num_rows) throw new RuntimeException('COURSE_STATUS_OPTIONS_FAILED', 503);
            $years = array_values(array_unique($years)); rsort($years, SORT_NUMERIC);
            $months = array_values(array_unique($months)); sort($months, SORT_STRING);
        } finally {
            $web->closeStmt();
        }
        try {
            $stmt = $web->prepare("SELECT `ANY`, MES FROM curs WHERE CURS != 'prova' AND ESTAT = '1' AND DATAI >= CURRENT_DATE ORDER BY DATAI ASC, `ANY` ASC, MES ASC LIMIT 1");
            if (!$stmt->execute() || !$stmt->store_result() || !$stmt->bind_result($year, $month)) {
                throw new RuntimeException('COURSE_STATUS_OPTIONS_FAILED', 503);
            }
            $ok = $stmt->fetch();
            if ($ok === false || $stmt->errno !== 0 || ($stmt->num_rows === 1 && $ok !== true)) {
                throw new RuntimeException('COURSE_STATUS_OPTIONS_FAILED', 503);
            }
            $default = null;
            if ($ok === true && in_array((int)$year, $years, true) && in_array((string)$month, $months, true)) {
                $default = ['any'=>(int)$year, 'mes'=>(string)$month];
            }
            return ['anys'=>$years, 'mesos'=>$months, 'proxima_edicio'=>$default];
        } finally {
            $web->closeStmt();
        }
    }

    /** HTML fragment compatible with the original search result; state controls are not restored here. */
    public static function render(array $rows, int $year, string $month, string $order, int $asc): string
    {
        $e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = "<header class='course-status-result-header'><h2 class='course-status-result-title'>RESULTATS DE LA CERCA ".$e($month)."/".$e($year)."</h2></header>"
            ."<div class='course-status-result-body'><p class='course-status-source small'>Recompte operatiu WEB (mode transitori). PAGATS: matrícula amb pagament projectat positiu i preu positiu; no implica liquidació completa ni conciliació SIF.</p>"
            ."<div class='table-responsive course-status-table-scroll' tabindex='0' role='region' aria-label='Taula d’estat dels cursos'><table class='table table-striped table-bordered table-hover table-order text-center align-middle'><thead><tr>";
        foreach (['codi'=>'CURS','titol'=>'TÍTOL','inscrits'=>'INSCRITS','pagats'=>'PAGATS','altres'=>'ALTRES','estat'=>'ESTAT','accio'=>'ACCIÓ'] as $key=>$label) {
            $attr = in_array($key, ['codi','titol','estat'], true)
                ? " id='th-".$key."' class='sorting".($key === $order ? ($asc === 1 ? ' asc' : ' desc') : '')."'" : '';
            $html .= "<th".$attr.">".$label."</th>";
        }
        $html .= "</tr></thead><tbody>";
        if ($rows === []) $html .= "<tr><td colspan='7'>No hi ha cursos per a aquesta edició.</td></tr>";
        foreach ($rows as $row) {
            $code = $e($row['codi']);
            $gifts = $row['regals'] > 0 ? ' (+ '.$row['regals'].' REGAL'.($row['regals'] > 1 ? 'S' : '').')' : '';
            $entities = $row['entitats'] > 0 ? $row['entitats']." D'ENTITAT".($row['entitats'] > 1 ? 'S' : '') : '0';
            $color = match ($row['estat']) {'P'=>'lightOrange','0'=>'lightRed','1'=>'lightGreen','T'=>'lightPurple',default=>''};
            $html .= ($row['pagats'] < 5 ? "<tr class='text-danger'>" : "<tr>")
                ."<td>".$code."</td><td>".$e($row['titol'])."</td><td>".$row['inscrits']."</td><td>".$row['pagats'].$e($gifts)."</td><td>".$e($entities)."</td>"
                ."<td><span id='estat-".$e($year)."-".$e($month)."-".$code."' class='".$color."'>".$e($row['estat_label'])."</span></td>"
                ."<td><i id='cns-info-".$code."' class='infoCurs material-icons'>info</i></td></tr>";
        }
        return $html."</tbody></table></div></div>";
    }
}
