<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php')
    ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/GroupEnrollmentConfirmation.php');

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: strict-origin');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-Robots-Tag: noindex, nofollow, noarchive');

$route = '/descompte-curs-grup/confirmacio/';
$endpoint = '/ajax/mostrar_confirmacio_inscripcio_grup.php';
$reject = static function (int $status = 400): never {
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    exit('No s’ha pogut consultar la confirmació. Conserva l’enllaç original i consulta Secretaria abans de repetir la inscripció.');
};
$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
if ($host !== parse_url(PrismaPayUrls::base(), PHP_URL_HOST)) $reject(403);
$requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$query = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY);
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
$token = null;
$view = null;
$legacyRedirect = false;

if ($method === 'POST') {
    // POST carries the enrollment capability from WEB to PAY once.
    $origins = [PrismaPayUrls::base()];
    try { $origins[] = PrismaPayUrls::webBase(); } catch (Throwable) {
        // TEST has no independent WEB origin.
    }
    if (!in_array((string) ($_SERVER['HTTP_ORIGIN'] ?? ''), $origins, true)) $reject(403);
    if (!in_array($requestPath, [$route, rtrim($route, '/')], true)
        || $query !== null || !is_string($_POST['confirmationToken'] ?? null)) $reject();
    $token = $_POST['confirmationToken'];
    if (!GroupEnrollmentConfirmation::validEnvelope($token)) $reject();
    if (Uc118GroupConfirmationTokenV2::validEnvelope($token)) {
        // The canonical bookmark is the same path-hash contract as CURS.
        // The GET below sets an endpoint-only HttpOnly cookie for AJAX.
        header('Location: ' . $route . $token, true, 303);
        exit;
    }
    $legacyRedirect = true;
} elseif ($method === 'GET' || $method === 'HEAD') {
    if (is_string($requestPath) && str_starts_with($requestPath, $route)
        && $requestPath !== $route) {
        if ($query !== null) $reject();
        $token = rawurldecode(substr($requestPath, strlen($route)));
        if (!GroupEnrollmentConfirmation::validEnvelope($token) && str_ends_with($token, '/')) {
            $token = substr($token, 0, -1);
        }
        if (!GroupEnrollmentConfirmation::validEnvelope($token)) $reject();
        if (Uc118GroupConfirmationTokenV2::validEnvelope($token)) {
            // One canonical unencoded V2 path, no query and no traversal.
            if ($requestPath !== $route . $token) $reject();
        } else {
            // Old CBC path links (where '/' may occur in Base64) stay readable
            // without publishing their bearer through a new URL format.
            $legacyRedirect = true;
        }
    } elseif (in_array($requestPath, [$route, rtrim($route, '/')], true)) {
        // Read-only compatibility for existing ?view links already in flight.
        $view = $_GET['view'] ?? null;
        if (!is_string($view) || preg_match('/^[a-f0-9]{16}$/D', $view) !== 1) $reject();
        if ($query !== 'view=' . $view) {
            header('Location: ' . $route . '?view=' . $view, true, 303);
            exit;
        }
    } else {
        $reject();
    }
} else {
    header('Allow: GET, HEAD, POST');
    $reject(405);
}

if ($token !== null) {
    // Multiple browser tabs can hold independent enrollment confirmations.
    $view = bin2hex(random_bytes(8));
    $cookie = 'pay_access_' . substr(hash('sha256', $endpoint), 0, 16) . '_' . $view;
    if (!setcookie($cookie, $token, [
        'path' => $endpoint, 'secure' => true, 'httponly' => true, 'samesite' => 'Strict',
    ])) $reject(503);
    if ($legacyRedirect) {
        header('Location: ' . $route . '?view=' . $view, true, 303);
        exit;
    }
}
if (!is_string($view) || preg_match('/^[a-f0-9]{16}$/D', $view) !== 1) $reject();

try { $webBase = PrismaPayUrls::webBase(); }
catch (Throwable) { $webBase = PrismaPayUrls::base(); }
$asset = static fn(string $path): string => htmlspecialchars($webBase . $path, ENT_QUOTES, 'UTF-8');
$esc = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; style-src 'self' " . $webBase . " 'unsafe-inline'; img-src 'self' " . $webBase . " data:; font-src 'self' " . $webBase . " data:; form-action 'self' " . $webBase . "; base-uri 'none'; frame-ancestors 'none'");
?>
<!doctype html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#496baa">
    <title>Confirmació de la inscripció grupal · PrisMa</title>
    <link rel="icon" href="<?= $asset('/favicon.ico') ?>" sizes="any">
    <link rel="stylesheet" href="<?= $asset('/css1619773569/estructura.min.css?ver=5.0') ?>">
    <link rel="stylesheet" href="<?= $asset('/css1619773569/header.min.css?ver=5.2') ?>">
    <link rel="stylesheet" href="<?= $asset('/css1619773569/header_wind.min.css?ver=5.0') ?>" media="screen and (min-width:769px)">
    <link rel="stylesheet" href="<?= $asset('/css1619773569/header_mbl.min.css?ver=5.2') ?>" media="screen and (max-width:768px)">
    <link rel="stylesheet" href="<?= $asset('/css1619773569/footer.min.css?ver=6.2-uc014-svg') ?>">
    <link rel="stylesheet" href="<?= $asset('/css1619773569/confirmacioInscripcio.min.css?ver=5.1-uc014-form-svg-20261110') ?>">
    <style>
        /* Only the academic receipt needs custom layout; original PrisMa
           navigation, typography, grid and footer use the shared WEB CSS. */
        body.prisma-group-confirmation-page {
            min-height:100vh; min-height:100dvh;
            display:flex; flex-direction:column;
            background:var(--bg-body-color,#fbfbfb);
            color:var(--text-dark-gray,#505050)
        }
        .prisma-group-confirmation-page #prisma-group-header,
        .prisma-group-confirmation-page #prisma-group-footer{flex-shrink:0}
        .prisma-group-fallback-top{padding:8px 16px;text-align:center;font-size:.88rem;
            color:var(--text-blue-link,#496baa);background:var(--bg-mes-info,#e8ecf5)}
        .prisma-group-fallback-nav{background:var(--text-blue-link,#496baa)}
        .prisma-group-fallback-nav .container{display:flex;align-items:center;
            justify-content:space-between;gap:16px;min-height:70px}
        .prisma-group-fallback-nav img{display:block;max-width:100%;width:139px;height:auto}
        .prisma-group-fallback-nav a{color:#fff!important;font-weight:600}
        .prisma-group-fallback-foot{padding:22px 16px;text-align:center;
            background:var(--bg-footer,#e8e8e8);font-size:.92rem}
        .prisma-group-fallback-foot p{margin:0 0 7px}
        .prisma-group-fallback-foot a{color:var(--text-blue-link,#496baa)}
        #cnt-inscripcio.prisma-group-confirmation-main{
            flex:1 0 auto;width:100%;padding-top:36px;padding-bottom:64px;
            min-height:320px;margin-bottom:0
        }
        .prisma-group-confirmation-main .pgc-content{max-width:940px}
        .prisma-group-confirmation-main h1{margin:18px 0 38px;line-height:1.17}
        .prisma-group-confirmation-main h1::before{
            position:absolute;display:block;bottom:-11px;left:0;
            width:70px;border-bottom:3px solid var(--text-blue-link,#496baa);
            content:""
        }
        .pgc-lead{font-size:1.06rem;line-height:1.7;margin-bottom:23px}
        .pgc-status{position:relative;min-height:44px;padding:11px 14px;
            margin:0 0 28px;border-left:3px solid var(--text-blue-link,#496baa);
            background:var(--bg-mes-info,#edf1f7);line-height:1.5}
        .pgc-status[data-state="success"]{padding-left:48px}
        .pgc-status[data-state="success"]::before{
            position:absolute;left:14px;top:11px;content:"✓";color:#fff;
            width:23px;height:23px;border-radius:50%;background:#267c5a;
            display:flex;align-items:center;justify-content:center;
            font-size:.87rem;font-weight:700
        }
        .pgc-status[data-state="error"]{background:#fff3f2;border-left-color:#bd4f4f}
        .pgc-section-title{font-size:1.35rem;font-weight:700;
            margin:0 0 17px;line-height:1.3}
        .pgc-academic{padding-bottom:23px}
        .pgc-academic dl{display:grid;grid-template-columns:minmax(145px,220px) minmax(0,1fr);
            margin:0;gap:0 20px;max-width:770px}
        .pgc-academic dt,.pgc-academic dd{padding:12px 0;margin:0;
            border-bottom:1px solid var(--border-input,#e4e6ea);
            overflow-wrap:anywhere;line-height:1.55}
        .pgc-academic dt{font-weight:600}
        .pgc-next{border-top:1px solid var(--border-input,#e4e6ea);
            padding:24px 0 0;margin:2px 0 28px;max-width:850px}
        .pgc-next p{line-height:1.7}
        .pgc-muted{color:var(--text-dark-gray,#505050)}
        .pgc-contact{padding-top:12px;max-width:850px}
        .pgc-contact p{line-height:1.7}
        .pgc-return{display:inline-flex;align-items:center;justify-content:center;
            background:var(--text-blue-link,#496baa);border:0;border-radius:4px;
            padding:11px 22px;min-height:43px;margin-top:14px;color:#fff!important;
            text-decoration:none;font-weight:600}
        .pgc-return:hover,.pgc-return:focus{background:var(--text-blue-active,#345b94);
            color:#fff!important;text-decoration:none}
        .pgc-pay-button{display:inline-flex;align-items:center;justify-content:center;
            min-height:46px;padding:13px 50px;border:0;border-radius:4px;
            background:#285691;color:#fff;cursor:pointer;font:inherit;font-weight:600}
        .pgc-pay-button:hover,.pgc-pay-button:focus{background:#1d4271}
        .pgc-pay-form{margin:16px 0 8px}
        .prisma-group-confirmation-page .prisma-footer .panel{margin-bottom:0}
        @media(max-width:768px){
            #cnt-inscripcio.prisma-group-confirmation-main{padding-top:25px;padding-bottom:44px}
            .prisma-group-fallback-top{display:none}
            .prisma-group-fallback-nav .container{min-height:65px}
            .prisma-group-confirmation-main h1{font-size:1.73rem;margin-top:10px}
            .prisma-group-fallback-nav .pgc-back{font-size:.85rem}
        }
        @media(max-width:575px){
            .pgc-academic dl{grid-template-columns:1fr;gap:0}
            .pgc-academic dt{padding:12px 0 2px;border-bottom:0;color:var(--text-blue-link,#496baa)}
            .pgc-academic dd{padding:0 0 12px}
            .pgc-section-title{font-size:1.25rem}
            .pgc-status{margin-bottom:23px}
            .pgc-return{width:100%}
            .pgc-pay-button{width:100%;padding:13px 18px}
        }
    </style>
    <script defer src="/js1619773569/jquery-3.5.1.min.js"></script>
    <script defer src="/js1619773569/bootstrap-4.5.0.min.js"></script>
    <script defer src="/js1619773569/fontawesome-free-7.3.1.min.js"></script>
    <script defer src="/js1619773569/prisma-group-confirmation-shell.js?ver=20261117"></script>
    <script defer src="/js1619773569/mostrarConfirmacioInscripcioGrup.js?ver=uc118-payment-continuation-20261117"></script>
</head>
<body class="index prisma-group-confirmation-page" data-group-confirmation-view="<?= $esc($view) ?>">
    <header id="prisma-group-header">
        <!-- Read-only fallback. The real PrisMa menu replaces it via PAY AJAX. -->
        <div class="prisma-group-fallback-top">
            Formació permanent del professorat i de professionals del desenvolupament infantil
        </div>
        <nav class="prisma-group-fallback-nav background-prisma" aria-label="Navegació de PrisMa">
            <div class="container">
                <a href="<?= $asset('/') ?>" title="Anar a PrisMa">
                    <img src="<?= $asset('/img/logo-prisma-light.png') ?>" alt="PrisMa" width="139" height="46">
                </a>
                <a class="pgc-back" href="<?= $asset('/') ?>">Torna al web de PrisMa</a>
            </div>
        </nav>
    </header>

    <main id="cnt-inscripcio" class="prisma-container container separacio-peu prisma-group-confirmation-main" role="main">
        <div class="pgc-content">
            <h1>Confirmació de la inscripció grupal</h1>
            <p class="pgc-lead">Hem rebut la sol·licitud d'inscripció amb descompte per a grups i centres escolars.</p>
            <p id="group-confirmation-status" class="pgc-status" data-state="loading"
               role="status" aria-live="polite">Consultant la inscripció…</p>

            <div id="group-academic" hidden>
                <section class="pgc-academic" aria-labelledby="group-details-heading">
                    <h2 id="group-details-heading" class="pgc-section-title">Dades de la inscripció</h2>
                    <dl>
                        <dt>Curs</dt><dd id="group-course"></dd>
                        <dt>Any</dt><dd id="group-year"></dd>
                        <dt>Edició</dt><dd id="group-edition"></dd>
                        <dt>Participants inscrits</dt><dd id="group-participants"></dd>
                        <dt id="group-dates-label" hidden>Dates del curs</dt><dd id="group-dates" hidden></dd>
                        <dt id="group-contact-label" hidden>Correu de contacte</dt><dd id="group-contact" hidden></dd>
                    </dl>
                </section>
                <section class="pgc-next" aria-labelledby="group-payment-heading">
                    <h2 id="group-payment-heading" class="pgc-section-title">Per continuar amb el pagament</h2>
                    <p>Pots continuar directament amb el pagament amb targeta o consultar el correu de confirmació
                        de la persona responsable del grup, on també trobaràs les instruccions de transferència.</p>
                    <form class="pgc-pay-form" id="group-payment-form"
                          action="/continuarPagamentGrup?view=<?= $esc($view) ?>" method="post">
                        <button type="submit" class="pgc-pay-button">Continua amb el pagament</button>
                    </form>
                    <p class="pgc-muted">La inscripció està registrada, però el pagament encara no queda
                        acreditat per aquesta confirmació. Les dades de facturació es revisen abans de pagar.</p>
                </section>
            </div>

            <div class="pgc-contact">
                <p>Si tens cap dubte, contacta amb Secretaria al <strong>972 21 75 65</strong>
                    o escriu a <a href="mailto:secretaria@prisma.cat">secretaria@prisma.cat</a>.
                    Si ja has completat la inscripció, no cal que la tornis a enviar.</p>
                <p>Gràcies per confiar en PrisMa.</p>
                <a class="pgc-return boto-blau background-prisma" href="<?= $asset('/') ?>">Torna a PrisMa</a>
            </div>
        </div>
        <noscript>Cal activar JavaScript per consultar aquesta confirmació.</noscript>
    </main>

    <footer id="prisma-group-footer" class="prisma-footer">
        <!-- The actual four-column WEB footer replaces this accessible fallback. -->
        <div class="prisma-group-fallback-foot">
            <p>Associació per al Desenvolupament Infantil i Familiar PrisMa</p>
            <a href="<?= $asset('/avis-legal') ?>">Avís legal</a>
            <span aria-hidden="true"> · </span>
            <a href="<?= $asset('/politica-privacitat') ?>">Privacitat</a>
            <span aria-hidden="true"> · </span>
            <a href="<?= $asset('/contacte') ?>">Contacte</a>
        </div>
    </footer>
</body>
</html>
