<?php
declare(strict_types=1);

require_once __DIR__ . '/ConnexioWeb.php';
require_once __DIR__ . '/ConnexioMoodle.php';

/** Read-only adaptation of Intranet::mostrar_Dades_ComprovacioNombreAlumnes.
 * Preserve the existing WEB enrollment and open-classroom eligibility predicates.
 * Never call payment, fiscal or Moodle mutation services. */
final class StudentCountReader
{
    private const WEB_USERS = 'SELECT usuari, CORREU FROM inscripcions WHERE (`INSC CURS`)=\'1\' AND ANY=? AND MES = ? AND CURS = ? AND Grup = ? AND ((UPPER(COALESCE(inscripcions.`INSC CURS`, \'\')) <> \'R\' AND UPPER(COALESCE(inscripcions.TIPUS_INSC, \'\')) <> \'R\' AND UPPER(COALESCE(inscripcions.OBSERVACIONS, \'\')) NOT LIKE \'%CURS REGAL%\') OR ((SELECT COUNT(*) FROM regal g WHERE BINARY g.CODI = BINARY inscripcions.pag_observacions) = 1 AND EXISTS (SELECT 1 FROM regal g WHERE BINARY g.CODI = BINARY inscripcions.pag_observacions AND g.USAT = inscripcions.ID AND g.FACT_REL <=> inscripcions.FACTURA_RELACIONADA) AND inscripcions.A_PAGAR = 0)) ORDER BY usuari';
    private const WEB_OPEN_USERS = 'SELECT usuari, CORREU FROM inscripcions WHERE PERENNE=\'1\' AND (A_PAGAR - PAGAMENT <= 0 OR ENTITAT != \'\' ) AND CURS = ? AND ((UPPER(COALESCE(inscripcions.`INSC CURS`, \'\')) <> \'R\' AND UPPER(COALESCE(inscripcions.TIPUS_INSC, \'\')) <> \'R\' AND UPPER(COALESCE(inscripcions.OBSERVACIONS, \'\')) NOT LIKE \'%CURS REGAL%\') OR ((SELECT COUNT(*) FROM regal g WHERE BINARY g.CODI = BINARY inscripcions.pag_observacions) = 1 AND EXISTS (SELECT 1 FROM regal g WHERE BINARY g.CODI = BINARY inscripcions.pag_observacions AND g.USAT = inscripcions.ID AND g.FACT_REL <=> inscripcions.FACTURA_RELACIONADA) AND inscripcions.A_PAGAR = 0)) ORDER BY usuari';
    private const OPEN_COURSES = 'SELECT DISTINCT CURS FROM curs WHERE CURS NOT LIKE \'%0%\' AND CURS != \'JOR\' AND CURS != \'PROVA\' GROUP BY CURS ORDER BY CURS';
    private const EDITIONS = 'SELECT ANY, MES, CURS, AULA FROM curs INNER JOIN aula ON curs.ID_AULA = aula.ID_AULA WHERE ANY = ? AND CURS NOT LIKE \'%0%\' GROUP BY ANY, MES, CURS, AULA';
    private const MOODLE_USERS = 'SELECT username, email FROM mdl_user WHERE id in (SELECT userid FROM mdl_role_assignments WHERE roleid = 5 and contextid in (SELECT id FROM mdl_context WHERE contextlevel = 50 and instanceid in ( SELECT id FROM mdl_course WHERE shortname = ?) ) ) ORDER BY ABS(username)';
    private const MAX_EDITIONS = 1000;
    private const MAX_DIFFERENCES = 10000;
    private const MAX_USERS = 50000;

    public static function filters(mixed $year, mixed $month, array $options): array
    {
        if (!is_string($year) || !preg_match('/^[0-9]{4}$/D', $year) || !in_array($year, $options['years'], true)
            || !is_string($month) || ($month !== 'tots' && !in_array($month, $options['months'], true))) {
            throw new RuntimeException('STUDENT_COUNT_INVALID_FILTER', 422);
        }
        return [$year, $month];
    }

    private static function rows(mysqli $db, string $sql, array $args = [], int $limit = self::MAX_USERS): array
    {
        if (!str_starts_with($sql, 'SELECT ')) throw new LogicException('READ_ONLY');
        $stmt = $db->prepare($sql);
        if (!$stmt) throw new RuntimeException('STUDENT_COUNT_QUERY_FAILED', 503);
        try {
            if (!$stmt->execute($args)) throw new RuntimeException('STUDENT_COUNT_QUERY_FAILED', 503);
            $result = $stmt->get_result();
            if (!$result) throw new RuntimeException('STUDENT_COUNT_QUERY_FAILED', 503);
            try {
                if ($result->num_rows > $limit) throw new RuntimeException('STUDENT_COUNT_LIMIT', 409);
                return $result->fetch_all(MYSQLI_ASSOC);
            } finally { $result->free(); }
        } finally { $stmt->close(); }
    }

    private static function withWeb(callable $fn): mixed
    {
        $web = new ConnexioWeb();
        try {
            $web->connectarBD();
            if (!$web->connexio instanceof mysqli) throw new RuntimeException('STUDENT_COUNT_WEB_UNAVAILABLE', 503);
            if (!$web->connexio->begin_transaction(MYSQLI_TRANS_START_READ_ONLY)) throw new RuntimeException('STUDENT_COUNT_WEB_UNAVAILABLE', 503);
            try { return $fn($web->connexio); }
            finally { $web->connexio->rollback(); }
        } finally { $web->desconectarBD(); }
    }

    public static function options(): array
    {
        return self::withWeb(static function (mysqli $db): array {
            $years = array_map('strval', array_column(self::rows($db, 'SELECT DISTINCT ANY FROM curs ORDER BY ANY DESC'), 'ANY'));
            $months = array_map('strval', array_column(self::rows($db, 'SELECT DISTINCT MES FROM curs ORDER BY MES'), 'MES'));
            $next = self::rows($db, "SELECT ANY FROM curs WHERE CURS != 'prova' AND ESTAT='1' AND DATAI>=CURRENT_DATE ORDER BY DATAI LIMIT 1");
            $default = (string)($next[0]['ANY'] ?? ($years[0] ?? ''));
            return ['years'=>$years, 'months'=>$months, 'default'=>$default];
        });
    }

    /** Key by username, not positions. Keep exact identities, including leading zeros. */
    public static function index(array $rows): array
    {
        $users = [];
        foreach ($rows as $row) {
            $id = (string)($row['username'] ?? $row['usuari'] ?? $row['USUARI'] ?? '');
            if (trim($id) === '') throw new RuntimeException('STUDENT_COUNT_EMPTY_USER', 409);
            $mail = (string)($row['email'] ?? $row['CORREU'] ?? '');
            $key = 'u:' . $id;
            if (isset($users[$key]) && $users[$key]['email'] !== $mail) throw new RuntimeException('STUDENT_COUNT_AMBIGUOUS_USER', 409);
            $users[$key] = ['username'=>$id, 'email'=>$mail];
        }
        return $users;
    }

    public static function difference(array $expected, array $actual, bool $both = true): array
    {
        return ['missing'=>array_values(array_diff_key($expected, $actual)),
            'extra'=>$both ? array_values(array_diff_key($actual, $expected)) : []];
    }

    private static function campus(mysqli $db, string $shortname): array
    {
        $course = self::rows($db, 'SELECT id FROM mdl_course WHERE shortname = ?', [$shortname], 2);
        if (count($course) !== 1) throw new RuntimeException('STUDENT_COUNT_CAMPUS_COURSE_UNAVAILABLE', 409);
        return self::index(self::rows($db, self::MOODLE_USERS, [$shortname]));
    }

    public static function compare(string $year, string $month): array
    {
        return self::withWeb(static function (mysqli $web) use ($year, $month): array {
            // Existing operator-owned private Moodle config; never fall back to another DB.
            $config = dirname(__DIR__) . '/private/config/parametres-connexio-moodle.php';
            if (!is_file($config) || is_link($config)) throw new RuntimeException('STUDENT_COUNT_MOODLE_NOT_CONFIGURED', 503);
            $moodle = new ConnexioMoodle();
            $moodle->connectarBD();
            if (!$moodle->connexio instanceof mysqli) throw new RuntimeException('STUDENT_COUNT_MOODLE_UNAVAILABLE', 503);
            $db = $moodle->connexio;
            try {
                if (!$db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY)) throw new RuntimeException('STUDENT_COUNT_MOODLE_UNAVAILABLE', 503);
                try {
                    // Same catalogue for month and year: includes empty WEB groups.
                    $editionsSql = self::EDITIONS;
                    if ($month !== 'tots') $editionsSql = str_replace(' GROUP BY ', ' AND MES = ? GROUP BY ', $editionsSql);
                    $editions = self::rows($web, $editionsSql . ' ORDER BY ANY,MES,CURS,AULA', $month === 'tots' ? [$year] : [$year,$month], self::MAX_EDITIONS);
                    $out = ['courses'=>[], 'open'=>[], 'issues'=>[], 'checked'=>0];
                    $count = 0;
                    $append = static function(string $section, string $label, array $expected, array $actual, bool $both = true) use (&$out,&$count): void {
                        $diff = self::difference($expected,$actual,$both);
                        $count += count($diff['missing']) + count($diff['extra']);
                        if ($count > self::MAX_DIFFERENCES) throw new RuntimeException('STUDENT_COUNT_LIMIT',409);
                        $out['checked']++;
                        if ($diff['missing'] || $diff['extra']) $out[$section][] = ['label'=>$label] + $diff;
                    };
                    foreach ($editions as $edition) {
                        $y=(string)$edition['ANY']; $m=(string)$edition['MES']; $c=(string)$edition['CURS']; $a=(string)$edition['AULA'];
                        $short=$y.$c.$m.$a;
                        $expected=self::index(self::rows($web,self::WEB_USERS,[$y,$m,$c,$a]));
                        try { $actual=self::campus($db,$short); }
                        catch (RuntimeException $e) {
                            if ($e->getMessage() !== 'STUDENT_COUNT_CAMPUS_COURSE_UNAVAILABLE') throw $e;
                            $out['issues'][]=$short; continue;
                        }
                        $append('courses',$short,$expected,$actual);
                    }
                    $open=self::rows($web,self::OPEN_COURSES,[],self::MAX_EDITIONS);
                    $cache=[];
                    foreach ($open as $row) {
                        $course=(string)$row['CURS'];
                        $expected=self::index(self::rows($web,self::WEB_OPEN_USERS,[$course]));
                        $targets=$course==='AUDO' ? ['AUDOC','EIDOC'] : [$course];
                        foreach ($targets as $target) {
                            try { $actual=$cache[$target] ??= self::campus($db,$target); }
                            catch (RuntimeException $e) {
                                if ($e->getMessage() !== 'STUDENT_COUNT_CAMPUS_COURSE_UNAVAILABLE') throw $e;
                                $out['issues'][]=$target; continue;
                            }
                            // Preserve original one-way entitlement checks for shared special classrooms.
                            $append('open',$course===$target?$target:$course.'-'.$target,$expected,$actual,
                                !in_array($course,['AUDO','AUDOC','EIDOC'],true));
                        }
                    }
                    return $out;
                } finally { $db->rollback(); }
            } finally { $moodle->desconectarBD(); }
        });
    }
}
