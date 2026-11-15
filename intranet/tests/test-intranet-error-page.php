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
$check(!str_contains($markup, '<script') && !str_contains($markup, '<style'), 'NO_INLINE_EXECUTABLE_ASSETS');

foreach ([403 => 'No tens permís', 404 => 'No hem trobat', 405 => 'Acció no permesa',
          429 => 'Massa intents', 503 => 'No hem pogut carregar'] as $status => $phrase) {
    $html = IntranetErrorPage::markup($status, 'history');
    $check(str_contains($html, $phrase), 'CORRECT_CONTENT_' . $status);
    $check(str_contains($html, 'Error ' . $status), 'CORRECT_CODE_' . $status);
    $check(str_contains($html, 'Històric de validació de descomptes'), 'HISTORY_CONTEXT_' . $status);
}
$check(str_contains(IntranetErrorPage::markup(500), 'Error 503'), 'UNKNOWN_STATUS_FAIL_CLOSED');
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
$check(is_string($css) && str_contains($css, '--blauPrisma'), 'PRISMA_STYLES');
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
