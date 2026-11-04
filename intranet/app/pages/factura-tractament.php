<?php
declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
require_once dirname(__DIR__, 2) . '/app/InvoiceTreatmentReviewRuntime.php';
$workflow = ['enabled' => false, 'csrf' => ''];
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('Method not allowed', 405);
    }
    // UUID and all facts stay out of navigation URLs, browser history and logs.
    if ($_GET !== []) throw new InvalidArgumentException('Query parameters not accepted', 422);
    foreach (['js/invoice-treatment-review.js', 'css/invoice-treatment-review.css', 'js/invoice-treatment-workflow.js'] as $asset) {
        if (!is_file(dirname(__DIR__, 2) . '/' . (str_starts_with($asset, 'js/') || str_starts_with($asset, 'css/') ? 'public/' . $asset : 'app/' . $asset)) || filesize(dirname(__DIR__, 2) . '/' . (str_starts_with($asset, 'js/') || str_starts_with($asset, 'css/') ? 'public/' . $asset : 'app/' . $asset)) < 1)
            throw new RuntimeException('Review asset unavailable', 503);
    }
    $identity = InvoiceTreatmentReviewRuntime::authorize(false);
    if (getenv('SIF_UC074_WORKFLOW_UI_ENABLED') === '1') {
        foreach (['InvoiceFiscalCaseAccess.php', 'js/invoice-fiscal-case.js'] as $asset) {
            if (!is_file(dirname(__DIR__, 2) . '/' . (str_starts_with($asset, 'js/') || str_starts_with($asset, 'css/') ? 'public/' . $asset : 'app/' . $asset)) || filesize(dirname(__DIR__, 2) . '/' . (str_starts_with($asset, 'js/') || str_starts_with($asset, 'css/') ? 'public/' . $asset : 'app/' . $asset)) < 1) {
                throw new RuntimeException('Fiscal workflow dependency unavailable', 503);
            }
        }
        require_once dirname(__DIR__, 2) . '/app/InvoiceFiscalCaseAccess.php';
        $workflow = InvoiceFiscalCaseAccess::bootstrap($identity);
    }
    $uc076Entry = getenv('SIF_UC076_INTRANET_ENABLED') === '1';
    $uc076Csrf = '';
    if ($uc076Entry) {
        foreach (['IntranetMutationCsrf.php', 'js/uc076-invoice-selection.js'] as $file) {
            if (!is_file(dirname(__DIR__, 2) . '/' . (str_starts_with($file, 'js/') || str_starts_with($file, 'css/') ? 'public/' . $file : 'app/' . $file))) throw new RuntimeException('UC076 entry dependency unavailable', 503);
        }
        require_once dirname(__DIR__, 2) . '/app/IntranetMutationCsrf.php';
        $uc076Csrf = IntranetMutationCsrf::token('uc076_entry');
    }
} catch (Throwable $error) {
    [$status, $result] = InvoiceTreatmentReviewRuntime::error($error);
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Revisar tractament de la factura · PrisMa</title>
    <link rel="stylesheet" href="/intranet-dev/css/invoice-treatment-review.css?v=8">
    <script src="/intranet-dev/js/invoice-treatment-review.js?v=10" defer></script>
    <script src="/intranet-dev/js/invoice-treatment-workflow.js?v=3" defer></script>
<?php if ($workflow['enabled']): ?>
    <meta name="uc074-workflow-enabled" content="1">
    <meta name="uc074-workflow-csrf" content="<?= htmlspecialchars($workflow['csrf'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
    <meta name="uc074-workflow-endpoint" content="/intranet-dev/ajax/alumnes/sifCasFiscal.php">
    <script src="/intranet-dev/js/invoice-fiscal-case.js?v=3" defer></script>
<?php endif; ?>
<?php if ($uc076Entry): ?>    <script src="/intranet-dev/js/uc076-invoice-selection.js?v=1" defer></script>
<?php endif; ?>
</head>
<body><main id="invoice-treatment-review" class="invoice-treatment-review" data-uc076-entry-csrf="<?= htmlspecialchars($uc076Csrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
    <a href="/intranet-dev/alumnes/factura/">← Consulta de factures</a>
<?php if (getenv('SIF_CREDIT_CREATION_UI_ENABLED') === '1'): ?><p><a href="/intranet-dev/saldos-crear.php">Crear saldo i revisar saldos antics</a></p><?php endif; ?>
    <h1>Revisar tractament de la factura</h1>
    <p>Consulta la factura i prepara els fets que cal revisar. La factura emesa es conserva sense modificacions.</p>
    <form id="treatment-search" action="/intranet-dev/ajax/alumnes/sifTractamentFactura.php" method="post" autocomplete="off">
        <label for="treatment-criterion">Cerca per</label>
        <select id="treatment-criterion">
            <option value="num_visible">Número complet de factura</option>
            <option value="uuid_factura">UUID de factura SIF</option>
        </select>
        <label id="treatment-identifier-label" for="treatment-uuid">Número de factura</label>
        <input id="treatment-uuid" name="num_visible" type="text" maxlength="40" required spellcheck="false" aria-describedby="treatment-search-help">
        <p id="treatment-search-help">Introdueix el número complet, amb la sèrie, l’any i els zeros que hi consten. També pots consultar per UUID.</p>
        <button type="submit">Consultar factura</button>
    </form>
    <p id="treatment-status" role="status" aria-live="polite"></p>
    <section id="treatment-result" aria-label="Revisió de la factura"></section>
    <noscript>Cal activar JavaScript per fer aquesta consulta.</noscript>
</main></body>
</html>
