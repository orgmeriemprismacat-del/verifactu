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
     * Publish only after the route, reader, renderer and canonical shell succeed.
     * The preview/noindex response remains untouched on all failures and on
     * historically nofollow routes. HEAD validates the same production shell.
     */
    public static function send(string $html, string $audience, string $path,
        string $method, bool $indexable = true): void
    {
        if ($method === 'HEAD' && $audience !== 'production') return;
        $html = self::decorate($html);
        if ($audience === 'production' && $indexable) {
            $html = self::productionMarkup($html, $path);
            header_remove('X-Robots-Tag');
        }
        if ($method !== 'HEAD') echo $html;
    }

    /** Only the renderer's fixed preview meta in HEAD can be replaced. */
    public static function productionMarkup(string $html, string $path): string
    {
        $path = rtrim($path, '/');
        if (preg_match('~^/[a-z0-9][a-z0-9/-]*$~D', $path) !== 1
            || str_contains($path, '//')) {
            throw new RuntimeException('WEB_PUBLIC_CANONICAL_INVALID');
        }
        $headEnd = strpos($html, '</head>');
        if ($headEnd === false) throw new RuntimeException('WEB_PUBLIC_HEAD_MISSING');
        $head = substr($html, 0, $headEnd);
        $marker = '<meta name="robots" content="noindex,nofollow,noarchive">';
        if (substr_count($head, $marker) !== 1 || str_contains($head, 'rel="canonical"')) {
            throw new RuntimeException('WEB_PUBLIC_PREVIEW_META_INVALID');
        }
        $canonical = '<link rel="canonical" href="https://www.prisma.cat' .
            htmlspecialchars($path, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">';
        return str_replace($marker, $canonical, $head) . substr($html, $headEnd);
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

        $assets = [
            '/css1619773569/estructura.min.css' =>
                '<link rel="stylesheet" href="/css1619773569/estructura.min.css?ver=6.3">',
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
                '<script defer src="/js1619773569/public-prisma-shell.js?ver=2"></script>';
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
