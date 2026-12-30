<?php
declare(strict_types=1);
require_once __DIR__ . '/CourseDuplicateReader.php';

final class CourseDuplicateView
{
    private static function e(mixed $v): string
    {
        return htmlspecialchars((string)($v ?? '—'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function stateBadge(mixed $state): string
    {
        [$label, $class] = match ((string)$state) {
            '0' => ['NO INSCRIT', 'duplicate-state-pending'],
            '1' => ['INSCRIT', 'duplicate-state-active'],
            default => ['—', 'duplicate-state-unknown'],
        };
        return '<span class="duplicate-state ' . $class . '">' . $label . '</span>';
    }

    public static function render(array $data, int $page, bool $canViewStudent): string
    {
        $route = CourseDuplicateReader::ROUTE;
        $html = '<section id="cursos" class="card card-blau duplicate-courses" aria-labelledby="duplicates-title">'
            . '<div class="card-header"><h2 id="duplicates-title" class="title">Inscripcions per revisar</h2></div>'
            . '<div class="card-body"><div class="duplicates-intro">'
            . '<p>Inscripcions dels últims 30 dies amb un curs ja realitzat, derivat o una inscripció duplicada.</p>'
            . '<p class="small text-muted">Imports informatius del WEB.</p></div>';
        if ($data['rows'] === []) {
            $html .= '<p class="duplicates-empty" role="status">No hi ha resultats en aquesta pàgina.</p>';
        } else {
            $html .= '<div class="table-responsive" role="region" aria-label="Inscripcions detectades" tabindex="0">'
                . '<table class="table table-hover table-striped text-center align-middle">'
                . '<thead><tr><th scope="col">Any</th><th scope="col">Mes</th><th scope="col">Curs</th>'
                . '<th scope="col">DNI</th><th scope="col">E-mail</th><th scope="col">Data inscripció</th>'
                . '<th scope="col">Inscrit</th><th scope="col">A pagar</th><th scope="col">Pagament</th>'
                . '<th scope="col">Motiu</th><th scope="col">Accions</th></tr></thead><tbody>';
            foreach ($data['rows'] as $r) {
                $reason = match ($r['reason']) {
                    'REALITZAT' => 'Curs ja realitzat',
                    'DERIVAT' => 'Curs derivat',
                    'DUPLICAT' => 'Inscripció duplicada',
                    default => 'Revisar',
                };
                $date = (string)($r['date'] ?? '');
                $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date);
                if ($parsed !== false && $parsed->format('Y-m-d H:i:s') === $date) {
                    // Date::getDataFomatDDMMYYYY_HHMMSS() omitted midnight in the original.
                    $date = $parsed->format('H:i:s') === '00:00:00'
                        ? $parsed->format('d/m/Y') : $parsed->format('d/m/Y H:i:s');
                }
                $pending = (string)$r['pending'] === '1';
                $html .= '<tr' . ($pending ? ' class="duplicate-pending"' : '') . '>';
                foreach ([$r['year'],$r['month'],$r['course'],$r['dni'],$r['email'],$date] as $v) {
                    $html .= '<td>' . self::e($v) . '</td>';
                }
                $html .= '<td>' . self::stateBadge($r['state']) . '</td>'
                    . '<td class="duplicate-amount">' . self::e($r['price']) . '</td>'
                    . '<td class="duplicate-amount">' . self::e($r['paid'])
                    . ($pending ? '<span class="duplicate-payment-label">Pendent</span>' : '') . '</td>'
                    . '<td class="duplicate-reason">' . self::e($reason) . '</td><td>';
                // Keep the original student consultation link same-origin.
                // No authorization is inferred from this link; destination rechecks its own ACL.
                if ($canViewStudent && is_string($r['dni']) && trim($r['dni']) !== '') {
                    $html .= '<a class="duplicate-student-link" href="/alumnes/mostrar-alumne/#/' . self::e(rawurlencode($r['dni']))
                        . '" target="_blank" rel="noopener noreferrer" title="Consulta la informació de l’alumne (finestra nova)"'
                        . ' aria-label="Consultar l’alumne de la matrícula ' . self::e($r['id']) . ' (finestra nova)">'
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
        $html .= '<span aria-current="page">Pàgina ' . $page . '</span>';
        if ($data['has_more'] && $page < 999999) $html .= '<a href="' . $route . '?pagina=' . ($page+1) . '">Següent</a>';
        return $html . '</nav></div></section>';
    }
}
