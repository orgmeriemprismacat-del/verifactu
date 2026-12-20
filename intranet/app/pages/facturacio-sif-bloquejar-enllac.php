<?php
declare(strict_types=1);

/**
 * Real Intranet DEV page. Permissions are read on each request from
 * intra_dev.apartats by the same authority used by the sidebar.
 */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');

$root = dirname(__DIR__, 2);
$renderBufferLevel = ob_get_level();
try {
    require_once $root . '/app/IntranetPaymentLinkAuthorization.php';
    require_once $root . '/app/IntranetPaymentLinkCsrf.php';
    require_once $root . '/app/IntranetDevHome.php';
    require_once $root . '/app/IntranetDevAccess.php';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        throw new RuntimeException('Mètode no permès', 405);
    }
    if (!in_array($_SERVER['HTTP_HOST'] ?? '', [
        'intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'
    ], true)) {
        throw new RuntimeException('Ruta exclusiva d’INTRA DEV', 404);
    }
    $user = IntranetPaymentLinkAuthorization::open();
    $_SESSION['dev_seen_at'] = time();
    $csrf = htmlspecialchars(IntranetPaymentLinkCsrf::issue(), ENT_QUOTES, 'UTF-8');
    $id = filter_input(INPUT_GET, 'id_insc', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $idpag = filter_input(INPUT_GET, 'idpag', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $logoutCsrf = htmlspecialchars((string) ($_SESSION['dev_csrf'] ?? ''), ENT_QUOTES, 'UTF-8');
    if ($logoutCsrf === '') {
        throw new RuntimeException('Sessió DEV incompleta', 401);
    }

    ob_start();
    ?>
<section id="payment-link-admin" class="prisma-payment-link-admin w-100"
  data-api="/ajax/facturacio/sifBloquejarEnllacPagament.php"
  data-csrf="<?= $csrf ?>"
  data-link-enabled="<?= getenv('SIF_WITHDRAWAL_DEBT_LINK_ISSUANCE_ENABLED') === '1' ? '1' : '0' ?>">

  <div class="card card-blau mt-5 w-100 payment-link-section">
    <div class="d-flex flex-column justify-content-center align-items-center w-100 text-center border-bottom card-header">
      <h2 id="payment-link-title" class="title font-weight-bold text-center py-3 mb-0 d-flex justify-content-center align-items-center">
        ANUL·LAR ENLLAÇ DE PAGAMENT
        <i class="material-icons ms-2" aria-hidden="true">link_off</i>
      </h2>
    </div>
    <div class="card-body px-2 px-md-4 py-3 w-100">
      <p class="payment-link-intro text-center mx-auto mb-3">
        Aquesta operació anul·la l'autorització de pagament de la inscripció original.
        No elimina deutes, factures ni cobraments confirmats.
      </p>

      <form id="payment-link-admin-form" autocomplete="off" class="w-100">
        <div class="apartat payment-link-fields d-flex flex-column justify-content-center align-items-center w-100 my-2">
          <div class="form-group field-wrap position-relative mb-0 p-1 w-100">
            <label for="id_insc">ID DE LA INSCRIPCIÓ DEL CURS ORIGINAL</label>
            <input id="id_insc" name="id_insc" class="form-control" type="number" min="1" step="1" required value="<?= $id ?: '' ?>">
          </div>
          <div class="form-group field-wrap position-relative mb-0 p-1 w-100">
            <label for="idpag">IDPAG DE L'ENLLAÇ ANTIC</label>
            <input id="idpag" name="idpag" class="form-control" type="number" min="1" step="1" required value="<?= $idpag ?: '' ?>">
          </div>
          <div class="form-group field-wrap position-relative mb-0 p-1 w-100">
            <label for="reason_code">MOTIU</label>
            <select id="reason_code" name="reason_code" class="form-control" required>
              <option value="">Selecciona un motiu</option>
              <option value="WITHDRAWAL">Baixa del curs original (requereix DATA_BAIXA registrada)</option>
              <option value="COURSE_CHANGE">Canvi de curs</option>
              <option value="ADMIN_INVALIDATION">Anul·lació administrativa</option>
            </select>
          </div>
        </div>
        <div class="d-flex flex-wrap justify-content-center align-items-center gap-3 my-3 payment-link-actions">
          <button id="preview-link" class="boto-blau px-4 py-2" type="button">Verificar inscripció i IDPAG</button>
        </div>
        <p id="preview-result" class="payment-link-status" role="status" aria-live="polite"></p>
        <label class="label lightBlue confirm payment-link-confirm mx-auto">
          <input id="confirm-link" type="checkbox" required disabled>
          <span>Confirmo que vull invalidar aquest enllaç antic. Sé que no s'anul·la el deute ni una factura ja emesa.</span>
        </label>
        <div class="d-flex flex-wrap justify-content-center align-items-center gap-3 my-3 payment-link-actions">
          <button id="block-link" class="boto-blau px-4 py-2" type="submit" disabled>Confirmar l'anul·lació de l'enllaç</button>
        </div>
        <p id="block-result" class="payment-link-status" role="status" aria-live="polite"></p>
      </form>
    </div>
  </div>

  <section id="payment-link-grouped" class="card card-blau mt-5 w-100 payment-link-section"
    data-api="/ajax/facturacio/sifBloquejarEnllacPagament.php" data-csrf="<?= $csrf ?>"
    aria-labelledby="grouped-invitation-title">
    <div class="d-flex flex-column justify-content-center align-items-center w-100 text-center border-bottom card-header">
      <h2 id="grouped-invitation-title" class="title font-weight-bold text-center py-3 mb-0">ENLLAÇOS DE PAGAMENT PACK I GRUP</h2>
    </div>
    <div class="card-body px-2 px-md-4 py-3 w-100">
      <p class="payment-link-description">Consulta l’estat de l’enllaç, substitueix-lo per un de nou o revoca’l.
        No es modifica el pagador, el deute, les factures ni els cobraments. El nou enllaç exigeix verificar el codi OTP.</p>
      <form id="grouped-invitation-form" autocomplete="off">
        <div class="apartat payment-link-fields d-flex flex-column justify-content-center align-items-center w-100 my-2">
          <div class="form-group field-wrap position-relative mb-0 p-1 w-100">
            <label for="grouped-source">TIPUS DE PAGAMENT</label>
            <select id="grouped-source" class="form-control" required>
              <option value="PACK">PACK</option><option value="GRUP">GRUP</option>
            </select>
          </div>
          <div class="form-group field-wrap position-relative mb-0 p-1 w-100">
            <label for="grouped-idpag">IDPAG DEL PACK O GRUP</label>
            <input id="grouped-idpag" class="form-control" type="text" inputmode="numeric" pattern="[1-9][0-9]*" maxlength="19" required>
          </div>
        </div>
        <div class="d-flex flex-wrap justify-content-center align-items-center gap-3 my-3 payment-link-actions">
          <button id="grouped-read" class="boto-blau px-4 py-2" type="submit">Consultar l’enllaç vigent</button>
        </div>
        <p id="grouped-status" class="payment-link-status" role="status" aria-live="polite"></p>
        <label class="label lightBlue confirm payment-link-confirm mx-auto">
          <input id="grouped-confirm" type="checkbox" disabled>
          <span>Confirmo que vull substituir o revocar la invitació d’aquest IDPAG. Els accessos anteriors deixaran de ser vàlids.</span>
        </label>
        <div class="d-flex flex-wrap justify-content-center align-items-center gap-3 my-3 payment-link-actions">
          <button id="grouped-rotate" class="boto-blau px-4 py-2" type="button" disabled>Generar nou enllaç</button>
          <button id="grouped-revoke" class="boto-blau px-4 py-2" type="button" disabled>Revocar enllaç</button>
        </div>
        <div id="grouped-link-area" hidden>
          <div class="form-group field-wrap position-relative mb-0 p-1 w-100">
            <label for="grouped-url">ENLLAÇ VIGENT (NO S’ENVIA AUTOMÀTICAMENT)</label>
            <input id="grouped-url" class="form-control" type="text" readonly autocomplete="off">
          </div>
          <button id="grouped-copy" class="boto-blau px-4 py-2" type="button">Copiar l’enllaç</button>
        </div>
      </form>
    </div>
  </section>

  <section class="card card-blau mt-5 w-100 payment-link-section" aria-labelledby="debt-original-title">
    <div class="d-flex flex-column justify-content-center align-items-center w-100 text-center border-bottom card-header">
      <h2 id="debt-original-title" class="title font-weight-bold text-center py-3 mb-0">
        DEUTE DEL CURS ORIGINAL DESPRÉS D'UNA BAIXA
      </h2>
    </div>
    <div class="card-body px-2 px-md-4 py-3 w-100">
      <p class="payment-link-description">
        Aquesta consulta revisa una única factura original vigent i els seus cobraments.
        Si hi ha rectificacions, devolucions, crèdits, cobraments compartits o dades incompletes,
        es bloqueja i requereix conciliació. No es pot cobrar des d'aquesta pantalla.
      </p>
      <div class="d-flex flex-wrap justify-content-center align-items-center gap-3 my-3 payment-link-actions">
        <button id="preview-debt" class="boto-blau px-4 py-2" type="button">Previsualitzar el deute del curs original</button>
      </div>
      <p id="debt-preview-result" class="payment-link-status" role="status" aria-live="polite"></p>
      <label class="label lightBlue confirm payment-link-confirm mx-auto">
        <input id="confirm-debt" type="checkbox" disabled>
        <span>Entenc que només es prepara un expedient intern: encara no genera cap enllaç cobrable, ordre Redsys, factura o càrrec.</span>
      </label>
      <div class="d-flex flex-wrap justify-content-center align-items-center gap-3 my-3 payment-link-actions">
        <button id="prepare-debt" class="boto-blau px-4 py-2" type="button" disabled>Preparar expedient (no cobrable)</button>
      </div>
      <p id="debt-prepare-result" class="payment-link-status" role="status" aria-live="polite"></p>

      <div id="withdrawn-link-publish-area" class="payment-link-publish" hidden>
        <label class="label lightBlue confirm payment-link-confirm mx-auto">
          <input id="confirm-publication" type="checkbox">
          <span>Confirmo que aquest pendent correspon a la factura original indicada,
            que la secretaria ha autoritzat enviar un nou enllaç al pagador
            i que l'enllaç caducarà sense reactivar-ne l'antic.</span>
        </label>
        <div class="d-flex flex-wrap justify-content-center align-items-center gap-3 my-3 payment-link-actions">
          <button id="publish-debt-link" class="boto-blau px-4 py-2" type="button" disabled>Publicar nou enllaç de pagament</button>
        </div>
        <p id="published-debt-url" class="payment-link-status" role="status" aria-live="polite"></p>
      </div>

      <hr class="payment-link-divider" aria-hidden="true">
      <section class="apartat d-flex flex-column justify-content-center align-items-center w-100 payment-link-subsection" aria-labelledby="cancel-new-link-title">
        <h3 id="cancel-new-link-title" class="titol-apartat d-flex font-weight-bold justify-content-center mt-3 mb-3">
          ANUL·LAR UN ENLLAÇ NOU DE BAIXA
        </h3>
        <p class="payment-link-description">
          Indica l'identificador de l'expedient original. No s'anul·la cap deute, factura o cobrament bancari existent.
        </p>
        <div class="form-group field-wrap position-relative mb-0 p-1 w-100">
          <label for="cancel-new-link-uuid">UUID DE L'EXPEDIENT DE DEUTE</label>
          <input id="cancel-new-link-uuid" class="form-control" type="text" maxlength="36" autocomplete="off">
        </div>
        <label class="label lightBlue confirm payment-link-confirm mx-auto">
          <input id="confirm-cancel-new-link" type="checkbox">
          <span>Confirmo l'anul·lació d'aquesta autorització de cobrament.</span>
        </label>
        <div class="d-flex flex-wrap justify-content-center align-items-center gap-3 my-3 payment-link-actions">
          <button id="cancel-new-link" class="boto-blau px-4 py-2" type="button" disabled>Anul·lar nou enllaç</button>
        </div>
        <p id="cancel-new-link-result" class="payment-link-status" role="status" aria-live="polite"></p>
      </section>
      <p class="payment-link-footnote text-center mx-auto mb-0">
        No utilitzis aquesta pantalla per traspassar un grup a una escola:
        aquesta operació ha de ser atòmica i està pendent.
      </p>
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
            '<input type="hidden" name="csrf" value="' . $logoutCsrf . '">',
            null,
            ['route' => IntranetPaymentLinkAuthorization::ROUTE, 'content' => $content]
        );
    } finally {
        try { $reader->closeStmt(); } catch (Throwable) {}
        $reader->desconectarBD();
    }
    IntranetDevAccess::renderPaymentLinkAdminPortal($shell);
} catch (Throwable $error) {
    // Never discard unrelated output buffers opened by the runtime.
    while (ob_get_level() > $renderBufferLevel) { ob_end_clean(); }
    $status = (int) $error->getCode();
    http_response_code(in_array($status, [401, 403, 404, 405], true) ? $status : 503);
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    header('Content-Type: text/plain; charset=utf-8');
    exit(in_array($status, [401, 403], true)
        ? 'No tens permís per anul·lar enllaços de pagament.'
        : 'Gestió d’enllaços de pagament no disponible.');
}
