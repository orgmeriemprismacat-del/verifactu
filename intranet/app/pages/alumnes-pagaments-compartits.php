<?php

declare(strict_types=1);

// Staged UC-006 page. Mount into the authenticated payments menu only when the
// full INTRANET release (session, permissions, CSS/JS, SIF endpoints) is ready.
require_once dirname(__DIR__, 2) . '/app/LegacyInvoiceReadContext.php';
require_once dirname(__DIR__, 2) . '/app/LegacyInvoiceMutationAuthorization.php';
require_once dirname(__DIR__, 2) . '/app/IntranetMutationCsrf.php';

$user = null;
$intranet = null;
try {
    [$user, $intranet] = LegacyInvoiceReadContext::open('/alumnes/pagaments/');
    LegacyInvoiceMutationAuthorization::assertCanEdit(
        $user, $intranet, '/alumnes/pagaments/'
    );
    $csrf = IntranetMutationCsrf::token('shared_receipt');
    $initial = isset($_GET['uuid_factura']) && is_string($_GET['uuid_factura'])
        ? strtolower(trim($_GET['uuid_factura'])) : '';
    if (preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $initial) !== 1) {
        $initial = '';
    }
} catch (Throwable $error) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No tens permís per accedir al cobrament compartit.';
    return;
} finally {
    LegacyInvoiceReadContext::persist($user, $intranet);
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'self'");
?>
<!doctype html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cobrament compartit PACK/GRUP — SIF</title>
    <link rel="stylesheet" href="/css/alumnes-pagaments-compartits.css">
    <script src="/js/alumnes-pagaments-compartits.js" defer></script>
<?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head>
<body>
<main id="shared-receipt-page" data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
    <h1>Cobrament per transferència · PACK/GRUP</h1>
    <p>Consulta una factura emesa del SIF per carregar les factures pendents de la mateixa operació.
       El repartiment es fa <strong>automàticament per ordre d’inscripció</strong> i no per ordre de pagament.
       No es crea cap factura nova en aquest circuit.</p>
    <p class="notice">La pantalla és una vista prèvia; el SIF comprova de nou imports, titularitat
       consignada, relacions i concurrència abans de registrar un cobrament.</p>

    <form id="shared-find-form">
        <label for="shared-seed-invoice">UUID de factura SIF existent</label>
        <div class="inline-fields">
            <input type="text" id="shared-seed-invoice" name="uuid_factura" required maxlength="36"
                   autocomplete="off" spellcheck="false"
                   value="<?= htmlspecialchars($initial, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
            <button type="submit">Consultar factures pendents</button>
        </div>
    </form>

    <form id="shared-register-form" hidden>
        <h2>Rebut confirmat</h2>
        <p id="shared-operation-summary"></p>
        <div class="fields">
            <label>Tipus de rebut
                <select name="external_receipt_type" required>
                    <option value="BANK_REFERENCE">Transferència · referència bancària</option>
                    <option value="PROVIDER_REF">Rebut manual · referència externa</option>
                </select>
            </label>
            <label>Referència real del rebut
                <input name="external_receipt_id" required maxlength="120" autocomplete="off">
            </label>
            <label>Import rebut en euros
                <input name="amount" type="text" inputmode="decimal" required placeholder="80.00" autocomplete="off">
            </label>
            <label>Data i hora del moviment
                <input name="movement_date" type="datetime-local" step="1" required>
            </label>
            <label>Pagador consignat al rebut
                <select name="payer_type" required>
                    <option value="PERSON">Persona</option>
                    <option value="ENTITY">Entitat / empresa</option>
                </select>
            </label>
            <label>Referència interna del pagador
                <input name="payer_ref" required maxlength="120" autocomplete="off">
            </label>
        </div>

        <h2>Factures de la mateixa operació</h2>
        <p>El SIF determina l’import de cada inscripció. Aquí només selecciones quines
           factures originals s’han de considerar per al rebut. Si una factura no rep cap
           import, cal excloure-la de la selecció.</p>
        <div id="shared-invoice-options"></div>
        <button id="shared-suggest" type="button" class="secondary">Proposar factures segons el pendent</button>
        <p id="shared-invoice-hint" class="notice"></p>

        <button type="submit" id="shared-review">Revisar el cobrament</button>
    </form>

    <section id="shared-confirm" hidden aria-labelledby="shared-confirm-title">
        <h2 id="shared-confirm-title">Confirmació del cobrament manual</h2>
        <pre id="shared-confirm-summary"></pre>
        <p>Confirma només si la referència, l’import i el pagador consignat corresponen
           al moviment real. Aquesta confirmació <strong>no certifica el titular del compte bancari</strong>.</p>
        <button type="button" id="shared-submit">Confirmar i registrar al SIF</button>
        <button type="button" id="shared-edit" class="secondary">Modificar</button>
    </section>
    <p id="shared-status" role="status" aria-live="polite"></p>
</main>
</body>
</html>
