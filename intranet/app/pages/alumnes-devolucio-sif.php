<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/RefundRegistrationAccess.php';
require_once dirname(__DIR__, 2) . '/app/RefundRegistrationClient.php';
RefundRegistrationAccess::headers();
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('GET required', 405);
    }
    if ($_GET !== []) throw new RuntimeException('Query parameters unsupported', 422);
    RefundRegistrationAccess::authorize(false);
    new RefundRegistrationClient(); // Validate the fixed environment before offering confirmation.
    $csrf = IntranetMutationCsrf::token(RefundRegistrationAccess::CSRF_SCOPE);
} catch (Throwable $error) {
    [$status, $response] = RefundRegistrationAccess::error($error);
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
  <title>Registrar una devolució · PrisMa</title>
  <link rel="stylesheet" href="/css/refund-registration.css">
  <script src="/js/refund-registration.js" defer></script>
<?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head>
<body>
<main id="refund-registration" data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
  <a class="back-link" href="/factura-tractament.php">← Revisió de factures</a>
  <header>
    <p class="eyebrow">Gestió econòmica · Devolucions</p>
    <h1>Registrar una devolució</h1>
    <p>Registra al SIF un retorn de diners ja executat i acreditat. Revisa les dades de la prova abans de confirmar-ne el registre.</p>
  </header>
  <section class="panel" aria-labelledby="refund-prepare-title">
    <h2 id="refund-prepare-title">1. Preparar el registre</h2>
    <p id="refund-evidence-help">La referència identifica una prova privada ja verificada. Demana-la al responsable de conciliació. Introdueix només referències d’expedient; els documents bancaris es custodien al canal privat.</p>
    <form id="refund-proposal" method="post" action="/ajax/alumnes/sifRefundRegistration.php" autocomplete="off">
      <fieldset>
        <legend>Prova i decisió</legend>
        <label for="refund-evidence">Referència de la prova verificada</label>
        <input id="refund-evidence" name="evidence_id" pattern="[a-f0-9]{64}" minlength="64" maxlength="64" required spellcheck="false" autocapitalize="off" aria-describedby="refund-evidence-help">
        <div class="form-grid">
          <div><label for="refund-reason-code">Codi del motiu</label><input id="refund-reason-code" name="reason_code" pattern="[A-Z][A-Z0-9_]{1,63}" maxlength="64" required spellcheck="false" aria-describedby="refund-reason-code-help"><small id="refund-reason-code-help">Codi de l’expedient amb majúscules, números i guions baixos.</small></div>
          <div><label for="refund-decision">Referència de la decisió</label><input id="refund-decision" name="decision_ref" maxlength="120" required spellcheck="false" aria-describedby="refund-decision-help"><small id="refund-decision-help">Referència del procés que autoritza el retorn.</small></div>
        </div>
        <label for="refund-reason">Motiu del registre</label>
        <input id="refund-reason" name="reason" maxlength="500" required>
      </fieldset>
      <button id="refund-preview-button" type="submit">Previsualitzar la devolució</button>
    </form>
  </section>
  <p id="refund-status" class="status" role="status" aria-live="polite" aria-atomic="true" tabindex="-1"></p>
  <section id="refund-preview" class="panel" hidden aria-labelledby="refund-preview-title">
    <h2 id="refund-preview-title">2. Revisar i confirmar</h2>
    <div id="refund-summary"></div>
    <div class="table-scroll"><table id="refund-allocations"><caption>Distribució acreditada del retorn</caption><thead><tr><th scope="col">Factura</th><th scope="col">Inscripció</th><th scope="col">Import</th><th scope="col">Saldo consumit</th></tr></thead><tbody></tbody></table></div>
    <div id="refund-confirmation">
      <label class="check"><input id="refund-ack" type="checkbox">He revisat el titular, la destinació acreditada, l’import, el motiu i tots els trams mostrats.</label>
      <button id="refund-confirm" type="button" disabled>Confirmar el registre de la devolució</button>
    </div>
    <section id="refund-notification" hidden aria-labelledby="refund-notice-title"><h3 id="refund-notice-title">Comunicació</h3><p id="refund-notice-status"></p><button id="refund-queue-notice" type="button">Preparar o reintentar la notificació</button></section>
  </section>
  <section class="panel" aria-labelledby="refund-recovery-title">
    <h2 id="refund-recovery-title">Consultar o recuperar el resultat</h2>
    <p id="refund-recovery-help">Si es perd la resposta, conserva la referència original i consulta-la abans de repetir la confirmació. La consulta recupera el mateix registre.</p>
    <form id="refund-recovery" method="post" action="/ajax/alumnes/sifRefundRegistration.php" autocomplete="off">
      <label for="refund-case">Referència del cas</label>
      <input id="refund-case" pattern="[a-f0-9]{64}" minlength="64" maxlength="64" required spellcheck="false" autocapitalize="off" aria-describedby="refund-recovery-help">
      <button type="submit">Consultar estat</button>
    </form>
  </section>
  <footer><p>La confirmació registra el moviment econòmic. El tractament fiscal i la baixa o el canvi acadèmic, quan pertoquen, es completen en el seu expedient. La notificació mostra el seu estat de cua i d’enviament.</p></footer>
  <noscript>Cal JavaScript per previsualitzar, confirmar i consultar el registre de devolució.</noscript>
</main>
</body>
</html>
