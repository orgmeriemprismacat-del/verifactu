<?php
declare(strict_types=1);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
$root = dirname(__DIR__, 2);
$level = ob_get_level();
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('Mètode no permès',405);
    }
    if ($_GET !== []) throw new InvalidArgumentException('No s’admeten paràmetres a la URL',422);
    require_once $root . '/app/ManualInvoiceWorkspaceAccess.php';
    require_once $root . '/app/IntranetMutationCsrf.php';
    require_once $root . '/app/IntranetDevHome.php';
    require_once $root . '/app/IntranetDevAccess.php';

    $identity = ManualInvoiceWorkspaceAccess::open(true);
    $user = $identity['user'];
    $csrf = htmlspecialchars(
        IntranetMutationCsrf::token(ManualInvoiceWorkspaceAccess::CSRF_SCOPE),
        ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'
    );
    $logoutCsrf = htmlspecialchars((string) ($_SESSION['dev_csrf'] ?? ''), ENT_QUOTES, 'UTF-8');
    if ($logoutCsrf==='') throw new RuntimeException('Sessió incompleta',401);

    ob_start();
    ?>
<section id="manual-invoice-workspace" class="manual-invoice" data-api="/ajax/facturacio/facturaManual.php" data-csrf="<?= $csrf ?>" data-entity-write-enabled="<?= getenv('INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED') === '1' ? '1':'0' ?>">
  <div class="manual-invoice-heading">
    <p class="manual-eyebrow">FACTURACIÓ · SIF PRISMA</p>
    <h2>Crear factura manual</h2>
    <p>Cerca el destinatari fiscal, introdueix els conceptes i revisa la proposta abans d'emetre.</p>
  </div>
  <p class="manual-alert" role="status"><strong>Preparació DEV:</strong> l'emissió fiscal i el correu continuen protegits fins a completar la validació SIF. L'alta i edició d'entitats requereix el seu permís, la migració i l'escriptor dedicat.</p>
  <nav class="manual-steps" aria-label="Passos de la factura">
    <span data-step-label="1" aria-current="step">1 · Destinatari</span>
    <span data-step-label="2">2 · Conceptes i cobrament</span>
    <span data-step-label="3">3 · Revisió</span>
    <span data-step-label="4">4 · Emissió</span>
  </nav>
  <form id="manual-invoice-form" novalidate autocomplete="off">
    <section class="manual-panel" data-step="1">
      <h3>Destinatari fiscal</h3>
      <p>El destinatari de la factura és l'entitat. La persona responsable és únicament el contacte per a les comunicacions.</p>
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
        <label>Adreça <input name="address" maxlength="150" required></label>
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
        <label>País emissor del document (quan correspongui) <input name="id_country" maxlength="2" placeholder="FR"></label>
      </div>
      <div class="manual-subsection">
        <h4>Persona responsable de l'entitat · contacte</h4>
        <div class="manual-grid">
          <label>Nom <input name="contact_name" maxlength="150"></label>
          <label>Cognoms <input name="contact_surname" maxlength="150"></label>
          <label>Correu electrònic <input name="contact_email" type="email" maxlength="150"></label>
        </div>
        <p class="manual-note">Pots confirmar les dades exclusivament per a aquesta factura, o desar l'alta/edició permanent de la fitxa quan el manteniment d'entitats està autoritzat.</p>
        <button type="button" id="manual-save-entity" class="manual-button manual-outline" <?= getenv('INTRA_MANUAL_ENTITY_WRITE_DEV_ENABLED') === '1' ? '' : 'disabled' ?>>Desar dades a la fitxa d'entitat</button>
        <button type="button" id="manual-check-entity" class="manual-button manual-outline" hidden>Comprovar l'última alta/edició</button>
        <p id="manual-save-entity-status" class="manual-note" role="status"></p>
      </div>
    </section>

    <section class="manual-panel" data-step="2" hidden>
      <h3>Operació i conceptes</h3>
      <div class="manual-grid">
        <label>Origen de l'operació
          <select name="operation_kind">
            <option value="INDEPENDENT">Independent</option>
            <option value="CURS">CURS (circuit especialitzat)</option><option value="PACK">PACK (circuit especialitzat)</option>
            <option value="GRUP">GRUP (circuit especialitzat)</option>
          </select>
        </label>
        <label>Motiu obligatori / referència de la factura
          <input name="operation_reference" maxlength="80" required placeholder="Ex.: Formació a centre docent, comanda interna 2026-15">
        </label>
        <label>Data real del servei (obligatòria si està pendent)
          <input name="operation_date" type="date">
        </label>
      </div>
      <label class="manual-check"><input name="service_completed" type="checkbox"> Confirmo que el servei o operació facturada ja s'ha realitzat, en la data indicada. No és una factura proforma.</label>
      <p class="manual-note">Indica el motiu real de la factura. Les factures independents sense cobrament exigeixen servei realitzat i data d'operació, sense avançaments ficticis. CURS, PACK i GRUP continuen amb els seus emissors especialitzats.</p>
      <div class="manual-subsection">
        <div class="manual-inline manual-between"><h4>Línies de la factura</h4><button type="button" id="manual-add-line" class="manual-button manual-outline">Afegir concepte</button></div>
        <div id="manual-invoice-lines" class="manual-lines"></div>
        <p class="manual-note">Per defecte, formació exempta d'IVA (E1, article 20.Uno.9 LIVA). Per a altres serveis, cal confirmar el tractament fiscal; la previsualització no acredita l'exempció.</p>
      </div>
      <div class="manual-subsection">
        <h4>Situació del cobrament</h4>
        <div class="manual-grid">
          <label>Estat
            <select name="receipt_mode">
              <option value="BANK_DECLARED">Transferència indicada (pendent verificació SIF)</option>
              <option value="SIF_EXISTING">Cobrament ja existent al SIF</option>
              <option value="NONE">Sense cobrament: factura independent pendent (només servei realitzat)</option>
            </select>
          </label>
          <label>Banc <select name="bank"><option value="BBVA">BBVA</option><option value="CAIXA">Caixa</option><option value="">Altres / no correspon</option></select></label>
          <label>Referència bancària / UUID_PAYMENT <input name="receipt_reference" maxlength="120"></label>
          <label>Data del cobrament <input name="receipt_date" type="date"></label>
          <label>Import cobrat (€) <input name="receipt_amount" inputmode="decimal" value="0.00" placeholder="80.00"></label>
        </div>
        <p class="manual-note">La comprovació humana del banc no genera per si sola un CHARGE; un cobrament existent tampoc no es registra de nou.</p>
      </div>
      <label class="manual-check"><input type="checkbox" name="ask_mail" checked> Després de generar el PDF, preguntar si es vol enviar al responsable o a gestio@prisma.cat</label>
    </section>

    <section class="manual-panel" data-step="3" hidden>
      <h3>Previsualització abans d'emetre</h3>
      <div id="manual-preview-status" role="status" class="manual-note">Revisa els conceptes i confirma les dades.</div>
      <article id="manual-preview" class="manual-paper" aria-label="Proposta de factura sense número fiscal"></article>
      <p class="manual-note">Aquesta previsualització no reserva numeració, no genera el document definitiu i no registra cap operació a l'AEAT.</p>
      <label class="manual-check"><input id="manual-confirm-draft" type="checkbox" required> He revisat expressament el destinatari fiscal, les línies i la classificació proposada. Aquesta confirmació no autoritza encara l'emissió SIF.</label>
    </section>

    <section class="manual-panel" data-step="4" hidden>
      <h3>Emissió i seguiment</h3>
      <p id="manual-sif-availability" class="manual-alert"><strong>Emissió condicionada:</strong> el SIF ha de confirmar l’entitat, el cobrament i l’absència de duplicats. CURS, PACK i GRUP conserven el seu circuit fiscal especialitzat.</p>
      <div class="manual-final-grid">
        <div><strong>Factura i PDF</strong><span id="manual-pdf-status">No generats</span></div>
        <div><strong>Registre AEAT</strong><span id="manual-aeat-status">No encolat</span></div>
        <div><strong>Correu de resguard</strong><span id="manual-resguard-status">No enviat</span></div>
      </div>
      <p>El SIF genera i custodia la factura fiscal. L’enviament opcional a la persona responsable o a gestio@prisma.cat és posterior, i el resguard és obligatori segons el circuit de notificacions. Els missatges de CURS, PACK i GRUP no es modifiquen.</p>
      <div class="manual-review-confirmations">
        <label class="manual-check" id="manual-bank-review-label"><input id="manual-bank-reviewed" type="checkbox"> He comprovat al banc en línia que la transferència indicada està rebuda per l’import i data declarats. És una comprovació humana, no una signatura del banc.</label>
        <label class="manual-check"><input id="manual-confirm-sif" type="checkbox"> Confirmo el destinatari fiscal, la classificació i els imports de la previsualització validada pel SIF.</label>
      </div>
      <div class="manual-inline">
        <button type="button" id="manual-issue" class="manual-button" disabled>Emetre factura amb el SIF</button>
        <button type="button" id="manual-reconcile" class="manual-button manual-outline" hidden>Comprovar resultat de l’emissió</button>
      </div>
      <button type="button" id="manual-new-invoice" class="manual-button manual-outline" hidden>Preparar una altra factura</button>
      <section id="manual-invoice-issued-result" class="manual-subsection" hidden aria-live="polite">
        <h4>Factura emesa pel SIF</h4>
        <p id="manual-issued-number"></p>
        <p id="manual-issued-identity"></p>
        <p id="manual-economic-status" class="manual-note"></p>
        <p>Consulta la factura i el PDF immutable a «Consulta de factures». El PDF, l’AEAT i el correu tenen estats independents que actualitzen els workers corresponents.</p>
        <section id="manual-optional-mail" class="manual-subsection" hidden>
          <h4>Enviar la factura per correu (opcional)</h4>
          <label>Destinatari autoritzat
            <select id="manual-optional-destination">
              <option value="">No enviar cap correu addicional</option>
              <option value="CONTACT">Responsable fiscal confirmat</option>
              <option value="GESTIO">gestio@prisma.cat</option>
            </select>
          </label>
          <p class="manual-note">Només es pot tramitar quan el PDF immutable estigui preparat. El SIF comprova el destinatari i impedeix l'enviament repetit.</p>
          <button type="button" id="manual-send-optional" class="manual-button" disabled>Posar a la cua el correu</button>
          <p id="manual-optional-result" class="manual-note" role="status"></p>
        </section>
      </section>
      <p><a href="/alumnes/factura/">Consultar factures existents</a> · <a href="/alumnes/pagaments/">Passar pagaments</a> · <a href="/alumnes/genera-factura-abans-pagar/">Factura abans de pagar</a></p>
    </section>

    <div class="manual-actions">
      <button type="button" id="manual-back" class="manual-button manual-outline" hidden>Anterior</button>
      <button type="button" id="manual-next" class="manual-button">Continuar</button>
    </div>
  </form>
  <p id="manual-status" class="manual-result" role="alert" aria-live="polite" hidden></p>
</section>
    <?php
    $content=(string)ob_get_clean();
    $reader=new ConnexioIntranet();
    try {
        $reader->connectarBD();
        $shell=IntranetDevHome::render(
            $reader,$user,'',
            '<input type="hidden" name="csrf" value="' . $logoutCsrf . '">',
            null,['route'=>ManualInvoiceWorkspaceAccess::ROUTE,'content'=>$content]
        );
    } finally {
        try { $reader->closeStmt(); } catch (Throwable) {}
        $reader->desconectarBD();
    }
    IntranetDevAccess::renderManualInvoicePortal($shell);
} catch (Throwable $error) {
    while (ob_get_level()>$level) ob_end_clean();
    $code=(int)$error->getCode();
    http_response_code(in_array($code,[401,403,404,405,422],true)?$code:503);
    header('Content-Type: text/plain; charset=utf-8');
    echo $code===401 ? 'La sessió ha caducat o no està iniciada. Torna a entrar a la intranet.'
        : ($code===403 ? 'No tens permís per crear factures manuals.'
        : 'La pantalla de factura manual no està disponible.');
}
