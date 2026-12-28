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
<section id="uc012-defaulters" class="morosos-workspace" data-csrf="<?= $e($csrf) ?>" data-write="<?= $canWrite?'1':'0' ?>" data-payment="<?= getenv('SIF_CLAIM_PAYMENT_UI_ENABLED')==='1'?'1':'0' ?>">
    <section class="morosos-card" aria-labelledby="morosos-filters-title">
        <header class="morosos-heading"><h2 id="morosos-filters-title">Expedients pendents</h2></header>
        <div class="morosos-body">
        <nav class="morosos-nav" aria-label="Tipus de morositat">
            <?php foreach (Uc012DefaulterReadModel::LABELS as $key=>$label): ?><a href="#morosos-<?= $e($key) ?>"><?= $e($label) ?></a><?php endforeach; ?>
        </nav>
        <form id="morosos-filters" class="morosos-filters">
            <div class="morosos-field"><label for="morosos-search">Cerca alumne, curs, empresa, DNI o inscripció</label><input id="morosos-search" class="form-control" maxlength="160" type="search"></div>
            <div class="morosos-field"><label for="morosos-sort">Ordena per</label><select id="morosos-sort" class="form-select"><option value="date">Edició (recent)</option><option value="date_asc">Edició (antiga)</option><option value="course">Curs (A–Z)</option><option value="course_desc">Curs (Z–A)</option><option value="given_name">Nom (A–Z)</option><option value="given_name_desc">Nom (Z–A)</option><option value="name">Cognoms i nom (A–Z)</option><option value="name_desc">Cognoms i nom (Z–A)</option><option value="pending">Import pendent (major)</option><option value="pending_asc">Import pendent (menor)</option><option value="last">Data reclamat (antiga)</option><option value="last_desc">Data reclamat (recent)</option><option value="entity">CIF (A–Z)</option><option value="entity_desc">CIF (Z–A)</option></select></div>
            <button class="morosos-button morosos-primary" type="submit">Cerca</button>
        </form>
        <?php if ($canWrite): ?>
        <details class="morosos-advanced"><summary>Gestió avançada de reclamacions i cobraments</summary>
            <div class="morosos-advanced-body">
            <?php if (getenv('SIF_CLAIM_PAYMENT_UI_ENABLED')==='1'): ?>
            <form id="morosos-reconcile" class="morosos-form">
                <h3>Conciliació de cobraments</h3>
                <p>Recupera una transferència ja registrada al SIF, encara que la inscripció ja no aparegui al llistat. No crea cap cobrament.</p>
                <div class="morosos-fields">
                    <div class="morosos-field"><label for="morosos-reconcile-id">ID inscripció</label><input id="morosos-reconcile-id" type="number" min="1" step="1" required class="form-control"></div>
                    <div class="morosos-field"><label for="morosos-reconcile-ref">Referència bancària original</label><input id="morosos-reconcile-ref" maxlength="120" required class="form-control"></div>
                    <div class="morosos-field"><label for="morosos-reconcile-amount">Import original (EUR)</label><input id="morosos-reconcile-amount" inputmode="decimal" pattern="[0-9]+[.,][0-9]{2}" required class="form-control"></div>
                </div>
                <div class="morosos-field"><label for="morosos-reconcile-scope">Àmbit del rebut</label>
                <select id="morosos-reconcile-scope" class="form-select"><option value="single">Individual</option><option value="shared">PACK / grup (import total del rebut, WEB ja projectat)</option></select></div>
                <div class="morosos-actions"><button type="submit" class="morosos-button morosos-secondary">Conciliar cobrament existent</button></div>
            </form>
            <?php endif; ?>
            <form id="morosos-notice-reconcile" class="morosos-form">
                <h3>Recuperació i verificació d’avisos</h3>
                <div class="morosos-field">
                <label for="morosos-notice-ref">UUID de notificació principal (acceptada o fallida abans de SMTP)</label>
                <input id="morosos-notice-ref" maxlength="36" required class="form-control"></div>
                <div class="morosos-actions">
                <button type="submit" class="morosos-button morosos-secondary">Recuperar projecció de l’avís (sense enviar)</button>
                <button type="button" class="morosos-button morosos-secondary" id="morosos-retry-pre-send">Recupera avís fallit abans de SMTP (sense enviar)</button>
                <button type="button" class="morosos-button morosos-secondary" id="morosos-copy-check">Verificar còpia de Gestió</button>
                <?php if (getenv('SIF_NOTIFICATION_SMTP_ENABLED')==='1'): ?><button type="button" class="morosos-button morosos-secondary" id="morosos-copy-send">Recuperar només la còpia a QA</button><?php endif; ?>
                </div>
            </form>
            <p id="morosos-reconcile-result" role="status" aria-live="polite"></p>
            </div>
        </details><?php endif; ?>
        <p id="morosos-status" role="status" aria-live="polite"></p>
        </div>
    </section>
        <?php foreach (Uc012DefaulterReadModel::LABELS as $key=>$label): ?>
        <section class="morosos-card morosos-section" id="morosos-<?= $e($key) ?>" data-category="<?= $e($key) ?>" aria-labelledby="morosos-heading-<?= $e($key) ?>">
            <header class="morosos-heading"><h2 id="morosos-heading-<?= $e($key) ?>"><?= $e($label) ?></h2></header>
            <div class="morosos-body">
            <div class="morosos-totals" aria-live="polite"><span class="morosos-count">Carregant…</span><strong class="morosos-total"></strong></div>
            <div class="morosos-table-wrap" tabindex="0" role="region" aria-labelledby="morosos-heading-<?= $e($key) ?>"><table class="morosos-table"><colgroup><col class="morosos-col-year"><col class="morosos-col-month"><col class="morosos-col-course"><col class="morosos-col-name"><col class="morosos-col-surname"><col class="morosos-col-pending"><col class="morosos-col-note"><col class="morosos-col-date"><col class="morosos-col-payment"><col class="morosos-col-claim"></colgroup><thead><tr>
                <th scope="col">Any</th><th scope="col">Mes</th>
                <th scope="col"><button type="button" class="morosos-sort-column" data-sort="course" data-reverse="course_desc">Curs <span aria-hidden="true">↕</span></button></th>
                <th scope="col"><button type="button" class="morosos-sort-column" data-sort="given_name" data-reverse="given_name_desc">Nom <span aria-hidden="true">↕</span></button></th>
                <th scope="col"><button type="button" class="morosos-sort-column" data-sort="name" data-reverse="name_desc">Cognoms <span aria-hidden="true">↕</span></button></th>
                <th scope="col">Pendent</th><th scope="col">Reclamat</th><th scope="col">Data reclamat</th><th scope="col">Obs. pagament</th><th scope="col">Reclamar</th>
            </tr></thead><tbody></tbody></table></div>
            <div class="morosos-pagination"><span class="morosos-page"></span><button type="button" class="morosos-prev morosos-button morosos-secondary" disabled>Anterior</button><button type="button" class="morosos-next morosos-button morosos-secondary" disabled>Següent</button></div>
            <?php if ($canWrite): ?>
            <div class="morosos-batch">
                <div class="morosos-actions">
                    <button class="morosos-button morosos-secondary morosos-batch-select" type="button" disabled>Selecciona terminis complerts</button>
                    <button class="morosos-button morosos-secondary morosos-batch-clear" type="button" disabled>Desmarca totes</button>
                    <button class="morosos-button morosos-primary morosos-batch-prepare" type="button" disabled>Reclama deutes</button>
                </div>
                <p class="morosos-batch-selection" aria-live="polite"></p>
                <?php if (getenv('SIF_NOTIFICATION_SMTP_ENABLED')==='1'): ?><details class="morosos-qa"><summary>Proves d’enviament intern</summary><button class="morosos-button morosos-secondary morosos-batch-deliver" type="button" disabled>Enviar a la bústia de proves (QA)</button></details><?php endif; ?>
                <p class="morosos-batch-summary" role="status" aria-live="polite"></p>
                <ul class="morosos-batch-results" aria-label="Resultats de reclamació per inscripció"></ul>
            </div>
            <?php endif; ?>
            <?php if ($key==='DEFAULTER_ENTITY'): ?><section class="morosos-entity-summary" aria-label="Resum de deutes per empresa"><h3>Resum de deutes per empresa</h3><div class="morosos-table-wrap morosos-entity-wrap" tabindex="0" role="region" aria-label="Resum de deutes per empresa"><table class="morosos-table morosos-entity-table"><colgroup><col class="morosos-entity-col-12"><col class="morosos-entity-col-35"><col class="morosos-entity-col-13"><col class="morosos-entity-col-20"><col class="morosos-entity-col-20"></colgroup><thead><tr><th scope="col">Entitat (CIF)</th><th scope="col">Nom entitat</th><th scope="col">Pendent</th><th scope="col">Nom i cognoms (responsable)</th><th scope="col">Correu (responsable)</th></tr></thead><tbody class="morosos-entities"></tbody></table></div></section><?php endif; ?>
            </div>
        </section>
        <?php endforeach; ?>
        <dialog id="morosos-action-dialog" class="morosos-dialog morosos-action-dialog" aria-labelledby="morosos-action-title">
            <header class="morosos-dialog-header"><h3 id="morosos-action-title">Reclamacions</h3></header>
            <div class="morosos-dialog-body">
                <p id="morosos-action-message" role="status" aria-live="polite"></p>
                <div class="morosos-actions morosos-action-footer">
                    <button type="button" id="morosos-action-cancel" class="morosos-button morosos-secondary">Cancel·la</button>
                    <button type="button" id="morosos-action-confirm" class="morosos-button morosos-primary">Confirma</button>
                </div>
            </div>
        </dialog>
        <dialog id="morosos-detail" class="morosos-dialog" aria-labelledby="morosos-detail-title">
            <header class="morosos-dialog-header"><h3 id="morosos-detail-title" tabindex="-1">Detall de la inscripció</h3><button type="button" id="morosos-close" class="morosos-dialog-close" aria-label="Tanca el detall" title="Tanca el detall">×</button></header>
            <div class="morosos-dialog-body">
            <dl id="morosos-row-detail" class="morosos-detail-grid"></dl>
            <button type="button" id="morosos-verify-one" class="morosos-button morosos-secondary">Verificar reclamació i pagaments</button>
            <p id="morosos-summary" role="status" aria-live="polite"></p>
            <button type="button" id="morosos-prepare" class="morosos-button morosos-primary" disabled>Reclama el deute</button>
            <div id="morosos-notice" hidden class="morosos-actions morosos-notice">
                <button type="button" class="morosos-button morosos-secondary" id="morosos-dry-run">Verificar lliurament (sense enviar)</button>
                <?php if ($canWrite && getenv('SIF_NOTIFICATION_SMTP_ENABLED')==='1'): ?><button type="button" class="morosos-button morosos-secondary" id="morosos-send-qa">Lliurar a bústia QA</button><?php endif; ?>
            </div>
            <form id="morosos-receipt" hidden class="morosos-form morosos-receipt">
                <h4>Registrar una transferència ja rebuda</h4>
                <p>No emet cap factura. Utilitza la referència bancària única del moviment real.</p>
                <div class="morosos-fields">
                    <div class="morosos-field"><label for="morosos-amount">Import ingressat (EUR)</label><input id="morosos-amount" class="form-control" inputmode="decimal" pattern="[0-9]+[.,][0-9]{2}" required></div>
                    <div class="morosos-field"><label for="morosos-reference">Referència bancària</label><input id="morosos-reference" class="form-control" maxlength="120" required></div>
                    <div class="morosos-field"><label for="morosos-movement">Data i hora del moviment (Madrid)</label><input type="datetime-local" id="morosos-movement" class="form-control" required></div>
                </div>
                <label class="morosos-confirm"><input id="morosos-confirm" type="checkbox" required> Confirmo l'ingrés efectiu i la referència original.</label>
                <button type="submit" class="morosos-button morosos-primary">Registrar cobrament SIF</button>
            </form>
            <p id="morosos-action-result" role="status" aria-live="polite"></p>
            <p class="morosos-caution">Si el resultat no es pot confirmar, revisa l’expedient i la conciliació abans de repetir. No facis un altre cobrament.</p>
            <div class="morosos-links"><a href="/alumnes/pagaments/">Circuit de pagaments</a><a id="morosos-shared-route" href="/alumnes-pagaments-compartits.php">Pagaments compartits</a></div>
            </div>
        </dialog>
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
