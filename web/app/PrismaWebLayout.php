<?php
/**
 * Resolve repository-owned WEB files without changing PHP's working directory,
 * include_path or HTTP server variables. Inputs are internal logical paths.
 *
 * WEB uses sibling public/app/vendor directories. The canonical PAY builder
 * also mirrors these same sources into its pre-existing private, flat checkout;
 * that narrowly scoped compatibility case retains PAY's logical file contract.
 */
// The WEB host (unlike PAY's flat private checkout) accepts a private INI file.
// Keep this at the shared bootstrap so pages, AJAX and the DEV preflight agree.
if (basename(__DIR__) === 'app' && is_file(__DIR__ . '/inc/WebRuntimeSecrets.php')) {
    require_once __DIR__ . '/inc/WebRuntimeSecrets.php';
    WebRuntimeSecrets::load(dirname(__DIR__));
}
final class PrismaWebLayout
{
    public static function path(string $logical): string
    {
        if ($logical === '' || str_contains($logical, "\0") || str_contains($logical, '\\')
            || str_starts_with($logical, '/')
            || preg_match('~(?:^|/)(?:\.|\.\.)(?:/|$)~D', $logical)
            || preg_match('~^[a-z][a-z0-9+.-]*:~i', $logical)) {
            throw new InvalidArgumentException('Invalid internal WEB file path');
        }
        if (basename(__DIR__) !== 'app') {
            // Generated private PAY checkout only; never a public router.
            return __DIR__ . '/' . $logical;
        }
        $root = dirname(__DIR__);
        if (str_starts_with($logical, 'regal/dompdf/')) {
            return $root . '/vendor/dompdf/' . substr($logical, strlen('regal/dompdf/'));
        }
        if (preg_match('~^(?:database|config|tests|tools|private|logsWeb)(?:/|$)~D', $logical)) {
            return $root . '/' . $logical;
        }
        if (str_starts_with($logical, 'vendor/')) {
            return $root . '/' . $logical;
        }
        if (preg_match('~^(?:inc|checkout-support|templates|scripts)(?:/|$)~D', $logical)) {
            return __DIR__ . '/' . $logical;
        }
        if (!str_contains($logical, '/') && str_ends_with($logical, '.php')
            && !preg_match('~^(?:index|pagina(?:_[^/]+)?|resposta[A-Za-z0-9_-]*|realitzaPagament[A-Za-z0-9_-]*|uc116-acceptar-oferta)\.php$~D', $logical)) {
            return __DIR__ . '/' . $logical;
        }
        return $root . '/public/' . $logical;
    }
}
