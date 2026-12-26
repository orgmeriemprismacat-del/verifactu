<?php
declare(strict_types=1);
require_once __DIR__.'/ConnexioWeb.php';
require_once __DIR__.'/ConnexioIntranet.php';
require_once __DIR__.'/ConnexioMoodle.php';

/** CUR-019: preserves the legacy WEB candidate selection and Moodle grading policy.
 * No payment, mail, fiscal or campus mutation. */
final class CourseOutcomeReader {
    public const GUARD = "AND ((UPPER(COALESCE(i.`INSC CURS`, '')) <> 'R' AND UPPER(COALESCE(i.TIPUS_INSC, '')) <> 'R' AND UPPER(COALESCE(i.OBSERVACIONS, '')) NOT LIKE '%CURS REGAL%') OR ((SELECT COUNT(*) FROM regal g WHERE BINARY g.CODI = BINARY i.pag_observacions) = 1 AND EXISTS (SELECT 1 FROM regal g WHERE BINARY g.CODI = BINARY i.pag_observacions AND g.USAT = i.ID AND g.FACT_REL <=> i.FACTURA_RELACIONADA) AND i.A_PAGAR = 0))";
    public static function rows(mysqli $db,string $sql,array $args=[],int $limit=1000): array {
        if (!str_starts_with($sql,'SELECT ')) throw new LogicException('READ_ONLY');
        $stmt=$db->prepare($sql);
        if (!$stmt) throw new RuntimeException('QUERY',503);
        try {
            if (!$stmt->execute($args)) throw new RuntimeException('QUERY',503);
            $result=$stmt->get_result();
            if (!$result) throw new RuntimeException('QUERY',503);
            try {
                if ($result->num_rows>$limit) throw new RuntimeException('LIMIT',409);
                return $result->fetch_all(MYSQLI_ASSOC);
            } finally { $result->free(); }
        } finally { $stmt->close(); }
    }
    private static function web(callable $fn): mixed {
        $web=new ConnexioWeb();
        try {
            $web->connectarBD();
            if (getenv('SIF_ENV')!=='development') throw new RuntimeException('DEV_ONLY',503);
            if (!$web->connexio->begin_transaction(MYSQLI_TRANS_START_READ_ONLY)) throw new RuntimeException('WEB',503);
            try { return $fn($web->connexio); }
            finally { $web->connexio->rollback(); }
        } finally { $web->desconectarBD(); }
    }
    public static function options(): array {
        return self::web(static function(mysqli $db): array {
            $out=[];
            foreach (['ANY'=>'any','MES'=>'mes','HORES'=>'hores'] as $col=>$key) {
                $out[$key]=array_map('strval',array_column(self::rows($db,"SELECT DISTINCT $col FROM curs WHERE $col IS NOT NULL ORDER BY $col DESC"),$col));
            }
            return $out;
        });
    }
    public static function filters(array $input,array $options): array {
        $out=[];
        foreach (['any','mes','hores'] as $key) {
            $v=$input[$key]??null;
            if (!is_string($v) || !in_array($v,$options[$key]??[],true)) throw new RuntimeException('FILTER',422);
            $out[]=$v;
        }
        $mode=$input['estat']??null;
        if (!in_array($mode,['superat','no-superat'],true)) throw new RuntimeException('FILTER',422);
        $out[]=$mode;
        foreach (['curs','aula'] as $key) {
            $v=$input[$key]??'';
            if (!is_string($v) || strlen($v)>64 || ($v!=='' && !preg_match('/^[a-zA-Z0-9_-]+$/D',$v))) throw new RuntimeException('FILTER',422);
            if ($v!=='') $out[$key]=$v;
        }
        return $out;
    }
    public static function predicate(string $mode): string {
        return match($mode) {
            'superat'=>"(i.CERTIFICAT = '' OR i.CERTIFICAT IS NULL)",
            'no-superat'=>"i.CERTIFICAT LIKE '%no ap%'",
            default=>throw new RuntimeException('FILTER',422)
        };
    }
    private static function candidates(mysqli $db,array $filters,?int $id=null): array {
        [$y,$m,$h,$mode]=$filters;
        $sql="SELECT i.ID,i.ANY,i.MES,i.CURS,i.Grup,i.NOM,i.COGNOMS,i.OBSERVACIONS,i.`OBS CERT` AS OBS_CERT,i.CERTIFICAT,i.USUARI,i.TIPUS_INSC,i.A_PAGAR,i.PAGAMENT,i.ENTITAT,
            (SELECT MIN(c.NOM_CURS) FROM curs c WHERE c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS AND c.HORES=?) AS TITOL
            FROM inscripcions i WHERE i.ANY=? AND i.MES=? AND i.`INSC CURS`='1' AND i.CURS NOT LIKE '%0%' AND i.correu_curs_superat=0 AND ".self::predicate($mode)." ".self::GUARD."
            AND EXISTS (SELECT 1 FROM curs c WHERE c.ANY=i.ANY AND c.MES=i.MES AND c.CURS=i.CURS AND c.HORES=?)";
        $args=[$h,$y,$m,$h];
        foreach (['curs'=>'i.CURS','aula'=>'i.Grup'] as $key=>$column) {
            if (isset($filters[$key])) { $sql.=' AND '.$column.'=?'; $args[]=$filters[$key]; }
        }
        if ($id!==null) { $sql.=' AND i.ID=?'; $args[]=$id; }
        return self::rows($db,$sql.' ORDER BY TITOL,i.CURS,i.COGNOMS,i.NOM,i.ID LIMIT 1001',$args,1000);
    }
    private static function threshold(mysqli $db,string $course): ?float {
        foreach ([$course,'tots'] as $type) {
            $r=self::rows($db,"SELECT VALOR FROM params WHERE PARAM='puntuacio-aprovar-campus' AND TIPUS=? AND DATAI<=CURRENT_TIMESTAMP AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2",[$type],2);
            if (count($r)>1) return null;
            if (count($r)===1) return is_numeric($r[0]['VALOR'])?(float)$r[0]['VALOR']:null;
        }
        return null;
    }
    private static function campus(?mysqli $new,?mysqli $old,array $row,?float $threshold): array {
        $short=$row['ANY'].$row['CURS'].$row['MES'].$row['Grup'];
        if ($new===null || $threshold===null || trim((string)$row['USUARI'])==='') return ['grade'=>'unknown'];
        foreach (['moodle'=>$new,'antic'=>$old] as $kind=>$db) {
            if (!$db) continue;
            $courses=self::rows($db,'SELECT id FROM mdl_course WHERE shortname=? LIMIT 2',[$short],2);
            if (!$courses) continue;
            if (count($courses)!==1) return ['grade'=>'unknown'];
            $users=self::rows($db,'SELECT id FROM mdl_user WHERE username=? LIMIT 2',[(string)$row['USUARI']],2);
            if (count($users)!==1) return ['grade'=>'unknown'];
            $cid=(int)$courses[0]['id']; $uid=(int)$users[0]['id'];
            $grades=self::rows($db,"SELECT gg.finalgrade FROM mdl_grade_grades gg JOIN mdl_grade_items gi ON gi.id=gg.itemid WHERE gi.itemtype='course' AND gi.courseid=? AND gg.userid=? AND EXISTS (SELECT 1 FROM mdl_context cx JOIN mdl_role_assignments ra ON ra.contextid=cx.id WHERE cx.contextlevel=50 AND cx.instanceid=? AND ra.roleid=5 AND ra.userid=?) LIMIT 2",[$cid,$uid,$cid,$uid],2);
            $grade=count($grades)===1 && is_numeric($grades[0]['finalgrade']) ? ((float)$grades[0]['finalgrade'] >= $threshold ? 'passed':'failed') : 'unknown';
            return ['grade'=>$grade,'campus'=>$kind,'course'=>$cid,'user'=>$uid];
        }
        return ['grade'=>'unknown'];
    }
    private static function openCampus(string $file,string $class): ?object {
        $path=dirname(__DIR__).'/private/config/'.$file;
        if (!is_file($path) || is_link($path)) return null;
        try {
            $db=new $class(); $db->connectarBD();
            if (!$db->connexio->begin_transaction(MYSQLI_TRANS_START_READ_ONLY)) { $db->desconectarBD(); return null; }
            return $db;
        } catch(Throwable $e) { return null; }
    }
    public static function search(array $filters,?int $id=null): array {
        return self::web(static function(mysqli $web) use($filters,$id): array {
            $rows=self::candidates($web,$filters,$id);
            if (!$rows) return [];
            $intra=new ConnexioIntranet();
            $new=self::openCampus('parametres-connexio-moodle.php',ConnexioMoodle::class);
            $old=null;
            try {
                $intra->connectarBD(); $thresholds=[]; $tutors=[];
                foreach ($rows as &$row) {
                    $course=(string)$row['CURS']; $key=$row['ANY'].'|'.$row['MES'].'|'.$course.'|'.$row['Grup'];
                    if (!array_key_exists($course,$thresholds)) $thresholds[$course]=self::threshold($intra->connexio,$course);
                    try { $row+=self::campus($new?->connexio,$old?->connexio,$row,$thresholds[$course]); }
                    catch(Throwable $e) { $row['grade']='unknown'; }
                    if (!isset($tutors[$key])) {
                        $rs=self::rows($web,"SELECT p.NOM, p.COGNOMS FROM curs AS c INNER JOIN aula ON aula.ID_AULA = c.ID_AULA INNER JOIN rel_cuho AS r ON aula.ID_CUHO = r.id_cuho INNER JOIN honoraris AS h ON r.id_hono=h.ID INNER JOIN personal AS p ON h.DNI_TUTOR=p.DNI WHERE c.ANY = ? AND c.MES = ? AND c.CURS = ? AND AULA = ? AND h.PERFIL = ? AND p.ESTAT = ?",[$row['ANY'],$row['MES'],$course,$row['Grup'],'tutor',1],50);
                        $tutors[$key]=implode(' / ',array_map(static fn($r)=>$r['NOM'].' '.$r['COGNOMS'],array_filter($rs,static fn($r)=>$r['NOM']!=='PENDENT')));
                    }
                    $row['TUTOR']=$tutors[$key];
                    if ($filters[3]==='no-superat') {
                        $rs=self::rows($web,"SELECT seguiment FROM cursos INNER JOIN suspesos ON cursos.id_Curs = suspesos.codicurs WHERE usuari=? AND id_Curs=?",[$row['USUARI'],$row['ANY'].$course.$row['MES'].$row['Grup']],50);
                        $row['SEGUIMENT']=implode(' / ',array_column($rs,'seguiment'));
                    }
                }
                unset($row);
                return $rows;
            } finally {
                $intra->desconectarBD();
                foreach ([$new,$old] as $db) if ($db) { $db->connexio->rollback(); $db->desconectarBD(); }
            }
        });
    }
}
