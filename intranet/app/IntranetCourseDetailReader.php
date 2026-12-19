<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetEnrollmentCourseNavigation.php';

/** #2022: exact, read-only WEB course and classroom projection. */
final class IntranetCourseDetailReader
{
    public const ROUTE='/curs/mostrar-curs/';
    public const SQL='SELECT c.ID_CURS,c.NOM_CURS,c.ANY,c.MES,c.CURS,c.HORES,c.DATAI,c.DATAF,
        c.CURS_ESCOLAR,c.ESTAT,c.DATA_QUAL,c.DATA_BLOQUEIG,a.AULA,a.GTAF_AULA,a.CONFIRMAT,a.DATA_REVISIO,
        (SELECT COUNT(*) FROM inscripcions i WHERE i.ANY=c.ANY AND i.CURS=c.CURS
            AND i.MES=c.MES AND i.Grup=a.AULA AND i.`INSC CURS` IN (\'0\',\'1\')) AS TOTAL
        FROM curs c INNER JOIN aula a ON a.ID_AULA=c.ID_AULA
        WHERE BINARY c.ID_CURS=BINARY ? AND BINARY a.AULA=BINARY ? LIMIT 2';

    public static function parts(mixed $value): array
    {
        $code=IntranetEnrollmentCourseNavigation::courseCode($value);
        if ($code===null) throw new RuntimeException('Codi de curs invàlid',422);
        return [substr($code,0,-1),substr($code,-1)];
    }

    public static function read(LegacyConnexioWeb $web, string $code): array
    {
        [$edition,$group]=self::parts($code);
        $stmt=$web->prepare(self::SQL);
        if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('Consulta no disponible',503);
        try {
            if (!$stmt->bind_param('ss',$edition,$group) || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('Consulta no disponible',503);
            }
            if ($stmt->num_rows!==1) throw new RuntimeException('Curs o aula no localitzat de manera inequívoca',404);
            $keys=['ID_CURS','NOM_CURS','ANY','MES','CURS','HORES','DATAI','DATAF','CURS_ESCOLAR','ESTAT',
                'DATA_QUAL','DATA_BLOQUEIG','AULA','GTAF_AULA','CONFIRMAT','DATA_REVISIO','TOTAL'];
            $row=array_fill_keys($keys,null);
            $bindings=[];
            foreach ($row as &$v) $bindings[]=&$v;
            unset($v);
            if (!$stmt->bind_result(...$bindings) || $stmt->fetch()!==true
                || $row['ID_CURS']!==$edition || $row['AULA']!==$group) {
                throw new RuntimeException('Consulta no disponible',503);
            }
            return $row;
        } finally { $stmt->close(); }
    }

    private static function e(mixed $v): string {
        return htmlspecialchars((string)($v ?? '—'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }

    public static function render(?array $row,string $code=''): string
    {
        $html='<section class="card card-blau"><div class="card-header"><h2>Consulta curs</h2></div><div class="card-body">'
            .'<form action="'.self::ROUTE.'" method="get"><label for="course-code">Codi de curs i aula</label> '
            .'<input id="course-code" name="codi" maxlength="16" required value="'.self::e($code).'"> '
            .'<button type="submit" class="btn btn-primary">Consulta</button></form>';
        if ($row!==null) {
            $html.='<h3>'.self::e($row['NOM_CURS']).'</h3><dl>';
            foreach (['Codi edició'=>'ID_CURS','Aula'=>'AULA','Any'=>'ANY','Mes'=>'MES','Curs escolar'=>'CURS_ESCOLAR',
                'Hores'=>'HORES','Inici'=>'DATAI','Fi'=>'DATAF','GTAF aula'=>'GTAF_AULA','Estat'=>'ESTAT',
                'Qualificacions'=>'DATA_QUAL','Bloqueig'=>'DATA_BLOQUEIG','Revisió aula'=>'DATA_REVISIO',
                'Aula confirmada'=>'CONFIRMAT','Inscripcions pendents i actives'=>'TOTAL'] as $label=>$key) {
                $html.='<dt>'.self::e($label).'</dt><dd>'.self::e($row[$key]??null).'</dd>';
            }
            $html.='</dl>';
        }
        return $html.'<p class="small text-muted">Consulta acadèmica de lectura. No modifica cursos, aules ni matrícules.</p></div></section>';
    }
}
