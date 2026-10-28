<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; connect-src 'self'; img-src 'self'; base-uri 'none'; object-src 'none'; frame-ancestors 'self'; form-action 'self'");
$context = null;
$failure = null;
try {
    require_once __DIR__ . '/SifFiscalAuditRuntimeGate.php';
    SifFiscalAuditRuntimeGate::assertEnabled();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('GET required', 405);
    }
    require_once __DIR__ . '/SifAeatAccess.php';
    require_once __DIR__ . '/IntranetMutationCsrf.php';
    // This subview inherits the existing /sif-registres-aeat.php menu/read grant.
    $context = SifAeatAccess::open();
    $csrf = IntranetMutationCsrf::token(SifFiscalAuditRuntimeGate::CSRF_SCOPE);
} catch (Throwable $error) {
    $failure = $error;
} finally {
    if ($context !== null) {
        try { SifAeatAccess::persist($context); } catch (Throwable $error) { $failure = $error; }
    }
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
}
if ($failure !== null) {
    [$status, $response] = class_exists(SifFiscalAuditRuntimeGate::class, false)
        ? SifFiscalAuditRuntimeGate::error($failure)
        : [503, ['ok' => false, 'error_code' => 'UC035_READ_UNAVAILABLE', 'error' => 'Consulta fiscal no disponible.']];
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
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Consulta del registre fiscal | Intranet</title>
    <link rel="stylesheet" href="/css/sif-registre-fiscal.css">
    <script src="/js/sif-registre-fiscal.js" defer></script>
</head>
<body>
<main id="uc035-app" class="fiscal-audit" data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
    <nav aria-label="Navegació de facturació"><a href="/sif-registres-aeat.php">Registres AEAT</a></nav>
    <header>
        <p class="eyebrow">Consulta de només lectura</p>
        <h1>Registre fiscal, cadena i estat AEAT</h1>
        <p>Consulta tots els registres d’una factura i distingeix l’estat de la cua de la resposta de l’AEAT.</p>
    </header>
    <form id="uc035-query-form" class="query-form">
        <div class="query-field">
            <label for="uc035-invoice-uuid">UUID de la factura</label>
            <input id="uc035-invoice-uuid" name="uuid_factura" type="text" maxlength="36" required
                spellcheck="false" autocomplete="off" autocapitalize="off" aria-describedby="uc035-query-help">
            <small id="uc035-query-help">Copia l’UUID complet de la factura que vols consultar.</small>
        </div>
        <button type="submit">Consultar</button>
        <button id="uc035-clear" type="button" class="secondary">Tancar consulta</button>
    </form>
    <p id="uc035-status" role="status" aria-live="polite"></p>
    <div id="uc035-error" role="alert" class="message error" hidden></div>
    <section id="uc035-result" aria-label="Resultat de la consulta" hidden></section>
    <noscript><p class="message">Cal activar JavaScript per consultar el registre fiscal.</p></noscript>
</main>
</body>
</html>
