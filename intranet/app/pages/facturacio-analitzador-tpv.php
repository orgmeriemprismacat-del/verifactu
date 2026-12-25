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
    <section class="card card-blau tpv-card" aria-labelledby="tpv-import-title">
        <header class="card-header">
            <h2 id="tpv-import-title" class="title">Importar fitxer TPV de Redsys</h2>
        </header>
        <div class="card-body">
            <p>Importa el CSV de Redsys per detectar cobraments i devolucions que no consten al SIF ni a GESTIÓ històrica, o que presenten discrepàncies. Els cobraments pendents de registrar es gestionen després des de <a href="/facturacio/factures/crear-factura-manual/">Crear factura manual</a>, prèvia comprovació. L’analitzador no registra cap moviment.</p>
            <form id="tpv-form" method="post" enctype="multipart/form-data">
                <div class="tpv-field">
                    <label for="tpv-csv">Fitxer CSV Redsys</label>
                    <input class="form-control" id="tpv-csv" name="csv" type="file" accept=".csv,text/csv" required aria-describedby="tpv-file-help">
                    <small id="tpv-file-help">Màxim 5.000 registres per consulta.</small>
                </div>
                <button class="btn btn-primary" type="submit">Analitzar fitxer</button>
            </form>
            <p id="tpv-message" role="status" aria-live="polite"></p>
        </div>
    </section>
    <section id="tpv-results" class="card card-blau tpv-card" hidden aria-labelledby="tpv-results-title">
        <header class="card-header">
            <h2 id="tpv-results-title" class="title">Resultats de l’anàlisi</h2>
        </header>
        <div class="card-body">
            <p class="tpv-summary-label">Resultat de l’anàlisi · recomptes del fitxer</p>
            <div id="tpv-counts" class="tpv-summary" aria-label="Filtrar pel resultat de l’anàlisi"></div>
            <p class="tpv-summary-label">GESTIÓ històrica · recomptes del fitxer</p>
            <div id="tpv-legacy-counts" class="tpv-summary" aria-label="Filtrar per estat històric"></div>
            <div class="tpv-review-actions">
                <button id="tpv-review" type="button" class="btn btn-outline-primary" aria-pressed="false">Incidències per revisar</button>
                <button id="tpv-reset" type="button" class="btn btn-outline-secondary">Netejar filtres</button>
            </div>
            <div class="tpv-filters">
                <div class="tpv-field">
                    <label for="tpv-search">Cercar comanda, DNI/NIE o concepte</label>
                    <input id="tpv-search" type="search" class="form-control" autocomplete="off" placeholder="Comanda, titular o concepte">
                </div>
                <div class="tpv-field">
                    <label for="tpv-filter">Resultat de l’anàlisi</label>
                    <select id="tpv-filter" class="form-select">
                        <option value="">Tots</option><option value="MATCHED">Correctes al SIF</option><option value="HISTORICAL">Històrics</option><option value="MISSING_SOURCE">No registrats</option><option value="PENDING">Pendents</option><option value="CONFLICT">Discrepàncies</option><option value="DUPLICATE">Duplicats</option><option value="SIF_UNAVAILABLE">SIF no consultat</option><option value="INCOMPLETE">Consulta incompleta</option><option value="REVIEW">Per revisar</option><option value="IGNORED">Ignorats</option>
                    </select>
                </div>
                <div class="tpv-field">
                    <label for="tpv-legacy-filter">GESTIÓ històrica</label>
                    <select id="tpv-legacy-filter" class="form-select">
                        <option value="">Tots</option><option value="ORDER_CANDIDATE">Coincidència per comanda</option><option value="HOLDER_CANDIDATE">Possible coincidència per titular</option><option value="AMOUNT_CONFLICT">Import discrepant</option><option value="AMBIGUOUS">Diverses coincidències</option><option value="NOT_FOUND">No localitzat</option><option value="NOT_CHECKED">No consultat</option>
                    </select>
                </div>
            </div>
            <div id="tpv-table-wrap" class="ps tpv-table-wrap" tabindex="0" role="region" aria-label="Moviments del TPV">
                <table class="table table-striped table-hover tpv-table">
                    <caption class="visually-hidden">Moviments analitzats del fitxer CSV</caption>
                    <colgroup>
                        <col class="tpv-col-record"><col class="tpv-col-date"><col class="tpv-col-order"><col class="tpv-col-type">
                        <col class="tpv-col-holder"><col class="tpv-col-concept"><col class="tpv-col-amount"><col class="tpv-col-result">
                        <col class="tpv-col-sif"><col class="tpv-col-history"><col class="tpv-col-reason"><col class="tpv-col-action">
                    </colgroup>
                    <thead><tr>
                        <th scope="col">Registre</th><th scope="col">Data i hora</th><th scope="col">Comanda</th><th scope="col">Tipus</th><th scope="col">Titular</th><th scope="col">Concepte</th><th scope="col">Import EUR</th><th scope="col">Resultat</th><th scope="col">SIF</th><th scope="col">GESTIÓ històrica</th><th scope="col">Motius</th><th scope="col">Acció</th>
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
