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
    require_once dirname(__DIR__, 2) . '/app/SifFiscalAuditRuntimeGate.php';
    SifFiscalAuditRuntimeGate::assertEnabled();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('GET required', 405);
    }
    require_once dirname(__DIR__, 2) . '/app/SifFiscalAuditAccess.php';
    require_once dirname(__DIR__, 2) . '/app/SifFiscalAuditGrantSession.php';
    require_once dirname(__DIR__, 2) . '/app/IntranetMutationCsrf.php';
    // The menu and refreshed identity stay canonical; external roles do not gain global AEAT read.
    $context = SifFiscalAuditAccess::open();
    $bound = SifFiscalAuditGrantSession::hasSelection($context['actor_id']);
    $accessRevision = SifFiscalAuditGrantSession::revision($context['actor_id']);
    $csrf = IntranetMutationCsrf::token(SifFiscalAuditRuntimeGate::CSRF_SCOPE);
} catch (Throwable $error) {
    $failure = $error;
} finally {
    if ($context !== null) {
        try { SifFiscalAuditAccess::persist($context); } catch (Throwable $error) { $failure = $error; }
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
    <script src="/js/sif-fiscal-workspace.js" defer></script>
<?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head>
<body>
<main id="uc035-app" class="fiscal-audit" data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
    <nav aria-label="Navegació de facturació"><a href="/sif-registres-aeat.php">Consultes fiscals</a><?php if ($context['can_manage']): ?> · <a href="/sif-acces-auditor.php">Gestionar accessos temporals</a><?php endif; ?></nav>
    <header>
        <p class="eyebrow">Consulta de només lectura</p>
        <h1>Registre fiscal, cadena i estat AEAT</h1>
        <p>Cerca registres, consulta la història d’una factura i comprova la cadena. L’estat de transport i la resposta individual de l’AEAT es mostren separats.</p>
    </header>
    <section id="uc035-workspace" data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" data-access-revision="<?= htmlspecialchars($accessRevision, ENT_QUOTES, 'UTF-8') ?>" data-can-internal="<?= $context['can_internal'] ? '1' : '0' ?>" data-bound="<?= $bound ? '1' : '0' ?>" aria-label="Consulta fiscal">
        <?php if ($context['can_auditor']): ?>
        <section class="panel" aria-labelledby="uc035-access-heading">
            <h2 id="uc035-access-heading">Connectar un accés temporal d’auditoria</h2>
            <p>La concessió s’ha d’haver emès per al teu compte. La credencial queda només en aquesta sessió i es comproven les factures, la vigència, la revocació i el permís d’exportar en cada consulta.</p>
            <form id="uc035-access-form" autocomplete="off">
                <label for="uc035-access-grant">Identificador de la concessió</label><input id="uc035-access-grant" maxlength="36" required spellcheck="false" autocomplete="off">
                <label for="uc035-access-token">Credencial de la concessió</label><input id="uc035-access-token" type="password" maxlength="43" required spellcheck="false" autocomplete="new-password">
                <button type="submit">Connectar i validar accés</button>
            </form>
            <button id="uc035-access-clear" type="button" class="secondary">Desvincular accés d’aquesta sessió</button>
            <p>Desvincular esborra la credencial d’aquesta sessió; la gestora ha de revocar la concessió per retirar-la a totes les sessions.</p>
            <p id="uc035-access-status" role="status" aria-live="polite"><?= $bound ? 'Hi ha una selecció d’accés temporal. Cal validar-la si l’últim intent no s’ha confirmat; es revalidarà en cada consulta.' : 'No hi ha cap accés temporal vinculat.' ?></p>
        </section>
        <?php endif; ?>
        <nav class="workspace-nav" aria-label="Opcions de consulta fiscal">
            <a href="#uc035-search">Cercar registres</a><a href="#uc035-history">Història de factura</a>
            <a href="#uc035-record">Registre individual</a><a id="uc035-chain-link" href="#uc035-chain"<?= (!$context['can_internal'] || $bound) ? ' hidden' : '' ?>>Cadena global</a>
        </nav>
        <section id="uc035-search" class="panel">
            <h2>Cercar registres fiscals</h2>
            <form id="uc035-search-form">
                <div class="filter-grid">
                    <div><label for="uc035-filter-number">Número de factura exacte</label><input id="uc035-filter-number" maxlength="80" autocomplete="off"></div>
                    <div><label for="uc035-filter-uuid">UUID de factura</label><input id="uc035-filter-uuid" maxlength="36" spellcheck="false" autocomplete="off"></div>
                    <div><label for="uc035-filter-record">ID de registre</label><input id="uc035-filter-record" inputmode="numeric" maxlength="19" autocomplete="off"></div>
                    <div><label for="uc035-filter-state">Estat AEAT del registre</label><select id="uc035-filter-state"><option value="">Tots els estats</option><option>PENDING</option><option>SENT</option><option>ACCEPTED</option><option>ACCEPTED_WITH_ERRORS</option><option>REJECTED</option><option>ERROR</option><option>NO_VERIFACTU</option><option>HISTORICAL</option><option>REVIEW</option><option>UNCERTAIN</option></select></div>
                    <div><label for="uc035-filter-from">Creació des de</label><input id="uc035-filter-from" type="date" aria-describedby="uc035-period-help"></div>
                    <div><label for="uc035-filter-to">Creació fins a</label><input id="uc035-filter-to" type="date" aria-describedby="uc035-period-help"></div>
                    <div><label for="uc035-page-size">Registres per pàgina</label><select id="uc035-page-size"><option>10</option><option selected>25</option><option>50</option><option>100</option></select></div>
                </div>
                <p id="uc035-period-help" class="muted">Període de creació (DATE_CREATED, hora desada), amb tots dos dies inclosos. El filtre usa la data desada, sense convertir el fus horari.</p>
                <button type="submit">Cercar registres</button>
            </form>
        </section>
        <div class="lookup-grid">
            <section id="uc035-history" class="panel"><h2>Història d’una factura</h2>
                <form id="uc035-history-form"><label for="uc035-history-uuid">UUID de factura</label><input id="uc035-history-uuid" maxlength="36" required spellcheck="false" autocomplete="off"><button type="submit">Obrir història</button></form>
            </section>
            <section id="uc035-record" class="panel"><h2>Registre individual</h2>
                <form id="uc035-record-form"><label for="uc035-record-id">ID de registre</label><input id="uc035-record-id" inputmode="numeric" maxlength="19" required autocomplete="off"><button type="submit">Obrir registre</button></form>
            </section>
        </div>
        <section id="uc035-chain" class="panel"<?= (!$context['can_internal'] || $bound) ? ' hidden' : '' ?>><h2>Comprovar tota la cadena global</h2>
            <p>Comprova tots els registres dins una mateixa lectura coherent. El resultat només es mostra quan la comprovació acaba; no modifica els registres ni confirma recepció de l’AEAT.</p>
            <form id="uc035-chain-form"><button type="submit">Comprovar cadena global</button></form>
        </section>
        <div class="workspace-controls"><button id="uc035-workspace-cancel" type="button" class="secondary">Tancar consulta / aturar espera</button></div>
        <p id="uc035-workspace-status" role="status" aria-live="polite" aria-atomic="true"></p>
        <div id="uc035-workspace-error" role="alert" class="message error" hidden></div>
        <section id="uc035-workspace-result" tabindex="-1" aria-label="Resultat de la consulta fiscal" hidden></section>
        <section id="uc035-export-panel" class="panel" hidden><h2>Exportar la consulta seleccionada</h2>
            <p>Descarrega en JSON els camps autoritzats de la pàgina o del detall seleccionat. Les altres pàgines no formen part d’aquesta exportació; les dades es tornen a consultar i l’accés queda registrat.</p>
            <form id="uc035-export-form"><label for="uc035-export-reason">Motiu de l’exportació</label><input id="uc035-export-reason" maxlength="240" required autocomplete="off"><button type="submit">Descarregar JSON autoritzat</button></form>
        </section>
    </section>
    <noscript><p class="message">Cal activar JavaScript per consultar el registre fiscal.</p></noscript>
</main>
</body>
</html>
