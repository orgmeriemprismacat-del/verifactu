<?php
declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
$root = dirname(__DIR__, 2);
$level = ob_get_level();
$stage = 'REQUEST';
try {
    $stage = 'PAGE_DEPENDENCIES';
    $diagnostic = $root . '/app/ManualInvoicePageDiagnostic.php';
    if (!is_file($diagnostic) || !is_readable($diagnostic) || is_link($diagnostic)) {
        throw new RuntimeException('Diagnòstic de factura manual no disponible', 503);
    }
    require_once $diagnostic;
    $stage = 'REQUEST';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('Mètode no permès',405);
    }
    if ($_GET !== []) throw new InvalidArgumentException('No s’admeten paràmetres a la URL',422);
    $stage = 'PAGE_DEPENDENCIES';
    ManualInvoicePageDiagnostic::assertDependencies($root, $stage, ManualInvoicePageDiagnostic::PAGE_FILES);
    require_once $root . '/app/ManualInvoiceWorkspaceAccess.php';
    require_once $root . '/app/IntranetMutationCsrf.php';
    require_once $root . '/app/IntranetDevHome.php';
    require_once $root . '/app/IntranetDevAccess.php';

    $identity = ManualInvoiceWorkspaceAccess::open(true, $stage);
    $stage = 'CSRF';
    $user = $identity['user'];
    $csrf = htmlspecialchars(
        IntranetMutationCsrf::token(ManualInvoiceWorkspaceAccess::CSRF_SCOPE),
        ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'
    );
    $stage = 'LOGOUT_CSRF';
    $logoutCsrf = htmlspecialchars((string) ($_SESSION['dev_csrf'] ?? ''), ENT_QUOTES, 'UTF-8');
    if ($logoutCsrf==='') throw new RuntimeException('Sessió incompleta',401);

    // Verify the exact deployed resources before returning a non-functional form.
    ManualInvoicePageDiagnostic::assertDependencies($root, $stage, ManualInvoicePageDiagnostic::FORM_FILES);
    ManualInvoicePageDiagnostic::assertDependencies($root, $stage, ManualInvoicePageDiagnostic::AJAX_FILES);
    if (filter_var(getenv('INTRA_NOTIFICACIONS_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
        ManualInvoicePageDiagnostic::assertDependencies($root, $stage, ManualInvoicePageDiagnostic::NOTIFICATION_FILES);
    }
    $stage = 'FORM';
    ob_start();
    ?>
<section id="manual-invoice-workspace" class="manual-invoice" data-environment="<?= htmlspecialchars((string)getenv('SIF_ENV'),ENT_QUOTES,'UTF-8') ?>" data-api="/ajax/facturacio/facturaManual.php" data-csrf="<?= $csrf ?>" data-entity-write-enabled="<?= (getenv('SIF_ENV')==='development'&&getenv('INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED') === '1') ? '1':'0' ?>">
  <div class="manual-invoice-heading">
    <p>Selecciona l’operació, prepara la factura i revisa les dades abans d’emetre.</p>
  </div>
  <nav class="manual-steps" id="manual-positive-steps" aria-label="Passos de la factura">
    <span data-step-label="1" aria-current="step">1 · Cerca i selecció</span>
    <span data-step-label="2">2 · Operació i cobrament</span>
    <span data-step-label="3">3 · Factura</span>
    <span data-step-label="4">4 · Revisió</span>
    <span data-step-label="5">5 · Correu</span>
    <span data-step-label="6">6 · Resultat</span>
  </nav>
  <section class="manual-type-tabs" id="manual-invoice-type-panel" aria-label="Tipus de factura">
    <div hidden>
      <select id="manual-invoice-type" disabled>
        <option value="POSITIVE">Factura positiva (ordinària)</option>
        <option value="RECTIFICATION">Factura rectificativa</option>
      </select>
    </div>
    <div class="manual-tabs" role="group" aria-label="Tipus de factura"><button type="button" data-invoice-type="POSITIVE" aria-pressed="true" disabled>Factura ordinària</button><button type="button" data-invoice-type="RECTIFICATION" aria-pressed="false" disabled>Factura rectificativa</button></div>
    <label id="manual-origin-label" hidden>Origen de la factura
      <select id="manual-origin" disabled>
        <option value="LINKED">Vinculada a una inscripció, pack o grup</option>
        <option value="INDEPENDENT">Factura independent</option>
      </select>
    </label>
    <div class="manual-recovery" id="manual-recovery-notice" hidden><strong>Tens una operació pendent de confirmar</strong><p id="manual-recovery-message" role="status" aria-live="polite">Consulta el resultat abans de tornar a emetre o registrar el cobrament.</p><div class="manual-actions"><button type="button" class="manual-button" id="manual-recover-current" hidden>Recuperar operació</button><button type="button" class="manual-button manual-outline" id="manual-discard-current" hidden>Descartar operació</button></div></div>
  </section>
  <p id="manual-startup-status" class="manual-note" role="status">Carregant l’assistent de factura manual. Si no apareix la cerca, recarrega la pàgina.</p>
  <dialog id="manual-tpv-collection" class="manual-dialog" aria-labelledby="manual-tpv-collection-title">
    <div class="manual-dialog-heading">
      <h3 id="manual-tpv-collection-title">Cobrar factura independent</h3>
      <button type="button" class="manual-dialog-close" id="manual-tpv-collection-close" aria-label="Tancar el cobrament">×</button>
    </div>
    <p class="manual-note">Consulta el saldo i registra un cobrament sobre la factura emesa, sense crear-ne una altra.</p>
    <div class="manual-grid">
      <label>Número de factura <input id="manual-tpv-invoice" maxlength="30" autocomplete="off" placeholder="Ex. A2026/125"></label>
      <label>Import a cobrar (€) <input id="manual-tpv-amount" inputmode="decimal" autocomplete="off" disabled></label>
      <label>Forma de pagament <select id="manual-collection-method" disabled><option value="TPV">TPV (targeta)</option><option value="TRANSFER">Transferència rebuda</option></select></label>
    </div>
    <div id="manual-collection-transfer" class="manual-subsection" hidden>
      <div class="manual-grid">
        <label>Referència bancària <input id="manual-collection-reference" maxlength="120" autocomplete="off"></label>
        <label>Banc <select id="manual-collection-bank"><option value="BBVA">BBVA</option><option value="CAIXA">CaixaBank</option></select></label>
        <label>Data del cobrament <input id="manual-collection-date" type="date"></label>
      </div>
      <p class="manual-note">Comprova la transferència al compte bancari. Una referència no registrada al SIF no acredita que el banc hagi rebut els diners.</p>
      <label class="manual-check manual-service-check" id="manual-collection-review-label" hidden><input type="checkbox" id="manual-collection-reviewed"> Confirmo que he comprovat el cobrament real al banc i que correspon a aquesta factura.</label>
    </div>
    <div class="manual-inline">
      <button type="button" class="manual-button manual-outline" id="manual-tpv-collection-status">Consultar saldo / comanda</button>
      <button type="button" class="manual-button" id="manual-tpv-collection-start" disabled>Preparar cobrament TPV</button>
      <button type="button" class="manual-button manual-outline" id="manual-collection-transfer-preview" hidden disabled>Comprovar i previsualitzar</button>
      <button type="button" class="manual-button" id="manual-collection-transfer-confirm" hidden disabled>Registrar transferència</button>
    </div>
    <div id="manual-tpv-collection-result" aria-live="polite"></div>
  </dialog>
  <dialog id="manual-enrollment-info-dialog" class="manual-dialog manual-dialog-wide" aria-labelledby="manual-enrollment-info-title">
    <div class="manual-dialog-heading">
      <h3 id="manual-enrollment-info-title">Detall de la compra</h3>
      <button type="button" class="manual-dialog-close" id="manual-enrollment-info-close" aria-label="Tancar el detall">×</button>
    </div>
    <div id="manual-enrollment-info-body" aria-live="polite"></div>
  </dialog>
  <section class="manual-panel" id="manual-rectification-entry" hidden>
    <h3>Cercar la factura original</h3>
    <p>Selecciona la factura que cal rectificar. Consulta de factures aplicarà el permís i les comprovacions del circuit de rectificació existent.</p>
    <form id="manual-original-invoice-search">
      <div class="manual-grid manual-enrollment-search">
        <label>Cercar per
          <select id="manual-original-criterion">
            <option value="factNum">Número de factura</option>
            <option value="dni">DNI / NIF</option>
            <option value="factRel">Factura relacionada</option>
          </select>
        </label>
        <label id="manual-original-search-label">Número de factura
          <input id="manual-original-term" type="search" maxlength="80" required>
        </label>
        <button type="submit" class="manual-button" id="manual-original-search-btn">Cercar factura</button>
      </div>
    </form>
    <p id="manual-original-status" class="manual-note" role="status" aria-live="polite"></p>
    <div id="manual-original-results" aria-label="Factures trobades"></div>
    <p class="manual-note">La rectificació utilitza el circuit UC-005 i la classificació fiscal de l’original. No registra cap cobrament ni devolució.</p>
  </section>
  <section class="manual-panel" id="manual-linked-enrollment" hidden>
    <h3>Cercar inscripcions</h3>
    <form id="manual-enrollment-search-form">
      <div class="manual-grid manual-enrollment-search">
        <label>Cercar per
          <select id="manual-enrollment-criterion">
            <option value="NAME">Nom</option>
            <option value="SURNAME">Cognoms</option>
            <option value="DNI">DNI / NIE</option>
            <option value="SCHOOL">Escola / entitat</option>
            <option value="IDPAG">IDPAG</option>
            <option value="PHONE">Telèfon</option>
            <option value="EMAIL">Correu electrònic</option>
            <option value="INVOICE">Número de factura abans de pagar</option>
            <option value="REGALA">Referència REGALA</option>
          </select>
        </label>
        <label><span id="manual-enrollment-term-label">Nom</span>
          <input id="manual-enrollment-term" type="search" maxlength="80" placeholder="Nom de l’alumne" required>
        </label>
        <label id="manual-enrollment-filter-field">Filtrar per
          <select id="manual-enrollment-filter">
            <option value="ALL" selected>Totes les inscripcions</option>
            <option value="PENDING">Amb pagaments pendents</option>
            <option value="EXISTING">Amb cobraments existents</option>
          </select>
        </label>
        <button type="submit" class="manual-button" id="manual-enrollment-search-btn">Cercar</button>
      </div>
    </form>
    <p id="manual-enrollment-status" class="manual-note" role="status" aria-live="polite"></p>
    <h4 id="manual-enrollment-results-heading" hidden>Inscripcions trobades</h4>
    <div id="manual-enrollment-results" aria-labelledby="manual-enrollment-results-heading"></div>
    <section id="manual-enrollment-detail" class="manual-subsection" hidden aria-live="polite"></section>
    <div class="manual-independent-access">
      <div><strong>Factura independent</strong><p>Per a conceptes no vinculats a cap inscripció.</p></div>
      <div class="manual-independent-actions">
        <button type="button" class="manual-button manual-outline" id="manual-independent-entry" disabled>+ Crear factura independent</button>
        <button type="button" class="manual-button manual-outline" id="manual-tpv-collection-open" <?=getenv('SIF_ENV')==='development'?'':'hidden'?>>Cobrar factura existent</button>
      </div>
    </div>
    <section class="manual-recovery" id="manual-linked-recovery-panel" hidden>
      <strong>Operacions pendents de confirmar</strong>
      <button type="button" class="manual-button" id="manual-linked-recover">Recuperar operació</button>
      <div id="manual-linked-history" aria-live="polite"></div>
    </section>
  </section>
  <form id="manual-invoice-form" novalidate hidden>
    <div data-step="2" hidden>
    <section class="manual-panel manual-editor-card manual-operation-card">
      <h3>Operació i cobrament</h3>
      <p class="manual-note">Factura independent, sense inscripció vinculada.</p>
      <input type="hidden" name="operation_kind" value="INDEPENDENT">
      <div class="manual-subsection">
        <div class="manual-grid">
          <label id="manual-receipt-mode-label">Estat del cobrament
            <select name="receipt_mode">
              <option value="NONE">Encara no s’ha cobrat</option>
              <option value="BANK_DECLARED" selected>Registrar una transferència</option>
              <option value="TPV_HISTORICAL">Registrar un TPV</option>
              <option value="TPV_INTENT">Cobrar ara amb targeta</option>
              <option value="SIF_EXISTING">Consultar un cobrament ja registrat</option>
            </select>
          </label>
        </div>
        <label class="manual-check manual-service-check" id="manual-service-completed-field" hidden><input name="service_completed" type="checkbox"> <span>Confirmo que el servei ja s’ha prestat</span></label>
        <label id="manual-service-date-field" hidden>Data en què s'ha prestat el servei
          <input name="operation_date" type="date">
        </label>
        <div id="manual-before-payment-route" class="manual-route-card" hidden><p>Si la factura correspon a una inscripció encara no cobrada, utilitza <a href="/alumnes/genera-factura-abans-pagar/">Generar factura abans de pagar</a>. Per a un servei independent ja prestat, continua aquí sense registrar cap moviment.</p></div>
        <div class="manual-grid manual-conditional-fields" id="manual-receipt-details">
          <label id="manual-amount-field">Import del cobrament (€) <input name="receipt_amount" inputmode="decimal" placeholder="Import real rebut"></label>
          <label id="manual-method-field" class="manual-redundant-method" hidden>Forma de pagament <input value="Transferència bancària" readonly></label>
          <label id="manual-bank-field">Banc <select name="bank"><option value="BBVA">BBVA</option><option value="CAIXA">Caixa</option></select></label>
          <label id="manual-date-field">Data del cobrament <input name="receipt_date" type="date"></label>
        </div>
        <div class="manual-reference-row">
        <label id="manual-reference-field"><span id="manual-reference-label">Referència de la transferència</span><input name="receipt_reference" maxlength="120"></label>
        <div id="manual-bank-lookup-area"><div id="manual-receipt-lookup" hidden>
          <button type="button" class="manual-button manual-outline" id="manual-find-receipt">Comprovar si ja consta</button>
          <div id="manual-receipt-result" class="manual-receipt-result" role="status" aria-live="polite"></div>
        </div></div></div>
        <label id="manual-historical-operation-field" hidden>Referència acreditada de l’operació <input name="historical_operation_reference" maxlength="80"></label>
        <label id="manual-receipt-notes-field">Observacions del cobrament (opcional)
          <textarea name="receipt_notes" rows="3" maxlength="500" placeholder="Anotació interna del moviment"></textarea>
        </label>
        <p class="manual-note" id="manual-receipt-help">Les transferències s’han de comprovar al banc abans d’emetre la factura. Per a un cobrament TPV vinculat a una inscripció, utilitza la cerca d’inscripcions o l’Analitzador TPV.</p>
      </div>

      <div id="manual-operation-summary" class="manual-editor-totals" aria-live="polite"></div>
    </section>
    </div>
    <div class="manual-editor-grid" data-step="3" hidden>
    <section class="manual-panel manual-editor-card manual-billing-card">
      <h3>Dades fiscals</h3>
      <div class="manual-search">
        <label for="manual-search-term">Cercar entitat per raó social o CIF</label>
        <div class="manual-inline">
          <input id="manual-search-term" type="search" minlength="2" maxlength="80" placeholder="Nom de l'entitat o CIF">
          <button type="button" id="manual-search-btn" class="manual-button">Cercar</button>
          <button type="button" id="manual-new-entity" class="manual-button manual-outline">Nova entitat</button>
        </div>
        <div id="manual-search-results" role="list" aria-label="Resultats d'entitats"></div>
      </div>
      <p id="manual-entity-state" class="manual-note" role="status">Cap entitat seleccionada. Pots preparar una fitxa nova o seleccionar-ne una d'existent.</p>
      <div class="manual-grid">
        <label>Raó social / nom fiscal <input name="name" maxlength="160" required></label>
        <label>CIF/NIF <input name="nif" maxlength="32" required></label>
        <label class="manual-full-row">Adreça <input name="address" maxlength="150" required></label>
        <label>Codi postal <input name="cp" maxlength="20" required></label>
        <label>Població <input name="city" maxlength="100" required></label>
        <label>Província <input name="province" maxlength="100" required></label>
        <label>País (ISO 3166-1 alfa-2) <input name="country" maxlength="2" value="ES" required></label>
        <label>Tipus d'identificació <select name="id_type">
          <option value="NIF">NIF/CIF espanyol</option>
          <option value="02">NIF-IVA estranger (02)</option>
          <option value="03">Passaport (03)</option>
          <option value="04">Document oficial (04)</option>
          <option value="05">Certificat de residència (05)</option>
          <option value="06">Altre document (06)</option>
        </select></label>
        <label>País emissor del document <input name="id_country" maxlength="2" value="ES" readonly></label>
      </div>
      <div id="manual-existing-receipt-area" hidden></div>
      <div class="manual-subsection">
        <h4>Responsable d’aquesta factura</h4>
        <div id="manual-contact-selector" hidden>
          <div class="manual-inline manual-contact-selection">
            <label for="manual-responsible">Selecciona un responsable desat
              <select id="manual-responsible"></select>
            </label>
            <button type="button" class="manual-button" id="manual-add-contact" aria-label="Afegir responsable" disabled>+</button>
          </div>
          <p id="manual-contact-availability" class="manual-note" role="status"></p>
        </div>
        <div class="manual-grid">
          <label>Nom <input name="contact_name" maxlength="150"></label>
          <label>Cognoms <input name="contact_surname" maxlength="150"></label>
          <label class="manual-full-row">Correu del responsable <input name="contact_email" type="email" maxlength="150"></label>
        </div>
        <div id="manual-contact-add-actions" class="manual-inline" hidden>
          <button type="button" id="manual-save-contact" class="manual-button">Desar responsable</button>
          <button type="button" id="manual-cancel-contact" class="manual-button manual-outline">Cancel·lar</button>
        </div>
        <p class="manual-note">El responsable és el contacte del correu de la factura, no el destinatari fiscal. Per emetre cal acreditar-lo a la fitxa de l’entitat.</p>
        <p id="manual-entity-gate" class="manual-note" <?= getenv('INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED')==='1'?'hidden':'' ?>>El manteniment permanent requereix INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED i els permisos de l’escriptor dedicat.</p>
        <button type="button" id="manual-save-entity" class="manual-button manual-outline" <?= (getenv('SIF_ENV')==='development'&&getenv('INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED') === '1') ? '' : 'disabled' ?>>Desar dades a la fitxa d'entitat</button>
        <button type="button" id="manual-check-entity" class="manual-button manual-outline" hidden>Comprovar l'última alta/edició</button>
        <p id="manual-save-entity-status" class="manual-note" role="status"></p>
      </div>
    </section>
    <section class="manual-panel manual-editor-card manual-concepts-card">
      <h3>Conceptes de la factura</h3>
      <div id="manual-invoice-lines" class="manual-lines"></div>
      <div class="manual-inline manual-line-actions"><button type="button" id="manual-add-line" class="manual-button manual-outline">+ Afegir concepte</button><button type="button" id="manual-add-discount" class="manual-button manual-outline">+ Afegir descompte</button></div>
      <div id="manual-editor-totals" class="manual-editor-totals" aria-live="polite"></div>
      <p class="manual-note">Fins a 30 línies. Confirma la classificació fiscal abans de previsualitzar.</p>
    </section>
    </div>

    <section class="manual-panel" data-step="4" hidden>
      <h3>Previsualització abans d'emetre</h3>
      <div id="manual-preview-status" role="status" class="manual-note">Revisa els conceptes i confirma les dades.</div>
      <article id="manual-preview" class="manual-paper manual-review-summary" aria-label="Resum fiscal sense número de factura"></article>
      <div id="manual-preview-warnings-outside" class="manual-preview-warnings" role="note"></div>
      <p class="manual-note">El resum és orientatiu. Obre o descarrega la mostra PDF del SIF per comprovar-ne la maquetació. El número fiscal i el QR només es generen després de l’emissió.</p>
      <label class="manual-check"><input id="manual-confirm-draft" type="checkbox" required> He revisat expressament el destinatari fiscal, les línies i la classificació proposada. Aquesta confirmació no autoritza encara l'emissió SIF.</label>
    </section>

    <section class="manual-panel" data-step="5" hidden>
      <h3>Previsualització del correu</h3>
      <div class="manual-mail-columns manual-review-mail-panel"><div class="manual-mail-destinations"><label>On vols enviar la factura?
        <select id="manual-mail-destination" required>
          <option value="">Selecciona el destinatari</option>
          <option value="CONTACT">Responsable / destinatari habitual</option>
          <option value="GESTIO">Gestió · gestio@prisma.cat</option>
        </select>
      </label>
      <p class="manual-note">Còpia interna obligatòria: <strong>resguard.gestio@formacio.prisma.cat</strong>. S'envia per separat.</p>
      </div><div id="manual-mail-preview" class="manual-email-preview" hidden aria-label="Previsualització del correu"></div></div>
      <div id="manual-mail-retry-wrap" hidden><button type="button" class="manual-button manual-outline" id="manual-mail-retry">Reintentar previsualització</button></div>
      <p class="manual-note">El número i el PDF definitius s’incorporaran després de l’emissió. Els enviaments només es processen quan el PDF fiscal està preparat.</p>
    </section>

    <section class="manual-panel" data-step="6" hidden>
      <h3 id="manual-confirm-title">Confirmar factura</h3>
      <p id="manual-confirm-intro" class="manual-note">Confirma les dades i genera la factura. El SIF processarà el PDF i el registre AEAT, cadascun amb el seu estat.</p>
      <div id="manual-confirm-summary" class="manual-confirm-card" hidden></div>
      <details class="manual-issue-sample" id="manual-independent-issue-sample"><summary>Veure de nou la mostra de la factura</summary><div id="manual-issue-preview" class="manual-paper manual-issue-preview manual-review-summary"></div></details>
      <p id="manual-sif-availability" class="manual-alert"><strong>Emissió condicionada:</strong> el SIF ha de confirmar l’entitat, el cobrament i l’absència de duplicats. CURS, PACK i GRUP conserven el seu circuit fiscal especialitzat.</p>
      <p id="manual-aeat-confirmation" class="manual-note">Registre AEAT: pendent de confirmar al SIF.</p><p id="manual-mail-confirmation" class="manual-note">Destinatari de la factura pendent de confirmar.</p>
      <div class="manual-review-confirmations">
        <label class="manual-check"><input id="manual-confirm-sif" type="checkbox"> <span id="manual-confirm-sif-text">Confirmo les dades, els imports i el destinatari del correu.</span></label>
      </div>
      <section id="manual-invoice-issued-result" class="manual-subsection" hidden aria-live="polite">
        <div class="manual-result-hero"><i class="material-icons manual-result-check" aria-hidden="true">check_circle</i><h4>Factura emesa correctament</h4><p id="manual-issued-number"></p><strong id="manual-issued-total" class="manual-result-total" hidden></strong><p id="manual-economic-status"></p></div>
      <div class="manual-final-grid" id="manual-result-grid" hidden>
        <div><strong>Factura i PDF</strong><span id="manual-pdf-status">No generats</span></div>
        <div><strong>Registre AEAT</strong><span id="manual-aeat-status">Pendent de confirmar</span></div>
        <div><strong>Correu de resguard</strong><span id="manual-resguard-status">No enviat</span></div>
        <div id="manual-primary-mail-row" hidden><strong id="manual-primary-mail-label">Correu al destinatari</strong><span id="manual-primary-mail-status" hidden></span></div>
      </div>
        <details class="manual-technical"><summary>Referència tècnica</summary><p id="manual-issued-identity"></p></details>
        <div class="manual-inline" id="manual-issued-actions">
          <a id="manual-view-issued" class="manual-button manual-outline" hidden>Veure factura</a>
          <button type="button" id="manual-download-pdf" class="manual-button manual-outline" disabled>Descarregar PDF</button>
          <button type="button" class="manual-button manual-outline" id="manual-tpv-collection-from-result" hidden>Cobrar aquesta factura</button>
          <a href="<?= getenv('SIF_ENV')==='development'?'/facturacio/factures/crear-factura-manual/#invoices':'/alumnes/factura/' ?>" target="_blank" rel="noopener noreferrer" class="manual-button manual-outline">Consultar factures</a>
        </div>
        <p id="manual-document-result" class="manual-note" role="status"></p>
        <div id="manual-issued-payment-link" hidden></div>
        <p id="manual-mail-queue-note" class="manual-note" hidden></p>
        <p id="manual-optional-mail-pending" class="manual-note" hidden>Quan el PDF estigui preparat, podràs decidir si vols enviar una còpia addicional. Actualitza l'estat amb el botó de comprovació.</p>
        <section id="manual-optional-mail" class="manual-subsection" hidden>
          <h4>Vols enviar una còpia de la factura?</h4>
          <label>Destinatari autoritzat
            <select id="manual-optional-destination">
              <option value="">Selecciona una opció</option>
              <option value="NONE">No enviar cap correu addicional</option>
              <option value="CONTACT">Responsable fiscal confirmat</option>
              <option value="GESTIO">gestio@prisma.cat</option>
            </select>
          </label>
          <div id="manual-optional-preview" class="manual-email-preview" hidden aria-label="Mostra orientativa del correu"></div>
          <p class="manual-note">La còpia addicional adjuntarà el PDF definitiu i només pot anar a un destinatari autoritzat. El resguard intern s'envia per separat.</p>
          <button type="button" id="manual-send-optional" class="manual-button" disabled>Confirmar opció de correu</button>
          <p id="manual-optional-result" class="manual-note" role="status"></p>
        </section>
      </section>
      <p id="manual-result-refresh-status" class="manual-note manual-result-refresh-status" role="status"></p>
      <div class="manual-inline manual-confirm-actions">
        <button type="button" id="manual-issue" class="manual-button" disabled>Emetre factura amb el SIF</button>
        <button type="button" id="manual-reconcile" class="manual-button manual-outline" hidden>Comprovar resultat de l’emissió</button>
        <button type="button" id="manual-close-unissued" class="manual-button manual-outline" hidden>Descartar operació</button>
        <button type="button" id="manual-park-issue" class="manual-button manual-outline" hidden>← Tornar a la cerca</button>
        <button type="button" id="manual-new-invoice" class="manual-button manual-outline" hidden>Preparar una altra factura</button>
      </div>
      <div id="manual-tpv-issue-result" aria-live="polite"></div>
      
    </section>

    <div class="manual-actions">
    <button type="button" class="manual-button manual-outline" id="manual-return-search" hidden disabled>← Tornar a la cerca</button>
      <button type="button" id="manual-back" class="manual-button manual-outline" hidden>Anterior</button>
      <button type="button" id="manual-next" class="manual-button">Continuar</button>
    </div>
  </form>
  <p id="manual-status" class="manual-result" role="alert" aria-live="polite" hidden></p>
</section>
    <?php
    $content=(string)ob_get_clean();
    $stage = 'SHELL_CONNECTION';
    $reader=new ConnexioIntranet();
    try {
        $reader->connectarBD();
        $stage = 'SHELL_RENDER';
        $shell=IntranetDevHome::render(
            $reader,$user,'',
            '<input type="hidden" name="csrf" value="' . $logoutCsrf . '">',
            null,['route'=>ManualInvoiceWorkspaceAccess::ROUTE,'content'=>$content]
        );
    } finally {
        try { $reader->closeStmt(); } catch (Throwable) {}
        $reader->desconectarBD();
    }
    $stage = 'PORTAL_RENDER';
    IntranetDevAccess::renderManualInvoicePortal($shell);
} catch (Throwable $error) {
    while (ob_get_level()>$level) ob_end_clean();
    $code = (int) $error->getCode();
    $status = in_array($code, [401,403,404,405,422], true) ? $code : 503;
    $reference = '';
    if (class_exists(ManualInvoicePageDiagnostic::class, false)) {
        $reference = ManualInvoicePageDiagnostic::report($stage, $status, $error);
    } else {
        error_log('INTRA_MANUAL_PAGE stage=PAGE_DIAGNOSTIC_UNAVAILABLE http='.$status);
    }
    // DEV's shared presentation is deliberately not used to label PRE/PROD.
    $errorView = $root . '/app/IntranetErrorPage.php';
    if (in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'], true)
        && is_file($errorView) && is_readable($errorView) && !is_link($errorView)) {
        try {
            require_once $errorView;
            IntranetErrorPage::render($status, 'manual-invoice', $reference);
            return;
        } catch (Throwable) {
            error_log('INTRA_MANUAL_PAGE stage=ERROR_VIEW_UNAVAILABLE http='.$status);
        }
    }
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo ($status === 401 ? 'La sessió ha caducat o no està iniciada. Torna a entrar a la intranet.'
        : ($status === 403 ? 'No tens permís per crear factures manuals.'
        : 'La pantalla de factura manual no està disponible.'))
        . ($reference !== '' ? ' Referència: '.$reference : '');
}

