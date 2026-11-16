<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php')
    ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');
require_once PrismaWebLayout::path('inc/PrismaPayUrls.php');
require_once PrismaWebLayout::path('inc/GroupEnrollmentConfirmation.php');

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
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
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; style-src 'self' " . $webBase . " 'unsafe-inline'; img-src 'self' " . $webBase . " data:; font-src 'self' " . $webBase . " data:; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
?>
<!doctype html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="referrer" content="no-referrer">
    <title>Confirmació de la inscripció grupal · PrisMa</title>
    <link rel="stylesheet" href="<?= $asset('/css1619773569/estructura.min.css?ver=5.0') ?>">
    <link rel="stylesheet" href="<?= $asset('/css1619773569/header.min.css?ver=5.2') ?>">
    <link rel="stylesheet" href="<?= $asset('/css1619773569/footer.min.css?ver=6.2-uc014-svg') ?>">
    <link rel="stylesheet" href="<?= $asset('/css1619773569/confirmacioInscripcio.min.css?ver=5.1-uc014-form-svg-20261110') ?>">
    <style>
        .grup-confirmacio-cap{background:#496baa;color:white;padding:15px max(18px,calc((100% - 1140px)/2));display:flex;align-items:center;justify-content:space-between;gap:20px;min-height:80px}
        .grup-confirmacio-cap img{display:block;width:139px;max-width:100%;height:auto}
        .grup-confirmacio-cap span{font-size:.95rem;font-weight:600;text-align:right}
        .grup-confirmacio-main{padding-top:38px;padding-bottom:55px;max-width:980px;margin:auto}
        .grup-confirmacio-main h1{font-size:2rem;line-height:1.25;margin-bottom:10px}
        .grup-confirmacio-main h2{font-size:1.28rem;margin-bottom:16px}
        .grup-confirmacio-subtitol{color:#56616e;margin-bottom:26px}
        .grup-confirmacio-estat{padding:18px 22px;border-left:4px solid #496baa;background:#eef2f9;margin-bottom:25px}
        .grup-confirmacio-dades{border:1px solid #dee3eb;border-radius:4px;padding:22px;margin-bottom:24px}
        .grup-confirmacio-dades dl{display:grid;grid-template-columns:minmax(150px,1fr) minmax(0,2fr);gap:12px 20px;margin:0}
        .grup-confirmacio-dades dt{font-weight:650;margin:0}
        .grup-confirmacio-dades dd{margin:0;overflow-wrap:anywhere}
        .grup-confirmacio-nota{font-size:.95rem;color:#46515f}
        .grup-confirmacio-peu{padding:24px 20px;text-align:center;background:#f7f8fa;color:#505c6c;font-size:.9rem}
        .grup-confirmacio-peu a{color:#496baa;text-decoration:underline}
        [hidden]{display:none!important}
        @media(max-width:575px){
            .grup-confirmacio-cap{padding:15px;gap:12px}
            .grup-confirmacio-cap span{font-size:.78rem}
            .grup-confirmacio-main{padding:28px 16px 40px}
            .grup-confirmacio-main h1{font-size:1.6rem}
            .grup-confirmacio-dades{padding:17px}
            .grup-confirmacio-dades dl{grid-template-columns:1fr;gap:4px}
            .grup-confirmacio-dades dd{margin-bottom:12px}
        }
    </style>
    <script defer src="/js1619773569/mostrarConfirmacioInscripcioGrup.js?ver=uc118-gc2-confirmacio-20261116"></script>
</head>
<body class="index" data-group-confirmation-view="<?= $esc($view) ?>">
    <header class="prisma-header">
        <div class="grup-confirmacio-cap">
            <a href="<?= $asset('/') ?>" aria-label="PrisMa · Inici">
                <img src="<?= $asset('/img/logo-prisma-light.png') ?>" alt="PrisMa" width="139" height="46">
            </a>
            <span>Formació permanent del professorat</span>
        </div>
    </header>
    <main id="cnt-inscripcio" class="prisma-container container separacio-peu grup-confirmacio-main" role="main">
        <h1>Confirmació de la inscripció grupal</h1>
        <p class="grup-confirmacio-subtitol">Descompte per a grups i centres escolars</p>
        <p id="group-confirmation-status" class="grup-confirmacio-estat" role="status" aria-live="polite">Consultant la inscripció…</p>
        <div id="group-academic" hidden>
            <section class="grup-confirmacio-dades" aria-labelledby="group-details-heading">
                <h2 id="group-details-heading">Dades de la inscripció</h2>
                <dl>
                    <dt>Curs</dt><dd id="group-course"></dd>
                    <dt>Any</dt><dd id="group-year"></dd>
                    <dt>Edició</dt><dd id="group-edition"></dd>
                    <dt>Participants inscrits</dt><dd id="group-participants"></dd>
                </dl>
            </section>
            <section class="grup-confirmacio-dades" aria-labelledby="group-payment-heading">
                <h2 id="group-payment-heading">Pagament i facturació</h2>
                <p>La inscripció acadèmica del grup està registrada. Aquest justificant no és una factura ni acredita que s'hagi realitzat un pagament.</p>
                <p class="grup-confirmacio-nota">Consulta el correu de confirmació enviat a la persona de contacte per veure les dades del curs, l'import del descompte i les instruccions per efectuar el pagament. La facturació es confirma durant el procés de pagament.</p>
            </section>
        </div>
        <noscript>Cal activar JavaScript per consultar aquesta confirmació.</noscript>
    </main>
    <footer class="prisma-footer">
        <div class="grup-confirmacio-peu">
            <strong>Gràcies per confiar en PrisMa.</strong>
            <p>Associació per al Desenvolupament Infantil i Familiar</p>
            <a href="<?= $asset('/avis-legal') ?>">Avís legal</a> ·
            <a href="<?= $asset('/politica-privacitat') ?>">Privacitat</a> ·
            <a href="<?= $asset('/contacte') ?>">Contacte</a>
        </div>
    </footer>
</body>
</html>
