<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$level = ob_get_level();
header('Cache-Control: private, no-store, max-age=0');
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
    }
    require_once $root.'/IntranetSectionAccess.php';
    require_once $root.'/IntranetMutationCsrf.php';
    require_once $root.'/IntranetDevHome.php';
    require_once $root.'/IntranetDevAccess.php';
    require_once $root.'/inc/comprovarSessio.php';
    $route = '/facturacio/analitzador-tpv/';
    $user = IntranetSectionAccess::authorize((bool)($configOk ?? false), $route);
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
            <p>Selecciona el CSV d'operacions exportat de Redsys per identificar els moviments i les coincidències a GESTIÓ històrica.</p>
            <form id="tpv-form" method="post" enctype="multipart/form-data">
                <div class="tpv-field">
                    <label for="tpv-csv">Fitxer CSV Redsys</label>
                    <input class="form-control" id="tpv-csv" name="csv" type="file" accept=".csv,text/csv" required aria-describedby="tpv-file-help">
                    <small id="tpv-file-help">Màxim 5.000 registres per consulta històrica.</small>
                </div>
                <button class="btn btn-primary" type="submit">Analitzar fitxer</button>
            </form>
            <p id="tpv-message" role="status" aria-live="polite"></p>
        </div>
    </section>
    <div class="tpv-notice">
        <strong>Mode de treball</strong>
        <span>L'anàlisi és de consulta. La conciliació amb SIF, quan estigui habilitada, no crea cobraments ni factures.</span>
    </div>
    <section id="tpv-results" class="card card-blau tpv-card" hidden aria-labelledby="tpv-results-title">
        <header class="card-header">
            <h2 id="tpv-results-title" class="title">Resultats de l’anàlisi</h2>
        </header>
        <div class="card-body">
            <div id="tpv-counts" class="tpv-summary" role="status"></div>
            <div id="tpv-legacy-counts" class="tpv-legacy-summary" role="status"></div>
            <div class="tpv-filters">
                <div class="tpv-field">
                    <label for="tpv-filter">Estat SIF / lectura</label>
                    <select id="tpv-filter" class="form-select">
                        <option value="">Tots</option><option value="PARSED">Llegits</option><option value="REVIEW">Per revisar</option><option value="IGNORED">Ignorats</option><option value="MATCHED">Conciliats</option><option value="PENDING">Pendents</option><option value="CONFLICT">Discrepàncies</option><option value="MISSING_SOURCE">Origen no localitzat</option>
                    </select>
                </div>
                <div class="tpv-field">
                    <label for="tpv-legacy-filter">GESTIÓ històrica</label>
                    <select id="tpv-legacy-filter" class="form-select">
                        <option value="">Tots</option><option value="ORDER_CANDIDATE">Coincidència per comanda</option><option value="HOLDER_CANDIDATE">Possible coincidència per titular</option><option value="AMOUNT_CONFLICT">Import discrepant</option><option value="AMBIGUOUS">Diverses coincidències</option><option value="NOT_FOUND">No localitzat</option><option value="NOT_CHECKED">No consultat</option>
                    </select>
                </div>
            </div>
            <div class="table-responsive tpv-table-wrap" tabindex="0" role="region" aria-label="Moviments del TPV">
                <table class="table table-striped table-hover tpv-table">
                    <caption class="visually-hidden">Moviments analitzats del fitxer CSV</caption>
                    <thead><tr>
                        <th scope="col">Registre</th><th scope="col">Data i hora</th><th scope="col">Comanda</th><th scope="col">Tipus</th><th scope="col">Titular</th><th scope="col">Concepte</th><th scope="col">Import EUR</th><th scope="col">Estat SIF / lectura</th><th scope="col">GESTIÓ històrica</th><th scope="col">Motius</th><th scope="col">Acció</th>
                    </tr></thead>
                    <tbody id="tpv-rows"></tbody>
                </table>
            </div>
            <div class="tpv-pagination">
                <button id="tpv-prev" class="btn btn-outline-secondary" type="button" disabled>Anterior</button>
                <span id="tpv-page" role="status"></span>
                <button id="tpv-next" class="btn btn-outline-secondary" type="button" disabled>Següent</button>
            </div>
            <div class="tpv-reconcile-area">
                <button id="tpv-reconcile" type="button" class="btn btn-primary" disabled>Conciliar amb SIF</button>
                <p id="tpv-reconcile-info" role="status" aria-live="polite"></p>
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
    $code = (int) $e->getCode();
    http_response_code(in_array($code, [401,403,405], true) ? $code : 503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No s’ha pogut carregar l’apartat.';
}
