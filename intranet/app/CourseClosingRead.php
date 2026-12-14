<?php
declare(strict_types=1);

require_once __DIR__ . '/ConnexioWeb.php';
require_once __DIR__ . '/ConnexioIntranet.php';
require_once __DIR__ . '/SifAuthenticatedActor.php';

/** COM-007: READ-only academic view. No Moodle, SIF, SMTP or legacy writer. */
final class CourseClosingRead
{
    public const ROUTE = '/comunicats/tancament-curs/';
    private const FILTER = "c.ESTAT != '0' AND c.CURS NOT LIKE '%PROVA%' AND c.CURS NOT LIKE '%0%'";
    private const SORT = ['codi'=>'c.CURS', 'hores'=>'c.HORES', 'title'=>'c.NOM_CURS'];

    public static function authorize(bool $sessionOk): Usuari
    {
        if (!$sessionOk || session_status() !== PHP_SESSION_ACTIVE || !is_string($_SESSION['usuari'] ?? null)) {
            throw new RuntimeException('SESSION_REQUIRED', 401);
        }
        if (getenv('SIF_ENV') !== 'development') throw new RuntimeException('DEV_ONLY', 503);
        $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']);
        $roles = $user->getRols();
        if (!is_array($roles) || !$roles || count($roles) > 32) throw new RuntimeException('ACL_DENIED', 403);
        $db = new ConnexioIntranet();
        try {
            $db->connectarBD();
            $stmt = $db->prepare('SELECT ROLS_VISUALITZAR FROM apartats WHERE BINARY URL = BINARY ? LIMIT 2');
            $route = self::ROUTE;
            $stmt->bind_param('s', $route);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) throw new RuntimeException('ACL_DENIED', 403);
            $stmt->bind_result($acl);
            if (!$stmt->fetch() || !is_string($acl)) throw new RuntimeException('ACL_DENIED', 403);
            if (!self::allows($roles, $acl)) throw new RuntimeException('ACL_DENIED', 403);
            return $user;
        } finally { $db->desconectarBD(); }
    }

    public static function allows(array $roles, string $acl): bool
    {
        $normalize = static function (array $values): ?array {
            $out = [];
            foreach ($values as $v) {
                if (!is_string($v) && !is_int($v)) return null;
                $v = trim((string)$v);
                if ($v === '') continue;
                if (!preg_match('/^(0|[1-9][0-9]{0,9})$/D', $v) || (float)$v > 2147483647) return null;
                $out[] = $v;
            }
            return $out;
        };
        $actual = $normalize($roles);
        $allowed = $normalize(explode('|', $acl));
        return $actual !== null && $allowed !== null && array_intersect($actual, $allowed) !== [];
    }

    private static function rows(string $sql, string $types = '', array $params = []): array
    {
        $db = new ConnexioWeb();
        try {
            $db->connectarBD();
            $stmt = $db->prepare($sql);
            if ($types !== '') $stmt->bind_param($types, ...$params);
            if (!$stmt->execute()) throw new RuntimeException('WEB_READ_FAILED', 503);
            $result = $stmt->get_result();
            if (!$result) throw new RuntimeException('WEB_READ_FAILED', 503);
            try { return $result->fetch_all(MYSQLI_ASSOC); } finally { $result->free(); }
        } finally { $db->desconectarBD(); }
    }

    public static function options(): array
    {
        $out = [];
        foreach (['any'=>'ANY','mes'=>'MES','hores'=>'HORES'] as $name=>$column) {
            $out[$name] = array_map(static fn(array $r): string => (string)$r['value'],
                self::rows("SELECT DISTINCT c.$column AS value FROM curs c WHERE " . self::FILTER . " ORDER BY c.$column"));
        }
        return $out;
    }

    public static function filters(array $q, bool $sorting): array
    {
        $year = $q['any'] ?? null; $month = $q['mes'] ?? null; $hours = $q['hores'] ?? null;
        $order = $sorting ? ($q['orderBy'] ?? null) : 'hores';
        $asc = $sorting ? ($q['asc'] ?? null) : '1';
        $page = $q['page'] ?? '1';
        if (!is_string($year) || !preg_match('/^[0-9]{4}$/D',$year)
            || !is_string($month) || !preg_match('/^[\\p{L}0-9]{1,16}$/uD',$month)
            || !is_string($hours) || ($hours !== 'Tots' && !preg_match('/^[0-9]{1,4}(?:\\.[0-9]{1,2})?$/D',$hours))
            || !is_string($order) || !isset(self::SORT[$order]) || !in_array($asc,['0','1'],true)
            || !is_string($page) || !preg_match('/^[1-9][0-9]{0,3}$/D',$page)) {
            throw new RuntimeException('INVALID_FILTER', 422);
        }
        return [$year,$month,$hours,$order,$asc,(int)$page];
    }

    public static function courses(array $q, bool $sorting): array
    {
        [$year,$month,$hours,$order,$asc,$page] = self::filters($q,$sorting);
        $sql = 'SELECT c.ID_CURS,c.ANY,c.MES,c.CURS,a.AULA,c.NOM_CURS,c.HORES,c.ESTAT FROM curs c INNER JOIN aula a ON a.ID_AULA=c.ID_AULA WHERE c.ANY=? AND c.MES=? AND '.self::FILTER;
        $params = [$year,$month]; $types = 'ss';
        if ($hours !== 'Tots') { $sql .= ' AND c.HORES=?'; $params[]=$hours; $types.='s'; }
        $sql .= ' ORDER BY '.self::SORT[$order].($asc==='1'?' ASC':' DESC').',c.ID_CURS,a.AULA LIMIT 51 OFFSET ?';
        $params[] = ($page-1)*50;
        $rows = self::rows($sql,$types.'i',$params);
        $more = count($rows)>50;
        if ($more) array_pop($rows);
        return ['rows'=>$rows,'page'=>$page,'more'=>$more,'moodle_verified'=>false,'publication_enabled'=>false];
    }

    public static function preview(array $q): array
    {
        $id=$q['idCurs']??null; $room=$q['aula']??null;
        if (!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/D',$id)
            || !is_string($room) || !preg_match('/^[A-Za-z0-9_-]{1,16}$/D',$room)) {
            throw new RuntimeException('INVALID_COURSE',422);
        }
        $rows=self::rows('SELECT c.CURS,c.NOM_CURS,c.DATAI,c.DATAF FROM curs c INNER JOIN aula a ON a.ID_AULA=c.ID_AULA WHERE c.ID_CURS=? AND a.AULA=? AND '.self::FILTER.' LIMIT 2','ss',[$id,$room]);
        if (count($rows)!==1) throw new RuntimeException('COURSE_NOT_UNIQUE_OR_MISSING',404);
        $r=$rows[0];
        foreach (['DATAI','DATAF'] as $key) {
            $date=(string)$r[$key];
            $d=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            if (!$d || $d->format('Y-m-d')!==$date) throw new RuntimeException('INVALID_COURSE_DATES',503);
        }
        require_once __DIR__.'/Date.php';
        require_once __DIR__.'/Template.php';
        $start=new Date($r['DATAI']);
        $end=new Date($r['DATAF']); $end->addMonths(3);
        $template=(new Template())->getTemplate_Comunicat_Tancament(in_array($r['CURS'],['SDA','SUI','GED'],true)?1:0);
        // Keep original wording, but do not load external assets or fabricate a Moodle identity.
        $safe = strtr(strip_tags($template), [
            '[TITOL]'=>(string)$r['NOM_CURS'],
            '[EDICIO_MES]'=>$start->getNomMesArticle(),
            '[DATAF_INCR_3MONTHS]'=>$end->getDataLlarga(),
            '[NOM_CURS_AULA_OBERTA]'=>'[aula oberta pendent de verificar]',
            '[ID_MDL_AULA_OBERTA]'=>'[Moodle pendent]',
            '[CODI_CURS]'=>strtolower((string)$r['CURS'])
        ]);
        return ['text'=>html_entity_decode($safe,ENT_QUOTES|ENT_HTML5,'UTF-8'),'complete'=>false,'moodle_verified'=>false];
    }
}
