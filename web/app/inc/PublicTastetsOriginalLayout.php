<?php
declare(strict_types=1);

/**
 * Presentació de tastets fidel a original/web/Tastets.php i Tastet.php.
 * Només HTML read-only: cap inscripció, mailing, sessió ni petició a producció.
 */
final class PublicTastetsOriginalLayout
{
    public static function listing(array $rows, ?array $banner = null, bool $production = false): string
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
        return self::page('Tastets', $body, false, '', $production ? '/tastets' : null);
    }

    public static function detail(array $row, bool $production = false): string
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
        // Recupera la navegació original al formulari. El POST de UC-108 continua
        // retornant 503: en DEV no prometem una alta que no podem persistir.
        $slug = substr((string) $row['url'], strlen('/tastets/'));
        $registration = '/inscripcions/tastets/' . rawurlencode($slug);
        $enrol = '<a class="inscripcio tastet-enrol-link border-0 border-radius-2 text-white ' .
            'position-relative text-center negreta500" href="' . self::esc($registration) . '" ' .
            'aria-label="Obre el formulari d’inscripció gratuïta al tastet">' .
            '<i class="fas fa-edit" aria-hidden="true"></i> Inscripció gratuïta al tastet</a>';
        $related = self::relatedCourse($row);
        // Reuse the canonical summary renderer with data already read for this
        // tastet: no second AJAX roundtrip or legacy markup response required.
        $inlineSummary = self::inlineRelatedCourseSummary($row);
        return self::page($row['title'], $heading . $banner .
            '<div id="cntPage" class="border border-radius-2 bg-white px-4 py-2">' .
            $intro . $enrol . '</div>' . $related, true, $inlineSummary,
            $production ? (string) $row['url'] : null);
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
        $image = self::image($row['small_image'], $row['title'], 'w-100 h-100',
            [$row['course_image'], $row['large_image']]);
        $media = '<a class="img-overlay h-100 d-block position-relative" href="' . $url .
            '" aria-label="Més informació de ' . $title . '">' . $image .
            '<span class="cnt-text-overlay position-absolute"><span class="tastet-overlay-label">' .
            'Més informació</span></span></a>';
        // Un únic enllaç superposat fa clicable tot el bloc sense HTML aniuat
        // ni handlers onclick; els enllaços explícits queden per sobre.
        $hit = '<a class="tastet-card-hit-area" href="' . $url .
            '" aria-label="Obre el tastet ' . $title . '"></a>';
        return '<article class="cnt-tastet d-flex flex-column flex-md-row border-radius-2 mb-4 position-relative">' .
            $hit .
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

    /**
     * Restitució de l'estructura de Curs::mostrarCursBescanviaInscripcio(1200):
     * títol, dades acadèmiques, descripció, tutors i portada amb el resum comú.
     * Les dades es mostren només si existeixen; no s'inventen acreditacions.
     */
    private static function relatedCourse(array $row): string
    {
        $course = self::courseLink($row);
        if ($course === '') return '';
        $url = self::esc((string) $row['course_url']);
        $title = self::esc((string) $row['course_title']);
        $code = trim((string) ($row['course_code'] ?? ''));
        $preview = preg_match('~^[A-Za-z0-9_-]{1,32}$~D', $code) === 1;
        $previewData = $preview ? ' data-codi="' . self::esc($code) . '"' : '';

        $hours = trim((string) ($row['course_hours'] ?? ''));
        $hoursHtml = is_numeric($hours) && (float) $hours > 0 && (float) $hours <= 1000
            ? '<i class="far fa-clock mr-1" aria-hidden="true"></i>' .
                '<span>' . self::esc((string) (float) $hours) . ' h</span>' : '';

        $levelsHtml = '';
        if (!empty($row['levels'])) {
            $levelsHtml = '<i class="fas fa-signal mr-1 ml-2" aria-hidden="true"></i>';
            $levelsHtml .= '<span>' . self::esc(implode(' | ', $row['levels'])) . '</span>';
        }

        $description = trim((string) ($row['course_description'] ?? ''));
        $descriptionHtml = $description !== ''
            ? '<div class="descripcio-curta">' . self::safeEditorial($description) . '</div>' : '';
        $tutorsHtml = self::courseTutors($row['course_tutors'] ?? []);

        $image = self::image(
            $row['course_image'] ?? null, (string) $row['course_title'],
            'prisma-related-bescanvia-image w-100',
            [$row['small_image'] ?? null, $row['large_image'] ?? null]
        );
        $photo = '<a href="' . $url . '" class="tastet-course-image-link d-block h-100' .
            ($preview ? ' tastet-course-preview-trigger' : '') . '"' .
            $previewData . ' aria-label="Mostra el curs ' . $title . '">' .
            $image . '</a>';
        $overlay = '';
        if ($preview) {
            $overlay = '<div class="curs-regal-boto-tastet position-absolute">' .
                '<a class="curs-regal-text-tastet tastet-course-preview-trigger ' .
                    'border-radius-2 bg-dark border-0 py-1 px-2" href="' . $url . '"' .
                    $previewData . ' aria-haspopup="dialog" ' .
                    'aria-label="Mostra un resum del curs ' . $title . '">' .
                    'Mostra’n un resum</a></div>';
        }

        return '<div class="separacio-peu d-flex flex-column tastet-related-course">' .
            '<h2 class="h1">Curs original del tastet</h2>' .
            '<div class="row"><div class="d-flex flex-row flex-wrap mx-3 w-100">' .
            '<div class="col-12 pl-0 pr-0 mb-4">' .
            '<div class="curs-bescanvia d-flex flex-column flex-md-row border rounded">' .
            '<div class="curs-bescanvia-titol col-12 col-md-8 pr-0 pl-0 bg-white">' .
            '<div class="espai-titol-etiqueta d-flex flex-column pr-3 pl-3 pt-3">' .
            '<div class="titol flex-grow-1">' .
                '<a class="color-text" href="' . $url .
                    '" title="Mostra la informació del curs ' . $title . '">' .
                    '<div class="font-weight-bold mb-2">' . $title . '</div></a></div>' .
            '<div class="d-flex flex-wrap align-items-center tastet-course-facts">' .
                $hoursHtml . $levelsHtml . '</div>' .
            '<div class="d-flex flex-column w-100 mt-2">' .
                $descriptionHtml . $tutorsHtml . '</div>' .
            '</div></div>' .
            '<div class="curs-bescanvia-overlay col-12 col-md-4 pr-0 pl-0 position-relative">' .
                $photo . $overlay . '</div>' .
            '</div></div></div></div></div>';
    }

    /**
     * Tastets already loads the original course, including public title,
     * description, image and hours. Render the SAME shared summary markup
     * inline so the common JS can open it without an AJAX response that may
     * still be backed by legacy PHP on a partially deployed FTP host.
     *
     * The dependency remains optional to avoid repeating the earlier fatal
     * error when PublicPrismaSummary.php was missing from an FTP release.
     * Without it, the existing shared JS keeps its normal AJAX fallback.
     */
    private static function inlineRelatedCourseSummary(array $row): string
    {
        $code = trim((string) ($row['course_code'] ?? ''));
        $title = trim((string) ($row['course_title'] ?? ''));
        $url = trim((string) ($row['course_url'] ?? ''));
        if ($title === '' || $code === '' ||
            preg_match('~^[A-Za-z0-9_-]{1,32}$~D', $code) !== 1 ||
            preg_match('~^/cursos/[a-z0-9][a-z0-9-]{1,150}/?$~D', $url) !== 1) {
            return '';
        }

        $rendererFile = __DIR__ . '/PublicPrismaSummary.php';
        if (!is_file($rendererFile)) {
            error_log('WEB_TASTETS_SUMMARY_RENDERER_MISSING');
            return '';
        }
        try {
            require_once $rendererFile;
            if (!class_exists('PublicPrismaSummary', false)) return '';

            $image = '';
            $alt = $title;
            foreach ([$row['course_image'] ?? null, $row['small_image'] ?? null,
                     $row['large_image'] ?? null] as $candidate) {
                if (!is_array($candidate)) continue;
                $path = self::imagePath((string) ($candidate[0] ?? ''));
                if ($path === null) continue;
                $image = $path;
                $alt = trim((string) ($candidate[1] ?? '')) ?: $title;
                break;
            }

            $hours = trim((string) ($row['course_hours'] ?? ''));
            $hours = is_numeric($hours) && (float) $hours > 0 && (float) $hours <= 1000
                ? (string) (float) $hours . ' h' : '';
            $levels = is_array($row['levels'] ?? null) ? $row['levels'] : [];
            $model = [
                'kind' => 'course',
                'code' => $code,
                'title' => $title,
                'descriptionHtml' => (string) ($row['course_description'] ?? ''),
                'url' => $url,
                'image' => $image,
                'alt' => $alt,
                'videoId' => '',
                'hours' => $hours,
                'levels' => $levels,
                'profiles' => [],
                'cdd' => '',
            ];
            return PublicPrismaSummary::renderHtml($model, $code);
        } catch (Throwable $error) {
            error_log('WEB_TASTETS_INLINE_SUMMARY_FAILED: ' . get_class($error));
            return '';
        }
    }

    /** L'original mostrava «El pot/poden tutoritzar» en la part textual. */
    private static function courseTutors(array $tutors): string
    {
        $people = [];
        foreach ($tutors as $person) {
            if (!is_array($person)) continue;
            $name = trim((string) ($person['name'] ?? ''));
            if ($name === '') continue;
            $nameHtml = self::esc($name);
            $url = (string) ($person['url'] ?? '');
            if (preg_match('~^/[a-z0-9][a-z0-9/_-]{0,180}$~iD', $url) === 1
                && !str_contains($url, '..')) {
                $nameHtml = '<a href="' . self::esc($url) . '">' . $nameHtml . '</a>';
            }
            $people[] = '<strong>' . $nameHtml . '</strong>';
        }
        if (!$people) return '';
        $single = count($people) === 1;
        $last = array_pop($people);
        $names = $people ? implode(', ', $people) . ' i ' . $last : $last;
        return '<p class="altres-tutoritzacio p-0">El ' .
            ($single ? 'pot' : 'poden') .
            ' tutoritzar: ' . $names . '</p>';
    }

    private static function banner(?array $image, bool $free = false): string
    {
        if (!$image || self::imagePath((string) ($image[0] ?? '')) === null) return '';
        $tag = $free ? '<div class="etiqPrice"><div class="border"></div>' .
            '<div class="nom">GRATUÏT!</div></div>' : '';
        return '<div class="info-banner mb-4' . ($free ? ' position-relative' : '') . '">' .
            $tag . self::image($image, 'Tastets de PrisMa', 'w-100 border-radius-2 banner-img') . '</div>';
    }

    /**
     * Els recursos de img_cursos es publiquen per FTP, no necessàriament a Git.
     * Si falta una fotografia al WEB-DEV, provar una alternativa local coneguda.
     */
    private static function image(
        ?array $image, string $fallbackAlt, string $class, array $fallbackImages = []
    ): string {
        $candidates = [];
        foreach (array_merge([$image], $fallbackImages, [['/img/tastets.png', '', '']]) as $entry) {
            if (!is_array($entry)) continue;
            $path = self::imagePath((string) ($entry[0] ?? ''));
            if ($path === null) continue;
            $version = trim((string) ($entry[2] ?? ''));
            if ($version !== '' && preg_match('~^[0-9]{1,12}$~D', $version)) {
                $path .= '?ver=' . $version;
            }
            if (!in_array($path, $candidates, true)) $candidates[] = $path;
        }
        if (!$candidates) return '';
        $alt = trim((string) ($image[1] ?? ''));
        if ($alt === '') $alt = $fallbackAlt;
        $src = array_shift($candidates);
        return '<picture><img src="' . self::esc($src) . '" alt="' . self::esc($alt) .
            '" class="' . self::esc($class) . '" loading="lazy" decoding="async" ' .
            'data-tastet-fallbacks="' . self::esc(implode('|', $candidates)) . '"></picture>';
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

    private static function page(
        string $title, string $content, bool $detail, string $inlineSummary = '', ?string $canonicalPath = null
    ): string
    {
        $styles = '<link rel="stylesheet" href="/css1619773569/estructura.min.css?ver=6.3">' .
            '<link rel="stylesheet" href="/css1619773569/tastets.min.css">' .
            '<link rel="stylesheet" href="/css1619773569/blocTastet.min.css">' .
            '<link rel="stylesheet" href="/css1619773569/tastets-compat.css?ver=2">' .
            ($detail ? '<link rel="stylesheet" href="/css1619773569/tastet.min.css">' .
                '<link rel="stylesheet" href="/css1619773569/bescanvia.min.css">' .
                '<link rel="stylesheet" href="/css1619773569/prisma-resum.css?ver=7">' : '') .
            '<style>.cnt-tastet .img-overlay{width:100%}' .
            '.cnt-tastet h3 a{color:inherit;text-decoration:none}' .
            '.cnt-tastet h3 a:hover,.cnt-tastet h3 a:focus{text-decoration:underline}' .
            '.cnt-tastet .img-overlay .cnt-text-overlay .tastet-overlay-label{' .
            'background:var(--bg-black);border:1px solid var(--bg-black);border-radius:1px;' .
            'color:var(--bg-white);font-weight:500;opacity:.9;padding:2px 11px}' .
            '.cnt-tastet .img-overlay:focus-visible .cnt-text-overlay{opacity:1}' .
            '.cnt-tastet .img-overlay img{display:block;width:100%}' .
            '</style>';
        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width,initial-scale=1">' .
            ($canonicalPath === null
                ? '<meta name="robots" content="noindex,nofollow,noarchive">'
                : '<link rel="canonical" href="https://www.prisma.cat' . self::esc($canonicalPath) . '">') .
            '<title>' . self::esc($title) . ' · PrisMa</title>' . $styles .
            '</head><body class="index"><header></header>' .
            '<main id="contingut" class="prisma-container tastets-page" role="main">' .
            '<div class="container"><div class="row"><div class="col-12">' . $content .
            '</div></div></div></main>' . $inlineSummary .
            '<footer class="prisma-footer"></footer>' .
            '<script defer src="/js1619773569/tastets-images.js?ver=1"></script>' .
            ($detail ? '<script defer src="/js1619773569/prisma-resum.js?ver=7-prod-20270102"></script>' : '') .
            '</body></html>';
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
