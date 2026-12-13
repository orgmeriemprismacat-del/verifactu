<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
require_once dirname(__DIR__, 2) . '/app/Uc001HistoricalDocumentRuntime.php';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('Method not allowed', 405);
    }
    foreach (['js/uc001-historical-documents.js', 'css/uc001-historical-documents.css'] as $asset) {
        if (!is_file(dirname(__DIR__, 2) . '/' . (str_starts_with($asset, 'js/') || str_starts_with($asset, 'css/') ? 'public/' . $asset : $asset)) || filesize(dirname(__DIR__, 2) . '/' . (str_starts_with($asset, 'js/') || str_starts_with($asset, 'css/') ? 'public/' . $asset : $asset)) < 1) {
            throw new RuntimeException('Reader asset unavailable', 503);
        }
    }
    Uc001HistoricalDocumentRuntime::authorize(false);
} catch (Throwable $error) {
    [$status, $response] = Uc001HistoricalDocumentRuntime::error($error);
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Documents de factures històriques · PrisMa</title>
    <link rel="stylesheet" href="/css/uc001-historical-documents.css">
    <script src="/js/uc001-historical-documents.js" defer></script>
<?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head>
<body><main>
    <a href="/alumnes/factura/">← Consulta de factures</a>
    <h1>Documents de factures històriques</h1>
    <p>Consulta i descarrega el PDF conservat de la factura. Aquesta consulta no genera una factura nova.</p>
    <form id="historical-search" method="post" action="/ajax/alumnes/sifDocumentsHistorics.php">
        <label for="historical-number">Número complet de factura</label>
        <div class="search"><input id="historical-number" name="number" maxlength="40" required autocomplete="off" placeholder="Exemple: A2024/000123"><button type="submit">Cerca el document</button></div>
    </form>
    <p id="historical-status" role="status" aria-live="polite"></p>
    <section id="historical-results" aria-label="Documents disponibles"></section>
    <noscript>Cal activar JavaScript per consultar i descarregar els documents.</noscript>
</main></body>
</html>
