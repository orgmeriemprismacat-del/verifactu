<?php
declare(strict_types=1);
require_once (is_file(__DIR__.'/../app/PrismaWebLayout.php')
    ? __DIR__.'/../app/PrismaWebLayout.php' : __DIR__.'/PrismaWebLayout.php');
require_once PrismaWebLayout::path('inc/Uc020bPendingConfirmationSession.php');
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');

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
$notice = $confirmed ? $receipt['notice'] : 'PENDING';
$webBase = PrismaPayUrls::webBase();
$esc = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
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
    <link rel="stylesheet" href="/css1619773569/footer.min.css?ver=6.1">
    <link rel="stylesheet" href="/css1619773569/confirmacioInscripcio.min.css?ver=5.0-uc014-form-parity-20261109">
    <link rel="stylesheet" href="/css1619773569/uc020b-pending-confirmation.css?ver=20261110-1">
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

    <main id="cnt-inscripcio" class="prisma-container container separacio-peu prisma-uc020b-main">
        <section class="prisma-uc020b-card" aria-labelledby="prisma-uc020b-title">
            <?php if ($confirmed): ?>
                <p class="prisma-uc020b-kicker">Sol·licitud rebuda</p>
                <h1 id="prisma-uc020b-title">Matrícula pendent de verificació</h1>
                <p>Hem registrat la teva sol·licitud d'inscripció i <strong>hem rebut el document acreditatiu</strong>. L'hem desat en custòdia privada perquè Secretaria pugui revisar-lo.</p>
                <p>Quan Secretaria hagi comprovat la documentació i resolt el descompte, t'informarem dels passos següents per completar la matrícula.</p>
                <div class="prisma-uc020b-note" role="status">
                    <strong>Encara no has de fer cap pagament.</strong>
                    No hi ha plaça reservada, cobrament ni factura. Rebràs les indicacions de pagament només quan pertoqui.
                </div>
                <p class="prisma-uc020b-reference">Referència de la sol·licitud: <strong><?= $esc($reference) ?></strong></p>
                <?php if ($notice === 'DEV_REDIRECTED'): ?>
                    <p class="prisma-uc020b-dev-note">Entorn de proves: el servidor SMTP ha acceptat els avisos redirigits a la bústia de proves configurada. Això no confirma que s'hagin lliurat a la bústia; no s'han enviat a l'adreça real de l'alumne.</p>
                <?php elseif ($notice === 'MOCKED'): ?>
                    <p class="prisma-uc020b-dev-note">Entorn de proves: els avisos per correu s'han simulat i no s'han enviat a cap destinatari.</p>
                <?php elseif ($notice === 'ACCEPTED'): ?>
                    <p class="prisma-uc020b-dev-note">El transport de proves ha acceptat els avisos, però no se n'ha confirmat el lliurament a la bústia.</p>
                <?php else: ?>
                    <p class="prisma-uc020b-dev-note">La notificació per correu encara no està confirmada. La matrícula i el document continuen registrats; no tornis a iniciar la inscripció.</p>
                <?php endif; ?>
            <?php else: ?>
                <p class="prisma-uc020b-kicker">Accés restringit</p>
                <h1 id="prisma-uc020b-title">No podem recuperar aquesta confirmació</h1>
                <p>Aquesta pàgina només es mostra després de registrar i custodiar el document d'una matrícula pendent. Si ja has completat la sol·licitud, no tornis a enviar-la: contacta amb Secretaria perquè en comprovi l'estat.</p>
            <?php endif; ?>
            <p class="prisma-uc020b-contact">Per a qualsevol consulta, contacta amb <a href="mailto:secretaria@prisma.cat">Secretaria PrisMa</a>.</p>
        </section>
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
