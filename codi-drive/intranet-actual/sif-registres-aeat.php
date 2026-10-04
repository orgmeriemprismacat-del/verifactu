<?php
include("inc/comprovarSessio.php");

if (!$configOk) {
    ?>
    <script>window.location.href = "/"</script>
    <?php
    return;
}

$aeatReadRoles = array_values(array_filter(array_map(
    static fn ($role) => strtoupper(trim((string) $role)),
    explode(',', getenv('SIF_AEAT_READ_ROLES') ?: '')
)));
$sessionUser = null;
$sessionRoles = [];
if (isset($_SESSION['usuari']) && is_string($_SESSION['usuari'])) {
    $sessionUser = @unserialize($_SESSION['usuari'], ['allowed_classes' => true]);
    if (is_object($sessionUser) && method_exists($sessionUser, 'getRols')) {
        $sessionRoles = array_values(array_filter(array_map(
            static fn ($role) => strtoupper(trim((string) $role)),
            (array) $sessionUser->getRols()
        )));
    }
}
if ($aeatReadRoles === [] || array_intersect($sessionRoles, $aeatReadRoles) === []) {
    http_response_code(403);
    ?>
    <!doctype html>
    <html lang="ca">
    <head><meta charset="utf-8"><title>Accés denegat</title></head>
    <body><p>Accés AEAT no autoritzat.</p></body>
    </html>
    <?php
    return;
}

if (!isset($_SESSION['sif_aeat_csrf']) || !is_string($_SESSION['sif_aeat_csrf'])) {
    $_SESSION['sif_aeat_csrf'] = bin2hex(random_bytes(32));
}
$csrf = htmlspecialchars($_SESSION['sif_aeat_csrf'], ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Registres AEAT | Intranet</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="/css/general.min.css?ver=1.0">
    <link rel="stylesheet" href="/css/general_v5.min.css?ver=1.0">
    <link rel="stylesheet" href="/css/sif-registres-aeat.css?ver=1.0">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"
            integrity="sha512-v2CJ7UaYy4JwqLDIrZUI/4hqeoQieOmAZNXBeQyjo21dadnwR+8ZaIJVT8EE2iyI61OV8e6M8PP2/4hpQINQ/g=="
            crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
            integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz"
            crossorigin="anonymous"></script>
</head>
<body>
<div class="contingut">
    <div class="sidebar h-100 position-fixed bg-white"></div>
    <main class="mainpanel h-100 position-relative float-end ps" data-csrf="<?= $csrf ?>">
        <div class="p-3">
            <nav class="breadcrump d-flex align-items-center pb-2 border-bottom" aria-label="breadcrumb">
                <button type="button"
                        class="btn-menu d-flex text-white border-0 bg-pris align-items-center justify-content-center me-3 rounded-circle"
                        aria-label="Obre/tanca el menú">
                    <i class="material-icons">more_vert</i>
                </button>
                <i class="material-icons me-3">receipt_long</i>
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item">Facturació</li>
                    <li class="breadcrumb-item fw-bold">Registres AEAT</li>
                </ol>
            </nav>
        </div>

        <div id="sif-aeat-app" class="px-3 pb-4">
            <div id="sif-aeat-alert" class="alert d-none" role="alert"></div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h1 class="h4 mb-1">Control de remissió AEAT</h1>
                    <p class="text-muted mb-0">Cua fiscal, resultat del registre, intents i incidències.</p>
                </div>
                <div class="d-flex gap-2">
                    <a href="/sif-verifactu.php" class="btn btn-outline-secondary btn-sm">
                        <i class="material-icons me-1" aria-hidden="true">security</i> VERI*FACTU
                    </a>
                    <button id="sif-aeat-preflight" class="btn btn-outline-secondary btn-sm" type="button">
                        <i class="material-icons me-1" aria-hidden="true">security</i> Preflight
                    </button>
                    <button id="sif-aeat-refresh" class="btn btn-primary btn-sm" type="button">
                        <i class="material-icons me-1" aria-hidden="true">refresh</i> Actualitzar
                    </button>
                </div>
            </div>

            <section class="row g-2 mb-4" id="sif-aeat-summary" aria-label="Resum AEAT"></section>

            <section class="card shadow-sm mb-4">
                <div class="card-header bg-white d-flex flex-wrap gap-2 align-items-center justify-content-between">
                    <strong>Cua fiscal</strong>
                    <div class="d-flex gap-2">
                        <select id="sif-aeat-status" class="form-select form-select-sm" aria-label="Filtra per estat">
                            <option value="">Tots els estats</option>
                            <option>PENDING</option>
                            <option>PROCESSING</option>
                            <option>RETRY</option>
                            <option>REVIEW</option>
                            <option>SENT</option>
                            <option>DEAD_LETTER</option>
                        </select>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover table-sm align-middle mb-0">
                        <thead>
                        <tr>
                            <th>ID</th>
                            <th>Factura</th>
                            <th>Estat cua</th>
                            <th>Intents</th>
                            <th>CSV / error</th>
                            <th>Actualització</th>
                            <th class="text-end">Acció</th>
                        </tr>
                        </thead>
                        <tbody id="sif-aeat-queue"></tbody>
                    </table>
                </div>
            </section>

            <section id="sif-aeat-detail" class="card shadow-sm d-none">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <strong>Detall del registre</strong>
                    <button id="sif-aeat-close-detail" class="btn btn-sm btn-outline-secondary" type="button">Tancar</button>
                </div>
                <div class="card-body">
                    <div id="sif-aeat-detail-summary" class="row g-3 mb-3"></div>

                    <div id="sif-aeat-correction-guide" class="alert alert-light border mb-4">
                        <strong>Correcció fiscal</strong>
                        <p class="mb-2 small">
                            Una factura rectificativa, una subsanació del registre i una anul·lació
                            són operacions diferents. No s'edita mai una factura o registre ja emès.
                        </p>
                        <div id="sif-aeat-correction-actions" class="d-flex flex-wrap gap-2"></div>
                    </div>

                    <h2 class="h6">Historial fiscal immutable</h2>
                    <div class="table-responsive mb-4">
                        <table class="table table-sm">
                            <thead><tr>
                                <th>Ordre</th><th>Tipus</th><th>Estat AEAT</th><th>Hash</th><th>Creació</th>
                            </tr></thead>
                            <tbody id="sif-aeat-fiscal-history"></tbody>
                        </table>
                    </div>

                    <h2 class="h6">Documents fiscals</h2>
                    <div class="table-responsive mb-4">
                        <table class="table table-sm">
                            <thead><tr>
                                <th>Tipus</th><th>Estat job</th><th>Document</th><th>Intents</th><th>Error</th>
                            </tr></thead>
                            <tbody id="sif-aeat-documents"></tbody>
                        </table>
                    </div>

                    <h2 class="h6">Intents de remissió</h2>
                    <div class="table-responsive mb-4">
                        <table class="table table-sm">
                            <thead>
                            <tr>
                                <th>Intent</th>
                                <th>Núm.</th>
                                <th>Estat</th>
                                <th>CSV</th>
                                <th>Inici</th>
                                <th>Fi</th>
                                <th class="text-end">Reconciliació</th>
                            </tr>
                            </thead>
                            <tbody id="sif-aeat-attempts"></tbody>
                        </table>
                    </div>

                    <h2 class="h6">Incidències AEAT</h2>
                    <div id="sif-aeat-incidents"></div>
                </div>
            </section>
        </div>
    </main>
</div>

<div class="modal fade" id="sif-aeat-subsanation-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="sif-aeat-subsanation-form">
            <div class="modal-header">
                <h2 class="modal-title fs-5">Subsanar registre AEAT</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tancar"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning small">
                    Només s'ha d'usar quan la factura immutable és correcta i el registre AEAT
                    necessita una nova alta de subsanació. Els camps es reconstruiran al servidor
                    des del snapshot persistent; no s'edita XML manualment.
                </div>
                <label class="form-label" for="sif-subsanation-kind">Tipus</label>
                <select id="sif-subsanation-kind" class="form-select mb-3" required>
                    <option value="SUBSANACION">Subsanació habitual</option>
                    <option value="RECHAZO_PREVIO">Alta prèvia rebutjada</option>
                    <option value="SUBSANACION_RECHAZADA">Subsanació prèvia rebutjada</option>
                    <option value="SIN_REGISTRO_PREVIO">Sense registre previ</option>
                </select>
                <label class="form-label" for="sif-subsanation-reason">Motiu</label>
                <input id="sif-subsanation-reason" class="form-control mb-3" maxlength="120" required>
                <label class="form-label" for="sif-subsanation-summary">Resum de correcció</label>
                <textarea id="sif-subsanation-summary" class="form-control" rows="3" maxlength="500"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel·lar</button>
                <button type="submit" class="btn btn-warning">Crear nou registre de subsanació</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="sif-aeat-cancellation-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="sif-aeat-cancellation-form">
            <div class="modal-header">
                <h2 class="modal-title fs-5">Anul·lar registre AEAT</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tancar"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger small">
                    Aquesta acció crea un nou registre fiscal d'anul·lació i no es pot confondre
                    amb una factura rectificativa. Cal haver classificat abans el cas.
                </div>
                <label class="form-label" for="sif-cancellation-mode">Mode</label>
                <select id="sif-cancellation-mode" class="form-select mb-3" required>
                    <option value="NORMAL">Anul·lació normal</option>
                    <option value="RECHAZO_PREVIO">Registre previ rebutjat</option>
                    <option value="SIN_REGISTRO_PREVIO">Sense registre previ AEAT</option>
                </select>
                <label class="form-label" for="sif-cancellation-reason">Motiu</label>
                <input id="sif-cancellation-reason" class="form-control" maxlength="120" required>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel·lar</button>
                <button type="submit" class="btn btn-danger">Crear registre d'anul·lació</button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="sif-aeat-preflight-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5">Preflight AEAT</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tancar"></button>
            </div>
            <div class="modal-body" id="sif-aeat-preflight-body"></div>
        </div>
    </div>
</div>

<script src="/js/general_v5.js?ver=1.0"></script>
<script src="/js/sif-registres-aeat.js?ver=1.0"></script>
</body>
</html>
