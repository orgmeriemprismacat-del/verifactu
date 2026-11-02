<?php
declare(strict_types=1);

/**
 * Shared, presentation-only course/pack/academic-catalog preview.
 *
 * Data is assembled by each authorized read model. This class never selects a
 * database, opens a checkout, or decides whether enrollment is permitted.
 * CDD's read-only context deliberately supplies no purchase actions.
 */
final class PrismaTastetModal
{
    public static function render(array $data): string
    {
        $code = (string) ($data['code'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{1,40}$/D', $code)) {
            throw new InvalidArgumentException('WEB_TASTET_INVALID_CODE');
        }
        $context = ($data['context'] ?? '') === 'cdd' ? 'cdd' : 'legacy';
        $id = $context === 'cdd' ? 'veure_tastet_cdd_' . $code : 'veure_tastet_' . $code;
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '' || strlen($title) > 500) {
            throw new InvalidArgumentException('WEB_TASTET_INVALID_TITLE');
        }
        $description = (string) ($data['description'] ?? '');
        $description = preg_replace('~</?(?:p|div|br)\b[^>]*>~i', "\n", $description) ?? $description;
        $description = trim(html_entity_decode(strip_tags($description), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $poster = self::image((string) ($data['poster'] ?? ''));
        $posterAlt = self::esc((string) ($data['posterAlt'] ?? $title));
        $videoCode = (string) ($data['videoId'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{11}$/D', $videoCode)) $videoCode = '';

        $mediaBadges = (string) ($data['mediaBadgesHtml'] ?? '');
        $media = '<div class="img-modal">';
        if ($videoCode !== '') {
            $media = '<div class="video-responsive video-tastet position-relative" data-video-id="' .
                self::esc($videoCode) . '">';
        }
        $media .= $mediaBadges;
        if ($poster !== '') {
            $media .= '<img role="img" class="w-100 position-relative" src="' . self::esc($poster) .
                '" alt="' . $posterAlt . '">';
        }
        if ($videoCode !== '') {
            $media .= '<button type="button" class="youtube-btn position-absolute" ' .
                'aria-label="Reprodueix el vídeo de presentació"> ' .
                '<svg class="svg-btn-ytb" viewBox="0 0 68 48" aria-hidden="true">' .
                '<path class="youtube-btn-bg" d="M66.52 7.74C64.9 1.6 56 0 34 0S3.1 1.6 1.48 7.74C0 13 0 24 0 24s0 11 1.48 16.26C3.1 46.4 12 48 34 48s30.9-1.6 32.52-7.74C68 35 68 24 68 24s0-11-1.48-16.26z"/>' .
                '<path class="youtube-btn-triangle" d="M45 24L27 14v20z"/></svg></button>';
        }
        $media .= '</div>';

        $actions = '';
        foreach (($data['actions'] ?? []) as $action) {
            if (!is_array($action)) continue;
            $url = self::href((string) ($action['url'] ?? ''));
            if ($url === '') continue;
            $type = ($action['type'] ?? '') === 'regala' ? 'regala' : 'inscripcio';
            $label = self::esc((string) ($action['label'] ?? 'Inscripció'));
            $actions .= '<a class="' . $type .
                ' border-radius-2 position-relative text-center negreta500" href="' .
                self::esc($url) . '">' . $label . '</a>';
        }

        $metadata = '';
        foreach (($data['metadata'] ?? []) as $row) {
            if (!is_array($row)) continue;
            $label = trim((string) ($row['label'] ?? ''));
            $value = trim((string) ($row['value'] ?? ''));
            if ($label === '' || $value === '') continue;
            $icon = match ($label) {
                'Durada' => 'far fa-clock',
                'Nivell', 'Nivells' => 'fas fa-signal',
                'Preu' => 'far fa-credit-card',
                default => 'fas fa-info-circle',
            };
            $formattedValue = '<span class="negreta500">' . self::esc($value) . '</span>';
            if ($label === 'Preu' && str_contains($value, ' € / ')) {
                [$oldPrice, $packPrice] = explode(' / ', $value, 2);
                $formattedValue = '<span class="negreta500 px-2 py-1 text-danger tatxat pr-2">' .
                    self::esc($oldPrice) . '</span><span class="negreta500">' .
                    self::esc($packPrice) . '</span>';
            }
            $metadata .= '<li class="d-flex flex-row align-items-center"><i class="' .
                $icon . '" aria-hidden="true"></i><span class="text">' .
                self::esc($label) . '</span>' . $formattedValue . '</li>';
        }
        // Only trusted, internally rendered badges/legacy profile rows may use HTML.
        $badges = (string) ($data['badgesHtml'] ?? '');
        $extra = (string) ($data['extraHtml'] ?? '');
        $details = $metadata . $extra;
        $more = self::href((string) ($data['moreUrl'] ?? ''));
        $footer = $more === '' ? '' :
            '<div class="modal-footer border-0"><a class="mesinformacio position-relative ' .
            'border-radius-2 text-center w-100 border-0" href="' . self::esc($more) .
            '">Més informació <i class="fas fa-long-arrow-alt-right" aria-hidden="true"></i></a></div>';

        return '<div class="veure-tastet modal fade prisma-tastet-modal" id="' .
            self::esc($id) . '" tabindex="-1" role="dialog" aria-hidden="true" aria-label="' .
            self::esc($title) . '"><div class="modal-dialog modal-dialog-centered" role="document">' .
            '<div class="modal-content border-0"><div class="modal-body">' .
            '<button type="button" data-dismiss="modal" aria-label="Tanca el tastet" ' .
            'class="modal-close border-0 position-absolute">&times;</button>' . $media .
            '<div class="d-flex flex-column flex-md-row"><div class="col-md-8">' .
            '<div class="modal-titol-curs border-0 font-weight-bold">' .
            $badges . self::esc($title) . '</div>' .
            '<p class="modal-descripcio-curta">' .
            nl2br(self::esc($description), false) . '</p></div>' .
            '<div class="col-md-4 d-flex flex-column border-left my-2">' .
            $actions . ($details !== '' ? '<ul>' . $details . '</ul>' : '') .
            '</div><div class="clear-both"></div></div>' . $footer .
            '</div></div></div></div>';
    }

    private static function href(string $url): string
    {
        $url = trim($url);
        // Both WWW and DEV references become same-origin links. Never send a
        // reader in development to the production site or a PAY checkout.
        $url = preg_replace('~^https://(?:www|web-dev|web-pre)\.prisma\.cat(?=/)~i', '', $url) ?? '';
        if (!str_starts_with($url, '/') || str_starts_with($url, '//') ||
            str_contains($url, '\\') || str_contains($url, '..') ||
            preg_match('/[<>"\x00-\x20]/', $url)) return '';
        return $url;
    }

    private static function image(string $url): string
    {
        if (str_starts_with($url, 'img/') || str_starts_with($url, 'img_cursos/')) {
            $url = '/' . $url;
        }
        $url = self::href($url);
        if ($url === '' || !preg_match(
            '~^/[a-zA-Z0-9_./-]+\.(?:jpe?g|png|webp|gif)(?:\?ver=[a-zA-Z0-9_.-]+)?$~D',
            $url
        )) return '';
        return $url;
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
