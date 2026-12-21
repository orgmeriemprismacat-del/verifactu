<?php
declare(strict_types=1);

/** Private fragment. Host must enforce READ ACL before rendering. No public dispatcher. */
function renderCourseCancellationPreview(array $plan): string
{
    $e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html = '<section class="course-cancellation-preview"><h2>Impacte de l’anul·lació</h2>'
        . '<p>Edició: ' . $e($plan['edition']['key']) . ' · Estat: ' . $e($plan['edition']['state']) . '</p>'
        . '<p role="status">Mode transitori: execució bloquejada. Les dades WEB no acrediten disponibilitat de diners ni titularitat.</p><dl>';
    foreach (['enrollments'=>'Matrícules','academic_cancellations'=>'Baixes acadèmiques candidates','closed'=>'Ja tancades',
        'review'=>'Revisió acadèmica','web_paid_hints'=>'Amb PAGAMENT WEB','invoice_hints'=>'Amb referència de factura',
        'payment_link_hints'=>'Amb IDPAG'] as $key=>$label) {
        $html .= '<dt>' . $e($label) . '</dt><dd>' . $e($plan['counts'][$key]) . '</dd>';
    }
    $html .= '</dl><h3>Tutors i aules</h3><ul>';
    foreach ($plan['tutors'] as $t) { $html .= '<li>' . $e(($t['NOM'] ?? '') . ' ' . ($t['COGNOMS'] ?? '')) . ' — ' . $e($t['AULA'] ?? '') . '</li>'; }
    foreach ($plan['rooms'] as $a) { $html .= '<li>Aula ' . $e($a['AULA'] ?? '') . ' · CUHO ' . $e($a['ID_CUHO'] ?? '') . '</li>'; }
    $html .= '</ul><h3>Edicions candidates (no oferta confirmada)</h3><ul>';
    foreach ($plan['future_editions'] as $d) { $html .= '<li>' . $e($d['DATAI'] ?? '') . ' — ' . $e($d['DATAF'] ?? '') . '</li>'; }
    $html .= '</ul><h3>Matrícules</h3><table><thead><tr><th>ID</th><th>Estat</th><th>Acció acadèmica</th><th>Pagament WEB (indicatiu)</th><th>Fiscal</th></tr></thead><tbody>';
    foreach ($plan['enrollments'] as $r) {
        $html .= '<tr><td>' . $e($r['id']) . '</td><td>' . $e($r['state']) . '</td><td>' . $e($r['academic_action'])
            . '</td><td>' . $e(number_format($r['web_paid_cents']/100,2,',','.')) . ' €</td><td>Pendent de comprovar</td></tr>';
    }
    return $html . '</tbody></table><p>Cap baixa, devolució, canvi de curs ni correu s’executa des d’aquesta vista.</p>'
        . '<label><input type="checkbox" disabled> He revisat l’impacte de l’anul·lació</label> '
        . '<button type="button" disabled>Confirmar anul·lació (pendent d’integració)</button></section>';
}
