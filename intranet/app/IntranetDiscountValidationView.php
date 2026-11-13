<?php

declare(strict_types=1);

/** Two presentations of the same validation queues, without history or business writers. */
final class IntranetDiscountValidationView
{
    private const TYPES = [
        0 => ['lightGray', 'person_add_alt_1', 'Nou alumne'],
        1 => ['lightBlue', 'face', 'Alumne PrisMa'],
        2 => ['lightRose', 'contact_mail', 'Carnet Jove'],
        4 => ['lightGreen', 'corporate_fare', 'Afiliat USOC'],
        5 => ['lightPurple', 'accessible', 'Discapacitat > 33%'],
        6 => ['lightRed', 'groups', 'Família nombrosa'],
        7 => ['lightOrange', 'child_care', 'Família monoparental'],
        8 => ['lightPurple', 'shield', 'Víctima de violència de gènere'],
    ];

    public static function render(array $options): string
    {
        $actor = (string) ($options['actor_scope'] ?? '');
        if (preg_match('/^[a-f0-9]{64}$/D', $actor) !== 1) {
            throw new RuntimeException('INTRA_DISCOUNTS_VIEW_ACTOR_REQUIRED', 401);
        }
        $alternative = ($options['layout'] ?? 'original') === 'alternative';
        $html = '<div id="validar-descomptes" class="discount-validation-tables'
            . ($alternative ? ' discount-validation-alternative' : '') . '"'
            . ' data-layout="' . ($alternative ? 'alternative' : 'original') . '"'
            . ' data-actor-scope="' . $actor . '"'
            . ' data-can-write="' . (!empty($options['can_write']) ? '1' : '0') . '"'
            . ' data-documentary-read="' . (!empty($options['documentary_read']) ? '1' : '0') . '"'
            . ' data-documentary-write="' . (!empty($options['documentary_write']) ? '1' : '0') . '"'
            . ' data-novice-read="' . (!empty($options['novice_read']) ? '1' : '0') . '">';
        $html .= '<nav class="validation-layout-switch" aria-label="Presentació de Validar descomptes">'
            . '<a href="/alumnes/validar-descomptes/"' . (!$alternative ? ' aria-current="page"' : '') . '>Vista original</a>'
            . '<a href="/alumnes/validar-descomptes-alternatiu/"' . ($alternative ? ' aria-current="page"' : '') . '>Vista alternativa</a>'
            . '</nav>';
        if (empty($options['can_write'])) {
            $html .= '<p class="validation-readonly" role="status">Mode consulta. Cal permís d’edició per aplicar i enviar una validació.</p>';
        }
        if ($alternative) {
            require_once __DIR__ . '/IntranetDiscountValidationAlternativeView.php';
            $html .= IntranetDiscountValidationAlternativeView::content(self::TYPES);
        } else {
            // Same order, card IDs, headings, legends and seven columns as Intranet.php.
            $html .= self::card('novices', 'inscripcions_recent_titulat', 'Validar recent titulat!', [0,1,2,4,5,7,6,8]);
            $html .= self::card('discounts', 'inscripcions', 'Validar descomptes!', [4,5,7,6,8]);
        }
        return $html . '<noscript><p>Activa JavaScript per carregar les inscripcions pendents de validar.</p></noscript></div>';
    }

    private static function card(string $kind, string $id, string $title, array $types): string
    {
        $html = '<section id="' . $id . '" data-validation-kind="' . $kind . '"'
            . ' class="card card-blau mt-5 d-flex flex-column justify-content-center align-items-center"'
            . ' aria-labelledby="validation-title-' . $kind . '">'
            . '<div class="d-flex flex-column justify-content-center align-items-center w-100 text-center border-bottom card-header">'
            . '<h2 id="validation-title-' . $kind . '" class="title font-weight-bold text-center py-3 mb-0 align-items-center justify-content-center d-flex">'
            . $title . '</h2></div><div class="card-body px-0 w-100 ps2">'
            . '<div class="d-flex flex-column justify-content-center my-2">'
            . '<div class="llegenda d-flex flex-column w-100 mb-3" aria-label="Tipus de descompte">';
        foreach (array_chunk($types, 4) as $group) {
            $html .= '<div class="d-flex flex-column flex-md-row w-100 validation-legend-row">';
            foreach ($group as $type) {
                [$colour, $icon, $label] = self::TYPES[$type];
                $html .= '<div class="d-flex flex-column flex-md-row w-100 justify-content-start align-items-center my-2">'
                    . '<span class="label tipus-desc ' . $colour . '">' . self::icon($icon) . '</span>'
                    . '<span>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</span></div>';
            }
            $html .= '</div>';
        }
        $help = $kind === 'novices'
            ? 'Revisa el resguard de titulació abans de seleccionar SÍ o NO i aplicar la validació.'
            : 'Clica sobre la icona del tipus de descompte per obrir el justificant de l’alumne.';
        $html .= '</div><p class="text-center font-weight-bold validation-help">' . $help . '</p>'
            . '<div class="validation-queue-tools">'
            . '<button type="button" class="validation-refresh" data-action="refresh">Actualitzar pendents</button>'
            . '<output data-role="queue-status" role="status" aria-live="polite">Carregant inscripcions…</output></div>'
            . '<table class="table table-striped table-hover table-lg-responsive text-center mt-2 mb-4">'
            . '<caption class="validation-visually-hidden">' . $title . '</caption><thead><tr>';
        foreach (['Tipus descompte','Nom','Cognoms','DNI','<em>E-mail</em>','Verificat','Aplicar i enviar'] as $heading) {
            $html .= '<th scope="col">' . $heading . '</th>';
        }
        $html .= '</tr></thead><tbody data-role="rows"></tbody></table>'
            . '<p data-role="empty" class="text-center" hidden>No hi ha resultats.</p>'
            . '<button type="button" data-action="next" class="validation-next" hidden>Veure més pendents</button>'
            . '</div></div></section>';
        return $html;
    }

    private static function icon(string $name): string
    {
        return '<i class="material-icons" aria-hidden="true">' . $name . '</i>';
    }
}
