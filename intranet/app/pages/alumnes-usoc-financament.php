<?php
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
if (!filter_var(getenv('SIF_USOC_UI_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
    http_response_code(404);
    return;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    return;
}
require_once dirname(__DIR__, 2) . '/app/LegacyUsocContext.php';
try {
    [$usocUser]=LegacyUsocContext::open();
} catch (Throwable $exception) {
    $status = (int) $exception->getCode();
    http_response_code(in_array($status, [401, 403, 503], true) ? $status : 503);
    return;
}
{
    if (empty($_SESSION['csrf_usoc_financament'])) {
        $_SESSION['csrf_usoc_financament'] = bin2hex(random_bytes(32));
    }
    $csrfUsoc = $_SESSION['csrf_usoc_financament'];
    if (empty($_SESSION['csrf_alumnes_lifecycle'])) {
        $_SESSION['csrf_alumnes_lifecycle'] = bin2hex(random_bytes(32));
    }
    $csrfLifecycle = $_SESSION['csrf_alumnes_lifecycle'];
    $initialId=filter_var($_GET['id_insc'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) ?: '';
    $initialIdpag=filter_var($_GET['idpag'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) ?: '';
    $pendingReference='';
    $hint=$_SESSION['usoc_cancellation_hint'][$initialId]??null;
    if ($initialId && $initialIdpag && is_array($hint) && ($hint['idpag']??null)===$initialIdpag
        && is_string($hint['request_id']??null) && preg_match('/^[A-Za-z0-9._:-]{1,120}$/D',$hint['request_id'])) {
        require_once dirname(__DIR__).'/SifAuthenticatedActor.php';
        try {
            [$actorId]=SifAuthenticatedActor::fromUser($usocUser);
            if (($hint['actor']??null)===$actorId) $pendingReference=$hint['request_id'];
        } catch (RuntimeException $error) { /* No verified actor, no recovery hint. */ }
    }
    if ($initialId && $initialIdpag && $pendingReference==='') {
        try {
            require_once dirname(__DIR__).'/SifAuthenticatedActor.php';
            require_once dirname(__DIR__).'/UsocInput.php';
            require_once dirname(__DIR__).'/UsocCancellationNotices.php';
            [$actorId]=SifAuthenticatedActor::fromUser($usocUser);
            $pendingReference=UsocCancellationNotices::reference($actorId,$initialId,$initialIdpag);
        } catch (Throwable $error) { /* Manual recovery by verified reference remains available. */ }
    }
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token-usoc-financament" content="<?php echo htmlspecialchars($csrfUsoc, ENT_QUOTES, 'UTF-8'); ?>">
    <meta name="csrf-token-alumnes-lifecycle" content="<?php echo htmlspecialchars($csrfLifecycle, ENT_QUOTES, 'UTF-8'); ?>">
    <title>Finançament USOC | Intranet</title>
    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/css/bootstrap.min.css"/>
    <link rel="stylesheet" href="/css/general.min.css?ver=1.0"/>
    <link rel="stylesheet" href="/css/forms.min.css?ver=1.0"/>
    <link rel="stylesheet" href="/css/alerts.min.css?ver=1.0"/>
    <link rel="stylesheet" href="/css/modals.min.css?ver=1.0"/>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
    <script src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/js/bootstrap.min.js"></script>
</head>
<body>
<div class="container-fluid p-4" id="usoc-financament">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 mb-1">Finançament USOC</h1>
            <p class="text-muted mb-0">Consulta l'expedient, emet la factura de l'entitat i registra els seus cobraments.</p>
        </div>
        <span id="usoc-status-badge" class="badge badge-secondary">Sense carregar</span>
    </div>

    <div id="usoc-alert" class="alert d-none" role="alert"></div>

    <div class="card mb-3">
        <div class="card-header">1. Identificar expedient</div>
        <div class="card-body">
            <div class="form-row">
                <div class="form-group col-md-3">
                    <label for="usoc-id-insc">ID inscripció</label>
                    <input type="number" min="1" class="form-control" id="usoc-id-insc" value="<?php echo $initialId; ?>">
                </div>
                <div class="form-group col-md-3">
                    <label for="usoc-idpag">IDPAG</label>
                    <input type="number" min="1" class="form-control" id="usoc-idpag" value="<?php echo $initialIdpag; ?>">
                </div>
                <div class="form-group col-md-6 d-flex align-items-end">
                    <button type="button" class="btn btn-primary mr-2" id="usoc-consultar">Consultar</button>
                    <button type="button" class="btn btn-outline-secondary" id="usoc-reconciliar">Reconciliar</button>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">2. Estat de l'expedient</div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4"><strong>Factura alumne</strong><div id="usoc-student-invoice">—</div></div>
                <div class="col-md-2"><strong>Import alumne</strong><div id="usoc-student-amount">—</div></div>
                <div class="col-md-2"><strong>Estat alumne</strong><div id="usoc-student-status">—</div></div>
                <div class="col-md-4"><strong>Factura entitat</strong><div id="usoc-entity-invoice">—</div></div>
            </div>
            <hr>
            <div class="row">
                <div class="col-md-2"><strong>Import entitat</strong><div id="usoc-entity-amount">—</div></div>
                <div class="col-md-2"><strong>Estat entitat</strong><div id="usoc-entity-status">—</div></div>
                <div class="col-md-4"><strong>Estat expedient</strong><div id="usoc-case-status">—</div></div>
                <div class="col-md-4"><strong>Correlació</strong><div id="usoc-correlation">—</div></div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">3. Emetre factura de la part USOC</div>
        <div class="card-body">
            <div class="form-row">
                <div class="form-group col-md-6">
                    <label for="usoc-student-uuid">UUID factura alumne</label>
                    <input type="text" class="form-control" id="usoc-student-uuid">
                </div>
                <div class="form-group col-md-3">
                    <label for="usoc-student-input-amount">Import alumne</label>
                    <input type="number" step="0.01" min="0.01" class="form-control" id="usoc-student-input-amount">
                </div>
                <div class="form-group col-md-3">
                    <label for="usoc-entity-input-amount">Import USOC</label>
                    <input type="number" step="0.01" min="0.01" class="form-control" id="usoc-entity-input-amount">
                </div>
            </div>
            <div class="form-row">
                <div class="form-group col-md-6"><label>Raó social</label><input type="text" class="form-control" id="usoc-billing-name"></div>
                <div class="form-group col-md-3"><label>NIF</label><input type="text" class="form-control" id="usoc-billing-nif"></div>
                <div class="form-group col-md-3"><label>Correu</label><input type="email" class="form-control" id="usoc-billing-email"></div>
            </div>
            <div class="form-row">
                <div class="form-group col-md-5"><label>Adreça</label><input type="text" class="form-control" id="usoc-billing-address"></div>
                <div class="form-group col-md-2"><label>CP</label><input type="text" class="form-control" id="usoc-billing-cp"></div>
                <div class="form-group col-md-2"><label>Població</label><input type="text" class="form-control" id="usoc-billing-city"></div>
                <div class="form-group col-md-2"><label>Província</label><input type="text" class="form-control" id="usoc-billing-province"></div>
                <div class="form-group col-md-1"><label>País</label><input type="text" maxlength="2" value="ES" class="form-control" id="usoc-billing-country"></div>
            </div>
            <button type="button" class="btn btn-warning" id="usoc-emetre-entitat">Emetre factura USOC</button>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">4. Registrar cobrament de la factura USOC</div>
        <div class="card-body">
            <div class="form-row">
                <div class="form-group col-md-5"><label>UUID factura entitat</label><input type="text" class="form-control" id="usoc-payment-uuid"></div>
                <div class="form-group col-md-2"><label>Import</label><input type="number" step="0.01" min="0.01" class="form-control" id="usoc-payment-amount"></div>
                <div class="form-group col-md-2"><label>Data moviment</label><input type="date" class="form-control" id="usoc-payment-date"></div>
                <div class="form-group col-md-3"><label>Referència bancària</label><input type="text" class="form-control" id="usoc-payment-reference"></div>
            </div>
            <div class="form-row">
                <div class="form-group col-md-3">
                    <label>Mètode</label>
                    <select class="form-control" id="usoc-payment-method">
                        <option value="TRANSFERENCIA">Transferència</option>
                        <option value="MANUAL">Manual</option>
                    </select>
                </div>
                <div class="form-group col-md-3"><label>Banc</label><input type="text" class="form-control" id="usoc-payment-bank"></div>
                <div class="form-group col-md-6"><label>Observacions</label><input type="text" class="form-control" id="usoc-payment-notes"></div>
            </div>
            <button type="button" class="btn btn-success" id="usoc-registrar-cobrament">Registrar cobrament</button>
        </div>
    </div>
    <div class="card mb-3" id="usoc-lifecycle-plan">
        <div class="card-header">5. Pla segur de canvi / baixa</div>
        <div class="card-body">
            <p class="text-muted">
                Aquest apartat no executa rectificatives ni devolucions. Mostra el pla separat per pagador
                abans de permetre cap flux SIF específic.
            </p>
            <div class="form-row align-items-end">
                <div class="form-group col-md-4">
                    <label for="usoc-lifecycle-operation">Operació</label>
                    <select class="form-control" id="usoc-lifecycle-operation">
                        <option value="course_change">Canvi de curs</option>
                        <option value="cancellation">Baixa</option>
                    </select>
                </div>
                <div class="form-group col-md-4">
                    <button type="button" class="btn btn-outline-primary" id="usoc-lifecycle-preview">
                        Calcular pla per pagador
                    </button>
                </div>
            </div>
            <div id="usoc-lifecycle-result" class="mt-3 d-none"></div>
        </div>
    </div>
    <section class="card mb-3" id="usoc-course-change">
        <h2 class="card-header h5">6. Preparar un canvi de curs</h2>
        <div class="card-body">
            <p>Calcula els imports del conveni i els fons de cada pagador. Guardar la preparació no modifica la matrícula ni emet factures o cobraments.</p>
            <form id="usoc-change-form">
                <div class="form-row">
                    <label class="form-group col-md-3" for="usoc-change-year">Any de destinació
                        <input class="form-control" id="usoc-change-year" inputmode="numeric" pattern="20[0-9]{2}" maxlength="4" required>
                    </label>
                    <label class="form-group col-md-3" for="usoc-change-month">Mes / edició
                        <input class="form-control" id="usoc-change-month" maxlength="16" required>
                    </label>
                    <label class="form-group col-md-6" for="usoc-change-course">Codi del curs de destinació
                        <input class="form-control" id="usoc-change-course" maxlength="64" required>
                    </label>
                </div>
                <label class="d-block"><input type="checkbox" id="usoc-change-fee"> Aplicar despeses de gestió segons les hores del curs d'origen</label>
                <button class="btn btn-outline-primary" type="submit" id="usoc-change-preview">Calcular canvi</button>
                <button class="btn btn-primary" type="button" id="usoc-change-prepare" disabled>Guardar preparació</button>
            </form>
            <label class="d-block mt-3" for="usoc-change-request">Referència de preparació
                <input class="form-control" id="usoc-change-request" maxlength="120" autocomplete="off">
            </label>
            <button class="btn btn-outline-secondary" type="button" id="usoc-change-status">Consultar estat</button>
            <?php if (getenv('SIF_USOC_COURSE_CHANGE_ACADEMIC_ENABLED') === '1') { ?>
            <div class="mt-3 border-top pt-3">
                <label class="d-block" for="usoc-change-reason">Motiu del canvi de curs
                    <textarea class="form-control" id="usoc-change-reason" maxlength="1000" rows="2"></textarea>
                </label>
                <p>Aquest pas crea la matrícula de destinació i tanca l'origen, inclosa la baixa del curs i de l'aula oberta a Moodle. La matrícula nova queda pendent d'activació. Les factures i compensacions es tramiten en un pas fiscal separat.</p>
                <button class="btn btn-warning" type="button" id="usoc-change-academic" disabled>Confirmar canvi acadèmic i baixa Moodle</button>
            </div>
            <?php } ?>
            <?php if (getenv('SIF_USOC_COURSE_CHANGE_FISCAL_UI_ENABLED') === '1') { ?>
            <section class="mt-3 border-top pt-3" id="usoc-change-fiscal">
                <h3 class="h5">Completar el canvi fiscal i les compensacions</h3>
                <p>Després de confirmar el canvi acadèmic, carrega la proposta i revisa les rectificacions de cada pagador.
                    Cada aprovació requereix una classificació expressa de la persona amb permisos fiscals.
                    Aquest pas emet documents i compensa els fons existents; no ordena càrrecs ni devolucions bancàries.</p>
                <button type="button" class="btn btn-outline-primary" id="usoc-fiscal-load">Carregar proposta fiscal</button>
                <button type="button" class="btn btn-outline-secondary" id="usoc-fiscal-status">Consultar resultat / reprendre</button>
                <pre class="text-wrap mt-3" id="usoc-fiscal-summary"></pre>
                <?php foreach (['student' => 'Alumne', 'entity' => 'Entitat'] as $payerRole => $payerLabel) { ?>
                <fieldset class="border p-3 mb-3" id="usoc-fiscal-<?php echo $payerRole; ?>-classification">
                    <legend class="h6"><?php echo $payerLabel; ?>: aprovació fiscal independent</legend>
                    <label class="d-block">Tipus de rectificació justificat
                        <select class="form-control" id="usoc-fiscal-<?php echo $payerRole; ?>-type" disabled>
                            <option value="">Selecciona el criteri fiscal justificat</option>
                            <option value="R1">R1</option><option value="R3">R3</option><option value="R4">R4</option>
                        </select>
                    </label>
                    <label class="d-block">Justificació legal
                        <textarea class="form-control" id="usoc-fiscal-<?php echo $payerRole; ?>-legal" maxlength="2000" rows="2" disabled></textarea>
                    </label>
                    <label class="d-block">Fets que justifiquen la rectificació
                        <textarea class="form-control" id="usoc-fiscal-<?php echo $payerRole; ?>-facts" maxlength="4000" rows="2" disabled></textarea>
                    </label>
                    <label class="d-block"><input type="checkbox" id="usoc-fiscal-<?php echo $payerRole; ?>-ack" disabled> Aprovo expressament aquesta classificació fiscal.</label>
                    <button class="btn btn-outline-danger" type="button" id="usoc-fiscal-<?php echo $payerRole; ?>-approve" disabled>Registrar aprovació de <?php echo strtolower($payerLabel); ?></button>
                </fieldset>
                <?php } ?>
                <form id="usoc-fiscal-form">
                    <div class="form-row">
                        <label class="form-group col-md-6" for="usoc-fiscal-student-approval">Referència d'aprovació fiscal de l'alumne
                            <input class="form-control" id="usoc-fiscal-student-approval" maxlength="36" autocomplete="off" disabled>
                        </label>
                        <label class="form-group col-md-6" for="usoc-fiscal-entity-approval">Referència d'aprovació fiscal de l'entitat
                            <input class="form-control" id="usoc-fiscal-entity-approval" maxlength="36" autocomplete="off" disabled>
                        </label>
                    </div>
                    <fieldset class="border p-3 mb-3" id="usoc-fiscal-entity-billing" hidden>
                        <legend class="h6">Destinatari de la factura d'entitat nova</legend>
                        <p>Com que no hi ha una factura d'entitat a l'origen, cal indicar-ne les dades fiscals completes.</p>
                        <?php foreach (['name'=>'Raó social','nif'=>'NIF','address'=>'Adreça','cp'=>'Codi postal','city'=>'Població','province'=>'Província','country'=>'País (dues lletres)','email'=>'Correu (opcional)'] as $billingKey=>$billingLabel) { ?>
                        <label class="d-block"><?php echo $billingLabel; ?><input class="form-control" id="usoc-fiscal-billing-<?php echo $billingKey; ?>" maxlength="180" disabled></label>
                        <?php } ?>
                    </fieldset>
                    <label class="d-block" for="usoc-fiscal-effective-at">Data i hora efectiva (UTC)
                        <input class="form-control" type="datetime-local" step="1" id="usoc-fiscal-effective-at" disabled>
                    </label>
                    <label class="d-block mt-3"><input type="checkbox" id="usoc-fiscal-notify"> Preparar un avís del canvi al correu verificat de l’alumne.</label>
                    <label class="d-block mt-3"><input type="checkbox" id="usoc-fiscal-confirm" disabled>
                        He revisat la proposta i les aprovacions independents de cada pagador.</label>
                    <button type="submit" class="btn btn-danger" id="usoc-fiscal-execute" disabled>Emetre documents i aplicar compensacions</button>
                </form>
                <p class="mt-3" id="usoc-fiscal-message" role="status" aria-live="polite"></p>
            </section>
            <?php } ?>
            <p id="usoc-change-message" class="mt-3" role="status" aria-live="polite"></p>
            <pre id="usoc-change-summary" class="text-wrap"></pre>
        </div>
    </section>
</div>
<?php if (getenv('SIF_USOC_CANCELLATION_UI_ENABLED') === '1') { ?>
<section class="card mt-4" id="usoc-cancellation">
<div class="card-header">Baixa USOC · Resolució separada per pagador</div><div class="card-body">
<p id="usoc-cancel-selection"></p>
<p>Les rectificacions requereixen una aprovació fiscal pròpia. Els retorns registren moviments bancaris comprovats; aquest formulari no ordena transferències.</p>
<label>Referència de baixa <input class="form-control" id="usoc-cancel-request" maxlength="120" value="<?php echo htmlspecialchars($pendingReference,ENT_QUOTES,'UTF-8'); ?>"></label>
<button type="button" id="usoc-cancel-status" class="btn btn-outline-primary">Consultar i recuperar estat</button>
<button type="button" id="usoc-cancel-new" disabled>Preparar una altra baixa</button>
<form id="usoc-cancel-form">
<label>Motiu (codi) <input class="form-control" id="usoc-cancel-code" required maxlength="80"></label>
<label>Data i hora efectiva (Barcelona) <input class="form-control" id="usoc-cancel-date" type="datetime-local" step="1" required></label>
<?php foreach (['student'=>'Alumne','entity'=>'Entitat'] as $role=>$label) { ?>
<fieldset class="border p-3"><legend><?php echo $label; ?></legend>
<label>Decisió fiscal <select class="form-control" id="usoc-cancel-<?php echo $role; ?>-fiscal" required><option value="">Selecciona</option><option value="RECTIFY">Rectificar amb aprovació fiscal</option><option value="NO_FISCAL_EFFECT">Sense efecte fiscal, amb justificació</option><option value="DEFER_FISCAL">Ajornar la resolució fiscal</option></select></label>
<label>Decisió econòmica <select class="form-control" id="usoc-cancel-<?php echo $role; ?>-economic" required><option value="">Selecciona</option><option value="REFUND">Registrar retorn bancari comprovat</option><option value="NO_REFUND">Sense retorn, amb justificació</option><option value="DEFER_REFUND">Ajornar el retorn</option></select></label>
<?php foreach (['fiscal_reason'=>'Justificació fiscal','economic_reason'=>'Justificació econòmica','rectification_amount'=>'Variació fiscal signada (si es rectifica)','rectification_reason'=>'Codi de causa fiscal (si es rectifica)','refund_amount'=>'Import del retorn comprovat','refund_reference'=>'Referència bancària del retorn','refund_movement_date'=>'Data/hora bancària del retorn (AAAA-MM-DD HH:MM:SS)'] as $key=>$text) { ?>
<label class="d-block"><?php echo $text; ?><input class="form-control" id="usoc-cancel-<?php echo $role.'-'.$key; ?>" maxlength="1000"></label>
<?php } ?>
<?php $prefix='usoc-cancel-'.$role.'-'; ?>
<input type="hidden" id="<?= $prefix ?>approval">
<div hidden id="<?= $prefix ?>classification" class="mt-2">
<button type="button" class="btn btn-outline-primary" id="<?= $prefix ?>preview">Consultar rectificació</button>
<p role="status" id="<?= $prefix ?>summary"></p>
<label>Tipus de rectificativa <select id="<?= $prefix ?>type" class="form-control">
<option value="">Selecciona</option><option>R1</option><option>R3</option><option>R4</option></select></label>
<label class="d-block">Fonament legal <textarea class="form-control" id="<?= $prefix ?>basis"></textarea></label>
<label class="d-block">Fets que justifiquen la rectificació <textarea class="form-control" id="<?= $prefix ?>facts"></textarea></label>
<p>L’aprovació registra la classificació fiscal d’aquest pagador. La factura es rectifica quan es tramita la resolució econòmica.</p>
<button type="button" disabled id="<?= $prefix ?>approve" class="btn btn-primary">Aprovar la classificació fiscal</button>
</div>
</fieldset><?php } ?>
<label><input id="usoc-cancel-confirm" type="checkbox"> He revisat la decisió de cada pagador i els moviments comprovats.</label>
<button class="btn btn-danger" type="submit" id="usoc-cancel-execute">Registrar resolució de baixa</button>
</form>
<label>Motiu acadèmic de baixa <input class="form-control" id="usoc-cancel-reason" maxlength="1000"></label>
<label><input id="usoc-cancel-skip" type="checkbox" disabled> No enviar el correu a l’alumne</label>
<p>En confirmar la baixa s’avisarà Secretaria i, si escau, el tutor. Els avisos no confirmen cap devolució.</p>
<button type="button" id="usoc-cancel-retry" hidden>Reintentar avisos pendents</button>
<button type="button" class="btn btn-warning" id="usoc-cancel-academic" disabled>Confirmar baixa a WEB i Moodle</button>
<pre id="usoc-cancel-message" role="status" class="text-wrap"></pre>
</div></section><script src="/js/alumnes-usoc-cancellation.js?ver=20270102-fiscal"></script>
<?php } ?>
<script src="/js/prisma-fiscal-province.js?ver=20261230b"></script>
<script src="/js/alumnes-usoc-financament.js?ver=20270101"></script>
<script src="/js/alumnes-usoc-canvi-curs.js?ver=20261026"></script>
<script src="/js/alumnes-usoc-canvi-curs-fiscal.js?ver=20261230"></script>
</body>
</html>
<?php } ?>