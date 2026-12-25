<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$level = ob_get_level();
$sectionPhase = 'DEPENDENCIES';
header('Cache-Control: private, no-store, max-age=0');
try {
    require_once $root.'/IntranetSectionLoadDiagnostic.php';
    $sectionPhase = 'METHOD';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
    }
    $sectionPhase = 'DEPENDENCIES';
    require_once $root.'/IntranetSectionAccess.php';
    require_once $root.'/IntranetMutationCsrf.php';
    require_once $root.'/IntranetDevHome.php';
    require_once $root.'/IntranetDevAccess.php';
    $sectionPhase = 'SESSION';
    require $root.'/inc/comprovarSessio.php';
    if (($configOk ?? false) !== true) throw new RuntimeException('INTRANET_SESSION_REVALIDATION',
        ($intraSessionFailureStatus ?? 503) === 401 ? 401 : 503);
    $sectionPhase = 'ACL';
    $route = '/facturacio/analitzador-tpv/';
    $user = IntranetSectionAccess::authorize((bool)($configOk ?? false), $route);
    $sectionPhase = 'RENDER';
    $csrf = IntranetMutationCsrf::token('analitzador_tpv');
    $logoutCsrf = $_SESSION['dev_csrf'] ?? null;
    if (!is_string($logoutCsrf) || $logoutCsrf === '') {
        throw new RuntimeException('Sessió DEV incompleta', 401);
    }
    $_SESSION['dev_seen_at'] = time();
    $e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ob_start();
?>
<section id="tpv-main" data-csrf="<?= $e($csrf) ?>" class="tpv-workspace">
    <section class="tpv-card" aria-labelledby="tpv-import-title">
        <header class="tpv-heading">
            <h2 id="tpv-import-title">Importar fitxer TPV de Redsys</h2>
        </header>
        <div class="tpv-body">
            <p class="tpv-intro">Comprova si els cobraments i les devolucions de Redsys ja estan registrats. Si falta un cobrament, revisa’l i gestiona’l des de <a href="/facturacio/factures/crear-factura-manual/">Crear factura manual</a>. L’anàlisi no registra cobraments ni factures.</p>
            <form id="tpv-form" method="post" enctype="multipart/form-data">
                <div class="tpv-field">
                    <label for="tpv-csv">Fitxer CSV de Redsys</label>
                    <input class="form-control" id="tpv-csv" name="csv" type="file" accept=".csv,text/csv" required aria-describedby="tpv-file-help">
                    <small id="tpv-file-help">Fins a 5.000 operacions per consulta.</small>
                </div>
                <button class="btn btn-primary" type="submit">Analitzar fitxer</button>
            </form>
            <p id="tpv-message" role="status" aria-live="polite"></p>
            <details id="tpv-diagnostic" hidden><summary>Detalls tècnics de la consulta</summary><p id="tpv-diagnostic-text"></p></details>
        </div>
    </section>
    <section id="tpv-results" class="tpv-card" hidden aria-labelledby="tpv-results-title">
        <header class="tpv-heading">
            <h2 id="tpv-results-title">Resultats de l’anàlisi</h2>
        </header>
        <div class="tpv-body">
            <p class="tpv-intro">Selecciona un resultat per filtrar les operacions. Les operacions no comprovades no es consideren pendents de registrar.</p>
            <div id="tpv-counts" class="tpv-summary" role="group" aria-label="Filtrar pel resultat de l’anàlisi"></div>
            <div class="tpv-filters">
                <div class="tpv-field">
                    <label for="tpv-search">Cercar operacions</label>
                    <input id="tpv-search" type="search" class="form-control" autocomplete="off" placeholder="Comanda, DNI/NIE o concepte">
                </div>
                <button id="tpv-reset" type="button" class="btn btn-outline-secondary">Netejar filtres</button>
            </div>
            <p id="tpv-invoice-hint" class="tpv-muted" role="status"></p>
            <div id="tpv-table-wrap" class="ps tpv-table-wrap" tabindex="0" role="region" aria-label="Moviments del TPV">
                <table class="tpv-table">
                    <caption class="tpv-sr-only">Moviments analitzats del fitxer CSV</caption>
                    <colgroup>
                        <col class="tpv-col-date"><col class="tpv-col-order"><col class="tpv-col-type">
                        <col class="tpv-col-concept"><col class="tpv-col-amount"><col class="tpv-col-result"><col class="tpv-col-action">
                    </colgroup>
                    <thead><tr>
                        <th scope="col">Data i hora</th><th scope="col">Comanda</th><th scope="col">Tipus</th><th scope="col">Titular i concepte</th><th scope="col">Import</th><th scope="col">Resultat</th><th scope="col">Accions</th>
                    </tr></thead>
                    <tbody id="tpv-rows"></tbody>
                </table>
            </div>
            <div class="tpv-pagination">
                <label for="tpv-page-size">Registres per pàgina</label>
                <select id="tpv-page-size" class="form-select"><option value="25" selected>25</option><option value="50">50</option><option value="100">100</option></select>
                <button id="tpv-prev" class="btn btn-outline-secondary" type="button" disabled>Anterior</button>
                <span id="tpv-page" role="status"></span>
                <button id="tpv-next" class="btn btn-outline-secondary" type="button" disabled>Següent</button>
            </div>
        </div>
    </section>
    <dialog id="tpv-detail-dialog" class="tpv-detail-dialog" aria-labelledby="tpv-detail-title">
        <header class="tpv-dialog-heading">
            <h2 id="tpv-detail-title">Detalls de l’operació</h2>
            <button type="button" id="tpv-detail-close" class="tpv-icon-action" aria-label="Tancar detalls" title="Tancar detalls">×</button>
        </header>
        <div id="tpv-detail-body" class="tpv-dialog-body"></div>
    </dialog>
    <dialog id="tpv-incident-dialog" class="tpv-detail-dialog" aria-labelledby="tpv-incident-title">
        <header class="tpv-dialog-heading">
            <h2 id="tpv-incident-title">Comunicar incidència</h2>
            <button type="button" id="tpv-incident-close" class="tpv-icon-action" aria-label="Tancar incidència" title="Tancar incidència">×</button>
        </header>
        <div class="tpv-dialog-body">
            <p>Revisa el moviment i afegeix les observacions que calgui. A DEV el correu s’envia a la bústia de proves configurada per a Suport Informàtic.</p>
            <div id="tpv-incident-summary" class="tpv-incident-summary"></div>
            <form id="tpv-incident-form">
                <label for="tpv-incident-notes">Observacions (opcional)</label>
                <textarea id="tpv-incident-notes" class="form-control" rows="4" maxlength="2000" placeholder="Què cal revisar?"></textarea>
                <p id="tpv-incident-status" role="status" aria-live="polite"></p>
                <div class="tpv-incident-footer">
                    <button id="tpv-incident-submit" class="btn btn-primary" type="submit">Enviar incidència</button>
                </div>
            </form>
        </div>
    </dialog>
</section>
<?php
    $content = (string) ob_get_clean();
    $reader = new ConnexioIntranet();
    try {
        $reader->connectarBD();
        $shell = IntranetDevHome::render(
            $reader, $user, '',
            '<input type="hidden" name="csrf" value="' . $e($logoutCsrf) . '">',
            null, ['route'=>$route, 'content'=>$content]
        );
    } finally {
        $reader->desconectarBD();
    }
    IntranetDevAccess::renderTpvAnalyzerPortal($shell);
} catch (Throwable $e) {
    while (ob_get_level() > $level) ob_end_clean();
    if (class_exists(IntranetSectionLoadDiagnostic::class, false)) {
        IntranetSectionLoadDiagnostic::respond(IntranetSectionLoadDiagnostic::describe(
            __FILE__, $sectionPhase, $e, $intraSessionFailureStatus ?? null,
            $intraSessionStage ?? null, $intraSessionError ?? null));
    }
    $code = (int) $e->getCode();
    http_response_code(in_array($code, [401,403,405], true) ? $code : 503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No s’ha pogut carregar l’apartat.';
}
