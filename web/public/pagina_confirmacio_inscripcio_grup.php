<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');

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
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
$token = null;
if ($method === 'POST') {
    $origins = [PrismaPayUrls::base()];
    try { $origins[] = PrismaPayUrls::webBase(); } catch (Throwable) {
        // There is no configured independent WEB TEST origin.
    }
    if (!in_array((string) ($_SERVER['HTTP_ORIGIN'] ?? ''), $origins, true)) $reject(403);
    if (!in_array($requestPath, [$route, rtrim($route, '/')], true)
        || !is_string($_POST['confirmationToken'] ?? null)) $reject();
    $token = $_POST['confirmationToken'];
} elseif ($method === 'GET' || $method === 'HEAD') {
    // Capture old raw-path links before emitting HTML or loading any asset.
    if (is_string($requestPath) && str_starts_with($requestPath, $route)
        && $requestPath !== $route) {
        $token = rawurldecode(substr($requestPath, strlen($route)));
        if (!GroupEnrollmentConfirmation::validEnvelope($token) && str_ends_with($token, '/')) {
            $token = substr($token, 0, -1);
        }
    } elseif (!in_array($requestPath, [$route, rtrim($route, '/')], true)) $reject();
} else {
    header('Allow: GET, HEAD, POST');
    $reject(405);
}
if ($token !== null) {
    if (!GroupEnrollmentConfirmation::validEnvelope($token)) $reject();
    $view = bin2hex(random_bytes(8));
    $cookie = 'pay_access_' . substr(hash('sha256', $endpoint), 0, 16) . '_' . $view;
    if (!setcookie($cookie, $token, [
        'path' => $endpoint, 'secure' => true, 'httponly' => true, 'samesite' => 'Strict',
    ])) $reject();
    header('Location: ' . $route . '?view=' . $view, true, 303);
    exit;
}
if (!is_string($_GET['view'] ?? null) || preg_match('/^[a-f0-9]{16}$/D', $_GET['view']) !== 1) $reject();
$cleanQuery = 'view=' . $_GET['view'];
if (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY) !== $cleanQuery) {
    header('Location: ' . $route . '?' . $cleanQuery, true, 303);
    exit;
}
?>
<!doctype html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <title>Confirmació de la inscripció del grup · PrisMa</title>
    <style>body{font:1.1rem/1.6 system-ui,sans-serif;max-width:48rem;margin:3rem auto;padding:0 1.25rem;color:#263238}h1{line-height:1.2}dt{font-weight:600}dd{margin:0 0 .7rem}#group-academic[hidden]{display:none}</style>
    <script defer src="/js1619773569/mostrarConfirmacioInscripcioGrup.js?ver=1"></script>
</head>
<body>
<main>
    <h1>Confirmació de la inscripció del grup</h1>
    <p id="group-confirmation-status" role="status">Consultant la inscripció…</p>
    <dl id="group-academic" hidden>
        <dt>Curs</dt><dd id="group-course"></dd>
        <dt>Any</dt><dd id="group-year"></dd>
        <dt>Edició</dt><dd id="group-edition"></dd>
        <dt>Inscripcions del grup</dt><dd id="group-participants"></dd>
    </dl>
    <noscript>Cal activar JavaScript per consultar aquesta confirmació.</noscript>
</main>
</body>
</html>
