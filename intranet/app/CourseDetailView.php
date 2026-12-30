<?php
declare(strict_types=1);
final class CourseDetailView
{
    private static function e(mixed $v): string {
        return htmlspecialchars((string)($v??'—'),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }
    public static function placeholder(): string {
        return '<div id="course-detail-content" aria-busy="true"><p role="status">Carregant l’apartat…</p><noscript>Cal JavaScript per consultar el curs.</noscript></div>';
    }
    public static function search(): string {
        return '<section id="mostrar-curs" class="card card-blau"><div class="card-header"><h2>Consulta del curs</h2></div><div class="card-body"><form id="course-detail-search" method="get" action="/curs/mostrar-curs/"><label for="codiCurs">Codi complet d’edició</label><input id="codiCurs" name="idCurs" class="form-control" required maxlength="56" placeholder="ANY + CURS + MES"><button id="cercar-curs" class="boto-blau" type="submit">Cerca</button></form><p>Consulta exacta. La cerca avançada i l’edició resten pendents de CUR-002.</p><p id="course-detail-message" role="status" aria-live="polite"></p></div></section><div id="course-detail-result" class="card card-blau mt-3" aria-live="polite"></div>';
    }
    public static function render(array $data): string {
        [$year,$month,$code]=$data['identity'];
        $labels=['NOM_CURS'=>'Nom curs','DATAI'=>'Data inici','DATAF'=>'Data fi','HORES'=>'Hores','CURS_ESCOLAR'=>'Curs escolar','GTAF'=>'Codi GTAF','FISS'=>'Codi FISS','DATA_RESOL'=>'Data resolució','DATA_QUAL'=>'Data qualificació','DATA_BLOQUEIG'=>'Data bloqueig','DATA_VALORACIO'=>'Valoració GTAF','DATA_VALORACIO_FISS'=>'Valoració FISS','OBSERVACIONS'=>'Observacions'];
        $n=$data['edition'];$l=$data['legacy'];
        $html='<section class="course-detail"><h2>'.self::e($year.' '.$code.' '.$month).'</h2><p>Només consulta. Les dues fonts acadèmiques es mostren separades; no es modifiquen dades.</p><h3 id="dades-estat-inscripcio">Estat de l’edició</h3><dl><dt>Estat curs</dt><dd>'.self::e(match((string)($n['ESTAT']??'')){'1'=>'ACTIU','P'=>'PENDENT','0'=>'ANUL·LAT','T'=>'TANCAT',default=>'No acreditat'}).'</dd><dt>Publicació WEB (flag)</dt><dd>'.self::e($n['PUBLIC']??null).'</dd><dt>Codi UDG legacy</dt><dd>'.self::e($l['codi_udg']??null).'</dd></dl><p>No s’ha verificat obertura efectiva d’inscripcions, disponibilitat, Moodle ni situació econòmica.</p>';
        $unavailable=$data['unavailable']??[];
        foreach (['NORMALIZED'=>'curs','LEGACY'=>'cursos (A)','ROOMS'=>'aules','HONORARIA'=>'assignacions d’honoraris','LEGACY_ROOMS'=>'aules legacy','CENSUS'=>'cens'] as $name=>$label) {
            if (isset($unavailable[$name])) $html.='<p role="status">No s’ha pogut consultar '.self::e($label).'. Referència: '.self::e($unavailable[$name]).'.</p>';
        }
        if (($n===null&&!isset($unavailable['NORMALIZED'])) || ($l===null&&!isset($unavailable['LEGACY'])))
            $html.='<p role="status">Una de les fonts acadèmiques no té l’edició. Revisar abans d’editar.</p>';
        if (isset($data['counts'])&&!isset($unavailable['CENSUS'])) {
            $labelsState=['0'=>'Pendents de baixa si s’anul·la','1'=>'Estat 1 (no inclòs al cens original d’anul·lació)','X'=>'Donades de baixa'];
            $html.='<h3>Cens actual de matrícules</h3><dl>';
            foreach ($data['counts'] as $row) {
                $state=(string)($row['state']??'');
                $html.='<dt>'.self::e($labelsState[$state]??('Estat '.($state!==''?$state:'no informat'))).'</dt><dd>'.self::e($row['total']).'</dd>';
            }
            if ($data['counts']===[]) $html.='<dt>Matrícules</dt><dd>0</dd>';
            $html.='</dl><p>No inclou les descartades (D). El cens original de l’anul·lació es consulta al resum de recuperació.</p>';
        }
        $html.='<h3 id="dades-edicio">Dades de l’edició</h3><table class="table table-striped"><thead><tr><th>Camp</th><th>curs</th><th>cursos (A)</th></tr></thead><tbody>';
        foreach($labels as $key=>$label) {
            $a=$n[$key]??null;$b=$l[$key]??null;
            $html.='<tr><th scope="row">'.self::e($label).'</th><td>'.self::e($a).'</td><td>'.self::e($b).($n!==null&&$l!==null&&(string)$a!==(string)$b?' <small>Revisar diferència</small>':'').'</td></tr>';
        }
        $html.='</tbody></table><h3 id="dades-aula">Dades de les aules</h3>';
        foreach(['rooms'=>'aula / honoraris','legacy_rooms'=>'cursos'] as $key=>$label) {
            $html.='<h4>'.self::e($label).'</h4><table class="table table-striped"><thead><tr><th>Aula</th><th>Tutor/a</th><th>Informe</th><th>Revisió</th><th>Observacions</th></tr></thead><tbody>';
            if (!$data[$key]) {
                $unread=isset($unavailable[$key==='rooms'?'ROOMS':'LEGACY_ROOMS'])||($key==='rooms'&&isset($unavailable['NORMALIZED']));
                $html.='<tr><td colspan="5">'.($unread?'Font no disponible.':'No hi ha aules en aquesta font.').'</td></tr>';
            }
            foreach($data[$key] as $row) {
                $name=trim(($row['NOM']??'').' '.($row['COGNOMS']??''));
                $html.='<tr><td>'.self::e($row['AULA']).'</td><td>'.self::e(($row['tutor_verified']??true)===false?'No acreditat':($name!==''?$name:null)).'</td><td>'.self::e($row['DATA_INFORME']).'</td><td>'.self::e($row['DATA_REVISIO']).'</td><td>'.self::e($row['OBSERVACIONS']).'</td></tr>';
            }
            $html.='</tbody></table>';
        }
        return $html.'<p>Edició de dades, accés a Moodle, consulta individual d’alumnes i operacions econòmiques no recuperades en aquest increment.</p></section>';
    }
}
