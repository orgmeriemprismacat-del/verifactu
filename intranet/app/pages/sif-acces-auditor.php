<?php

declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; connect-src 'self'; img-src 'self'; base-uri 'none'; object-src 'none'; frame-ancestors 'self'; form-action 'self'");
$context = null; $failure = null;
try {
    require_once dirname(__DIR__, 2) . '/app/SifFiscalAuditRuntimeGate.php';
    SifFiscalAuditRuntimeGate::assertGrantsEnabled();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET'); throw new RuntimeException('GET required', 405);
    }
    require_once dirname(__DIR__, 2) . '/app/SifFiscalAuditAccess.php';
    require_once dirname(__DIR__, 2) . '/app/IntranetMutationCsrf.php';
    $context = SifFiscalAuditAccess::open(true);
    $csrf = IntranetMutationCsrf::token(SifFiscalAuditRuntimeGate::GRANT_CSRF_SCOPE);
} catch (Throwable $error) { $failure = $error; }
finally {
    if ($context !== null) {
        try { SifFiscalAuditAccess::persist($context); } catch (Throwable $error) { $failure = $error; }
    }
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
}
if ($failure !== null) {
    [$code, $body] = class_exists(SifFiscalAuditRuntimeGate::class, false)
        ? SifFiscalAuditRuntimeGate::error($failure)
        : [503, ['ok' => false, 'error' => 'Accés temporal no disponible.']];
    http_response_code($code); header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE); return;
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Accessos temporals d’auditoria | Intranet</title><link rel="stylesheet" href="/css/sif-registre-fiscal.css">
<script src="/js/sif-auditor-grants.js" defer></script><?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head><body>
<main id="uc035-grants" class="fiscal-audit" data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
    <nav aria-label="Navegació de facturació"><a href="/sif-registre-fiscal.php">Consulta del registre fiscal</a> · <a href="/sif-registres-aeat.php">Consultes fiscals</a></nav>
    <h1>Accessos temporals d’auditoria</h1>
    <p>Concedeix lectura a un compte existent i a una selecció explícita de factures. L’exportació és un permís separat. Les concessions, revocacions i consultes queden auditades.</p>
    <section class="panel" aria-labelledby="uc035-grant-create-heading"><h2 id="uc035-grant-create-heading">Crear una concessió</h2>
        <form id="uc035-grant-create-form" autocomplete="off">
            <label for="uc035-grant-beneficiary">Usuari exacte del compte auditor</label><input id="uc035-grant-beneficiary" maxlength="120" required autocomplete="off">
            <label for="uc035-grant-invoices">UUID de les factures, un per línia (màxim 100)</label><textarea id="uc035-grant-invoices" rows="5" required spellcheck="false" autocomplete="off"></textarea>
            <div class="filter-grid"><div><label for="uc035-grant-from">Vàlid des de (UTC)</label><input id="uc035-grant-from" type="datetime-local" step="1" required aria-describedby="uc035-grant-time-help"></div>
            <div><label for="uc035-grant-until">Vàlid fins a (UTC, exclusiu)</label><input id="uc035-grant-until" type="datetime-local" step="1" required aria-describedby="uc035-grant-time-help"></div></div>
            <p id="uc035-grant-time-help">Introdueix hora UTC, sense conversió a l’hora local. La durada màxima la comprova el servidor.</p>
            <label class="check-label" for="uc035-grant-export"><input id="uc035-grant-export" type="checkbox"> Autoritzar també l’exportació de consultes</label>
            <label for="uc035-grant-reason">Motiu de la concessió</label><input id="uc035-grant-reason" maxlength="240" required autocomplete="off">
            <button id="uc035-grant-create" type="submit">Crear concessió i mostrar credencial una vegada</button>
        </form>
        <p class="message warning">La credencial només es lliura en la resposta de creació. Si la resposta es perd o es tanca, consulta la llista i revoca la concessió abans de tornar-la a emetre. No es pot recuperar el secret.</p>
    </section>
    <section id="uc035-grant-secret-panel" class="panel" hidden aria-labelledby="uc035-grant-secret-heading"><h2 id="uc035-grant-secret-heading">Credencial d’un sol lliurament</h2>
        <p>Conserva l’identificador i la credencial pel canal autoritzat acordat amb l’auditor. No s’envia cap correu automàtic. Quan tanquis o canviïs de consulta, aquesta credencial s’esborrarà de la pàgina.</p>
        <label for="uc035-grant-created-id">Identificador de concessió</label><input id="uc035-grant-created-id" readonly autocomplete="off">
        <label for="uc035-grant-secret">Credencial</label><input id="uc035-grant-secret" readonly autocomplete="off" spellcheck="false">
        <button id="uc035-grant-secret-close" type="button" class="secondary">Esborrar credencial de la pàgina</button>
    </section>
    <section class="panel" aria-labelledby="uc035-grant-list-heading"><h2 id="uc035-grant-list-heading">Consultar concessions</h2>
        <form id="uc035-grant-list-form"><label for="uc035-grant-filter">Usuari beneficiari exacte (opcional)</label><input id="uc035-grant-filter" maxlength="120" autocomplete="off">
            <label for="uc035-grant-limit">Elements per pàgina</label><select id="uc035-grant-limit"><option>10</option><option selected>25</option><option>50</option><option>100</option></select>
            <button type="submit">Consultar concessions</button></form>
    </section>
    <section id="uc035-grant-revoke-panel" class="panel" hidden><h2>Revocar la concessió seleccionada</h2>
        <p id="uc035-grant-revoke-description"></p><form id="uc035-grant-revoke-form"><label for="uc035-grant-revoke-reason">Motiu de la revocació</label><input id="uc035-grant-revoke-reason" maxlength="240" required autocomplete="off"><button type="submit">Revocar accés temporal</button></form>
    </section>
    <button id="uc035-grant-close" type="button" class="secondary">Tancar resultat / aturar espera</button>
    <p id="uc035-grant-status" role="status" aria-live="polite" aria-atomic="true"></p>
    <div id="uc035-grant-error" class="message error" role="alert" hidden></div>
    <section id="uc035-grant-result" aria-label="Resultat de la gestió d’accessos" tabindex="-1" hidden></section>
    <noscript><p class="message">Cal activar JavaScript per gestionar els accessos temporals.</p></noscript>
</main></body></html>
