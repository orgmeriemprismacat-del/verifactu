<?php
declare(strict_types=1);
require_once __DIR__ . '/PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/PublicWebMutationAuthorization.php');

final class Uc108Http
{
    public static function authorize(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST'); throw new RuntimeException('METHOD_NOT_ALLOWED',405);
        }
        if ($_GET !== []) throw new InvalidArgumentException('QUERY_NOT_ALLOWED');
        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        $expected = parse_url(PrismaPayUrls::webBase(), PHP_URL_HOST);
        if ($host !== $expected && !($expected === 'www.prisma.cat' && $host === 'prisma.cat')) {
            throw new RuntimeException('TASTET_HOST_MISMATCH',403);
        }
        if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') throw new RuntimeException('TASTET_ORIGIN_MISMATCH',403);
        PublicWebMutationAuthorization::assertSameOriginAjax();
    }

    public static function headers(): void
    {
        header('Content-Type: text/plain; charset=UTF-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
        header('X-Content-Type-Options: nosniff');
    }

    public static function error(Throwable $e): void
    {
        $code = $e->getCode();
        if ($code === 405 || $code === 403) { http_response_code($code); echo 'Error: petició no autoritzada.'; }
        elseif ($e instanceof InvalidArgumentException) { http_response_code(422); echo 'Error: comprova les dades o contacta amb secretaria.'; }
        else { http_response_code(503); error_log('UC108_REQUEST_UNAVAILABLE'); echo 'Error: el servei no està disponible. Si has enviat les dades, contacta amb secretaria abans de repetir la petició.'; }
    }
}
