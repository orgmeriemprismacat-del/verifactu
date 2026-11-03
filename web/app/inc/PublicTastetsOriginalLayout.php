<?php
declare(strict_types=1);

/**
 * Presentació de tastets fidel a original/web/Tastets.php i Tastet.php.
 * Només HTML read-only: cap inscripció, mailing, sessió ni petició a producció.
 */
final class PublicTastetsOriginalLayout
{
    public static function listing(array $rows, ?array $banner = null): string
    {
        $cards = '';
        foreach ($rows as $row) {
            $cards .= self::card($row);
        }
        $body = '<div class="titol my-4"><h1 class="m-0 d-flex flex-wrap align-items-sm-center">' .
            'Tastets <span class="nou mixt text-white ml-2 py-1" ' .
            'style="background:var(--bg-free)!important;font-size:1.1rem">GRATUÏT</span></h1>' .
            '<div class="d-flex flex-column flex-sm-row align-items-left">' .
            '<div class="subtitol flex-grow-1 py-2">Càpsules d’aprenentatge a l’abast de tothom</div>' .
            '</div></div>' .
            self::banner($banner) .
            '<p class="text-justify">Els tastets són versions reduïdes de cursos de PrisMa a les quals us podeu inscriure en qualsevol moment. ' .
            'Ofereixen de forma completament <strong>gratuïta</strong>, <strong>asíncrona</strong> i <strong>autònoma</strong> ' .
            'una part dels continguts dels cursos per convidar-vos a obrir les portes a nous coneixements.</p>' .
            '<div class="cnt-tastets">' . $cards . '</div>';
        return self::page('Tastets', $body, false);
    }

    public static function detail(array $row): string
    {
        $title = self::esc($row['title']);
        $course = self::courseLink($row);
        $subtitle = $course !== '' ? 'Tastet del curs ' . $course : 'Tastet gratuït de PrisMa';
        $back = '<a class="mesinfo ml-0 ml-sm-2 border-radius-2 text-center position-relative ' .
            'flex-shrink-1 py-1 px-2 negreta500" href="/tastets">' .
            '<i class="fas fa-long-arrow-alt-left mr-2" aria-hidden="true"></i>Veure tots els tastets</a>';
        $heading = '<div class="titol my-4">' .
            '<div class="d-flex flex-column flex-sm-row align-items-start align-items-sm-end py-2">' .
            '<h1 class="m-0">' . $title . '</h1></div>' .
            '<div class="d-flex flex-column flex-sm-row align-items-left">' .
            '<div class="d-flex flex-column flex-sm-row justify-content-center justify-content-sm-start ' .
            'align-items-start align-items-sm-center subtitol flex-grow-1 py-2"><p class="mb-0">' .
            $subtitle . '</p></div>' . $back . '</div></div>';
        $banner = self::banner($row['large_image'], true);
        $intro = '';
        if ($row['intro']) {
            $intro = '<h2>Presentació</h2>';
            foreach ($row['intro'] as $text) {
                $intro .= '<div class="text-justify mb-2">' . self::safeEditorial($text) . '</div>';
            }
            $intro .= '<p>Com tots els tastets, és <strong>completament gratuït</strong> ' .
                'i es pot fer de manera autònoma.</p>';
            if ($course !== '') {
                $intro .= '<p>Si us agrada el que hi veieu i teniu més interès en el tema, ' .
                    'us animem a fer el curs ' . $course . ', que amplia els continguts, compta ' .
                    'amb acompanyament tutorial i està reconegut com a formació permanent del professorat.</p>';
            }
            $intro .= '<p>Som-hi, doncs! Esperem que gaudiu de l’experiència!</p>';
        }
        // La UC-108 no disposa encara de writer d'alta verificat. Es manté
        // el botó original per paritat visual, però sense acció ni POST.
        $enrol = '<button type="button" class="inscripcio border-0 border-radius-2 text-white ' .
            'negreta500" disabled aria-disabled="true" ' .
            'title="Inscripcions no disponibles en aquest entorn de proves">' .
            '<i class="fas fa-edit" aria-hidden="true"></i> Inscripció gratuïta al tastet</button>';
        $related = '';
        if ($course !== '') {
            $related = '<div class="separacio-peu d-flex flex-column">' .
                '<h2 class="h1">Curs original del tastet</h2>' .
                '<div class="row"><div class="col-12"><div class="prisma-related-course border-radius-2 bg-white">' .
                '<div class="related-course-content p-3">' . $course . '</div></div></div></div></div>';
        }
        return self::page($row['title'], $heading . $banner .
            '<div id="cntPage" class="border border-radius-2 bg-white px-4 py-2">' .
            $intro . $enrol . '</div>' . $related, true);
    }

    private static function card(array $row): string
    {
        $url = self::esc($row['url']);
        $title = self::esc($row['title']);
        $levels = '';
        if ($row['levels']) {
            $levels = '<div class="d-flex flex-wrap align-items-center info">' .
                '<i class="fas fa-signal mr-2" aria-hidden="true"></i>' .
                self::esc(implode(' | ', $row['levels'])) . '</div>';
        }
        $desc = '';
        foreach ($row['short'] as $line) {
            $desc .= '<div class="desc-curta mt-4 mb-3">' . self::safeEditorial($line) . '</div>';
        }
        $related = self::courseLink($row);
        if ($related !== '') {
            $desc .= '<p>Aquest curs està relacionat amb el curs <strong>' .
                $related . '</strong>.</p>';
        }
        $image = self::image($row['small_image'], $row['title'], 'w-100 h-100');
        $media = '<a class="img-overlay h-100 d-block position-relative" href="' . $url .
            '" aria-label="Més informació de ' . $title . '">' . $image .
            '<span class="cnt-text-overlay position-absolute"><span class="tastet-overlay-label">' .
            'Més informació</span></span></a>';
        return '<article class="cnt-tastet d-flex flex-column flex-md-row border-radius-2 mb-4">' .
            '<div class="col-12 col-md-7 seccio1">' .
            '<div class="d-flex flex-column flex-sm-row w-100">' .
            '<div class="cnt-titol-info mt-2 mt-sm-0"><div class="d-flex flex-column flex-sm-row ' .
            'justify-content-center justify-content-sm-start align-items-start align-items-sm-center">' .
            '<h3 class="my-0 mb-2"><a href="' . $url . '">' . $title . '</a></h3>' .
            '</div>' . $levels . '</div></div>' . $desc . '</div>' .
            '<div class="col-12 col-md-5 seccio2 px-0 bg-white d-flex align-items-center w-100">' .
            $media . '</div></article>';
    }

    private static function courseLink(array $row): string
    {
        $url = trim((string) ($row['course_url'] ?? ''));
        $title = trim((string) ($row['course_title'] ?? ''));
        if ($title === '' || preg_match('~^/cursos/[a-z0-9][a-z0-9-]{1,150}/?$~D', $url) !== 1) {
            return '';
        }
        return '<a href="' . self::esc($url) . '">' . self::esc($title) . '</a>';
    }

    private static function banner(?array $image, bool $free = false): string
    {
        if (!$image || self::imagePath((string) ($image[0] ?? '')) === null) return '';
        $tag = $free ? '<div class="etiqPrice"><div class="border"></div>' .
            '<div class="nom">GRATUÏT!</div></div>' : '';
        return '<div class="info-banner mb-4' . ($free ? ' position-relative' : '') . '">' .
            $tag . self::image($image, 'Tastets de PrisMa', 'w-100 border-radius-2 banner-img') . '</div>';
    }

    private static function image(?array $image, string $fallbackAlt, string $class): string
    {
        $url = self::imagePath((string) ($image[0] ?? ''));
        if ($url === null) return '';
        $alt = trim((string) ($image[1] ?? ''));
        if ($alt === '') $alt = $fallbackAlt;
        $version = trim((string) ($image[2] ?? ''));
        if ($version !== '' && preg_match('~^[0-9]{1,12}$~D', $version)) {
            $url .= '?ver=' . $version;
        }
        return '<picture><img src="' . self::esc($url) . '" alt="' . self::esc($alt) .
            '" class="' . self::esc($class) . '" loading="lazy" decoding="async"></picture>';
    }

    /** Igual que el normalitzador de contingut CMS: no carregar imatges de WWW. */
    private static function imagePath(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 255) return null;
        if (preg_match('~^https?://(?:(?:www|web-dev|web-pre)\.)?prisma\.cat(?=/)~i', $url)) {
            $url = (string) preg_replace('~^https?://(?:(?:www|web-dev|web-pre)\.)?prisma\.cat~i', '', $url, 1);
        }
        if (str_starts_with($url, 'img/') || str_starts_with($url, 'img_cursos/')) {
            $url = '/' . $url;
        }
        if (str_contains($url, '..') ||
            preg_match('~^/(?:img|img_cursos)/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_.-]+\.(?:png|jpe?g|webp|gif|avif)$~iD', $url) !== 1) {
            return null;
        }
        return $url;
    }

    private static function page(string $title, string $content, bool $detail): string
    {
        $styles = '<link rel="stylesheet" href="/css1619773569/estructura.min.css?ver=6.3">' .
            '<link rel="stylesheet" href="/css1619773569/tastets.min.css">' .
            '<link rel="stylesheet" href="/css1619773569/blocTastet.min.css">' .
            ($detail ? '<link rel="stylesheet" href="/css1619773569/tastet.min.css">' .
                '<link rel="stylesheet" href="/css1619773569/bescanvia.min.css">' : '') .
            '<style>.cnt-tastet .img-overlay{width:100%}' .
            '.cnt-tastet h3 a{color:inherit;text-decoration:none}' .
            '.cnt-tastet h3 a:hover,.cnt-tastet h3 a:focus{text-decoration:underline}' .
            '.cnt-tastet .img-overlay .cnt-text-overlay .tastet-overlay-label{' .
            'background:var(--bg-black);border:1px solid var(--bg-black);border-radius:1px;' .
            'color:var(--bg-white);font-weight:500;opacity:.9;padding:2px 11px}' .
            '.cnt-tastet .img-overlay:focus-visible .cnt-text-overlay{opacity:1}' .
            '.cnt-tastet .img-overlay img{display:block;width:100%}' .
            '#cntPage .inscripcio:disabled{cursor:not-allowed;opacity:.65}' .
            '</style>';
        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width,initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . self::esc($title) . ' · PrisMa</title>' . $styles .
            '</head><body class="index"><header></header>' .
            '<main id="contingut" class="prisma-container" role="main">' .
            '<div class="container"><div class="row"><div class="col-12">' . $content .
            '</div></div></div></main><footer class="prisma-footer"></footer></body></html>';
    }

    /**
     * Tastets uses this read-only sanitizer without a hard dependency on the
     * course/pack summary module. WEB-DEV deploys individual PHP files by FTP.
     * Unknown HTML and external links are never trusted as editorial markup.
     */
    private static function safeEditorial(string $value): string
    {
        if (strlen($value) > 100000) return '';

        if (!class_exists(DOMDocument::class)) {
            $value = (string) preg_replace(
                '~<(script|style|iframe|form|object|template)\\b[^>]*>.*?</\\1\\s*>~is',
                '',
                $value
            );
            return '<p>' . nl2br(self::esc(strip_tags($value))) . '</p>';
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $prior = libxml_use_internal_errors(true);
        try {
            $ok = $dom->loadHTML(
                '<?xml encoding="UTF-8"?><div id="tastet-editorial-root">' . $value . '</div>',
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prior);
        }
        if (!$ok) return '';
        $root = $dom->getElementById('tastet-editorial-root');
        if (!$root) return '';
        self::cleanEditorialNode($root);
        $html = '';
        foreach ($root->childNodes as $child) $html .= $dom->saveHTML($child);
        return $html;
    }

    private static function cleanEditorialNode(DOMNode $parent): void
    {
        $allowed = ['p', 'div', 'span', 'strong', 'em', 'b', 'i', 'small',
            'br', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'h5', 'a', 'blockquote'];
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if ($child instanceof DOMComment) {
                $parent->removeChild($child);
                continue;
            }
            if (!$child instanceof DOMElement) continue;
            $tag = strtolower($child->tagName);
            if (!in_array($tag, $allowed, true)) {
                $parent->removeChild($child);
                continue;
            }
            $href = $tag === 'a' ? (string) $child->getAttribute('href') : '';
            if ($tag === 'a' && $href !== '') {
                $href = (string) preg_replace(
                    '~^https?://(?:(?:www|web-dev|web-pre)\\.)?prisma\\.cat(?=/)~i',
                    '', $href, 1
                );
            }
            foreach (iterator_to_array($child->attributes) as $attribute) {
                $child->removeAttribute($attribute->name);
            }
            $href = trim($href);
            if ($tag === 'a' && strlen($href) <= 350 &&
                preg_match('~^/(?!/)[a-zA-Z0-9/_#?&=.,+-]*$~D', $href) === 1 &&
                !str_contains($href, '..')) {
                $child->setAttribute('href', $href);
            }
            self::cleanEditorialNode($child);
        }
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
