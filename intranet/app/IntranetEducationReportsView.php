<?php
declare(strict_types=1);
require_once __DIR__.'/IntranetEducationReportsAccess.php';
final class IntranetEducationReportsView
{
    private static function e(mixed $v): string { return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
    private static function values(array $rows,string $key): string
    {
        $values=array_unique(array_map(static fn($r)=>trim((string)($r[$key]??'')),$rows));
        return implode(' / ',array_filter($values,static fn($v)=>$v!==''));
    }
    public static function render(array $data,int $page,bool $write,string $csrf): string
    {
        $e=self::e(...);
        $html='<section class="card card-blau education-reports" id="valora-cursos-ense" data-csrf="'.$e($csrf).'"><div class="card-header"><h2>Informes Ensenyament</h2></div><div class="card-body">'
            .'<p>Cursos amb GTAF pendents de valoració, finalitzats fa més de 20 dies (des de 2021). «L’he generat» registra la tasca feta, no crea ni envia l’informe.</p>';
        if (!$write) $html.='<p role="status">Mode consulta: l’edició no està habilitada o no tens el permís corresponent.</p>';
        if ($data['groups']===[]) $html.='<p>No hi ha resultats.</p>';
        else {
            $html.='<div class="table-responsive"><table class="table table-striped align-middle education-table"><thead><tr>';
            foreach (['Any','Mes','Curs','Aules','Nom del curs','Nom i cognoms tutor','Codi GTAF','Data inici','Data fi','Data resol. / tràmit','Data informe','Dies des de fi','Fitxer valoració','Data valoració'] as $label) $html.='<th scope="col">'.$e($label).'</th>';
            $html.='</tr></thead><tbody>';
            foreach ($data['groups'] as $g) {
                $key=$g['key']; $rows=$g['rows']??[]; $valid=empty($g['invalid']); $editable=$write&&$valid&&!empty($g['eligible']);
                $html.='<tr'.($valid?' data-scope="'.$e(json_encode($key,JSON_THROW_ON_ERROR)).'"':'').'>';
                foreach ([$key['year'],$key['month'],$key['course'],self::values($rows,'classroom'),self::values($rows,'title'),self::values($rows,'tutor'),$key['gtaf'],
                    self::values($rows,'start_date'),self::values($rows,'end_date'),trim(self::values($rows,'resolution').' '.self::values($rows,'procedure_code')),
                    self::values($rows,'report_date'),self::values($rows,'days')] as $value) $html.='<td>'.$e($value).'</td>';
                $html.='<td data-marker>';
                if (!$valid) $html.='Revisió manual';
                elseif ($g['marker']===true) $html.='<span class="education-generated">Generat</span>';
                elseif ($g['no_tutor']) $html.='<span class="education-review">Anul·lar GTAF</span>';
                elseif ($g['marker']===null) $html.='Registre privat no disponible';
                elseif ($editable) $html.='<button type="button" class="education-action education-negative" data-generated>L’he generat</button>';
                else $html.='No generat';
                $html.='</td><td>';
                if ($editable) $html.='<button type="button" class="education-action education-negative" data-select aria-pressed="false">No valoris</button>';
                elseif (!$valid||!$g['eligible']) $html.='<span class="education-review">Revisió manual</span>';
                else $html.='Pendent';
                $html.='</td></tr>';
            }
            $html.='</tbody></table></div>';
        }
        if ($write) $html.='<button class="boto-blau px-4 py-2" type="button" data-confirm>Confirma</button>';
        $html.='<p role="status" aria-live="polite" data-result></p><ul data-details></ul><a href="'.self::e(IntranetEducationReportsAccess::ROUTE).'?pagina='.$page.'">Actualitza la pàgina</a><nav aria-label="Pàgines dels informes" class="education-pages">';
        if ($page>1) $html.='<a href="?pagina='.($page-1).'">Anterior</a>';
        $html.='<span>Pàgina '.$page.'</span>';
        if ($data['more']) $html.='<a href="?pagina='.($page+1).'">Següent</a>';
        return $html.'</nav></div></section>';
    }
}
