<?php
declare(strict_types=1);

// Preserve the unconditional release boundary. No configuration can activate this page.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
http_response_code(503);
echo json_encode(['ok' => false, 'status' => 'UNAVAILABLE', 'message' => 'Servei temporalment no disponible.']);
return;

require_once dirname(__DIR__, 2) . '/app/Uc002PaymentAccess.php';
require_once dirname(__DIR__, 2) . '/app/Uc002PaymentPageView.php';
require_once dirname(__DIR__, 2) . '/app/Uc023PassarPagamentsPageIntegration.php';
require_once dirname(__DIR__, 2) . '/app/IntranetMutationCsrf.php';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') throw new RuntimeException('Mètode no permès', 405);
    Uc002PaymentAccess::open();
    $csrf = IntranetMutationCsrf::token(Uc002PaymentAccess::CSRF_SCOPE);
    $businessTimezone = trim((string) (getenv('SIF_BUSINESS_TIMEZONE') ?: 'Europe/Madrid'));
    new DateTimeZone($businessTimezone); // invalid configuration fails closed as HTTP 503
    $uc023Panel = Uc023PassarPagamentsPageIntegration::render();
} catch (Throwable $error) {
    $status = in_array((int) $error->getCode(), [401, 403, 405, 503], true) ? (int) $error->getCode() : 503;
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => 'No es pot obrir la pantalla de pagaments.']);
    return;
}
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; script-src 'self' https://code.jquery.com; style-src 'self'; connect-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'self'");
?>
<!doctype html>
<html lang="ca"><head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token-alumnes-pagaments" content="<?= htmlspecialchars($csrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
    <meta name="sif-business-timezone" content="<?= htmlspecialchars($businessTimezone, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
    <title>Pagaments | Intranet</title>
    <link rel="stylesheet" href="/intranet-dev/css/alumnes-pagaments.css">
    <script src="https://code.jquery.com/jquery-3.5.1.min.js" integrity="sha256-9/aliU8dGd2tb6OSsuzixeV4y/faTqgFtohetphbbj0=" crossorigin="anonymous" defer></script>
    <script src="/intranet-dev/js/alumnes-pagaments.js" defer></script>
    <?php if ($uc023Panel !== ''): ?>
    <script src="/intranet-dev/js/passar-pagaments-uc023-form.js" defer></script>
    <script src="/intranet-dev/js/uc023-billing-entity-preview.js" defer></script>
    <script src="/intranet-dev/js/uc023-scope-preview.js" defer></script>
    <script src="/intranet-dev/js/uc023-human-bank-review.js" defer></script>
    <script src="/intranet-dev/js/uc023-fiscal-approval.js" defer></script>
    <script src="/intranet-dev/js/uc023-first-manual-settlement.js" defer></script>
    <script src="/intranet-dev/js/uc023-passar-pagaments-page-mount.js" defer></script>
    <?php endif; ?>
</head><body><?= Uc002PaymentPageView::render() ?><?= $uc023Panel ?></body></html>
