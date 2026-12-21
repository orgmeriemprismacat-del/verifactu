<?php
declare(strict_types=1);
final class StudentCountView
{
    private static function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
    public static function form(array $options, string $year, string $month, string $result = ''): string
    {
        $html='<section class="student-count"><form id="student-count-form" method="get" action="/dades/nombre-alumnes/"><div class="card card-blau"><div class="card-header">CERCA</div><div class="card-body student-count-filters"><label for="student-count-year">Any</label><select required name="any" id="student-count-year">';
        foreach ($options['years'] as $y) $html.='<option value="'.self::e($y).'"'.($y===$year?' selected':'').'>'.self::e($y).'</option>';
        $html.='</select><label for="student-count-month">Mes</label><select name="mes" id="student-count-month"><option value="tots"'.($month==='tots'?' selected':'').'>Tots els mesos</option>';
        foreach ($options['months'] as $m) $html.='<option value="'.self::e($m).'"'.($m===$month?' selected':'').'>'.self::e($m).'</option>';
        return $html.'</select><button class="btn btn-primary" type="submit">Cerca</button></div></div></form><p id="student-count-status" role="status" aria-live="polite"></p><div id="resultats-cerca">'.$result.'</div></section>';
    }
    public static function results(array $data): string
    {
        $html='<section class="card card-blau student-count-results"><div class="card-header">COMPROVACIÓ DELS ALUMNES ENTRE EL CAMPUS I LA BD</div><div class="card-body"><p>Comparacions completades: '.self::e($data['checked']).'</p>';
        if ($data['issues']) {
            $html.='<p role="alert">Comprovació incompleta: curs Moodle absent o ambigu. Cal revisar: '.self::e(implode(', ',array_unique($data['issues']))).'.</p>';
        }
        foreach (['courses'=>'Comprovació als cursos','open'=>'Comprovació a les aules obertes'] as $key=>$title) {
            $html.='<h2>'.self::e($title).'</h2>';
            if (!$data[$key]) $html.='<p>'.(($data['checked_by_section'][$key] ?? 0) === 0 ? 'No s’ha completat cap comparació en aquest apartat.' : ($data['issues']?'No s’han detectat discrepàncies a les comparacions completades.':'No s’han detectat discrepàncies en l’abast comprovat.')).'</p>';
            foreach ($data[$key] as $group) {
                $html.='<h3>'.self::e($group['label']).'</h3><div class="student-count-table"><table class="table table-striped"><thead><tr><th>CURS</th>'.($key==='courses'?'<th>MES</th><th>AULA</th>':'').'<th>USUARI</th><th>CORREU CAMPUS</th><th>CORREU BD</th><th>DISCREPÀNCIA</th></tr></thead><tbody>';
                foreach (['missing'=>'Falta al campus','extra'=>'Sobra al campus'] as $kind=>$label) foreach ($group[$kind] as $user) {
                    $mail=self::e($user['email']);
                    $html.='<tr><td>'.self::e($group['course'] ?? $group['label']).'</td>'.($key==='courses'?'<td>'.self::e($group['month'] ?? '').'</td><td>'.self::e($group['classroom'] ?? '').'</td>':'').'<td>'.self::e($user['username']).'</td><td>'.($kind==='extra'?$mail:'').'</td><td>'.($kind==='missing'?$mail:'').'</td><td>'.$label.'</td></tr>';
                }
                $html.='</tbody></table></div>';
            }
        }
        return $html.'<p>AUDO, AUDOC i EIDOC: comprovació del dret d’accés en el sentit WEB → campus, segons el circuit original. Les comparacions d’aules obertes no estan limitades pel mes.</p></div></section>';
    }
}
