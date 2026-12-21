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
    <script defer src="/js1619773569/prisma-autocomplete-off.js?ver=20261121"></script>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="referrer" content="strict-origin">
    <meta name="theme-color" content="#496baa">
    <title>Confirmació de la inscripció · PrisMa</title>
    <link rel="icon" href="<?= $asset('/favicon.ico') ?>" sizes="any">
    <link rel="stylesheet" href="<?= $asset('/css1619773569/estructura.min.css?ver=5.0') ?>">
    <link rel="stylesheet" href="<?= $asset('/css1619773569/header.min.css?ver=5.2') ?>">
    <link rel="stylesheet" href="<?= $asset('/css1619773569/header_wind.min.css?ver=5.0') ?>" media="screen and (min-width:769px)">
    <link rel="stylesheet" href="<?= $asset('/css1619773569/header_mbl.min.css?ver=5.2') ?>" media="screen and (max-width:768px)">
    <link rel="stylesheet" href="<?= $asset('/css1619773569/footer.min.css?ver=6.2-uc014-svg') ?>">
    <!-- Same payment/confirmation stylesheet as PACK; no custom academic receipt table. -->
    <link rel="stylesheet" href="<?= $asset('/css1619773569/pagamentGrup.min.css?ver=5.0-confirm-amount-20261117') ?>">
    <style>
        body.prisma-group-confirmation-page{
            min-height:100vh;min-height:100dvh;display:flex;flex-direction:column;
            background:var(--bg-body-color,#fbfbfb);color:var(--text-dark-gray,#505050)
        }
        .prisma-group-confirmation-page #prisma-group-header,
        .prisma-group-confirmation-page #prisma-group-footer{flex-shrink:0}
        .prisma-group-fallback-top{padding:8px 16px;text-align:center;font-size:.88rem;
            color:var(--text-blue-link,#496baa);background:var(--bg-mes-info,#e8ecf5)}
        .prisma-group-fallback-nav{background:var(--text-blue-link,#496baa)}
        .prisma-group-fallback-nav .container{display:flex;align-items:center;
            justify-content:space-between;gap:16px;min-height:70px}
        .prisma-group-fallback-nav img{display:block;width:139px;max-width:100%;height:auto}
        .prisma-group-fallback-nav a{color:#fff!important;font-weight:600}
        .prisma-group-fallback-foot{padding:22px 16px;text-align:center;
            background:var(--bg-footer,#e8e8e8);font-size:.92rem}
        .prisma-group-fallback-foot p{margin:0 0 7px}
        .prisma-group-fallback-foot a{color:var(--text-blue-link,#496baa)}
        #cnt-inscripcio.prisma-group-confirmation-main{
            flex:1 0 auto;width:100%;min-height:320px;
            padding-top:36px;padding-bottom:64px;margin-bottom:0
        }
        .prisma-group-confirmation-main .row>h1,
        .prisma-group-confirmation-main .row>p{flex:0 0 100%;max-width:100%}
        .prisma-group-confirmation-main .row>p{line-height:1.7}
        .prisma-group-confirmation-main .prisma-group-payment{margin:12px auto 20px}
        .prisma-group-confirmation-main .prisma-group-payment form{width:100%}
        .prisma-group-confirmation-main .prisma-group-payment-button{
            background:#285691;color:#fff;min-height:46px;padding:13px 50px;
            border:0;border-radius:3px;font:inherit;font-weight:600;cursor:pointer
        }
        .prisma-group-confirmation-main .prisma-group-payment-button:hover,
        .prisma-group-confirmation-main .prisma-group-payment-button:focus{background:#204575}
        .prisma-group-confirmation-main #group-confirmation-status[data-state="error"]{color:#a32929}
        .prisma-group-confirmation-main .prisma-group-payment-note{color:#596371}
        .prisma-group-confirmation-main #group-academic[hidden]{display:none!important}
        .prisma-group-confirmation-main [hidden]{display:none!important}
        .prisma-group-confirmation-main .prisma-group-receipt-summary{box-sizing:border-box;width:100%;max-width:none;margin:15px 0 24px;padding:16px 18px;border:1px solid #dce3eb;border-radius:5px;background:#fff;box-shadow:0 3px 13px rgba(36,57,84,.055)}
          .prisma-group-confirmation-main .prisma-group-receipt-summary h3,.prisma-group-confirmation-main .prisma-group-receipt-summary h2{margin:0 0 15px;font-size:1.12rem;color:#444;font-weight:700}
          .prisma-group-confirmation-main .prisma-group-receipt-summary .prisma-installment-figures{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:0}
          .prisma-group-confirmation-main .prisma-group-receipt-summary .prisma-installment-figures>div{display:flex;flex-direction:column;align-items:center;text-align:center;min-width:0;gap:5px;padding:5px 8px 12px}
          .prisma-group-confirmation-main .prisma-group-receipt-summary .prisma-installment-figures>div+div{border-left:1px solid #e1e5eb}
          .prisma-group-confirmation-main .prisma-group-receipt-summary .prisma-installment-figures span{font-size:.9rem;color:#596574}
          .prisma-group-confirmation-main .prisma-group-receipt-summary .prisma-installment-figures strong{font-size:1.45rem;font-weight:700;color:#454b55;font-variant-numeric:tabular-nums;overflow-wrap:anywhere}
          .prisma-group-confirmation-main .prisma-group-receipt-summary .prisma-installment-figures>div:nth-child(2) strong{color:#25724a}
          .prisma-group-confirmation-main .prisma-group-receipt-summary .prisma-installment-track{height:8px;margin-top:10px;border-radius:12px;background:#e2e7ee;overflow:hidden}
          .prisma-group-confirmation-main .prisma-group-receipt-summary .prisma-installment-track span{display:block;height:100%;background:#496baa;border-radius:12px}
          .prisma-group-confirmation-main .prisma-group-receipt-summary .prisma-installment-caption{display:flex;justify-content:space-between;margin-top:8px;color:#667386;font-size:.84rem}
          @media(max-width:575px){.prisma-group-confirmation-main .prisma-group-receipt-summary{padding:12px 8px}.prisma-group-confirmation-main .prisma-group-receipt-summary .prisma-installment-figures>div{padding:5px 3px 10px}.prisma-group-confirmation-main .prisma-group-receipt-summary .prisma-installment-figures span{font-size:.76rem}.prisma-group-confirmation-main .prisma-group-receipt-summary .prisma-installment-figures strong{font-size:1.12rem}}
        .prisma-group-confirmation-main #group-original-price p{margin:8px 0 0;font-size:.9rem;text-align:center;color:#667386}
        .prisma-group-confirmation-main #group-payment-progress{display:block;box-sizing:border-box;width:100%;height:8px;margin:10px 0 0;appearance:none;border:0;border-radius:12px;background:#e2e7ee;overflow:hidden;accent-color:#496baa}
        .prisma-group-confirmation-main #group-payment-progress::-webkit-progress-bar{background:#e2e7ee;border-radius:12px}
        .prisma-group-confirmation-main #group-payment-progress::-webkit-progress-value{background:#496baa;border-radius:12px}
        .prisma-group-confirmation-main #group-payment-progress::-moz-progress-bar{background:#496baa;border-radius:12px}
        .prisma-group-confirmation-main #group-payment-access-notice{border-left:4px solid var(--text-blue-link,#496baa);background:#f3f6fb;padding:15px 18px;border-radius:4px;margin:18px 0 24px}
        .prisma-group-confirmation-main #group-payment-access-title{display:block;color:var(--text-blue-link,#496baa);margin-bottom:6px}
        .prisma-group-confirmation-main #group-payment-access-message{margin:0;line-height:1.65}
        .prisma-group-confirmation-page .prisma-footer .panel{margin-bottom:0}
        @media(max-width:768px){
            #cnt-inscripcio.prisma-group-confirmation-main{padding-top:25px;padding-bottom:44px}
            .prisma-group-fallback-top{display:none}
            .prisma-group-fallback-nav .container{min-height:65px}
        }
        @media(max-width:575px){
            .prisma-group-confirmation-main .prisma-group-payment-button{width:100%;padding:13px 18px}
        }
    </style>
    <script defer src="/js1619773569/jquery-3.5.1.min.js"></script>
    <script defer src="/js1619773569/bootstrap-4.5.0.min.js"></script>
    <script defer src="/js1619773569/fontawesome-free-7.3.1.min.js"></script>
    <script defer src="/js1619773569/prisma-group-confirmation-shell.js?ver=20261117"></script>
    <script defer src="/js1619773569/mostrarConfirmacioInscripcioGrup.js?ver=uc118-original-price-20261209"></script>
</head>
<body class="index prisma-group-confirmation-page" data-group-confirmation-view="<?= $esc($view) ?>">
    <header id="prisma-group-header">
        <!-- Accessible fallback; same WEB navigation and footer as PACK. -->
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
        <!-- Match PACK's original container/row heading and confirmation copy. -->
        <div class="d-flex flex-column">
            <div class="container">
                <div class="row">
                    <h1 class="mb-4">Confirmació de la inscripció</h1>
                    <p id="group-confirmation-status" data-state="loading"
                       role="status" aria-live="polite">Consultant la inscripció…</p>
                </div>
            </div>
        </div>

        <!-- The PAY continuation is offered only after the signed academic
             journal has been verified by the read-only AJAX endpoint. -->
        <div id="group-academic" hidden>
            <div class="d-flex flex-column">
                <div class="container">
                    <div class="row">
                        <p>Consulta la safata d'entrada o el correu brossa (<em>spam</em>)
                           de la persona responsable del grup per comprovar que has rebut
                           el missatge de confirmació de la inscripció.</p>
                    </div>
                </div>
            </div>
            <section id="group-original-price" class="prisma-group-receipt-summary" hidden aria-labelledby="group-original-price-title">
                <h2 id="group-original-price-title">Estat del pagament</h2>
                <div class="prisma-installment-figures">
                    <div><span>Preu original del grup</span><strong id="group-original-price-amount"></strong></div>
                    <div><span>Pagat</span><strong aria-label="Import no verificat">—</strong></div>
                    <div><span>Pendent</span><strong aria-label="Import no verificat">—</strong></div>
                </div>
                <p>Import acceptat en el moment de la inscripció. Consulta l’enllaç de pagament del correu per veure l’estat actual dels pagaments.</p>
            </section>
            <section id="group-payment-summary" class="prisma-group-receipt-summary" hidden aria-labelledby="group-payment-summary-title">
                <h2 id="group-payment-summary-title">Estat del pagament</h2>
                <div class="prisma-installment-figures">
                    <div><span>Preu del grup</span><strong id="group-payment-total"></strong></div>
                    <div><span>Pagat</span><strong id="group-payment-paid"></strong></div>
                    <div><span>Pendent</span><strong id="group-payment-pending"></strong></div>
                </div>
                <progress id="group-payment-progress" max="100" value="0" aria-label="Percentatge abonat"></progress>
                <div class="prisma-installment-caption"><span id="group-payment-percent-paid"></span><span id="group-payment-percent-pending"></span></div>
            </section>
            <p id="group-payment-no-balance" role="status" hidden>No queda cap import pendent de pagament.</p>
            <div id="group-payment-access-notice" role="status" hidden>
                <strong id="group-payment-access-title"></strong>
                <p id="group-payment-access-message"></p>
            </div>
            <div id="group-payment-card" class="form-dades prisma-group-payment">
                <form autocomplete="off" id="group-payment-form"
                      action="/continuarPagamentGrup?view=<?= $esc($view) ?>" method="post">
                    <div class="d-flex cnt_enviar_dades border-0 justify-content-center">
                        <button type="submit"
                                class="boto-blau prisma-group-payment-button position-relative text-white text-center border-0 border-radius-2 my-2">
                            Vull pagar ara
                        </button>
                    </div>
                </form>
            </div>
            <div class="d-flex flex-column">
                <div class="container">
                    <div class="row">
                        <p>Si vols pagar més endavant o mitjançant <strong>transferència</strong>
                           o <strong>ingrés bancari</strong>, podràs fer-ho visitant
                           l'enllaç que has rebut en el correu de confirmació.</p>
                        <p>Un cop hagis realitzat el pagament, conserva el justificant bancari
                           fins que rebis el correu electrònic que en confirmi la recepció.</p>
                        <p class="prisma-group-payment-note">La inscripció està registrada,
                           però el pagament encara no queda acreditat per aquesta confirmació.
                           Les dades de facturació es revisen abans de pagar.</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex flex-column">
            <div class="container">
                <div class="row">
                    <p>Si la inscripció no s'ha realitzat correctament, contacta amb nosaltres
                       al telèfon <strong>972 21 75 65</strong> o a través del correu electrònic
                       <a href="mailto:secretaria@prisma.cat">secretaria@prisma.cat</a>.
                       No tornis a enviar una inscripció que ja s'hagi registrat.</p>
                    <p>Gràcies per confiar en PrisMa.</p>
                </div>
            </div>
        </div>
        <noscript>Cal activar JavaScript per consultar aquesta confirmació.</noscript>
    </main>

    <footer id="prisma-group-footer" class="prisma-footer">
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
