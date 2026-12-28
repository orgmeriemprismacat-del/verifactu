<?php
declare(strict_types=1);

/** Private fragment. Host must enforce READ ACL before rendering. No public dispatcher. */
function renderCourseCancellationPreview(array $plan): string
{
    $e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $date = static function(mixed $value): string {
        $str=(string)$value;
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$str,$m) ? $m[3].'/'.$m[2].'/'.$m[1] : $str;
    };
    $state=match($plan['edition']['state']) {'1'=>'ACTIU','P'=>'PENDENT','0'=>'ANUL·LAT','T'=>'TANCAT',default=>$plan['edition']['state']};
    $html='<section class="course-cancellation-preview"><h4 class="course-impact-heading">Edició '.$e($plan['edition']['key']).' · '.$e($state).'</h4>'
        .'<div class="course-impact-metrics">';
    foreach (['enrollments'=>'Matrícules','academic_cancellations'=>'Baixes acadèmiques candidates','closed'=>'Ja tancades','review'=>'Revisió acadèmica'] as $key=>$label) {
        $html.='<div class="course-impact-metric'.($key==='review'&&$plan['counts'][$key]>0?' warn':'').'"><strong>'.$e($plan['counts'][$key]).'</strong><span>'.$e($label).'</span></div>';
    }
    $html.='</div><div class="course-impact-box"><h4>Informació econòmica WEB</h4>'
        .'<p>Amb pagament: <strong>'.$e($plan['counts']['web_paid_hints']).'</strong> · Amb referència de factura: <strong>'.$e($plan['counts']['invoice_hints']).'</strong> · Amb IDPAG: <strong>'.$e($plan['counts']['payment_link_hints']).'</strong></p>'
        .'<p class="course-impact-note">Els imports WEB són indicatius. El desament real comprova titularitat, imports i permisos amb els propietaris corresponents.</p></div>'
        .'<div class="course-impact-grid"><section class="course-impact-box"><h4>Tutors i aules</h4><ul>';
    foreach ($plan['tutors'] as $t) { $html.='<li>'.$e(trim(($t['NOM']??'').' '.($t['COGNOMS']??''))).' — '.$e($t['AULA']??'').'</li>'; }
    foreach ($plan['rooms'] as $a) { $html.='<li>Aula '.$e($a['AULA']??'').' · CUHO '.$e($a['ID_CUHO']??'').'</li>'; }
    if (!$plan['tutors']&&!$plan['rooms']) $html.='<li>Sense dades disponibles</li>';
    $html.='</ul></section><section class="course-impact-box"><h4>Properes edicions candidates</h4><ul>';
    foreach ($plan['future_editions'] as $d) { $html.='<li>'.$e($date($d['DATAI']??'')).' — '.$e($date($d['DATAF']??'')).'</li>'; }
    if (!$plan['future_editions']) $html.='<li>No hi ha edicions candidates</li>';
    $html.='</ul><small>No són ofertes confirmades.</small></section></div><h4 class="course-impact-table-heading">Matrícules</h4><div class="course-impact-table-wrap"><table class="course-impact-table"><thead><tr><th>ID</th><th>Estat</th><th>Acció acadèmica</th><th>Circuit</th><th>Pagament WEB (indicatiu)</th><th>Fiscal</th></tr></thead><tbody>';
    foreach ($plan['enrollments'] as $r) {
        $action=match($r['academic_action']) {'CANCEL_VIA_CANONICAL_SERVICE'=>'Donar de baixa','PRESERVE_CLOSED'=>'Conservar tancada',default=>'Cal revisar'};
        $owner=match($r['commercial_owner']??'ORDINARY') {'ORDINARY'=>'Individual','PACK'=>'PACK','GRUP'=>'GRUP','USOC'=>'USOC','REGAL'=>'REGAL',default=>'Cal revisar'};
        $html.='<tr><td>'.$e($r['id']).'</td><td>'.$e($r['state']).'</td><td><span class="course-impact-tag'.($r['academic_action']==='REVIEW'?' warn':'').'">'.$e($action).'</span></td><td>'.$e($owner).'</td><td>'.$e(number_format($r['web_paid_cents']/100,2,',','.')).' €</td><td>Pendent de comprovar</td></tr>';
    }
    return $html.'</tbody></table></div></section>';
}
