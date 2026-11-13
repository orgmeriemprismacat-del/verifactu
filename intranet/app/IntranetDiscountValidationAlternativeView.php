<?php

declare(strict_types=1);

/** Presentation only. Both layouts use the canonical page, queue and action controllers. */
final class IntranetDiscountValidationAlternativeView
{
    public static function content(array $types): string
    {
        $html = '<header class="validation-intro"><h1>Validar descomptes</h1>'
            . '<p>Revisa els justificants i aplica la validació de cada inscripció.</p></header>'
            . '<details class="validation-legend"><summary>Llegenda de descomptes</summary>'
            . '<div class="validation-legend-items">';
        foreach ($types as [$colour, $icon, $label]) {
            $html .= '<span class="validation-legend-item"><span class="label tipus-desc '
                . self::escape($colour) . '"><i class="material-icons" aria-hidden="true">'
                . self::escape($icon) . '</i></span><span>' . self::escape($label) . '</span></span>';
        }
        $html .= '</div></details>';
        $html .= self::section('novices', 'inscripcions_recent_titulat', 'Docents novells',
            'Consulta el resguard de titulació i comprova que correspon a l’alumne.');
        return $html . self::section('discounts', 'inscripcions', 'Descomptes',
            'Revisa el carnet o justificant abans de decidir. En el cas d’USOC, comprova l’afiliació.');
    }

    private static function section(string $kind, string $id, string $title, string $help): string
    {
        $html = '<section id="' . $id . '" class="validation-section" data-validation-kind="' . $kind . '"'
            . ' aria-labelledby="validation-title-' . $kind . '">'
            . '<header class="validation-section-heading"><div><h2 id="validation-title-' . $kind . '">'
            . $title . '</h2><p>' . $help . '</p></div>'
            . '<button type="button" class="validation-refresh" data-action="refresh">'
            . '<i class="material-icons" aria-hidden="true">refresh</i>Actualitzar</button></header>'
            . '<div class="validation-queue-tools"><output data-role="queue-status" role="status" aria-live="polite">'
            . 'Carregant inscripcions…</output></div>'
            . '<div class="validation-table-wrap"><table class="validation-alternative-table">'
            . '<caption class="validation-visually-hidden">' . $title . ' pendents de validar</caption><thead><tr>';
        foreach (['ID','Alumne/a','Curs','Descompte','Justificant','Validar','Acció'] as $heading) {
            $html .= '<th scope="col">' . $heading . '</th>';
        }
        return $html . '</tr></thead><tbody data-role="rows"></tbody></table></div>'
            . '<p data-role="empty" class="validation-empty" hidden>No hi ha inscripcions pendents.</p>'
            . '<footer class="validation-section-footer"><button type="button" data-action="next"'
            . ' class="validation-next" hidden>Veure més pendents</button></footer></section>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
