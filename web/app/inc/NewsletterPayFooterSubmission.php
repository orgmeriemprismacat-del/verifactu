<?php
declare(strict_types=1);

/**
 * Only the real PAY footer may send a browser form to WEB's existing
 * double-opt-in REQUEST endpoint. No API on PAY, no second mailing database.
 *
 * This gate is intentionally separate from PublicWebMutationAuthorization:
 * ordinary WEB AJAX keeps its strict same-origin/X-Requested-With policy.
 */
final class NewsletterPayFooterSubmission
{
    public static function isAuthorized(array $server): bool
    {
        try {
            $expectedWebHost = (string) parse_url(PrismaPayUrls::webBase(), PHP_URL_HOST);
            $expectedPayOrigin = PrismaPayUrls::base();
        } catch (Throwable $error) {
            return false;
        }

        $host = strtolower((string) ($server['HTTP_HOST'] ?? ''));
        if (($server['REQUEST_METHOD'] ?? '') !== 'POST'
            || ($host !== $expectedWebHost
                && !($expectedWebHost === 'www.prisma.cat' && $host === 'prisma.cat'))
            || ($server['HTTP_ORIGIN'] ?? '') !== $expectedPayOrigin
            || trim((string) ($server['HTTP_X_REQUESTED_WITH'] ?? '')) !== ''
        ) {
            return false;
        }

        // Browser-owned Fetch Metadata complements (never replaces) Origin.
        foreach ([
            'HTTP_SEC_FETCH_SITE' => 'same-site',
            'HTTP_SEC_FETCH_MODE' => 'navigate',
            'HTTP_SEC_FETCH_DEST' => 'document',
        ] as $header => $expected) {
            $value = (string) ($server[$header] ?? '');
            if ($value !== '' && $value !== $expected) return false;
        }

        $contentType = strtolower(trim(explode(';', (string) ($server['CONTENT_TYPE'] ?? ''))[0]));
        if ($contentType !== 'application/x-www-form-urlencoded') return false;
        $length = (string) ($server['CONTENT_LENGTH'] ?? '');
        if ($length !== '' && (!ctype_digit($length) || (int) $length > 1024)) return false;

        // Referer can be absent; trusted Origin and Fetch Metadata remain mandatory.
        $referer = trim((string) ($server['HTTP_REFERER'] ?? ''));
        if ($referer !== '') {
            $parts = parse_url($referer);
            $expectedHost = (string) parse_url($expectedPayOrigin, PHP_URL_HOST);
            if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
                || ($parts['host'] ?? '') !== $expectedHost
                || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])
            ) {
                return false;
            }
        }
        return true;
    }

    /** Display a minimal WEB-hosted confirmation only for PAY browser forms. */
    public static function respond(string $message, int $status, bool $payForm): never
    {
        http_response_code($status);
        if (!$payForm) {
            echo $message;
            exit;
        }

        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; "
            . "base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
        $success = $status === 200 && $message === 'ok';
        $display = $success
            ? 'Hem rebut la sol·licitud de subscripció. Revisa el correu electrònic i confirma-la amb l’enllaç que t’hem enviat.'
            : $message;
        $escape = static fn (string $value): string =>
            htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $home = $escape(PrismaPayUrls::webBase());
        $title = $success ? 'Revisa el teu correu' : 'No hem pogut tramitar la sol·licitud';
        echo '<!doctype html><html lang="ca"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $escape($title) . ' · PrisMa</title>'
            . '<style>body{margin:0;padding:32px 16px;background:#eff6fb;color:#374151;font-family:Arial,sans-serif}'
            . 'main{max-width:540px;margin:7vh auto;background:#fff;border:1px solid #d0e4ef;border-radius:12px;padding:30px}'
            . 'h1{color:#285691;font-size:1.6rem}p{line-height:1.6}'
            . 'a{color:#285691;text-decoration:underline}</style></head><body><main>'
            . '<h1>' . $escape($title) . '</h1><p>' . $escape($display) . '</p>'
            . '<p><a href="' . $home . '/">Torna a la web de PrisMa</a></p>'
            . '</main></body></html>';
        exit;
    }
}
