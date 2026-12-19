<?php
declare(strict_types=1);
final class CourseOutcomeView {
    private static function e(mixed $v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    public static function render(array $options,array $filters,array $rows,bool $canWrite,string $csrf,bool $searched): string {
        $e=self::e(...);
        $html='<section class="course-outcome card card-blau"><h1>Curs superat / no superat</h1><form method="get" action="'.CourseOutcomeAccess::ROUTE.'" id="course-outcome-search">';
        foreach (['any'=>'Any','mes'=>'Mes','hores'=>'Hores'] as $key=>$label) {
            $idx=array_search($key,['any','mes','hores'],true);
            $html.='<label>'.$label.' <select name="'.$key.'" required>';
            foreach($options[$key] as $opt) $html.='<option value="'.$e($opt).'"'.(($filters[$idx]??null)===$opt?' selected':'').'>'.$e($opt).'</option>';
            $html.='</select></label>';
        }
        $html.='<label>Resultat <select name="estat"><option value="superat">Curs superat</option><option value="no-superat"'.(($filters[3]??null)==='no-superat'?' selected':'').'>Curs no superat</option></select></label><button class="boto-blau" type="submit">Cerca</button></form>';
        $html.='<p role="status" id="course-outcome-message">Els avisos a alumnes i tutors encara estan deshabilitats: pendent validar correu compartit i deute. Cap correu enviat ni certificat generat.</p>';
        if (!$canWrite) $html.='<p>Canvis acadèmics no disponibles: permís WRITE o writer DEV pendent.</p>';
        if (!$searched) return $html.'</section>';
        $html.='<div id="course-outcome-results" data-csrf="'.$e($csrf).'">';
        if (!$rows) return $html.'<p>No hi ha alumnes pendents amb aquests filtres.</p></div></section>';
        $html.='<label>'.($filters[3]==='superat'?'Data disponibilitat certificat':'Data límit per finalitzar').'<input type="date" disabled></label>';
        $last=null;
        foreach($rows as $r) {
            $course=$r['CURS'];
            if($course!==$last) {
                if($last!==null) $html.='</tbody></table></div>';
                $last=$course;
                $html.='<h2>'.$e($r['TITOL']).' — '.$e($course).'</h2><div class="table-responsive"><table class="table table-striped"><thead><tr><th>Tipus / grup</th><th>Tutor/a</th><th>Alumne/a</th><th>Observacions</th><th>Import WEB (orientatiu)</th><th>Obs. certificat</th><th>Campus</th><th>Seguiment</th><th>Acció</th><th>Avisos</th></tr></thead><tbody>';
            }
            $debt=($r['ENTITAT']!==null && $r['ENTITAT']!=='')?'Pagador entitat · revisar':(is_numeric($r['A_PAGAR']) && is_numeric($r['PAGAMENT'])?number_format(max(0,(float)$r['A_PAGAR']-(float)$r['PAGAMENT']),2,',','.').' €':'Revisar');
            $grade=$r['grade']??'unknown';
            $campus=match($grade){'passed'=>'Superat','failed'=>'No superat',default=>'Sense verificació'};
            // IDs are verified on the campus read connection. Do not construct production links in DEV.
            $links='';
            $host=$r['campus']??'';
            if (isset($r['course'],$r['user']) && in_array($host,['moodle','antic'],true)) {
                $links=' · Curs '.(int)$r['course'].' / usuari '.(int)$r['user'];
            }
            $btn=$canWrite && CourseOutcomeWriter::canCorrect($r) && CourseOutcomeWriter::canChange($filters[3],$grade)?'<button type="button" class="boto-blau course-outcome-change" data-id="'.(int)$r['ID'].'">'.($filters[3]==='superat'?'Marcar no superat':'Marcar superat').'</button>':'—';
            $html.='<tr><td>'.$e($r['TIPUS_INSC']).' / '.$e($r['Grup']).'</td><td>'.$e($r['TUTOR']).'</td><td>'.$e($r['NOM'].' '.$r['COGNOMS']).'</td><td>'.$e($r['OBSERVACIONS']).'</td><td>'.$e($debt).'</td><td>'.$e($r['OBS_CERT']).'</td><td>'.$e($campus.$links).'</td><td>'.$e($r['SEGUIMENT']??'').'</td><td>'.$btn.'</td><td><button type="button" disabled>Avisar tutor/a</button>'.($filters[3]==='superat'?'<button type="button" disabled>Avisar alumne/a</button>':'').'</td></tr>';
        }
        return $html.'</tbody></table></div></div></section>';
    }
}
