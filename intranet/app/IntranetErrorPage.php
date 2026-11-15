<?php
declare(strict_types=1);

/**
 * Accessible HTML error document for browser pages on INTRANET DEV.
 *
 * This is presentation only: callers must enforce session and apartats ACL
 * before invoking it. Do not use it for AJAX, JSON or file responses.
 * No backend exception messages, user/session data or request URLs are echoed.
 */
final class IntranetErrorPage
{
    private static function status(int $status): int
    {
        return in_array($status, [401, 403, 404, 405, 429, 503], true) ? $status : 503;
    }

    /** Pure view builder to allow tests without a session or HTTP server. */
    public static function markup(int $status, string $section = ''): string
    {
        $status = self::status($status);
        $sectionName = match ($section) {
            'validation' => 'Validar descomptes',
            'history' => 'Històric de validació de descomptes',
            default => 'Intranet',
        };
        [$title, $message, $action] = match ($status) {
            401 => [
                'La sessió ha caducat',
                'La sessió ha caducat o no està iniciada. Torna a entrar a la intranet.',
                'Tornar a iniciar sessió',
            ],
            403 => [
                'No tens permís per accedir-hi',
                'No tens permís per consultar aquest apartat. Si creus que hi ha un error, demana una revisió dels accessos.',
                'Tornar a la intranet',
            ],
            404 => [
                'No hem trobat la pàgina',
                'Aquesta pàgina no està disponible. Comprova l’enllaç o torna a la intranet.',
                'Tornar a la intranet',
            ],
            405 => [
                'Acció no permesa',
                'Aquesta acció no està disponible des d’aquest enllaç.',
                'Tornar a la intranet',
            ],
            429 => [
                'Massa intents',
                'Has fet massa intents. Torna-ho a provar més endavant.',
                'Tornar a la intranet',
            ],
            default => [
                'No hem pogut carregar la pàgina',
                'Hi ha hagut un problema temporal. Torna-ho a provar i, si continua, contacta amb secretaria.',
                'Tornar a la intranet',
            ],
        };
        $e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<!doctype html><html lang="ca"><head>'
            . '<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex,nofollow">'
            . '<title>' . $e($title) . ' | Intranet PrisMa</title>'
            . '<link rel="stylesheet" href="/assets/css/general.min.css">'
            . '<link rel="stylesheet" href="/css/intra-error.css">'
            . '</head><body class="intra-error-body">'
            . '<main class="intra-error-shell">'
            . '<p class="intra-error-brand"><strong>PrisMa</strong><span>INTRANET</span></p>'
            . '<section class="card card-blau intra-error-card" aria-labelledby="intra-error-title">'
            . '<header class="card-header"><h1 id="intra-error-title">' . $e($title) . '</h1></header>'
            . '<div class="card-body">'
            . '<p class="intra-error-section">' . $e($sectionName) . ' <span aria-hidden="true">·</span> Error ' . $status . '</p>'
            . '<p class="intra-error-message" role="alert">' . $e($message) . '</p>'
            . '<a class="intra-error-action" href="/">' . $e($action) . '</a>'
            . '<p class="intra-error-help">Si necessites ajuda, contacta amb secretaria.</p>'
            . '</div></section></main></body></html>';
    }

    /** Emits one self-contained HTML page without redirecting or changing auth state. */
    public static function render(int $status, string $section = ''): void
    {
        $status = self::status($status);
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self'; script-src 'none'; connect-src 'none'; form-action 'none'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'");
        echo self::markup($status, $section);
    }
}
