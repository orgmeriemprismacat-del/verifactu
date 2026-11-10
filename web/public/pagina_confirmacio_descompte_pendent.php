<?php
declare(strict_types=1);
require_once (is_file(__DIR__.'/../app/PrismaWebLayout.php')
    ? __DIR__.'/../app/PrismaWebLayout.php' : __DIR__.'/PrismaWebLayout.php');
require_once PrismaWebLayout::path('inc/Uc020bPendingConfirmationSession.php');
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('Template.php');

// UC020b is a WEB-only document receipt, never a PAY/UC107 confirmation.
// Retain the original PrisMa WEB shell without enabling a payment UI.
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https://identitatcorporativa.gencat.cat; font-src 'self' data:; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}
$receipt = null;
try {
    $receipt = Uc020bPendingConfirmationSession::read();
} catch (Throwable) {
    $receipt = null;
}
if ($receipt === null) {
    http_response_code(403);
}
$confirmed = $receipt !== null;
$reference = $confirmed ? (string)$receipt['id_insc'] : '';
$webBase = PrismaPayUrls::webBase();
$esc = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$templates = new Template();
?>
<!doctype html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#496baa">
    <title><?= $confirmed ? 'Matrícula pendent de verificació' : 'Confirmació no disponible' ?> · PrisMa</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="stylesheet" href="/css1619773569/estructura.min.css?ver=6.0">
    <link rel="stylesheet" href="/css1619773569/header.min.css?ver=5.2">
    <link rel="stylesheet" href="/css1619773569/header_wind.min.css?ver=5.0" media="screen and (min-width: 769px)">
    <link rel="stylesheet" href="/css1619773569/header_mbl.min.css?ver=5.2" media="screen and (max-width: 768px)">
    <link rel="stylesheet" href="/css1619773569/footer.min.css?ver=6.2-uc014-svg">
    <link rel="stylesheet" href="/css1619773569/confirmacioInscripcio.min.css?ver=5.1-uc014-form-svg-20261110">
    <link rel="stylesheet" href="/css1619773569/uc020b-pending-confirmation.css?ver=20261110-2">
    <script defer src="/js1619773569/jquery-3.5.1.min.js"></script>
    <script defer src="/js1619773569/bootstrap-4.5.0.min.js"></script>
    <script defer src="/js1619773569/fontawesome-free-7.3.1.min.js"></script>
    <script defer src="/js1619773569/uc020b-pending-confirmation.js?ver=20261110-1"></script>
</head>
<body class="index prisma-uc020b-receipt">
    <header id="prisma-uc020b-header">
        <!-- Visible fallback until the original WEB header fragment is loaded. -->
        <div class="prisma-uc020b-fallback-top">Formació permanent del professorat i de professionals del desenvolupament infantil</div>
        <div class="prisma-uc020b-fallback-head background-prisma">
            <div class="container prisma-uc020b-fallback-head-inner">
                <a href="<?= $esc($webBase) ?>/" aria-label="PrisMa · Inici">
                    <img src="/img/logo-prisma-light.png" width="139" height="46" alt="PrisMa">
                </a>
                <span>Confirmació de la inscripció</span>
            </div>
        </div>
    </header>

    <main id="cnt-inscripcio" class="prisma-container container separacio-peu prisma-uc020b-main" role="main">
        <!-- The same content/container/row structure used by the original
             paginaPagamentVistaHeader, without introducing a separate card. -->
        <div class="d-flex flex-column prisma-uc020b-content">
            <div class="container">
                <div class="row">
                    <?php if ($confirmed): ?>
                        <h1 id="prisma-uc020b-title" class="mb-4">Confirmació de la inscripció</h1>
                        <p>Hem rebut la teva sol·licitud d'inscripció i el document acreditatiu, que hem desat en custòdia privada. Des de PrisMa revisarem la documentació per validar el descompte sol·licitat.</p>
                        <p>Un cop confirmat, acabarem el procés de reserva de la plaça i t'enviarem les dades per fer el pagament amb el descompte.</p>
                        <p>De moment no has de fer cap pagament. No hi ha plaça reservada ni factura.</p>
                        <p class="prisma-uc020b-reference">Referència de la sol·licitud: <strong><?= $esc($reference) ?></strong></p>
                    <?php else: ?>
                        <h1 id="prisma-uc020b-title" class="mb-4">Confirmació no disponible</h1>
                        <p>No podem recuperar aquesta confirmació. Si ja has enviat la documentació, no tornis a iniciar la inscripció: contacta amb Secretaria perquè en comprovi l'estat.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <!-- Exactly the original payment-confirmation closing template:
             contact details and "Gràcies per confiar en PrisMa." once. -->
        <?= $templates->getTemplate_Pagament_VistaPagFooter() ?>
    </main>

    <footer id="prisma-uc020b-footer" class="prisma-footer">
        <!-- Same-origin WEB footer replaces this accessible fallback. -->
        <div class="prisma-uc020b-fallback-foot">
            <p>Associació per al Desenvolupament Infantil i Familiar PrisMa</p>
            <p><a href="<?= $esc($webBase) ?>/avis-legal">Avís legal</a>
                <span aria-hidden="true">·</span>
                <a href="<?= $esc($webBase) ?>/politica-privacitat">Privacitat</a>
                <span aria-hidden="true">·</span>
                <a href="<?= $esc($webBase) ?>/contacte">Contacte</a></p>
        </div>
    </footer>
</body>
</html>
