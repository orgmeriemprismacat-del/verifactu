<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');

/**
 * Intentionally limited WEB-DEV informational replacement for legacy
 * /descomptes and /descomptes-usoc. Historical percentages, discount
 * tables, transfer instructions and eligibility are NOT reactivated.
 * A quote/discount must be validated by the canonical checkout/SIF.
 */
final class PublicDiscountInformationPage
{
    private const PATHS = [
        'overview' => '/descomptes',
        'usoc' => '/descomptes-usoc',
    ];

    public static function render(string $kind): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Content-Language: ca');

        header('Content-Security-Policy: ' . PublicPrismaShell::csp());
        if (!isset(self::PATHS[$kind])) self::fail(404, 'WEB_DISCOUNT_PAGE_NOT_FOUND');
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            header('Allow: GET, HEAD');
            self::fail(405, 'METHOD_NOT_ALLOWED');
        }
        $uri = PublicReadOnlyRouteUri::path((string) ($_SERVER['REQUEST_URI'] ?? '')) ?? '';
        if ($uri !== self::PATHS[$kind] && $uri !== self::PATHS[$kind] . '/') {
            self::fail(404, 'WEB_DISCOUNT_PAGE_NOT_FOUND');
        }
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
            || getenv('WEB_DISCOUNT_INFO_ENABLED') !== '1') {
            self::fail(503, 'WEB_DISCOUNT_INFO_NOT_READY');
        }

        $html = self::renderContent($kind);
        if ($method !== 'HEAD') {
            try {
                echo PublicPrismaShell::decorate($html);
            } catch (Throwable $error) {
                error_log('WEB_PUBLIC_SHELL_FAILED: ' . get_class($error));
                self::fail(503, 'WEB_PUBLIC_SHELL_UNAVAILABLE');
            }
        }
    }

    /**
     * Pure, static, non-transactional content. These are families referenced
     * by the archived public pages, NOT a commitment that an offer is active.
     */
    public static function renderContent(string $kind): string
    {
        if (!isset(self::PATHS[$kind])) {
            throw new InvalidArgumentException('WEB_DISCOUNT_INFO_KIND_INVALID');
        }
        $title = $kind === 'usoc' ? 'Informació sobre descomptes USOC' : 'Informació sobre descomptes';
        $main = $kind === 'usoc'
            ? '<p>PrisMa ha ofert condicions específiques per a persones afiliades a la USOC.' .
              ' La disponibilitat, els requisits i els imports s’han de confirmar abans de la inscripció.</p>' .
              '<p>La comprovació de l’afiliació i el preu aplicable no es resolen en aquesta pàgina.</p>' .
              '<p><a href="/descomptes">Informació general sobre descomptes</a></p>'
            : '<p>Les modalitats històriques de descomptes de PrisMa inclouen' .
              ' alumnat de PrisMa, Carnet Jove, descomptes socials, USOC i grups o centres.</p>' .
              '<p>La disponibilitat, l’acumulació, els requisits i els imports de cada descompte' .
              ' s’han de confirmar en el circuit de contractació vigent.</p>' .
              '<p><a href="/descomptes-usoc">Informació USOC</a></p>';
        $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . $safeTitle . ' · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '</head><body><header><nav aria-label="Navegació principal">' .
            '<a href="/">Inici</a> · <a href="/cursos">Cursos</a></nav></header>' .
            '<main class="container"><h1>' . $safeTitle . '</h1>' .
            '<p><strong>Informació orientativa. No és un pressupost ni una confirmació del descompte.</strong></p>' .
            $main .
            '</main><footer><a href="/avis-legal">Avís legal</a></footer></body></html>';
    }

    private static function fail(int $status, string $reason): never
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $reason;
        exit;
    }
}
