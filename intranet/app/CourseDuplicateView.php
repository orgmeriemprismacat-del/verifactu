<?php
declare(strict_types=1);
require_once __DIR__ . '/CourseDuplicateReader.php';

final class CourseDuplicateView
{
    private static function e(mixed $v): string
    {
        return htmlspecialchars((string)($v ?? '—'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function render(array $data, int $page, bool $canViewStudent): string
    {
        $route = CourseDuplicateReader::ROUTE;
        $html = '<section id="cursos" class="card card-blau duplicate-courses" aria-labelledby="duplicates-title">'
            . '<div class="card-header"><h2 id="duplicates-title" class="title">Duplicats</h2></div>'
            . '<div class="card-body"><p>Inscripcions dels últims 30 dies pendents de revisar: cursos ja realitzats, derivats o inscripcions duplicades.</p>'
            . '<p class="small text-muted">Imports informatius del WEB. Aquesta consulta no autoritza baixes, cobraments ni devolucions.</p>';
        if ($data['rows'] === []) {
            $html .= '<p>No hi ha resultats en aquesta pàgina.</p>';
        } else {
            $html .= '<div class="table-responsive"><table class="table table-hover table-striped text-center align-middle">'
                . '<thead><tr><th>Any</th><th>Mes</th><th>Curs</th><th>DNI</th><th>E-mail</th><th>Data Inscrit</th>'
                . '<th>Inscrit</th><th>A Pagar</th><th>Pagament</th><th>Motiu</th><th>Accions</th></tr></thead><tbody>';
            foreach ($data['rows'] as $r) {
                $state = match ((string)$r['state']) {'0'=>'NO INSCRIT','1'=>'INSCRIT',default=>'—'};
                $reason = match ($r['reason']) {'REALITZAT'=>'Curs ja realitzat','DERIVAT'=>'Curs derivat','DUPLICAT'=>'Inscripció duplicada',default=>'Revisar'};
                $date = (string)($r['date'] ?? '');
                $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date);
                if ($parsed !== false && $parsed->format('Y-m-d H:i:s') === $date) $date = $parsed->format('d/m/Y H:i:s');
                $html .= '<tr' . ((string)$r['pending'] === '1' ? ' class="text-danger"' : '') . '>';
                foreach ([$r['year'],$r['month'],$r['course'],$r['dni'],$r['email'],$date,$state,$r['price'],$r['paid'],$reason] as $v) {
                    $html .= '<td>' . self::e($v) . '</td>';
                }
                $html .= '<td>';
                // Keep the original student consultation link same-origin.
                // No authorization is inferred from this link; destination rechecks its own ACL.
                if ($canViewStudent && is_string($r['dni']) && trim($r['dni']) !== '') {
                    $html .= '<a class="duplicate-student-link" href="/alumnes/mostrar-alumne/#/' . self::e(rawurlencode($r['dni']))
                        . '" target="_blank" rel="noopener noreferrer" title="Consulta la informació de l’alumne">'
                        . '<i class="material-icons" aria-hidden="true">info</i><span>Consultar</span></a>';
                } else {
                    $html .= '—';
                }
                $html .= '</td></tr>';
            }
            $html .= '</tbody></table></div>';
        }
        $html .= '<nav class="pagination-row" aria-label="Paginació de duplicats">';
        if ($page > 1) $html .= '<a href="' . $route . '?pagina=' . ($page-1) . '">Anterior</a>';
        $html .= '<span>Pàgina ' . $page . '</span>';
        if ($data['has_more'] && $page < 999999) $html .= '<a href="' . $route . '?pagina=' . ($page+1) . '">Següent</a>';
        return $html . '</nav></div></section>';
    }
}
