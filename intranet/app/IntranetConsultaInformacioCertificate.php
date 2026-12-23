<?php
declare(strict_types=1);

/** Specific correction of an unissued outcome. No generic certificate or lifecycle setter.
 * Uses the existing CUR-019 grading policy, ACL and dedicated writer credentials.
 */
final class IntranetConsultaInformacioCertificate
{
    public const FIELD='certificat_resultat';

    public static function eligible(array $row): bool
    {
        return count($row)===12 && (string)$row[5]==='1' && (string)$row[6]==='0'
            && ($row[9]===null || $row[9]==='') && (string)$row[10]==='0'
            && (string)$row[7]!=='' && !str_contains((string)$row[3],'0')
            && in_array($row[8],[null,'','no aprovat'],true);
    }

    /** The only supported transitions are already present in the CUR-019 writer. */
    public static function result(array $row,string $grade): ?string
    {
        if (!self::eligible($row)) return null;
        if (($row[8]===null || $row[8]==='') && $grade==='failed') return 'no aprovat';
        if ($row[8]==='no aprovat' && $grade==='passed') return '';
        return null;
    }

    private static function server(mysqli $conn): array
    {
        $rs=$conn->query('SELECT DATABASE(), @@server_uuid');
        if (!$rs) throw new RuntimeException('Origen WEB no verificat',503);
        try {$row=$rs->fetch_row();}
        finally {$rs->free();}
        if (!is_array($row)||$row[0]!=='web_dev'||!is_string($row[1])||$row[1]==='')
            throw new RuntimeException('Origen WEB no verificat',503);
        return $row;
    }

    /** No action unless the existing outcome owner also grants WRITE. */
    public static function proposal(mysqli $legacy,int $id,string $dni,array $row): ?array
    {
        if (!self::eligible($row)) return null;
        require_once __DIR__.'/CourseOutcomeWriter.php';
        require_once __DIR__.'/CourseOutcomeAccess.php';
        if (!CourseOutcomeWriter::enabled()) return null;
        CourseOutcomeAccess::actor(true,true);
        // Verify that the dedicated reader and audit connection address the same WEB database.
        $read=new ConnexioWeb();
        try {
            $read->connectarBD();
            if (self::server($legacy)!==self::server($read->connexio)) throw new RuntimeException('Origen WEB no verificat',503);
        } finally {if ($read->connexio instanceof mysqli) $read->desconectarBD();}
        $code=(string)$row[1].(string)$row[3].(string)$row[2];
        $hours=CourseOutcomeReader::rows($legacy,
            'SELECT c.HORES FROM curs c JOIN aula a ON a.ID_AULA=c.ID_AULA WHERE BINARY c.ID_CURS=BINARY ?
                AND c.ANY=? AND BINARY c.MES=BINARY ? AND BINARY c.CURS=BINARY ? AND BINARY a.AULA=BINARY ? LIMIT 2',
            [$code,$row[1],$row[2],$row[3],$row[4]],2);
        if (count($hours)!==1 || $hours[0]['HORES']===null) return null;
        $others=CourseOutcomeReader::rows($legacy,
            'SELECT ID FROM inscripcions WHERE USUARI=? AND ANY=? AND BINARY MES=BINARY ?
               AND BINARY CURS=BINARY ? AND BINARY Grup=BINARY ? AND NOT (BINARY DNI <=> BINARY ?) LIMIT 1',
            [$row[7],$row[1],$row[2],$row[3],$row[4],$dni],1);
        if ($others) return null;
        $mode=$row[8]==='no aprovat'?'no-superat':'superat';
        $found=CourseOutcomeReader::search([(string)$row[1],(string)$row[2],(string)$hours[0]['HORES'],$mode],$id);
        if (count($found)!==1) return null;
        $proof=$found[0];
        foreach (['ID'=>0,'ANY'=>1,'MES'=>2,'CURS'=>3,'Grup'=>4,'USUARI'=>7,'CERTIFICAT'=>8,'OBS_CERT'=>9] as $key=>$index) {
            if (!array_key_exists($key,$proof) || ($proof[$key]===null)!==($row[$index]===null)
                || (string)$proof[$key] !== (string)$row[$index]) return null;
        }
        $desired=self::result($row,(string)($proof['grade']??'unknown'));
        if ($desired===null || !in_array($proof['campus']??null,['moodle','antic'],true)) return null;
        // The existing reader allows case-insensitive lookup. Require additionally the exact
        // live username/course, not a deleted Moodle user or an ambiguous association.
        $class=$proof['campus']==='moodle'?ConnexioMoodle::class:ConnexioMoodleAntic::class;
        $moodle=new $class();
        try {
            $moodle->connectarBD();
            $courses=CourseOutcomeReader::rows($moodle->connexio,
                'SELECT id FROM mdl_course WHERE BINARY shortname=BINARY ? LIMIT 2',[$code.$row[4]],2);
            $users=CourseOutcomeReader::rows($moodle->connexio,
                'SELECT id FROM mdl_user WHERE BINARY username=BINARY ? AND deleted=0 LIMIT 2',[(string)$row[7]],2);
            if (count($courses)!==1 || count($users)!==1
                || (string)$courses[0]['id']!==(string)$proof['course']
                || (string)$users[0]['id']!==(string)$proof['user']) return null;
        } finally {if ($moodle->connexio instanceof mysqli) $moodle->desconectarBD();}
        return ['old'=>$row[8],'desired'=>$desired,'grade'=>$proof['grade'],
            'campus'=>$proof['campus'],'course'=>(string)$proof['course'],'user'=>(string)$proof['user']];
    }

    /** The same bounded independent writer configuration as CUR-019; never use the
     * broad legacy write credential for CERTIFICAT. */
    public static function writer(mysqli $legacy,string $legacyUser): PDO
    {
        require_once __DIR__.'/CourseOutcomeWriter.php';
        if (!CourseOutcomeWriter::enabled()) throw new RuntimeException('Correcció acadèmica no disponible',503);
        $dsn=(string)getenv('INTRA_COURSE_OUTCOME_WRITE_DSN');
        $user=(string)getenv('INTRA_COURSE_OUTCOME_WRITE_USER');
        if (strcasecmp($user,$legacyUser)===0 || strcasecmp($user,(string)getenv('SIF_LEGACY_DB_USER'))===0
            || strcasecmp($user,(string)getenv('SIF_DB_USER'))===0
            || !str_starts_with($dsn,'mysql:')) throw new RuntimeException('Writer acadèmic no disponible',503);
        $options=[];
        foreach (explode(';',substr($dsn,6)) as $part) {
            $kv=explode('=',$part,2);
            if (count($kv)!==2 || !in_array($kv[0],['host','port','dbname','charset'],true)
                || isset($options[$kv[0]]) || $kv[1]==='') throw new RuntimeException('Writer acadèmic no disponible',503);
            $options[$kv[0]]=$kv[1];
        }
        if (($options['dbname']??null)!=='web_dev' || ($options['charset']??null)!=='utf8mb4' || !isset($options['host'])
            || (isset($options['port']) && (!ctype_digit($options['port']) || (int)$options['port']<1 || (int)$options['port']>65535)))
            throw new RuntimeException('Writer acadèmic no disponible',503);
        $db=new PDO($dsn,$user,(string)getenv('INTRA_COURSE_OUTCOME_WRITE_PASSWORD'),[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_AUTOCOMMIT=>true]);
        if ($db->query('SELECT DATABASE(), @@server_uuid')->fetch(PDO::FETCH_NUM)!==self::server($legacy))
            throw new RuntimeException('Origen WEB no verificat',503);
        return $db;
    }

    public static function plan(int $id,string $dni,array $row,array $proof): array
    {
        require_once __DIR__.'/CourseOutcomeReader.php';
        $desired=self::result($row,(string)($proof['grade']??'unknown'));
        if ($desired===null || ($proof['desired']??null)!==$desired || !array_key_exists('old',$proof)
            || $proof['old']!==$row[8] || (string)$id!==(string)$row[0])
            throw new RuntimeException('Resultat acadèmic no acreditat',409);
        $sql="UPDATE inscripcions i LEFT JOIN inscripcions dup
            ON dup.ID<>i.ID AND dup.USUARI=i.USUARI AND dup.ANY=i.ANY AND BINARY dup.MES=BINARY i.MES
            AND BINARY dup.CURS=BINARY i.CURS AND BINARY dup.Grup=BINARY i.Grup
            AND NOT (BINARY dup.DNI <=> BINARY i.DNI)
            SET i.CERTIFICAT=? WHERE i.ID=? AND BINARY i.DNI=BINARY ? AND dup.ID IS NULL
            AND i.ANY=? AND BINARY i.MES=BINARY ? AND BINARY i.CURS=BINARY ? AND BINARY i.Grup=BINARY ?
            AND BINARY i.USUARI=BINARY ? AND i.`INSC CURS`='1' AND i.GENERAT=0
            AND (i.`OBS CERT` IS NULL OR BINARY i.`OBS CERT`=BINARY '') AND i.correu_curs_superat=0
            AND (BINARY i.CERTIFICAT <=> BINARY ?) AND i.CURS NOT LIKE '%0%' ".CourseOutcomeReader::GUARD;
        return ['sql'=>$sql,'params'=>[$desired,$id,$dni,$row[1],$row[2],$row[3],$row[4],$row[7],$row[8]],
            'effects'=>[self::FIELD=>['before'=>$row[8],'after'=>$desired]],
            'fields'=>[self::FIELD],'changes'=>[self::FIELD=>['old'=>$row[8],'value'=>$desired,'evidence'=>$proof]]];
    }
}
