<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetEducationReports.php';
require_once __DIR__.'/IntranetRuntimeEnvironment.php';

/** Dedicated academic WEB writer, fail closed on legacy MyISAM or data drift. */
final class IntranetEducationReportsWriter
{
    private static function connection(): PDO
    {
        IntranetRuntimeEnvironment::load();
        if (getenv('SIF_ENV')!=='development') throw new RuntimeException('EDUCATION_WRITER_ENV_DENIED',503);
        $p='INTRA_EDUCATION_REPORTS_WEB_WRITE';
        $dsn=getenv($p.'_DSN'); $user=getenv($p.'_USER'); $password=getenv($p.'_PASSWORD');
        if (!is_string($dsn)||!str_starts_with($dsn,'mysql:')||!is_string($user)||trim($user)===''||!is_string($password)||$password==='') throw new RuntimeException('EDUCATION_WRITER_CONFIGURATION_REQUIRED',503);
        foreach (['SIF_LEGACY_DB_USER','SIF_DB_USER'] as $other) {
            $name=getenv($other);
            if (is_string($name)&&$name!==''&&strcasecmp($name,$user)===0) throw new RuntimeException('EDUCATION_WRITER_ACCOUNT_DENIED',503);
        }
        $parts=[];
        foreach (explode(';',substr($dsn,6)) as $segment) {
            if (!str_contains($segment,'=')) throw new RuntimeException('EDUCATION_WRITER_DSN_INVALID',503);
            [$k,$v]=array_map('trim',explode('=',$segment,2));
            if (!in_array($k,['host','port','dbname','charset'],true)||$v===''||isset($parts[$k])) throw new RuntimeException('EDUCATION_WRITER_DSN_INVALID',503);
            $parts[$k]=$v;
        }
        if (($parts['dbname']??'')!=='web_dev'||($parts['charset']??'')!=='utf8mb4'||!isset($parts['host'])
            ||(isset($parts['port'])&&(!ctype_digit($parts['port'])||(int)$parts['port']<1||(int)$parts['port']>65535))) throw new RuntimeException('EDUCATION_WRITER_TARGET_DENIED',503);
        $db=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        if ($db->query('SELECT DATABASE()')->fetchColumn()!=='web_dev') throw new RuntimeException('EDUCATION_WRITER_TARGET_DENIED',503);
        $engines=$db->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('cursos','curs','aula')")->fetchAll();
        if (count($engines)!==3||array_filter($engines,static fn($r)=>strtoupper((string)$r['ENGINE'])!=='INNODB')) throw new RuntimeException('EDUCATION_TRANSACTIONAL_TABLES_REQUIRED',503);
        return $db;
    }
    private static function rows(PDO $db,string $sql,array $args): array
    { $q=$db->prepare($sql); $q->execute($args); return $q->fetchAll(); }
    private static function update(PDO $db,string $sql,array $args): void
    { $q=$db->prepare($sql); $q->execute($args); if ($q->rowCount()!==1) throw new RuntimeException('EDUCATION_CONCURRENT_CHANGE',409); }

    /** Preserve exact legacy scope and project only reconciled aula identifiers. */
    public static function plan(array $key,array $legacy,array $course,array $modern): array
    {
        $target=[]; $mapping=[]; $legacyIds=[]; $pendingOther=false; $byClass=[];
        foreach ($modern as $r) {
            $class=(string)$r['classroom'];
            if (isset($byClass[$class])) throw new RuntimeException('EDUCATION_SCOPE_REVIEW',409);
            $byClass[$class]=$r;
        }
        foreach ($legacy as $r) {
            $gtaf=(string)($r['gtaf']??'');
            if ($gtaf==='') continue;
            $class=(string)$r['classroom']; $id=(string)$r['id']; $aula=$byClass[$class]??null;
            if ($aula===null||(string)$aula['gtaf']!==$gtaf||isset($mapping[$class])||isset($legacyIds[$id])
                ||preg_match('/^[A-Za-z0-9_.:-]{1,15}$/D',$id)!==1) throw new RuntimeException('EDUCATION_SCOPE_REVIEW',409);
            $mapping[$class]=true; $legacyIds[$id]=true;
            if ($r['valued']===null && $aula['valued']!==null) throw new RuntimeException('EDUCATION_SCOPE_REVIEW',409);
            // Do not silently reconcile historical projection differences.
            if ($r['valued']!==null && $aula['valued']!==null && $r['valued']!==$aula['valued']) throw new RuntimeException('EDUCATION_SCOPE_REVIEW',409);
            if ($gtaf!==$key['gtaf']) { if ($r['valued']===null) $pendingOther=true; continue; }
            $target[]=$r+['modern_id'=>$aula['id']];
        }
        foreach ($byClass as $class=>$r) if ((string)($r['gtaf']??'')!==''&&!isset($mapping[$class])) throw new RuntimeException('EDUCATION_SCOPE_REVIEW',409);
        if ($target===[]) throw new RuntimeException('EDUCATION_SCOPE_REVIEW',409);
        if (array_filter($target,static fn($r)=>$r['valued']===null)===[]) {
            foreach ($target as $r) if (($byClass[(string)$r['classroom']]['valued']??null)!==$r['valued']) throw new RuntimeException('EDUCATION_SCOPE_REVIEW',409);
            return ['target'=>[],'complete'=>false];
        }
        if (!IntranetEducationReports::eligible($target)||$course['valued']!==null) throw new RuntimeException('EDUCATION_SCOPE_REVIEW',409);
        return ['target'=>$target,'complete'=>!$pendingOther];
    }
    public static function confirm(array $key): void
    {
        $key=IntranetEducationReports::key($key); $db=self::connection(); $args=[$key['year'],$key['month'],$key['course']];
        $db->beginTransaction();
        try {
            $old=self::rows($db,"SELECT id_Curs AS id,AULA AS classroom,\x60Codi GTAF\x60 AS gtaf,data_valoracio AS valued,
                DATEDIFF(CURRENT_DATE,\x60DATA FIN\x60) AS days FROM cursos WHERE \x60ANY\x60=? AND BINARY MES=BINARY ? AND BINARY CURS=BINARY ?
                ORDER BY id_Curs LIMIT 101 FOR UPDATE",$args);
            $course=self::rows($db,"SELECT ID_CURS AS id,ID_AULA AS classrooms,DATA_VALORACIO AS valued FROM curs
                WHERE \x60ANY\x60=? AND BINARY MES=BINARY ? AND BINARY CURS=BINARY ? ORDER BY ID_CURS LIMIT 2 FOR UPDATE",$args);
            if (count($old)>100||count($course)!==1||$course[0]['classrooms']===null) throw new RuntimeException('EDUCATION_SCOPE_REVIEW',409);
            $modern=self::rows($db,"SELECT ID AS id,AULA AS classroom,GTAF_AULA AS gtaf,DATA_VALORACIO_AULA AS valued FROM aula
                WHERE ID_AULA=? ORDER BY ID LIMIT 101 FOR UPDATE",[$course[0]['classrooms']]);
            if (count($modern)>100) throw new RuntimeException('EDUCATION_SCOPE_REVIEW',409);
            $plan=self::plan($key,$old,$course[0],$modern);
            foreach ($plan['target'] as $r) {
                self::update($db,"UPDATE cursos SET data_valoracio=CURRENT_DATE WHERE BINARY id_Curs=BINARY ? AND BINARY CONVERT(\x60Codi GTAF\x60 USING utf8mb4)=BINARY ? AND data_valoracio IS NULL",[$r['id'],$key['gtaf']]);
                self::update($db,"UPDATE aula SET DATA_VALORACIO_AULA=CURRENT_DATE WHERE ID=? AND BINARY GTAF_AULA=BINARY ? AND DATA_VALORACIO_AULA IS NULL",[$r['modern_id'],$key['gtaf']]);
            }
            if ($plan['complete']) self::update($db,"UPDATE curs SET DATA_VALORACIO=CURRENT_DATE WHERE BINARY ID_CURS=BINARY ? AND DATA_VALORACIO IS NULL",[$course[0]['id']]);
            $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    }
}
