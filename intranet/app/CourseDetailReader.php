<?php
declare(strict_types=1);

/** CUR-002 exact edition read; no legacy search or write adapter. */
final class CourseDetailReader
{
    public const ROUTE='/curs/mostrar-curs/';

    public static function identity(array $query): array
    {
        if (array_keys($query)===['idCurs']) {
            $id=$query['idCurs'];
            if (!is_string($id) || !preg_match('/^([1-9][0-9]{3})([A-Za-z0-9_-]{1,50})(0[1-9]|1[0-2])$/D',$id,$m))
                throw new RuntimeException('INVALID_EDITION',422);
            return [$m[1],$m[3],$m[2]];
        }
        if (count($query)!==3 || array_diff(array_keys($query),['any','mes','curs'])!==[])
            throw new RuntimeException('INVALID_EDITION',422);
        foreach (['any','mes','curs'] as $key) if (!is_string($query[$key]??null)) throw new RuntimeException('INVALID_EDITION',422);
        if (!preg_match('/^[1-9][0-9]{3}$/D',$query['any'])
            || !preg_match('/^(0[1-9]|1[0-2])$/D',$query['mes'])
            || !preg_match('/^[A-Za-z0-9_-]{1,50}$/D',$query['curs']))
            throw new RuntimeException('INVALID_EDITION',422);
        return [$query['any'],$query['mes'],$query['curs']];
    }

    private static function rows(ConnexioWeb $web,string $sql,array $params): array
    {
        try {
            $stmt=$web->prepare($sql);
            if (!$stmt->bind_param(str_repeat('s',count($params)),...$params) || !$stmt->execute())
                throw new RuntimeException('COURSE_DETAIL_READ_FAILED',503);
            $result=$stmt->get_result();
            if ($result===false) throw new RuntimeException('COURSE_DETAIL_READ_FAILED',503);
            try {return $result->fetch_all(MYSQLI_ASSOC);} finally {$result->free();}
        } finally {$web->closeStmt();}
    }

    public static function read(ConnexioWeb $web,array $query): array
    {
        $key=self::identity($query);
        if (getenv('SIF_ENV')!=='development') throw new RuntimeException('DEV_REQUIRED',503);
        $normalized=self::rows($web,'SELECT ID_CURS,`ANY` AS edition_year,MES,CURS,NOM_CURS,DATAI,DATAF,HORES,CURS_ESCOLAR,GTAF,FISS,DATA_RESOL,DATA_QUAL,DATA_BLOQUEIG,DATA_VALORACIO,DATA_VALORACIO_FISS,ID_AULA,ESTAT,PUBLIC,OBSERVACIONS FROM curs WHERE `ANY`=? AND MES=? AND BINARY CURS=BINARY ? LIMIT 2',$key);
        $legacy=self::rows($web,'SELECT ID_CURS,AULA,`ANY` AS edition_year,MES,CURS,`NOM CURS` AS NOM_CURS,`DATA INICI` AS DATAI,`DATA FIN` AS DATAF,HORES,curs_escolar AS CURS_ESCOLAR,`Codi GTAF` AS GTAF,FISS,`Data Resol` AS DATA_RESOL,data_qualificacions AS DATA_QUAL,data_bloqueig AS DATA_BLOQUEIG,data_valoracio AS DATA_VALORACIO,data_valoracio_fiss AS DATA_VALORACIO_FISS,codi_udg,OBSERVACIONS FROM cursos WHERE `ANY`=? AND MES=? AND BINARY CURS=BINARY ? AND AULA=? LIMIT 2',[...$key,'A']);
        if (count($normalized)>1 || count($legacy)>1) throw new RuntimeException('AMBIGUOUS_EDITION',409);
        if (!$normalized && !$legacy) throw new RuntimeException('EDITION_NOT_FOUND',404);
        $edition=$normalized[0]??null;
        $old=$legacy[0]??null;
        foreach ([$edition,$old] as $row) {
            if ($row!==null && [(string)$row['edition_year'],(string)$row['MES'],(string)$row['CURS']]!==$key)
                throw new RuntimeException('AMBIGUOUS_EDITION',409);
        }
        if ($edition!==null && (string)$edition['ID_CURS']!==$key[0].$key[2].$key[1])
            throw new RuntimeException('EDITION_ID_MISMATCH',409);
        if ($old!==null && (string)$old['ID_CURS']!==$key[0].$key[2].$key[1].'A')
            throw new RuntimeException('EDITION_ID_MISMATCH',409);
        $rooms=$edition!==null && $edition['ID_AULA']!==null ? self::rows($web,
            'SELECT a.AULA,a.DATA_REVISIO,a.DATA_INFORME,a.OBS AS OBSERVACIONS,p.NOM,p.COGNOMS FROM aula a LEFT JOIN rel_cuho r ON r.ID_CUHO=a.ID_CUHO LEFT JOIN honoraris h ON h.ID=r.ID_HONO AND h.ACTIU=1 AND h.perfil=? LEFT JOIN personal p ON p.DNI=h.DNI_TUTOR WHERE a.ID_AULA=? ORDER BY a.AULA,p.NOM,p.COGNOMS',['tutor',(string)$edition['ID_AULA']]):[];
        $legacyRooms=self::rows($web,'SELECT c.AULA,c.DATA_REVISIO,c.DATA_INFORME,c.OBSERVACIONS,p.NOM,p.COGNOMS FROM cursos c LEFT JOIN personal p ON p.DNI=c.DNI_TUTOR WHERE c.`ANY`=? AND c.MES=? AND BINARY c.CURS=BINARY ? ORDER BY c.AULA,p.NOM,p.COGNOMS',$key);
        return ['identity'=>$key,'edition'=>$edition,'legacy'=>$old,'rooms'=>$rooms,'legacy_rooms'=>$legacyRooms];
    }
}
