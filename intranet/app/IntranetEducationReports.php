<?php
declare(strict_types=1);
require_once __DIR__.'/ConnexioWeb.php';
require_once __DIR__.'/IntranetPrivateFilePaths.php';

/** Academic tracker: no SIF, Moodle or mail mutation. */
final class IntranetEducationReports
{
    public const PAGE_SIZE=30;
    private const MAX_BYTES=4194304;
    public static function key(mixed $k): array
    {
        if (!is_array($k) || count($k)!==4 || !is_int($k['year']??null) || $k['year']<2021 || $k['year']>9999
            || !is_string($k['month']??null) || preg_match('/^(?:0?[1-9]|1[0-2])$/D',$k['month'])!==1
            || !is_string($k['course']??null) || preg_match('/^[A-Za-z0-9_-]{1,10}$/D',$k['course'])!==1
            || !is_string($k['gtaf']??null) || preg_match('/^[^\x00-\x1f\x7f]{1,12}$/uD',$k['gtaf'])!==1 || trim($k['gtaf'])==='') {
            throw new RuntimeException('EDUCATION_SCOPE_INVALID',422);
        }
        return ['year'=>$k['year'],'month'=>$k['month'],'course'=>$k['course'],'gtaf'=>$k['gtaf']];
    }
    private static function query(ConnexioWeb $db,string $sql,string $types,array $params): array
    {
        $q=$db->prepare($sql);
        try {
            $q->bind_param($types,...$params); $q->execute(); $q->store_result();
            $meta=$q->result_metadata();
            if ($meta===false) throw new RuntimeException('EDUCATION_QUERY_FAILED',503);
            $names=array_map(static fn($field)=>$field->name,$meta->fetch_fields());
            $meta->free();
            $row=array_fill_keys($names,null); $refs=[];
            foreach ($names as $name) $refs[]=&$row[$name];
            $q->bind_result(...$refs); $out=[];
            while ($q->fetch()) { $copy=[]; foreach ($names as $name) $copy[$name]=$row[$name]; $out[]=$copy; }
            return $out;
        } finally { $db->closeStmt(); }
    }
    public static function page(int $page): array
    {
        if ($page<1 || $page>10000) throw new RuntimeException('EDUCATION_PAGE_INVALID',422);
        $db=new ConnexioWeb();
        try {
            $db->connectarBD();
            $keys=self::query($db,"SELECT DISTINCT \x60ANY\x60 AS yr,BINARY MES AS mon,BINARY CURS AS course,BINARY CONVERT(\x60Codi GTAF\x60 USING utf8mb4) AS gtaf
                FROM cursos WHERE \x60ANY\x60>=? AND data_valoracio IS NULL AND \x60Codi GTAF\x60 IS NOT NULL AND \x60Codi GTAF\x60<>''
                AND DATEDIFF(\x60DATA FIN\x60,CURRENT_DATE)<-20 ORDER BY yr,mon,course,gtaf LIMIT ? OFFSET ?",'iii',[2021,self::PAGE_SIZE+1,($page-1)*self::PAGE_SIZE]);
            $groups=[];
            foreach (array_slice($keys,0,self::PAGE_SIZE) as $raw) {
                $key=['year'=>(int)$raw['yr'],'month'=>(string)$raw['mon'],'course'=>(string)$raw['course'],'gtaf'=>(string)$raw['gtaf']];
                try { $key=self::key($key); }
                catch (RuntimeException) { $groups[]=['key'=>$key,'invalid'=>true]; continue; }
                $rows=self::group($db,$key);
                if ($rows===[]) continue;
                $marker=null;
                try { $marker=self::marker($key,$rows,false); } catch (Throwable) { /* unavailable is not absent */ }
                $groups[]=['key'=>$key,'rows'=>$rows,'eligible'=>self::eligible($rows),'marker'=>$marker,'no_tutor'=>self::noTutor($rows)];
            }
            return ['groups'=>$groups,'more'=>count($keys)>self::PAGE_SIZE];
        } finally { $db->desconectarBD(); }
    }
    private static function group(ConnexioWeb $db,array $key): array
    {
        $rows=self::query($db,"SELECT c.id_Curs AS id,c.AULA AS classroom,c.\x60NOM CURS\x60 AS title,c.DNI_TUTOR AS tutor_id,
            c.\x60DATA INICI\x60 AS start_date,c.\x60DATA FIN\x60 AS end_date,c.\x60Data Resol\x60 AS resolution,c.data_informe AS report_date,
            c.data_valoracio AS valued,DATEDIFF(CURRENT_DATE,c.\x60DATA FIN\x60) AS days,
            (SELECT GROUP_CONCAT(DISTINCT CONCAT(p.NOM,' ',p.COGNOMS) ORDER BY p.COGNOMS,p.NOM SEPARATOR ' / ') FROM personal p WHERE p.DNI=c.DNI_TUTOR) AS tutor,
            (SELECT GROUP_CONCAT(DISTINCT t.TRAMIT ORDER BY t.TRAMIT SEPARATOR ' / ') FROM tramitsDep t WHERE t.DATA_RESOL=c.\x60Data Resol\x60 AND t.ESTAT=1) AS procedure_code
            FROM cursos c WHERE c.ANY=? AND BINARY c.MES=BINARY ? AND BINARY c.CURS=BINARY ?
            AND BINARY CONVERT(c.\x60Codi GTAF\x60 USING utf8mb4)=BINARY ? ORDER BY c.AULA,c.id_Curs LIMIT 101",'isss',array_values($key));
        if (count($rows)>100) throw new RuntimeException('EDUCATION_SCOPE_TOO_LARGE',409);
        return $rows;
    }
    public static function eligible(array $rows): bool
    {
        if ($rows===[]) return false;
        $ids=$classes=[];
        foreach ($rows as $r) {
            $id=(string)($r['id']??''); $class=(string)($r['classroom']??'');
            if (preg_match('/^[A-Za-z0-9_.:-]{1,15}$/D',$id)!==1 || $class==='' || isset($ids[$id]) || isset($classes[$class])
                || ($r['valued']??null)!==null || (int)($r['days']??0)<=20) return false;
            $ids[$id]=true; $classes[$class]=true;
        }
        return true;
    }
    private static function noTutor(array $rows): bool
    {
        foreach ($rows as $r) if (in_array((string)($r['tutor_id']??''),['','0'],true)) return true;
        return false;
    }
    public static function markerContains(string $content,array $ids): bool
    {
        if ($content!=='' && !str_ends_with($content,'|')) throw new RuntimeException('EDUCATION_MARKER_CORRUPT',503);
        return array_intersect(explode('|',$content),$ids)!==[];
    }
    private static function marker(array $key,array $rows,bool $write): bool
    {
        $ids=array_map(static fn($r)=>(string)$r['id'],$rows);
        foreach ($ids as $id) if (preg_match('/^[A-Za-z0-9_.:-]{1,15}$/D',$id)!==1) throw new RuntimeException('EDUCATION_MARKER_ID_INVALID',409);
        $path=IntranetPrivateFilePaths::file('valoracions-ensenyament-'.$key['year'].'-'.$key['month'].'.txt');
        clearstatcache(true,$path);
        if (is_link($path) || (file_exists($path)&&!is_file($path))) throw new RuntimeException('EDUCATION_MARKER_PATH_DENIED',503);
        if (!$write && !file_exists($path)) return false;
        $f=@fopen($path,$write?'c+b':'rb');
        if ($f===false) throw new RuntimeException('EDUCATION_MARKER_UNAVAILABLE',503);
        try {
            if (!flock($f,$write?LOCK_EX:LOCK_SH)) throw new RuntimeException('EDUCATION_MARKER_LOCK_FAILED',503);
            $stat=fstat($f);
            if ($stat===false || $stat['size']>self::MAX_BYTES || !rewind($f)) throw new RuntimeException('EDUCATION_MARKER_UNAVAILABLE',503);
            $content=stream_get_contents($f,self::MAX_BYTES+1);
            if (!is_string($content)||strlen($content)!==$stat['size']) throw new RuntimeException('EDUCATION_MARKER_UNAVAILABLE',503);
            $found=self::markerContains($content,$ids);
            if (!$write || $found) return $found;
            $entry=$ids[0].'|';
            if (strlen($content)+strlen($entry)>self::MAX_BYTES || fseek($f,0,SEEK_END)!==0) throw new RuntimeException('EDUCATION_MARKER_UNAVAILABLE',503);
            if (fwrite($f,$entry)!==strlen($entry)||!fflush($f)) {
                if (!ftruncate($f,$stat['size'])||!fflush($f)) error_log('CUR-026 marker rollback failed; manual review required');
                throw new RuntimeException('EDUCATION_MARKER_WRITE_FAILED',503);
            }
            return true;
        } finally { flock($f,LOCK_UN); fclose($f); }
    }
    public static function markGenerated(array $key): void
    {
        $key=self::key($key); $db=new ConnexioWeb();
        try {
            $db->connectarBD(); $rows=self::group($db,$key);
            if (!self::eligible($rows)||self::noTutor($rows)) throw new RuntimeException('EDUCATION_SCOPE_REVIEW',409);
            self::marker($key,$rows,true);
        } finally { $db->desconectarBD(); }
    }
}
