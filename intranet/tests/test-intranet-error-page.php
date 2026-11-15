<?php
declare(strict_types=1);

/**
 * Offline regression of the browser-only INTRA DEV error view.
 * No live session, database, login, FTP, SMTP, payment or HTTP call.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/app/IntranetErrorPage.php';

$errors = [];
$checks = 0;
$check = static function (bool $ok, string $label) use (&$errors, &$checks): void {
    ++$checks;
    if (!$ok) $errors[] = $label;
};
$root = dirname(__DIR__);
$markup = IntranetErrorPage::markup(401, 'validation');
$check(str_contains($markup, '<!doctype html>') && str_contains($markup, 'lang="ca"'), 'HTML_DOCUMENT');
$check(str_contains($markup, 'La sessió ha caducat o no està iniciada'), 'SESSION_MESSAGE');
$check(str_contains($markup, 'Tornar a iniciar sessió'), 'SESSION_ACTION');
$check(str_contains($markup, 'href="/"'), 'SAME_ORIGIN_FIXED_LOGIN_URL');
$check(str_contains($markup, 'Validar descomptes'), 'VALIDATION_CONTEXT');
$check(str_contains($markup, '/css/intra-error.css'), 'STYLESHEET_LINK');
$check(str_contains($markup, '<body class="auth-page intra-theme--dev intra-error-page">'), 'USE_INTRA_AUTH_BODY');
$check(str_contains($markup, 'href="/css/intra-environments.css"'), 'DEV_VISUAL_THEME_STYLESHEET');
$check(!str_contains($markup, 'intra-theme--pre') && !str_contains($markup, 'intra-theme--prod'),
    'NEVER_USE_PRE_PROD_THEME');
$check(str_contains($markup, '<div class="contingut auth-frame">')
    && str_contains($markup, '<main class="card auth-card intra-error-card"'), 'USE_INTRA_AUTH_CARD');
$check(str_contains($markup, '<title>Error 401 | Intranet DEV</title>'), 'BROWSER_TITLE_CODE');
$check(str_contains($markup, '<header class="card-header"><h1 id="intra-error-title" class="title fw-bold mb-0">Error 401</h1></header>'),
    'ERROR_CODE_IS_CARD_HEADING');
$check(str_contains($markup, '</header><div class="card-body"><p class="intra-error-message" role="alert">'),
    'DESCRIPTION_DIRECTLY_BELOW_ERROR_TITLE');
$check(str_contains($markup, 'Apartat: Validar descomptes'), 'CONTEXT_BENEATH_DESCRIPTION');
$check(!str_contains($markup, 'ACCÉS A LA INTRANET'), 'NO_COMPETING_LOGIN_HEADING');
foreach ([
    '/assets/vendor/bootstrap.min.css', '/assets/css/general.min.css',
    '/assets/css/general_v5.min.css', '/assets/css/inici.min.css',
    '/assets/css/access.css', '/css/intra-dev-access.css',
] as $intraStylesheet) {
    $check(str_contains($markup, 'href="' . $intraStylesheet . '"'),
        'USE_EXISTING_INTRA_ASSET:' . $intraStylesheet);
}
$check(!str_contains($markup, 'intra-error-brand')
    && !str_contains($markup, 'intra-error-shell')
    && !str_contains($markup, 'card-blau intra-error-card'),
    'NO_PARALLEL_PUBLIC_BRANDING');
$check(!str_contains($markup, 'pay-dev.prisma.cat')
    && !str_contains($markup, 'web-dev.prisma.cat')
    && !str_contains($markup, 'www.prisma.cat'), 'INTRA_ISOLATED_FROM_WEB_PAY');
$check(!str_contains($markup, '<script') && !str_contains($markup, '<style'), 'NO_INLINE_EXECUTABLE_ASSETS');

foreach ([400 => 'La sol·licitud no és vàlida', 403 => 'No tens permís',
          404 => 'No hem trobat', 405 => 'Acció no permesa',
          413 => 'supera la mida permesa', 415 => 'format de la sol·licitud',
          426 => 'connexió segura', 429 => 'Massa intents',
          503 => 'No hem pogut carregar'] as $status => $phrase) {
    $html = IntranetErrorPage::markup($status, 'history');
    $check(str_contains($html, $phrase), 'CORRECT_CONTENT_' . $status);
    $check(str_contains($html, '<title>Error ' . $status . ' | Intranet DEV</title>'),
        'BROWSER_TITLE_' . $status);
    $check(str_contains($html, '<h1 id="intra-error-title" class="title fw-bold mb-0">Error ' . $status . '</h1>'),
        'CORRECT_CODE_' . $status);
    $check(str_contains($html, 'Històric de validació de descomptes'), 'HISTORY_CONTEXT_' . $status);
}
$check(str_contains(IntranetErrorPage::markup(500), 'Error 503'), 'UNKNOWN_STATUS_FAIL_CLOSED');
$check(str_contains(IntranetErrorPage::markup(503, 'notifications'), 'Apartat: Notificacions'),
    'NOTIFICATIONS_ERROR_CONTEXT');
$check(!str_contains(IntranetErrorPage::markup(401, '<script>alert(1)</script>'), '<script>'),
    'UNKNOWN_CONTEXT_NOT_REFLECTED');

ob_start();
IntranetErrorPage::render(401, 'validation');
$actual = (string) ob_get_clean();
$check(http_response_code() === 401 && $actual === $markup, 'RENDER_HTTP_STATUS_401');
ob_start();
IntranetErrorPage::render(403, 'history');
ob_end_clean();
$check(http_response_code() === 403, 'RENDER_HTTP_STATUS_403');
ob_start();
IntranetErrorPage::render(405);
ob_end_clean();
$check(http_response_code() === 405, 'RENDER_HTTP_STATUS_405');
ob_start();
IntranetErrorPage::render(503);
ob_end_clean();
$check(http_response_code() === 503, 'RENDER_HTTP_STATUS_503');

$css = file_get_contents($root . '/public/css/intra-error.css');
$check(is_string($css) && str_contains($css, '--blauPrisma'), 'INTRANET_THEME_VARIABLE');
$themeCss = file_get_contents($root . '/public/css/intra-environments.css');
$check(is_string($themeCss) && str_contains($themeCss, 'body.auth-page.intra-theme--dev'),
    'DEV_LOGIN_THEME_IS_PRESENT');
$check(is_string($themeCss) && str_contains($themeCss, '/assets/img/bg-login-dev.svg'),
    'DEV_LOGIN_BACKGROUND_IS_LOCAL');

$check(is_string($css) && str_contains($css, '.intra-error-page .intra-error-card')
    && !str_contains($css, 'background-image:')
    && !str_contains($css, '.intra-error-brand'),
    'ONLY_ERROR_CONTENT_TWEAKS');
$component = file_get_contents($root . '/app/IntranetErrorPage.php');
$check(is_string($component) && str_contains($component, "default-src 'none'")
    && str_contains($component, "form-action 'none'"), 'SECURE_CSP');

foreach (['app/pages/alumnes-validar-descomptes.php' => "'validation'",
          'app/pages/dades-historic-validacio-descomptes.php' => "'history'"] as $file => $context) {
    $source = file_get_contents($root . '/' . $file);
    $check(is_string($source) && str_contains($source, 'IntranetErrorPage::render($status, ' . $context . ')'),
        'PAGE_USES_RENDERER_' . $file);
    $check(is_string($source) && !str_contains($source, "Content-Type: text/plain"),
        'NO_PLAINTEXT_ERROR_' . $file);
    $check(is_string($source) && str_contains($source, "inc/comprovarSessio.php"),
        'SESSION_RECHECK_UNCHANGED_' . $file);
}
$check(str_contains((string) file_get_contents($root . '/app/pages/alumnes-validar-descomptes.php'),
    "IntranetDiscountSectionAccess::actor((bool) ("), 'APARTATS_ACL_UNCHANGED');
$check(str_contains((string) file_get_contents($root . '/app/pages/dades-historic-validacio-descomptes.php'),
    'IntranetDiscountHistoryAccess::actor((bool) ('), 'HISTORY_ACL_UNCHANGED');

echo json_encode(['test' => 'intranet-error-page', 'checks' => $checks,
    'status' => $errors === [] ? 'PASS' : 'FAIL', 'errors' => $errors,
    'scope' => 'Offline presentation and gate-preservation checks; hosting HTTP/FTP not verified'],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), "\n";
exit($errors === [] ? 0 : 1);
