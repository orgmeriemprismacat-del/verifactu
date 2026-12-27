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
        return in_array($status, [401, 403, 404, 405, 422, 429, 503], true) ? $status : 503;
    }

    /** Pure view builder to allow tests without a session or HTTP server. */
    public static function markup(int $status, string $section = '', string $reference = ''): string
    {
        $status = self::status($status);
        $sectionName = match ($section) {
            'validation' => 'Validar descomptes',
            'history' => 'Històric de validació de descomptes',
            'duplicates' => 'Duplicats',
            'course-status' => 'Estat dels cursos',
            'course-detail' => 'Consulta del curs',
            'access-manager' => 'Gestionar accessos',
            'manual-invoice' => 'Crear factura manual',
            'consulta-alumne' => 'Consulta alumne',
            'consulta-factures' => 'Consulta factures',
            default => 'Intranet',
        };
        [$message, $action] = match ($status) {
            401 => [
                'La sessió ha caducat o no està iniciada. Torna a entrar a la intranet.',
                'Tornar a iniciar sessió',
            ],
            403 => [
                'No tens permís per consultar aquest apartat. Si creus que hi ha un error, demana una revisió dels accessos.',
                'Tornar a la intranet',
            ],
            404 => [
                'No hem trobat la pàgina que vols consultar. Comprova l’enllaç o torna a la intranet.',
                'Tornar a la intranet',
            ],
            405 => [
                'Acció no permesa des d’aquest enllaç. Torna a la intranet i prova-ho des de l’apartat corresponent.',
                'Tornar a la intranet',
            ],
            422 => [
                'L’enllaç conté paràmetres no admesos. Torna a obrir l’apartat des del menú.',
                'Tornar a la intranet',
            ],
            429 => [
                'Massa intents de connexió. Torna-ho a provar més endavant.',
                'Tornar a la intranet',
            ],
            default => [
                $section === 'access-manager'
                    ? 'No hem pogut carregar la gestió d’accessos. Si continua, contacta amb suport informàtic.'
                    : 'No hem pogut carregar la pàgina per un problema temporal. Torna-ho a provar i, si continua, contacta amb secretaria.',
                'Tornar a la intranet',
            ],
        };
        $e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        // Match the exact unauthenticated INTRANET DEV login chrome:
        // IntranetDevAccess::page(false), not the WEB/PAY public checkout.
        // No private menu/session data is needed when authentication has expired.
        return '<!doctype html><html lang="ca"><head>'
            . '<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex,nofollow">'
            . '<title>Error ' . $status . ' | Intranet DEV</title>'
            . '<link rel="stylesheet" href="/assets/vendor/bootstrap.min.css">'
            . '<link rel="stylesheet" href="/assets/css/general.min.css">'
            . '<link rel="stylesheet" href="/assets/css/general_v5.min.css">'
            . '<link rel="stylesheet" href="/assets/css/inici.min.css">'
            . '<link rel="stylesheet" href="/assets/css/access.css">'
            . '<link rel="stylesheet" href="/css/intra-dev-access.css">'
            // The DEV-only environment stylesheet is shared with IntranetDevAccess.
            // No PRE/PROD theme or user-supplied environment switching.
            . '<link rel="stylesheet" href="/css/intra-environments.css">'
            . '<link rel="stylesheet" href="/css/intra-error.css">'
            . '</head><body class="auth-page intra-theme--dev intra-error-page">'
            . '<div class="contingut auth-frame">'
            . '<main class="card auth-card intra-error-card" aria-labelledby="intra-error-title">'
            . '<header class="card-header"><h1 id="intra-error-title" class="title fw-bold mb-0">Error ' . $status . '</h1></header>'
            . '<div class="card-body">'
            . '<p class="intra-error-message" role="alert">' . $e($message) . '</p>'
            . '<p class="intra-error-section">Apartat: ' . $e($sectionName) . '</p>'
            . (preg_match('/^[a-f0-9]{16}$/D', $reference) === 1
                ? '<p class="intra-error-section">Referència: ' . $e($reference) . '</p>' : '')
            . '<a class="button intra-error-action" href="/">' . $e($action) . '</a>'
            . ($section === 'consulta-factures' && $status !== 401
                ? '<p><a href="/alumnes/mostrar-alumne/">Tornar a Consulta alumne</a></p>' : '')
            . '<p class="intra-error-help">Si necessites ajuda, contacta amb '
            . ($section === 'access-manager' ? 'suport informàtic (suport.informatic@prisma.cat)' : 'secretaria')
            . '.</p>'
            . '</div></main></div></body></html>';
    }

    /** Emits one self-contained HTML page without redirecting or changing auth state. */
    public static function render(int $status, string $section = '', string $reference = ''): void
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
        echo self::markup($status, $section, $reference);
    }
}
