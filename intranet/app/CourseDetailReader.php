<?php
declare(strict_types=1);

/** CUR-002 exact edition read; no legacy search or write adapter. */
final class CourseDetailReader
{
    public const ROUTE='/curs/mostrar-curs/';
    // Room metadata and the original active honorarium relation are
    // independent sources. A failed tutor read is not an unassigned room.
    public const ROOM_SQL='SELECT a.AULA,a.ID_CUHO,a.DATA_REVISIO,a.DATA_INFORME,a.OBS AS OBSERVACIONS FROM aula a WHERE a.ID_AULA=? ORDER BY a.AULA,a.ID_CUHO';
    public const HONORARIA_SQL='SELECT a.AULA,a.ID_CUHO,p.NOM,p.COGNOMS FROM aula a INNER JOIN rel_cuho r ON r.ID_CUHO=a.ID_CUHO INNER JOIN honoraris h ON h.ID=r.ID_HONO LEFT JOIN personal p ON p.DNI=h.DNI_TUTOR WHERE a.ID_AULA=? AND r.ACTIU=1 AND h.PERFIL=? ORDER BY a.AULA,a.ID_CUHO,p.NOM,p.COGNOMS';

    public static function combineRooms(array $rooms,array $assignments,bool $verified):array
    {
        $byRoom=[];
        foreach ($assignments as $row) {
            $key=json_encode([(string)$row['AULA'],(string)$row['ID_CUHO']],JSON_THROW_ON_ERROR);
            $byRoom[$key][]=['NOM'=>$row['NOM'],'COGNOMS'=>$row['COGNOMS']];
        }
        $out=[];
        foreach ($rooms as $room) {
            $key=json_encode([(string)$room['AULA'],(string)$room['ID_CUHO']],JSON_THROW_ON_ERROR);
            $names=$byRoom[$key]??[['NOM'=>null,'COGNOMS'=>null]];
            foreach ($names as $name) {
                $out[]=$room+$name+['tutor_verified'=>$verified];
            }
            unset($byRoom[$key]);
        }
        // An assignment to a room absent from the first source means the
        // live read is inconsistent (e.g. concurrent classroom changes).
        if ($verified&&$byRoom!==[]) throw new RuntimeException('COURSE_DETAIL_ROOM_SCOPE_CHANGED',409);
        return $out;
    }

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

    /** mysqli prepared reads must work without mysqlnd/get_result. Preserve
     * NULL values and copy bound values before the next fetch overwrites them. */
    public static function boundRows(object $stmt):array
    {
        if (!$stmt->store_result()) throw new RuntimeException('COURSE_DETAIL_READ_FAILED',503);
        $metadata=$stmt->result_metadata();
        if ($metadata===false) throw new RuntimeException('COURSE_DETAIL_READ_FAILED',503);
        try {
            $fields=$metadata->fetch_fields();
            $values=array_fill(0,count($fields),null);$refs=[];
            foreach ($values as $i=>&$value) $refs[$i]=&$value;
            unset($value);
            if ($fields===[]||!$stmt->bind_result(...$refs)) throw new RuntimeException('COURSE_DETAIL_READ_FAILED',503);
            $rows=[];
            while (($ok=$stmt->fetch())===true) {
                $row=[];
                foreach ($fields as $i=>$field) $row[$field->name]=$values[$i];
                $rows[]=$row;
            }
            if ($ok===false || count($rows)!==(int)$stmt->num_rows)
                throw new RuntimeException('COURSE_DETAIL_READ_FAILED',503);
            return $rows;
        } finally {$metadata->free();$stmt->free_result();}
    }

    private static function rows(ConnexioWeb $web,string $sql,array $params): array
    {
        try {
            $stmt=$web->prepare($sql);
            if (!$stmt->bind_param(str_repeat('s',count($params)),...$params) || !$stmt->execute())
                throw new RuntimeException('COURSE_DETAIL_READ_FAILED',503);
            return self::boundRows($stmt);
        } finally {$web->closeStmt();}
    }

    public static function matchesIdentity(array $row,array $key,bool $legacy):bool
    {
        $month=(string)($row['MES']??'');
        if (!preg_match('/^(?:0?[1-9]|1[0-2])$/D',$month)) return false;
        if ([(string)($row['edition_year']??''),str_pad($month,2,'0',STR_PAD_LEFT),(string)($row['CURS']??'')]!==$key) return false;
        $id=$key[0].$key[2].$key[1];
        return $legacy
            ? ($row['AULA']??null)==='A'&&in_array((string)($row['ID_CURS']??''),[$id,$id.'A'],true)
            : (string)($row['ID_CURS']??'')===$id;
    }

    /** Source-level read failures are not empty rows or proof of absence.
     * Return a correlation reference only, log no SQL or personal data. */
    public static function logFailure(Throwable $error,string $source):string
    {
        $ref=bin2hex(random_bytes(8));
        error_log('INTRA_COURSE_DETAIL_FAIL ref='.$ref.' stage='.$source.' class='.get_class($error)
            .' mysql_errno='.($error instanceof mysqli_sql_exception?(int)$error->getCode():0)
            .' source='.basename($error->getFile()).':'.$error->getLine().' release=CUR002_20261230_SPLIT_ROOMS_V2');
        return $ref;
    }

    public static function read(ConnexioWeb $web,array $query): array
    {
        $key=self::identity($query);
        if (getenv('SIF_ENV')!=='development') throw new RuntimeException('DEV_REQUIRED',503);
        $unavailable=[];
        $source=static function(string $name,ConnexioWeb $web,string $sql,array $params)use(&$unavailable):array {
            try {return self::rows($web,$sql,$params);}
            catch (Throwable $e) {$unavailable[$name]=self::logFailure($e,$name);return [];}
        };
        $normalized=$source('NORMALIZED',$web,'SELECT ID_CURS,`ANY` AS edition_year,MES,CURS,NOM_CURS,DATAI,DATAF,HORES,CURS_ESCOLAR,GTAF,FISS,DATA_RESOL,DATA_QUAL,DATA_BLOQUEIG,DATA_VALORACIO,DATA_VALORACIO_FISS,ID_AULA,ESTAT,PUBLIC,OBSERVACIONS FROM curs WHERE `ANY`=? AND MES=? AND BINARY CURS=BINARY ? LIMIT 2',$key);
        $legacy=$source('LEGACY',$web,'SELECT ID_CURS,AULA,`ANY` AS edition_year,MES,CURS,`NOM CURS` AS NOM_CURS,`DATA INICI` AS DATAI,`DATA FIN` AS DATAF,HORES,curs_escolar AS CURS_ESCOLAR,`Codi GTAF` AS GTAF,FISS,`Data Resol` AS DATA_RESOL,data_qualificacions AS DATA_QUAL,data_bloqueig AS DATA_BLOQUEIG,data_valoracio AS DATA_VALORACIO,data_valoracio_fiss AS DATA_VALORACIO_FISS,codi_udg,OBSERVACIONS FROM cursos WHERE `ANY`=? AND MES=? AND BINARY CURS=BINARY ? AND AULA=? LIMIT 2',[...$key,'A']);
        if (count($normalized)>1 || count($legacy)>1) throw new RuntimeException('AMBIGUOUS_EDITION',409);
        if (!$normalized && !$legacy) throw new RuntimeException($unavailable===[]?'EDITION_NOT_FOUND':'COURSE_DETAIL_READ_FAILED',$unavailable===[]?404:503);
        $edition=$normalized[0]??null;
        $old=$legacy[0]??null;
        if ($edition!==null&&!self::matchesIdentity($edition,$key,false)) throw new RuntimeException('EDITION_ID_MISMATCH',409);
        if ($old!==null&&!self::matchesIdentity($old,$key,true)) throw new RuntimeException('EDITION_ID_MISMATCH',409);
        $rooms=[];
        if ($edition!==null && $edition['ID_AULA']!==null) {
            $roomId=(string)$edition['ID_AULA'];
            $rooms=$source('ROOMS',$web,self::ROOM_SQL,[$roomId]);
            if (!isset($unavailable['ROOMS'])) {
                $assignments=$source('HONORARIA',$web,self::HONORARIA_SQL,[$roomId,'tutor']);
                try {$rooms=self::combineRooms($rooms,$assignments,!isset($unavailable['HONORARIA']));}
                catch (Throwable $e) {
                    $unavailable['HONORARIA']=self::logFailure($e,'HONORARIA');
                    $rooms=self::combineRooms($rooms,[],false);
                }
            }
        }
        $legacyRooms=$source('LEGACY_ROOMS',$web,'SELECT c.AULA,c.DATA_REVISIO,c.DATA_INFORME,c.OBSERVACIONS,p.NOM,p.COGNOMS FROM cursos c LEFT JOIN personal p ON p.DNI=c.DNI_TUTOR WHERE c.`ANY`=? AND c.MES=? AND BINARY c.CURS=BINARY ? ORDER BY c.AULA,p.NOM,p.COGNOMS',$key);
        $counts=$source('CENSUS',$web,"SELECT `INSC CURS` AS state,COUNT(*) AS total FROM inscripcions WHERE `ANY`=? AND MES=? AND CURS=? AND NOT (`INSC CURS` <=> 'D') GROUP BY `INSC CURS` ORDER BY `INSC CURS`",$key);
        return ['identity'=>$key,'edition'=>$edition,'legacy'=>$old,'rooms'=>$rooms,'legacy_rooms'=>$legacyRooms,'counts'=>$counts,'unavailable'=>$unavailable];
    }
}
