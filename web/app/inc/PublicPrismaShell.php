<?php
declare(strict_types=1);

require_once __DIR__ . '/../PrismaWebLayout.php';

/**
 * One public WEB chrome for the staged read-only pages.
 *
 * The original /ajax/mostrar_header_2.php is the sole owner of navbar markup.
 * Existing PHP pages keep their own validated content, routes and permissions.
 * No SIF/PAY routes or private layouts use this class.
 */
final class PublicPrismaShell
{
    public static function csp(bool $contactForm = false): string
    {
        return "default-src 'none'; script-src 'self'; " .
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; " .
            "img-src 'self' data: https://identitatcorporativa.gencat.cat; " .
            "connect-src 'self'; font-src 'self' https://fonts.gstatic.com " .
            "https://cdnjs.cloudflare.com https://use.fontawesome.com; " .
            "base-uri 'none'; form-action " . ($contactForm ? "'self'" : "'none'") .
            "; frame-ancestors 'none'";
    }

    /** Call only after an individual public page has passed its existing gate. */
    public static function decorate(string $html): string
    {
        return self::decorateWithHeader($html, self::captureCanonicalHeader());
    }

    /**
     * Pure HTML operation for tests. It only replaces page chrome and assets;
     * page-specific content and any in-content links remain untouched.
     */
    public static function decorateWithHeader(string $html, string $headerHtml): string
    {
        if (strlen($html) > 2000000
            || !str_contains($html, '</head>')
            || !str_contains($html, '</body>')
            || !str_contains($headerHtml, 'prisma-header')
            || !str_contains($headerHtml, 'navBarPrisma')) {
            throw new RuntimeException('WEB_SHELL_INVALID_MARKUP');
        }

        $canonicalHeader = '<header>' . $headerHtml . '</header>';
        $html = preg_replace_callback(
            '~<header\b[^>]*>.*?</header>~is',
            static fn(): string => $canonicalHeader,
            $html,
            1,
            $headerCount
        );
        if (!is_string($html) || $headerCount !== 1) {
            throw new RuntimeException('WEB_SHELL_HEADER_MISSING');
        }

        $fallbackFooter = '<footer class="prisma-footer" aria-label="Peu de pàgina">' .
            '<div class="container"><p>Associació PrisMa · ' .
            '<a href="/avis-legal">Avís legal</a> · ' .
            '<a href="/politica-privacitat">Privacitat</a> · ' .
            '<a href="/cookies">Cookies</a></p></div></footer>';
        $html = preg_replace(
            '~<footer\b[^>]*>.*?</footer>~is',
            $fallbackFooter,
            $html,
            1,
            $footerCount
        );
        if (!is_string($html) || $footerCount !== 1) {
            throw new RuntimeException('WEB_SHELL_FOOTER_MISSING');
        }

        // Normalize legacy core links already emitted by individual CMS routes.
        // Otherwise appending a new CSS core would load both bundles and break
        // caching, cascade order and render performance. Preserve the link
        // position relative to each route's page-specific styles.
        $coreCss = '/css1619773569/prisma-core-legacy.bundle.css?ver=20261103a';
        $headEnd = stripos($html, '</head>');
        $headStart = substr($html, 0, $headEnd);
        $seenCore = false;
        $headStart = preg_replace_callback(
            '~<link\b[^>]*>~i',
            static function (array $match) use ($coreCss, &$seenCore): string {
                $link = $match[0];
                if (!preg_match('~\brel\s*=\s*(["\x27])stylesheet\1~i', $link)
                    || !preg_match('~\bhref\s*=\s*(["\x27])([^"\x27]+)\1~i', $link, $href)) {
                    return $link;
                }
                if (!preg_match('~(?:^|/)css1619773569/(?:estructura\.min\.css|prisma-core-legacy\.bundle\.css)(?:\?[^#]*)?$~i', $href[2])) {
                    return $link;
                }
                if ($seenCore) return '';
                $seenCore = true;
                return str_replace($href[2], $coreCss, $link);
            },
            $headStart
        );
        if (!is_string($headStart)) {
            throw new RuntimeException('WEB_SHELL_CSS_REWRITE_FAILED');
        }
        if (!$seenCore) {
            // Insert the base CSS before any route-specific stylesheet.
            // Appending it at </head> would reverse the cascade on CDD/CMS
            // routes that deliberately omit the legacy core link.
            $coreLink = '<link rel="stylesheet" href="' . $coreCss . '">';
            if (preg_match(
                '~<link\\b(?=[^>]*\\brel\\s*=\\s*(["\\x27])stylesheet\\1)[^>]*>~i',
                $headStart,
                $firstStyle,
                PREG_OFFSET_CAPTURE
            )) {
                $headStart = substr_replace($headStart, $coreLink, $firstStyle[0][1], 0);
            } else {
                $headStart .= $coreLink;
            }
        }
        $html = $headStart . substr($html, $headEnd);

        $assets = [
            '/css1619773569/prisma-core-legacy.bundle.css' =>
                '<link rel="stylesheet" href="/css1619773569/prisma-core-legacy.bundle.css?ver=20261103a">',
            '/css1619773569/header.min.css' =>
                '<link rel="stylesheet" href="/css1619773569/header.min.css?ver=5.2">',
            '/css1619773569/header_wind.min.css' =>
                '<link rel="stylesheet" media="screen and (min-width:769px)" href="/css1619773569/header_wind.min.css?ver=5.0">',
            '/css1619773569/header_mbl.min.css' =>
                '<link rel="stylesheet" media="screen and (max-width:768px)" href="/css1619773569/header_mbl.min.css?ver=5.2">',
            '/css1619773569/footer.min.css' =>
                '<link rel="stylesheet" href="/css1619773569/footer.min.css?ver=6.1">',
            '/css1619773569/font-awesome-prisma.min.css' =>
                '<link rel="stylesheet" href="/css1619773569/font-awesome-prisma.min.css?ver=1.2">',
            'fonts.googleapis.com/css?family=Roboto' =>
                '<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Roboto:100,300,400,500,700%7CNunito+Sans&amp;display=swap">',
            '/js1619773569/jquery-3.5.1.min.js' =>
                '<script defer src="/js1619773569/jquery-3.5.1.min.js"></script>',
            '/js1619773569/bootstrap-4.5.0.min.js' =>
                '<script defer src="/js1619773569/bootstrap-4.5.0.min.js"></script>',
        ];
        // The existing CDD script already operates the same shared fragments;
        // never attach two delegated click handlers or request the footer twice.
        if (!str_contains($html, '/js1619773569/public-prisma-cdd-shell.js')) {
            $assets['/js1619773569/public-prisma-shell.js'] =
                '<script defer src="/js1619773569/public-prisma-shell.js?ver=1"></script>';
        }
        $links = '';
        foreach ($assets as $key => $tag) {
            if (!str_contains($html, $key)) {
                $links .= $tag;
            }
        }
        $html = str_replace('</head>', $links . '</head>', $html);

        // Keep the existing page's own content and typography while exposing
        // the same central main-content landmark and responsive chrome hooks.
        $html = preg_replace_callback('~<body\b([^>]*)>~i',
            static function (array $match): string {
                if (preg_match('~\bclass=(["\x27])([^"\x27]*)\1~i', $match[1], $classes)) {
                    if (preg_match('~(?:^|\s)index(?:\s|$)~', $classes[2])) return $match[0];
                    return str_replace($classes[0], 'class=' . $classes[1] .
                        $classes[2] . ' index' . $classes[1], $match[0]);
                }
                return '<body class="index"' . $match[1] . '>';
            }, $html, 1);
        $html = preg_replace_callback('~<main\b([^>]*)>~i',
            static function (array $match): string {
                if (str_contains($match[1], 'prisma-container')) return $match[0];
                if (preg_match('~\bclass=(["\x27])([^"\x27]*)\1~i', $match[1], $classes)) {
                    return str_replace($classes[0], 'class=' . $classes[1] .
                        $classes[2] . ' prisma-container' . $classes[1], $match[0]);
                }
                return '<main class="prisma-container"' . $match[1] . '>';
            }, $html, 1);
        if (!is_string($html)) {
            throw new RuntimeException('WEB_SHELL_INVALID_MARKUP');
        }
        return $html;
    }

    private static function captureCanonicalHeader(): string
    {
        $path = PrismaWebLayout::path('ajax/mostrar_header_2.php');
        if (!is_file($path)) throw new RuntimeException('WEB_SHELL_HEADER_SOURCE_MISSING');
        ob_start();
        try {
            include $path;
            $html = (string) ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }
        if (!str_contains($html, 'prisma-header')
            || !str_contains($html, 'navBarPrisma')) {
            throw new RuntimeException('WEB_SHELL_HEADER_SOURCE_INVALID');
        }
        return $html;
    }
}
