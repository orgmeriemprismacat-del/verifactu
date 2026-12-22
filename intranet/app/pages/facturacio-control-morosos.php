<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/Uc012DefaulterAccess.php';
require_once dirname(__DIR__).'/Uc012DefaulterReadModel.php';
require_once dirname(__DIR__).'/IntranetDevHome.php';
require_once dirname(__DIR__).'/IntranetDevAccess.php';

$buffer=ob_get_level();
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') throw new RuntimeException('Mètode no permès',405);
    [$user,$canWrite]=Uc012DefaulterAccess::open();
    $_SESSION['dev_seen_at']=time();
    $csrf=IntranetMutationCsrf::token(ClaimLegacyMutationGuard::CSRF_SCOPE);
    $logout=$_SESSION['dev_csrf']??null;
    if (!is_string($logout)||$logout==='') throw new RuntimeException('Sessió DEV incompleta',401);
    $e=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    ob_start();
?>
<section id="uc012-defaulters" class="card card-blau mt-4 w-100" data-csrf="<?= $e($csrf) ?>" data-write="<?= $canWrite?'1':'0' ?>">
    <header class="card-header text-center"><h2 class="title py-3 mb-0">Control de morosos</h2></header>
    <div class="card-body">
        <p>Deute comercial de WEB. El certificat i el saldo fiscal són dades independents. Només es prepara la reclamació després de verificar-la al SIF; una cua no és un enviament.</p>
        <form id="morosos-filters" class="row g-2 align-items-end">
            <div class="col-md-4"><label for="morosos-search">Cerca alumne, DNI, curs, entitat o inscripció</label><input id="morosos-search" class="form-control" maxlength="160" type="search"></div>
            <div class="col-md-4"><label for="morosos-sort">Ordena per</label><select id="morosos-sort" class="form-select"><option value="date">Edició</option><option value="course">Curs</option><option value="name">Cognoms i nom</option><option value="pending">Import pendent</option><option value="last">Data reclamat</option></select></div>
            <div class="col-md-4"><button class="boto-blau px-4 py-2" type="submit">Cerca / actualitza</button></div>
        </form>
        <?php if ($canWrite): ?>
        <details class="mt-3"><summary>Conciliació d’operacions confirmades</summary>
            <?php if (getenv('SIF_CLAIM_PAYMENT_UI_ENABLED')==='1'): ?>
            <form id="morosos-reconcile" class="mt-2">
                <p>Recupera una transferència ja registrada al SIF, encara que la inscripció ja no aparegui al llistat. No crea cap cobrament.</p>
                <div class="row g-2">
                    <div class="col-md-4"><label for="morosos-reconcile-id">ID inscripció</label><input id="morosos-reconcile-id" type="number" min="1" step="1" required class="form-control"></div>
                    <div class="col-md-4"><label for="morosos-reconcile-ref">Referència bancària original</label><input id="morosos-reconcile-ref" maxlength="120" required class="form-control"></div>
                    <div class="col-md-4"><label for="morosos-reconcile-amount">Import original (EUR)</label><input id="morosos-reconcile-amount" inputmode="decimal" pattern="[0-9]+[.,][0-9]{2}" required class="form-control"></div>
                </div>
                <label for="morosos-reconcile-scope" class="mt-2">Àmbit del rebut</label>
                <select id="morosos-reconcile-scope" class="form-select"><option value="single">Individual</option><option value="shared">PACK / grup (import total del rebut, WEB ja projectat)</option></select>
                <button type="submit" class="btn btn-outline-primary mt-2">Conciliar cobrament existent</button>
            </form>
            <?php endif; ?>
            <form id="morosos-notice-reconcile" class="mt-3">
                <label for="morosos-notice-ref">UUID de notificació amb acceptació QA confirmada</label>
                <input id="morosos-notice-ref" maxlength="36" required class="form-control">
                <button type="submit" class="btn btn-outline-primary mt-2">Recuperar projecció de l’avís (sense enviar)</button>
                <button type="button" class="btn btn-outline-primary mt-2" id="morosos-copy-check">Verificar còpia de Gestió</button>
                <?php if (getenv('SIF_NOTIFICATION_SMTP_ENABLED')==='1'): ?><button type="button" class="btn btn-outline-secondary mt-2" id="morosos-copy-send">Recuperar només la còpia a QA</button><?php endif; ?>
            </form>
            <p id="morosos-reconcile-result" role="status" aria-live="polite"></p>
        </details><?php endif; ?>
        <p id="morosos-status" role="status" aria-live="polite"></p>
        <?php foreach (Uc012DefaulterReadModel::LABELS as $key=>$label): ?>
        <section class="morosos-section mt-4" data-category="<?= $e($key) ?>">
            <h3 class="titol-apartat"><?= $e($label) ?></h3>
            <p class="morosos-count" aria-live="polite"></p>
            <div class="table-responsive"><table class="table table-striped table-hover"><thead><tr>
                <th scope="col">Edició / curs / ID</th><th scope="col">Alumne</th><th scope="col">Entitat / pagador legacy</th><th scope="col">Certificat</th>
                <th scope="col">A pagar</th><th scope="col">Pagat</th><th scope="col">Pendent WEB</th><th scope="col">Última reclamació / següent data legacy</th>
                <th scope="col">Observacions</th><th scope="col">Accions</th>
            </tr></thead><tbody></tbody></table></div>
            <div class="d-flex gap-2"><button type="button" class="morosos-prev btn btn-outline-secondary" disabled>Anterior</button><button type="button" class="morosos-next btn btn-outline-secondary" disabled>Següent</button></div>
            <?php if ($key==='DEFAULTER_ENTITY'): ?><details class="mt-3"><summary>Imports pendents WEB per entitat (segons filtre)</summary><div class="table-responsive"><table class="table"><thead><tr><th>Entitat</th><th>Inscripcions</th><th>Import pendent</th></tr></thead><tbody class="morosos-entities"></tbody></table></div></details><?php endif; ?>
        </section>
        <?php endforeach; ?>
        <section id="morosos-detail" class="mt-4 border rounded p-3" hidden aria-labelledby="morosos-detail-title">
            <h3 id="morosos-detail-title" tabindex="-1">Verificació SIF</h3>
            <p id="morosos-summary" role="status" aria-live="polite"></p>
            <button type="button" id="morosos-prepare" class="boto-blau px-3 py-2" disabled>Preparar reclamació (sense enviar)</button>
            <div id="morosos-notice" hidden class="mt-3">
                <button type="button" class="btn btn-outline-primary" id="morosos-dry-run">Verificar lliurament (sense enviar)</button>
                <?php if ($canWrite && getenv('SIF_NOTIFICATION_SMTP_ENABLED')==='1'): ?><button type="button" class="btn btn-outline-secondary" id="morosos-send-qa">Lliurar a bústia QA</button><?php endif; ?>
            </div>
            <form id="morosos-receipt" hidden class="mt-3">
                <h4>Registrar una transferència ja rebuda</h4>
                <p>No emet cap factura. Utilitza la referència bancària única del moviment real.</p>
                <div class="row g-2">
                    <div class="col-md-4"><label for="morosos-amount">Import ingressat (EUR)</label><input id="morosos-amount" class="form-control" inputmode="decimal" pattern="[0-9]+[.,][0-9]{2}" required></div>
                    <div class="col-md-4"><label for="morosos-reference">Referència bancària</label><input id="morosos-reference" class="form-control" maxlength="120" required></div>
                    <div class="col-md-4"><label for="morosos-movement">Data i hora del moviment (Madrid)</label><input type="datetime-local" id="morosos-movement" class="form-control" required></div>
                </div>
                <label class="d-block mt-2"><input id="morosos-confirm" type="checkbox" required> Confirmo l'ingrés efectiu i la referència original.</label>
                <button type="submit" class="boto-blau px-3 py-2 mt-2">Registrar cobrament SIF</button>
            </form>
            <p id="morosos-action-result" role="status" aria-live="polite"></p>
            <p>Si el resultat no es pot confirmar, revisa l’expedient i la conciliació abans de repetir. No facis un altre cobrament.</p>
            <a href="/alumnes/pagaments/">Circuit de pagaments</a> · <a id="morosos-shared-route" href="/alumnes-pagaments-compartits.php">Pagaments compartits</a>
        </section>
    </div>
</section>
<?php
    $content=(string)ob_get_clean();
    $db=new ConnexioIntranet();
    try {
        $db->connectarBD();
        $shell=IntranetDevHome::render($db,$user,'','<input type="hidden" name="csrf" value="'.$e($logout).'">',null,
            ['route'=>Uc012DefaulterAccess::ROUTE,'content'=>$content]);
    } finally { $db->desconectarBD(); }
    IntranetDevAccess::renderDefaulterPortal($shell);
} catch (Throwable $e) {
    while (ob_get_level()>$buffer) ob_end_clean();
    $status=(int)$e->getCode();
    http_response_code(in_array($status,[401,403,405],true)?$status:503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Control de morosos no disponible.';
}
